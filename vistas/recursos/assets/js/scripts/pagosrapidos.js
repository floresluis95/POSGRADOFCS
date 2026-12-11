/**
 * Carga rápida de pagos por programa (vistas/componentes/pagosrapidos.php; ADM, y SEC si el ADM no la bloqueó).
 * Izquierda: estudiantes del programa (Pendientes / Al día / Todos). Derecha: formulario del
 * elegido con pestañas Cuotas, Matrícula y Clínica (monto, fecha, voucher y foto).
 * Las fotos se achican en el navegador (JPG de hasta 1600 px) antes de subir.
 * jQuery y SweetAlert los carga la plantilla después de la vista: se espera a DOMContentLoaded.
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var $ = window.jQuery;
    var HISTORICO = 'CARGA HISTÓRICA';
    var CLAVE_ESTADO = 'pagosrapidos.estado';

    var datos = null;          // respuesta de "listar": { programa, inscritos }
    var abierto = null;        // idInscripcion en el formulario
    var vista = 'pendientes';  // pendientes | aldia | todos
    var pestana = 'cuotas';    // cuotas | matricula | clinica
    var fotosNuevas = {};      // clave → Blob (foto ya achicada)
    var borradas = {};         // Idpagomodulo marcados para quitar
    var borradasClinicas = {}; // IdPagoClinica marcados para quitar
    var consecutivo = 0;       // claves de filas nuevas
    var VOUCHER = 'input[data-voucher-partes]'; // N° de voucher unido (largo-corto) de una fila
    var cambios = false;       // se escribió algo en el formulario

    // ---------- Ayudantes ----------
    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html().replace(/"/g, '&quot;'); }
    function num(v) { return parseFloat(v) || 0; }
    function bs(v) { return 'Bs. ' + num(v).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function hoy() { return new Date().toLocaleDateString('en-CA'); }
    function sinVoucher(v) { v = String(v || '').trim(); return !v || v.toUpperCase() === HISTORICO; }
    function nombre(i) { return [i.Apaterno, i.Amaterno, i.Nombre].filter(Boolean).join(' '); }
    function ci(i) { return (i.Ci || '') + (i.Complemento ? '-' + i.Complemento : ''); }
    function plural(n, uno, varios) { return n + ' ' + (n === 1 ? uno : varios); }
    function avisar(tipo, titulo, texto) {
        if (window.Swal) Swal.fire({ type: tipo, title: titulo, text: texto || '', timer: tipo === 'success' ? 1300 : undefined, showConfirmButton: tipo !== 'success' });
        else alert(titulo + (texto ? '\n' + texto : ''));
    }
    function inscripcionAbierta() {
        return datos ? datos.inscritos.filter(function (i) { return i.idInscripcion == abierto; })[0] : null;
    }
    function conMatricula(i) { return num(i.MontoMatricula) > 0 || i.Historica; }
    function conClinica(i) { return datos.programa.TieneClinica || (i.Clinicas || []).length > 0; }

    // ---------- Qué le falta a cada estudiante ----------
    function pagadoDe(i) { return (i.Cuotas || []).reduce(function (s, c) { return s + num(c.Monto); }, 0); }
    function estadoDe(i) {
        var cuotas = i.Cuotas || [], clinicas = i.Clinicas || [];
        var total = num(i.TotalPagar), pagado = pagadoDe(i);
        var e = {
            debe: i.EstadoInscripcion !== 'ABANDONO' && total > 0 && pagado < total - 0.009 ? total - pagado : 0,
            fotos: cuotas.filter(function (c) { return !c.TieneFoto; }).length + clinicas.filter(function (c) { return !c.TieneFoto; }).length,
            vouchers: cuotas.filter(function (c) { return sinVoucher(c.Voucher); }).length + clinicas.filter(function (c) { return sinVoucher(c.Voucher); }).length,
            fechas: cuotas.filter(function (c) { return !c.FechaPago; }).length,
            matricula: conMatricula(i) && (sinVoucher(i.VoucherMatricula) || (num(i.MontoMatricula) > 0 && !i.FotoMatricula))
        };
        e.cuotasFalta = e.debe > 0 || cuotas.some(function (c) { return !c.TieneFoto || sinVoucher(c.Voucher) || !c.FechaPago; });
        e.clinicaFalta = clinicas.some(function (c) { return !c.TieneFoto || sinVoucher(c.Voucher); });
        e.pendiente = e.cuotasFalta || e.clinicaFalta || e.matricula;
        return e;
    }
    // Texto corto de lo que falta (debajo del estado en la lista)
    function textoFalta(e) {
        var t = [];
        if (e.vouchers) t.push(plural(e.vouchers, 'voucher', 'vouchers'));
        if (e.fotos) t.push(plural(e.fotos, 'foto', 'fotos'));
        if (e.fechas) t.push(plural(e.fechas, 'fecha', 'fechas'));
        if (e.matricula) t.push('matrícula');
        return t.length ? 'Falta: ' + t.join(', ') : '';
    }

    // ---------- Filtros y estado guardado ----------
    function guardarEstado() {
        try {
            sessionStorage.setItem(CLAVE_ESTADO, JSON.stringify({
                sede: $('#prSede').val(), grado: $('#prGrado').val(), estado: $('#prEstado').val(),
                programa: $('#prPrograma').val(), buscar: $('#prBuscar').val() || '', vista: vista
            }));
        } catch (e) { /* sin almacenamiento */ }
    }
    var buscarGuardado = '';

    function delEstado(i) {
        var estado = $('#prEstado').val();
        if (estado === 'ABANDONO') return i.EstadoInscripcion === 'ABANDONO';
        if (estado === 'ACTIVO') return i.EstadoInscripcion !== 'ABANDONO';
        return true;
    }

    // ---------- Carga del programa ----------
    function cargar(mantener) {
        var programaID = $('#prPrograma').val();
        guardarEstado();
        if (!programaID) {
            datos = null;
            abierto = null;
            $('#prResultado').html('<div class="pr-card pr-vacio"><i class="fa fa-hand-point-up"></i>Elija un programa</div>');
            return $.Deferred().resolve().promise();
        }
        if (!mantener) $('#prResultado').html('<div class="pr-card pr-vacio"><i class="fa fa-spinner fa-spin"></i>Cargando...</div>');
        return $.post('ajax/pagosrapidos.ajax.php', { accion: 'listar', programaID: programaID }, null, 'json')
            .done(function (r) {
                if (!r || !r.success) {
                    $('#prResultado').html('<div class="pr-card pr-vacio">' + esc((r && r.mensaje) || 'No se pudo cargar') + '</div>');
                    return;
                }
                datos = r;
                armarPaneles();
                if (!mantener || !inscripcionAbierta()) {
                    // Se abre solo el primer pendiente: listo para registrar
                    var primero = visibles()[0];
                    abierto = null;
                    if (primero) abrir(primero.idInscripcion); else pintarFormulario();
                }
            })
            .fail(function () {
                $('#prResultado').html('<div class="pr-card pr-vacio text-danger"><i class="fa fa-exclamation-triangle"></i>No se pudo cargar la lista</div>');
            });
    }

    function armarPaneles() {
        $('#prResultado').html(
            '<div class="pr-paneles">' +
                '<div class="pr-card pr-lista-panel">' +
                    '<div class="pr-lista-cabeza">' +
                        '<div class="pr-buscar"><i class="fa fa-search"></i><input type="text" id="prBuscar" placeholder="Buscar estudiante o C.I." autocomplete="off" value="' + esc(buscarGuardado) + '"></div>' +
                        '<div class="pr-segmentos" id="prSegmentos"></div>' +
                    '</div>' +
                    '<div class="pr-lista" id="prLista"></div>' +
                '</div>' +
                '<div class="pr-card pr-form-panel" id="prFormulario"></div>' +
            '</div>');
        pintarLista();
    }

    function visibles() {
        if (!datos) return [];
        var termino = ($('#prBuscar').val() || '').trim().toUpperCase();
        return datos.inscritos.filter(function (i) {
            if (!delEstado(i)) return false;
            var p = estadoDe(i).pendiente;
            if (vista === 'pendientes' && !p) return false;
            if (vista === 'aldia' && p) return false;
            return !termino || (nombre(i) + ' ' + ci(i)).toUpperCase().indexOf(termino) !== -1;
        });
    }

    function pintarLista() {
        if (!datos) return;
        var delGrupo = datos.inscritos.filter(delEstado);
        var pendientes = delGrupo.filter(function (i) { return estadoDe(i).pendiente; }).length;
        var cuentas = { pendientes: pendientes, aldia: delGrupo.length - pendientes, todos: delGrupo.length };
        $('#prSegmentos').html(['pendientes', 'aldia', 'todos'].map(function (v) {
            return '<button type="button" data-vista="' + v + '" class="' + (v === vista ? 'activo' : '') + '"><b>' + cuentas[v] + '</b>' +
                { pendientes: 'Pendientes', aldia: 'Al día', todos: 'Todos' }[v] + '</button>';
        }).join(''));

        var lista = visibles();
        if (!lista.length) {
            $('#prLista').html('<div class="pr-vacio" style="padding:30px 10px"><i class="fa ' + (vista === 'pendientes' && !($('#prBuscar').val() || '') ? 'fa-check-circle" style="color:#86efac' : 'fa-user-slash') + '"></i>' +
                (vista === 'pendientes' && !($('#prBuscar').val() || '') ? '¡Todo al día!' : 'Sin resultados') + '</div>');
            return;
        }
        $('#prLista').html(lista.map(function (i) {
            var e = estadoDe(i);
            var estado = e.debe ? '<div class="pr-item-estado debe">Debe ' + bs(e.debe) + '<small>' + esc(textoFalta(e)) + '</small></div>'
                : e.pendiente ? '<div class="pr-item-estado debe">' + esc(textoFalta(e)) + '</div>'
                : '<div class="pr-item-estado ok"><i class="fa fa-check-circle"></i> Al día</div>';
            return '<button type="button" class="pr-item' + (i.idInscripcion == abierto ? ' activo' : '') + '" data-id="' + i.idInscripcion + '">' +
                '<div class="pr-item-datos"><strong>' + esc(nombre(i)) + '</strong><small>C.I. ' + esc(ci(i)) + '</small>' +
                    (i.Historica ? '<span class="pr-marca masiva" title="Subido por la carga masiva (Excel)">Excel</span>' : '') +
                    (i.EstadoInscripcion === 'ABANDONO' ? '<span class="pr-marca abandono">Abandono</span>' : '') + '</div>' +
                estado + '</button>';
        }).join(''));
    }

    // ---------- Formulario ----------
    function celdaFoto(clave, tieneFoto, urlFoto, esPdf) {
        return '<div class="pr-foto" data-clave="' + clave + '">' +
            (tieneFoto && esPdf ? '<a href="' + urlFoto + '" target="_blank" rel="noopener" class="pr-pdf" title="Ver PDF">PDF</a>' :
             tieneFoto ? '<img src="' + urlFoto + '&thumb=1&v=' + Date.now() + '" data-url="' + urlFoto + '" alt="Voucher" title="Ver foto">' : '') +
            // data-captura-foto: botón Cámara y recorte (captura-foto.js), como en las demás pantallas
            '<input type="file" accept="image/*" id="prFoto_' + clave + '" data-captura-foto>' +
            '<label for="prFoto_' + clave + '" class="' + (tieneFoto ? '' : 'falta') + '" title="' + (tieneFoto ? 'Cambiar foto (elegir archivo)' : 'Subir foto del voucher (elegir archivo)') + '"><i class="fa fa-upload"></i></label>' +
            '</div>';
    }
    // N° de voucher en dos partes (largo - corto, voucher-partes.js): necesita un id único por fila.
    // Las dos partes copian la clase pr-voucher; el valor unido está en el input con data-voucher-partes.
    function campoVoucher(voucher, obligatorio, clave) {
        return '<input type="text" class="form-control pr-voucher" id="prVoucher_' + clave + '" data-voucher-partes value="' + (sinVoucher(voucher) ? '' : esc(voucher)) + '"' +
            ' placeholder="' + (obligatorio ? 'N° de voucher' : 'Sin voucher') + '">';
    }
    function botonQuitar(titulo) {
        return '<button type="button" class="pr-icono pr-quitar" title="' + titulo + '"><i class="fa fa-trash-alt"></i></button>';
    }

    function filaCuota(c, n, i) {
        var clave = c.Idpagomodulo ? 'c' + c.Idpagomodulo : 'n' + (++consecutivo);
        return '<tr data-id="' + (c.Idpagomodulo || '') + '" data-clave="' + clave + '">' +
            '<td class="pr-n">' + n + '</td>' +
            '<td class="pr-c-monto"><input type="number" step="0.01" min="0" class="form-control pr-monto" placeholder="0.00" value="' + (c.Monto != null ? num(c.Monto).toFixed(2) : '') + '"></td>' +
            '<td class="pr-c-fecha"><input type="date" class="form-control pr-fecha" max="' + hoy() + '" value="' + esc(String(c.FechaPago || '').slice(0, 10)) + '"></td>' +
            '<td>' + campoVoucher(c.Voucher, !i.Historica, clave) + '</td>' +
            '<td class="pr-c-foto">' + celdaFoto(clave, !!c.TieneFoto, c.Idpagomodulo ? 'ajax/obtener-voucher-imagen.php?id=' + c.Idpagomodulo : '') + '</td>' +
            '<td class="pr-c-quitar">' + (!c.IdOrdenPago ? botonQuitar('Quitar cuota') : '') + '</td>' +
            '</tr>';
    }
    // Pago de clínica: claves "cl…" (las fotos se envían como foto_clinica_<clave>)
    function filaClinica(c, n, i) {
        var clave = c.IdPagoClinica ? 'clk' + c.IdPagoClinica : 'cln' + (++consecutivo);
        return '<tr data-tipo="clinica" data-id="' + (c.IdPagoClinica || '') + '" data-clave="' + clave + '">' +
            '<td class="pr-n">' + n + '</td>' +
            '<td class="pr-c-monto"><input type="number" step="0.01" min="0" class="form-control pr-monto-clinica" placeholder="0.00" value="' + (c.Monto != null ? num(c.Monto).toFixed(2) : '') + '"></td>' +
            '<td class="pr-c-fecha"><input type="date" class="form-control pr-fecha" max="' + hoy() + '" value="' + esc(String(c.FechaPago || '').slice(0, 10)) + '"></td>' +
            '<td>' + campoVoucher(c.Voucher, !i.Historica, clave) + (c.NumeroOrden ? '<span class="pr-orden">Orden ' + esc(c.NumeroOrden) + '</span>' : '') + '</td>' +
            '<td class="pr-c-foto">' + celdaFoto(clave, !!c.TieneFoto, c.IdPagoClinica ? 'ajax/obtener-voucher-clinica.php?id=' + c.IdPagoClinica : '', !!c.EsPdf) + '</td>' +
            '<td class="pr-c-quitar">' + (!c.IdPagoClinica || c.DeCargaRapida ? botonQuitar('Quitar pago de clínica') : '') + '</td>' +
            '</tr>';
    }
    function cabeceraFilas() {
        return '<thead><tr><th></th><th>Monto (Bs.)</th><th>Fecha de pago</th><th>N° de voucher</th><th>Foto</th><th></th></tr></thead>';
    }

    function pintarFormulario() {
        var i = inscripcionAbierta();
        if (!i) {
            $('#prFormulario').html('<div class="pr-vacio"><i class="fa fa-hand-point-left"></i>Elija un estudiante</div>');
            return;
        }
        var e = estadoDe(i);
        var cuotas = i.Cuotas || [];
        var filasCuotas = cuotas.map(function (c, k) { return filaCuota(c, k + 1, i); }).join('');
        if (!cuotas.length) filasCuotas = filaCuota({}, 1, i);
        var faltanCuotas = Math.max(1, (parseInt(i.NumeroCuotas, 10) || 1) - cuotas.length);
        if (!conMatricula(i) && pestana === 'matricula') pestana = 'cuotas';
        if (!conClinica(i) && pestana === 'clinica') pestana = 'cuotas';

        var pestanas = [{ id: 'cuotas', texto: 'Cuotas', cuenta: cuotas.length, punto: e.cuotasFalta }];
        if (conMatricula(i)) pestanas.push({ id: 'matricula', texto: 'Matrícula', punto: e.matricula });
        if (conClinica(i)) pestanas.push({ id: 'clinica', texto: 'Clínica', cuenta: (i.Clinicas || []).length, punto: e.clinicaFalta });

        $('#prFormulario').html(
            '<div class="pr-form-cabeza">' +
                '<div class="pr-form-nombre"><h3>' + esc(nombre(i)) + '</h3><span>C.I. ' + esc(ci(i)) + '</span>' +
                    (i.Historica ? '<span class="pr-marca masiva">Excel</span>' : '') +
                    (i.EstadoInscripcion === 'ABANDONO' ? '<span class="pr-marca abandono">Abandono</span>' : '') + '</div>' +
                '<div class="pr-resumen">' +
                    '<div class="pr-resumen-cifra"><small>Pagado</small><b id="prPagado">-</b></div>' +
                    '<div class="pr-resumen-cifra"><small>Total</small>' + (i.Historica
                        ? '<input type="number" step="0.01" min="0" id="prTotal" value="' + num(i.TotalPagar).toFixed(2) + '" title="Total a pagar del programa">'
                        : '<b>' + (num(i.TotalPagar) ? bs(i.TotalPagar) : '—') + '</b>') + '</div>' +
                    '<div class="pr-resumen-cifra" id="prSaldoCaja"><small>Debe</small><b id="prSaldo">-</b></div>' +
                    '<div class="pr-barra"><span id="prBarra" style="width:0"></span></div>' +
                '</div>' +
                (i.OrdenesPendientes ? '<span class="pr-aviso" title="Si registra aquí ese mismo pago, anule o valide la orden en Matriculados."><i class="fa fa-exclamation-triangle"></i> ' +
                    plural(i.OrdenesPendientes, 'orden de cuota pendiente', 'órdenes de cuota pendientes') + '</span>' : '') +
            '</div>' +
            '<div class="pr-pestanas">' + pestanas.map(function (p) {
                return '<button type="button" data-pestana="' + p.id + '" class="' + (p.id === pestana ? 'activo' : '') + '">' + p.texto +
                    (p.cuenta != null ? '<span class="pr-cuenta">' + p.cuenta + '</span>' : '') + (p.punto ? '<span class="pr-punto" title="Faltan datos"></span>' : '') + '</button>';
            }).join('') + '</div>' +

            // Cuotas
            '<div class="pr-panel' + (pestana === 'cuotas' ? ' activo' : '') + '" data-panel="cuotas">' +
                '<table class="pr-filas" id="prCuotas">' + cabeceraFilas() + '<tbody>' + filasCuotas + '</tbody></table>' +
                '<div class="pr-agregar">' +
                    '<button type="button" class="pr-btn-agregar" id="prAgregar"><i class="fa fa-plus"></i> Agregar cuota</button>' +
                    '<span class="pr-llenar" title="Crea las cuotas con el saldo repartido en partes iguales"><button type="button" id="prRepartir"><i class="fa fa-bolt"></i> Repartir saldo en</button>' +
                        '<input type="number" min="1" max="36" id="prNCuotas" value="' + faltanCuotas + '"> cuotas</span>' +
                '</div>' +
            '</div>' +

            // Matrícula
            (conMatricula(i) ? '<div class="pr-panel' + (pestana === 'matricula' ? ' activo' : '') + '" data-panel="matricula">' +
                '<table class="pr-filas" id="prMatricula">' + cabeceraFilas() + '<tbody><tr>' +
                    '<td class="pr-n"><i class="fa fa-id-card"></i></td>' +
                    '<td class="pr-c-monto"><input type="number" step="0.01" min="0" class="form-control pr-monto" placeholder="0.00" value="' + (num(i.MontoMatricula) > 0 ? num(i.MontoMatricula).toFixed(2) : '') + '"></td>' +
                    '<td class="pr-c-fecha"><input type="date" class="form-control pr-fecha" max="' + hoy() + '" value="' + esc(String(i.FechaInscripcion || '').slice(0, 10)) + '"></td>' +
                    '<td>' + campoVoucher(i.VoucherMatricula, !i.Historica, 'matricula') + '</td>' +
                    '<td class="pr-c-foto">' + celdaFoto('matricula', i.FotoMatricula, 'ajax/obtener-foto-matricula.php?idInscripcion=' + i.idInscripcion) + '</td><td></td>' +
                '</tr></tbody></table>' +
            '</div>' : '') +

            // Clínica
            (conClinica(i) ? '<div class="pr-panel' + (pestana === 'clinica' ? ' activo' : '') + '" data-panel="clinica">' +
                '<table class="pr-filas" id="prClinicas">' + cabeceraFilas() + '<tbody>' +
                    ((i.Clinicas || []).map(function (c, k) { return filaClinica(c, k + 1, i); }).join('') || '') + '</tbody></table>' +
                ((i.Clinicas || []).length ? '' : '<div class="pr-vacio-tabla" id="prSinClinicas">Sin pagos de clínica</div>') +
                '<div class="pr-agregar"><button type="button" class="pr-btn-agregar" id="prAgregarClinica"><i class="fa fa-plus"></i> Agregar pago de clínica</button></div>' +
            '</div>' : '') +

            '<div class="pr-error" id="prError" style="display:none"></div>' +
            '<div class="pr-form-pie">' +
                '<button type="button" class="pr-btn" id="prGuardar"><i class="fa fa-save"></i> Guardar</button>' +
                '<button type="button" class="pr-btn primario" id="prGuardarSiguiente">Guardar y siguiente <i class="fa fa-arrow-right"></i></button>' +
            '</div>');
        pintarFotosNuevas();
        renumerar();
    }

    function abrir(id) {
        abierto = id;
        cambios = false;
        fotosNuevas = {};
        borradas = {};
        borradasClinicas = {};
        $('.pr-item').removeClass('activo').filter('[data-id="' + id + '"]').addClass('activo');
        pintarFormulario();
        var $primero = $('#prFormulario .pr-panel.activo input:not([type=file])').filter(function () { return !this.value; }).first();
        ($primero.length ? $primero : $('#prFormulario .pr-panel.activo .pr-monto').first()).trigger('focus');
        if (window.innerWidth < 992) $('html, body').animate({ scrollTop: $('#prFormulario').offset().top - 80 }, 200);
    }

    // N° de cada fila y resumen pagado / debe mientras se escribe
    function renumerar() {
        var n = 0, pagado = 0;
        $('#prCuotas tbody tr[data-clave]').each(function () {
            var borrada = $(this).hasClass('pr-borrada');
            if (!borrada) { n++; pagado += num($(this).find('.pr-monto').val()); }
            $(this).find('.pr-n').text(borrada ? '–' : n);
        });
        var nc = 0;
        $('#prClinicas tbody tr[data-clave]').each(function () {
            var borrada = $(this).hasClass('pr-borrada');
            if (!borrada) nc++;
            $(this).find('.pr-n').text(borrada ? '–' : nc);
        });
        $('.pr-pestanas [data-pestana="cuotas"] .pr-cuenta').text(n);
        $('.pr-pestanas [data-pestana="clinica"] .pr-cuenta').text(nc);
        var i = inscripcionAbierta();
        if (!i) return;
        var total = i.Historica ? num($('#prTotal').val()) : num(i.TotalPagar);
        var saldo = total - pagado;
        $('#prPagado').text(bs(pagado));
        $('#prSaldoCaja').removeClass('debe ok pasa').addClass(!total ? '' : saldo < -0.009 ? 'pasa' : saldo > 0.009 ? 'debe' : 'ok')
            .find('small').text(saldo < -0.009 ? 'Pasa el total' : 'Debe');
        $('#prSaldo').html(!total ? '—' : saldo < -0.009 ? bs(-saldo) : saldo > 0.009 ? bs(saldo) : '<i class="fa fa-check-circle"></i> 0');
        $('#prBarra').css('width', total ? Math.min(100, pagado / total * 100) + '%' : '0');
    }

    function agregarCuota(monto) {
        var i = inscripcionAbierta();
        var $fila = $(filaCuota({ Monto: monto == null ? null : monto }, 0, i));
        $('#prCuotas tbody').append($fila);
        return $fila;
    }
    function filaVacia() {
        return !$(this).attr('data-id') && !num($(this).find('.pr-monto').val()) && !$(this).find('.pr-fecha').val() && !$(this).find(VOUCHER).val();
    }

    // Foto elegida: se achica a JPG (máx. 1600 px) y se muestra la vista previa
    function achicarFoto(archivo) {
        var d = $.Deferred();
        if (!/^image\//.test(archivo.type)) { d.reject('El archivo debe ser una imagen (JPG o PNG)'); return d.promise(); }
        var url = URL.createObjectURL(archivo);
        var img = new Image();
        img.onload = function () {
            var max = 1600, w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, max / Math.max(w, h));
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(w * k);
            canvas.height = Math.round(h * k);
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
            URL.revokeObjectURL(url);
            canvas.toBlob(function (blob) { blob ? d.resolve(blob) : d.reject('No se pudo leer la imagen'); }, 'image/jpeg', 0.85);
        };
        img.onerror = function () { URL.revokeObjectURL(url); d.reject('No se pudo leer la imagen'); };
        img.src = url;
        return d.promise();
    }
    function pintarFotosNuevas() {
        Object.keys(fotosNuevas).forEach(function (clave) {
            var $c = $('.pr-foto[data-clave="' + clave + '"]');
            $c.find('img, .pr-pdf').remove();
            $c.find('label').removeClass('falta').attr('title', 'Cambiar foto');
            $c.prepend('<img src="' + URL.createObjectURL(fotosNuevas[clave]) + '" alt="Foto nueva" title="Foto nueva">');
        });
    }

    // ---------- Guardar ----------
    function leerEditor() {
        var i = inscripcionAbierta();
        var d = { cuotas: [], borrar: Object.keys(borradas), clinicas: [], borrarClinicas: Object.keys(borradasClinicas) };
        if (i.Historica) d.total = $('#prTotal').val();
        var $m = $('#prMatricula tbody tr');
        if ($m.length) d.matricula = { monto: $m.find('.pr-monto').val(), fecha: $m.find('.pr-fecha').val(), voucher: $m.find(VOUCHER).val() };
        $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').each(function () {
            var $f = $(this);
            d.cuotas.push({ id: $f.attr('data-id') || null, clave: $f.attr('data-clave'),
                monto: $f.find('.pr-monto').val(), fecha: $f.find('.pr-fecha').val(), voucher: $f.find(VOUCHER).val() });
        });
        $('#prClinicas tbody tr[data-clave]').not('.pr-borrada').each(function () {
            var $f = $(this);
            d.clinicas.push({ id: $f.attr('data-id') || null, clave: $f.attr('data-clave'),
                monto: $f.find('.pr-monto-clinica').val(), fecha: $f.find('.pr-fecha').val(), voucher: $f.find(VOUCHER).val() });
        });
        return d;
    }

    // ---------- Permiso de Secretaría (botón solo para el ADM, 2026-12-11) ----------
    function pintarPermiso(habilitada) {
        $('#pr-permiso-sec')
            .attr('data-habilitada', habilitada ? '1' : '0')
            .toggleClass('habilitada', habilitada).toggleClass('bloqueada', !habilitada)
            .attr('title', 'Clic para ' + (habilitada ? 'bloquear' : 'habilitar') + ' esta página a Secretaría')
            .find('i').attr('class', 'fa ' + (habilitada ? 'fa-lock-open' : 'fa-lock')).end()
            .find('span').text('Secretaría: ' + (habilitada ? 'habilitada' : 'bloqueada'));
    }
    $('#pr-permiso-sec').on('click', function () {
        var $b = $(this);
        var habilitar = $b.attr('data-habilitada') !== '1';
        var enviar = function () {
            $b.prop('disabled', true);
            $.ajax({ url: 'ajax/pagosrapidos.ajax.php', method: 'POST', dataType: 'json',
                     data: { accion: 'permisoSecretaria', habilitar: habilitar ? '1' : '0' } })
                .done(function (r) {
                    if (!r || !r.success) { avisar('error', (r && r.mensaje) || 'No se pudo guardar el permiso'); return; }
                    pintarPermiso(!!r.habilitada);
                    avisar('success', r.habilitada ? 'Secretaría puede usar esta página' : 'Página bloqueada para Secretaría');
                })
                .fail(function () { avisar('error', 'No se pudo guardar el permiso'); })
                .always(function () { $b.prop('disabled', false); });
        };
        if (!window.Swal) { if (confirm((habilitar ? '¿Habilitar' : '¿Bloquear') + ' la Carga rápida de pagos para Secretaría?')) enviar(); return; }
        Swal.fire({
            type: 'question',
            title: habilitar ? '¿Habilitar para Secretaría?' : '¿Bloquear para Secretaría?',
            text: habilitar ? 'Secretaría verá la Carga rápida de pagos en su menú.' : 'Secretaría dejará de ver la Carga rápida de pagos.',
            showCancelButton: true, confirmButtonText: habilitar ? 'Habilitar' : 'Bloquear', cancelButtonText: 'Cancelar'
        }).then(function (res) { if (res.value) enviar(); });
    });

    function guardar(siguiente) {
        var i = inscripcionAbierta();
        if (!i) return;
        var fd = new FormData();
        fd.append('accion', 'guardar');
        fd.append('idInscripcion', i.idInscripcion);
        fd.append('datos', JSON.stringify(leerEditor()));
        Object.keys(fotosNuevas).forEach(function (clave) {
            fd.append(clave === 'matricula' ? 'foto_matricula' : (clave.indexOf('cl') === 0 ? 'foto_clinica_' : 'foto_cuota_') + clave, fotosNuevas[clave], clave + '.jpg');
        });
        var $botones = $('#prGuardar, #prGuardarSiguiente').prop('disabled', true);
        $('#prError').hide();
        $.ajax({ url: 'ajax/pagosrapidos.ajax.php', method: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
            .done(function (r) {
                if (!r || !r.success) {
                    $('#prError').text((r && r.mensaje) || 'No se pudo guardar').show();
                    $botones.prop('disabled', false);
                    return;
                }
                avisar('success', r.mensaje);
                var idGuardado = i.idInscripcion;
                // Orden de la lista antes de recargar: "siguiente" es el que venía después
                var antes = visibles().map(function (x) { return x.idInscripcion; });
                cambios = false;
                cargar(true).done(function () {
                    if (!datos) return;
                    if (!siguiente) { abrir(idGuardado); pintarLista(); return; }
                    var desde = antes.indexOf(idGuardado);
                    var orden = antes.slice(desde + 1).concat(antes.slice(0, Math.max(0, desde)));
                    var proximo = orden.filter(function (id) {
                        var x = datos.inscritos.filter(function (y) { return y.idInscripcion == id; })[0];
                        return x && estadoDe(x).pendiente;
                    })[0];
                    if (proximo) { abrir(proximo); pintarLista(); return; }
                    abierto = null;
                    pintarLista();
                    pintarFormulario();
                    avisar('success', '¡Programa al día!', 'No quedan estudiantes pendientes');
                });
            })
            .fail(function () {
                $('#prError').text('No se pudo guardar. Revise la conexión e intente de nuevo.').show();
                $botones.prop('disabled', false);
            });
    }

    // ---------- Selects ----------
    var idiomaSelect2 = { noResults: function () { return 'No se encontraron resultados'; }, searching: function () { return 'Buscando...'; } };
    if ($.fn.select2) {
        $('.pr-select2').select2({ width: '100%', language: idiomaSelect2 });
        $('#prPrograma').select2({
            width: '100%',
            placeholder: 'Elija el programa...',
            language: { noResults: function () { return 'No se encontraron programas'; }, searching: function () { return 'Buscando...'; } },
            templateResult: function (opcion) {
                var codigo = opcion.element ? $(opcion.element).attr('data-codigo') : '';
                if (!codigo) return opcion.text;
                return $('<span>').text(opcion.text).append($('<small class="pr-opcion-codigo">').text(codigo));
            },
            // Nombre, versión, código o sede; todas las palabras, en cualquier orden
            matcher: function (params, data) {
                var buscado = $.trim(params.term || '').toUpperCase();
                if (!buscado) return data;
                var $op = $(data.element || []);
                var texto = (data.text + ' ' + ($op.attr('data-codigo') || '') + ' ' + ($op.attr('data-sede') || '')).toUpperCase();
                return buscado.split(/\s+/).every(function (p) { return texto.indexOf(p) !== -1; }) ? data : null;
            }
        });
    }
    // Sede y grado acotan la lista de programas (Select2 no oculta opciones sueltas: se rearma)
    var $opcionesPrograma = $('#prPrograma option').clone();
    function programasDelFiltro() {
        var sede = $('#prSede').val() || '', grado = $('#prGrado').val() || '';
        var $sel = $('#prPrograma');
        var elegido = $sel.val();
        $sel.empty().append($opcionesPrograma.filter(function () {
            return !this.value || ((!sede || $(this).attr('data-sede') === sede) && (!grado || $(this).attr('data-grado') === grado));
        }).clone());
        var sigue = !!elegido && $sel.find('option[value="' + elegido + '"]').length > 0;
        $sel.val(sigue ? elegido : '').trigger('change.select2');
        return sigue;
    }
    function puedeSalir() {
        return !cambios || confirm('Hay cambios sin guardar. ¿Continuar sin guardarlos?');
    }

    // ---------- Eventos ----------
    $('#prPrograma').on('change', function () { cambios = false; cargar(false); });
    $('#prSede, #prGrado').on('change', function () {
        guardarEstado();
        if (!programasDelFiltro() && datos) cargar(false);
    });
    $('#prEstado').on('change', function () { guardarEstado(); pintarLista(); });

    $('#prResultado')
        // Lista
        .on('input', '#prBuscar', function () { buscarGuardado = this.value; guardarEstado(); pintarLista(); })
        .on('click', '#prSegmentos button', function () { vista = $(this).attr('data-vista'); guardarEstado(); pintarLista(); })
        .on('click', '.pr-item', function () {
            var id = $(this).attr('data-id');
            if (id == abierto || !puedeSalir()) return;
            abrir(id);
        })
        // Pestañas
        .on('click', '.pr-pestanas button', function () {
            pestana = $(this).attr('data-pestana');
            $('.pr-pestanas button').removeClass('activo').filter(this).addClass('activo');
            $('.pr-panel').removeClass('activo').filter('[data-panel="' + pestana + '"]').addClass('activo');
        })
        // Filas
        .on('click', '#prAgregar', function () {
            var $ultima = $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').last();
            var $fila = agregarCuota(num($ultima.find('.pr-monto').val()) || null);
            renumerar();
            cambios = true;
            $fila.find('.pr-fecha').trigger('focus');
        })
        .on('click', '#prRepartir', function () {
            var i = inscripcionAbierta();
            var n = Math.max(1, Math.min(36, parseInt($('#prNCuotas').val(), 10) || 1));
            $('#prCuotas tbody tr[data-clave]').filter(filaVacia).remove();
            var pagado = 0;
            $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').each(function () { pagado += num($(this).find('.pr-monto').val()); });
            var saldo = Math.round(((i.Historica ? num($('#prTotal').val()) : num(i.TotalPagar)) - pagado) * 100) / 100;
            if (saldo <= 0) { avisar('info', 'No hay saldo por repartir'); renumerar(); return; }
            var base = Math.floor(saldo / n * 100) / 100;
            for (var k = 0; k < n; k++) agregarCuota(k === n - 1 ? Math.round((saldo - base * (n - 1)) * 100) / 100 : base);
            renumerar();
            cambios = true;
            $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').eq(-n).find('.pr-fecha').trigger('focus');
        })
        .on('click', '#prAgregarClinica', function () {
            $('#prSinClinicas').remove();
            var $fila = $(filaClinica({}, 0, inscripcionAbierta()));
            $('#prClinicas tbody').append($fila);
            renumerar();
            cambios = true;
            $fila.find('.pr-monto-clinica').trigger('focus');
        })
        .on('click', '.pr-quitar', function () {
            var $f = $(this).closest('tr');
            var id = $f.attr('data-id');
            cambios = true;
            if (!id) { delete fotosNuevas[$f.attr('data-clave')]; $f.remove(); renumerar(); return; }
            // Una registrada se marca (se quita al guardar); otro clic la recupera
            var marcadas = $f.attr('data-tipo') === 'clinica' ? borradasClinicas : borradas;
            if (marcadas[id]) { delete marcadas[id]; $f.removeClass('pr-borrada'); $(this).attr('title', 'Quitar'); }
            else { marcadas[id] = true; $f.addClass('pr-borrada'); $(this).attr('title', 'Recuperar'); }
            renumerar();
        })
        .on('input change', '#prFormulario input', function () { cambios = true; })
        .on('input change', '.pr-monto, #prTotal', renumerar)
        .on('change', '.pr-foto input[type=file]', function () {
            var archivo = this.files && this.files[0];
            var clave = $(this).closest('.pr-foto').attr('data-clave');
            // Imagen elegida a mano: captura-foto.js abre el recorte y vuelve a avisar con la
            // imagen ya recortada (capturaProcesado); se espera a esa. Los PDF no pasan por ahí.
            if (archivo && /^image\//.test(archivo.type) && !this.dataset.capturaProcesado) return;
            this.value = '';
            if (!archivo) return;
            achicarFoto(archivo).done(function (blob) {
                fotosNuevas[clave] = blob;
                cambios = true;
                pintarFotosNuevas();
            }).fail(function (m) { avisar('warning', m); });
        })
        .on('click', '.pr-foto img', function () {
            var url = $(this).attr('data-url') || $(this).attr('src');
            if (url) window.open(url, '_blank');
        })
        // Enter pasa al siguiente campo de la pestaña; en el último, guarda y pasa al siguiente estudiante
        .on('keydown', '#prFormulario input:not([type=file])', function (e) {
            if (e.key !== 'Enter' || this.id === 'prBuscar') return;
            e.preventDefault();
            var $campos = $('#prFormulario .pr-panel.activo input:visible, #prTotal').not('[type=file]');
            var k = $campos.index(this);
            if (k >= 0 && k < $campos.length - 1) $campos.eq(k + 1).trigger('focus').trigger('select');
            else guardar(true);
        })
        .on('click', '#prGuardar', function () { guardar(false); })
        .on('click', '#prGuardarSiguiente', function () { guardar(true); });

    // Avisar antes de salir de la página con cambios sin guardar
    window.addEventListener('beforeunload', function (e) {
        if (cambios) { e.preventDefault(); e.returnValue = ''; }
    });

    // ---------- Al volver a la pantalla: mismos filtros y programa ----------
    try {
        var g = JSON.parse(sessionStorage.getItem(CLAVE_ESTADO) || 'null');
        if (g) {
            buscarGuardado = g.buscar || '';
            if (['pendientes', 'aldia', 'todos'].indexOf(g.vista) !== -1) vista = g.vista;
            ['Sede', 'Grado', 'Estado'].forEach(function (n) {
                var v = g[n.toLowerCase()];
                if (v && $('#pr' + n + ' option').filter(function () { return this.value === v; }).length) $('#pr' + n).val(v).trigger('change.select2');
            });
            programasDelFiltro();
            if (g.programa && $('#prPrograma option[value="' + g.programa + '"]').length) {
                $('#prPrograma').val(g.programa).trigger('change.select2');
                cargar(false);
            }
        }
    } catch (err) { /* sin almacenamiento */ }
});
