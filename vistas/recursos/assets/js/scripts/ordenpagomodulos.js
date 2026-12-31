/**
 * Orden de Pago de Cuotas del Programa
 * Pestaña "Orden de Pago" del modal unificado de Gestión de Pagos del Programa (Matriculados).
 * Las cuotas ya NO están ligadas a módulos: su monto es libre (Plan Regular) o el saldo
 * total (Plan Contado/Grupal). Solo puede existir una orden pendiente a la vez por inscripción.
 *
 * Se emite ANTES de pagar: se genera un comprobante (PDF) con el monto a cancelar, y recién
 * después se registra el pago (con voucher) en la pestaña "Pago de Módulos" (Cuotas del
 * Programa). Al registrarse ese pago, la orden pendiente se confirma automáticamente.
 *
 * El PDF usa el MISMO formato oficial (UTO - Coordinación de Posgrado) que la orden de
 * pago de matrícula/preregistro: se genera enviando los datos por POST a
 * vistas/componentes/generar-orden-pago-pdf.php (igual que hace ordenpago.js).
 */

$(document).ready(function() {

    // idInscripcion, estudianteID, estudianteNombre, estudianteCi, programaID,
    // programaNombre, version, numeroTramite
    let opContexto = {};

    // Fecha sugerida por defecto para el vencimiento de la cuota (hoy + 5 días),
    // en formato YYYY-MM-DD para el input type="date".
    function fechaPorDefectoVencimiento() {
        const fecha = new Date();
        fecha.setDate(fecha.getDate() + 5);
        const pad = (n) => String(n).padStart(2, '0');
        return fecha.getFullYear() + '-' + pad(fecha.getMonth() + 1) + '-' + pad(fecha.getDate());
    }

    // Fecha de hoy (Y-m-d): fecha de la orden por defecto y tope (no se aceptan futuras)
    function fechaHoy() {
        const fecha = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return fecha.getFullYear() + '-' + pad(fecha.getMonth() + 1) + '-' + pad(fecha.getDate());
    }

    // ========================================
    // CARGAR PESTAÑA: resumen de pago + orden pendiente (si existe)
    // Invocado desde inscripcionmodulo.js al abrir el modal unificado de Gestión de Pagos
    // ========================================
    window.cargarOrdenPagoModulos = function(datos) {
        opContexto = datos;

        $('#ordenPagoContenido').html('<div class="gp-cargando"><i class="fa fa-spinner fa-spin"></i> Cargando...</div>');

        $.when(
            $.ajax({
                url: 'ajax/pagomodulo.ajax.php',
                method: 'POST',
                data: { accion: 'obtenerResumenCuotas', idinscripcion: opContexto.idInscripcion, programaID: opContexto.programaID },
                dataType: 'json'
            }),
            $.ajax({
                url: 'ajax/ordenpago.ajax.php',
                method: 'POST',
                data: { accion: 'obtenerOrdenPendienteCuotaPrograma', idinscripcion: opContexto.idInscripcion },
                dataType: 'json'
            })
        ).done(function(respResumen, respOrden) {
            const resp = respResumen[0];
            if (!resp || !resp.success) {
                $('#ordenPagoContenido').html('<div class="gp-aviso">No se pudo cargar el resumen de pago</div>');
                return;
            }

            const ordenResp = respOrden[0];
            const orden = (ordenResp && ordenResp.success) ? ordenResp.orden : null;

            renderOrdenPago(resp.resumen, orden, resp.montosPropios || {});
        }).fail(function() {
            $('#ordenPagoContenido').html('<div class="gp-aviso">No se pudieron cargar los datos de la orden de pago</div>');
        });
    };

    // Vuelve a cargar la pestaña con el mismo estudiante (p. ej. después de validar un
    // voucher en "Cuotas del programa", para que la orden ya no figure como pendiente)
    window.recargarOrdenPagoModulos = function() {
        if (opContexto.idInscripcion) {
            window.cargarOrdenPagoModulos(opContexto);
        }
    };

    function renderOrdenPago(r, orden, montosPropios) {
        montosPropios = montosPropios || {};
        // Cuota que corresponde: la próxima orden es la N+1, siendo N las cuotas pagadas
        // más las órdenes con voucher extraviado (ya pagadas, falta su voucher). Es la
        // misma posición que usa el servidor (PagoModuloModelo::NumeroCuotaDeOrdenModelo).
        opContexto.numeroCuotaActual = (parseInt(r.cuotasPagadasCount, 10) || 0) + (parseInt(r.cuotasEnEspera, 10) || 0) + 1;
        const montoEnEspera = parseFloat(r.montoEnEspera) || 0;
        const notaEspera = montoEnEspera > 0
            ? '<div class="gp-nota is-neutra mb-2"><i class="fa fa-search-dollar"></i><span>' +
                  (parseInt(r.ordenesEnEspera != null ? r.ordenesEnEspera : r.cuotasEnEspera, 10) === 1
                      ? '1 orden' : (r.ordenesEnEspera != null ? r.ordenesEnEspera : r.cuotasEnEspera) + ' órdenes') +
                  ' con voucher por validar (' + window.formatoBs(montoEnEspera) + '). ' +
                  '<a href="#" class="btn-ir-cuotas-programa">Registrar voucher</a></span></div>'
            : '';
        // Total de cuotas del plan (definido en Pre-Registro), para mostrar "1/12"
        opContexto.numeroCuotasPlan = parseInt(r.numeroCuotasPlan, 10) || 0;
        const bs = window.formatoBs;

        const esc = function(t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
        const nota = function(clase, icono, texto) {
            return '<div class="gp-nota ' + clase + ' mb-0"><i class="fa ' + icono + '"></i><span>' + texto + '</span></div>';
        };

        if (!r.tienePlan) {
            // Normalmente Plan Grupal en Pre-Registro: se arma con el botón "Plan Grupal" de la barra superior
            $('#ordenPagoContenido').html(nota('is-alerta', 'fa-exclamation-triangle',
                'Sin plan de pago: se define en Pre-Registro.'));
            return;
        }

        if (r.completado) {
            $('#ordenPagoContenido').html(nota('is-exito', 'fa-check-circle', 'Programa pagado en su totalidad.'));
            return;
        }

        if (orden) {
            // "2026-10-14 11:25:49" → "14/10/2026"
            const f = String(orden.FechaGeneracion || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
            const metaOrden = ['Generada ' + (f ? f[3] + '/' + f[2] + '/' + f[1] : esc(orden.FechaGeneracion))];
            if (orden.NumeroCuentaDeposito) metaOrden.push('Cuenta ' + esc(orden.NumeroCuentaDeposito));
            if (orden.ModulosCubiertos) metaOrden.push(esc(orden.ModulosCubiertos));

            // Orden que paga varias cuotas juntas: se dice cuáles
            if ((parseInt(orden.CuotasCubiertas, 10) || 1) > 1) {
                metaOrden.unshift(esc(textoCuotas(orden.NumeroCuota, orden.CuotasCubiertas, opContexto.numeroCuotasPlan)));
            }
            $('#ordenPagoContenido').html(
                '<div class="op-form">' +
                    '<div class="op-cab is-pendiente">' +
                        '<div>' +
                            '<div class="op-cab-titulo">Orden N° ' + esc(orden.NumeroOrden) + ' ' + window.chipEstadoPago('PENDIENTE') + '</div>' +
                            '<div class="op-cab-meta">' + metaOrden.join(' &middot; ') + '</div>' +
                        '</div>' +
                        '<div class="op-cab-monto">' + bs(orden.MontoTotal) + '</div>' +
                    '</div>' +
                    '<div class="op-pie">' +
                        '<button type="button" class="btn btn-link text-danger btn-abrir-anular" id="btnAnularOrdenCuota" data-caja="#cajaAnularCuota">Anular orden</button>' +
                        window.botonEliminarOrden('#cajaEliminarCuota') +
                        // Tesoro dio un voucher por cada cuota de una orden que cubre varias
                        ((parseInt(orden.CuotasCubiertas, 10) || 1) > 1
                            ? '<button type="button" class="btn btn-link btn-abrir-extraviado btn-abrir-separar" data-caja="#cajaSepararCuota">Separar en cuotas</button>'
                            : '') +
                        // El estudiante pagó pero perdió el voucher: se aparta para poder generar la siguiente
                        '<button type="button" class="btn btn-link mr-auto btn-abrir-extraviado" data-caja="#cajaExtraviadoCuota">Voucher por validar</button>' +
                        '<button type="button" class="btn btn-outline-secondary" id="btnReimprimirOrdenCuota" ' +
                            'data-id="' + orden.IdOrdenPago + '" data-monto="' + orden.MontoTotal + '" ' +
                            'data-nombre-factura="' + esc(orden.NombreFactura || '') + '" data-nit-ci="' + esc(orden.NitCiFactura || '') + '" ' +
                            'data-numero-cuenta="' + esc(orden.NumeroCuentaDeposito || '') + '" data-firma="' + esc(orden.Firma || '') + '" ' +
                            'data-numero-cuota="' + (parseInt(orden.NumeroCuota, 10) || opContexto.numeroCuotaActual) + '" ' +
                            'data-cuotas="' + (parseInt(orden.CuotasCubiertas, 10) || 1) + '" ' +
                            'data-numero-orden="' + esc(orden.NumeroOrden || '') + '">' +
                            '<i class="fa fa-print"></i> Reimprimir' +
                        '</button>' +
                        '<button type="button" class="btn btn-primary btn-ir-cuotas-programa">Registrar voucher</button>' +
                    '</div>' +
                    window.cajaAnularOrden('cajaAnularCuota', orden.IdOrdenPago) +
                    window.cajaEliminarOrden('cajaEliminarCuota', orden.IdOrdenPago, 'cajaAnularCuota') +
                    window.cajaVoucherExtraviado('cajaExtraviadoCuota', orden.IdOrdenPago) +
                    cajaSepararOrden(orden, r, montosPropios) +
                '</div>'
            );
            if (notaEspera) $('#ordenPagoContenido').prepend(notaEspera);
            return;
        }

        // Tope de la orden: el saldo menos lo que está en órdenes con voucher extraviado
        const saldoPendiente = parseFloat(r.disponibleOrden != null ? r.disponibleOrden : r.saldoPendiente) || 0;
        if (saldoPendiente <= 0) {
            $('#ordenPagoContenido').html(notaEspera + nota('is-neutra', 'fa-info-circle',
                'No hay otra cuota que generar.'));
            return;
        }

        // Monto sugerido: la cuota pactada en Pre-Registro (la última cuota, todo el
        // saldo); en planes sin monto pactado, el saldo repartido entre las cuotas que
        // faltan; sin número de cuotas definido, el saldo completo
        const cuotasPlan = parseInt(r.numeroCuotasPlan, 10) || 0;
        const cuotasRestantes = cuotasPlan > 0 ? cuotasPlan - (opContexto.numeroCuotaActual - 1) : 0;
        const montoCuotaPlan = parseFloat(r.montoCuotaPlan) || 0;
        // Monto de pagar N cuotas juntas en una sola orden: cada una con el monto de la
        // cuota (la última del plan, todo lo que falta). Con N = 1 es la cuota sugerida.
        // Monto de cada cuota que falta, en orden (la última del plan, todo lo que queda)
        const montosCuotas = [];
        (function() {
            let queda = saldoPendiente;
            const n = Math.max(1, cuotasRestantes);
            for (let i = 0; i < n && queda > 0.004; i++) {
                const restantes = cuotasRestantes - i;
                // Monto propio de esta cuota, cambiado en Plan de pagos (2026-12-17)
                const propio = parseFloat(montosPropios[opContexto.numeroCuotaActual + i]) || 0;
                const monto = restantes <= 1
                    ? queda
                    : propio > 0 ? Math.min(propio, queda)
                    : (montoCuotaPlan > 0
                        ? Math.min(montoCuotaPlan, queda)
                        : Math.min(Math.round((saldoPendiente / cuotasRestantes) * 100) / 100, queda));
                montosCuotas.push(Math.round(monto * 100) / 100);
                queda = Math.round((queda - monto) * 100) / 100;
            }
        })();
        // Pagar N cuotas juntas en una sola orden = la suma de las N siguientes
        opContexto.montoDeCuotas = function(n) {
            return Math.round(montosCuotas.slice(0, n).reduce(function(a, b) { return a + b; }, 0) * 100) / 100;
        };
        const montoSugerido = opContexto.montoDeCuotas(1);
        opContexto.saldoPendiente = saldoPendiente;
        opContexto.cuotasCubiertas = 1;
        opContexto.cuotasRestantes = cuotasRestantes;

        const textoCuota = '<span id="opTextoCuota">Cuota ' + opContexto.numeroCuotaActual + (cuotasPlan ? ' de ' + cuotasPlan : '') + '</span>';
        // Cuotas por pagar: las que siguen, una por línea (Cuota 3, Cuota 4...) con su monto.
        // Se marcan las que se pagan en esta orden; van siempre seguidas desde la siguiente.
        // Solo con N° de cuotas en el plan y si falta más de una.
        let filasCuotas = '';
        montosCuotas.forEach(function(monto, i) {
            const numero = opContexto.numeroCuotaActual + i;
            filasCuotas += '<label class="op-cuota-item' + (i === 0 ? ' is-marcada' : '') + '">' +
                '<input type="checkbox" class="op-chk-cuota" value="' + (i + 1) + '"' + (i === 0 ? ' checked disabled' : '') + '>' +
                '<span class="op-cuota-num">Cuota ' + numero + '</span>' +
                '<span class="op-cuota-monto">' + bs(monto) + '</span>' +
            '</label>';
        });
        const selectorCuotas = montosCuotas.length > 1
            ? '<div class="col-12 form-group">' +
                  '<label class="gp-label mb-1">Cuotas por pagar <small class="text-muted font-weight-normal">· marque las que paga</small></label>' +
                  '<div class="op-cuotas-lista" id="opCuotasLista">' + filasCuotas + '</div>' +
              '</div>'
            : '';
        // Atajos de monto: solo si la cuota sugerida no es ya todo el saldo
        const atajos = montoSugerido < saldoPendiente
            ? '<button type="button" class="op-atajo" data-monto="' + montoSugerido.toFixed(2) + '" data-cuotas="1">Cuota ' + bs(montoSugerido) + '</button>' +
              '<button type="button" class="op-atajo" data-monto="' + saldoPendiente.toFixed(2) + '" data-cuotas="' + Math.max(1, montosCuotas.length) + '">Todo el saldo</button>'
            : '';

        // Línea con el valor actual y "Cambiar" para abrir los campos (ya vienen llenos)
        const plegable = function(etiqueta, idResumen, resumen, idCuerpo, cuerpo) {
            return '<div class="op-plegable">' +
                '<button type="button" class="op-plegable-cab" data-target="#' + idCuerpo + '">' +
                    '<span>' + etiqueta + ': <strong id="' + idResumen + '">' + resumen + '</strong></span>' +
                    '<span class="op-plegable-accion">Cambiar</span>' +
                '</button>' +
                '<div class="op-plegable-cuerpo" id="' + idCuerpo + '" style="display:none;">' + cuerpo + '</div>' +
            '</div>';
        };

        const html =
            '<div class="op-form">' +
                '<div class="op-cab">' +
                    '<div class="op-cab-titulo">Nueva orden &middot; ' + textoCuota + '</div>' +
                    // Con órdenes de voucher extraviado, el tope es lo que falta pedir (no el saldo)
                    '<div class="op-cab-meta">' + (montoEnEspera > 0 ? 'Por pedir ' : 'Saldo ') + bs(saldoPendiente) + '</div>' +
                '</div>' +

                '<div class="op-cuerpo">' +
                    '<div class="row">' +
                        selectorCuotas +
                        '<div class="col-md-6 form-group">' +
                            '<label class="gp-label" for="opMontoCuota">Monto</label>' +
                            '<div class="gp-monto-input">' +
                                '<span>Bs.</span>' +
                                '<input type="number" id="opMontoCuota" min="0.01" max="' + saldoPendiente.toFixed(2) + '" step="0.01" value="' + montoSugerido.toFixed(2) + '">' +
                            '</div>' +
                            (atajos ? '<div class="op-atajos">' + atajos + '</div>' : '') +
                            '<div id="opMontoAviso" class="op-aviso-monto" style="display:none;"></div>' +
                        '</div>' +
                        '<div class="col-md-6 form-group">' +
                            '<label class="gp-label" for="opCuentaPago">Cuenta de depósito</label>' +
                            '<select class="form-control" id="opCuentaPago">' +
                                '<option value="">Cargando cuentas...</option>' +
                            '</select>' +
                        '</div>' +
                        '<div class="col-md-6 form-group">' +
                            '<label class="gp-label" for="opFirma">Responsable de la firma <span class="gp-req">*</span></label>' +
                            '<div class="input-group">' +
                                '<select class="form-control" id="opFirma">' +
                                    '<option value="">Cargando...</option>' +
                                '</select>' +
                                '<div class="input-group-append">' +
                                    '<button type="button" class="btn btn-outline-secondary" id="opBtnAgregarFirmante" title="Agregar nuevo nombre">' +
                                        '<i class="fa fa-plus"></i>' +
                                    '</button>' +
                                '</div>' +
                            '</div>' +
                            // Caja en línea (no SweetAlert): un popup con <input> lanzado sobre un
                            // modal de Bootstrap ya abierto queda visible pero no recibe el foco del
                            // teclado (el modal se lo roba de vuelta), igual que en "Anular orden".
                            '<div id="opNuevoFirmanteBox" class="input-group input-group-sm mt-1" style="display:none;">' +
                                '<input type="text" class="form-control form-control-sm" id="opNuevoFirmanteNombre" placeholder="Nombre completo">' +
                                '<div class="input-group-append">' +
                                    '<button type="button" class="btn btn-success" id="opBtnGuardarFirmante" title="Guardar"><i class="fa fa-check"></i></button>' +
                                    '<button type="button" class="btn btn-outline-secondary" id="opBtnCancelarFirmante" title="Cancelar"><i class="fa fa-times"></i></button>' +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        // Factura a la vista (antes plegada): viene con los datos del estudiante y
                        // se puede poner a nombre de otra persona o empresa
                        '<div class="col-md-6 form-group">' +
                            '<label class="gp-label" for="opNombreFactura">Factura a nombre de</label>' +
                            '<input type="text" class="form-control" id="opNombreFactura" maxlength="200" placeholder="Nombre o razón social" value="' + esc(opContexto.estudianteNombre || '') + '">' +
                        '</div>' +
                        '<div class="col-md-6 form-group">' +
                            '<label class="gp-label" for="opNitCiFactura">NIT / C.I.</label>' +
                            '<input type="text" class="form-control" id="opNitCiFactura" maxlength="50" placeholder="NIT o C.I." value="' + esc(opContexto.estudianteCi || '') + '">' +
                        '</div>' +
                    '</div>' +

                    // Fechas, factura y módulos ya vienen llenos; solo se abren para cambiarlos
                    plegable('Fechas', 'opFechasResumen', resumenFechas(fechaHoy(), fechaPorDefectoVencimiento()), 'opFechasCuerpo',
                        '<div class="row">' +
                            // Fecha de la orden: hoy y bloqueada; con la casilla se puede cambiar
                            '<div class="col-md-6 form-group mb-md-0">' +
                                '<label class="gp-label" for="opFechaOrden">Fecha de la orden</label>' +
                                '<input type="date" class="form-control" id="opFechaOrden" value="' + fechaHoy() + '" max="' + fechaHoy() + '" readonly>' +
                                '<div class="custom-control custom-checkbox mt-1">' +
                                    '<input type="checkbox" class="custom-control-input" id="opChkModificarFecha">' +
                                    '<label class="custom-control-label small" for="opChkModificarFecha">Modificar fecha</label>' +
                                '</div>' +
                            '</div>' +
                            '<div class="col-md-6 form-group mb-0">' +
                                '<label class="gp-label" for="opFechaVencimiento">Fecha límite</label>' +
                                '<input type="date" class="form-control" id="opFechaVencimiento" value="' + fechaPorDefectoVencimiento() + '">' +
                            '</div>' +
                        '</div>') +
                    // Solo para control: no cambia el monto ni la orden impresa
                    plegable('Módulo(s)', 'opModulosResumen', 'cargando...', 'opModulosCuerpo',
                        '<div id="opModulosCuota" class="op-modulos-cuota"><span class="text-muted"><i class="fa fa-spinner fa-spin"></i> Cargando módulos...</span></div>') +
                '</div>' +

                '<div class="op-pie">' +
                    '<button type="button" class="btn btn-primary" id="opBtnGenerarOrden">Generar orden de pago</button>' +
                '</div>' +
            '</div>';

        $('#ordenPagoContenido').html(notaEspera + html);
        cargarOpcionesCuentaPago();
        // Se preselecciona la última firma usada (en este navegador)
        cargarOpcionesFirmante(localStorage.getItem('opUltimaFirma') || '');
        cargarModulosCuota();
    }

    // ---- Interacción del formulario nuevo ----

    // "Cuotas por pagar": se marcan las cuotas que paga esta orden. Van seguidas desde la
    // siguiente: marcar la Cuota 5 marca también la 4; desmarcar la 4 quita la 5. El monto
    // sube solo (suma de las marcadas) y se proponen la fecha y los módulos del calendario.
    function elegirCantidadCuotas(n) {
        const $chks = $('#opCuotasLista .op-chk-cuota');
        n = Math.min(Math.max(1, n), Math.max(1, $chks.length));
        $chks.each(function(i) {
            const marcada = i < n;
            $(this).prop('checked', marcada).closest('.op-cuota-item').toggleClass('is-marcada', marcada);
        });
        const cambio = opContexto.cuotasCubiertas !== n;
        opContexto.cuotasCubiertas = n;
        $('#opTextoCuota').text(textoCuotas(opContexto.numeroCuotaActual, n, opContexto.numeroCuotasPlan));
        $('#opMontoCuota').val(opContexto.montoDeCuotas(n).toFixed(2)).trigger('input');
        if (cambio) cargarModulosCuota();
    }
    $(document).on('change', '#opCuotasLista .op-chk-cuota', function() {
        const posicion = parseInt($(this).val(), 10) || 1;
        elegirCantidadCuotas(this.checked ? posicion : posicion - 1);
    });

    // Atajos de monto (cuota sugerida / todo el saldo)
    $(document).on('click', '#ordenPagoContenido .op-atajo', function() {
        // "Cuota" = solo la siguiente; "Todo el saldo" = todas las que faltan (la lista las marca)
        if ($('#opCuotasLista').length) {
            elegirCantidadCuotas(parseInt($(this).data('cuotas'), 10) || 1);
        }
        $('#opMontoCuota').val($(this).data('monto')).trigger('input');
    });

    // Atajo activo y aviso si el monto no es válido
    $(document).on('input', '#opMontoCuota', function() {
        const monto = parseFloat($(this).val()) || 0;
        const saldo = opContexto.saldoPendiente || 0;
        $('#ordenPagoContenido .op-atajo').each(function() {
            $(this).toggleClass('is-activo', Math.abs(parseFloat($(this).data('monto')) - monto) < 0.005);
        });
        const aviso = monto <= 0 ? 'Ingrese un monto mayor a 0'
            : (monto > saldo + 0.005 ? 'El monto supera el saldo pendiente (' + window.formatoBs(saldo) + ')' : '');
        $('#opMontoAviso').text(aviso).toggle(!!aviso);
        $('#opBtnGenerarOrden').prop('disabled', !!aviso);
    });

    // Abrir/cerrar los plegables del paso 3
    $(document).on('click', '#ordenPagoContenido .op-plegable-cab', function() {
        const $cab = $(this);
        $($cab.data('target')).slideToggle(150);
        $cab.toggleClass('is-abierto');
    });

    // "hoy · vence 06/12/2026": resumen de la línea plegable de fechas
    function resumenFechas(fechaOrden, fechaVence) {
        const dmy = function(f) { return String(f || '').split('-').reverse().join('/'); };
        return (fechaOrden === fechaHoy() ? 'hoy' : dmy(fechaOrden)) + (fechaVence ? ' &middot; vence ' + dmy(fechaVence) : '');
    }
    $(document).on('change input', '#opFechaOrden, #opFechaVencimiento', function() {
        $('#opFechasResumen').html(resumenFechas($('#opFechaOrden').val(), $('#opFechaVencimiento').val()));
    });

    // El resumen de módulos sigue las casillas marcadas
    function actualizarResumenModulos() {
        const codigos = $('#opModulosCuota .op-chk-modulo:checked:not(:disabled)').map(function() {
            return $(this).data('codigo');
        }).get();
        $('#opModulosResumen').text(codigos.length ? codigos.join(', ') : 'ninguno');
    }
    $(document).on('change', '#opModulosCuota .op-chk-modulo', actualizarResumenModulos);

    // ========================================
    // Módulos del programa para marcar a cuál(es) corresponde la cuota. Los que ya
    // tienen una orden vigente (pagada o pendiente) se muestran marcados y bloqueados.
    // Se sugiere el siguiente módulo sin cuota.
    // ========================================
    function cargarModulosCuota() {
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            method: 'POST',
            dataType: 'json',
            data: { accion: 'modulosParaCuota', idinscripcion: opContexto.idInscripcion, programaID: opContexto.programaID, numeroCuota: opContexto.numeroCuotaActual, cantidad: opContexto.cuotasCubiertas || 1 },
            success: function(resp) {
                const $cont = $('#opModulosCuota');
                if (!resp || !resp.success || !resp.modulos.length) {
                    $cont.html('<span class="text-muted">El programa no tiene módulos registrados.</span>');
                    $('#opModulosResumen').text('sin módulos');
                    return;
                }
                const esc = function(t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
                // Con calendario de pagos del programa (página Plan de pagos): se proponen sus
                // módulos y su fecha límite, aunque ya haya pasado (la orden sale vencida)
                const segunPlan = resp.segunPlan || null;
                if (segunPlan && segunPlan.vence) {
                    $('#opFechaVencimiento').val(segunPlan.vence).trigger('change');
                    if (!$('#opAvisoCalendario').length) {
                        $('#opFechaVencimiento').after('<small id="opAvisoCalendario" class="form-text text-muted">Según el calendario de pagos del programa</small>');
                    }
                }
                // Sin calendario: se sugiere un módulo libre por cada cuota que paga la orden
                let porSugerir = segunPlan ? 0 : (opContexto.cuotasCubiertas || 1);
                let html = '';
                const vistos = {};
                resp.modulos.forEach(function(m) {
                    // Un módulo con varias órdenes llega repetido: se muestra una vez
                    if (vistos[m.Idmodulo]) return;
                    vistos[m.Idmodulo] = true;
                    const cubierto = !!m.NumeroOrden;
                    let marcar = cubierto || (segunPlan && segunPlan.modulos.indexOf(parseInt(m.Idmodulo, 10)) >= 0);
                    if (!cubierto && porSugerir > 0) {
                        marcar = true;
                        porSugerir--;
                    }
                    const estado = !cubierto ? ''
                        : ' <small class="' + (m.EstadoOrden === 'CONFIRMADO' ? 'text-success' : 'text-warning') + '">(' +
                            (m.EstadoOrden === 'CONFIRMADO' ? 'pagada' : (m.EstadoOrden === 'VENCIDO' ? 'vencida' : 'pendiente')) +
                            ' · ' + esc(m.NumeroOrden) + ')</small>';
                    html += '<label class="op-modulo' + (cubierto ? ' is-cubierto' : '') + '" title="' + esc(m.Nombre) + '">' +
                        '<input type="checkbox" class="op-chk-modulo" value="' + parseInt(m.Idmodulo, 10) + '" data-codigo="' + esc(m.Codigo) + '"' +
                            (marcar ? ' checked' : '') + (cubierto ? ' disabled' : '') + '>' +
                        '<span><strong>' + esc(m.Codigo) + '</strong> ' + esc(m.Nombre) + estado + '</span>' +
                    '</label>';
                });
                $cont.html(html);
                actualizarResumenModulos();
            },
            error: function() {
                $('#opModulosCuota').html('<span class="text-muted">No se pudieron cargar los módulos (la orden se puede generar igual).</span>');
                $('#opModulosResumen').text('no se pudieron cargar');
            }
        });
    }

    // ========================================
    // Cuenta bancaria a la que el estudiante debe depositar: cuentas del propio
    // programa de tipo CUOTAS (catálogo administrado desde Programas > Cuentas).
    // Se imprime en la sección "DATOS PARA DEPÓSITO EN BANCO" de la orden en PDF.
    // ========================================
    function cargarOpcionesCuentaPago() {
        $.ajax({
            url: 'ajax/programacuenta.ajax.php',
            type: 'POST',
            data: { accion: 'listarOptionsHtml', ProgramaID: opContexto.programaID, TipoCuenta: 'CUOTAS' },
            success: function(html) {
                $('#opCuentaPago').html(html);
                // Si falta la cuenta de cuotas, se registra aquí mismo (cuenta-rapida.js)
                if (window.CuentaRapida) CuentaRapida.preparar('#opCuentaPago', opContexto.programaID, 'CUOTAS');
            },
            error: function() {
                $('#opCuentaPago').html('<option value="">No se pudieron cargar las cuentas</option>');
            }
        });
    }

    // ========================================
    // Responsable de la Firma: catálogo de nombres (no es el usuario que generó la
    // orden en el sistema, ese se captura solo del lado del servidor). El nombre
    // elegido aquí es el que se imprime junto a la línea de firma en el PDF.
    // ========================================
    function cargarOpcionesFirmante(seleccionar) {
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'listarFirmantes' },
            dataType: 'json',
            success: function(resp) {
                const firmantes = (resp && resp.success) ? resp.firmantes : [];
                let opciones = '<option value="">-- Seleccione --</option>';
                firmantes.forEach(function(f) {
                    opciones += '<option value="' + f.Nombre + '">' + f.Nombre + '</option>';
                });
                $('#opFirma').html(opciones);
                if (seleccionar) {
                    $('#opFirma').val(seleccionar);
                }
            },
            error: function() {
                $('#opFirma').html('<option value="">No se pudieron cargar los nombres</option>');
            }
        });
    }

    // Agregar un nuevo nombre al catálogo de firmantes: se abre una caja en línea
    // (no un popup de SweetAlert) para no chocar con el foco del modal de Bootstrap
    // ya abierto (ver comentario más arriba, junto al HTML de #opNuevoFirmanteBox).
    $(document).on('change', '#opFirma', function() {
        $(this).toggleClass('is-invalid', !$(this).val());
    });

    $(document).on('click', '#opBtnAgregarFirmante', function() {
        $('#opNuevoFirmanteBox').show();
        $('#opNuevoFirmanteNombre').val('').focus();
    });

    $(document).on('click', '#opBtnCancelarFirmante', function() {
        $('#opNuevoFirmanteBox').hide();
        $('#opNuevoFirmanteNombre').val('');
    });

    $(document).on('keydown', '#opNuevoFirmanteNombre', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#opBtnGuardarFirmante').click();
        } else if (e.key === 'Escape') {
            $('#opBtnCancelarFirmante').click();
        }
    });

    $(document).on('click', '#opBtnGuardarFirmante', function() {
        const nombre = ($('#opNuevoFirmanteNombre').val() || '').trim();
        if (!nombre) {
            $('#opNuevoFirmanteNombre').focus();
            return;
        }

        const $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'registrarFirmante', nombre: nombre },
            dataType: 'json',
            success: function(resp) {
                $btn.prop('disabled', false);
                if (resp.success) {
                    cargarOpcionesFirmante(resp.nombre);
                    $('#opNuevoFirmanteBox').hide();
                    $('#opNuevoFirmanteNombre').val('');
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: resp.mensaje || 'No se pudo agregar el nombre' });
                }
            },
            error: function() {
                $btn.prop('disabled', false);
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo agregar el nombre' });
            }
        });
    });

    // Al desmarcar "Modificar fecha" la fecha de la orden vuelve a hoy
    $(document).on('change', '#opChkModificarFecha', function() {
        $('#opFechaOrden').prop('readonly', !this.checked);
        if (this.checked) {
            $('#opFechaOrden').trigger('focus');
        } else {
            $('#opFechaOrden').val(fechaHoy()).trigger('change');
        }
    });

    $(document).on('click', '#opBtnGenerarOrden', function() {
        const firma = $('#opFirma').val() || '';
        const nombreFactura = ($('#opNombreFactura').val() || '').trim();
        const nitCiFactura = ($('#opNitCiFactura').val() || '').trim();
        const programaCuentaID = $('#opCuentaPago').val() || '';
        const numeroCuentaDeposito = $('#opCuentaPago option:selected').data('numero') || '';
        const fechaVencimiento = $('#opFechaVencimiento').val() || '';
        const monto = parseFloat($('#opMontoCuota').val());
        const fechaOrden = $('#opFechaOrden').val() || '';

        if (!monto || monto <= 0) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Ingrese un monto válido para la cuota' });
            return;
        }
        // Nombre y NIT / C.I. de la factura pueden ir vacíos: la orden los imprime en blanco
        if (!fechaOrden || fechaOrden > fechaHoy()) {
            Swal.fire({ icon: 'warning', title: 'Atención', text: 'Ingrese una fecha de orden válida (no puede ser posterior a hoy)' });
            return;
        }

        // Sin responsable de la firma se pregunta antes: elegirlo o generar sin nombre
        // (la línea de firma sale con "FIRMA COORDINADOR(A) / RESPONSABLE")
        if (!firma && !$(this).data('sinFirmaAceptada')) {
            const $boton = $(this);
            $('#opFirma').addClass('is-invalid');
            Swal.fire({
                type: 'warning', // SweetAlert2 v8
                title: 'Seleccione el responsable de la firma',
                text: 'La orden no tiene un nombre para la línea de firma.',
                showCancelButton: true,
                confirmButtonText: 'Seleccionar responsable',
                cancelButtonText: 'Generar de todas formas',
                reverseButtons: true
            }).then(function(result) {
                if (result.value) {
                    $('#opFirma').trigger('focus');
                } else if (result.dismiss === Swal.DismissReason.cancel) {
                    $boton.data('sinFirmaAceptada', true).trigger('click');
                }
            });
            return;
        }
        $(this).removeData('sinFirmaAceptada');

        // Antes de generar: resumen para verificar monto, N° de cuota, programa y cuenta
        const esc = function(t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
        const cuentaTexto = programaCuentaID ? $('#opCuentaPago option:selected').text().trim() : '';
        const programaTexto = (opContexto.programaNombre || '') +
            (opContexto.version && String(opContexto.version).toUpperCase() !== 'V-1' ? ' (' + opContexto.version + ')' : '');
        const fila = function(etiqueta, valor) {
            return '<tr><th style="padding:6px 10px;color:#64748b;font-weight:600;white-space:nowrap;vertical-align:top;">' + etiqueta + '</th>' +
                '<td style="padding:6px 10px;">' + valor + '</td></tr>';
        };
        const resumen = '<table style="width:100%;text-align:left;font-size:14px;border-collapse:collapse;">' +
            fila('Monto', '<strong style="font-size:20px;color:#1e3c72;">' + window.formatoBs(monto) + '</strong>') +
            fila((opContexto.cuotasCubiertas || 1) > 1 ? 'Cuotas' : 'Cuota',
                '<strong>' + esc(etiquetaCuota(opContexto.numeroCuotaActual, opContexto.numeroCuotasPlan, opContexto.cuotasCubiertas)) + '</strong>' +
                ((opContexto.cuotasCubiertas || 1) > 1 ? '' : ' (N° ' + opContexto.numeroCuotaActual + ')')) +
            fila('Fecha', esc(fechaOrden.split('-').reverse().join('/'))) +
            fila('Programa', esc(programaTexto)) +
            fila('Cuenta', cuentaTexto
                ? esc(cuentaTexto)
                : '<span style="color:#b7791f;">Sin cuenta de cuotas elegida' +
                  (opContexto.numeroTramite ? ': se imprimirá la cuenta auxiliar ' + esc(opContexto.numeroTramite) : '') + '</span>') +
            fila('Firma', firma ? esc(firma) : '<span style="color:#b7791f;">Sin responsable de la firma</span>') +
            '</table>';

        Swal.fire({
            type: 'question', // SweetAlert2 v8
            title: 'Verifique la orden de pago',
            html: resumen,
            showCancelButton: true,
            confirmButtonText: '<i class="fa fa-file-invoice"></i> Sí, generar',
            cancelButtonText: 'Revisar',
            reverseButtons: true
        }).then(function(result) {
            if (!result.value) return; // SweetAlert2 v8: no tiene isConfirmed
            generarOrdenCuota();
        });

        function generarOrdenCuota() {
        if (firma) localStorage.setItem('opUltimaFirma', firma);
        const $btn = $('#opBtnGenerarOrden');
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Generando...');

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: {
                accion: 'registrarOrdenPagoCuotaPrograma',
                estudianteID: opContexto.estudianteID,
                idinscripcion: opContexto.idInscripcion,
                programaID: opContexto.programaID,
                programaCuentaID: programaCuentaID,
                montoTotal: monto,
                firma: firma,
                nombreFactura: nombreFactura,
                nitCiFactura: nitCiFactura,
                fechaVencimiento: fechaVencimiento,
                fechaGeneracion: fechaOrden,
                // Cuotas del plan que paga esta orden (2 o más = juntas en un solo depósito)
                cuotasCubiertas: opContexto.cuotasCubiertas || 1,
                // Solo los módulos elegidos ahora (los bloqueados ya tienen su cuota)
                modulos: $('#opModulosCuota .op-chk-modulo:checked:not(:disabled)').map(function() { return this.value; }).get()
            },
            dataType: 'json',
            success: function(resp) {
                if (resp.success) {
                    Swal.fire({ icon: 'success', title: 'Orden generada', text: 'N° ' + resp.numeroOrden, timer: 1800, showConfirmButton: false })
                        .then(function() {
                            imprimirOrdenPagoOficial({
                                estudianteID: opContexto.estudianteID,
                                programaNombre: opContexto.programaNombre,
                                version: opContexto.version,
                                numeroTramite: opContexto.numeroTramite,
                                montoTotal: monto,
                                nombreFactura: nombreFactura,
                                nitCiFactura: nitCiFactura,
                                numeroCuentaDeposito: numeroCuentaDeposito,
                                numeroCuota: opContexto.numeroCuotaActual,
                                totalCuotas: opContexto.numeroCuotasPlan,
                                cuotasCubiertas: opContexto.cuotasCubiertas || 1,
                                firma: firma,
                                numeroOrden: resp.numeroOrden
                            });
                            window.cargarOrdenPagoModulos(opContexto);
                            if (typeof window.cargarCuotasPrograma === 'function') {
                                window.cargarCuotasPrograma(opContexto.programaID);
                            }
                        });
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: resp.mensaje || 'No se pudo generar la orden de pago' });
                    $btn.prop('disabled', false).html('Generar orden de pago');
                }
            },
            error: function() {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo generar la orden de pago' });
                $btn.prop('disabled', false).html('Generar orden de pago');
            }
        });
        }
    });

    $(document).on('click', '#btnReimprimirOrdenCuota', function() {
        const $this = $(this);
        imprimirOrdenPagoOficial({
            estudianteID: opContexto.estudianteID,
            programaNombre: opContexto.programaNombre,
            version: opContexto.version,
            numeroTramite: opContexto.numeroTramite,
            montoTotal: $this.data('monto'),
            nombreFactura: $this.data('nombre-factura'),
            nitCiFactura: $this.data('nit-ci'),
            numeroCuentaDeposito: $this.data('numero-cuenta'),
            numeroCuota: parseInt($this.data('numero-cuota'), 10) || opContexto.numeroCuotaActual,
            totalCuotas: opContexto.numeroCuotasPlan,
            cuotasCubiertas: parseInt($this.data('cuotas'), 10) || 1,
            firma: $this.data('firma'),
            numeroOrden: $this.data('numero-orden')
        });
    });

    // Botón "Registrar voucher" en la tarjeta de orden pendiente: salta a la pestaña de cuotas
    $(document).on('click', '.btn-ir-cuotas-programa', function(e) {
        e.preventDefault(); // también es un enlace dentro del aviso de voucher extraviado
        $('#tab-pago-modulos-link').tab('show');
    });

    // Botón "Anular orden": cancela la orden de pago pendiente (baja lógica, Estado=ANULADO)
    // para poder generar una nueva con el monto/cuenta correctos. Reutiliza la misma acción
    // que usa Pre-Registro para anular una orden de matrícula: solo filtra por IdOrdenPago +
    // Estado=PENDIENTE, así que aplica igual a las órdenes de cuota del programa y a las de
    // clínica. Desde aquí el motivo es obligatorio (se guarda con quién y cuándo).
    //
    // Caja EN LÍNEA, sin SweetAlert2: un popup lanzado desde DENTRO de un modal de Bootstrap
    // ya abierto puede no responder al clic ni recibir el teclado (igual que "Voucher por validar").
    window.cajaAnularOrden = function(idCaja, idOrdenPago) {
        return '<div class="vx-caja vx-caja-anular" id="' + idCaja + '" style="display:none;">' +
            '<div class="vx-caja-cab"><i class="fa fa-ban"></i> Anular orden</div>' +
            '<div class="vx-caja-cuerpo">' +
                '<label class="gp-label" for="' + idCaja + 'Motivo">Motivo de la anulación <span class="gp-req">*</span></label>' +
                '<textarea class="form-control vx-motivo an-motivo" id="' + idCaja + 'Motivo" rows="2" maxlength="255" ' +
                    'placeholder="Ej.: Monto equivocado; se generará una orden nueva"></textarea>' +
                '<div class="vx-nota">No se puede deshacer. Después podrá generar otra orden.</div>' +
                '<div class="vx-aviso" style="display:none;"></div>' +
                '<div class="vx-pie">' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary btn-cerrar-anular">Cancelar</button>' +
                    '<button type="button" class="btn btn-sm btn-danger btn-confirmar-anular" data-id="' + idOrdenPago + '">Anular orden</button>' +
                '</div>' +
            '</div>' +
        '</div>';
    };

    // Botón "Eliminar" (solo ADM): borra de la base la orden que aún no se validó (no
    // queda como anulada). Misma caja en línea; al terminar recarga la pestaña con el
    // mismo evento que "Anular orden" (idRecarga = id de la caja de anular de esa pestaña).
    window.botonEliminarOrden = function(selectorCaja) {
        if (!window.esAdminOrdenes) return '';
        return '<button type="button" class="btn btn-link text-danger btn-abrir-anular btn-abrir-eliminar" data-caja="' + selectorCaja + '" ' +
            'title="Borrar la orden por completo (aún no se validó)"><i class="fa fa-trash-alt"></i> Eliminar</button>';
    };
    window.cajaEliminarOrden = function(idCaja, idOrdenPago, idRecarga) {
        if (!window.esAdminOrdenes) return '';
        return '<div class="vx-caja vx-caja-anular vx-caja-eliminar" id="' + idCaja + '" style="display:none;">' +
            '<div class="vx-caja-cab"><i class="fa fa-trash-alt"></i> Eliminar orden</div>' +
            '<div class="vx-caja-cuerpo">' +
                '<div class="vx-nota">La orden se <strong>borra por completo</strong> (no queda como anulada) y no se puede deshacer. ' +
                    'Si el estudiante ya pagó con esta orden, no la elimine: registre el voucher.</div>' +
                '<div class="vx-aviso" style="display:none;"></div>' +
                '<div class="vx-pie">' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary btn-cerrar-anular">Cancelar</button>' +
                    '<button type="button" class="btn btn-sm btn-danger btn-confirmar-eliminar" data-id="' + idOrdenPago + '" data-recarga="' + idRecarga + '">Sí, eliminar</button>' +
                '</div>' +
            '</div>' +
        '</div>';
    };
    $(document).on('click', '.btn-confirmar-eliminar', function() {
        const $btn = $(this);
        const $caja = $btn.closest('.vx-caja');
        const $aviso = $caja.find('.vx-aviso').hide();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Eliminando...');
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            dataType: 'json',
            data: { accion: 'eliminarOrdenPendiente', idOrdenPago: $btn.data('id') },
            success: function(resp) {
                if (!resp.success) {
                    $aviso.text(resp.mensaje || 'No se pudo eliminar la orden').show();
                    $btn.prop('disabled', false).html('Sí, eliminar');
                    return;
                }
                $(document).trigger('orden-anulada', [$btn.data('recarga')]);
            },
            error: function() {
                $aviso.text('No se pudo eliminar la orden').show();
                $btn.prop('disabled', false).html('Sí, eliminar');
            }
        });
    });

    // ========================================
    // SEPARAR EN CUOTAS: la orden cubre varias cuotas pero Tesoro dio un voucher por cada
    // una. Queda una orden por cuota (la primera conserva el N° de orden) y los vouchers
    // se registran uno tras otro en "Cuotas del programa".
    // ========================================
    function cajaSepararOrden(orden, r, montosPropios) {
        const n = parseInt(orden.CuotasCubiertas, 10) || 1;
        if (n < 2) return '';
        const primera = parseInt(orden.NumeroCuota, 10) || 1;
        const centavos = function(m) { return Math.round((parseFloat(m) || 0) * 100); };
        const total = centavos(orden.MontoTotal);
        // Monto propuesto: el del plan, y la última toma lo que queda; si no cuadra, partes iguales
        let montos = [];
        let suma = 0;
        for (let i = 0; i < n - 1; i++) {
            montos.push(centavos(montosPropios[primera + i]) || centavos(r.montoCuotaPlan));
            suma += montos[i];
        }
        montos.push(total - suma);
        if (montos.some(function(m) { return m <= 0; })) {
            const parte = Math.floor(total / n);
            montos = montos.map(function(m, i) { return i < n - 1 ? parte : total - parte * (n - 1); });
        }
        return '<div class="vx-caja" id="cajaSepararCuota" data-total="' + total + '" style="display:none;">' +
            '<div class="vx-caja-cab"><i class="fa fa-columns"></i> Separar en ' + n + ' cuotas</div>' +
            '<div class="vx-caja-cuerpo">' +
                '<div class="form-row">' +
                    montos.map(function(m, i) {
                        return '<div class="col-6 col-md-4 mb-2">' +
                            '<label class="gp-label" for="sepMonto' + i + '">Cuota ' + (primera + i) + ' (Bs.)</label>' +
                            '<input type="number" class="form-control form-control-sm sep-monto" id="sepMonto' + i + '" min="0.01" step="0.01" value="' + (m / 100).toFixed(2) + '">' +
                        '</div>';
                    }).join('') +
                '</div>' +
                '<div class="vx-nota">Ponga el monto de cada voucher. La primera cuota conserva el N° de orden y las demás llevan -2, -3… ' +
                    'Después registre los vouchers uno por uno.</div>' +
                '<div class="vx-aviso" style="display:none;"></div>' +
                '<div class="vx-pie">' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary btn-cerrar-extraviado">Cancelar</button>' +
                    '<button type="button" class="btn btn-sm btn-primary btn-confirmar-separar" data-id="' + orden.IdOrdenPago + '">Separar</button>' +
                '</div>' +
            '</div>' +
        '</div>';
    }
    // La suma debe ser el total de la orden: avisa mientras se escribe
    function revisarMontosSeparar($caja) {
        let suma = 0;
        let validos = true;
        $caja.find('.sep-monto').each(function() {
            const m = Math.round((parseFloat(this.value) || 0) * 100);
            if (m <= 0) validos = false;
            suma += m;
        });
        const total = parseInt($caja.data('total'), 10);
        const texto = !validos ? 'El monto de cada cuota debe ser mayor a 0.'
            : suma !== total ? 'Las cuotas suman ' + window.formatoBs(suma / 100) + ' y la orden es de ' + window.formatoBs(total / 100) + '.'
            : '';
        $caja.find('.vx-aviso').text(texto).toggle(texto !== '');
        return texto === '';
    }
    $(document).on('input', '.sep-monto', function() {
        revisarMontosSeparar($(this).closest('.vx-caja'));
    });
    $(document).on('click', '.btn-confirmar-separar', function() {
        const $btn = $(this);
        const $caja = $btn.closest('.vx-caja');
        if (!revisarMontosSeparar($caja)) return;
        const fallo = function(mensaje) {
            $caja.find('.vx-aviso').text(mensaje || 'No se pudo separar la orden').show();
            $btn.prop('disabled', false).html('Separar');
        };
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Separando...');
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            dataType: 'json',
            data: {
                accion: 'separarOrdenCuotas',
                idOrdenPago: $btn.data('id'),
                montos: $caja.find('.sep-monto').map(function() { return this.value; }).get()
            },
            success: function(resp) {
                if (!resp.success) return fallo(resp.mensaje);
                // Recarga las dos pestañas y pasa a registrar los vouchers
                $(document).trigger('orden-anulada', ['cajaAnularCuota']);
                $('#tab-pago-modulos-link').tab('show');
            },
            error: function() { fallo(); }
        });
    });

    // Abrir una caja (anular o voucher por validar) cierra la otra
    $(document).on('click', '.btn-abrir-anular', function() {
        const $caja = $($(this).data('caja'));
        $('.vx-caja:visible').not($caja).slideUp(150);
        $caja.find('.vx-aviso').hide();
        $caja.slideDown(150);
        $caja.find('.an-motivo').trigger('focus');
    });
    $(document).on('click', '.btn-cerrar-anular', function() {
        $(this).closest('.vx-caja').slideUp(150);
    });
    $(document).on('click', '.btn-confirmar-anular', function() {
        const $btn = $(this);
        const $caja = $btn.closest('.vx-caja');
        const motivo = ($caja.find('.an-motivo').val() || '').trim();
        const $aviso = $caja.find('.vx-aviso');
        if (motivo.length < 5) {
            $aviso.text('Escriba el motivo de la anulación.').show();
            $caja.find('.an-motivo').trigger('focus');
            return;
        }
        $aviso.hide();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Anulando...');

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            dataType: 'json',
            data: { accion: 'anularPreregistro', idOrdenPago: $btn.data('id'), motivo: motivo },
            success: function(resp) {
                if (!resp.success) {
                    $aviso.text(resp.mensaje || 'No se pudo anular la orden').show();
                    $btn.prop('disabled', false).html('Anular orden');
                    return;
                }
                // Cada pestaña recarga lo suyo (cuotas aquí; clínicas en ordenpagoclinica.js)
                $(document).trigger('orden-anulada', [$caja.attr('id')]);
            },
            error: function() {
                $aviso.text('No se pudo anular la orden').show();
                $btn.prop('disabled', false).html('Anular orden');
            }
        });
    });
    $(document).on('orden-anulada', function(e, idCaja) {
        if (idCaja !== 'cajaAnularCuota') return;
        window.cargarOrdenPagoModulos(opContexto);
        if (typeof window.cargarCuotasPrograma === 'function') {
            window.cargarCuotasPrograma(opContexto.programaID);
        }
    });

    // ========================================
    // VOUCHER EXTRAVIADO (cuotas y clínicas): el estudiante pagó pero perdió el voucher
    // y aún no se tiene el código. La orden se aparta (estado EXTRAVIADO) con su motivo
    // y se puede generar la siguiente; el voucher se registra cuando Tesoro dé el código.
    // Caja en línea, no SweetAlert: un <textarea> en un popup sobre el modal de
    // Bootstrap no recibe el foco del teclado (igual que en "Agregar firmante").
    // ========================================
    window.cajaVoucherExtraviado = function(idCaja, idOrdenPago) {
        return '<div class="vx-caja" id="' + idCaja + '" style="display:none;">' +
            '<div class="vx-caja-cab"><i class="fa fa-file-alt"></i> Marcar voucher por validar</div>' +
            '<div class="vx-caja-cuerpo">' +
                '<label class="gp-label" for="' + idCaja + 'Motivo">Motivo <span class="gp-req">*</span></label>' +
                '<textarea class="form-control vx-motivo" id="' + idCaja + 'Motivo" rows="2" maxlength="255" ' +
                    'placeholder="Ej.: Pagó en el banco pero no tiene el voucher; se solicitó el código a Tesorería"></textarea>' +
                '<div class="vx-nota">La orden quedará registrada como <strong>voucher por validar</strong>. El monto no se considera ' +
                    'cobrado hasta registrar el voucher, pero no se vuelve a cobrar y se habilita la orden siguiente.</div>' +
                '<div class="vx-aviso" style="display:none;"></div>' +
                '<div class="vx-pie">' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary btn-cerrar-extraviado">Cancelar</button>' +
                    '<button type="button" class="btn btn-sm btn-primary btn-confirmar-extraviado" data-id="' + idOrdenPago + '">Confirmar</button>' +
                '</div>' +
            '</div>' +
        '</div>';
    };

    $(document).on('click', '.btn-abrir-extraviado', function() {
        const $caja = $($(this).data('caja'));
        $('.vx-caja:visible').not($caja).slideUp(150);
        $caja.slideDown(150);
        $caja.find('.vx-motivo').trigger('focus');
    });
    $(document).on('click', '.btn-cerrar-extraviado', function() {
        $(this).closest('.vx-caja').slideUp(150);
    });
    $(document).on('click', '.btn-confirmar-extraviado', function() {
        const $btn = $(this);
        const $caja = $btn.closest('.vx-caja');
        const motivo = ($caja.find('.vx-motivo').val() || '').trim();
        const $aviso = $caja.find('.vx-aviso');
        if (motivo.length < 5) {
            $aviso.text('Escriba el motivo.').show();
            $caja.find('.vx-motivo').trigger('focus');
            return;
        }
        $aviso.hide();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Guardando...');

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            dataType: 'json',
            data: { accion: 'marcarVoucherExtraviado', idOrdenPago: $btn.data('id'), motivo: motivo },
            success: function(resp) {
                if (!resp.success) {
                    $aviso.text(resp.mensaje || 'No se pudo marcar la orden').show();
                    $btn.prop('disabled', false).html('Confirmar');
                    return;
                }
                // Cambian las tres pestañas (orden, cuotas y clínicas)
                window.cargarOrdenPagoModulos(opContexto);
                if (typeof window.cargarCuotasPrograma === 'function') window.cargarCuotasPrograma(opContexto.programaID);
                if (typeof window.cargarClinica === 'function') window.cargarClinica(opContexto);
                if (typeof window.cargarCertificadoOrden === 'function') window.cargarCertificadoOrden(opContexto);
                Swal.fire({ type: 'success', title: 'Voucher por validar', text: resp.mensaje, timer: 2200, showConfirmButton: false });
            },
            error: function() {
                $aviso.text('No se pudo marcar la orden').show();
                $btn.prop('disabled', false).html('Confirmar');
            }
        });
    });

    /**
     * Texto de la cuota que corresponde según lo ya cancelado (no un plan fijo):
     * "Primera cuota", "Segunda cuota"... y desde la 11ª en adelante, "Cuota N".
     * Con el total de cuotas del plan se agrega "(1/12)".
     * @param {number} numeroCuota
     * @param {number} [totalCuotas]
     */
    /**
     * Texto corto de una orden que paga varias cuotas: "Cuotas 3 y 4 de 12", "Cuotas 3 a 5".
     */
    function textoCuotas(numeroCuota, cantidad, totalCuotas) {
        const n = parseInt(numeroCuota, 10) || 1;
        const c = Math.max(1, parseInt(cantidad, 10) || 1);
        const total = parseInt(totalCuotas, 10) || 0;
        if (c === 1) return 'Cuota ' + n + (total ? ' de ' + total : '');
        return 'Cuotas ' + n + (c === 2 ? ' y ' : ' a ') + (n + c - 1) + (total ? ' de ' + total : '');
    }

    function etiquetaCuota(numeroCuota, totalCuotas, cantidad) {
        const ordinales = ['', 'Primera', 'Segunda', 'Tercera', 'Cuarta', 'Quinta',
            'Sexta', 'Séptima', 'Octava', 'Novena', 'Décima'];
        const n = parseInt(numeroCuota, 10) || 1;
        const total = parseInt(totalCuotas, 10) || 0;
        const c = Math.max(1, parseInt(cantidad, 10) || 1);
        // Varias cuotas juntas (igual que etiquetaCuotaOrdenPago en el PDF):
        // "Tercera y cuarta cuota del programa (3-4/12)", "Cuotas 3 a 5 del programa (3-5/12)"
        if (c > 1) {
            const ultima = n + c - 1;
            const texto = (c === 2 && ultima < ordinales.length)
                ? ordinales[n] + ' y ' + ordinales[ultima].toLowerCase() + ' cuota del programa'
                : 'Cuotas ' + n + (c === 2 ? ' y ' : ' a ') + ultima + ' del programa';
            return texto + (total > 0 ? ' (' + n + '-' + ultima + '/' + total + ')' : '');
        }
        return ((n > 0 && n < ordinales.length)
            ? (ordinales[n] + ' cuota del programa')
            : ('Cuota ' + n + ' del programa'))
            + (total > 0 ? ' (' + n + '/' + total + ')' : '');
    }

    /**
     * Genera el PDF de la orden de pago de la cuota con el mismo formato oficial
     * (UTO - Coordinación de Posgrado, doble copia) que la orden de pago de matrícula:
     * envía los datos por POST a generar-orden-pago-pdf.php, igual que ordenpago.js.
     * @param {Object} params estudianteID, programaNombre, version, numeroTramite,
     *        montoTotal, nombreFactura, nitCiFactura, numeroCuentaDeposito (cuenta CUOTAS elegida)
     */
    function imprimirOrdenPagoOficial(params) {
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            method: 'POST',
            dataType: 'json',
            data: { accion: 'obtenerDatosEstudiante', estudianteID: params.estudianteID },
            success: function(resp) {
                const est = (resp && resp.success && resp.estudiante) ? resp.estudiante : {};

                let ciCompleto = est.Ci || '';
                // El complemento igual al expedido no se repite ("7410123-OR OR")
                if (est.Complemento && est.Complemento !== est.Exp) ciCompleto += '-' + est.Complemento;
                if (est.Exp) ciCompleto += ' ' + est.Exp;

                const montoTotal = parseFloat(params.montoTotal) || 0;

                const datos = {
                    apaterno: est.Apaterno || '',
                    amaterno: est.Amaterno || '',
                    nombres: est.Nombre || '',
                    correo: est.Correo || '',
                    ci: ciCompleto,
                    celular: est.Celular || '',
                    programa: (params.programaNombre || '') + '\n' + etiquetaCuota(params.numeroCuota, params.totalCuotas, params.cuotasCubiertas),
                    montoNumeral: 'Bs. ' + montoTotal.toFixed(2),
                    montoLiteral: numeroALetras(montoTotal),
                    version: params.version || 'V-1',
                    // "Cuenta auxiliar" del PDF: se prioriza la cuenta CUOTAS elegida por el
                    // usuario; si el programa no tiene ninguna cuenta CUOTAS registrada, se cae
                    // al N° de trámite del programa (igual que en la orden de pago de matrícula).
                    numeroTramite: params.numeroCuentaDeposito || params.numeroTramite || '',
                    nombreFactura: params.nombreFactura || '',
                    nitCiFactura: params.nitCiFactura || '',
                    firma: params.firma || '',
                    numeroOrden: params.numeroOrden || ''
                };

                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'vistas/componentes/generar-orden-pago-pdf.php';
                form.target = '_blank';

                for (const key in datos) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = key;
                    input.value = datos[key];
                    form.appendChild(input);
                }

                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);
            },
            error: function() {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudieron obtener los datos del estudiante para la orden de pago' });
            }
        });
    }

    /**
     * Convertir número a letras (español - bolivianos).
     */
    function numeroALetras(numero) {
        const unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE'];
        const decenas = ['', 'DIEZ', 'VEINTE', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
        const especiales = ['DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE'];
        const centenas = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

        function convertirGrupo(n) {
            if (n === 0) return '';
            if (n === 100) return 'CIEN';

            let output = '';

            if (n >= 100) {
                output += centenas[Math.floor(n / 100)] + ' ';
                n %= 100;
            }

            if (n >= 10 && n < 20) {
                output += especiales[n - 10];
            } else {
                if (n >= 20) {
                    output += decenas[Math.floor(n / 10)];
                    n %= 10;
                    if (n > 0) output += ' Y ';
                }
                if (n > 0 && n < 10) {
                    output += unidades[n];
                }
            }

            return output.trim();
        }

        if (numero === 0) return 'CERO BOLIVIANOS CON 00/100';

        const partes = numero.toFixed(2).split('.');
        const entero = parseInt(partes[0]);
        const centavos = partes[1];

        let resultado = '';

        if (entero >= 1000000) {
            const millones = Math.floor(entero / 1000000);
            if (millones === 1) {
                resultado += 'UN MILLÓN ';
            } else {
                resultado += convertirGrupo(millones) + ' MILLONES ';
            }
        }

        const miles = Math.floor((entero % 1000000) / 1000);
        if (miles > 0) {
            if (miles === 1) {
                resultado += 'MIL ';
            } else {
                resultado += convertirGrupo(miles) + ' MIL ';
            }
        }

        const unidadesNum = entero % 1000;
        if (unidadesNum > 0) {
            resultado += convertirGrupo(unidadesNum) + ' ';
        }

        resultado += 'BOLIVIANOS CON ' + centavos + '/100';

        return resultado.trim();
    }

});
