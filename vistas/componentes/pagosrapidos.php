<?php
$Validar = new FuncionesControladores();
$Validar->ValidarSessionControlador();
date_default_timezone_set("America/La_Paz");
require_once 'modelos/pagosrapidos.modelo.php';
require_once 'modelos/etiqueta-programa.php';

$prProgramas = PagosRapidosModelo::ProgramasModelo();
$pr_e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
// Sedes y grados de los programas registrados (acotan la lista de programas)
$prSedes = array_values(array_unique(array_filter(array_map('trim', array_column($prProgramas, 'Sede')))));
$prGrados = array_values(array_unique(array_filter(array_map('trim', array_column($prProgramas, 'GradoAcademico')))));
sort($prSedes);
sort($prGrados);
?>

<style>
/* =========================================================
   CARGA RÁPIDA DE PAGOS (prefijo pr-), solo ADM (2026-12-04).
   Se elige el programa, se ven sus inscritos con lo que les falta (pagos, voucher,
   fecha o foto) y se completa cada uno en la misma fila. "Guardar y siguiente" abre
   al próximo con datos faltantes.
   Datos: ajax/pagosrapidos.ajax.php → modelos/pagosrapidos.modelo.php
   ========================================================= */
.pr { --pr-primario: #1e3c72; --pr-borde: #e3e7ef; --pr-texto-2: #64748b; max-width: 1280px; margin: 0 auto; }
.pr-card { background: #fff; border: 1px solid var(--pr-borde); border-radius: 12px; padding: 16px 20px; margin-bottom: 16px; }
.pr-filtros { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
.pr-filtros .pr-campo { display: flex; flex-direction: column; gap: 4px; }
.pr-filtros label { font-size: 12px; font-weight: 600; color: var(--pr-texto-2); margin: 0; }
.pr-filtros input[type=text] { height: 38px; border: 1px solid #ced4da; border-radius: .25rem; padding: 0 12px; font-size: 14px; color: #495057; }
.pr-campo-programa { flex: 1 1 380px; min-width: 0; }
/* Selects con Select2, mismo formato que los del sistema (Matriculados) */
.pr-filtros .select2-container { width: 100% !important; display: block !important; }
.pr-filtros .select2-container--default .select2-selection--single { height: 38px !important; border: 1px solid #ced4da !important; border-radius: .25rem !important; padding: 0 !important; display: flex !important; align-items: center !important; background-color: #fff !important; }
.pr-filtros .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; padding: 0 28px 0 12px !important; color: #495057 !important; font-size: 14px !important; display: block !important; }
.pr-filtros .select2-container--default .select2-selection--single .select2-selection__arrow { top: 50% !important; transform: translateY(-50%) !important; height: auto !important; right: 5px !important; }
.pr-opcion-codigo { display: block; font-size: 11px; color: #94a3b8; }
.select2-results__option--highlighted .pr-opcion-codigo { color: inherit; opacity: .85; }
.pr-campo-buscar { flex: 0 1 220px; }
.pr-campo-sede { flex: 0 0 160px; } .pr-campo-grado { flex: 0 0 170px; } .pr-campo-estado { flex: 0 0 130px; }
.pr-check { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; height: 38px; margin: 0; cursor: pointer; }
.pr-ayuda { font-size: 12.5px; color: var(--pr-texto-2); margin: 10px 0 0; }
.pr-cifras { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
.pr-cifra { border: 1px solid var(--pr-borde); border-radius: 10px; padding: 8px 14px; min-width: 130px; background: #f8fafc; }
.pr-cifra b { display: block; font-size: 20px; color: #1e293b; }
.pr-cifra span { font-size: 12px; color: var(--pr-texto-2); }
.pr-cifra.ok b { color: #15803d; } .pr-cifra.falta b { color: #b45309; }
.pr-tabla { width: 100%; border-collapse: collapse; font-size: 13px; }
.pr-tabla > thead th { background: #f1f5f9; text-align: left; padding: 9px 10px; font-size: 11.5px; text-transform: uppercase; color: #475569; }
.pr-tabla > tbody > tr.pr-fila > td { padding: 9px 10px; border-top: 1px solid #eef2f7; vertical-align: middle; }
.pr-tabla > tbody > tr.pr-fila.abierta > td { background: #eef6f7; }
.pr-num { text-align: right; white-space: nowrap; }
.pr-nombre strong { display: block; }
.pr-nombre small { color: var(--pr-texto-2); }
.pr-chip { display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 20px; margin: 1px 2px 1px 0; white-space: nowrap; }
.pr-chip.falta { background: #fef3c7; color: #92400e; }
.pr-chip.ok { background: #dcfce7; color: #166534; }
.pr-chip.info { background: #e0e7ff; color: #3730a3; }
.pr-chip.abandono { background: #fee2e2; color: #991b1b; }
.pr-btn { border: 1px solid #cbd5e1; background: #fff; color: #1f2937; border-radius: 8px; padding: 6px 12px; font-size: 12.5px; font-weight: 600; white-space: nowrap; }
.pr-btn:hover, .pr-btn:focus { background: #0f6674; border-color: #0f6674; color: #fff; }
.pr-btn.primario { background: var(--pr-primario); border-color: var(--pr-primario); color: #fff; }
.pr-btn.primario:hover { background: #0f6674; border-color: #0f6674; }
.pr-btn.peligro:hover { background: #c53030; border-color: #c53030; }
.pr-btn:disabled { opacity: .55; cursor: not-allowed; }
.pr-editor-celda { padding: 0 !important; border-top: 0 !important; }
.pr-editor { background: #f8fbfc; border: 2px solid #0f6674; border-top: 0; border-radius: 0 0 10px 10px; padding: 14px 16px 16px; }
.pr-editor h4 { font-size: 13px; font-weight: 700; color: #1f3a5f; margin: 12px 0 8px; }
.pr-editor h4:first-child { margin-top: 0; }
.pr-editor-cabeza { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; }
.pr-editor-cabeza .pr-campo { display: flex; flex-direction: column; gap: 3px; }
.pr-editor-cabeza label { font-size: 11.5px; font-weight: 600; color: var(--pr-texto-2); margin: 0; }
.pr-editor .form-control { height: 34px; font-size: 13px; padding: 4px 8px; }
.pr-subtabla { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid var(--pr-borde); }
.pr-subtabla th { font-size: 11px; text-transform: uppercase; color: #475569; background: #f1f5f9; padding: 6px 8px; text-align: left; }
.pr-subtabla td { padding: 6px 8px; border-top: 1px solid #eef2f7; vertical-align: middle; }
.pr-subtabla td.pr-n { width: 40px; text-align: center; font-weight: 700; }
.pr-subtabla .pr-c-monto { width: 120px; } .pr-subtabla .pr-c-fecha { width: 150px; } .pr-subtabla .pr-c-foto { width: 190px; } .pr-subtabla .pr-c-quitar { width: 44px; }
.pr-subtabla tr.pr-borrada td { opacity: .45; text-decoration: line-through; }
.pr-foto { display: flex; align-items: center; gap: 6px; }
.pr-foto img { width: 40px; height: 40px; object-fit: cover; border-radius: 6px; border: 1px solid #cbd5e1; cursor: zoom-in; }
.pr-foto label { margin: 0; cursor: pointer; }
.pr-foto input[type=file] { position: absolute; opacity: 0; width: 1px; height: 1px; }
.pr-foto .pr-sin-foto { font-size: 11.5px; color: #b45309; }
.pr-foto .pr-nueva { font-size: 11.5px; color: #0f6674; font-weight: 600; }
.pr-acciones { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; margin-top: 12px; }
.pr-acciones .pr-grupo { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.pr-repartir { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; }
.pr-repartir input { width: 64px; }
.pr-nota { font-size: 12px; color: var(--pr-texto-2); margin: 6px 0 0; }
.pr-error { white-space: pre-line; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; padding: 8px 12px; font-size: 12.5px; margin-top: 10px; }
.pr-vacio { text-align: center; color: var(--pr-texto-2); padding: 30px 10px; }
.pr-vacio i { font-size: 30px; display: block; margin-bottom: 8px; color: #94a3b8; }
@media (max-width: 991px) { .pr-tabla .pr-ocultar-movil { display: none; } }
</style>

  <div id="kt_header_mobile" class="kt-header-mobile kt-header-mobile--fixed">
    <div class="kt-header-mobile__logo">
      <a href="panel"><img alt="<?php echo htmlspecialchars(InstitucionModelo::NombreSistema()); ?>" src="<?php echo InstitucionModelo::LogoUrl('LOGO_SISTEMA'); ?>" height="36" /></a>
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
      <?php $NavBar = new FuncionesControladores(); $NavBar->NavBarControlador(); ?>
      <button class="kt-aside-close" id="kt_aside_close_btn"><i class="la la-close"></i></button>
      <?php $Sidebar = new FuncionesControladores(); $Sidebar->SidebarControlador(); ?>

      <div class="kt-body kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-grid--stretch" id="kt_body">
        <div class="kt-content kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor" id="kt_content">

          <div class="kt-subheader kt-grid__item" id="kt_subheader">
            <div class="kt-container">
              <div class="kt-subheader__main">
                <h2>CARGA RÁPIDA DE PAGOS</h2>
                <span class="kt-subheader__separator kt-hidden"></span>
                <div class="kt-subheader__breadcrumbs">
                  <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
                  <span class="kt-subheader__breadcrumbs-separator"></span>
                  <h4>CUOTAS, FECHAS, VOUCHERS Y FOTOS POR PROGRAMA</h4>
                </div>
              </div>
              <div class="kt-subheader__toolbar"><div class="kt-subheader__wrapper"><div id="lafecha" style="font-size:13pt"></div></div></div>
            </div>
          </div>

          <div class="kt-container kt-grid__item kt-grid__item--fluid">
            <div class="pr">

              <div class="pr-card">
                <div class="pr-filtros">
                  <div class="pr-campo pr-campo-sede">
                    <label for="prSede"><i class="fa fa-map-marker-alt"></i> Sede</label>
                    <select id="prSede" class="form-control pr-select2" style="width:100%">
                      <option value="">Todas las sedes</option>
                      <?php foreach ($prSedes as $s): ?><option value="<?php echo $pr_e($s); ?>"><?php echo $pr_e($s); ?></option><?php endforeach; ?>
                    </select>
                  </div>
                  <div class="pr-campo pr-campo-grado">
                    <label for="prGrado"><i class="fa fa-graduation-cap"></i> Grado académico</label>
                    <select id="prGrado" class="form-control pr-select2" style="width:100%">
                      <option value="">Todos los grados</option>
                      <?php foreach ($prGrados as $g): ?><option value="<?php echo $pr_e($g); ?>"><?php echo $pr_e(strtr($g, ['MAESTRIA' => 'MAESTRÍA', 'DOCTORADO' => 'DOCTORADO'])); ?></option><?php endforeach; ?>
                    </select>
                  </div>
                  <div class="pr-campo pr-campo-programa">
                    <label for="prPrograma"><i class="fa fa-university"></i> Programa</label>
                    <select id="prPrograma" class="form-control" style="width:100%">
                      <option value="">Elija el programa...</option>
                      <?php foreach ($prProgramas as $p): ?>
                        <option value="<?php echo (int) $p['ProgramaID']; ?>" data-codigo="<?php echo $pr_e($p['Codigo'] ?? ''); ?>" data-sede="<?php echo $pr_e($p['Sede'] ?? ''); ?>" data-grado="<?php echo $pr_e(trim($p['GradoAcademico'] ?? '')); ?>"><?php echo $pr_e(EtiquetaPrograma($p, $prProgramas) . ' (' . (int) $p['Inscritos'] . ' inscritos)'); ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="pr-campo pr-campo-estado">
                    <label for="prEstado"><i class="fa fa-user-check"></i> Estado</label>
                    <select id="prEstado" class="form-control pr-select2" style="width:100%">
                      <option value="ACTIVO">Activos</option>
                      <option value="ABANDONO">Abandonos</option>
                      <option value="TODOS">Todos</option>
                    </select>
                  </div>
                  <div class="pr-campo pr-campo-buscar">
                    <label for="prBuscar"><i class="fa fa-search"></i> Estudiante</label>
                    <input type="text" id="prBuscar" placeholder="Nombre o C.I." autocomplete="off">
                  </div>
                  <label class="pr-check"><input type="checkbox" id="prSoloFaltan" checked> Solo los que tienen datos faltantes</label>
                </div>
                <p class="pr-ayuda"><i class="fa fa-info-circle"></i>
                  Pulse <b>Completar</b> en un estudiante para corregir o llenar su matrícula, sus cuotas y sus pagos de clínica (monto, fecha de pago, N° de voucher y foto).
                  En los estudiantes de la <b>carga masiva</b> también puede agregar o quitar cuotas y pagos de clínica; los demás pagan con su orden de pago.
                </p>
              </div>

              <div class="pr-card" id="prResultado">
                <div class="pr-vacio"><i class="fa fa-list-alt"></i>Elija un programa para ver a sus inscritos.</div>
              </div>

            </div>
          </div>

          <?php $Footer = new FuncionesControladores(); $Footer->FooterResumidoControlador(); ?>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="vistas/recursos/assets/js/scripts/pagosrapidos.js?v=<?php echo filemtime(__DIR__ . '/../recursos/assets/js/scripts/pagosrapidos.js'); ?>"></script>
