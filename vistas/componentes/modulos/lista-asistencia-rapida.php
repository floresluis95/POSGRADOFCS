<?php
/**
 * Lista de asistencia en dos clics (2026-12-05): ventana para elegir programa y
 * módulo y abrir el PDF (generar-lista-asistencia-pdf.php). Se incluye en el Panel
 * y en Matriculados; la abre cualquier elemento con el atributo data-lista-asistencia.
 * Con data-programa-desde="#unSelect" el programa elegido ahí llega ya seleccionado.
 * Los módulos se piden a ajax/modulo.ajax.php (obtenerModulosPorProgramaId) y queda
 * elegido el que está en curso (o el próximo, o el último).
 * Solo para el personal (ADM, SEC, AUX).
 */
if (!in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC', 'AUX'], true)) {
    return;
}
$laProgramas = ProgramasModelos::ListaProgramaModelo();
?>
<div class="modal fade" id="modalListaAsistencia" tabindex="-1" role="dialog" aria-labelledby="laTitulo" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title text-white" id="laTitulo"><i class="fa fa-clipboard-list"></i> Lista de asistencia</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <div class="form-group">
          <label for="laPrograma" class="la-etiqueta">Programa</label>
          <select id="laPrograma" class="form-control" style="width:100%">
            <option value="">Seleccione un programa...</option>
            <?php foreach ($laProgramas as $p): ?>
            <option value="<?php echo (int) $p['ProgramaID']; ?>"><?php echo htmlspecialchars(EtiquetaPrograma($p, $laProgramas), ENT_QUOTES); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group mb-0">
          <label for="laModulo" class="la-etiqueta">Módulo</label>
          <select id="laModulo" class="form-control" style="width:100%" disabled>
            <option value="">Primero elija el programa</option>
          </select>
          <small class="text-muted d-block mt-1">Queda elegido el módulo en curso. Los estudiantes que abandonaron no salen desde el módulo en que dejaron.</small>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
        <button type="button" class="btn la-btn-abrir" id="laAbrir" disabled><i class="fa fa-file-pdf"></i> Abrir lista (PDF)</button>
      </div>
    </div>
  </div>
</div>

<style>
  /* !important: el tema pinta el título de los modales en gris oscuro y no se veía sobre el azul */
  #modalListaAsistencia .modal-header { background: #1e3c72 !important; color: #fff !important; border-bottom: 0; }
  #modalListaAsistencia .modal-header .modal-title,
  #modalListaAsistencia .modal-header .modal-title i { color: #fff !important; font-weight: 600; }
  #modalListaAsistencia .modal-header .close,
  #modalListaAsistencia .modal-header .close span { color: #fff !important; opacity: .9; text-shadow: none; }
  #modalListaAsistencia .la-etiqueta { font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .4px; }
  #modalListaAsistencia .la-btn-abrir { background: #1e3c72; color: #fff; font-weight: 600; }
  #modalListaAsistencia .la-btn-abrir:hover:not(:disabled) { background: #0f6674; color: #fff; }
</style>

<script>
(function esperarJQueryListaAsistencia() {
  if (typeof jQuery === 'undefined' || !jQuery.fn.modal) { setTimeout(esperarJQueryListaAsistencia, 100); return; }
  var $ = jQuery;
  var $modal = $('#modalListaAsistencia');
  var $programa = $('#laPrograma');
  var $modulo = $('#laModulo');
  var $abrir = $('#laAbrir');
  var consulta = 0;

  // Mover la ventana al final del body (evita que quede detrás de otro contenedor)
  $modal.appendTo('body');

  function conBuscador($select) {
    if ($.fn.select2 && !$select.hasClass('select2-hidden-accessible')) {
      $select.select2({ dropdownParent: $modal, width: '100%' });
    }
  }

  function fechaCorta(ymd) {
    var p = String(ymd || '').substring(0, 10).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : '';
  }

  function textoModulo(m, hoy) {
    var texto = (m.codigomodulo ? m.codigomodulo + ' – ' : '') + (m.nombremodulo || '');
    var ini = String(m.FechaInicio || '').substring(0, 10);
    var fin = String(m.FechaFinal || '').substring(0, 10);
    if (ini && fin) {
      texto += '  (' + fechaCorta(ini) + ' al ' + fechaCorta(fin) + (hoy >= ini && hoy <= fin ? ' · en curso' : '') + ')';
    }
    return texto;
  }

  function cargarModulos(programaID) {
    var miConsulta = ++consulta;
    $abrir.prop('disabled', true);
    if (!programaID) {
      $modulo.html('<option value="">Primero elija el programa</option>').prop('disabled', true).trigger('change.select2');
      return;
    }
    $modulo.html('<option value="">Cargando módulos...</option>').prop('disabled', true).trigger('change.select2');
    $.ajax({
      url: 'ajax/modulo.ajax.php',
      method: 'POST',
      dataType: 'json',
      data: { accion: 'obtenerModulosPorProgramaId', programaID: programaID }
    }).done(function (modulos) {
      if (miConsulta !== consulta) return;
      modulos = (modulos || []).filter(function (m) { return String(m.estadomodulo || '').toUpperCase() !== 'INACTIVO'; });
      if (!modulos.length) {
        $modulo.html('<option value="">Este programa no tiene módulos</option>').prop('disabled', true).trigger('change.select2');
        return;
      }
      var hoy = new Date().toLocaleDateString('sv-SE');
      // Elegido: el que está en curso; si no, el próximo en empezar; si no, el último
      var elegido = null, proximo = null;
      modulos.forEach(function (m) {
        var ini = String(m.FechaInicio || '').substring(0, 10);
        var fin = String(m.FechaFinal || '').substring(0, 10);
        if (ini && fin && hoy >= ini && hoy <= fin && !elegido) elegido = m.Idmodulo;
        if (ini && ini > hoy && !proximo) proximo = m.Idmodulo;
      });
      elegido = elegido || proximo || modulos[modulos.length - 1].Idmodulo;

      $modulo.empty();
      modulos.forEach(function (m) {
        $modulo.append($('<option>').val(m.Idmodulo).text(textoModulo(m, hoy)));
      });
      $modulo.prop('disabled', false).val(String(elegido)).trigger('change.select2');
      $abrir.prop('disabled', false);
    }).fail(function () {
      if (miConsulta !== consulta) return;
      $modulo.html('<option value="">No se pudieron cargar los módulos</option>').prop('disabled', true).trigger('change.select2');
    });
  }

  $programa.on('change', function () { cargarModulos($(this).val()); });
  $modulo.on('change', function () { $abrir.prop('disabled', !$(this).val()); });

  $abrir.on('click', function () {
    var programaID = $programa.val(), moduloID = $modulo.val();
    if (!programaID || !moduloID) return;
    window.open('vistas/componentes/generar-lista-asistencia-pdf.php?moduloID=' + encodeURIComponent(moduloID) +
      '&programaID=' + encodeURIComponent(programaID), '_blank');
  });

  // Abrir la ventana (con el programa de otro select, si se indicó)
  $(document).on('click', '[data-lista-asistencia]', function (e) {
    e.preventDefault();
    var desde = $(this).attr('data-programa-desde');
    var programaID = desde ? $(desde).val() : '';
    $modal.modal('show');
    conBuscador($programa);
    conBuscador($modulo);
    if (programaID && programaID !== $programa.val()) {
      $programa.val(programaID).trigger('change');
    } else if (!$programa.val()) {
      cargarModulos('');
    }
  });
})();
</script>
