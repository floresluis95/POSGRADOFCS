/**
 * Carga rápida de pagos por programa (vistas/componentes/pagosrapidos.php, solo ADM).
 * Lista a los inscritos con lo que les falta y abre un editor en la misma fila para
 * completar matrícula y cuotas (monto, fecha, voucher y foto). Las fotos se achican en
 * el navegador (JPG de hasta 1600 px) antes de subir, para que el envío sea rápido.
 * jQuery y SweetAlert los carga la plantilla después de la vista: se espera a DOMContentLoaded.
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    var $ = window.jQuery;
    var HISTORICO = 'CARGA HISTÓRICA';
    var CLAVE_ESTADO = 'pagosrapidos.estado';

    var datos = null;          // respuesta de "listar": { programa, inscritos }
    var abierto = null;        // idInscripcion con el editor abierto
    var fotosNuevas = {};      // clave → Blob (foto ya achicada) del editor abierto
    var borradas = {};         // Idpagomodulo marcados para quitar
    var borradasClinicas = {}; // IdPagoClinica marcados para quitar
    var consecutivo = 0;       // claves de filas nuevas
    var cambios = false;       // se escribió algo en el editor abierto

    // ---------- Ayudantes ----------
    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html().replace(/"/g, '&quot;'); }
    function num(v) { return parseFloat(v) || 0; }
    function bs(v) { return 'Bs. ' + num(v).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function hoy() { return new Date().toLocaleDateString('en-CA'); }
    function sinVoucher(v) { v = String(v || '').trim(); return !v || v.toUpperCase() === HISTORICO; }
    function nombre(i) { return [i.Apaterno, i.Amaterno, i.Nombre].filter(Boolean).join(' '); }
    function ci(i) { return (i.Ci || '') + (i.Complemento ? '-' + i.Complemento : ''); }
    function avisar(tipo, titulo, texto) {
        if (window.Swal) Swal.fire({ type: tipo, title: titulo, text: texto || '', timer: tipo === 'success' ? 1400 : undefined, showConfirmButton: tipo !== 'success' });
        else alert(titulo + (texto ? '\n' + texto : ''));
    }

    // Lo que le falta a una inscripción (para las etiquetas y el filtro)
    function faltantes(i) {
        var f = [];
        var cuotas = i.Cuotas || [];
        var pagado = cuotas.reduce(function (s, c) { return s + num(c.Monto); }, 0);
        if (i.Historica && !cuotas.length) f.push('Sin cuotas');
        var sinV = cuotas.filter(function (c) { return sinVoucher(c.Voucher); }).length;
        var sinF = cuotas.filter(function (c) { return !c.TieneFoto; }).length;
        var sinFecha = cuotas.filter(function (c) { return !c.FechaPago; }).length;
        if (sinV) f.push(sinV + ' sin voucher');
        if (sinFecha) f.push(sinFecha + ' sin fecha');
        if (sinF) f.push(sinF + ' sin foto');
        var conMatricula = num(i.MontoMatricula) > 0 || i.Historica;
        if (conMatricula && sinVoucher(i.VoucherMatricula)) f.push('Matrícula sin voucher');
        else if (num(i.MontoMatricula) > 0 && !i.FotoMatricula) f.push('Matrícula sin foto');
        if (i.Historica && cuotas.length && pagado < num(i.TotalPagar) - 0.009) f.push('Saldo ' + bs(num(i.TotalPagar) - pagado));
        // Clínicas confirmadas sin voucher o sin foto
        var clinicas = i.Clinicas || [];
        var cliV = clinicas.filter(function (c) { return sinVoucher(c.Voucher); }).length;
        var cliF = clinicas.filter(function (c) { return !c.TieneFoto; }).length;
        if (cliV) f.push(cliV + ' clínica' + (cliV === 1 ? '' : 's') + ' sin voucher');
        if (cliF) f.push(cliF + ' clínica' + (cliF === 1 ? '' : 's') + ' sin foto');
        return f;
    }
    function pagadoDe(i) { return (i.Cuotas || []).reduce(function (s, c) { return s + num(c.Monto); }, 0); }

    // ---------- Lista ----------
    function guardarEstado() {
        try {
            sessionStorage.setItem(CLAVE_ESTADO, JSON.stringify({
                sede: $('#prSede').val(), grado: $('#prGrado').val(), estado: $('#prEstado').val(),
                programa: $('#prPrograma').val(), buscar: $('#prBuscar').val(), solo: $('#prSoloFaltan').is(':checked')
            }));
        } catch (e) { /* sin almacenamiento */ }
    }

    function cargar(conservarAbierto) {
        var programaID = $('#prPrograma').val();
        guardarEstado();
        if (!programaID) {
            datos = null;
            $('#prResultado').html('<div class="pr-vacio"><i class="fa fa-list-alt"></i>Elija un programa para ver a sus inscritos.</div>');
            return $.Deferred().resolve().promise();
        }
        if (!conservarAbierto) cerrarEditor();
        $('#prResultado').html('<div class="pr-vacio"><i class="fa fa-spinner fa-spin"></i>Cargando inscritos...</div>');
        return $.post('ajax/pagosrapidos.ajax.php', { accion: 'listar', programaID: programaID }, null, 'json')
            .done(function (r) {
                if (!r || !r.success) {
                    $('#prResultado').html('<div class="pr-vacio">' + esc((r && r.mensaje) || 'No se pudo cargar') + '</div>');
                    return;
                }
                datos = r;
                pintarLista();
            })
            .fail(function () {
                $('#prResultado').html('<div class="pr-vacio text-danger"><i class="fa fa-exclamation-triangle"></i>No se pudo cargar la lista.</div>');
            });
    }

    // Filtro Estado: Activos (todo lo que no es abandono), Abandonos o Todos
    function delEstado(i) {
        var estado = $('#prEstado').val();
        if (estado === 'ABANDONO') return i.EstadoInscripcion === 'ABANDONO';
        if (estado === 'ACTIVO') return i.EstadoInscripcion !== 'ABANDONO';
        return true;
    }

    function visibles() {
        if (!datos) return [];
        var termino = $('#prBuscar').val().trim().toUpperCase();
        var solo = $('#prSoloFaltan').is(':checked');
        return datos.inscritos.filter(function (i) {
            if (i.idInscripcion == abierto) return true; // el que se está editando no desaparece
            if (!delEstado(i)) return false;
            if (solo && !faltantes(i).length) return false;
            if (!termino) return true;
            return (nombre(i) + ' ' + ci(i)).toUpperCase().indexOf(termino) !== -1;
        });
    }

    function pintarLista() {
        if (!datos) return;
        var todos = datos.inscritos.filter(delEstado);
        var conFaltas = todos.filter(function (i) { return faltantes(i).length; }).length;
        var lista = visibles();
        var html = '<div class="pr-cifras">' +
            '<div class="pr-cifra"><b>' + todos.length + '</b><span>' + ({ ACTIVO: 'Inscritos activos', ABANDONO: 'Abandonos' }[$('#prEstado').val()] || 'Inscritos') + '</span></div>' +
            '<div class="pr-cifra ok"><b>' + (todos.length - conFaltas) + '</b><span>Completos</span></div>' +
            '<div class="pr-cifra falta"><b>' + conFaltas + '</b><span>Con datos faltantes</span></div>' +
            '</div>';
        if (!lista.length) {
            html += '<div class="pr-vacio"><i class="fa fa-check-circle" style="color:#15803d"></i>' +
                (todos.length ? 'No hay estudiantes con datos faltantes' + ($('#prBuscar').val() ? ' con esa búsqueda' : '') + '.' : (datos.inscritos.length ? 'No hay estudiantes con ese estado.' : 'El programa no tiene inscritos.')) + '</div>';
            $('#prResultado').html(html);
            return;
        }
        html += '<div class="table-responsive"><table class="pr-tabla"><thead><tr>' +
            '<th>Estudiante</th><th class="pr-num pr-ocultar-movil">Total</th><th class="pr-num pr-ocultar-movil">Pagado</th>' +
            '<th class="pr-num">Saldo</th><th>Falta</th><th></th></tr></thead><tbody>';
        lista.forEach(function (i) {
            var f = faltantes(i);
            var pagado = pagadoDe(i);
            var total = num(i.TotalPagar);
            html += '<tr class="pr-fila' + (i.idInscripcion == abierto ? ' abierta' : '') + '" data-id="' + i.idInscripcion + '">' +
                '<td class="pr-nombre"><strong>' + esc(nombre(i)) + '</strong><small>C.I. ' + esc(ci(i)) + '</small> ' +
                    (i.Historica ? '<span class="pr-chip info" title="Subido por la carga masiva desde Excel">Carga masiva</span>' : '') +
                    (i.EstadoInscripcion === 'ABANDONO' ? '<span class="pr-chip abandono">Abandono</span>' : '') + '</td>' +
                '<td class="pr-num pr-ocultar-movil">' + (total ? bs(total) : '-') + '</td>' +
                '<td class="pr-num pr-ocultar-movil">' + bs(pagado) + '</td>' +
                '<td class="pr-num">' + (total ? bs(Math.max(0, total - pagado)) : '-') + '</td>' +
                '<td>' + (f.length ? f.map(function (t) { return '<span class="pr-chip falta">' + esc(t) + '</span>'; }).join('')
                                   : '<span class="pr-chip ok">Completo</span>') + '</td>' +
                '<td class="text-right"><button type="button" class="pr-btn pr-abrir">' +
                    (i.idInscripcion == abierto ? '<i class="fa fa-chevron-up"></i> Cerrar' : '<i class="fa fa-pen"></i> Completar') + '</button></td>' +
                '</tr>';
            if (i.idInscripcion == abierto) html += '<tr class="pr-editor-fila"><td colspan="6" class="pr-editor-celda">' + editorHtml(i) + '</td></tr>';
        });
        html += '</tbody></table></div>';
        $('#prResultado').html(html);
        if (abierto) pintarFotosNuevas();
    }

    // ---------- Editor ----------
    function celdaFoto(clave, tieneFoto, urlFoto, esPdf) {
        return '<div class="pr-foto" data-clave="' + clave + '">' +
            (tieneFoto && esPdf ? '<a href="' + urlFoto + '" target="_blank" rel="noopener" class="pr-btn" title="Ver el PDF del voucher"><i class="fa fa-file-pdf"></i> PDF</a>' :
             tieneFoto ? '<img src="' + urlFoto + '&thumb=1&v=' + Date.now() + '" data-url="' + urlFoto + '" alt="Foto del voucher">' : '<span class="pr-sin-foto">Sin foto</span>') +
            '<input type="file" accept="image/*" id="prFoto_' + clave + '">' +
            '<label for="prFoto_' + clave + '" class="pr-btn"><i class="fa fa-camera"></i> ' + (tieneFoto ? 'Cambiar' : 'Subir') + '</label>' +
            '</div>';
    }

    function filaCuota(c, n, historica) {
        var clave = c.Idpagomodulo ? 'c' + c.Idpagomodulo : 'n' + (++consecutivo);
        var conOrden = !!c.IdOrdenPago;
        return '<tr data-id="' + (c.Idpagomodulo || '') + '" data-clave="' + clave + '">' +
            '<td class="pr-n">' + n + '</td>' +
            '<td class="pr-c-monto"><input type="number" step="0.01" min="0" class="form-control pr-monto" value="' + (c.Monto != null ? num(c.Monto).toFixed(2) : '') + '"></td>' +
            '<td class="pr-c-fecha"><input type="date" class="form-control pr-fecha" max="' + hoy() + '" value="' + esc(String(c.FechaPago || '').slice(0, 10)) + '"></td>' +
            '<td><input type="text" class="form-control pr-voucher" data-voucher-partes value="' + (sinVoucher(c.Voucher) ? '' : esc(c.Voucher)) + '"' +
                (sinVoucher(c.Voucher) ? ' placeholder="Sin voucher"' : '') + '></td>' +
            '<td class="pr-c-foto">' + celdaFoto(clave, !!c.TieneFoto, c.Idpagomodulo ? 'ajax/obtener-voucher-imagen.php?id=' + c.Idpagomodulo : '') + '</td>' +
            '<td class="pr-c-quitar">' + (historica && !conOrden
                ? '<button type="button" class="pr-btn peligro pr-quitar" title="Quitar esta cuota"><i class="fa fa-trash"></i></button>' : '') + '</td>' +
            '</tr>';
    }

    // Pago de clínica: claves "cl…" (las fotos se envían como foto_clinica_<clave>)
    function filaClinica(c, n, historica) {
        var clave = c.IdPagoClinica ? 'clk' + c.IdPagoClinica : 'cln' + (++consecutivo);
        var quitar = historica && (!c.IdPagoClinica || c.DeCargaRapida);
        return '<tr data-tipo="clinica" data-id="' + (c.IdPagoClinica || '') + '" data-clave="' + clave + '">' +
            '<td class="pr-n">' + n + '</td>' +
            '<td class="pr-c-monto"><input type="number" step="0.01" min="0" class="form-control pr-monto-clinica" value="' + (c.Monto != null ? num(c.Monto).toFixed(2) : '') + '"></td>' +
            '<td class="pr-c-fecha"><input type="date" class="form-control pr-fecha" max="' + hoy() + '" value="' + esc(String(c.FechaPago || '').slice(0, 10)) + '"></td>' +
            '<td><input type="text" class="form-control pr-voucher" data-voucher-partes value="' + (sinVoucher(c.Voucher) ? '' : esc(c.Voucher)) + '"' +
                (sinVoucher(c.Voucher) ? ' placeholder="Sin voucher"' : '') + '>' +
                (c.NumeroOrden ? '<small class="text-muted">Orden ' + esc(c.NumeroOrden) + '</small>' : '') + '</td>' +
            '<td class="pr-c-foto">' + celdaFoto(clave, !!c.TieneFoto, c.IdPagoClinica ? 'ajax/obtener-voucher-clinica.php?id=' + c.IdPagoClinica : '', !!c.EsPdf) + '</td>' +
            '<td class="pr-c-quitar">' + (quitar ? '<button type="button" class="pr-btn peligro pr-quitar" title="Quitar este pago de clínica"><i class="fa fa-trash"></i></button>' : '') + '</td>' +
            '</tr>';
    }

    // Sección Clínicas: si el programa cobra clínicas o el estudiante ya tiene pagos de clínica
    function seccionClinicas(i) {
        var clinicas = i.Clinicas || [];
        if (!(datos.programa.TieneClinica || clinicas.length)) return '';
        var filas = clinicas.map(function (c, k) { return filaClinica(c, k + 1, i.Historica); }).join('');
        return '<h4><i class="fa fa-tooth"></i> Pagos de clínica <span class="text-muted" style="font-weight:400">(no cuentan para el saldo del programa)</span></h4>' +
            '<table class="pr-subtabla" id="prClinicas"><thead><tr><th>N°</th><th class="pr-c-monto">Monto</th><th class="pr-c-fecha">Fecha de pago</th><th>N° de voucher</th><th class="pr-c-foto">Foto</th><th class="pr-c-quitar"></th></tr></thead>' +
            '<tbody>' + (filas || '<tr class="pr-sin-clinicas"><td colspan="6" class="text-center text-muted">Sin pagos de clínica</td></tr>') + '</tbody></table>' +
            (i.Historica
                ? '<div style="margin-top:8px"><button type="button" class="pr-btn" id="prAgregarClinica"><i class="fa fa-plus"></i> Agregar pago de clínica</button></div>'
                : '<p class="pr-nota"><i class="fa fa-info-circle"></i> Los pagos de clínica nuevos de este estudiante se registran con su orden de clínica (Matriculados). Aquí se corrigen los ya confirmados.</p>');
    }

    function editorHtml(i) {
        var cuotas = i.Cuotas || [];
        var filas = cuotas.map(function (c, k) { return filaCuota(c, k + 1, i.Historica); }).join('');
        if (i.Historica && !cuotas.length) filas += filaCuota({ FechaPago: '' }, 1, true);
        var conMatricula = num(i.MontoMatricula) > 0 || i.Historica;
        return '<div class="pr-editor" data-id="' + i.idInscripcion + '">' +
            '<div class="pr-editor-cabeza">' +
                (i.Historica
                    ? '<div class="pr-campo"><label for="prTotal">Total a pagar del programa (Bs.)</label>' +
                      '<input type="number" step="0.01" min="0" class="form-control" id="prTotal" style="width:170px" value="' + num(i.TotalPagar).toFixed(2) + '"></div>'
                    : '<div class="pr-campo"><label>Total a pagar del programa</label><strong style="line-height:34px">' + (num(i.TotalPagar) ? bs(i.TotalPagar) : 'Sin plan de pago') + '</strong></div>') +
                '<div class="pr-campo"><label>Pagado / saldo</label><span style="line-height:34px" id="prResumenSaldo"></span></div>' +
            '</div>' +
            (conMatricula
                ? '<h4><i class="fa fa-id-card"></i> Matrícula</h4>' +
                  '<table class="pr-subtabla" id="prMatricula"><thead><tr><th></th><th class="pr-c-monto">Monto</th><th class="pr-c-fecha">Fecha de pago</th><th>N° de voucher</th><th class="pr-c-foto">Foto</th><th class="pr-c-quitar"></th></tr></thead><tbody>' +
                  '<tr><td class="pr-n">M</td>' +
                  '<td class="pr-c-monto"><input type="number" step="0.01" min="0" class="form-control pr-monto" value="' + (num(i.MontoMatricula) > 0 ? num(i.MontoMatricula).toFixed(2) : '') + '"></td>' +
                  '<td class="pr-c-fecha"><input type="date" class="form-control pr-fecha" max="' + hoy() + '" value="' + esc(String(i.FechaInscripcion || '').slice(0, 10)) + '"></td>' +
                  '<td><input type="text" class="form-control pr-voucher" data-voucher-partes value="' + (sinVoucher(i.VoucherMatricula) ? '' : esc(i.VoucherMatricula)) + '"' + (sinVoucher(i.VoucherMatricula) ? ' placeholder="Sin voucher"' : '') + '></td>' +
                  '<td class="pr-c-foto">' + celdaFoto('matricula', i.FotoMatricula, 'ajax/obtener-foto-matricula.php?idInscripcion=' + i.idInscripcion) + '</td><td></td></tr>' +
                  '</tbody></table>'
                : '') +
            '<h4><i class="fa fa-list-ol"></i> Cuotas pagadas</h4>' +
            '<table class="pr-subtabla" id="prCuotas"><thead><tr><th>N°</th><th class="pr-c-monto">Monto</th><th class="pr-c-fecha">Fecha de pago</th><th>N° de voucher</th><th class="pr-c-foto">Foto</th><th class="pr-c-quitar"></th></tr></thead>' +
            '<tbody>' + (filas || '<tr class="pr-sin-cuotas"><td colspan="6" class="text-center text-muted">Sin cuotas pagadas</td></tr>') + '</tbody></table>' +
            (i.Historica ? '' : '<p class="pr-nota"><i class="fa fa-info-circle"></i> Las cuotas nuevas de este estudiante se registran con su orden de pago (Matriculados). Aquí se corrigen las ya pagadas.</p>') +
            seccionClinicas(i) +
            '<div class="pr-error" id="prError" style="display:none"></div>' +
            '<div class="pr-acciones">' +
                '<div class="pr-grupo">' + (i.Historica
                    ? '<button type="button" class="pr-btn" id="prAgregar"><i class="fa fa-plus"></i> Agregar cuota</button>' +
                      '<span class="pr-repartir">o repartir el saldo en <input type="number" min="1" max="36" class="form-control" id="prNCuotas" value="1"> cuotas ' +
                      '<button type="button" class="pr-btn" id="prRepartir"><i class="fa fa-magic"></i> Crear</button></span>'
                    : '') + '</div>' +
                '<div class="pr-grupo">' +
                    '<button type="button" class="pr-btn pr-cancelar">Cancelar</button>' +
                    '<button type="button" class="pr-btn primario" id="prGuardar"><i class="fa fa-save"></i> Guardar</button>' +
                    '<button type="button" class="pr-btn primario" id="prGuardarSiguiente"><i class="fa fa-forward"></i> Guardar y siguiente</button>' +
                '</div>' +
            '</div>' +
        '</div>';
    }

    function inscripcionAbierta() {
        return datos ? datos.inscritos.filter(function (i) { return i.idInscripcion == abierto; })[0] : null;
    }

    function abrirEditor(id) {
        abierto = id;
        cambios = false;
        fotosNuevas = {};
        borradas = {};
        borradasClinicas = {};
        pintarLista();
        renumerar();
        var $fila = $('.pr-fila[data-id="' + id + '"]');
        if ($fila.length) $('html, body').animate({ scrollTop: $fila.offset().top - 90 }, 200);
        $('.pr-editor .pr-monto:first').trigger('focus');
    }
    function cerrarEditor() {
        abierto = null;
        cambios = false;
        fotosNuevas = {};
        borradas = {};
        borradasClinicas = {};
    }

    // N° de cada cuota y resumen pagado/saldo mientras se escribe
    function renumerar() {
        var n = 0, pagado = 0;
        $('#prCuotas tbody tr[data-clave]').each(function () {
            var borrada = $(this).hasClass('pr-borrada');
            if (!borrada) {
                n++;
                pagado += num($(this).find('.pr-monto').val());
            }
            $(this).find('.pr-n').text(borrada ? '–' : n);
        });
        var nc = 0;
        $('#prClinicas tbody tr[data-clave]').each(function () {
            var borrada = $(this).hasClass('pr-borrada');
            if (!borrada) nc++;
            $(this).find('.pr-n').text(borrada ? '–' : nc);
        });
        var i = inscripcionAbierta();
        if (!i) return;
        var total = i.Historica ? num($('#prTotal').val()) : num(i.TotalPagar);
        var saldo = total - pagado;
        $('#prResumenSaldo').html(bs(pagado) + ' / ' + (total ? '<b style="color:' + (saldo < -0.009 ? '#b91c1c' : saldo > 0.009 ? '#b45309' : '#15803d') + '">' +
            (saldo < -0.009 ? 'pasa el total por ' + bs(-saldo) : bs(saldo)) + '</b>' : '-'));
    }

    function agregarFila(monto, fecha) {
        var $tbody = $('#prCuotas tbody');
        $tbody.find('.pr-sin-cuotas').remove();
        var $fila = $(filaCuota({ Monto: monto == null ? null : monto, FechaPago: fecha || '' }, 0, true));
        $tbody.append($fila);
        renumerar();
        return $fila;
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
            $c.find('img, .pr-sin-foto, .pr-nueva').remove();
            $c.prepend('<img src="' + URL.createObjectURL(fotosNuevas[clave]) + '" alt="Foto nueva"><span class="pr-nueva">Nueva</span>');
        });
    }

    // Datos del editor para enviar
    function leerEditor() {
        var i = inscripcionAbierta();
        var d = { cuotas: [], borrar: Object.keys(borradas), clinicas: [], borrarClinicas: Object.keys(borradasClinicas) };
        if (i.Historica) d.total = $('#prTotal').val();
        var $m = $('#prMatricula tbody tr');
        if ($m.length) d.matricula = { monto: $m.find('.pr-monto').val(), fecha: $m.find('.pr-fecha').val(), voucher: $m.find('.pr-voucher').val() };
        $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').each(function () {
            var $f = $(this);
            d.cuotas.push({ id: $f.attr('data-id') || null, clave: $f.attr('data-clave'),
                monto: $f.find('.pr-monto').val(), fecha: $f.find('.pr-fecha').val(), voucher: $f.find('.pr-voucher').val() });
        });
        $('#prClinicas tbody tr[data-clave]').not('.pr-borrada').each(function () {
            var $f = $(this);
            d.clinicas.push({ id: $f.attr('data-id') || null, clave: $f.attr('data-clave'),
                monto: $f.find('.pr-monto-clinica').val(), fecha: $f.find('.pr-fecha').val(), voucher: $f.find('.pr-voucher').val() });
        });
        return d;
    }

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
                cerrarEditor();
                cargar(true).done(function () {
                    if (!siguiente || !datos) return;
                    // El próximo (en el orden de la lista) que todavía tenga datos faltantes
                    var lista = datos.inscritos.filter(function (x) { return delEstado(x) || x.idInscripcion == idGuardado; });
                    var desde = lista.findIndex(function (x) { return x.idInscripcion == idGuardado; });
                    for (var k = 1; k <= lista.length; k++) {
                        var x = lista[(desde + k) % lista.length];
                        if (x.idInscripcion != idGuardado && faltantes(x).length) { abrirEditor(x.idInscripcion); return; }
                    }
                    avisar('success', 'No quedan estudiantes con datos faltantes en este programa');
                });
            })
            .fail(function () {
                $('#prError').text('No se pudo guardar (revise la conexión e intente de nuevo).').show();
                $botones.prop('disabled', false);
            });
    }

    // ---------- Eventos ----------
    // Programa con buscador (Select2): se busca por nombre, versión, código o sede
    // Sede, Grado y Estado: Select2 como los demás selects del sistema (Matriculados)
    var idiomaSelect2 = { noResults: function () { return 'No se encontraron resultados'; }, searching: function () { return 'Buscando...'; } };
    if ($.fn.select2) {
        $('.pr-select2').select2({ width: '100%', language: idiomaSelect2 });
        $('#prPrograma').select2({
            width: '100%',
            placeholder: 'Elija el programa...',
            language: { noResults: function () { return 'No se encontraron programas'; }, searching: function () { return 'Buscando...'; } },
            // El código del programa, pequeño y gris debajo del nombre (como en Matriculados)
            templateResult: function (opcion) {
                var codigo = opcion.element ? $(opcion.element).attr('data-codigo') : '';
                if (!codigo) return opcion.text;
                return $('<span>').text(opcion.text).append($('<small class="pr-opcion-codigo">').text(codigo));
            },
            matcher: function (params, data) {
                var buscado = $.trim(params.term || '').toUpperCase();
                if (!buscado) return data;
                var $op = $(data.element || []);
                var texto = (data.text + ' ' + ($op.attr('data-codigo') || '') + ' ' + ($op.attr('data-sede') || '')).toUpperCase();
                // Todas las palabras escritas, en cualquier orden
                return buscado.split(/\s+/).every(function (p) { return texto.indexOf(p) !== -1; }) ? data : null;
            }
        });
    }
    $('#prPrograma').on('change', function () { cargar(false); });

    // Sede y grado: la lista de programas muestra solo los de esa sede y ese grado (las
    // opciones se guardan al cargar y se vuelven a armar; Select2 no oculta opciones sueltas)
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
    $('#prSede, #prGrado').on('change', function () {
        guardarEstado();
        // Si el programa elegido no es de esa sede o grado, se quita (y la lista con él)
        if (!programasDelFiltro() && datos) cargar(false);
    });
    $('#prEstado').on('change', function () { guardarEstado(); if (!abierto) pintarLista(); });
    // Con un estudiante abierto no se vuelve a dibujar la lista (se perdería lo escrito):
    // el filtro se aplica al guardar o cerrar
    $('#prBuscar').on('input', function () { guardarEstado(); if (!abierto) pintarLista(); });
    $('#prSoloFaltan').on('change', function () { guardarEstado(); if (!abierto) pintarLista(); });

    $('#prResultado')
        .on('click', '.pr-abrir', function () {
            var id = $(this).closest('.pr-fila').attr('data-id');
            if (abierto == id) { cerrarEditor(); pintarLista(); return; }
            if (abierto && cambios && !confirm('Hay un estudiante abierto. ¿Abrir otro sin guardar sus cambios?')) return;
            abrirEditor(id);
        })
        .on('click', '.pr-cancelar', function () { cerrarEditor(); pintarLista(); })
        .on('click', '#prAgregar', function () {
            var $ultima = $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').last();
            agregarFila(null, '').find('.pr-monto').val($ultima.find('.pr-monto').val() || '').trigger('focus');
            renumerar();
        })
        .on('click', '#prAgregarClinica', function () {
            var $tbody = $('#prClinicas tbody');
            $tbody.find('.pr-sin-clinicas').remove();
            var $fila = $(filaClinica({ FechaPago: '' }, 0, true));
            $tbody.append($fila);
            renumerar();
            cambios = true;
            $fila.find('.pr-monto-clinica').trigger('focus');
        })
        .on('click', '#prRepartir', function () {
            var i = inscripcionAbierta();
            var n = Math.max(1, Math.min(36, parseInt($('#prNCuotas').val(), 10) || 1));
            var pagado = 0;
            $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').each(function () { pagado += num($(this).find('.pr-monto').val()); });
            var saldo = Math.round(((i.Historica ? num($('#prTotal').val()) : num(i.TotalPagar)) - pagado) * 100) / 100;
            // Una fila nueva vacía (la que aparece sola) se reemplaza
            $('#prCuotas tbody tr[data-clave]').filter(function () {
                return !$(this).attr('data-id') && !num($(this).find('.pr-monto').val()) && !$(this).find('.pr-fecha').val() && !$(this).find('.pr-voucher').val();
            }).remove();
            if (saldo <= 0) { avisar('info', 'No queda saldo por repartir'); renumerar(); return; }
            var base = Math.floor(saldo / n * 100) / 100;
            for (var k = 0; k < n; k++) {
                agregarFila(k === n - 1 ? Math.round((saldo - base * (n - 1)) * 100) / 100 : base, '');
            }
            renumerar();
            $('#prCuotas tbody tr[data-clave]').not('.pr-borrada').eq(-n).find('.pr-fecha').trigger('focus');
        })
        .on('click', '.pr-quitar', function () {
            var $f = $(this).closest('tr');
            var id = $f.attr('data-id');
            if (!id) { delete fotosNuevas[$f.attr('data-clave')]; $f.remove(); renumerar(); return; }
            // Una registrada se marca (se quita al guardar); otro clic la recupera
            var marcadas = $f.attr('data-tipo') === 'clinica' ? borradasClinicas : borradas;
            if (marcadas[id]) { delete marcadas[id]; $f.removeClass('pr-borrada'); }
            else { marcadas[id] = true; $f.addClass('pr-borrada'); }
            renumerar();
        })
        .on("input change", ".pr-editor input", function () { cambios = true; })
        .on('input change', '.pr-monto, #prTotal', renumerar)
        .on('change', '.pr-foto input[type=file]', function () {
            var archivo = this.files && this.files[0];
            var clave = $(this).closest('.pr-foto').attr('data-clave');
            this.value = '';
            if (!archivo) return;
            achicarFoto(archivo).done(function (blob) {
                fotosNuevas[clave] = blob;
                pintarFotosNuevas();
            }).fail(function (m) { avisar('warning', m); });
        })
        .on('click', '.pr-foto img', function () {
            var url = $(this).attr('data-url') || $(this).attr('src');
            if (url) window.open(url, '_blank');
        })
        // Enter en un campo pasa al siguiente (más rápido que el mouse); en el último, guarda
        .on('keydown', '.pr-editor input:not([type=file])', function (e) {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            var $campos = $('.pr-editor input:visible').not('[type=file]');
            var k = $campos.index(this);
            if (k >= 0 && k < $campos.length - 1) $campos.eq(k + 1).trigger('focus').trigger('select');
            else guardar(true);
        })
        .on('click', '#prGuardar', function () { guardar(false); })
        .on('click', '#prGuardarSiguiente', function () { guardar(true); });

    // Al volver a la pantalla: mismo programa, búsqueda y filtro
    try {
        var e = JSON.parse(sessionStorage.getItem(CLAVE_ESTADO) || 'null');
        if (e) {
            $('#prBuscar').val(e.buscar || '');
            $('#prSoloFaltan').prop('checked', e.solo !== false);
            ['Sede', 'Grado', 'Estado'].forEach(function (n) {
                var v = e[n.toLowerCase()];
                if (v && $('#pr' + n + ' option').filter(function () { return this.value === v; }).length) $('#pr' + n).val(v).trigger('change.select2');
            });
            programasDelFiltro();
            if (e.programa && $('#prPrograma option[value="' + e.programa + '"]').length) {
                $('#prPrograma').val(e.programa).trigger('change.select2');
                cargar(false);
            }
        }
    } catch (err) { /* sin almacenamiento */ }
});
