/*
 * Buscador con lupa encima de una tabla DataTables (mismo formato que el de Docentes).
 * Uso: <input class="buscador-tabla-dt" data-tabla="#kt_table_1">
 * Filtra con la búsqueda de DataTables: revisa todas las filas, no solo la página visible.
 * 'input' (no 'keyup'): también reacciona al borrar con el mouse, cortar o pegar.
 * El cuadro "Search:" propio de DataTables se oculta en gestion-registros.css.
 */
(function esperarJQueryBuscadorTabla() {
  if (typeof jQuery === 'undefined') { setTimeout(esperarJQueryBuscadorTabla, 100); return; }
  var temporizador = null;
  jQuery(document).on('input', '.buscador-tabla-dt', function () {
    var tabla = jQuery(this).data('tabla');
    var patron = jQuery(this).val().trim();
    clearTimeout(temporizador);
    temporizador = setTimeout(function () {
      if (jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable(tabla)) {
        jQuery(tabla).DataTable().search(patron).draw();
      }
    }, 200);
  });
})();
