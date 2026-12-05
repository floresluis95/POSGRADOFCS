<?php
/**
 * Vista: Reporte de Calificaciones para Docentes
 * Muestra los módulos asignados al docente con detalle de calificaciones
 */

// Validación de sesión
$Validar = new FuncionesControladores();
$Validar->ValidarSessionControlador();

date_default_timezone_set("America/La_Paz");
?>

<body class="kt-page--loading-enabled kt-page--loading kt-quick-panel--right kt-demo-panel--right kt-offcanvas-panel--right kt-header--fixed kt-header--minimize-menu kt-header-mobile--fixed kt-subheader--enabled kt-subheader--transparent kt-aside--enabled kt-aside--left kt-aside--fixed kt-page--loading">

  <!-- Header móvil: botón para desplegar el menú lateral en pantallas pequeñas -->
  <div id="kt_header_mobile" class="kt-header-mobile kt-header-mobile--fixed">
    <div class="kt-header-mobile__logo">
      <a href="index.php">
        <img alt="<?php echo htmlspecialchars(InstitucionModelo::NombreSistema()); ?>" src="<?php echo InstitucionModelo::LogoUrl('LOGO_SISTEMA'); ?>" height="36" />
      </a>
    </div>
    <div class="kt-header-mobile__toolbar">
      <button class="kt-header-mobile__toolbar-toggler kt-header-mobile__toolbar-toggler--left" id="kt_aside_mobile_toggler">
        <span></span>
      </button>
      <button class="kt-header-mobile__toolbar-toggler" id="kt_header_mobile_toggler">
        <span></span>
      </button>
      <button class="kt-header-mobile__toolbar-topbar-toggler" id="kt_header_mobile_topbar_toggler">
        <i class="flaticon-more-1"></i>
      </button>
    </div>
  </div>

<div class="kt-grid kt-grid--hor kt-grid--root" style="background:#E0DEDE;">
    <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--ver kt-page">
        <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-wrapper" id="kt_wrapper">

            <?php $NavBar = new FuncionesControladores(); $NavBar->NavBarControlador(); ?>
            <button class="kt-aside-close " id="kt_aside_close_btn"><i class="la la-close"></i></button>
            <?php $Sidebar = new FuncionesControladores(); $Sidebar->SidebarControlador(); ?>

            <div class="kt-body kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-grid--stretch" id="kt_body">
                <div class="kt-content  kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor" id="kt_content">

                    <!-- begin:: Subheader -->
                    <div class="kt-subheader kt-grid__item" id="kt_subheader">
                        <div class="kt-container ">
                            <div class="kt-subheader__main">
                                <h2 class="">REPORTE DE CALIFICACIONES</h2>
                                <span class="kt-subheader__separator kt-hidden"></span>
                                <div class="kt-subheader__breadcrumbs">
                                    <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
                                    <span class="kt-subheader__breadcrumbs-separator"></span>
                                    <h4>MIS MODULOS Y CALIFICACIONES</h4>
                                </div>
                            </div>
                            <div class="kt-subheader__toolbar">
                                <div class="kt-subheader__wrapper">
                                    <div id="lafecha" style="font-size:13pt"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- CONTENIDO PRINCIPAL -->
                    <div class="container-fluid rc">
                        <?php include __DIR__ . '/modulos/aviso-calificaciones-docente.php'; ?>
                        <div class="rc-card">
                            <div class="rc-card-head">
                                <div>
                                    <h3><i class="fa fa-chalkboard-teacher"></i> Mis módulos y calificaciones</h3>
                                    <p>Pulse <strong>Poner notas</strong> en el módulo que desea calificar. Las demás acciones están en el mismo renglón.</p>
                                </div>
                                <div class="rc-acciones">
                                    <button type="button" class="btn rc-btn-secundario" id="btn-reporte-completo" style="display:none;" title="PDF con la planilla de todos sus módulos">
                                        <i class="fa fa-file-pdf"></i> Reporte completo
                                    </button>
                                    <button type="button" class="btn rc-btn-secundario" onclick="location.reload()" title="Volver a cargar la lista">
                                        <i class="fa fa-sync-alt"></i> Actualizar
                                    </button>
                                </div>
                            </div>

                            <div class="rc-card-body">
                                <!-- Cargando -->
                                <div id="loading-modulos" class="rc-cargando" style="display: none;">
                                    <div class="spinner-border" role="status"><span class="sr-only">Cargando...</span></div>
                                    <p>Cargando sus módulos...</p>
                                </div>

                                <!-- Docente -->
                                <div id="info-docente" class="rc-docente" style="display: none;">
                                    <div class="rc-docente-avatar"><i class="fa fa-user-tie"></i></div>
                                    <div class="rc-docente-datos">
                                        <strong id="docente-nombre"></strong>
                                        <span><i class="fa fa-id-card"></i> C.I. <span id="docente-ci"></span></span>
                                        <span><i class="fa fa-graduation-cap"></i> <span id="docente-especialidad"></span></span>
                                    </div>
                                    <div class="rc-docente-total" id="rc-total-caja" style="display:none;">
                                        <b id="total-modulos">0</b><span>módulos asignados</span>
                                    </div>
                                </div>

                                <!-- Resumen por estado: cada tarjeta también filtra la tabla -->
                                <div class="rc-resumen" id="rc-resumen" style="display:none;">
                                    <button type="button" class="rc-chip activo" data-estado=""><b id="rc-n-todos">0</b><span>Todos</span></button>
                                    <button type="button" class="rc-chip is-pendiente" data-estado="pendiente"><b id="rc-n-pendiente">0</b><span>Por calificar</span></button>
                                    <button type="button" class="rc-chip is-completo" data-estado="completo"><b id="rc-n-completo">0</b><span>Notas completas</span></button>
                                    <button type="button" class="rc-chip is-cerrado" data-estado="cerrado"><b id="rc-n-cerrado">0</b><span>Cerrados</span></button>
                                </div>

                                <!-- Filtros (solo se muestran los que sirven: con más de una opción) -->
                                <div class="rc-filtros" id="filtros-modulos-container" style="display:none;">
                                    <div class="rc-filtro" id="rc-filtro-sede">
                                        <label class="rc-label" for="filtro-sede-reporte"><i class="fa fa-map-marker-alt"></i> Sede</label>
                                        <select id="filtro-sede-reporte" class="form-control select2-uniforme">
                                            <option value="">Todas las sedes</option>
                                        </select>
                                    </div>
                                    <div class="rc-filtro rc-filtro-ancho" id="rc-filtro-programa">
                                        <label class="rc-label" for="filtro-programa-reporte"><i class="fa fa-university"></i> Programa</label>
                                        <select id="filtro-programa-reporte" class="form-control select2-uniforme">
                                            <option value="">Todos los programas</option>
                                        </select>
                                    </div>
                                    <div class="rc-filtro rc-filtro-ancho">
                                        <label class="rc-label" for="filtro-modulo-reporte"><i class="fa fa-book"></i> Módulo</label>
                                        <select id="filtro-modulo-reporte" class="form-control select2-uniforme">
                                            <option value="">Todos los módulos</option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Tabla de módulos (la arma mostrarTablaModulos) -->
                                <div id="tabla-modulos-container"></div>
                            </div>
                        </div>
                    </div>
                    <!-- FIN DEL CONTENIDO PRINCIPAL -->

                    <?php $Footer = new FuncionesControladores(); $Footer->FooterResumidoControlador(); ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL PARA PONER / VER CALIFICACIONES -->
<div class="modal fade" id="modalCalificar" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background-color: #34495e;">
                <h5 class="modal-title text-white">
                    <i class="fa fa-graduation-cap"></i> <span id="modal-calificar-titulo">Calificaciones del Módulo</span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <!-- Datos del módulo: cuadro formal (etiqueta en gris | dato), como en las planillas -->
                <table class="rc-ficha-modulo">
                    <tbody>
                        <tr>
                            <th>Programa</th>
                            <td colspan="3"><strong id="modal-calificar-programa"></strong></td>
                        </tr>
                        <tr>
                            <th>Módulo</th>
                            <td colspan="3"><strong id="modal-calificar-modulo"></strong></td>
                        </tr>
                        <tr>
                            <th>Código</th>
                            <td id="modal-calificar-codigo"></td>
                            <th>Sigla</th>
                            <td id="modal-calificar-sigla"></td>
                        </tr>
                        <tr>
                            <th>Grado</th>
                            <td id="modal-calificar-grado"></td>
                            <th>Periodo</th>
                            <td><span id="modal-calificar-fecha-inicio"></span> al <span id="modal-calificar-fecha-final"></span></td>
                        </tr>
                    </tbody>
                </table>
                <div id="modal-calificar-aviso"></div>
                <div id="modal-calificar-container">
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer" id="modal-calificar-footer" style="display:none;">
                <span class="text-danger small mr-auto">
                    <i class="fa fa-exclamation-triangle"></i> Verifique todas las notas antes de guardar.
                </span>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fa fa-times"></i> Cerrar
                </button>
                <button type="button" class="btn btn-success" id="btn-guardar-notas-reporte">
                    <i class="fa fa-save"></i> Guardar Calificaciones
                </button>
            </div>
        </div>
    </div>
</div>

<!-- SCRIPTS -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="vistas/recursos/assets/js/scripts/planillas-generadas.js?v=<?php echo filemtime(__DIR__ . '/../recursos/assets/js/scripts/planillas-generadas.js'); ?>"></script>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

<style>
/* =========================================================
   REPORTE DE CALIFICACIONES DEL DOCENTE (prefijo rc-), 2026-12-05.
   Formato de las demás pantallas: tarjeta blanca, azul institucional
   #1e3c72, estados con colores suaves. La tabla la arma mostrarTablaModulos.
   ========================================================= */
.rc { --rc-primario: #1e3c72; --rc-suave: #eef2f9; --rc-texto: #1f2937; --rc-texto-2: #64748b; --rc-borde: #e3e7ef; }
.rc-card { background: #fff; border: 1px solid var(--rc-borde); border-radius: 14px; box-shadow: 0 2px 10px rgba(15,23,42,.05); margin-bottom: 18px; overflow: hidden; }
.rc-card-head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px 16px; padding: 18px 24px; border-bottom: 1px solid var(--rc-borde); }
.rc-card-head h3 { font-size: 16px; font-weight: 700; margin: 0; color: var(--rc-texto); }
.rc-card-head h3 i { color: var(--rc-primario); margin-right: 4px; }
.rc-card-head p { font-size: 12.5px; color: var(--rc-texto-2); margin: 3px 0 0; }
.rc-acciones { display: flex; gap: 8px; flex-wrap: wrap; }
.rc-btn-secundario { background: #fff; border: 1px solid var(--rc-borde); color: var(--rc-primario); font-weight: 600; font-size: 13px; height: 38px; padding: 0 14px; border-radius: 8px; }
.rc-card-body { padding: 20px 24px; }
.rc-cargando { text-align: center; padding: 40px 0; color: var(--rc-texto-2); }
.rc-cargando .spinner-border { color: var(--rc-primario); width: 2.5rem; height: 2.5rem; }
.rc-cargando p { margin: 12px 0 0; }

/* Docente */
.rc-docente { display: flex; align-items: center; gap: 14px; padding: 14px 16px; background: #f8fafc; border: 1px solid var(--rc-borde); border-radius: 12px; margin-bottom: 16px; }
.rc-docente-avatar { width: 46px; height: 46px; border-radius: 50%; background: var(--rc-suave); color: var(--rc-primario); display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
.rc-docente-datos { flex: 1; min-width: 0; display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 16px; }
.rc-docente-datos strong { width: 100%; font-size: 15px; color: var(--rc-texto); }
.rc-docente-datos span { font-size: 12.5px; color: var(--rc-texto-2); }
.rc-docente-datos i { color: #94a3b8; margin-right: 3px; }
.rc-docente-total { text-align: center; padding-left: 16px; border-left: 1px solid var(--rc-borde); }
.rc-docente-total b { display: block; font-size: 24px; line-height: 1; color: var(--rc-primario); }
.rc-docente-total span { font-size: 11.5px; color: var(--rc-texto-2); }

/* Resumen por estado (también filtra) */
.rc-resumen { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 16px; }
.rc-chip { display: flex; align-items: center; gap: 10px; padding: 10px 14px; border: 1px solid var(--rc-borde); border-radius: 10px; background: #fff; text-align: left; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
.rc-chip b { font-size: 22px; line-height: 1; color: var(--rc-texto); }
.rc-chip span { font-size: 12.5px; color: var(--rc-texto-2); font-weight: 600; }
.rc-chip.is-pendiente b { color: #b45309; }
.rc-chip.is-completo b { color: #15803d; }
.rc-chip.is-cerrado b { color: #64748b; }
.rc-chip.activo { border-color: var(--rc-primario); box-shadow: 0 0 0 2px rgba(30,60,114,.15); background: var(--rc-suave); }

/* Filtros */
.rc-filtros { display: flex; flex-wrap: wrap; gap: 12px 16px; margin-bottom: 16px; }
.rc-filtro { flex: 0 0 200px; min-width: 0; }
.rc-filtro-ancho { flex: 1 1 260px; }
.rc-label { display: block; font-size: 12px; font-weight: 600; color: var(--rc-texto); margin-bottom: 6px; }
.rc-label i { color: var(--rc-primario); width: 14px; }
.rc .select2-container--default .select2-selection--single { height: 38px; border: 1px solid #ced4da; border-radius: .25rem; display: flex; align-items: center; }
.rc .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px; padding: 0 28px 0 12px; color: #495057; }
.rc .select2-container--default .select2-selection--single .select2-selection__arrow { top: 50%; transform: translateY(-50%); }

/* Tabla de módulos */
.table-modulos { margin: 0; font-size: 13px; }
.table-modulos thead th { background: #f8fafc; color: var(--rc-texto-2, #64748b); font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; border-bottom: 1px solid #e3e7ef; white-space: nowrap; }
.table-modulos td { vertical-align: middle; }
.rc-mod-codigo { display: block; font-size: 11.5px; color: #64748b; font-weight: 600; }
.rc-mod-nombre { display: block; font-weight: 700; color: #1f2937; }
.rc-mod-programa { display: block; font-size: 12px; color: #1e3c72; margin-top: 2px; }
.rc-mod-programa small { color: #64748b; }
.rc-fechas { font-size: 12px; color: #475569; white-space: nowrap; }
.rc-fechas small { display: block; color: #94a3b8; }
.rc-avance-barra { height: 6px; border-radius: 3px; background: #e5e7eb; overflow: hidden; margin: 4px 0 3px; min-width: 90px; }
.rc-avance-barra span { display: block; height: 100%; background: #1e3c72; }
.rc-avance-barra span.completo { background: #15803d; }
.rc-avance-texto { font-size: 12px; color: #475569; white-space: nowrap; }
.rc-estado { display: inline-block; border-radius: 12px; padding: 3px 10px; font-size: 11.5px; font-weight: 700; white-space: nowrap; }
.rc-estado.is-pendiente { background: #fdf6e7; color: #92400e; }
.rc-estado.is-completo { background: #ecf6ef; color: #166534; }
.rc-estado.is-cerrado { background: #f1f5f9; color: #475569; }
.rc-estado.is-sin-inscritos { background: #f1f5f9; color: #94a3b8; }
.table-modulos tr.rc-fila-pendiente td:first-child { box-shadow: inset 3px 0 0 #b45309; }
.rc-aviso-fila { display: block; font-size: 11px; color: #b45309; font-weight: 600; margin-top: 4px; }
.rc-btn-notas { background: #1e3c72; color: #fff; font-weight: 600; font-size: 12.5px; padding: 5px 12px; border-radius: 6px; white-space: nowrap; }
.rc-btn-notas:hover, .rc-btn-notas:focus { background: #0f6674; color: #fff; }
.rc-btn-icono { width: 32px; height: 32px; padding: 0; border: 1px solid #e3e7ef; border-radius: 6px; background: #fff; color: #1e3c72; display: inline-flex; align-items: center; justify-content: center; }
.rc-btn-icono:hover { background: #0f6674; border-color: #0f6674; color: #fff; }
.rc-btn-icono.is-validar { color: #b45309; }
.rc-acciones-fila { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
.rc-sin-coincidencias { text-align: center; color: #64748b; padding: 24px !important; }

/* Mensaje sin módulos (formal) */
.rc-vacio { text-align: center; padding: 44px 20px; border: 1px dashed #cbd5e1; border-radius: 14px; background: #fafbfd; }
.rc-vacio-icono { width: 64px; height: 64px; border-radius: 50%; background: var(--rc-suave); color: var(--rc-primario); display: flex; align-items: center; justify-content: center; font-size: 26px; margin: 0 auto 14px; }
.rc-vacio h4 { font-size: 17px; font-weight: 700; color: #1f2937; margin-bottom: 8px; }
.rc-vacio p { font-size: 13.5px; color: #475569; max-width: 560px; margin: 0 auto 6px; line-height: 1.55; }
.rc-vacio small { display: block; color: #94a3b8; margin-top: 10px; }

/* Ventana de notas: datos del módulo en un cuadro formal */
.rc-ficha-modulo { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 13px; }
.rc-ficha-modulo th, .rc-ficha-modulo td { border: 1px solid #d6dbe4; padding: 7px 12px; vertical-align: middle; }
.rc-ficha-modulo th { width: 16%; background: #f1f4f9; color: #475569; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; white-space: nowrap; }
.rc-ficha-modulo td { color: #1f2937; }
.rc-ficha-modulo td strong { color: #1e3c72; }
/* Ventana de notas */
#modalCalificar .modal-header { background: #1e3c72 !important; }
#modalCalificar .modal-title, #modalCalificar .modal-header .close { color: #fff !important; }

@media (max-width: 767px) {
    .rc-resumen { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .rc-docente { flex-wrap: wrap; }
    .rc-docente-total { border-left: 0; padding-left: 0; }
    .rc-filtro { flex-basis: 100%; }
}
</style>

<script>
let docenteData = null;
let moduloSeleccionado = null;

// Copia completa (sin filtrar) de los módulos del docente, para poder
// filtrar por Sede/Programa en el cliente sin volver a pedirlos al servidor.
let modulosCompletos = [];

// Formatear una fecha "YYYY-MM-DD" (tal como viene de la BD) a "DD/MM/AAAA".
function formatearFechaDDMMAAAA(fecha) {
    if (!fecha) return 'No registrada';
    const partes = fecha.split('-');
    if (partes.length !== 3) return fecha;
    return partes[2] + '/' + partes[1] + '/' + partes[0];
}

$(document).ready(function() {
    // Cargar módulos del docente
    cargarModulosDocente();


    // Select2 (mismo tamaño/estilo en Sede y Programa)
    $('.select2-uniforme').select2({ width: '100%' });

    // Botón reporte completo
    $('#btn-reporte-completo').on('click', function() {
        generarReporteCompleto();
    });

    // Filtros de Sede / Programa / Módulo: se filtran los módulos ya
    // cargados, sin volver a pedirle nada al servidor.
    $(document).on('change', '#filtro-sede-reporte, #filtro-programa-reporte, #filtro-modulo-reporte', aplicarFiltrosRC);

    // Resumen por estado: cada tarjeta filtra la tabla (Todos / Por calificar / Completas / Cerrados)
    $(document).on('click', '.rc-chip', function() {
        $('.rc-chip').removeClass('activo');
        $(this).addClass('activo');
        aplicarFiltrosRC();
    });

    // Abrir modal de calificar (delegado porque la tabla se genera dinámicamente)
    $(document).on('click', '.btn-calificar', function() {
        moduloSeleccionado = {
            moduloID: $(this).data('modulo-id'),
            programaID: $(this).data('programa-id'),
            moduloNombre: $(this).data('modulo-nombre'),
            moduloCodigo: $(this).data('modulo-codigo'),
            programaNombre: $(this).data('programa-nombre'),
            grado: $(this).data('grado'),
            estadoModulo: $(this).data('estado-modulo'),
            fechaInicio: $(this).data('fecha-inicio'),
            fechaFinal: $(this).data('fecha-final'),
            sigla: $(this).data('sigla')
        };
        abrirModalCalificar();
    });

    $(document).on('click', '.btn-validar', function() {
        validarCerrarModuloReporte($(this).data('modulo-id'), $(this).data('modulo-nombre'));
    });

    $(document).on('click', '.btn-reabrir', function() {
        reabrirModuloReporte($(this).data('modulo-id'), $(this).data('modulo-nombre'));
    });

    $('#btn-guardar-notas-reporte').on('click', function() {
        guardarCalificacionesReporte();
    });
});

/**
 * Estado de un módulo para el resumen y el filtro rápido:
 *  cerrado (validado), completo (todos con nota), pendiente (faltan notas) o sin inscritos.
 */
function estadoModuloRC(modulo) {
    const cerrado = modulo.EstadoModulo === 'VALIDADO' || modulo.EstadoModulo === 'CERRADO';
    const inscritos = parseInt(modulo.TotalEstudiantes, 10) || 0;
    const calificados = parseInt(modulo.TotalCalificados, 10) || 0;
    if (cerrado) return 'cerrado';
    if (inscritos === 0) return 'sin-inscritos';
    return calificados >= inscritos ? 'completo' : 'pendiente';
}

// Sede, Programa, Módulo y la tarjeta de estado elegida, sobre los módulos ya cargados
function aplicarFiltrosRC() {
    const sede = $('#filtro-sede-reporte').val();
    const programaID = $('#filtro-programa-reporte').val();
    const moduloID = $('#filtro-modulo-reporte').val();
    const estado = $('.rc-chip.activo').data('estado') || '';

    mostrarTablaModulos(modulosCompletos.filter(function(modulo) {
        if (sede && modulo.Sede !== sede) return false;
        if (programaID && String(modulo.ProgramaID) !== String(programaID)) return false;
        if (moduloID && String(modulo.Idmodulo) !== String(moduloID)) return false;
        if (estado && estadoModuloRC(modulo) !== estado) return false;
        return true;
    }));
}

// Números de las tarjetas del resumen
function pintarResumenRC(modulos) {
    const n = { pendiente: 0, completo: 0, cerrado: 0 };
    modulos.forEach(function(m) { const e = estadoModuloRC(m); if (e in n) n[e]++; });
    $('#rc-n-todos').text(modulos.length);
    $('#rc-n-pendiente').text(n.pendiente);
    $('#rc-n-completo').text(n.completo);
    $('#rc-n-cerrado').text(n.cerrado);
    $('#rc-resumen').show();
}

/**
 * Llenar los selects de Sede, Programa y Módulo con los valores presentes en
 * los módulos del docente. Solo se muestran los que sirven (más de una opción).
 */
function poblarFiltrosModulosReporte(modulos) {
    const $filtroSede = $('#filtro-sede-reporte');
    const $filtroPrograma = $('#filtro-programa-reporte');
    const $filtroModulo = $('#filtro-modulo-reporte');

    if (modulos.length === 0) {
        $('#filtros-modulos-container').hide();
        return;
    }

    const sedeSeleccionada = $filtroSede.val();
    const programaSeleccionado = $filtroPrograma.val();
    const moduloSeleccionado = $filtroModulo.val();

    const sedes = [...new Set(modulos.map(m => m.Sede).filter(Boolean))].sort();
    const programas = [...new Map(modulos.map(m => [m.ProgramaID, m.NombrePrograma])).entries()]
        .sort((a, b) => String(a[1]).localeCompare(String(b[1])));
    const modulosOrdenados = [...modulos].sort((a, b) =>
        (a.codigomodulo || '').localeCompare(b.codigomodulo || ''));

    $filtroSede.html('<option value="">Todas las sedes</option>' +
        sedes.map(s => `<option value="${escaparHtml(s)}">${escaparHtml(s)}</option>`).join(''));
    $filtroPrograma.html('<option value="">Todos los programas</option>' +
        programas.map(([id, nombre]) => `<option value="${id}">${escaparHtml(nombre)}</option>`).join(''));
    $filtroModulo.html('<option value="">Todos los módulos</option>' +
        modulosOrdenados.map(m =>
            `<option value="${m.Idmodulo}">${escaparHtml((m.codigomodulo || '') + ' - ' + m.nombremodulo)}</option>`
        ).join(''));

    // change.select2: repinta el texto visible sin volver a filtrar en cada uno
    $filtroSede.val(sedeSeleccionada || '').trigger('change.select2');
    $filtroPrograma.val(programaSeleccionado || '').trigger('change.select2');
    $filtroModulo.val(moduloSeleccionado || '').trigger('change.select2');

    $('#rc-filtro-sede').toggle(sedes.length > 1);
    $('#rc-filtro-programa').toggle(programas.length > 1);
    // Con pocos módulos los filtros no hacen falta: basta el resumen por estado
    $('#filtros-modulos-container').toggle(modulos.length > 3);
}

function escaparHtml(texto) {
    // También comillas: se usa dentro de atributos data-modulo-nombre="..."
    return $('<div>').text(texto == null ? '' : texto).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function cargarModulosDocente() {
    $('#loading-modulos').show();
    $('#info-docente, #rc-resumen, #rc-total-caja, #btn-reporte-completo, #filtros-modulos-container').hide();
    $('#tabla-modulos-container').html('');

    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: { accion: 'obtenerDocente' },
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success' && response.data) {
                docenteData = response.data;
                $('#docente-nombre').text(nombreDocenteParaImprimir());
                $('#docente-ci').text(docenteData.CICompleto || '—');
                $('#docente-especialidad').text(docenteData.Especialidad || 'Especialidad no registrada');
                $('#info-docente').fadeIn();
                cargarAsignaciones(docenteData.DocenteID);
            } else {
                $('#loading-modulos').hide();
                mostrarError('No se pudo cargar la información del docente.');
            }
        },
        error: function() {
            $('#loading-modulos').hide();
            mostrarError('No se pudo conectar con el servidor. Verifique su conexión a internet.');
        }
    });
}

function cargarAsignaciones(docenteID) {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: { accion: 'obtenerAsignaciones', docenteID: docenteID },
        dataType: 'json',
        success: function(response) {
            $('#loading-modulos').hide();

            if (response.status === 'success' && response.data && response.data.length > 0) {
                // Primero los más recientes (por fecha de inicio)
                modulosCompletos = response.data.slice().sort(function(a, b) {
                    return String(b.FechaInicio || '').localeCompare(String(a.FechaInicio || ''));
                });
                $('#total-modulos').text(modulosCompletos.length);
                $('#rc-total-caja, #btn-reporte-completo').show();
                pintarResumenRC(modulosCompletos);
                poblarFiltrosModulosReporte(modulosCompletos);
                aplicarFiltrosRC();
            } else {
                modulosCompletos = [];
                mostrarSinModulos();
            }
        },
        error: function() {
            $('#loading-modulos').hide();
            mostrarError('No se pudieron cargar sus módulos asignados.');
        }
    });
}

function mostrarTablaModulos(modulos) {
    const hoy = new Date().toLocaleDateString('sv-SE');
    let html = `
        <div class="table-responsive">
            <table class="table table-hover table-modulos">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 4%;">N°</th>
                        <th>Módulo</th>
                        <th style="width: 13%;">Fechas</th>
                        <th style="width: 15%;">Calificados</th>
                        <th class="text-center" style="width: 12%;">Estado</th>
                        <th class="text-right" style="width: 24%;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
    `;

    if (modulos.length === 0) {
        html += '<tr><td colspan="6" class="rc-sin-coincidencias"><i class="fa fa-filter"></i> Ningún módulo coincide con lo elegido. Pulse <strong>Todos</strong> o cambie los filtros.</td></tr>';
    }

    modulos.forEach(function(modulo, index) {
        const inscritos = parseInt(modulo.TotalEstudiantes, 10) || 0;
        const calificados = parseInt(modulo.TotalCalificados, 10) || 0;
        const porcentaje = inscritos > 0 ? Math.round((calificados / inscritos) * 100) : 0;
        const estado = estadoModuloRC(modulo);
        const estadoModulo = modulo.EstadoModulo || 'ACTIVO';
        const moduloCerrado = estado === 'cerrado';
        const sigla = modulo.Sigla || '';
        const fechaInicio = modulo.FechaInicio || '';
        const fechaFinal = modulo.FechaFinal || '';
        // Terminó y faltan notas: se marca para que no se pase por alto
        const atrasado = estado === 'pendiente' && fechaFinal && String(fechaFinal).substring(0, 10) < hoy;

        const etiquetas = {
            'pendiente': ['is-pendiente', 'Por calificar'],
            'completo': ['is-completo', 'Notas completas'],
            'cerrado': ['is-cerrado', '<i class="fa fa-lock"></i> Cerrado'],
            'sin-inscritos': ['is-sin-inscritos', 'Sin inscritos']
        };
        const datosModulo = `data-modulo-id="${modulo.Idmodulo}" data-programa-id="${modulo.ProgramaID}"
                    data-modulo-nombre="${escaparHtml(modulo.nombremodulo)}" data-modulo-codigo="${escaparHtml(modulo.codigomodulo)}"
                    data-programa-nombre="${escaparHtml(modulo.NombrePrograma)}" data-grado="${escaparHtml(modulo.GradoAcademico)}"
                    data-fecha-inicio="${fechaInicio}" data-fecha-final="${fechaFinal}" data-sigla="${escaparHtml(sigla)}"`;

        html += `
            <tr class="${atrasado ? 'rc-fila-pendiente' : ''}">
                <td class="text-center">${index + 1}</td>
                <td>
                    <span class="rc-mod-codigo">${escaparHtml(modulo.codigomodulo)}</span>
                    <span class="rc-mod-nombre">${escaparHtml(modulo.nombremodulo)}</span>
                    <span class="rc-mod-programa">${escaparHtml(modulo.NombrePrograma)}${sigla ? ' (' + escaparHtml(sigla) + ')' : ''}
                        <small>· ${escaparHtml(modulo.GradoAcademico || '')}${modulo.Sede ? ' · ' + escaparHtml(modulo.Sede) : ''}</small></span>
                    ${atrasado ? '<span class="rc-aviso-fila"><i class="fa fa-exclamation-circle"></i> El módulo ya terminó: faltan calificaciones</span>' : ''}
                </td>
                <td class="rc-fechas">
                    ${formatearFechaDDMMAAAA(fechaInicio)}<small>al ${formatearFechaDDMMAAAA(fechaFinal)}</small>
                </td>
                <td>
                    <div class="rc-avance-barra"><span class="${porcentaje === 100 ? 'completo' : ''}" style="width:${porcentaje}%"></span></div>
                    <span class="rc-avance-texto">${calificados} de ${inscritos} estudiantes</span>
                </td>
                <td class="text-center"><span class="rc-estado ${etiquetas[estado][0]}">${etiquetas[estado][1]}</span></td>
                <td>
                    <div class="rc-acciones-fila">
                        <button type="button" class="btn btn-sm rc-btn-notas btn-calificar" ${datosModulo} data-estado-modulo="${estadoModulo}">
                            <i class="fa fa-${moduloCerrado ? 'eye' : 'edit'}"></i> ${moduloCerrado ? 'Ver notas' : 'Poner notas'}
                        </button>
        `;

        if (calificados > 0) {
            html += `
                        <button type="button" class="btn rc-btn-icono btn-imprimir-reporte" ${datosModulo} title="Imprimir la planilla de calificaciones">
                            <i class="fa fa-print"></i>
                        </button>
                        <button type="button" class="btn rc-btn-icono btn-planillas-generadas" ${datosModulo} title="Planillas ya generadas (volver a imprimir)">
                            <i class="fa fa-folder-open"></i>
                        </button>
            `;
        }

        html += `
                        <button type="button" class="btn rc-btn-icono btn-asistencia-reporte" ${datosModulo} data-total-estudiantes="${inscritos}" title="Lista de asistencia (PDF)">
                            <i class="fa fa-clipboard-list"></i>
                        </button>
        `;

        if (moduloCerrado) {
            html += `
                        <button type="button" class="btn rc-btn-icono btn-reabrir" data-modulo-id="${modulo.Idmodulo}" data-modulo-nombre="${escaparHtml(modulo.nombremodulo)}" title="Reabrir el módulo (solo administración)">
                            <i class="fa fa-unlock"></i>
                        </button>
            `;
        } else if (calificados > 0) {
            html += `
                        <button type="button" class="btn rc-btn-icono is-validar btn-validar" data-modulo-id="${modulo.Idmodulo}" data-modulo-nombre="${escaparHtml(modulo.nombremodulo)}" title="Validar y cerrar el módulo (ya no se podrán cambiar las notas)">
                            <i class="fa fa-lock"></i>
                        </button>
            `;
        }

        html += `
                    </div>
                </td>
            </tr>
        `;
    });

    html += '</tbody></table></div>';
    $('#tabla-modulos-container').html(html);
}

// Imprimir la planilla de un módulo: reutiliza el mismo generador de PDF ya
// corregido que usa "Registro de Calificaciones" (dirección, sigla, menciones
// y pie de página al fondo), precargando las fechas ya guardadas en el
// módulo para que el docente solo tenga que confirmarlas.
$(document).on('click', '.btn-imprimir-reporte', function() {
    const $btn = $(this);
    const moduloID = $btn.data('modulo-id');
    const programaID = $btn.data('programa-id');
    const moduloNombre = $btn.data('modulo-nombre');
    const moduloCodigo = $btn.data('modulo-codigo');
    const programaNombre = $btn.data('programa-nombre');
    const grado = $btn.data('grado');
    const fechaInicioDB = $btn.data('fecha-inicio');
    const fechaFinalDB = $btn.data('fecha-final');
    const sigla = $btn.data('sigla');

    generarPlanillaPDF(moduloID, programaID, moduloNombre, moduloCodigo, programaNombre, grado, fechaInicioDB, fechaFinalDB, sigla);
});

// Planillas ya generadas de un módulo del docente, para volver a imprimirlas
// tal como salieron (solo las de sus módulos: lo valida el servidor).
$(document).on('click', '.btn-planillas-generadas', function() {
    const $btn = $(this);
    mostrarPlanillasGeneradas({
        url: 'ajax/calificacion.ajax.php',
        moduloNombre: $btn.data('modulo-nombre'),
        datos: {
            accion: 'listarPlanillasGuardadas',
            moduloID: $btn.data('modulo-id'),
            programaID: $btn.data('programa-id'),
            moduloCodigo: $btn.data('modulo-codigo')
        }
    });
});

// Lista de asistencia directamente desde la tabla de módulos del reporte.
$(document).on('click', '.btn-asistencia-reporte', function() {
    const $btn = $(this);
    const totalEstudiantes = parseInt($btn.data('total-estudiantes'), 10) || 0;

    if (totalEstudiantes === 0) {
        Swal.fire({
            type: 'warning',
            title: 'Sin estudiantes',
            text: 'No hay estudiantes inscritos en este módulo para generar la lista de asistencia'
        });
        return;
    }

    const url = 'vistas/componentes/generar-lista-asistencia-pdf.php?' +
        'moduloID=' + $btn.data('modulo-id') +
        '&programaID=' + $btn.data('programa-id') +
        '&moduloNombre=' + encodeURIComponent($btn.data('modulo-nombre')) +
        '&moduloCodigo=' + encodeURIComponent($btn.data('modulo-codigo')) +
        '&programaNombre=' + encodeURIComponent($btn.data('programa-nombre')) +
        '&grado=' + encodeURIComponent($btn.data('grado')) +
        '&docenteNombre=' + encodeURIComponent(nombreDocenteParaImprimir());

    // Navegación en la misma pestaña: abrir con window.open() dentro de un
    // manejador de clic directo (sin pasar por un .then() de Swal) es seguro,
    // pero se usa window.location.href para evitar cualquier bloqueo de
    // pop-ups del navegador, igual que en el resto de generadores de PDF.
    window.location.href = url;
});

function nombreDocenteParaImprimir() {
    if (!docenteData) return '';
    return docenteData.Menciones
        ? docenteData.Menciones + ' ' + docenteData.NombreCompleto
        : docenteData.NombreCompleto;
}

function generarPlanillaPDF(moduloID, programaID, moduloNombre, moduloCodigo, programaNombre, grado, fechaInicioDB, fechaFinalDB, sigla) {
    Swal.fire({
        title: '<i class="la la-calendar"></i> Fechas del Módulo',
        html: `
            <div style="text-align: left; padding: 20px;">
                <h5 style="color: #5867dd; margin-bottom: 15px;">
                    <i class="la la-book"></i> ${escaparHtml(moduloNombre)}
                </h5>
                <p style="margin-bottom: 20px; color: #666;">
                    <strong>Código:</strong> ${moduloCodigo}<br>
                    <strong>Programa:</strong> ${programaNombre}${sigla ? ' (' + sigla + ')' : ''}
                </p>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="fechaInicioReporte" style="font-weight: bold; color: #333; display: block; margin-bottom: 5px;">
                        <i class="la la-calendar-check-o"></i> Fecha de Inicio:
                    </label>
                    <input type="date" id="fechaInicioReporte" class="swal2-input" style="width: 100%; padding: 10px; margin: 0;" value="${fechaInicioDB || ''}">
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="fechaFinReporte" style="font-weight: bold; color: #333; display: block; margin-bottom: 5px;">
                        <i class="la la-calendar-times-o"></i> Fecha de Finalización:
                    </label>
                    <input type="date" id="fechaFinReporte" class="swal2-input" style="width: 100%; padding: 10px; margin: 0;" value="${fechaFinalDB || ''}">
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="fechaImpresionReporte" style="font-weight: bold; color: #333; display: block; margin-bottom: 5px;">
                        <i class="la la-print"></i> Fecha de impresión del documento (para la firma "Oruro, ..."):
                    </label>
                    <input type="date" id="fechaImpresionReporte" class="swal2-input" style="width: 100%; padding: 10px; margin: 0;" value="${new Date().toLocaleDateString('sv-SE')}">
                </div>
                <p style="margin-top: 15px; padding: 10px; background: #f8f9fa; border-left: 3px solid #5867dd; font-size: 13px; color: #555;">
                    <i class="la la-info-circle"></i> ${(fechaInicioDB && fechaFinalDB)
                        ? 'Se completaron con las fechas ya registradas para este módulo; puede ajustarlas si hace falta.'
                        : 'Estas fechas se mostrarán en el reporte PDF de calificaciones.'}
                </p>
            </div>
        `,
        showCancelButton: true,
        confirmButtonColor: '#5867dd',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="la la-print"></i> Generar PDF',
        cancelButtonText: 'Cancelar',
        focusConfirm: false,
        preConfirm: () => {
            const fechaInicio = document.getElementById('fechaInicioReporte').value;
            const fechaFin = document.getElementById('fechaFinReporte').value;
            const fechaImpresion = document.getElementById('fechaImpresionReporte').value;

            if (!fechaInicio || !fechaFin || !fechaImpresion) {
                Swal.showValidationMessage('Por favor, complete las tres fechas');
                return false;
            }
            if (fechaInicio > fechaFin) {
                Swal.showValidationMessage('La fecha de inicio debe ser anterior o igual a la fecha de finalización');
                return false;
            }
            return { fechaInicio: fechaInicio, fechaFin: fechaFin, fechaImpresion: fechaImpresion };
        }
    }).then((result) => {
        if (!result.value || result.dismiss) return;

        const url = 'vistas/componentes/generar-pdf-calificaciones-tcpdf.php?' +
            'moduloID=' + moduloID +
            '&programaID=' + programaID +
            '&moduloNombre=' + encodeURIComponent(moduloNombre) +
            '&moduloCodigo=' + encodeURIComponent(moduloCodigo) +
            '&programaNombre=' + encodeURIComponent(programaNombre) +
            '&gradoAcademico=' + encodeURIComponent(grado) +
            '&docenteNombre=' + encodeURIComponent(nombreDocenteParaImprimir()) +
            '&fechaInicio=' + encodeURIComponent(result.value.fechaInicio) +
            '&fechaFin=' + encodeURIComponent(result.value.fechaFin) +
            '&fechaGeneracion=' + encodeURIComponent(result.value.fechaImpresion) +
            '&sigla=' + encodeURIComponent(sigla || '');

        // Abrir con window.open() DENTRO de un .then() de Swal es bloqueado
        // silenciosamente por varios navegadores (la ventana nunca se abre y
        // no muestra ningún aviso). Se navega en la misma pestaña, que es lo
        // que sí funciona de forma confiable en todos los navegadores.
        window.location.href = url;
    });
}

/**
 * ================================================================
 * PONER / VER CALIFICACIONES (desde el mismo reporte)
 * ================================================================
 */

function abrirModalCalificar() {
    $('#modal-calificar-titulo').text(moduloSeleccionado.estadoModulo === 'ACTIVO' ? 'Poner Calificaciones' : 'Ver Calificaciones');
    $('#modal-calificar-modulo').text(moduloSeleccionado.moduloNombre);
    $('#modal-calificar-codigo').text(moduloSeleccionado.moduloCodigo);
    $('#modal-calificar-programa').text(moduloSeleccionado.programaNombre);
    $('#modal-calificar-grado').text(moduloSeleccionado.grado);
    $('#modal-calificar-sigla').text(moduloSeleccionado.sigla || 'No registrada');
    $('#modal-calificar-fecha-inicio').text(formatearFechaDDMMAAAA(moduloSeleccionado.fechaInicio));
    $('#modal-calificar-fecha-final').text(formatearFechaDDMMAAAA(moduloSeleccionado.fechaFinal));
    $('#modal-calificar-aviso').html('');
    $('#modal-calificar-footer').hide();
    $('#modal-calificar-container').html('<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>');

    $('#modalCalificar').modal('show');

    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: { accion: 'obtenerEstudiantes', moduloID: moduloSeleccionado.moduloID, programaID: moduloSeleccionado.programaID },
        dataType: 'json',
        success: function(response) {
            if (response.status !== 'success') {
                $('#modal-calificar-container').html('<div class="alert alert-danger">Error al cargar los estudiantes</div>');
                return;
            }
            verificarPermisoEdicionReporte(function(permisoData) {
                const puedeEditar = permisoData.permitido;
                const esModuloCerrado = moduloSeleccionado.estadoModulo !== 'ACTIVO';

                if (esModuloCerrado) {
                    const mensaje = puedeEditar
                        ? '<div class="alert alert-warning"><i class="la la-warning"></i> Este módulo está validado/cerrado. Puede editarlo porque tiene permisos de administrador.</div>'
                        : '<div class="alert alert-danger"><i class="la la-lock"></i> Este módulo está validado/cerrado y no puede editarse. Solo un administrador puede modificarlo.</div>';
                    $('#modal-calificar-aviso').html(mensaje);
                }

                renderizarFormularioCalificarReporte(response.data, puedeEditar);
            });
        },
        error: function() {
            $('#modal-calificar-container').html('<div class="alert alert-danger">Error al conectar con el servidor</div>');
        }
    });
}

function verificarPermisoEdicionReporte(callback) {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: { accion: 'verificarPermisoEdicion', moduloID: moduloSeleccionado.moduloID },
        dataType: 'json',
        success: function(response) { callback(response); },
        error: function() { callback({ permitido: false }); }
    });
}

function renderizarFormularioCalificarReporte(estudiantes, puedeEditar) {
    if (!estudiantes || estudiantes.length === 0) {
        $('#modal-calificar-container').html('<div class="alert alert-warning text-center"><i class="flaticon-warning"></i> No hay estudiantes inscritos en este módulo</div>');
        return;
    }

    const inputDisabled = !puedeEditar ? 'disabled readonly' : '';
    const inputStyle = !puedeEditar ? 'background-color: #f4f5f8; cursor: not-allowed;' : '';

    let html = `
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-modulos">
                <thead>
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th style="width: 12%;">C.I.</th>
                        <th>Estudiante</th>
                        <th style="width: 18%;">Nota Final</th>
                        <th style="width: 15%;">Estado</th>
                    </tr>
                </thead>
                <tbody>
    `;

    estudiantes.forEach(function(estudiante, index) {
        const nombreCompleto = escaparHtml([estudiante.Apaterno, estudiante.Amaterno, estudiante.Nombre].filter(Boolean).join(' '));
        const notaActual = estudiante.Nota !== null ? Math.round(parseFloat(estudiante.Nota)) : '';
        const estadoClass = notaActual === '' ? 'kt-badge--secondary' : (parseFloat(notaActual) >= (window.NOTA_APROBACION || 76) ? 'kt-badge--success' : 'kt-badge--danger');
        const estadoTexto = notaActual === '' ? 'Pendiente' : (parseFloat(notaActual) >= (window.NOTA_APROBACION || 76) ? 'Aprobado' : 'Reprobado');
        const notaInputClass = notaActual === '' ? '' : (parseFloat(notaActual) >= (window.NOTA_APROBACION || 76) ? 'is-valid' : 'is-invalid');

        html += `
            <tr>
                <td class="text-center">${index + 1}</td>
                <td class="text-center">${escaparHtml(estudiante.Ci)}</td>
                <td>${nombreCompleto}</td>
                <td>
                    <input type="number" class="form-control input-nota-reporte ${notaInputClass}"
                        value="${notaActual}" min="0" max="100" step="1"
                        data-estudiante-id="${estudiante.EstudianteID}"
                        onchange="validarNotaReporte(this)"
                        placeholder="0" style="${inputStyle}" ${inputDisabled} required>
                </td>
                <td class="text-center">
                    <span class="kt-badge kt-badge--xl ${estadoClass}" data-estudiante-id="${estudiante.EstudianteID}">${estadoTexto}</span>
                </td>
            </tr>
        `;
    });

    html += '</tbody></table></div>';
    $('#modal-calificar-container').html(html);

    if (puedeEditar) {
        $('#modal-calificar-footer').show();
    }
}

/** Nota entera de 0 a 100 (sin decimales); NaN si no es válida */
function leerNotaEnteraReporte(valor) {
    valor = String(valor).trim();
    return /^\d{1,3}$/.test(valor) && parseInt(valor, 10) <= 100 ? parseInt(valor, 10) : NaN;
}

// Las notas son enteras: no se deja escribir punto, coma ni exponente
$(document).on('keydown', '.input-nota-reporte', function(e) {
    if (['.', ',', 'e', 'E', '+', '-'].indexOf(e.key) !== -1) e.preventDefault();
});

function validarNotaReporte(input) {
    const nota = leerNotaEnteraReporte(input.value);
    const estudianteID = $(input).data('estudiante-id');
    const estadoBadge = $(`#modal-calificar-container .kt-badge[data-estudiante-id="${estudianteID}"]`);

    $(input).removeClass('is-valid is-invalid');

    if (isNaN(nota) || nota < 0 || nota > 100) {
        $(input).addClass('is-invalid');
        estadoBadge.removeClass('kt-badge--success kt-badge--danger kt-badge--secondary').addClass('kt-badge--warning').text('Inválida');
        return;
    }

    if (nota >= (window.NOTA_APROBACION || 76)) {
        $(input).addClass('is-valid');
        estadoBadge.removeClass('kt-badge--danger kt-badge--warning kt-badge--secondary').addClass('kt-badge--success').text('Aprobado');
    } else {
        $(input).addClass('is-invalid');
        estadoBadge.removeClass('kt-badge--success kt-badge--warning kt-badge--secondary').addClass('kt-badge--danger').text('Reprobado');
    }
}

function guardarCalificacionesReporte() {
    const calificaciones = [];
    let hayErrores = false;

    $('.input-nota-reporte').each(function() {
        const estudianteID = $(this).data('estudiante-id');
        const valorNota = $(this).val();
        const nota = leerNotaEnteraReporte(valorNota);

        if (valorNota === '' || isNaN(nota)) {
            hayErrores = true;
            $(this).addClass('is-invalid');
            return;
        }

        calificaciones.push({ estudianteID: estudianteID, nota: nota });
    });

    if (hayErrores) {
        Swal.fire({ type: 'error', title: 'Error de validación', text: 'Hay calificaciones inválidas o vacías. Las notas son números enteros de 0 a 100, sin decimales. Corrija antes de guardar.' });
        return;
    }

    if (calificaciones.length === 0) {
        Swal.fire({ type: 'warning', title: 'Sin datos', text: 'No hay calificaciones para guardar' });
        return;
    }

    Swal.fire({
        title: `¿Guardar ${calificaciones.length} calificación(es)?`,
        text: moduloSeleccionado.moduloNombre,
        type: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, guardar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (!result.value) return;

        $.ajax({
            url: 'ajax/calificacion.ajax.php',
            method: 'POST',
            data: {
                accion: 'guardarCalificaciones',
                programaID: moduloSeleccionado.programaID,
                moduloID: moduloSeleccionado.moduloID,
                calificaciones: JSON.stringify(calificaciones)
            },
            dataType: 'json',
            beforeSend: function() {
                Swal.fire({ title: 'Guardando...', allowOutsideClick: false, onOpen: () => Swal.showLoading() });
            },
            success: function(response) {
                if (response.status === 'success') {
                    Swal.fire({ type: 'success', title: 'Calificaciones guardadas', timer: 1500, showConfirmButton: false }).then(() => {
                        $('#modalCalificar').modal('hide');
                        cargarModulosDocente();
                    });
                } else {
                    Swal.fire({ type: 'error', title: 'Error', text: response.message || 'Error al guardar' });
                }
            },
            error: function() {
                Swal.fire({ type: 'error', title: 'Error de conexión', text: 'No se pudo guardar' });
            }
        });
    });
}

function validarCerrarModuloReporte(moduloID, moduloNombre) {
    Swal.fire({
        title: '¿Validar y cerrar módulo?',
        html: `<p>Está a punto de <strong>validar y cerrar</strong>:</p><p class="text-primary"><strong>${escaparHtml(moduloNombre)}</strong></p><p class="text-danger"><i class="la la-warning"></i> Una vez cerrado, solo un administrador podrá modificar las calificaciones.</p>`,
        type: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, validar y cerrar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#f4516c'
    }).then((result) => {
        if (!result.value) return;
        $.ajax({
            url: 'ajax/calificacion.ajax.php',
            method: 'POST',
            data: { accion: 'validarCerrarModulo', moduloID: moduloID },
            dataType: 'json',
            beforeSend: function() { Swal.fire({ title: 'Procesando...', allowOutsideClick: false, onOpen: () => Swal.showLoading() }); },
            success: function(response) {
                if (response.status === 'success') {
                    Swal.fire({ type: 'success', title: 'Módulo validado', text: response.message, timer: 2000 }).then(() => cargarModulosDocente());
                } else {
                    Swal.fire({ type: response.status === 'warning' ? 'warning' : 'error', title: response.status === 'warning' ? 'Advertencia' : 'Error', text: response.message });
                }
            },
            error: function() {
                Swal.fire({ type: 'error', title: 'Error de conexión', text: 'No se pudo validar el módulo' });
            }
        });
    });
}

function reabrirModuloReporte(moduloID, moduloNombre) {
    Swal.fire({
        title: '¿Reabrir módulo?',
        html: `<p>Está a punto de <strong>reabrir</strong>:</p><p class="text-primary"><strong>${escaparHtml(moduloNombre)}</strong></p><p class="text-warning"><i class="la la-info-circle"></i> Solo disponible para administradores.</p>`,
        type: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, reabrir',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (!result.value) return;
        $.ajax({
            url: 'ajax/calificacion.ajax.php',
            method: 'POST',
            data: { accion: 'reabrirModulo', moduloID: moduloID },
            dataType: 'json',
            beforeSend: function() { Swal.fire({ title: 'Procesando...', allowOutsideClick: false, onOpen: () => Swal.showLoading() }); },
            success: function(response) {
                if (response.status === 'success') {
                    Swal.fire({ type: 'success', title: 'Módulo reabierto', text: response.message, timer: 2000 }).then(() => cargarModulosDocente());
                } else {
                    Swal.fire({ type: 'error', title: 'Error', text: response.message });
                }
            },
            error: function() {
                Swal.fire({ type: 'error', title: 'Error de conexión', text: 'No se pudo reabrir el módulo' });
            }
        });
    });
}

function mostrarSinModulos() {
    $('#rc-resumen, #rc-total-caja, #btn-reporte-completo, #filtros-modulos-container').hide();
    $('#tabla-modulos-container').html(`
        <div class="rc-vacio">
            <div class="rc-vacio-icono"><i class="fa fa-book-open"></i></div>
            <h4>Sin módulos asignados</h4>
            <p>Por el momento no tiene módulos asignados en el sistema.</p>
            <p>Cuando la Coordinación de Posgrado le asigne un módulo, se mostrará en esta pantalla y podrá registrar las calificaciones de sus estudiantes.</p>
            <small>Si considera que se trata de un error, comuníquese con la Coordinación de Posgrado.</small>
        </div>
    `);
}

function mostrarError(mensaje) {
    $('#tabla-modulos-container').html(`
        <div class="rc-vacio">
            <div class="rc-vacio-icono" style="background:#fbeeee;color:#9b1c1c;"><i class="fa fa-exclamation-triangle"></i></div>
            <h4>No se pudo cargar la información</h4>
            <p>${escaparHtml(mensaje)}</p>
            <button type="button" class="btn rc-btn-notas mt-2" onclick="location.reload()"><i class="fa fa-sync-alt"></i> Intentar nuevamente</button>
        </div>
    `);
}

function generarReporteCompleto() {
    if (!docenteData) {
        Swal.fire({
            type: 'error',
            title: 'Error',
            text: 'No se ha cargado la información del docente'
        });
        return;
    }

    Swal.fire({
        title: 'Generar Reporte Completo',
        html: '<p>Se generará un reporte PDF con <strong>TODOS</strong> sus módulos asignados y sus calificaciones.</p>' +
              '<p class="text-muted mt-2">Este reporte incluirá una página por cada módulo con su respectiva planilla de calificaciones.</p>' +
              '<div class="form-group text-left" style="margin-top: 15px;">' +
              '<label for="fechaImpresionReporteCompleto" style="font-weight: bold; color: #333; display: block; margin-bottom: 5px;">' +
              '<i class="fa fa-print"></i> Fecha de impresión del documento (para la firma "Oruro, ..."):</label>' +
              '<input type="date" id="fechaImpresionReporteCompleto" class="swal2-input" style="width: 100%; padding: 10px; margin: 0;" value="' + new Date().toLocaleDateString('sv-SE') + '">' +
              '</div>',
        type: 'info',
        showCancelButton: true,
        confirmButtonText: '<i class="fa fa-print"></i> Generar Reporte PDF',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        preConfirm: () => {
            const fechaImpresion = document.getElementById('fechaImpresionReporteCompleto').value;
            if (!fechaImpresion) {
                Swal.showValidationMessage('Por favor seleccione la fecha de impresión');
                return false;
            }
            return fechaImpresion;
        }
    }).then((result) => {
        if (result.isConfirmed) {
            // window.open() dentro de un .then() de Swal es bloqueado
            // silenciosamente por varios navegadores (por eso "no daba el
            // reporte"): se navega en la misma pestaña en su lugar, que
            // siempre funciona.
            window.location.href = 'tcpdf/pdf/reporte-completo-docente.php?fechaGeneracion=' + encodeURIComponent(result.value);
        }
    });
}
</script>

</body>
