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
   CARGA RÁPIDA DE PAGOS (prefijo pr-), ADM y SEC (si el ADM no la bloqueó, 2026-12-11).
   Arriba los filtros; abajo, a la izquierda la lista de estudiantes del programa y a la
   derecha el formulario del elegido (pestañas Cuotas / Matrícula / Clínica).
   "Guardar y siguiente" pasa al próximo pendiente.
   Datos: ajax/pagosrapidos.ajax.php → modelos/pagosrapidos.modelo.php
   ========================================================= */
.pr { --pr-primario: #1e3c72; --pr-petroleo: #0f6674; --pr-borde: #e3e7ef; --pr-gris: #64748b; --pr-ambar: #b45309; --pr-verde: #15803d; max-width: 1320px; margin: 0 auto; }
.pr-card { background: #fff; border: 1px solid var(--pr-borde); border-radius: 12px; padding: 14px 18px; margin-bottom: 14px; }
.pr-filtros { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
.pr-filtros .pr-campo { display: flex; flex-direction: column; gap: 4px; }
.pr-filtros label { font-size: 12px; font-weight: 600; color: var(--pr-gris); margin: 0; }
.pr-campo-programa { flex: 1 1 380px; min-width: 0; }
.pr-campo-sede { flex: 0 0 160px; } .pr-campo-grado { flex: 0 0 170px; } .pr-campo-estado { flex: 0 0 130px; }
/* Selects con Select2, mismo formato que los del sistema (Matriculados) */
.pr-filtros .select2-container { width: 100% !important; display: block !important; }
.pr-filtros .select2-container--default .select2-selection--single { height: 38px !important; border: 1px solid #ced4da !important; border-radius: .25rem !important; padding: 0 !important; display: flex !important; align-items: center !important; background-color: #fff !important; }
.pr-filtros .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; padding: 0 28px 0 12px !important; color: #495057 !important; font-size: 14px !important; display: block !important; }
.pr-filtros .select2-container--default .select2-selection--single .select2-selection__arrow { top: 50% !important; transform: translateY(-50%) !important; height: auto !important; right: 5px !important; }
.pr-opcion-codigo { display: block; font-size: 11px; color: #94a3b8; }
.select2-results__option--highlighted .pr-opcion-codigo { color: inherit; opacity: .85; }

/* Dos paneles: lista (izquierda) y formulario (derecha) */
.pr-paneles { display: grid; grid-template-columns: 360px 1fr; gap: 14px; align-items: start; }
.pr-lista-panel { padding: 0; overflow: hidden; position: sticky; top: 80px; }
.pr-lista-cabeza { padding: 12px 14px; border-bottom: 1px solid var(--pr-borde); display: flex; flex-direction: column; gap: 10px; }
.pr-buscar { position: relative; }
.pr-buscar i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #94a3b8; }
.pr-buscar input { width: 100%; height: 38px; border: 1px solid #ced4da; border-radius: .25rem; padding: 0 10px 0 32px; font-size: 14px; }
.pr-segmentos { display: flex; background: #f1f5f9; border-radius: 8px; padding: 3px; }
.pr-segmentos button { flex: 1; border: 0; background: transparent; border-radius: 6px; padding: 6px 4px; font-size: 12.5px; font-weight: 600; color: var(--pr-gris); }
.pr-segmentos button b { display: block; font-size: 16px; }
.pr-segmentos button.activo { background: #fff; color: #1f2937; box-shadow: 0 1px 3px rgba(0,0,0,.12); }
.pr-segmentos button[data-vista="pendientes"] b { color: var(--pr-ambar); }
.pr-segmentos button[data-vista="aldia"] b { color: var(--pr-verde); }
.pr-segmentos button:hover { background: var(--pr-petroleo); color: #fff; }
.pr-segmentos button:hover b { color: #fff; }
.pr-lista { max-height: calc(100vh - 290px); min-height: 200px; overflow-y: auto; }
.pr-item { display: flex; align-items: center; gap: 10px; width: 100%; text-align: left; border: 0; border-bottom: 1px solid #f1f5f9; background: #fff; padding: 10px 14px; }
.pr-item:hover { background: var(--pr-petroleo); color: #fff; }
.pr-item:hover small, .pr-item:hover .pr-item-estado { color: #fff !important; }
.pr-item.activo { background: #e7f1f3; box-shadow: inset 4px 0 0 var(--pr-petroleo); }
.pr-item.activo:hover { color: #1f2937; }
.pr-item.activo:hover small { color: var(--pr-gris) !important; }
.pr-item-datos { flex: 1; min-width: 0; }
.pr-item-datos strong { display: block; font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pr-item-datos small { color: var(--pr-gris); font-size: 11.5px; }
.pr-item-estado { font-size: 12px; font-weight: 700; text-align: right; white-space: nowrap; }
.pr-item-estado small { display: block; font-weight: 500; font-size: 11px; }
.pr-item-estado.debe { color: var(--pr-ambar); }
.pr-item-estado.ok { color: var(--pr-verde); }
.pr-marca { display: inline-block; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 10px; margin-left: 4px; vertical-align: 1px; }
.pr-marca.masiva { background: #e0e7ff; color: #3730a3; }
.pr-marca.abandono { background: #fee2e2; color: #991b1b; }

/* Formulario del estudiante */
.pr-form-panel { padding: 0; }
.pr-form-cabeza { padding: 16px 20px 12px; border-bottom: 1px solid var(--pr-borde); }
.pr-form-nombre { display: flex; align-items: baseline; flex-wrap: wrap; gap: 6px 10px; margin-bottom: 12px; }
.pr-form-nombre h3 { font-size: 18px; font-weight: 700; color: #1f2937; margin: 0; }
.pr-form-nombre span { color: var(--pr-gris); font-size: 13px; }
.pr-resumen { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 24px; }
.pr-resumen-cifra small { display: block; font-size: 11.5px; color: var(--pr-gris); font-weight: 600; }
.pr-resumen-cifra b { font-size: 20px; color: #1f2937; }
.pr-resumen-cifra.debe b { color: var(--pr-ambar); } .pr-resumen-cifra.ok b { color: var(--pr-verde); } .pr-resumen-cifra.pasa b { color: #b91c1c; }
.pr-resumen-cifra input { width: 130px; height: 32px; font-size: 16px; font-weight: 700; border: 1px solid #ced4da; border-radius: .25rem; padding: 0 8px; }
.pr-barra { flex: 1 1 200px; height: 10px; background: #eef2f7; border-radius: 10px; overflow: hidden; }
.pr-barra span { display: block; height: 100%; background: linear-gradient(90deg, #0f6674, #22a39a); border-radius: 10px; transition: width .25s; }
.pr-aviso { display: inline-flex; align-items: center; gap: 6px; background: #fff7ed; color: var(--pr-ambar); border: 1px solid #fed7aa; border-radius: 20px; padding: 3px 10px; font-size: 12px; font-weight: 600; margin-top: 10px; cursor: help; }
.pr-pestanas { display: flex; gap: 4px; padding: 0 20px; border-bottom: 1px solid var(--pr-borde); }
.pr-pestanas button { border: 0; background: transparent; padding: 11px 14px; font-size: 13.5px; font-weight: 600; color: var(--pr-gris); border-bottom: 3px solid transparent; margin-bottom: -1px; position: relative; }
.pr-pestanas button.activo { color: var(--pr-petroleo); border-bottom-color: var(--pr-petroleo); }
.pr-pestanas button:hover { background: var(--pr-petroleo); color: #fff; border-radius: 6px 6px 0 0; }
.pr-pestanas .pr-cuenta { font-size: 11px; background: #eef2f7; color: var(--pr-gris); border-radius: 10px; padding: 1px 7px; margin-left: 4px; }
.pr-pestanas .pr-punto { position: absolute; top: 9px; right: 5px; width: 7px; height: 7px; border-radius: 50%; background: #f59e0b; }
.pr-panel { display: none; padding: 14px 20px 6px; }
.pr-panel.activo { display: block; }
.pr-filas { width: 100%; border-collapse: separate; border-spacing: 0 6px; }
.pr-filas th { font-size: 11.5px; font-weight: 600; color: var(--pr-gris); padding: 0 6px 2px; text-align: left; }
.pr-filas td { padding: 0 6px; vertical-align: middle; }
.pr-filas td.pr-n { width: 34px; text-align: center; font-weight: 700; color: var(--pr-gris); }
.pr-filas .pr-c-monto { width: 130px; } .pr-filas .pr-c-fecha { width: 160px; } .pr-filas .pr-c-foto { width: 190px; } .pr-filas .pr-c-quitar { width: 40px; }
.pr-filas .form-control { height: 36px; font-size: 13.5px; padding: 4px 8px; }
.pr-filas tr.pr-borrada td { opacity: .4; }
.pr-filas tr.pr-borrada .form-control { text-decoration: line-through; }
.pr-orden { display: block; font-size: 10.5px; color: #94a3b8; margin-top: 1px; }
.pr-foto { display: flex; align-items: center; gap: 6px; position: relative; }
.pr-foto img { width: 36px; height: 36px; object-fit: cover; border-radius: 6px; border: 2px solid #86efac; cursor: zoom-in; }
.pr-foto input[type=file] { position: absolute; opacity: 0; width: 1px; height: 1px; }
.pr-foto label { margin: 0; cursor: pointer; width: 36px; height: 36px; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; border: 1px dashed #cbd5e1; color: var(--pr-gris); font-size: 15px; }
.pr-foto label.falta { border-color: #fbbf24; color: var(--pr-ambar); background: #fffbeb; }
.pr-foto label:hover { background: var(--pr-petroleo); border-color: var(--pr-petroleo); color: #fff; }
.pr-foto a.pr-pdf { font-size: 11px; font-weight: 700; color: #b91c1c; }
/* Botón Cámara (captura-foto.js): mismo alto que el de subir archivo, con su texto */
.pr-foto .captura-foto-boton { margin: 0 !important; height: 36px; padding: 0 10px; border-radius: 6px; white-space: nowrap; display: inline-flex; align-items: center; gap: 5px; }
.pr-foto .captura-foto-boton:hover { background: var(--pr-petroleo); border-color: var(--pr-petroleo); color: #fff; }
.pr-icono { border: 0; background: transparent; color: #94a3b8; width: 32px; height: 32px; border-radius: 6px; font-size: 14px; }
.pr-icono:hover { background: #c53030; color: #fff; }
.pr-agregar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 4px 0 8px 40px; }
.pr-btn-agregar { border: 1px dashed #94a3b8; background: #fff; color: var(--pr-petroleo); border-radius: 8px; padding: 7px 14px; font-size: 13px; font-weight: 600; }
.pr-btn-agregar:hover { background: var(--pr-petroleo); border-color: var(--pr-petroleo); color: #fff; }
.pr-llenar { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; color: var(--pr-gris); }
.pr-llenar input { width: 54px; height: 30px; border: 1px solid #ced4da; border-radius: .25rem; text-align: center; font-size: 13px; }
.pr-llenar button { border: 0; background: #eef6f7; color: var(--pr-petroleo); border-radius: 6px; padding: 5px 10px; font-weight: 600; font-size: 12.5px; }
.pr-llenar button:hover { background: var(--pr-petroleo); color: #fff; }
.pr-vacio-tabla { color: #94a3b8; font-size: 13px; padding: 8px 6px; }
.pr-form-pie { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; align-items: center; padding: 12px 20px; border-top: 1px solid var(--pr-borde); background: #f8fafc; border-radius: 0 0 12px 12px; position: sticky; bottom: 0; }
.pr-btn { border: 1px solid #cbd5e1; background: #fff; color: #1f2937; border-radius: 8px; padding: 8px 16px; font-size: 13.5px; font-weight: 600; white-space: nowrap; }
.pr-btn:hover, .pr-btn:focus { background: var(--pr-petroleo); border-color: var(--pr-petroleo); color: #fff; }
.pr-btn.primario { background: var(--pr-primario); border-color: var(--pr-primario); color: #fff; padding: 8px 20px; }
.pr-btn.primario:hover { background: var(--pr-petroleo); border-color: var(--pr-petroleo); }
.pr-btn:disabled { opacity: .55; cursor: not-allowed; }
/* Permiso de Secretaría (solo lo ve el ADM): verde habilitada, rojo bloqueada */
.pr-permiso.habilitada { border-color: #86efac; background: #f0fdf4; color: #15803d; }
.pr-permiso.bloqueada { border-color: #fca5a5; background: #fef2f2; color: #b91c1c; }
.pr-permiso i { margin-right: 4px; }
.pr-error { white-space: pre-line; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 8px; padding: 8px 12px; font-size: 12.5px; margin: 0 20px 10px; }
.pr-vacio { text-align: center; color: var(--pr-gris); padding: 50px 16px; font-size: 14px; }
.pr-vacio i { font-size: 34px; display: block; margin-bottom: 10px; color: #cbd5e1; }
@media (max-width: 991px) {
  .pr-paneles { grid-template-columns: 1fr; }
  .pr-lista-panel { position: static; }
  .pr-lista { max-height: 320px; }
  .pr-filas .pr-c-fecha { width: 140px; }
}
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
              <div class="kt-subheader__toolbar"><div class="kt-subheader__wrapper" style="display:flex;align-items:center;gap:12px;">
<?php if (($_SESSION['Tipo'] ?? '') === 'ADM'): $prSecHabilitada = EnlacesControladores::PagosRapidosSecretaria(); ?>
                <!-- Solo ADM: habilita o bloquea esta página para Secretaría (2026-12-11) -->
                <button type="button" id="pr-permiso-sec" class="pr-btn pr-permiso <?php echo $prSecHabilitada ? 'habilitada' : 'bloqueada'; ?>"
                        data-habilitada="<?php echo $prSecHabilitada ? '1' : '0'; ?>"
                        title="Clic para <?php echo $prSecHabilitada ? 'bloquear' : 'habilitar'; ?> esta página a Secretaría">
                  <i class="fa <?php echo $prSecHabilitada ? 'fa-lock-open' : 'fa-lock'; ?>"></i>
                  <span>Secretaría: <?php echo $prSecHabilitada ? 'habilitada' : 'bloqueada'; ?></span>
                </button>
<?php endif; ?>
                <div id="lafecha" style="font-size:13pt"></div>
              </div></div>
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
                </div>
              </div>

              <div id="prResultado">
                <div class="pr-card pr-vacio"><i class="fa fa-hand-point-up"></i>Elija un programa</div>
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
