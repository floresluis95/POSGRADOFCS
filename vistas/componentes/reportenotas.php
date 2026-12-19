<?php
/**
 * Vista: Reporte de Notas por Programa
 * Lista todos los programas, sus módulos y permite generar reportes PDF
 */

// Validación de sesión
$Validar = new FuncionesControladores();
$Validar->ValidarSessionControlador();

date_default_timezone_set("America/La_Paz");

// Generar Token CSRF
$csrf_token = bin2hex(random_bytes(32));
?>

<body class="kt-page--loading-enabled kt-page--loading kt-quick-panel--right kt-demo-panel--right kt-offcanvas-panel--right kt-header--fixed kt-header--minimize-menu kt-header-mobile--fixed kt-subheader--enabled kt-subheader--transparent kt-aside--enabled kt-aside--left kt-aside--fixed kt-page--loading">

<!-- Estilos de la vista: van antes del contenido para que no se vea sin estilo al cargar -->
<style>
/* =========================================================
   REPORTE DE NOTAS (prefijo rnt-): programas → módulos → PDF / auditoría.
   Mismo lenguaje visual que Registrar Notas e Historial de Pagos. Las
   tablas de módulos y de auditoría las arma reportenotas.js.
   ========================================================= */
.rnt {
    --rnt-primario: #1e3c72;
    --rnt-primario-suave: #eef2f9;
    --rnt-texto: #1f2937;
    --rnt-texto-2: #64748b;
    --rnt-borde: #e3e7ef;
}

.rnt-card {
    background: #fff;
    border: 1px solid var(--rnt-borde);
    border-radius: 14px;
    box-shadow: 0 2px 10px rgba(15, 23, 42, .05);
    overflow: hidden;
    margin-bottom: 18px;
}
.rnt-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px 16px;
    padding: 18px 24px;
    border-bottom: 1px solid var(--rnt-borde);
}
.rnt-card-head h3 { font-size: 16px; font-weight: 700; margin: 0; color: var(--rnt-texto); }
.rnt-card-head h3 i { color: var(--rnt-primario); margin-right: 4px; }
.rnt-card-head p { font-size: 12.5px; color: var(--rnt-texto-2); margin: 3px 0 0; }
.rnt-card-body { padding: 20px 24px; }

.rnt-label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: var(--rnt-texto);
    margin-bottom: 6px;
}
.rnt-label i { color: var(--rnt-primario); width: 14px; }
.rnt .btn-abrir-panel { height: 40px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; }

/* Filtros en una sola fila alineada abajo: Programa toma el espacio libre y
   Sede y Código quedan compactos (en celular pasan a otra línea) */
.rnt-filtros { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 16px; }
.rnt-filtro { min-width: 0; }
.rnt-filtro-sede { flex: 0 0 180px; }
.rnt-filtro-programa { flex: 1 1 320px; }
.rnt-filtro-grado { flex: 0 0 190px; }
/* Versión junto al nombre (tabla) y código pequeño en la lista del filtro Programa */
.rnt-version { display: inline-block; margin-left: 4px; padding: 0 6px; border-radius: 8px; background: #eef2f9; color: #1e3c72; font-size: 11px; font-weight: 600; white-space: nowrap; }
.rnt-opcion-codigo { display: block; font-size: 11px; color: #94a3b8; }
.select2-results__option--highlighted .rnt-opcion-codigo { color: inherit; opacity: .85; }
/* Select2 con el mismo formato que Matriculados (38 px, borde gris, texto centrado) */
.rnt .select2-container { width: 100% !important; display: block !important; }
.rnt .select2-container--default .select2-selection--single { height: 38px !important; border: 1px solid #ced4da !important; border-radius: .25rem !important; padding: 0 !important; display: flex !important; align-items: center !important; background-color: #fff !important; }
.rnt .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; padding: 0 28px 0 12px !important; color: #495057 !important; font-size: 14px !important; display: block !important; }
.rnt .select2-container--default .select2-selection--single .select2-selection__arrow { top: 50% !important; transform: translateY(-50%) !important; height: auto !important; right: 5px !important; }
.select2-dropdown { border: 1px solid #ced4da !important; border-radius: .25rem !important; box-shadow: 0 4px 8px rgba(0,0,0,.15) !important; }
.rnt-filtro-boton { flex: 0 0 auto; }
.rnt-filtro-boton .btn-abrir-panel { height: 38px; padding: 0 16px; }
@media (max-width: 575px) {
    .rnt-filtro-programa, .rnt-filtro-boton { flex-basis: 100%; }
    .rnt-filtro-sede, .rnt-filtro-grado { flex: 1 1 0; }
    .rnt-filtro-boton .btn { width: 100%; }
}

/* ---------- Tablas (programas, módulos y auditoría) ---------- */
.rnt-tabla,
#contenedorModulos .table,
#contenedorAuditoria .table {
    margin: 0;
    font-size: 13px;
    border: 1px solid var(--rnt-borde, #e3e7ef);
    border-radius: 10px;
    border-collapse: separate;
    border-spacing: 0;
    overflow: hidden;
}
.rnt-tabla thead th,
#contenedorModulos .table thead th,
#contenedorAuditoria .table thead th {
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .4px;
    border-top: 0;
    border-bottom: 1px solid #e3e7ef;
    border-left: 0;
    border-right: 0;
    white-space: nowrap;
    vertical-align: middle;
}
.rnt-tabla thead th i { color: #94a3b8; margin-right: 3px; }
.rnt-tabla td,
#contenedorModulos .table td,
#contenedorAuditoria .table td {
    vertical-align: middle;
    border-color: #eef1f6;
    border-left: 0;
    border-right: 0;
    color: #1f2937;
}
.rnt-tabla tbody tr:hover,
#contenedorModulos .table tbody tr:hover { background: #f8fafc; }
#contenedorModulos .table-striped tbody tr:nth-of-type(odd),
#contenedorAuditoria .table-striped tbody tr:nth-of-type(odd) { background: #fff; }

/* Etiquetas: tono suave; en color solo las que indican un estado real */
.rnt .badge,
#contenedorModulos .badge,
#contenedorAuditoria .badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    background: #eef2f9 !important;
    color: #1e3c72 !important;
    border: 0;
}
#contenedorModulos .badge-success,
#contenedorAuditoria .badge-success { background: #e7f6ee !important; color: #2f855a !important; }
#contenedorModulos .badge-warning,
#contenedorAuditoria .badge-warning { background: #fff6e0 !important; color: #b7791f !important; }
#contenedorModulos .badge-secondary,
#contenedorAuditoria .badge-secondary { background: #f1f5f9 !important; color: #475569 !important; }

/* ---------- Ventanas ---------- */
.rnt-modal .modal-content { border: 0; border-radius: 14px; overflow: hidden; }
.rnt-modal-head {
    background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
    border-bottom: 0;
    align-items: flex-start;
}
.rnt-modal-head small {
    display: block;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .6px;
    color: #fff;
    opacity: .75;
}
.rnt-modal-head .modal-title,
.rnt-modal-head .modal-title i { color: #fff !important; font-weight: 700; font-size: 16px; opacity: 1; }
.rnt-modal-head .close,
.rnt-modal-head .close span { color: #fff !important; opacity: .9; text-shadow: none; }
.rnt-modal .modal-body { padding: 22px 24px; }
.rnt-cargando { text-align: center; padding: 30px 0; color: #64748b; }
#contenedorModulos .table td:nth-child(2) { white-space: nowrap; } /* código del módulo en un renglón */
#contenedorModulos .badge-danger { background: #fdecec !important; color: #c53030 !important; }

/* Módulos del programa: tabla compacta, estado pequeño y acciones en 2 x 2 */
#contenedorModulos .rnt-tabla-modulos { font-size: 12px; }
#contenedorModulos .rnt-tabla-modulos th,
#contenedorModulos .rnt-tabla-modulos td { padding: 5px 6px; }
#contenedorModulos .rnt-tabla-modulos thead th { font-size: 10px; letter-spacing: .2px; }
/* Títulos fijos al bajar: la tabla se desplaza dentro de su caja (máx. 65% de la
   pantalla) y el encabezado queda pegado arriba. La tabla no puede llevar
   overflow:hidden (rompe el sticky): el borde redondeado lo pone la caja. */
#contenedorModulos .table-responsive {
    max-height: 65vh;
    overflow: auto;
    border: 1px solid #e3e7ef;
    border-radius: 10px;
}
#contenedorModulos .rnt-tabla-modulos { overflow: visible; border: 0; border-radius: 0; }
#contenedorModulos .rnt-tabla-modulos thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: #f8fafc;
    box-shadow: inset 0 -1px 0 #e3e7ef; /* línea inferior que no se pierde al desplazar */
}
/* Mismo efecto en las tablas con DataTables (Programas y Auditoría): la tabla va en
   una caja .rnt-scroll (la arma DOM_TITULOS_FIJOS en reportenotas.js) */
.rnt-scroll {
    max-height: 65vh;
    overflow: auto;
    border: 1px solid #e3e7ef;
    border-radius: 10px;
}
.rnt-scroll .rnt-tabla,
#contenedorAuditoria .rnt-scroll .table { overflow: visible; border: 0; border-radius: 0; margin: 0 !important; }
.rnt-scroll thead th,
#contenedorAuditoria .rnt-scroll .table thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: #f8fafc;
    box-shadow: inset 0 -1px 0 #e3e7ef;
}
#contenedorModulos .badge.rnt-estado { padding: 2px 7px; font-size: 10px; white-space: nowrap; }
.rnt-acciones {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 4px;
    min-width: 190px;
}
.rnt-acciones .btn {
    padding: 3px 6px;
    font-size: 11px;
    line-height: 1.3;
    white-space: nowrap;
    border-radius: 6px;
}
.rnt-acciones .btn:last-child:nth-child(odd) { grid-column: 1 / -1; } /* el último botón suelto ocupa la fila completa */

/* Resumen de auditoría (lo arma reportenotas.js) */
.rnt-resumen {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 18px;
}
.rnt-resumen-item {
    padding: 12px 14px;
    background: #f8fafc;
    border: 1px solid #e3e7ef;
    border-radius: 10px;
}
.rnt-resumen-item span { display: block; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .3px; color: #64748b; }
.rnt-resumen-item strong { display: block; margin-top: 3px; font-size: 18px; color: #1e3c72; }
.rnt-resumen-item strong.is-texto { font-size: 13px; color: #1f2937; }
.rnt-resumen-item.is-alerta strong { color: #b7791f; }

.rnt-vacio { text-align: center; padding: 28px 20px; color: #64748b; background: #f8fafc; border-radius: 10px; }
.rnt-vacio i { display: block; font-size: 26px; color: #c7cdd8; margin-bottom: 8px; }

@media (max-width: 991.98px) {
    .rnt-resumen { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 767.98px) {
    .rnt-card-head { flex-direction: column; align-items: flex-start; }
}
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

        <div class="kt-body kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-grid--stretch" id="kt_body">
          <div class="kt-content kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor" id="kt_content">

            <!-- begin:: Subheader -->
            <div class="kt-subheader   kt-grid__item" id="kt_subheader">
              <div class="kt-container ">
                <div class="kt-subheader__main">
                  <h2 class="">REPORTES DE CALIFICACIONES</h2>
                  <span class="kt-subheader__separator kt-hidden"></span>
                  <div class="kt-subheader__breadcrumbs">
                    <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
                    <span class="kt-subheader__breadcrumbs-separator"></span>
                    <h3>REPORTE DE NOTAS POR PROGRAMA</h3>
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

            <!-- begin:: Content -->
            <div class="kt-container kt-grid__item kt-grid__item--fluid">
              <div class="rnt">

                <!-- Filtros -->
                <div class="rnt-card">
                  <div class="rnt-card-head">
                    <div>
                      <h3><i class="fas fa-filter"></i> Filtrar programas</h3>
                      <p>Acote la lista por sede, grado o programa (en Programa también puede escribir el código).</p>
                    </div>
                  </div>
                  <div class="rnt-card-body">
                    <?php
                      // Mismos programas que la tabla (activos); los filtros usan el formato de
                      // Matriculados: Sede, Grado académico y Programa (nombre · versión, código pequeño)
                      $programasReporteNotas = ReporteNotasModelo::ObtenerTodosProgramasConModulosModelo();
                      $sedesReporteNotas = array_values(array_unique(array_filter(array_map(function ($p) { return trim($p['Sede'] ?? ''); }, $programasReporteNotas))));
                      sort($sedesReporteNotas);
                      $gradosReporteNotas = array_values(array_unique(array_filter(array_map(function ($p) { return trim($p['GradoAcademico'] ?? ''); }, $programasReporteNotas))));
                      sort($gradosReporteNotas);
                    ?>
                    <div class="rnt-filtros">
                      <div class="rnt-filtro rnt-filtro-sede">
                        <label class="rnt-label" for="filtroSedeReporte"><i class="fas fa-map-marker-alt"></i> Sede</label>
                        <select class="form-control select2-uniforme" id="filtroSedeReporte" style="width: 100%;">
                          <option value="">Todas las sedes...</option>
                          <?php foreach ($sedesReporteNotas as $sedeOpcion): ?>
                          <option value="<?php echo htmlspecialchars($sedeOpcion, ENT_QUOTES); ?>"><?php echo htmlspecialchars($sedeOpcion); ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="rnt-filtro rnt-filtro-grado">
                        <label class="rnt-label" for="filtroGradoReporte"><i class="fas fa-graduation-cap"></i> Grado académico</label>
                        <select class="form-control select2-uniforme" id="filtroGradoReporte" style="width: 100%;">
                          <option value="">Todos los grados...</option>
                          <?php foreach ($gradosReporteNotas as $gradoOpcion): ?>
                          <option value="<?php echo htmlspecialchars($gradoOpcion, ENT_QUOTES); ?>"><?php echo htmlspecialchars($gradoOpcion); ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="rnt-filtro rnt-filtro-programa">
                        <label class="rnt-label" for="filtroProgramaReporte"><i class="fas fa-university"></i> Programa</label>
                        <select class="form-control" id="filtroProgramaReporte" style="width: 100%;">
                          <option value="">Todos los programas...</option>
                          <?php foreach ($programasReporteNotas as $progReporte): ?>
                          <option value="<?php echo (int) $progReporte['ProgramaID']; ?>"
                                  data-grado="<?php echo htmlspecialchars(trim($progReporte['GradoAcademico'] ?? ''), ENT_QUOTES); ?>"
                                  data-sede="<?php echo htmlspecialchars($progReporte['Sede'] ?? '', ENT_QUOTES); ?>"
                                  data-codigo="<?php echo htmlspecialchars($progReporte['CodigoPrograma'] ?? '', ENT_QUOTES); ?>"><?php echo htmlspecialchars(EtiquetaPrograma($progReporte, $programasReporteNotas), ENT_QUOTES); ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                      <div class="rnt-filtro rnt-filtro-boton">
                        <button type="button" class="btn btn-abrir-panel" id="btnLimpiarFiltroReporte">
                          <i class="fa fa-times"></i> Limpiar filtros
                        </button>
                      </div>
                    </div>
                    <script>
                      // Solo el ADM ve el botón "Resetear notas" (el servidor también lo valida)
                      window.esAdminReporteNotas = <?php echo (($_SESSION['Tipo'] ?? '') === 'ADM') ? 'true' : 'false'; ?>;
                    </script>
                  </div>
                </div>

                <!-- Programas -->
                <div class="rnt-card">
                  <div class="rnt-card-head">
                    <div>
                      <h3><i class="fas fa-file-alt"></i> Programas académicos</h3>
                      <p>Pulse <strong>Ver módulos</strong> para imprimir la planilla de calificaciones o revisar la auditoría de un módulo.</p>
                    </div>
                    <button type="button" class="btn btn-abrir-panel" onclick="location.reload()">
                      <i class="fas fa-sync-alt"></i> Actualizar
                    </button>
                  </div>
                  <div class="rnt-card-body">
                    <div class="table-responsive">
                      <table class="table rnt-tabla" id="tablaProgramas">
                        <thead>
                          <tr>
                            <th class="text-center" style="width: 5%;">Nº</th>
                            <th style="width: 30%;"><i class="fas fa-graduation-cap"></i> Programa académico</th>
                            <th class="text-center" style="width: 10%;"><i class="fas fa-map-marker-alt"></i> Sede</th>
                            <th class="text-center" style="width: 15%;"><i class="fas fa-award"></i> Grado</th>
                            <th class="text-center" style="width: 10%;"><i class="fas fa-code"></i> Código</th>
                            <th class="text-center" style="width: 10%;"><i class="fas fa-book"></i> Módulos</th>
                            <th class="text-center" style="width: 10%;"><i class="fas fa-users"></i> Estudiantes</th>
                            <th class="text-center" style="width: 15%;"><i class="fas fa-cog"></i> Acciones</th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php
                            $ListaProgramas = new ReporteNotasControlador();
                            $ListaProgramas -> ListarProgramasConModulosControlador();
                          ?>
                        </tbody>
                      </table>
                    </div>
                  </div>
                </div>

              </div>
            </div>
            <!-- end:: Content -->

          </div>
        </div>

        <?php
          $Footer = new FuncionesControladores();
          $Footer -> FooterResumidoControlador();
        ?>

      </div>
    </div>
  </div>

<!-- Modales fuera de #kt_wrapper: dentro, el tema aplica transform a los
     contenedores del layout y eso rompe el position:fixed de un modal. -->

<!-- Modal: Ver Módulos del Programa -->
<div class="modal fade rnt-modal" id="ModalModulosPrograma" tabindex="-1" role="dialog" aria-labelledby="modalModulosLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header rnt-modal-head">
        <div>
          <small>Módulos del programa</small>
          <h4 class="modal-title" id="modalModulosLabel">
            <i class="fas fa-book"></i> <span id="nombreProgramaModal"></span>
          </h4>
        </div>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <div id="loadingModulos" class="rnt-cargando" style="display: none;">
          <div class="spinner-border text-primary" role="status">
            <span class="sr-only">Cargando...</span>
          </div>
          <p class="mt-3 mb-0">Cargando módulos...</p>
        </div>
        <div id="contenedorModulos"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal: Panel de Auditoría -->
<div class="modal fade rnt-modal" id="ModalAuditoria" tabindex="-1" role="dialog" aria-labelledby="modalAuditoriaLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header rnt-modal-head">
        <div>
          <small>Auditoría de calificaciones</small>
          <h4 class="modal-title" id="modalAuditoriaLabel">
            <i class="fas fa-history"></i> <span id="nombreModuloAuditoria"></span>
          </h4>
        </div>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
        <!-- Resumen de Auditoría -->
        <div id="resumenAuditoria"></div>

        <!-- Loading -->
        <div id="loadingAuditoria" class="rnt-cargando" style="display: none;">
          <div class="spinner-border text-primary" role="status">
            <span class="sr-only">Cargando...</span>
          </div>
          <p class="mt-3 mb-0">Cargando auditoría...</p>
        </div>

        <!-- Tabla de Auditoría -->
        <div id="contenedorAuditoria"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>

<!-- Scripts necesarios -->
<script src="vistas/recursos/assets/vendors/general/jquery/dist/jquery.js"></script>
<script src="vistas/recursos/assets/js/scripts/planillas-generadas.js?v=<?php echo filemtime(__DIR__ . '/../recursos/assets/js/scripts/planillas-generadas.js'); ?>"></script>
<script src="vistas/recursos/assets/js/scripts/reportenotas.js?v=<?php echo time(); ?>"></script>

</body>
