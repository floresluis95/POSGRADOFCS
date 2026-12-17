/**
 * "Quitar por validar" (solo ADM, 2026-12-17): para una orden de cuota, clínica o
 * certificado que quedó con voucher por validar (EXTRAVIADO) por error. Se elige:
 *   - Eliminar la orden (se borra por completo), o
 *   - Volver a pendiente (se cancela el "por validar"; después se puede eliminar o validar).
 * La usan Órdenes de pago (ordenespago.js) y Matriculados > Gestión de pagos
 * (inscripcionmodulo.js, ordenpagoclinica.js, ordenpagocertificado.js).
 * Requiere jQuery, SweetAlert2 (v8) y window.esAdminOrdenes.
 */
(function () {
    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }

    // Botón para poner junto a la orden (vacío si no es ADM)
    window.botonQuitarPorValidar = function (idOrdenPago, descripcion, idRecarga, clases) {
        if (!window.esAdminOrdenes) return '';
        return '<button type="button" class="' + (clases || 'btn btn-sm btn-link text-danger') + ' btn-quitar-por-validar"' +
            ' data-id="' + idOrdenPago + '" data-descripcion="' + esc(descripcion || '') + '" data-recarga="' + esc(idRecarga || '') + '"' +
            ' title="Eliminar la orden o volverla a pendiente"><i class="fa fa-trash-alt"></i> Quitar por validar</button>';
    };

    /**
     * Pregunta qué hacer y lo envía. alTerminar() se llama si salió bien.
     */
    window.quitarPorValidar = function (idOrdenPago, descripcion, alTerminar) {
        Swal.fire({
            type: 'warning', // SweetAlert2 v8
            title: 'Quitar voucher por validar',
            html: '<div style="text-align:left;font-size:14px;">' +
                    (descripcion ? '<div style="margin-bottom:8px;"><strong>' + esc(descripcion) + '</strong></div>' : '') +
                    '<div style="font-size:13px;color:#991b1b;background:#fef2f2;border-left:3px solid #dc2626;border-radius:4px;padding:8px 10px;">' +
                        'Si el estudiante <strong>sí pagó</strong> con esta orden, no la quite: registre el voucher cuando Tesoro dé el código.' +
                    '</div>' +
                  '</div>',
            input: 'radio',
            inputOptions: {
                eliminar: 'Eliminar la orden (se borra por completo)',
                pendiente: 'Volver a pendiente (cancelar el "por validar")'
            },
            inputValue: 'eliminar',
            showCancelButton: true,
            confirmButtonText: 'Continuar',
            confirmButtonColor: '#dc2626',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            focusCancel: true,
            inputValidator: function (v) { return v ? undefined : 'Elija una opción'; }
        }).then(function (res) {
            if (res.value === undefined || res.dismiss) return;
            $.ajax({
                url: 'ajax/ordenpago.ajax.php',
                method: 'POST',
                dataType: 'json',
                data: { accion: 'quitarPorValidar', idOrdenPago: idOrdenPago, eliminar: res.value === 'eliminar' ? '1' : '0' },
                success: function (resp) {
                    var ok = resp && resp.success;
                    Swal.fire({ type: ok ? 'success' : 'warning', title: ok ? 'Listo' : 'Atención',
                                text: (resp && resp.mensaje) || 'No se pudo quitar el voucher por validar',
                                timer: ok ? 2000 : undefined, showConfirmButton: !ok });
                    if (ok && typeof alTerminar === 'function') alTerminar();
                },
                error: function () {
                    Swal.fire({ type: 'error', title: 'Error', text: 'No se pudo quitar el voucher por validar' });
                }
            });
        });
    };

    // Matriculados: al terminar se recarga la pestaña igual que al anular una orden.
    // En algunas páginas jQuery se carga al final de la plantilla: se espera a que esté.
    function enlazar() {
        $(document).on('click', '.btn-quitar-por-validar', function (e) {
            e.preventDefault();
            var $b = $(this);
            window.quitarPorValidar($b.data('id'), $b.data('descripcion'), function () {
                var recarga = $b.data('recarga');
                if (recarga) $(document).trigger('orden-anulada', [recarga]);
            });
        });
    }
    if (window.jQuery) enlazar(); else window.addEventListener('load', enlazar);
})();
