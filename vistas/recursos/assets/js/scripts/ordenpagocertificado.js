/**
 * Pago de Certificados con orden de pago
 * Pestaña "Certificados" del modal Gestión de Pagos (Matriculados). Sale cuando en
 * Costos de certificados hay "otros certificados" marcados "Con orden de pago" (o la
 * inscripción ya tiene órdenes de certificado).
 *
 * Misma secuencia que las clínicas (ordenpagoclinica.js):
 *  1. Se elige el certificado: el monto llega solo con el precio del grado del programa
 *     (se puede ajustar) → se genera la orden y se imprime el PDF oficial.
 *  2. El estudiante paga; se registra aquí su voucher → la orden queda CONFIRMADA y el
 *     pago queda registrado como en Registro de documentos (titulación, recibos, Pagos recibidos).
 * Solo puede haber una orden de certificado pendiente a la vez por inscripción.
 * Reutiliza los estilos op-*, vc-*, cl-* de matriculados.php y las cajas de anular,
 * eliminar y voucher por validar de ordenpagomodulos.js.
 */

$(document).ready(function() {

    let ceContexto = {};
    let ceOrdenPendiente = null;
    let ceOrdenExtraviada = false;
    let ceHistorial = [];
    let ceCertificados = [];

    function escapar(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function fechaHoyMas(dias) {
        const fecha = new Date();
        fecha.setDate(fecha.getDate() + dias);
        const pad = (n) => String(n).padStart(2, '0');
        return fecha.getFullYear() + '-' + pad(fecha.getMonth() + 1) + '-' + pad(fecha.getDate());
    }

    function fechaCorta(valor) {
        const p = String(valor || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return p ? p[3] + '/' + p[2] + '/' + p[1] : (valor || '-');
    }

    function filaResumen(etiqueta, valor) {
        return '<tr><th>' + etiqueta + '</th><td>' + valor + '</td></tr>';
    }

    // ========================================
    // CARGAR PESTAÑA (desde inscripcionmodulo.js al abrir el modal)
    // ========================================
    window.cargarCertificadoOrden = function(datos) {
        ceContexto = datos;
        $('#tab-certificado-item').hide();
        $('#certificadoContenido').html('');

        $.ajax({
            url: 'ajax/pagocertificado.ajax.php',
            method: 'POST',
            dataType: 'json',
            data: { accion: 'obtenerEstado', idinscripcion: datos.idInscripcion, programaID: datos.programaID },
            success: function(resp) {
                // Viene del botón "Generar orden de pago" del checklist de requisitos
                const irA = window.ceIrACertificado;
                window.ceIrACertificado = null;
                if (!resp || !resp.success || !resp.disponible) {
                    if ($('#tab-certificado-link').hasClass('active')) {
                        $('#tab-orden-pago-link').tab('show');
                    }
                    return;
                }
                ceCertificados = resp.certificados || [];
                $('#tab-certificado-item').show();
                if (resp.orden) {
                    renderOrdenPendiente(resp.orden);
                } else {
                    renderFormularioOrden();
                }
                renderHistorial(resp.historial || []);
                if (irA) {
                    $('#tab-certificado-link').tab('show');
                    if (!resp.orden && $('#ceCertificado option[value="' + parseInt(irA) + '"]').length) {
                        $('#ceCertificado').val(String(parseInt(irA))).trigger('change');
                    }
                }
            }
        });
    };

    function recargar() {
        window.cargarCertificadoOrden(ceContexto);
    }

    // Sin orden pendiente: formulario para generar una nueva
    function renderFormularioOrden() {
        ceOrdenPendiente = null;
        ceOrdenExtraviada = false;
        if (!ceCertificados.length) {
            $('#certificadoContenido').html('<div class="gp-vacio mb-3">No hay valores activos que se cobren con orden de pago.</div>');
            return;
        }
        const hoy = fechaHoyMas(0);
        let opciones = ceCertificados.length > 1 ? '<option value="">-- Elija el valor --</option>' : '';
        ceCertificados.forEach(function(c) {
            opciones += '<option value="' + c.IdCertificadoSD + '" data-precio="' + (c.Precio === null ? '' : c.Precio) + '">' + escapar(c.Nombre) + '</option>';
        });

        const html =
            '<div class="op-form mb-3">' +
                '<div class="op-cab">' +
                    '<div class="op-cab-titulo">Nueva orden de valor</div>' +
                '</div>' +
                '<div class="op-cuerpo">' +
                    '<div class="cl-paso">' +
                        '<div class="cl-paso-titulo"><span class="cl-paso-num">1</span> Valor, monto y cuenta</div>' +
                        '<div class="form-group">' +
                            '<label class="gp-label" for="ceCertificado">Valor <span class="gp-req">*</span></label>' +
                            '<select class="form-control" id="ceCertificado">' + opciones + '</select>' +
                        '</div>' +
                        '<div class="row">' +
                            '<div class="col-md-6 form-group">' +
                                '<label class="gp-label" for="ceMonto">Monto <span class="gp-req">*</span></label>' +
                                '<div class="gp-monto-input">' +
                                    '<span>Bs.</span>' +
                                    '<input type="number" id="ceMonto" min="0.01" step="0.01" placeholder="0.00">' +
                                '</div>' +
                                '<small class="cl-ayuda" id="ceAyudaMonto">Precio del grado del programa (Costos de certificados); se puede ajustar</small>' +
                            '</div>' +
                            '<div class="col-md-6 form-group">' +
                                '<label class="gp-label" for="ceCuentaPago">Cuenta de depósito</label>' +
                                '<select class="form-control" id="ceCuentaPago"><option value="">Cargando cuentas...</option></select>' +
                                '<small class="cl-ayuda" id="ceAyudaCuenta"></small>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +

                    '<div class="cl-paso">' +
                        '<div class="cl-paso-titulo"><span class="cl-paso-num">2</span> Fechas</div>' +
                        '<div class="row">' +
                            '<div class="col-md-6 form-group">' +
                                '<label class="gp-label" for="ceFechaOrden">Fecha de la orden</label>' +
                                '<input type="date" class="form-control" id="ceFechaOrden" value="' + hoy + '" max="' + hoy + '" readonly>' +
                                '<div class="custom-control custom-checkbox mt-1">' +
                                    '<input type="checkbox" class="custom-control-input" id="ceChkModificarFecha">' +
                                    '<label class="custom-control-label small" for="ceChkModificarFecha">Modificar fecha</label>' +
                                '</div>' +
                            '</div>' +
                            '<div class="col-md-6 form-group">' +
                                '<label class="gp-label" for="ceFechaVencimiento">Fecha límite de pago</label>' +
                                '<input type="date" class="form-control" id="ceFechaVencimiento" value="' + fechaHoyMas(5) + '">' +
                                '<small class="cl-ayuda">Por defecto, 5 días después de hoy</small>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +

                    '<div class="cl-paso">' +
                        '<div class="cl-paso-titulo"><span class="cl-paso-num">3</span> Firma</div>' +
                        '<div class="form-group">' +
                            '<label class="gp-label" for="ceFirma">Responsable de la firma <span class="gp-req">*</span></label>' +
                            '<select class="form-control" id="ceFirma"><option value="">Cargando...</option></select>' +
                        '</div>' +
                    '</div>' +

                    '<div class="cl-paso">' +
                        '<div class="cl-paso-titulo"><span class="cl-paso-num">4</span> Factura</div>' +
                        '<div class="row">' +
                            '<div class="col-md-7 form-group">' +
                                '<label class="gp-label" for="ceNombreFactura">Factura a nombre de <span class="gp-req">*</span></label>' +
                                '<input type="text" class="form-control" id="ceNombreFactura" maxlength="200" placeholder="Nombre o razón social" value="' + escapar(ceContexto.estudianteNombre) + '">' +
                            '</div>' +
                            '<div class="col-md-5 form-group">' +
                                '<label class="gp-label" for="ceNitCiFactura">NIT / C.I. <span class="gp-req">*</span></label>' +
                                '<input type="text" class="form-control" id="ceNitCiFactura" maxlength="50" placeholder="NIT o C.I." value="' + escapar(ceContexto.estudianteCi) + '">' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>' +

                '<div class="op-pie">' +
                    '<button type="button" class="btn btn-primary" id="ceBtnGenerarOrden">Generar orden de valor</button>' +
                '</div>' +
            '</div>';

        $('#certificadoContenido').html(html);
        $('#ceCertificado').trigger('change'); // también carga las cuentas del certificado
        cargarFirmantes();
    }

    // El monto llega con el precio del grado; sin precio definido se avisa
    $(document).on('change', '#ceCertificado', function() {
        const precio = $(this).find('option:selected').attr('data-precio');
        const conPrecio = precio !== undefined && precio !== '' && parseFloat(precio) > 0;
        $('#ceMonto').val(conPrecio ? parseFloat(precio).toFixed(2) : '');
        $('#ceAyudaMonto').html(!$(this).val()
            ? 'Elija el valor: el monto llega con el precio del grado del programa'
            : (conPrecio
                ? 'Precio del grado del programa (Costos de certificados); se puede ajustar'
                : '<span style="color:#b7791f;">Sin precio para este grado en Costos de certificados: escríbalo</span>'));
        cargarCuentas();
    });

    // Con orden pendiente: franja con la orden y debajo el voucher que la confirma
    function renderOrdenPendiente(orden, extraviada) {
        ceOrdenPendiente = orden;
        ceOrdenExtraviada = !!extraviada;
        const meta = ['Orden ' + escapar(orden.NumeroOrden), 'Generada ' + fechaCorta(orden.FechaGeneracion)];
        if (orden.NumeroCuentaDeposito) meta.push('Cuenta ' + escapar(orden.NumeroCuentaDeposito));
        if (orden.FechaVencimiento) meta.push('Vence ' + fechaCorta(orden.FechaVencimiento));

        const acciones = extraviada
            ? '<button type="button" class="btn btn-link mr-auto px-0" id="ceBtnCancelarExtraviada">Cancelar</button>' +
              window.botonQuitarPorValidar(orden.IdOrdenPago, orden.NombreCertificado + ' · Orden ' + orden.NumeroOrden + ' · ' + window.formatoBs(orden.MontoTotal), 'ceCajaAnular')
            : '<button type="button" class="btn btn-link text-danger px-0 btn-abrir-anular" data-caja="#ceCajaAnular">Anular orden</button>' +
              window.botonEliminarOrden('#ceCajaEliminar') +
              '<button type="button" class="btn btn-link mr-auto btn-abrir-extraviado" data-caja="#ceCajaExtraviado">Voucher por validar</button>' +
              '<button type="button" class="btn btn-outline-secondary ce-btn-imprimir" data-id="' + orden.IdOrdenPago + '"><i class="fa fa-print"></i> Reimprimir</button>';

        const html =
            '<div class="vc-orden">' +
                '<div class="vc-orden-cab' + (extraviada ? ' is-extraviada' : '') + '">' +
                    '<div>' +
                        '<div class="vc-orden-titulo">' + (extraviada
                            ? escapar(orden.NombreCertificado) + ' ' + window.chipEstadoPago('EXTRAVIADO')
                            : 'Orden pendiente: ' + escapar(orden.NombreCertificado)) + '</div>' +
                        '<div class="vc-orden-meta">' + meta.join(' &middot; ') + '</div>' +
                    '</div>' +
                    '<div class="vc-orden-monto">' + window.formatoBs(orden.MontoTotal) + '</div>' +
                '</div>' +
            '</div>' +

            '<div class="vc-validar">' +
                '<form id="ceFormPago" enctype="multipart/form-data" novalidate>' +
                    '<div class="vc-campos">' +
                        '<div class="vc-campo">' +
                            '<label class="gp-label" for="ceNumeroVoucher">N° de voucher</label>' +
                            '<input type="text" class="form-control vc-input-numero" id="ceNumeroVoucher" autocomplete="off" required data-voucher-partes>' +
                        '</div>' +
                        '<div class="vc-campo vc-campo-foto">' +
                            '<label class="gp-label">Voucher</label>' +
                            '<div class="vc-foto">' +
                                '<div class="vc-miniatura" id="cePreviewFoto" title="Sin foto"><i class="fa fa-image"></i></div>' +
                                '<label class="btn btn-sm btn-outline-secondary mb-0" for="ceFotoVoucher"><i class="fa fa-upload"></i> Archivo</label>' +
                                '<input type="file" class="d-none" id="ceFotoVoucher" accept="image/*,.pdf" data-captura-foto required>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="vc-pie" style="gap:8px;flex-wrap:wrap;">' +
                        acciones +
                        '<button type="submit" id="ceBtnGuardarPago" class="btn btn-primary">Validar pago de ' + window.formatoBs(orden.MontoTotal) + '</button>' +
                    '</div>' +
                '</form>' +
                (extraviada ? '' : window.cajaAnularOrden('ceCajaAnular', orden.IdOrdenPago) + window.cajaEliminarOrden('ceCajaEliminar', orden.IdOrdenPago, 'ceCajaAnular') + window.cajaVoucherExtraviado('ceCajaExtraviado', orden.IdOrdenPago)) +
            '</div>';

        $('#certificadoContenido').html(html);
    }

    function renderHistorial(historial) {
        const totalPagado = historial
            .filter(function(h) { return h.Estado === 'CONFIRMADO'; })
            .reduce(function(suma, h) { return suma + (parseFloat(h.MontoTotal) || 0); }, 0);
        $('#certificadoTotalPagado').html(totalPagado > 0 ? 'Pagado: <span style="color:var(--gp-exito)">' + window.formatoBs(totalPagado) + '</span>' : '');

        ceHistorial = historial;
        if (!historial.length) {
            $('#tablaCertificadosBody').html('<tr><td colspan="8" class="gp-vacio">Sin valores con orden de pago</td></tr>');
            return;
        }

        let html = '';
        historial.forEach(function(h) {
            let btnFoto = '';
            if (h.TieneFoto == 1) {
                const url = 'ajax/pagocertificado.ajax.php?verVoucher=' + h.IdOrdenPago;
                btnFoto = h.EsPdf == 1
                    ? ' <a href="' + url + '" target="_blank" class="vc-ver-foto" title="Ver voucher (PDF)"><i class="fa fa-file-pdf"></i></a>'
                    : ' <a href="#" class="ce-ver-foto vc-ver-foto" data-url="' + url + '" data-nvoucher="' + escapar(h.NumeroVoucher || '') + '" title="Ver foto del voucher"><i class="fa fa-image"></i></a>';
            }
            html +=
                '<tr>' +
                    '<td>' + escapar(h.NumeroOrden) + '</td>' +
                    '<td>' + escapar(h.NombreCertificado) + '</td>' +
                    '<td class="text-right">' + window.formatoBs(h.MontoTotal) + '</td>' +
                    '<td class="text-center">' + fechaCorta(h.FechaGeneracion) + '</td>' +
                    '<td class="text-center">' + (h.FechaPago ? fechaCorta(h.FechaPago) : '-') + '</td>' +
                    '<td>' + (h.Estado === 'EXTRAVIADO'
                        ? '<button type="button" class="btn btn-sm btn-outline-primary ce-btn-registrar-extraviada" data-id="' + h.IdOrdenPago + '">Registrar voucher</button>'
                        : escapar(h.NumeroVoucher || '-') + btnFoto) + '</td>' +
                    '<td class="text-center"' + (h.MotivoExtraviado ? ' title="' + escapar(h.MotivoExtraviado) + '"' : '') + '>' + window.chipEstadoPago(h.Estado) + '</td>' +
                    '<td class="text-center">' +
                        '<button type="button" class="btn btn-sm btn-light ce-btn-imprimir" data-id="' + h.IdOrdenPago + '" title="Imprimir orden">' +
                            '<i class="fa fa-print"></i>' +
                        '</button>' +
                    '</td>' +
                '</tr>';
        });
        $('#tablaCertificadosBody').html(html);
    }

    // Cuentas CERTIFICADOS del programa; si no hay, se registra aquí mismo (cuenta-rapida.js)
    // Cada certificado puede tener su propia cuenta en el programa (Programas > Cuentas, tipo =
    // nombre del certificado, ej. PRO BIBLIOTECA); si el programa no la tiene, se usa CERTIFICADOS.
    let ceCuentasPedido = 0;
    function opcionesCuenta(tipo) {
        return $.ajax({
            url: 'ajax/programacuenta.ajax.php',
            type: 'POST',
            data: { accion: 'listarOptionsHtml', ProgramaID: ceContexto.programaID, TipoCuenta: tipo }
        });
    }
    function conCuentas(html) {
        return $('<select>' + html + '</select>').find('option').filter(function() { return this.value !== ''; }).length > 0;
    }
    function cargarCuentas() {
        const pedido = ++ceCuentasPedido;
        const nombreCert = $('#ceCertificado').val() ? $('#ceCertificado option:selected').text().trim().toUpperCase() : '';
        const mostrar = function(html, tipoRegistro, ayuda) {
            if (pedido !== ceCuentasPedido) return; // se eligió otro certificado mientras cargaba
            $('#ceCuentaPago').html(html);
            $('#ceAyudaCuenta').html(ayuda);
            if (window.CuentaRapida) CuentaRapida.preparar('#ceCuentaPago', ceContexto.programaID, tipoRegistro);
        };
        const general = function(ayuda) {
            opcionesCuenta('CERTIFICADOS').done(function(html) {
                // Lo que se registre desde aquí es siempre la cuenta propia del valor
                // (tipo = su nombre), la misma que en Programas › Administrar cuentas
                const hay = conCuentas(html);
                mostrar(html, nombreCert || 'CERTIFICADOS', hay ? ayuda : '');
            }).fail(function() { $('#ceCuentaPago').html('<option value="">No se pudieron cargar las cuentas</option>'); });
        };
        if (!nombreCert) { general(''); return; }
        opcionesCuenta(nombreCert).done(function(html) {
            if (conCuentas(html)) {
                mostrar(html, nombreCert, 'Cuenta de ' + escapar(nombreCert) + ' de este programa');
            } else {
                general('Este programa no tiene cuenta propia de ' + escapar(nombreCert) + ': se usa la de CERTIFICADOS');
            }
        }).fail(function() { general(''); });
    }

    // Recién registrada con "¿No está la cuenta?": ya es la propia del valor
    $(document).on('cuentaRapida:registrada', '#ceCuentaPago', function() {
        const nombreCert = $('#ceCertificado').val() ? $('#ceCertificado option:selected').text().trim().toUpperCase() : '';
        if (nombreCert) $('#ceAyudaCuenta').html('Cuenta de ' + escapar(nombreCert) + ' de este programa');
    });

    // Mismos firmantes que cuotas y clínicas; se preselecciona la última firma usada
    function cargarFirmantes() {
        const ultima = localStorage.getItem('opUltimaFirma') || '';
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            dataType: 'json',
            data: { accion: 'listarFirmantes' },
            success: function(resp) {
                let opciones = '<option value="">-- Seleccione --</option>';
                ((resp && resp.success) ? resp.firmantes : []).forEach(function(f) {
                    opciones += '<option value="' + escapar(f.Nombre) + '"' + (f.Nombre === ultima ? ' selected' : '') + '>' + escapar(f.Nombre) + '</option>';
                });
                $('#ceFirma').html(opciones);
            },
            error: function() { $('#ceFirma').html('<option value="">No se pudieron cargar los nombres</option>'); }
        });
    }

    function imprimirOrden(idOrdenPago) {
        window.open('vistas/componentes/orden-pago-pdf.php?idordenpago=' + encodeURIComponent(idOrdenPago), '_blank');
    }

    $(document).on('change', '#ceChkModificarFecha', function() {
        $('#ceFechaOrden').prop('readonly', !this.checked);
        if (this.checked) {
            $('#ceFechaOrden').trigger('focus');
        } else {
            $('#ceFechaOrden').val(fechaHoyMas(0));
        }
    });

    // ========================================
    // GENERAR ORDEN: se valida, se muestra el resumen y al confirmar se guarda
    // ========================================
    $(document).on('click', '#ceBtnGenerarOrden', function() {
        const idCertificado = $('#ceCertificado').val() || '';
        const monto = parseFloat($('#ceMonto').val());
        const firma = $('#ceFirma').val() || '';
        const fechaOrden = $('#ceFechaOrden').val() || '';
        const faltan = [];
        if (!idCertificado) faltan.push('el valor');
        if (!monto || monto <= 0) faltan.push('el monto');
        if (!$('#ceCuentaPago').val()) faltan.push('la cuenta de depósito');
        if (!firma) faltan.push('el responsable de la firma');
        if (!($('#ceNombreFactura').val() || '').trim()) faltan.push('a nombre de quién sale la factura');
        if (!($('#ceNitCiFactura').val() || '').trim()) faltan.push('el NIT / C.I. de la factura');
        if (!fechaOrden || fechaOrden > fechaHoyMas(0)) faltan.push('una fecha de orden válida (no posterior a hoy)');
        if (faltan.length) {
            Swal.fire({ type: 'warning', title: 'Faltan datos', text: 'Complete ' + faltan.join(', ') + '.' });
            return;
        }

        const datos = {
            accion: 'registrarOrden',
            estudianteID: ceContexto.estudianteID,
            idinscripcion: ceContexto.idInscripcion,
            programaID: ceContexto.programaID,
            idCertificadoSD: idCertificado,
            programaCuentaID: $('#ceCuentaPago').val() || '',
            montoTotal: monto,
            firma: firma,
            nombreFactura: ($('#ceNombreFactura').val() || '').trim(),
            nitCiFactura: ($('#ceNitCiFactura').val() || '').trim(),
            fechaVencimiento: $('#ceFechaVencimiento').val() || '',
            fechaGeneracion: fechaOrden
        };

        Swal.fire({
            type: 'question',
            title: 'Verifique la orden del valor',
            customClass: { popup: 'vc-confirmar' },
            html:
                '<table class="vc-confirmar-tabla">' +
                    filaResumen('Valor', '<strong>' + escapar($('#ceCertificado option:selected').text()) + '</strong>') +
                    filaResumen('Monto', '<strong style="font-size:18px;color:#1e3c72;">' + window.formatoBs(monto) + '</strong>') +
                    filaResumen('Programa', escapar(ceContexto.programaNombre)) +
                    filaResumen('Cuenta', escapar($('#ceCuentaPago option:selected').text().trim())) +
                    filaResumen('Fecha de la orden', fechaCorta(fechaOrden)) +
                    filaResumen('Fecha límite', datos.fechaVencimiento ? fechaCorta(datos.fechaVencimiento) : '-') +
                    filaResumen('Firma', escapar(firma)) +
                    filaResumen('Factura', escapar(datos.nombreFactura || '-') + ' &middot; ' + escapar(datos.nitCiFactura || '-')) +
                '</table>',
            showCancelButton: true,
            confirmButtonText: 'Sí, generar',
            cancelButtonText: 'Revisar',
            reverseButtons: true
        }).then(function(result) {
            if (result.value) generarOrden(datos);
        });
    });

    function generarOrden(datos) {
        localStorage.setItem('opUltimaFirma', datos.firma);
        const $btn = $('#ceBtnGenerarOrden');
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Generando...');

        $.ajax({
            url: 'ajax/pagocertificado.ajax.php',
            type: 'POST',
            dataType: 'json',
            data: datos,
            success: function(resp) {
                if (resp.success) {
                    Swal.fire({ type: 'success', title: 'Orden generada', text: 'N° ' + resp.numeroOrden, timer: 1800, showConfirmButton: false })
                        .then(function() {
                            imprimirOrden(resp.idOrdenPago);
                            recargar();
                        });
                } else {
                    Swal.fire({ type: 'error', title: 'Error', text: resp.mensaje || 'No se pudo generar la orden' });
                    $btn.prop('disabled', false).html('Generar orden de valor');
                }
            },
            error: function() {
                Swal.fire({ type: 'error', title: 'Error', text: 'No se pudo generar la orden' });
                $btn.prop('disabled', false).html('Generar orden de valor');
            }
        });
    }

    // Voucher extraviado ya recuperado: el formulario de arriba pasa a esa orden
    $(document).on('click', '.ce-btn-registrar-extraviada', function() {
        const id = String($(this).data('id'));
        const orden = ceHistorial.filter(function(h) { return String(h.IdOrdenPago) === id; })[0];
        if (!orden) return;
        renderOrdenPendiente(orden, true);
        $('#certificadoContenido')[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        $('#ceNumeroVoucher_largo').trigger('focus');
    });
    $(document).on('click', '#ceBtnCancelarExtraviada', function() {
        recargar();
    });

    $(document).on('click', '.ce-btn-imprimir', function() {
        imprimirOrden($(this).data('id'));
    });

    $(document).on('click', '.ce-ver-foto', function(e) {
        e.preventDefault();
        window.verFotoVoucherGrande($(this).data('url'), String($(this).attr('data-nvoucher') || ''));
    });

    // ========================================
    // REGISTRAR VOUCHER (confirma la orden)
    // ========================================
    $(document).on('change', '#ceFotoVoucher', function() {
        const archivo = this.files && this.files[0];
        const $preview = $('#cePreviewFoto');
        const vaciar = function() { $preview.removeClass('is-lleno').attr('title', 'Sin foto').html('<i class="fa fa-image"></i>'); };

        if (!archivo) { vaciar(); return; }
        if (archivo.type === 'application/pdf') {
            $preview.addClass('is-lleno').attr('title', archivo.name).html('<i class="fa fa-file-pdf"></i>');
            return;
        }
        if (!archivo.type.startsWith('image/')) { vaciar(); return; }

        const lector = new FileReader();
        lector.onload = function(e) {
            $preview.addClass('is-lleno').attr('title', 'Ver en grande').html(
                '<img src="' + e.target.result + '" alt="Voucher" ' +
                'onclick="window.verFotoVoucherGrande(this.src, $(\'#ceNumeroVoucher\').val())">'
            );
        };
        lector.readAsDataURL(archivo);
    });

    $(document).on('submit', '#ceFormPago', function(e) {
        e.preventDefault();

        const archivo = $('#ceFotoVoucher')[0].files[0];
        const numeroVoucher = ($('#ceNumeroVoucher').val() || '').trim();
        const faltan = [];
        if (!numeroVoucher) faltan.push('el N° de voucher');
        if (!archivo) faltan.push('la foto del voucher');
        if (faltan.length) {
            Swal.fire({ type: 'warning', title: 'Faltan datos', text: 'Complete ' + faltan.join(' y ') + '.' });
            return;
        }

        const hoy = fechaHoyMas(0);
        const $foto = $('#cePreviewFoto img');
        Swal.fire({
            title: 'Confirmar pago del valor',
            customClass: { popup: 'vc-confirmar' },
            html:
                '<table class="vc-confirmar-tabla">' +
                    filaResumen('Valor', escapar(ceOrdenPendiente ? ceOrdenPendiente.NombreCertificado : '-')) +
                    filaResumen('Orden', escapar(ceOrdenPendiente ? ceOrdenPendiente.NumeroOrden : '-')) +
                    filaResumen('Monto', '<strong>' + window.formatoBs(ceOrdenPendiente ? ceOrdenPendiente.MontoTotal : 0) + '</strong>') +
                    filaResumen('N° de voucher', '<strong>' + escapar(numeroVoucher) + '</strong>') +
                    filaResumen('<label for="ceConfirmarFecha" class="mb-0">Fecha del depósito</label>',
                        '<input type="date" class="form-control vc-confirmar-input" id="ceConfirmarFecha" max="' + hoy + '" value="' + hoy + '">') +
                '</table>' +
                '<div class="vc-confirmar-fecha" id="ceConfirmarAviso"></div>' +
                ($foto.length ? '<img class="vc-confirmar-foto" src="' + $foto.attr('src') + '" alt="Voucher">' : ''),
            showCancelButton: true,
            confirmButtonText: 'Validar y guardar',
            cancelButtonText: 'Volver',
            reverseButtons: true,
            onOpen: function() {
                const $fecha = $('#ceConfirmarFecha');
                const avisar = function() {
                    const esHoy = $fecha.val() === hoy;
                    $('#ceConfirmarAviso').toggleClass('is-hoy', esHoy).html(
                        '<i class="fa ' + (esHoy ? 'fa-exclamation-triangle' : 'fa-calendar-check') + '"></i><span>' +
                        (esHoy
                            ? 'Está puesta la fecha de <strong>hoy</strong>. Si el depósito se hizo otro día, cámbiela por la del voucher.'
                            : 'Verifique que coincida con la fecha del voucher.') +
                        '</span>');
                };
                $fecha.on('input change', function() {
                    Swal.resetValidationMessage();
                    avisar();
                });
                avisar();
                $fecha.trigger('focus');
            },
            preConfirm: function() {
                const fecha = $('#ceConfirmarFecha').val();
                if (!fecha) {
                    Swal.showValidationMessage('Elija la fecha del depósito');
                    return false;
                }
                if (fecha > hoy) {
                    Swal.showValidationMessage('La fecha del depósito no puede ser posterior a hoy');
                    return false;
                }
                return fecha;
            }
        }).then(function(resultado) {
            if (resultado.value) enviarPago(resultado.value, numeroVoucher, archivo);
        });
    });

    function enviarPago(fechaPago, numeroVoucher, archivo) {
        const formData = new FormData();
        formData.append('accion', 'registrarPago');
        formData.append('idinscripcion', ceContexto.idInscripcion);
        formData.append('fechaPago', fechaPago);
        formData.append('numeroVoucher', numeroVoucher);
        formData.append('fotoVoucher', archivo);
        if (ceOrdenExtraviada && ceOrdenPendiente) {
            formData.append('idOrdenPago', ceOrdenPendiente.IdOrdenPago);
        }

        const $btn = $('#ceBtnGuardarPago');
        const textoBoton = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Validando...');

        $.ajax({
            url: 'ajax/pagocertificado.ajax.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(resp) {
                if (resp.success) {
                    Swal.fire({ type: 'success', title: 'Pago validado', text: resp.mensaje, timer: 1800, showConfirmButton: false });
                    recargar();
                    // Si era el cobro de un requisito, ya quedó entregado: se actualiza la columna Requisitos
                    if (typeof window.refrescarTablaMatriculados === 'function') window.refrescarTablaMatriculados();
                } else {
                    Swal.fire({ type: 'warning', title: 'Atención', text: resp.mensaje || 'No se pudo registrar el pago' });
                    $btn.prop('disabled', false).html(textoBoton);
                }
            },
            error: function() {
                Swal.fire({ type: 'error', title: 'Error', text: 'No se pudo registrar el pago' });
                $btn.prop('disabled', false).html(textoBoton);
            }
        });
    }

    // Anular / eliminar (cajas de ordenpagomodulos.js): solo se recarga esta pestaña
    $(document).on('orden-anulada', function(e, idCaja) {
        if (idCaja === 'ceCajaAnular') recargar();
    });

});
