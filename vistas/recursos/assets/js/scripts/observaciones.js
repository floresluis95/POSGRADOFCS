/**
 * Observaciones del estudiante en Matriculados (botón 💬 de cada fila).
 * Se anota qué está mal o falta revisar (pagos mal registrados, datos, documentos...);
 * queda pendiente hasta marcarla resuelta. El número rojo del botón = pendientes.
 * Datos: ajax/observacion.ajax.php → modelos/observacion.modelo.php
 * El "Informe de observaciones" (PDF) sale por ajax/reportes.ajax.php con los filtros de arriba.
 */
$(function () {
    'use strict';
    var actual = null;   // { id, $boton }
    var tipoElegido = 'PAGOS';

    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }
    function fecha(f) {
        if (!f) return '';
        var p = String(f).split(/[- :]/);
        return p.length >= 5 ? p[2] + '/' + p[1] + '/' + p[0] + ' ' + p[3] + ':' + p[4] : f;
    }
    function aviso(tipo, texto) {
        if (window.Swal) Swal.fire({ type: tipo, title: texto, timer: tipo === 'success' ? 1200 : undefined, showConfirmButton: tipo !== 'success' });
        else alert(texto);
    }

    // Número de pendientes en el botón de la fila (sin recargar la tabla: se queda en la misma página)
    function pintarBoton(pendientes, total) {
        if (!actual) return;
        var $b = actual.$boton;
        $b.toggleClass('tiene-pendientes', pendientes > 0).find('.mt-obs-num').remove();
        if (pendientes > 0) $b.append('<span class="mt-obs-num">' + pendientes + '</span>');
        $b.attr('title', pendientes ? pendientes + ' observación(es) pendiente(s)' : (total ? 'Observaciones (todas resueltas)' : 'Anotar una observación'));
    }

    function cargar() {
        $('#obLista').html('<div class="ob-vacio"><i class="fa fa-spinner fa-spin"></i></div>');
        $.post('ajax/observacion.ajax.php', { accion: 'listar', idInscripcion: actual.id }, null, 'json').done(function (r) {
            if (!r || !r.success) { $('#obLista').html('<div class="ob-vacio">' + esc((r && r.mensaje) || 'No se pudo cargar') + '</div>'); return; }
            if (!r.migracion) {
                $('#obLista').html('<div class="ob-vacio text-danger">Falta ejecutar la migración 47 (mantenimiento/observacion_inscripcion.sql).</div>');
                $('#obGuardar').prop('disabled', true);
                return;
            }
            $('#obGuardar').prop('disabled', false);
            $('#obTipos').html(Object.keys(r.tipos).map(function (k) {
                return '<label><input type="radio" name="obTipo" value="' + k + '"' + (k === tipoElegido ? ' checked' : '') + '><span>' + esc(r.tipos[k]) + '</span></label>';
            }).join(''));
            var lista = r.observaciones || [];
            var pendientes = lista.filter(function (o) { return o.Estado === 'PENDIENTE'; }).length;
            pintarBoton(pendientes, lista.length);
            if (!lista.length) { $('#obLista').html('<div class="ob-vacio">Sin observaciones</div>'); return; }
            $('#obLista').html(lista.map(function (o) {
                var resuelta = o.Estado === 'RESUELTA';
                var acciones = '';
                if (r.puedeResolver) {
                    acciones += resuelta
                        ? '<button type="button" class="ob-reabrir" data-id="' + o.IdObservacion + '" title="Volver a pendiente"><i class="fa fa-undo"></i></button>'
                        : '<button type="button" class="ob-resolver" data-id="' + o.IdObservacion + '"><i class="fa fa-check"></i> Resuelta</button>';
                }
                if (r.puedeEliminar) acciones += '<button type="button" class="ob-eliminar" data-id="' + o.IdObservacion + '" title="Eliminar"><i class="fa fa-trash-alt"></i></button>';
                return '<div class="ob-item' + (resuelta ? ' resuelta' : '') + '">' +
                    '<div class="ob-item-cab">' +
                        '<span class="ob-chip ' + (resuelta ? 'resuelta' : 'pendiente') + '">' + (resuelta ? 'Resuelta' : 'Pendiente') + '</span>' +
                        '<span class="ob-chip">' + esc(r.tipos[o.Tipo] || o.Tipo) + '</span>' +
                        '<span>' + esc(fecha(o.FechaRegistro)) + (o.ResponsableRegistro ? ' · ' + esc(o.ResponsableRegistro) : '') + '</span>' +
                        (acciones ? '<span class="ob-acciones">' + acciones + '</span>' : '') +
                    '</div>' +
                    '<div class="ob-detalle">' + esc(o.Detalle) + '</div>' +
                    (resuelta ? '<div class="ob-solucion"><i class="fa fa-check-circle"></i> ' + (o.Solucion ? esc(o.Solucion) + ' — ' : '') +
                        esc(fecha(o.FechaSolucion)) + (o.ResponsableSolucion ? ' · ' + esc(o.ResponsableSolucion) : '') + '</div>' : '') +
                '</div>';
            }).join(''));
        }).fail(function () {
            $('#obLista').html('<div class="ob-vacio text-danger">No se pudo cargar</div>');
        });
    }

    function enviar(datos, despues) {
        return $.post('ajax/observacion.ajax.php', datos, null, 'json').done(function (r) {
            if (!r || !r.success) { aviso('error', (r && r.mensaje) || 'No se pudo guardar'); return; }
            if (despues) despues();
            cargar();
        }).fail(function () { aviso('error', 'No se pudo guardar. Revise la conexión.'); });
    }

    $(document).on('click', '.mt-btn-observaciones', function () {
        var $b = $(this);
        actual = { id: $b.attr('data-idinscripcion'), $boton: $b };
        $('#obEstudiante').text($b.attr('data-estudiante-nombre') || '');
        $('#obPrograma').text($b.attr('data-programa-nombre') || 'Observaciones');
        $('#obDetalle').val('');
        $('#obContador').text('0 / 2000');
        $('#modalObservaciones').modal('show');
        cargar();
    });
    $('#modalObservaciones').on('shown.bs.modal', function () { $('#obDetalle').trigger('focus'); });

    $(document).on('change', 'input[name="obTipo"]', function () { tipoElegido = this.value; });
    $('#obDetalle').on('input', function () { $('#obContador').text(this.value.length + ' / 2000'); })
        .on('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) $('#obGuardar').trigger('click'); });

    $('#obGuardar').on('click', function () {
        var detalle = $.trim($('#obDetalle').val());
        if (!detalle) { $('#obDetalle').trigger('focus'); return; }
        var $btn = $(this).prop('disabled', true);
        enviar({ accion: 'registrar', idInscripcion: actual.id, tipo: $('input[name="obTipo"]:checked').val() || 'OTRO', detalle: detalle }, function () {
            $('#obDetalle').val('');
            $('#obContador').text('0 / 2000');
        }).always(function () { $btn.prop('disabled', false); });
    });

    $(document).on('click', '.ob-resolver', function () {
        var id = $(this).attr('data-id');
        var resolver = function (solucion) { enviar({ accion: 'resolver', idObservacion: id, solucion: solucion || '' }); };
        if (!window.Swal) { resolver(prompt('¿Qué se hizo? (opcional)') || ''); return; }
        // La ventana de Bootstrap retiene el foco (focusin.bs.modal) y el cuadro de SweetAlert,
        // que queda fuera de ella, no deja escribir. Se suelta; Bootstrap lo vuelve a poner al abrirse otra vez.
        $(document).off('focusin.bs.modal');
        Swal.fire({
            title: 'Marcar como resuelta', input: 'textarea', inputPlaceholder: '¿Qué se hizo? (opcional)',
            inputAttributes: { maxlength: 500 }, showCancelButton: true, confirmButtonText: 'Resuelta', cancelButtonText: 'Cancelar'
        }).then(function (res) {
            if (res && (res.value !== undefined) && !res.dismiss) resolver(res.value);
        });
    });
    $(document).on('click', '.ob-reabrir', function () { enviar({ accion: 'reabrir', idObservacion: $(this).attr('data-id') }); });
    $(document).on('click', '.ob-eliminar', function () {
        var id = $(this).attr('data-id');
        var borrar = function () { enviar({ accion: 'eliminar', idObservacion: id }); };
        if (!window.Swal) { if (confirm('¿Eliminar esta observación?')) borrar(); return; }
        Swal.fire({ type: 'warning', title: '¿Eliminar esta observación?', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: '#c53030' })
            .then(function (res) { if (res && res.value) borrar(); });
    });

    // Informe de observaciones (PDF) con los filtros de arriba: sede, grado y programa
    $('#btnInformeObservaciones').on('click', function () {
        var abrir = function (estado) {
            var $f = $('<form method="POST" action="ajax/reportes.ajax.php" target="_blank" style="display:none"></form>');
            var campos = {
                tipo_reporte: 'observaciones', estado: estado || '',
                sede: $('#selectSedeFiltro').val() || '', grado: $('#selectGradoFiltro').val() || '',
                programa_id: $('#selectProgramaFiltro').val() || ''
            };
            Object.keys(campos).forEach(function (k) { $f.append($('<input type="hidden">').attr('name', k).val(campos[k])); });
            $f.appendTo('body').trigger('submit').remove();
        };
        if (!window.Swal) { abrir(''); return; }
        Swal.fire({
            title: 'Informe de observaciones', input: 'select',
            inputOptions: { '': 'Todas (pendientes y resueltas)', PENDIENTE: 'Solo pendientes', RESUELTA: 'Solo resueltas' },
            showCancelButton: true, confirmButtonText: 'Generar PDF', cancelButtonText: 'Cancelar'
        }).then(function (res) { if (res && res.value !== undefined && !res.dismiss) abrir(res.value); });
    });
});
