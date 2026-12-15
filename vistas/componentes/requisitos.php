<?php
    $Validar = new FuncionesControladores();
    $Validar -> ValidarSessionControlador();
    date_default_timezone_set("America/La_Paz");
?>

<body class="kt-page--loading-enabled kt-page--loading kt-quick-panel--right kt-demo-panel--right kt-offcanvas-panel--right kt-header--fixed kt-header--minimize-menu kt-header-mobile--fixed kt-subheader--enabled kt-subheader--transparent kt-aside--enabled kt-aside--left kt-aside--fixed kt-page--loading">
<!-- Estilos compartidos de las pantallas de gestión (encabezado de tarjeta, tabla y modales). Sin ellos el título blanco queda sobre fondo blanco. -->
<link rel="stylesheet" href="vistas/recursos/assets/css/gestion-registros.css?v=<?php echo filemtime(__DIR__ . '/../recursos/assets/css/gestion-registros.css'); ?>">
<style>
.ayuda-req { opacity: .7; cursor: help; font-size: 12px; }
.ayuda-req:hover { opacity: 1; }
/* El modal del requisito va en z-index 1500: las ventanas de aviso y la pregunta del cobro, encima */
.swal2-container { z-index: 1600 !important; }
</style>
  <div id="kt_header_mobile" class="kt-header-mobile  kt-header-mobile--fixed " >
    <div class="kt-header-mobile__logo">
      <a href="panel">
         <img alt="<?php echo htmlspecialchars(InstitucionModelo::NombreSistema()); ?>" src="<?php echo InstitucionModelo::LogoUrl('LOGO_SISTEMA'); ?>" height="36" />
      </a>
    </div>
    <div class="kt-header-mobile__toolbar">
      <button class="kt-header-mobile__toolbar-toggler kt-header-mobile__toolbar-toggler--left" id="kt_aside_mobile_toggler"><span></span></button>
      <button class="kt-header-mobile__toolbar-toggler" id="kt_header_mobile_toggler"><span></span></button>
      <button class="kt-header-mobile__toolbar-topbar-toggler" id="kt_header_mobile_topbar_toggler"><i class="flaticon-more-1"></i></button>
    </div>
  </div>

  <div class="kt-grid kt-grid--hor kt-grid--root" style="background:#E0DEDE;">
    <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--ver kt-page">
      <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-wrapper" id="kt_wrapper">

    <?php
      $NavBar = new FuncionesControladores();
      $NavBar -> NavBarControlador();
    ?>
    <button class="kt-aside-close " id="kt_aside_close_btn"><i class="la la-close"></i></button>
    <?php
      $Sidebar = new FuncionesControladores();
      $Sidebar -> SidebarControlador();
    ?>
        <!-- Estructura del tema (kt-body / kt-content con el pie adentro): sin ella
             el alto de la página se calcula mal y no deja desplazarse hasta abajo. -->
        <div class="kt-body kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-grid--stretch" id="kt_body">
          <div class="kt-content kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor" id="kt_content">
            <!-- begin:: Subheader -->
            <div class="kt-subheader   kt-grid__item" id="kt_subheader">
              <div class="kt-container ">
                <div class="kt-subheader__main">
                  <h2>CATÁLOGO DE REQUISITOS</h2>
                  <span class="kt-subheader__separator kt-hidden"></span>
                  <div class="kt-subheader__breadcrumbs">
                    <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
                    <span class="kt-subheader__breadcrumbs-separator"></span>
                    <h3>REQUISITOS DE MATRICULACIÓN</h3>
                  </div>
                </div>
                <div class="kt-subheader__toolbar">
                  <div class="kt-subheader__wrapper">
                  <div id="lafecha" style="font-size:13pt"></div>
                  </div>
                </div>
              </div>
            </div>
<!-- end:: Subheader -->

<div class="kt-container kt-grid__item kt-grid__item--fluid">
      <section>
        <div class="card shadow-sm">
          <div class="card-header bg-gradient-primary d-flex justify-content-between align-items-center">
            <h4 class="card-title text-white mb-0">
              <i class="fas fa-clipboard-check"></i> Requisitos que se piden al matricularse
            </h4>
            <button type="button" class="btn btn-success btn-sm" id="btnNuevoRequisito">
              <i class="fas fa-plus mr-1"></i> Nuevo requisito
            </button>
          </div>
          <div class="card-body">
            <!-- Una sola fila: filtro de grado (con buscador) a la izquierda y buscador por nombre
                 a la derecha (mismo formato que Docentes). Las explicaciones van en el ícono ⓘ
                 de cada columna, en lugar de un párrafo. -->
            <div class="row mb-3 align-items-center">
              <div class="col-md-4 mb-2 mb-md-0">
                <select id="filtroGradoRequisito" class="form-control" aria-label="Grado académico">
                  <option value="">Todos los grados</option>
                  <option value="DIPLOMADO">DIPLOMADO</option>
                  <option value="ESPECIALIDAD">ESPECIALIDAD</option>
                  <option value="MAESTRIA">MAESTRÍA</option>
                  <option value="DOCTORADO">DOCTORADO</option>
                </select>
              </div>
              <div class="col-md-4 offset-md-4">
                <div class="input-group">
                  <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-search"></i></span>
                  </div>
                  <input type="text" class="form-control" id="buscadorRequisitos" placeholder="Buscar requisito..." autocomplete="off">
                </div>
              </div>
            </div>
            <div class="table-responsive">
              <table class="table table-hover table-bordered align-middle mb-0">
                <thead class="thead-dark">
                  <tr>
                    <th class="text-center" style="width:8%;">Orden</th>
                    <th>Requisito</th>
                    <th class="text-center" style="width:14%;">Se pide en <i class="fas fa-info-circle ayuda-req" title="Grados a los que aplica. Si no se elige ninguno, se pide en todos."></i></th>
                    <th class="text-center" style="width:11%;">Obligatorio <i class="fas fa-info-circle ayuda-req" title="Cuenta para el avance N/M de Matriculados."></i></th>
                    <th class="text-center" style="width:11%;">Automático <i class="fas fa-info-circle ayuda-req" title="Se marca como entregado al validar el voucher de matrícula (documentos que genera el sistema)."></i></th>
                    <th class="text-center" style="width:13%;">Cobro <i class="fas fa-info-circle ayuda-req" title="Con orden de pago: su precio por grado se pone en Costos de certificados y la orden se genera en Gestión de pagos > Certificados. Al validar el voucher queda entregado solo."></i></th>
                    <th class="text-center" style="width:9%;">Entregados</th>
                    <th class="text-center" style="width:9%;">Estado <i class="fas fa-info-circle ayuda-req" title="Un requisito inactivo deja de pedirse, pero se conservan las entregas ya registradas."></i></th>
                    <th class="text-center" style="width:13%;">Acciones <i class="fas fa-info-circle ayuda-req" title="Eliminar solo aparece si ningún estudiante lo entregó ni pagó; si no, se desactiva."></i></th>
                  </tr>
                </thead>
                <tbody id="tablaCatalogoRequisitos">
                  <tr><td colspan="9" class="text-center text-muted">Cargando...</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>
</div>

<?php
  $Footer = new FuncionesControladores();
  $Footer -> FooterResumidoControlador();
?>
          </div>
        </div>
      </div>
    </div>
  </div>

<!-- Modal: nuevo / editar requisito -->
<div class="modal fade" id="modalRequisito" tabindex="-1" role="dialog" aria-hidden="true" style="z-index:1500;">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <form id="formRequisito" autocomplete="off">
        <div class="modal-header bg-gradient-primary">
          <h5 class="modal-title text-white" id="tituloModalRequisito">Nuevo requisito</h5>
          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="idRequisito" id="reqId" value="0">
          <div class="form-group">
            <label for="reqNombre">Nombre <span class="text-danger">*</span></label>
            <input type="text" class="form-control" name="nombre" id="reqNombre" maxlength="150" required style="text-transform:uppercase;"
                   placeholder="Ej.: CERTIFICADO DE SALUD">
          </div>
          <div class="form-group">
            <label for="reqOrden">Orden en la lista</label>
            <input type="number" class="form-control" name="orden" id="reqOrden" min="0" max="999"
                   placeholder="Vacío = al final">
          </div>
          <div class="form-group">
            <label class="d-block">Se pide en <small class="text-muted">(ninguno marcado = todos los grados)</small></label>
            <?php foreach (['DIPLOMADO' => 'DIPLOMADO', 'ESPECIALIDAD' => 'ESPECIALIDAD', 'MAESTRIA' => 'MAESTRÍA', 'DOCTORADO' => 'DOCTORADO'] as $grado => $etiqueta) { ?>
            <div class="custom-control custom-checkbox custom-control-inline">
              <input type="checkbox" class="custom-control-input chk-grado" id="reqGrado<?php echo $grado; ?>" name="grados[]" value="<?php echo $grado; ?>">
              <label class="custom-control-label" for="reqGrado<?php echo $grado; ?>"><?php echo $etiqueta; ?></label>
            </div>
            <?php } ?>
          </div>
          <!-- Solo al editar: al crear se pregunta con una ventana al guardar -->
          <div class="form-group" id="reqCobroGrupo" style="display:none;">
            <label for="reqCobro">Cobro</label>
            <select class="form-control" id="reqCobro">
              <option value="0">No se cobra: solo se entrega</option>
              <option value="1">Se cobra con orden de pago</option>
            </select>
            <small class="form-text text-muted" id="reqCobroAyuda">Su precio por grado se pone en Costos de certificados; la orden se genera en Gestión de pagos &gt; Certificados.</small>
          </div>
          <div class="custom-control custom-checkbox mb-2">
            <input type="checkbox" class="custom-control-input" id="reqObligatorio" checked>
            <label class="custom-control-label" for="reqObligatorio">Obligatorio</label>
          </div>
          <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="reqAutomatico">
            <label class="custom-control-label" for="reqAutomatico">Automático (se marca al validar el voucher de matrícula)</label>
          </div>
          <div class="small text-muted mt-1" id="reqAutomaticoNota" style="display:none;">Uno que se cobra se marca solo al validar el voucher de su orden.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-success" id="btnGuardarRequisito"><i class="fas fa-save"></i> Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// jQuery y SweetAlert se cargan al final de la plantilla: esperar a que estén.
document.addEventListener('DOMContentLoaded', function () {
    var catalogo = [];
    var nombresGrado = { DIPLOMADO: 'DIPLOMADO', ESPECIALIDAD: 'ESPECIALIDAD', MAESTRIA: 'MAESTRÍA', DOCTORADO: 'DOCTORADO' };

    function gradosDe(r) {
        return r.Grados ? r.Grados.split(',') : [];
    }

    function textoGrados(r) {
        var grados = gradosDe(r);
        if (!grados.length) return '<span class="text-muted">Todos</span>';
        return grados.map(function (g) {
            return '<span class="badge badge-info mr-1">' + esc(nombresGrado[g] || g) + '</span>';
        }).join('');
    }

    function esc(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function marca(valor) {
        return parseInt(valor) === 1
            ? '<i class="fas fa-check text-success"></i>'
            : '<span class="text-muted">—</span>';
    }

    // Cobro: con orden de pago lleva al tarifario de Costos de certificados (precio por grado)
    function celdaCobro(r) {
        if (parseInt(r.ConOrden) !== 1) return '<span class="text-muted">—</span>';
        return '<span class="badge badge-warning">Orden de pago</span><br>' +
            '<a href="costoscertificados?sd=' + parseInt(r.IdCertificadoSD) + '" class="small" title="Precio por grado en Costos de certificados">' +
            '<i class="fas fa-tags"></i> Precios</a>';
    }

    function sePuedeEliminar(r) {
        return parseInt(r.Entregados) === 0 && parseInt(r.UsosCobro || 0) === 0;
    }

    // Dibuja la tabla; con un grado elegido en el filtro muestra solo lo que se
    // pide en ese grado (los de "Todos" más los propios del grado).
    function dibujar() {
        var filtro = $('#filtroGradoRequisito').val();
        var texto = sinTildes($('#buscadorRequisitos').val().trim());
        var html = '';
        catalogo.forEach(function (r, i) {
            var grados = gradosDe(r);
            if (filtro && grados.length && grados.indexOf(filtro) === -1) return;
            if (texto && sinTildes(r.Nombre).indexOf(texto) === -1) return;
            var activo = parseInt(r.Estado) === 1;
            html += '<tr' + (activo ? '' : ' class="text-muted" style="background:#f8f9fa;"') + '>' +
                '<td class="text-center">' + parseInt(r.Orden) + '</td>' +
                '<td>' + esc(r.Nombre) + '</td>' +
                '<td class="text-center">' + textoGrados(r) + '</td>' +
                '<td class="text-center">' + marca(r.Obligatorio) + '</td>' +
                '<td class="text-center">' + marca(r.Automatico) + '</td>' +
                '<td class="text-center">' + celdaCobro(r) + '</td>' +
                '<td class="text-center">' + parseInt(r.Entregados) + '</td>' +
                '<td class="text-center">' + (activo
                    ? '<span class="badge badge-success">Activo</span>'
                    : '<span class="badge badge-secondary">Inactivo</span>') + '</td>' +
                '<td class="text-center text-nowrap">' +
                    '<button type="button" class="btn btn-sm btn-warning btn-editar-req" data-i="' + i + '" title="Editar"><i class="fas fa-edit"></i></button> ' +
                    '<button type="button" class="btn btn-sm ' + (activo ? 'btn-secondary' : 'btn-success') + ' btn-estado-req" data-i="' + i + '" title="' + (activo ? 'Desactivar (deja de pedirse)' : 'Activar') + '">' +
                        '<i class="fas ' + (activo ? 'fa-ban' : 'fa-check') + '"></i></button>' +
                    // Borrar solo si ningún estudiante lo entregó ni tiene orden o pago de él
                    (sePuedeEliminar(r)
                        ? ' <button type="button" class="btn btn-sm btn-danger btn-eliminar-req" data-i="' + i + '" title="Eliminar (ningún estudiante lo tiene)"><i class="fas fa-trash-alt"></i></button>'
                        : '') +
                '</td></tr>';
        });
        $('#tablaCatalogoRequisitos').html(html || '<tr><td colspan="9" class="text-center text-muted">' +
            (texto ? 'Ningún requisito coincide con la búsqueda' : 'No hay requisitos para este grado') + '</td></tr>');
    }

    // Para buscar sin importar mayúsculas ni tildes ("matricula" encuentra "Matrícula")
    function sinTildes(t) {
        return String(t == null ? '' : t).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }

    function cargar() {
        $.post('ajax/requisito.ajax.php', { accion: 'listarCatalogo' }, function (resp) {
            if (!resp || !resp.success) return;
            catalogo = resp.requisitos;
            dibujar();
        }, 'json');
    }

    // Grado con buscador (select2), como los demás filtros del sistema
    if ($.fn.select2) {
        $('#filtroGradoRequisito').select2({
            width: '100%',
            language: { noResults: function () { return 'Sin resultados'; } }
        });
    }
    $('#filtroGradoRequisito').on('change', dibujar);
    $('#buscadorRequisitos').on('input', dibujar);
    // Explicación de cada columna al pasar el mouse por el ícono ⓘ
    if ($.fn.tooltip) $('.ayuda-req').tooltip({ container: 'body' });

    function abrirModal(r) {
        $('#tituloModalRequisito').text(r ? 'Editar requisito' : 'Nuevo requisito');
        $('#reqId').val(r ? r.IdRequisito : 0);
        $('#reqNombre').val(r ? r.Nombre : '');
        $('#reqOrden').val(r ? r.Orden : '');
        $('#reqObligatorio').prop('checked', r ? parseInt(r.Obligatorio) === 1 : true);
        $('#reqAutomatico').prop('checked', r ? parseInt(r.Automatico) === 1 : false);
        // Cobro: se elige aquí solo al editar (al crear se pregunta al guardar)
        $('#reqCobro').val(r && parseInt(r.ConOrden) === 1 ? '1' : '0');
        $('#reqCobroGrupo').toggle(!!r);
        aplicarCobro();
        // Nuevo requisito: si se está filtrando por un grado, se propone ese grado
        var grados = r ? gradosDe(r) : ($('#filtroGradoRequisito').val() ? [$('#filtroGradoRequisito').val()] : []);
        $('.chk-grado').each(function () { this.checked = grados.indexOf(this.value) !== -1; });
        $('#modalRequisito').modal('show');
    }

    // Uno que se cobra no puede ser "Automático" (se marca al validar el voucher de su orden)
    function aplicarCobro() {
        var conOrden = String($('#reqId').val()) !== '0' && $('#reqCobro').val() === '1';
        if (conOrden) $('#reqAutomatico').prop('checked', false);
        $('#reqAutomatico').prop('disabled', conOrden);
        $('#reqAutomaticoNota').toggle(conOrden);
        $('#reqCobroAyuda').toggle(conOrden);
    }
    $('#reqCobro').on('change', aplicarCobro);

    $('#btnNuevoRequisito').on('click', function () { abrirModal(null); });
    $('#tablaCatalogoRequisitos').on('click', '.btn-editar-req', function () {
        abrirModal(catalogo[$(this).data('i')]);
    });

    $('#tablaCatalogoRequisitos').on('click', '.btn-estado-req', function () {
        var r = catalogo[$(this).data('i')];
        var activar = parseInt(r.Estado) !== 1;
        Swal.fire({
            title: (activar ? '¿Activar' : '¿Desactivar') + ' "' + r.Nombre + '"?',
            text: activar
                ? 'Volverá a pedirse a los matriculados.'
                : 'Dejará de pedirse. Las entregas ya registradas se conservan.',
            type: 'question',
            showCancelButton: true,
            confirmButtonText: activar ? 'Sí, activar' : 'Sí, desactivar',
            cancelButtonText: 'Cancelar'
        }).then(function (res) {
            if (!res.value) return;
            $.post('ajax/requisito.ajax.php', { accion: 'estadoCatalogo', idRequisito: r.IdRequisito, estado: activar ? '1' : '0' }, function (resp) {
                Swal.fire(resp.success ? 'Listo' : 'Atención', resp.mensaje, resp.success ? 'success' : 'warning');
                cargar();
            }, 'json');
        });
    });

    // Borrar un requisito que nadie entregó ni pagó (el servidor lo vuelve a comprobar)
    $('#tablaCatalogoRequisitos').on('click', '.btn-eliminar-req', function () {
        var r = catalogo[$(this).data('i')];
        var conOrden = parseInt(r.ConOrden) === 1 || r.IdCertificadoSD;
        Swal.fire({
            type: 'warning',
            title: '¿Eliminar este requisito?',
            html: '<strong>' + esc(r.Nombre) + '</strong><br><span style="font-size:13px;">Ningún estudiante lo entregó' +
                (conOrden ? ' ni lo pagó. Se borra también su cobro de Costos de certificados (precios por grado)' : '') +
                '. No se puede deshacer.</span>',
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#dc2626',
            reverseButtons: true
        }).then(function (res) {
            if (!res.value) return;
            $.post('ajax/requisito.ajax.php', { accion: 'eliminarCatalogo', idRequisito: r.IdRequisito }, function (resp) {
                if (resp && resp.success) {
                    Swal.fire({ type: 'success', title: resp.mensaje, timer: 1400, showConfirmButton: false });
                } else {
                    Swal.fire('No se eliminó', (resp && resp.mensaje) || 'No se pudo eliminar', 'warning');
                }
                cargar();
            }, 'json').fail(function () {
                Swal.fire('Error', 'No se pudo conectar con el servidor', 'error');
            });
        });
    });

    $('#formRequisito').on('submit', function (e) {
        e.preventDefault();
        var esNuevo = String($('#reqId').val()) === '0';
        var anterior = esNuevo ? null : catalogo.filter(function (x) { return String(x.IdRequisito) === String($('#reqId').val()); })[0];
        var datos = $(this).serialize() + '&accion=guardarCatalogo' +
            '&obligatorio=' + ($('#reqObligatorio').is(':checked') ? '1' : '0') +
            '&automatico=' + ($('#reqAutomatico').is(':checked') ? '1' : '0');

        if (!esNuevo) {
            var cobra = $('#reqCobro').val() === '1';
            enviar(datos + '&conOrden=' + (cobra ? '1' : '0'), cobra && !(anterior && parseInt(anterior.ConOrden) === 1));
            return;
        }
        // Los automáticos los genera el sistema (ficha, compromiso): no se cobran
        if ($('#reqAutomatico').is(':checked')) {
            enviar(datos + '&conOrden=0', false);
            return;
        }
        // Nuevo: se pregunta si se cobra con orden de pago (como cuotas y clínicas)
        Swal.fire({
            type: 'question',
            title: '¿Se generará orden de pago?',
            html: '<div style="text-align:left;font-size:14px;">' +
                '<p style="margin:0 0 8px;"><strong>' + esc($('#reqNombre').val().trim()) + '</strong></p>' +
                '<p style="margin:0 0 6px;"><strong>Sí</strong> (ej. Pro Biblioteca): pasa a <strong>Costos de certificados</strong> para darle precio por grado; ' +
                'la orden se genera en Gestión de pagos &gt; Certificados como las cuotas y clínicas, y al validar el voucher queda entregado solo.</p>' +
                '<p style="margin:0;"><strong>No</strong> (ej. Fotocopia de carnet): solo se marca cuando el estudiante lo entrega.</p>' +
                '</div>',
            showCancelButton: true,
            confirmButtonText: 'Sí, con orden de pago',
            cancelButtonText: 'No, solo se entrega',
            showCloseButton: true,
            allowOutsideClick: false
        }).then(function (r) {
            // Cerrar con la X o Esc no guarda nada
            if (r.dismiss && r.dismiss !== Swal.DismissReason.cancel) return;
            enviar(datos + '&conOrden=' + (r.value ? '1' : '0'), !!r.value);
        });
    });

    // Guarda; si recién pasa a cobrarse, ofrece ir a ponerle precio por grado
    function enviar(datos, irAPrecios) {
        var $btn = $('#btnGuardarRequisito').prop('disabled', true);
        $.post('ajax/requisito.ajax.php', datos, function (resp) {
            if (resp && resp.success) {
                $('#modalRequisito').modal('hide');
                cargar();
                if (irAPrecios && resp.idCertificadoSD) {
                    Swal.fire({
                        type: 'success',
                        title: resp.mensaje,
                        html: 'Ahora póngale su <strong>precio para cada grado académico</strong> en Costos de certificados.',
                        showCancelButton: true,
                        confirmButtonText: '<i class="fas fa-tags"></i> Ir a poner precios',
                        cancelButtonText: 'Más tarde'
                    }).then(function (r) {
                        if (r.value) window.location.href = 'costoscertificados?sd=' + parseInt(resp.idCertificadoSD);
                    });
                } else {
                    Swal.fire({ type: 'success', title: resp.mensaje, timer: 1600, showConfirmButton: false });
                }
            } else {
                Swal.fire('Atención', (resp && resp.mensaje) || 'No se pudo guardar', 'warning');
            }
        }, 'json').fail(function () {
            Swal.fire('Error', 'No se pudo conectar con el servidor', 'error');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    }

    cargar();
});
</script>

</body>
