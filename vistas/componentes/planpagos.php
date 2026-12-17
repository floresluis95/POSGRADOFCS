<?php
$Validar = new FuncionesControladores();
$Validar->ValidarSessionControlador();
date_default_timezone_set("America/La_Paz");
// Desde otra pantalla se puede abrir con la inscripción ya elegida: planpagos?inscripcion=ID
$ppInscripcionInicial = (int)($_GET['inscripcion'] ?? 0);
?>

<style>
/* =========================================================
   PLAN DE PAGOS (prefijo pp-), solo ADM y SEC.
   Por programa: calendario de pagos de todos sus estudiantes (las cuotas vencen al
   inicio o al final de cada módulo, con fecha límite de un módulo a mano si hace falta,
   o cada N meses un día fijo; sábado o domingo pasa al lunes).
   Por estudiante: excepciones (fecha propia de una cuota, cambiar el N° de cuotas) e
   impresión del plan que se le entrega. Con el calendario definido, las órdenes de cuota
   toman de ahí su fecha límite y sus módulos.
   Datos: ajax/planpagos.ajax.php → modelos/planpagos.modelo.php
   ========================================================= */
.pp {
    --pp-primario: #1e3c72;
    --pp-suave: #eef2f9;
    --pp-texto: #1f2937;
    --pp-texto-2: #64748b;
    --pp-borde: #e3e7ef;
    --pp-verde: #15803d;
    --pp-rojo: #b91c1c;
    --pp-naranja: #d97706;
    max-width: 1180px;
    margin: 0 auto;
    color: var(--pp-texto);
}
.pp-card { background: #fff; border: 1px solid var(--pp-borde); border-radius: 14px; box-shadow: 0 1px 3px rgba(15, 23, 42, .05); margin-bottom: 16px; }
.pp-card-body { padding: 18px 20px; }
.pp-paso { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: var(--pp-texto-2); margin-bottom: 10px; }

/* Pestañas */
.pp-pestanas { display: flex; gap: 6px; margin-bottom: 14px; }
.pp-pestana { border: 1px solid var(--pp-borde); background: #fff; border-radius: 10px; padding: 10px 18px; font-weight: 700; font-size: 14px; color: var(--pp-texto-2); cursor: pointer; }
.pp-pestana.activo { background: var(--pp-primario); border-color: var(--pp-primario); color: #fff; }
.pp-pestana small { display: block; font-weight: 500; font-size: 11.5px; opacity: .85; }
.pp-pestana:focus { outline: none; }
.pp-pestana:focus-visible { outline: 2px solid var(--pp-primario); outline-offset: 2px; }

/* Buscador / selector */
.pp-buscar { position: relative; }
.pp-buscar > i { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--pp-texto-2); font-size: 16px; }
.pp-buscar input { height: 50px; padding-left: 46px; font-size: 15px; border-radius: 12px; border: 1px solid #d8dde8; }
.pp-select { height: 50px; font-size: 14.5px; border-radius: 12px; border: 1px solid #d8dde8; }
.pp-buscar input:focus, .pp-select:focus { border-color: var(--pp-primario); box-shadow: 0 0 0 3px rgba(30, 60, 114, .12); }
.pp-resultados { margin-top: 12px; display: grid; gap: 8px; }
.pp-resultado { display: flex; align-items: center; gap: 12px; width: 100%; text-align: left; background: #fff; border: 1px solid var(--pp-borde);
    border-radius: 10px; padding: 10px 14px; cursor: pointer; }
.pp-resultado.activo { border-color: var(--pp-primario); box-shadow: 0 0 0 2px rgba(30, 60, 114, .15); }
.pp-resultado .pp-nombre { font-weight: 700; font-size: 14px; }
.pp-resultado .pp-sub { font-size: 12.5px; color: var(--pp-texto-2); }
.pp-resultado .pp-etiquetas { margin-left: auto; display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
.pp-etiqueta { display: inline-block; font-size: 11.5px; font-weight: 700; border-radius: 999px; padding: 3px 10px; background: var(--pp-suave); color: var(--pp-primario); white-space: nowrap; }
.pp-etiqueta.ok { background: #dcfce7; color: var(--pp-verde); }
.pp-etiqueta.falta { background: #fef3c7; color: #92400e; }
.pp-etiqueta.excepcion { background: #ffedd5; color: #9a3412; }
.pp-mensaje { color: var(--pp-texto-2); font-size: 13px; padding: 8px 2px; }

/* Cabecera, montos y condiciones */
.pp-cab h3 { font-size: 18px; font-weight: 700; margin: 0; }
.pp-cab p { margin: 2px 0 0; color: var(--pp-texto-2); font-size: 13px; }
.pp-montos { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-top: 16px; }
.pp-monto { background: var(--pp-suave); border-radius: 10px; padding: 10px 14px; }
.pp-monto span { display: block; font-size: 11.5px; color: var(--pp-texto-2); font-weight: 600; text-transform: uppercase; letter-spacing: .3px; }
.pp-monto strong { font-size: 17px; color: var(--pp-primario); }
.pp-condiciones { margin-top: 14px; border: 1px solid var(--pp-borde); border-radius: 10px; padding: 10px 14px; }
.pp-condiciones dl { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 18px; margin: 0; }
.pp-condiciones dt { font-size: 11.5px; color: var(--pp-texto-2); font-weight: 600; text-transform: uppercase; letter-spacing: .3px; }
.pp-condiciones dd { margin: 0 0 4px; font-size: 13.5px; font-weight: 600; }

/* Inicio / final */
.pp-vence { margin-top: 16px; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.pp-vence .pp-paso { margin: 0 6px 0 0; }
.pp-opcion { border: 1px solid #d8dde8; background: #fff; border-radius: 10px; padding: 9px 16px; font-weight: 600; font-size: 13.5px; cursor: pointer; color: var(--pp-texto); }
.pp-opcion.activo { background: var(--pp-primario); border-color: var(--pp-primario); color: #fff; }
.pp-opcion:focus { outline: none; }
.pp-opcion:focus-visible { outline: 2px solid var(--pp-primario); outline-offset: 2px; }
.pp-definido { font-size: 12.5px; color: var(--pp-texto-2); margin-top: 8px; }
.pp-definido.cambio { color: #92400e; font-weight: 600; }
.pp-info { border-radius: 10px; padding: 10px 14px; font-size: 13px; margin-top: 14px; background: var(--pp-suave); color: var(--pp-primario); }
.pp-info a { font-weight: 700; text-decoration: underline; cursor: pointer; }
.pp-aviso { border-radius: 10px; padding: 12px 14px; font-size: 13px; margin-top: 14px; background: #fef3c7; color: #92400e; }

/* Tablas */
.pp-tabla { margin: 14px 0 0; font-size: 13px; }
.pp-tabla th { background: var(--pp-suave); color: var(--pp-primario); font-size: 12px; text-transform: uppercase; letter-spacing: .3px; border: 0; white-space: nowrap; }
.pp-tabla td { vertical-align: middle; border-color: var(--pp-borde); }
.pp-tabla td.pp-cuota { background: #fafbfd; border-left: 2px solid var(--pp-borde); text-align: center; }
.pp-tabla td.pp-cuota strong { font-size: 15px; color: var(--pp-primario); }
.pp-tabla tr.pp-inicio-bloque td { border-top: 2px solid #cfd6e4; }
.pp-tabla .pp-mod-n { color: var(--pp-texto-2); width: 34px; }
.pp-fecha { display: flex; align-items: center; gap: 4px; justify-content: center; }
.pp-fecha input { width: 150px; height: 32px; font-size: 13px; padding: 2px 6px; }
.pp-fecha input.editada { border-color: var(--pp-naranja); background: #fffbeb; font-weight: 700; }
.pp-restaurar { border: 0; background: none; color: var(--pp-naranja); padding: 2px 4px; cursor: pointer; }
.pp-fecha-base { font-size: 11px; color: var(--pp-texto-2); margin-top: 2px; text-align: center; }
.pp-estado { font-size: 11.5px; font-weight: 700; border-radius: 999px; padding: 2px 9px; white-space: nowrap; }
.pp-estado.PAGADA { background: #dcfce7; color: var(--pp-verde); }
.pp-estado.PARCIAL { background: #ecfccb; color: #3f6212; }
.pp-estado.VENCIDA { background: #fee2e2; color: var(--pp-rojo); }
.pp-estado.PENDIENTE { background: #f1f5f9; color: var(--pp-texto-2); }
.pp-acciones { display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px; flex-wrap: wrap; }
.pp-acciones .pp-izq { margin-right: auto; }
.pp-btn-fila { font-size: 12.5px; padding: 4px 10px; }
.pp-historial { margin-top: 14px; font-size: 12.5px; color: var(--pp-texto-2); }
.pp-historial li { margin-bottom: 3px; }
.pp-sim { border-radius: 10px; padding: 10px 14px; font-size: 13px; background: var(--pp-suave); margin-top: 10px; }
.pp-sim.error { background: #fee2e2; color: var(--pp-rojo); }
/* Cuotas nuevas del cambio de plan: monto y fecha límite editables (2026-12-17) */
.pp-nuevas { width: 100%; margin-top: 10px; font-size: 13px; border-collapse: collapse; }
.pp-nuevas th { font-size: 11.5px; color: #64748b; font-weight: 600; text-align: left; padding: 4px 6px; border-bottom: 1px solid #e2e8f0; }
.pp-nuevas td { padding: 4px 6px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
.pp-nuevas input { height: 32px; font-size: 13px; padding: 2px 8px; }
.pp-nuevas .pp-nueva-monto { text-align: right; max-width: 130px; }
.pp-nuevas tr.pp-nueva-ultima td { font-weight: 600; }
.pp-nuevas tfoot td { font-weight: 700; border-bottom: 0; }
.pp-nuevas .error { color: var(--pp-rojo); }
.pp-nuevas-wrap { max-height: 300px; overflow-y: auto; }
/* Filtros Sede / Grado / Programa (mismo formato que Matriculados) */
.pp-filtros { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 16px; }
.pp-filtro { min-width: 0; }
.pp-filtro-sede { flex: 0 0 180px; }
.pp-filtro-grado { flex: 0 0 190px; }
.pp-filtro-programa { flex: 1 1 320px; }
.pp-label { display: block; font-size: 12px; font-weight: 600; color: var(--pp-texto); margin-bottom: 6px; }
.pp-label i { color: var(--pp-primario); width: 14px; }
.pp .select2-container { width: 100% !important; display: block !important; }
.pp .select2-container--default .select2-selection--single { height: 38px !important; border: 1px solid #ced4da !important; border-radius: .25rem !important;
    padding: 0 !important; display: flex !important; align-items: center !important; background-color: #fff !important; }
.pp .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; padding: 0 28px 0 12px !important;
    color: #495057 !important; font-size: 14px !important; display: block !important; }
.pp .select2-container--default .select2-selection--single .select2-selection__arrow { top: 50% !important; transform: translateY(-50%) !important; height: auto !important; right: 5px !important; }
.select2-dropdown { border: 1px solid #ced4da !important; border-radius: .25rem !important; box-shadow: 0 4px 8px rgba(0,0,0,.15) !important; }
.select2-container--default .select2-results__option--highlighted[aria-selected] { background-color: #1e3c72 !important; color: #fff !important; }
.pp-opcion-sub { display: block; font-size: 11px; color: #94a3b8; }
.pp-opcion-sub .pp-con-cal { color: #15803d; font-weight: 600; }
.select2-results__option--highlighted .pp-opcion-sub, .select2-results__option--highlighted .pp-opcion-sub .pp-con-cal { color: inherit; opacity: .85; }

/* Pago periódico: cada N meses, un día fijo */
.pp-cuotas-programa { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 12px; margin: 6px 0 14px; }
.pp-cuotas-programa input { width: 110px; font-weight: 700; font-size: 1.05rem; text-align: center; }
.pp-cuotas-programa .pp-cuotas-texto { font-weight: 600; color: #2f3e4d; }
.pp-cuotas-programa small { flex-basis: 100%; color: #6c757d; }
.pp-periodo { margin-top: 12px; border: 1px solid var(--pp-borde); border-radius: 10px; padding: 12px 14px; background: #fafbfd;
    display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 16px; }
.pp-periodo .form-control { height: 38px; font-size: 14px; }
.pp-periodo-cada { flex: 0 0 170px; }
.pp-periodo-dia { flex: 0 0 110px; }
.pp-periodo-desde { flex: 0 0 190px; }
.pp-periodo-nota { flex: 1 1 220px; font-size: 12.5px; color: var(--pp-texto-2); padding-bottom: 8px; }
.pp-fechas-periodo { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; margin-top: 10px; }
.pp-fp { border: 1px solid var(--pp-borde); border-radius: 10px; padding: 8px 12px; background: #fff; }
.pp-fp span { display: block; font-size: 11.5px; color: var(--pp-texto-2); font-weight: 600; text-transform: uppercase; letter-spacing: .3px; }
.pp-fp strong { font-size: 14.5px; color: var(--pp-primario); }
.pp-fp small { display: block; font-size: 11px; color: var(--pp-naranja); }
.pp-fp.pasada strong { color: var(--pp-texto-2); }
@media (max-width: 575px) { .pp-filtro-sede, .pp-filtro-grado, .pp-filtro-programa, .pp-periodo > div { flex-basis: 100% !important; } }
/* Pasos guiados: número en círculo y la pregunta */
.pp-pregunta { display: flex; align-items: center; gap: 10px; font-size: 15.5px; font-weight: 700; color: var(--pp-texto); margin: 4px 0 12px; }
.pp-pregunta small { font-size: 12.5px; font-weight: 500; color: var(--pp-texto-2); }
.pp-num { flex: 0 0 28px; width: 28px; height: 28px; border-radius: 50%; background: var(--pp-primario); color: #fff; font-size: 14px;
    display: inline-flex; align-items: center; justify-content: center; }
.pp-separador { border-top: 1px dashed var(--pp-borde); margin: 20px 0 16px; }
.pp-cab-fila { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
.pp-chip { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 700; border-radius: 999px; padding: 6px 12px; white-space: nowrap; }
.pp-chip.ok { background: #dcfce7; color: var(--pp-verde); }
.pp-chip.cambio { background: #ffedd5; color: #9a3412; }
.pp-chip.nada { background: #f1f5f9; color: var(--pp-texto-2); }

/* Opciones de vencimiento como tarjetas, con un ejemplo con las fechas del programa */
.pp-opciones { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
.pp-opcion-card { position: relative; text-align: left; border: 2px solid var(--pp-borde); background: #fff; border-radius: 12px; padding: 12px 14px 12px 50px;
    cursor: pointer; color: var(--pp-texto); transition: border-color .15s, box-shadow .15s; }
.pp-opcion-card > i { position: absolute; left: 16px; top: 14px; font-size: 20px; color: var(--pp-primario); }
.pp-opcion-card strong { display: block; font-size: 14px; }
.pp-opcion-card small { display: block; font-size: 12px; color: var(--pp-texto-2); margin-top: 3px; line-height: 1.35; }
.pp-opcion-card:hover { border-color: #0f6674; }
.pp-opcion-card.activo { border-color: var(--pp-primario); background: var(--pp-suave); box-shadow: 0 0 0 3px rgba(30, 60, 114, .12); }
.pp-opcion-card.activo::after { content: '\f058'; font-family: 'Font Awesome 5 Free'; font-weight: 900; position: absolute; right: 12px; top: 10px; color: var(--pp-primario); }
.pp-opcion-card:focus { outline: none; }
.pp-opcion-card:focus-visible { outline: 2px solid var(--pp-primario); outline-offset: 2px; }

/* Barra para guardar: siempre a la vista mientras se revisa la tabla */
.pp-barra { position: sticky; bottom: 0; z-index: 5; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
    margin: 16px -20px -18px; padding: 12px 20px; background: #fff; border-top: 1px solid var(--pp-borde); border-radius: 0 0 14px 14px;
    box-shadow: 0 -4px 10px rgba(15, 23, 42, .05); }
.pp-barra .pp-definido { margin: 0 auto 0 0; }
.pp-barra.cambio { background: #fffbeb; }

/* Imprimir y lista de estudiantes */
.pp-imprimir { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.pp-imprimir .pp-pregunta { margin: 0 auto 0 0; }
.pp-filtro-lista { max-width: 320px; margin-top: 14px; }
.pp-filtro-lista input { height: 38px; font-size: 13.5px; }
@media (max-width: 768px) { .pp-opciones { grid-template-columns: 1fr; } }
@media (max-width: 768px) { .pp-montos { grid-template-columns: repeat(2, 1fr); } .pp-condiciones dl { grid-template-columns: 1fr 1fr; } }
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
                <h2>PLAN DE PAGOS</h2>
                <span class="kt-subheader__separator kt-hidden"></span>
                <div class="kt-subheader__breadcrumbs">
                  <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
                  <span class="kt-subheader__breadcrumbs-separator"></span>
                  <h4>CALENDARIO DE PAGOS DEL PROGRAMA Y DE CADA ESTUDIANTE</h4>
                </div>
              </div>
              <div class="kt-subheader__toolbar"><div class="kt-subheader__wrapper"><div id="lafecha" style="font-size:13pt"></div></div></div>
            </div>
          </div>

          <div class="kt-container kt-grid__item kt-grid__item--fluid">
            <div class="pp">

              <div class="pp-pestanas" role="tablist">
                <button type="button" class="pp-pestana activo" data-pestana="programa" role="tab" aria-selected="true">
                  <i class="fas fa-calendar-alt"></i> Por programa<small>Mismas fechas para todos los estudiantes</small>
                </button>
                <button type="button" class="pp-pestana" data-pestana="estudiante" role="tab" aria-selected="false">
                  <i class="fas fa-user-graduate"></i> Por estudiante<small>Excepciones e impresión del plan</small>
                </button>
              </div>

              <!-- ============ POR PROGRAMA ============ -->
              <div id="ppPanelPrograma">
                <div class="pp-card">
                  <div class="pp-card-body">
                    <div class="pp-pregunta"><span class="pp-num">1</span> ¿Qué programa? <small>Solo programas activos. Puede filtrar por sede y grado, o escribir parte del nombre o del código</small></div>
                    <div class="pp-filtros">
                      <div class="pp-filtro pp-filtro-sede">
                        <label class="pp-label" for="ppSelSede"><i class="fa fa-map-marker-alt"></i> Sede</label>
                        <select class="form-control" id="ppSelSede" style="width:100%;"><option value="">Todas las sedes...</option></select>
                      </div>
                      <div class="pp-filtro pp-filtro-grado">
                        <label class="pp-label" for="ppSelGrado"><i class="fa fa-graduation-cap"></i> Grado académico</label>
                        <select class="form-control" id="ppSelGrado" style="width:100%;"><option value="">Todos los grados...</option></select>
                      </div>
                      <div class="pp-filtro pp-filtro-programa">
                        <label class="pp-label" for="ppSelPrograma"><i class="fa fa-university"></i> Programa</label>
                        <select class="form-control" id="ppSelPrograma" style="width:100%;"><option value="">Cargando programas…</option></select>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="pp-card" id="ppProgDetalle" style="display:none;">
                  <div class="pp-card-body">
                    <div class="pp-cab-fila">
                      <div class="pp-cab"><h3 id="ppProgNombre"></h3><p id="ppProgSub"></p></div>
                      <span class="pp-chip nada" id="ppProgEstado"></span>
                    </div>

                    <!-- N° de cuotas del programa: Pre-Registro lo toma de aquí (la cuota = total ÷ N° de cuotas) -->
                    <div class="pp-pregunta"><span class="pp-num"><i class="fas fa-list-ol"></i></span> ¿En cuántas cuotas se paga el programa?</div>
                    <div class="pp-cuotas-programa">
                      <input type="number" class="form-control" id="ppNumeroCuotas" min="1" max="60" step="1" inputmode="numeric" aria-label="N° de cuotas del programa">
                      <span class="pp-cuotas-texto">cuotas</span>
                      <small id="ppNumeroCuotasAyuda"></small>
                    </div>

                    <div class="pp-pregunta"><span class="pp-num">2</span> ¿Cuándo vencen las cuotas?</div>
                    <div class="pp-opciones" role="radiogroup" aria-label="Cuándo vencen las cuotas del programa">
                      <button type="button" class="pp-opcion-card pp-prog-opcion" data-vence="inicio" role="radio" aria-checked="false">
                        <i class="far fa-calendar-plus"></i><strong>Al empezar cada módulo</strong><small class="pp-ej" data-ej="inicio">Paga el primer día del módulo</small>
                      </button>
                      <button type="button" class="pp-opcion-card pp-prog-opcion" data-vence="final" role="radio" aria-checked="false">
                        <i class="far fa-calendar-check"></i><strong>Al terminar cada módulo</strong><small class="pp-ej" data-ej="final">Paga el último día del módulo</small>
                      </button>
                      <button type="button" class="pp-opcion-card pp-prog-opcion" data-vence="periodico" role="radio" aria-checked="false">
                        <i class="fas fa-redo-alt"></i><strong>Un día fijo cada mes</strong><small class="pp-ej" data-ej="periodico">Ej.: el 10 de cada mes (o cada 2, 3… meses)</small>
                      </button>
                    </div>
                    <div class="pp-periodo" id="ppPeriodo" style="display:none;">
                      <div class="pp-periodo-cada">
                        <label class="pp-label" for="ppPagoCada"><i class="fas fa-redo-alt"></i> Se paga</label>
                        <select class="form-control" id="ppPagoCada">
                          <option value="1">Cada mes</option>
                          <option value="2">Cada 2 meses</option>
                          <option value="3">Cada 3 meses</option>
                          <option value="4">Cada 4 meses</option>
                          <option value="6">Cada 6 meses</option>
                        </select>
                      </div>
                      <div class="pp-periodo-dia">
                        <label class="pp-label" for="ppPagoDia"><i class="far fa-calendar"></i> El día</label>
                        <input type="number" class="form-control" id="ppPagoDia" min="1" max="31" step="1">
                      </div>
                      <div class="pp-periodo-desde">
                        <label class="pp-label" for="ppPagoDesde"><i class="far fa-calendar-alt"></i> Primer pago (mes)</label>
                        <input type="month" class="form-control" id="ppPagoDesde">
                      </div>
                      <div class="pp-periodo-nota"><i class="fas fa-info-circle"></i> Si la fecha cae sábado o domingo, la cuota vence el lunes siguiente.
                        Día 29, 30 o 31 en un mes más corto: su último día.</div>
                    </div>
                    <div id="ppProgAviso"></div>

                    <div class="pp-separador"></div>
                    <div class="pp-pregunta"><span class="pp-num">3</span> Revise las fechas <small id="ppProgExplica"></small></div>
                    <div id="ppFechasPeriodo"></div>
                    <div class="table-responsive">
                      <table class="table pp-tabla">
                        <thead>
                          <tr><th>N°</th><th>Módulo</th><th>Denominación</th><th>Inicio</th><th>Conclusión</th><th class="text-center pp-col-limite">Fecha límite de pago</th></tr>
                        </thead>
                        <tbody id="ppProgModulos"></tbody>
                      </table>
                    </div>

                    <div class="pp-barra" id="ppProgBarra">
                      <span class="pp-definido" id="ppProgDefinido"></span>
                      <button type="button" class="btn btn-outline-secondary" id="ppProgRestablecer" style="display:none;"><i class="fas fa-undo"></i> Volver a las fechas de los módulos</button>
                      <button type="button" class="btn btn-primary" id="ppProgGuardar"><i class="fas fa-save"></i> Guardar calendario</button>
                    </div>
                  </div>
                </div>

                <div class="pp-card" id="ppProgEstudiantes" style="display:none;">
                  <div class="pp-card-body">
                    <div class="pp-imprimir">
                      <div class="pp-pregunta"><span class="pp-num">4</span> Imprima los planes <small>se abren en otra pestaña</small></div>
                      <button type="button" class="btn btn-outline-primary" id="ppProgGeneral"><i class="fas fa-file-pdf"></i> Plan general del programa</button>
                      <button type="button" class="btn btn-primary" id="ppProgTodos"><i class="fas fa-print"></i> Planes de todos los estudiantes</button>
                    </div>
                    <div class="pp-filtro-lista">
                      <input type="search" class="form-control" id="ppProgFiltro" placeholder="Buscar en la lista: nombre o C.I." aria-label="Buscar estudiante en la lista">
                    </div>
                    <div class="table-responsive">
                      <table class="table pp-tabla">
                        <thead><tr><th>N°</th><th>Estudiante</th><th>C.I.</th><th>Plan</th><th>Excepciones</th><th class="text-right">Acciones</th></tr></thead>
                        <tbody id="ppProgListaEst"></tbody>
                      </table>
                    </div>
                  </div>
                </div>
              </div>

              <!-- ============ POR ESTUDIANTE ============ -->
              <div id="ppPanelEstudiante" style="display:none;">
                <div class="pp-card">
                  <div class="pp-card-body">
                    <div class="pp-pregunta"><span class="pp-num">1</span> ¿Qué estudiante? <small>Para ampliar el plazo de una cuota o cambiar su N° de cuotas</small></div>
                    <div class="pp-buscar">
                      <i class="fas fa-search" aria-hidden="true"></i>
                      <input type="search" class="form-control" id="ppBuscar" maxlength="80" autocomplete="off"
                             placeholder="Buscar por C.I. o por nombre y apellido" aria-label="Buscar estudiante">
                    </div>
                    <div class="pp-resultados" id="ppResultados">
                      <div class="pp-mensaje">Escriba al menos 2 letras o números del C.I. Solo salen las inscripciones vigentes.</div>
                    </div>
                  </div>
                </div>

                <div class="pp-card" id="ppDetalle" style="display:none;">
                  <div class="pp-card-body">
                    <div class="pp-pregunta"><span class="pp-num">2</span> Plan de pagos del estudiante</div>
                    <div class="pp-cab"><h3 id="ppEstudiante"></h3><p id="ppPrograma"></p></div>
                    <div class="pp-montos">
                      <div class="pp-monto"><span>Modalidad</span><strong id="ppModalidad">-</strong></div>
                      <div class="pp-monto"><span>Total a pagar</span><strong id="ppCosto">-</strong></div>
                      <div class="pp-monto"><span>Pagado</span><strong id="ppPagado">-</strong></div>
                      <div class="pp-monto"><span>Saldo</span><strong id="ppSaldo">-</strong></div>
                    </div>
                    <div class="pp-condiciones" id="ppCondiciones">
                      <div class="pp-paso" style="margin-bottom:8px;">Condiciones del pre-registro</div>
                      <dl id="ppCondicionesLista"></dl>
                    </div>
                    <div id="ppCalInfo"></div>
                    <div id="ppAviso"></div>

                    <div class="table-responsive">
                      <table class="table pp-tabla">
                        <thead>
                          <tr><th>N°</th><th>Módulo</th><th>Denominación</th>
                              <th class="text-center">Cuota</th><th class="text-center">Fecha límite</th><th class="text-right">Monto (Bs.)</th><th class="text-center">Estado</th></tr>
                        </thead>
                        <tbody id="ppCuotas"></tbody>
                      </table>
                    </div>
                    <div class="pp-definido" id="ppDefinido"></div>
                    <ul class="pp-historial" id="ppHistorial"></ul>

                    <div class="pp-acciones">
                      <button type="button" class="btn btn-outline-primary pp-izq" id="ppCambiarCuotas"><i class="fas fa-random"></i> Cambiar N° o monto de cuotas</button>
<?php if (($_SESSION['Tipo'] ?? '') === 'ADM'): ?>
                      <!-- Solo ADM: total a pagar propio de este estudiante (pagó con un costo distinto, 2026-12-17) -->
                      <button type="button" class="btn btn-outline-primary" id="ppCambiarTotal"><i class="fas fa-coins"></i> Cambiar total a pagar</button>
<?php endif; ?>
                      <button type="button" class="btn btn-outline-secondary" id="ppRestablecer" style="display:none;"><i class="fas fa-undo"></i> Quitar plazos ampliados</button>
                      <button type="button" class="btn btn-primary" id="ppGuardar"><i class="fas fa-print"></i> Imprimir plan</button>
                    </div>
                  </div>
                </div>
              </div>

            </div>
          </div>

          <?php $Footer = new FuncionesControladores(); $Footer->FooterResumidoControlador(); ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Cambiar el N° de cuotas de un estudiante (excepción) -->
<div class="modal fade" id="ppModalCuotas" tabindex="-1" role="dialog" aria-labelledby="ppModalCuotasTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="ppModalCuotasTitulo">Cambiar N° o monto de cuotas</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="mb-2" id="ppCuotasActual"></p>
        <!-- Dos formas: elegir cuántas cuotas (el monto sale solo) o el monto de cada cuota
             (el N° sale solo y lo que sobra se suma a la última) -->
        <div class="pp-modo-cuotas mb-2" role="radiogroup" aria-label="Cómo cambiar el plan">
          <label class="mr-3"><input type="radio" name="ppModoCuotas" value="numero" checked> Por N° de cuotas</label>
          <label><input type="radio" name="ppModoCuotas" value="monto"> Por monto de cada cuota</label>
        </div>
        <div class="form-group mb-2" id="ppGrupoN">
          <label for="ppNuevoN">Nuevo N° de cuotas (en total)</label>
          <input type="number" class="form-control" id="ppNuevoN" min="1" max="60" step="1">
        </div>
        <div class="form-group mb-2" id="ppGrupoMonto" style="display:none;">
          <label for="ppNuevoMonto">Monto de cada cuota desde ahora (Bs.)</label>
          <input type="number" class="form-control" id="ppNuevoMonto" min="1" step="0.01" placeholder="Ej.: 2700">
          <small class="form-text text-muted">Se calcula cuántas cuotas faltan con lo que ya pagó; si no sale exacto, lo que sobra se suma a la última cuota.</small>
        </div>
        <div id="ppSimulacion"></div>
        <div class="form-group mt-3 mb-0">
          <label for="ppMotivo">Motivo</label>
          <textarea class="form-control" id="ppMotivo" rows="2" maxlength="255" placeholder="Ej.: el estudiante solicitó pagar en menos cuotas"></textarea>
        </div>
        <small class="form-text text-muted">Las cuotas ya pagadas quedan como están; lo que falta pagar se reparte en partes iguales en las cuotas nuevas y luego puede cambiar el monto y la fecha límite de cada una (la última lleva lo que falta; la fecha solo se amplía). No cambia el total del programa.</small>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-primary" id="ppConfirmarCuotas" disabled><i class="fas fa-check"></i> Cambiar cuotas</button>
      </div>
    </div>
  </div>
</div>

<?php if (($_SESSION['Tipo'] ?? '') === 'ADM'): ?>
<!-- Cambiar el total a pagar de un estudiante (solo ADM, 2026-12-17) -->
<div class="modal fade" id="ppModalTotal" tabindex="-1" role="dialog" aria-labelledby="ppModalTotalTitulo" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="ppModalTotalTitulo">Cambiar total a pagar</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="mb-2" id="ppTotalActual"></p>
        <div class="form-group mb-2">
          <label for="ppNuevoTotal">Nuevo total a pagar del programa (Bs.)</label>
          <input type="number" class="form-control" id="ppNuevoTotal" min="1" step="0.01" placeholder="Ej.: 34000">
        </div>
        <div id="ppTotalSim"></div>
        <div class="form-group mt-3 mb-0">
          <label for="ppMotivoTotal">Motivo</label>
          <textarea class="form-control" id="ppMotivoTotal" rows="2" maxlength="200" placeholder="Ej.: pagó con el costo sin descuento, antes del sistema"></textarea>
        </div>
        <small class="form-text text-muted">Solo cambia a este estudiante: el costo del programa y los demás estudiantes quedan igual. Las cuotas siguen como están; la diferencia se ajusta en la última.</small>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
        <button type="button" class="btn btn-primary" id="ppConfirmarTotal" disabled><i class="fas fa-check"></i> Cambiar total</button>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
// jQuery y SweetAlert los carga la plantilla después de esta vista: se espera a que esté todo
document.addEventListener('DOMContentLoaded', function () {
    var $ = window.jQuery;
    var URL_AJAX = 'ajax/planpagos.ajax.php';
    var URL_DOC = 'vistas/componentes/plan-pagos-estudiante.php?idinscripcion=';
    var URL_DOC_PROGRAMA = 'vistas/componentes/plan-pagos-estudiante.php?programa=';
    var ESTADOS = { PAGADA: 'Pagada', PARCIAL: 'Pagada en parte', PENDIENTE: 'Por vencer', PARCIAL_VENCIDA: 'Vencida', PENDIENTE_VENCIDA: 'Vencida' };

    function esc(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }
    function bs(m) { return 'Bs. ' + (parseFloat(m) || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function num(m) { return (parseFloat(m) || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function fecha(v) { var p = String(v || '').slice(0, 10).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : ''; }
    function alerta(titulo, texto, tipo) { Swal.fire(titulo, texto, tipo || 'error'); }
    function aviso(t) { return '<div class="pp-aviso"><i class="fas fa-exclamation-triangle"></i> ' + esc(t) + '</div>'; }
    function mismasFechas(a, b) {
        var ka = Object.keys(a), kb = Object.keys(b || {});
        return ka.length === kb.length && ka.every(function (k) { return b[k] === a[k]; });
    }
    function inputFecha(clase, clave, valor, editada, deshabilitado, etiqueta, minimo) {
        return '<div class="pp-fecha"><input type="date" class="form-control ' + clase + (editada ? ' editada' : '') + '" data-clave="' + clave + '"'
            + (minimo ? ' min="' + esc(minimo) + '"' : '')
            + ' value="' + esc(valor || '') + '" aria-label="' + esc(etiqueta) + '"' + (deshabilitado ? ' disabled' : '') + '>'
            + (editada ? '<button type="button" class="pp-restaurar ' + clase + '-restaurar" data-clave="' + clave + '" title="Volver a la fecha original" aria-label="Volver a la fecha original"><i class="fas fa-undo"></i></button>' : '')
            + '</div>';
    }

    // ---------- Pestañas ----------
    function pestana(cual) {
        $('.pp-pestana').removeClass('activo').attr('aria-selected', 'false').filter('[data-pestana="' + cual + '"]').addClass('activo').attr('aria-selected', 'true');
        $('#ppPanelPrograma').toggle(cual === 'programa');
        $('#ppPanelEstudiante').toggle(cual === 'estudiante');
    }
    $('.pp-pestana').on('click', function () { pestana($(this).data('pestana')); });

    // =====================================================================
    // POR PROGRAMA
    // =====================================================================
    var prog = null;          // calendario cargado
    var progVence = null;     // inicio | final | periodico marcado en pantalla
    var progFechas = {};      // {Idmodulo: fecha} fijadas a mano en pantalla
    var progPeriodo = null;   // {cada, dia, desde: 'AAAA-MM'} del pago periódico en pantalla
    var DIAS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    function diaSemana(v) { var p = String(v || '').split('-'); return p.length === 3 ? DIAS[new Date(+p[0], +p[1] - 1, +p[2]).getDay()] : ''; }

    // ---------- Sede, grado y programa (Select2, como en Matriculados) ----------
    var idiomaSelect2 = { noResults: function () { return 'No se encontraron resultados'; }, searching: function () { return 'Buscando...'; } };
    $('#ppSelSede, #ppSelGrado').select2({ width: '100%', language: idiomaSelect2 });
    $('#ppSelPrograma').select2({
        width: '100%',
        language: idiomaSelect2,
        // En la lista: nombre · versión y, pequeño, código, sede y si ya tiene calendario
        templateResult: function (o) {
            if (!o.element || !o.element.value) return o.text;
            var $o = $(o.element);
            var cal = $o.attr('data-calendario');
            return $('<span>').text(o.text).append($('<small class="pp-opcion-sub">')
                .text([$o.attr('data-codigo'), $o.attr('data-sede'), $o.attr('data-estudiantes') + ' estudiante(s)'].filter(Boolean).join(' · ') + ' · ')
                .append($('<span>').addClass(cal ? 'pp-con-cal' : '').text(cal ? 'Calendario: ' + cal : 'Sin calendario')));
        },
        matcher: function (params, data) {
            var buscado = $.trim(params.term || '').toUpperCase();
            if (!buscado) return data;
            var $o = $(data.element || []);
            return (data.text + ' ' + ($o.attr('data-codigo') || '') + ' ' + ($o.attr('data-sede') || '')).toUpperCase().indexOf(buscado) !== -1 ? data : null;
        }
    });
    var listaProgramas = [];
    function textoCalendario(p) {
        if (p.VencimientoCuota === 'INICIO') return 'al inicio de cada módulo';
        if (p.VencimientoCuota === 'FINAL') return 'al final de cada módulo';
        if (p.VencimientoCuota === 'PERIODICO') return (parseInt(p.PagoCadaMeses, 10) > 1 ? 'cada ' + p.PagoCadaMeses + ' meses' : 'cada mes') + ', día ' + p.PagoDia;
        return '';
    }
    function opcionesSelect($sel, valores, vacio) {
        var elegido = $sel.val();
        $sel.empty().append($('<option value="">').text(vacio));
        valores.forEach(function (v) { $('<option>').val(v).text(v).appendTo($sel); });
        $sel.val(valores.indexOf(elegido) >= 0 ? elegido : '').trigger('change.select2');
    }
    // La lista de programas muestra solo los de la sede y el grado elegidos
    function pintarProgramas() {
        var sede = $('#ppSelSede').val() || '', grado = $('#ppSelGrado').val() || '';
        var $s = $('#ppSelPrograma'), elegido = $s.val();
        $s.empty().append('<option value="">Elija un programa…</option>');
        listaProgramas.filter(function (p) {
            return (!sede || (p.Sede || '') === sede) && (!grado || (p.GradoAcademico || '') === grado);
        }).forEach(function (p) {
            $('<option>').val(p.ProgramaID).text(etiquetaPrograma($.extend({ Estado: 1 }, p), listaProgramas)) // solo salen programas activos
                .attr({ 'data-codigo': p.Codigo || '', 'data-sede': p.Sede || '', 'data-estudiantes': p.Estudiantes, 'data-calendario': textoCalendario(p) })
                .appendTo($s);
        });
        $s.val($s.find('option[value="' + elegido + '"]').length ? elegido : '').trigger('change.select2');
    }
    function cargarProgramas(seleccionar) {
        $.post(URL_AJAX, { accion: 'programas' }, null, 'json').done(function (r) {
            if (!r.success) return;
            listaProgramas = r.programas;
            var unicos = function (campo) {
                return listaProgramas.map(function (p) { return $.trim(p[campo] || ''); })
                    .filter(function (v, i, a) { return v && a.indexOf(v) === i; }).sort();
            };
            opcionesSelect($('#ppSelSede'), unicos('Sede'), 'Todas las sedes...');
            opcionesSelect($('#ppSelGrado'), unicos('GradoAcademico'), 'Todos los grados...');
            pintarProgramas();
            if (seleccionar) elegirPrograma(seleccionar, false);
        });
    }
    // Deja elegido un programa (si no está en la lista por la sede o el grado, se limpian esos filtros)
    function elegirPrograma(programaID, cargar) {
        var $s = $('#ppSelPrograma');
        if (!$s.find('option[value="' + programaID + '"]').length) {
            $('#ppSelSede, #ppSelGrado').val('').trigger('change.select2');
            pintarProgramas();
        }
        // La lista solo tiene programas activos
        if (!$s.find('option[value="' + programaID + '"]').length) {
            alerta('Programa inactivo', 'Este programa está inactivo: solo los programas activos tienen calendario de pagos.', 'info');
            return;
        }
        $s.val(String(programaID)).trigger('change.select2');
        if (cargar) { progFechas = {}; progPeriodo = null; cargarPrograma(programaID, null, false); }
    }
    $('#ppSelSede, #ppSelGrado').on('change', function () {
        var antes = $('#ppSelPrograma').val();
        pintarProgramas();
        if (antes && !$('#ppSelPrograma').val()) { $('#ppProgDetalle, #ppProgEstudiantes').hide(); prog = null; }
    });

    $('#ppSelPrograma').on('change', function () {
        progFechas = {};
        progPeriodo = null;
        if (!$(this).val()) { $('#ppProgDetalle, #ppProgEstudiantes').hide(); prog = null; return; }
        cargarPrograma($(this).val(), null, false);
    });

    function cargarPrograma(programaID, vence, conFechas) {
        var datos = { accion: 'calendarioPrograma', programaID: programaID };
        if (vence) datos.vence = vence;
        if (progPeriodo) { datos.pagoCada = progPeriodo.cada; datos.pagoDia = progPeriodo.dia; datos.pagoDesde = progPeriodo.desde; }
        if (conFechas) {
            datos.conFechas = 1;
            $.each(progFechas, function (k, f) { datos['fechas[' + k + ']'] = f; });
        }
        $.post(URL_AJAX, datos, null, 'json').done(function (r) {
            if (!r.success) { alerta('Plan de pagos', r.mensaje); return; }
            // Otro programa: el N° de cuotas vuelve al guardado
            if (!prog || +prog.programa.ProgramaID !== +r.programa.ProgramaID) $('#ppNumeroCuotas').data('escrito', false);
            prog = r;
            progVence = r.vence;
            progPeriodo = { cada: r.periodo.cada, dia: r.periodo.dia, desde: String(r.periodo.desde).slice(0, 7) };
            // Lo que devuelve el servidor manda (descarta fechas iguales a la del módulo)
            progFechas = {};
            r.modulos.forEach(function (m) { if (m.Editada && m.FechaLimite) progFechas[m.Idmodulo] = m.FechaLimite; });
            // Cargado sin cambios en pantalla = lo guardado (para saber si hay cambios)
            if (!conFechas) fechasGuardadasProg = $.extend({}, progFechas);
            pintarPrograma();
            $('#ppProgDetalle, #ppProgEstudiantes').show();
        }).fail(function () { alerta('Plan de pagos', 'No se pudo cargar el calendario. Intente de nuevo.'); });
    }

    var fechasGuardadasProg = {};   // fechas fijadas a mano que están guardadas
    // N° de cuotas escrito en pantalla frente al guardado
    function numeroCuotasPantalla() { return String($('#ppNumeroCuotas').val() || '').trim(); }
    function cambioNumeroCuotas() {
        return prog.numeroCuotasMigracion && (!prog.programa.NumeroCuotasDefinido || numeroCuotasPantalla() !== String(prog.programa.NumeroCuotas));
    }
    function cambiosPrograma() {
        if (cambioNumeroCuotas()) return true;
        if (!prog.venceGuardado || prog.venceGuardado !== progVence) return true;
        if (progVence === 'periodico') {
            var g = prog.periodoGuardado;
            return !g || +g.cada !== +progPeriodo.cada || +g.dia !== +progPeriodo.dia || String(g.desde).slice(0, 7) !== progPeriodo.desde;
        }
        return !mismasFechas(progFechas, fechasGuardadasProg);
    }
    function textoGuardado() {
        if (prog.venceGuardado === 'periodico' && prog.periodoGuardado) {
            var g = prog.periodoGuardado;
            return (+g.cada > 1 ? 'cada ' + g.cada + ' meses' : 'cada mes') + ', el día ' + g.dia;
        }
        return 'al ' + prog.venceGuardado + ' de cada módulo';
    }

    function pintarPrograma() {
        var p = prog.programa;
        $('#ppProgNombre').text(p.NombrePrograma + ' · ' + (p.Version || 'V-1'));
        $('#ppProgSub').text((p.GradoAcademico || '') + ' · ' + (p.Sede || '') + (p.Codigo ? ' (' + p.Codigo + ')' : '') + ' · Inicio ' + (fecha(p.FechaInicio) || '-'));
        $('.pp-prog-opcion').removeClass('activo').attr('aria-checked', 'false')
            .filter('[data-vence="' + progVence + '"]').addClass('activo').attr('aria-checked', 'true');
        // Ejemplo de cada opción con las fechas de este programa
        var m0 = prog.modulos[0];
        if (m0) {
            var nombreM0 = m0.CodigoModulo || 'el módulo 1';
            $('.pp-ej[data-ej="inicio"]').text(m0.FechaInicio ? 'Ej.: ' + nombreM0 + ' empieza el ' + fecha(m0.FechaInicio) + ' → la cuota 1 vence ese día' : 'Paga el primer día del módulo');
            $('.pp-ej[data-ej="final"]').text(m0.FechaFinal ? 'Ej.: ' + nombreM0 + ' termina el ' + fecha(m0.FechaFinal) + ' → la cuota 1 vence ese día' : 'Paga el último día del módulo');
        }
        $('.pp-ej[data-ej="periodico"]').text(progVence === 'periodico' && progPeriodo
            ? 'Elegido: ' + (+progPeriodo.cada > 1 ? 'cada ' + progPeriodo.cada + ' meses' : 'cada mes') + ', el día ' + progPeriodo.dia
            : 'Ej.: el 10 de cada mes (o cada 2, 3… meses)');
        // N° de cuotas: el guardado o, sin definir, uno por módulo
        if (document.activeElement !== $('#ppNumeroCuotas')[0] && !$('#ppNumeroCuotas').data('escrito')) $('#ppNumeroCuotas').val(p.NumeroCuotas);
        $('#ppNumeroCuotas').prop('disabled', !prog.numeroCuotasMigracion);
        $('#ppNumeroCuotasAyuda').text(!prog.numeroCuotasMigracion ? 'Falta la migración 44: por ahora una cuota por módulo (' + p.NumeroCuotas + ').'
            : (p.NumeroCuotasDefinido ? 'Pre-Registro usa este número; la cuota = total del programa ÷ N° de cuotas.'
                : 'Sin definir: se usa una por módulo (' + prog.modulos.length + '). Guarde para fijarlo.'));
        var cambios = cambiosPrograma();
        $('#ppProgEstado').attr('class', 'pp-chip ' + (!prog.venceGuardado ? 'nada' : (cambios ? 'cambio' : 'ok')))
            .html(!prog.venceGuardado ? '<i class="far fa-circle"></i> Sin calendario'
                : (cambios ? '<i class="fas fa-pen"></i> Cambios sin guardar' : '<i class="fas fa-check-circle"></i> Calendario guardado'));
        $('#ppProgBarra').toggleClass('cambio', cambios);
        $('#ppProgDefinido').toggleClass('cambio', cambios).text(
            !prog.venceGuardado ? 'Revise las fechas y guarde. Mientras no guarde, las órdenes de cuota vencen a los 5 días.'
            : (cambios ? 'Tiene cambios sin guardar (lo guardado: ' + textoGuardado() + ').'
                       : 'Guardado por ' + (p.VencimientoDefinidoPor || '-') + ' el ' + fecha(p.VencimientoDefinidoEn) + '.'));
        var avisos = [];
        if (!prog.migracion) avisos.push('Falta ejecutar la migración 39 (mantenimiento/programa_calendario_pagos.sql): se puede ver pero no guardar.');
        var periodico = progVence === 'periodico';
        if (!prog.modulos.length) avisos.push('El programa no tiene módulos registrados: cárguelos en Módulos.');
        else if (!periodico && prog.modulos.some(function (m) { return !m.FechaLimite; })) avisos.push('Algunos módulos no tienen fecha: ponga la fecha límite a mano o regístrela en Módulos.');
        $('#ppProgAviso').html(avisos.map(aviso).join(''));

        // Pago periódico: cada cuántos meses, el día y el mes del primer pago, y las fechas que salen
        $('#ppPeriodo').toggle(periodico);
        if (periodico) {
            if (!$('#ppPagoCada option[value="' + progPeriodo.cada + '"]').length) {
                $('<option>').val(progPeriodo.cada).text('Cada ' + progPeriodo.cada + ' meses').appendTo('#ppPagoCada');
            }
            $('#ppPagoCada').val(String(progPeriodo.cada));
            if (document.activeElement !== $('#ppPagoDia')[0]) $('#ppPagoDia').val(progPeriodo.dia);
            if (document.activeElement !== $('#ppPagoDesde')[0]) $('#ppPagoDesde').val(progPeriodo.desde);
            var hoy = new Date().toISOString().slice(0, 10);
            $('#ppFechasPeriodo').html('<div class="pp-fechas-periodo" style="margin-bottom:6px;">'
                + prog.fechasPeriodo.map(function (c) {
                    return '<div class="pp-fp' + (c.vence < hoy ? ' pasada' : '') + '"><span>Cuota ' + c.numero + '</span><strong>' + diaSemana(c.vence) + ' ' + fecha(c.vence) + '</strong>'
                        + (c.corrida ? '<small>caía ' + diaSemana(c.corrida) + ' ' + fecha(c.corrida) + '</small>' : '') + '</div>';
                }).join('') + '</div>');
        } else {
            $('#ppFechasPeriodo').empty();
        }
        $('.pp-col-limite').toggle(!periodico);
        $('#ppProgExplica').text(periodico
            ? 'La cuota 1 vence en el primer pago, la 2 en el siguiente, y así. Abajo, los módulos del programa.'
            : 'Cada cuota vence con el primer módulo que cubre. Si un módulo necesita otra fecha, cámbiela en la última columna.');

        $('#ppProgModulos').html(prog.modulos.length ? prog.modulos.map(function (m, k) {
            return '<tr><td class="pp-mod-n">' + (k + 1) + '</td><td class="text-nowrap">' + esc(m.CodigoModulo || 'MÓDULO ' + (k + 1)) + '</td>'
                + '<td>' + esc(m.NombreModulo) + '</td><td class="text-nowrap">' + (fecha(m.FechaInicio) || '-') + '</td><td class="text-nowrap">' + (fecha(m.FechaFinal) || '-') + '</td>'
                + (periodico ? '' : '<td>' + inputFecha('pp-prog-fecha', m.Idmodulo, m.FechaLimite, m.Editada, !prog.migracion, 'Fecha límite de pago del módulo ' + (k + 1))
                + (m.Editada ? '<div class="pp-fecha-base">Módulo: ' + (fecha(m.FechaBase) || 'sin fecha') + '</div>' : '') + '</td>') + '</tr>';
        }).join('') : '<tr><td colspan="6" class="pp-mensaje">Sin módulos.</td></tr>');

        $('#ppProgRestablecer').toggle(!periodico && Object.keys(progFechas).length > 0 && prog.migracion);
        $('#ppProgGuardar').prop('disabled', !prog.migracion || !prog.modulos.length || !cambios);
        // Los documentos salen con lo guardado: hace falta calendario guardado y sin cambios pendientes
        var conPlan = prog.estudiantes.filter(function (e) { return parseInt(e.TienePlan, 10) > 0; }).length;
        var motivo = !prog.venceGuardado ? 'Primero guarde el calendario del programa'
            : (cambios ? 'Guarde los cambios del calendario antes de imprimir' : '');
        $('#ppProgGeneral').prop('disabled', !prog.modulos.length).attr('title', 'Reporte PDF con el calendario y el estado de pago de cada estudiante (se abre en otra pestaña)'
            + (cambios ? '. Muestra lo guardado, no los cambios en pantalla' : ''));
        $('#ppProgTodos').prop('disabled', !!motivo || !conPlan)
            .attr('title', motivo || (!conPlan ? 'Ningún estudiante tiene plan de pago' : 'La hoja de plan de pagos de cada estudiante, una por página (se abre en otra pestaña)'))
            .html('<i class="fas fa-print"></i> Planes de todos los estudiantes' + (conPlan ? ' (' + conPlan + ')' : ''));

        // Estudiantes
        $('#ppProgListaEst').html(prog.estudiantes.length ? prog.estudiantes.map(function (e, k) {
            var excepciones = (parseInt(e.FechasPropias, 10) ? '<span class="pp-etiqueta excepcion">Plazo ampliado</span> ' : '')
                + (parseInt(e.CambiosCuotas, 10) ? '<span class="pp-etiqueta excepcion">N° de cuotas cambiado</span>' : '');
            var plan = parseInt(e.TienePlan, 10) === 0 ? '<span class="pp-etiqueta falta">Sin plan</span>'
                : (parseInt(e.NumeroCuotas, 10) > 1 ? e.NumeroCuotas + ' cuotas' : 'Contado');
            return '<tr><td class="pp-mod-n">' + (k + 1) + '</td><td>' + esc(e.NombreLista) + '</td><td class="text-nowrap">' + esc(e.Ci + (e.Complemento ? '-' + e.Complemento : '')) + '</td>'
                + '<td class="text-nowrap">' + plan + '</td><td>' + (excepciones || '<span class="text-muted">—</span>') + '</td>'
                + '<td class="text-right text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary pp-btn-fila pp-ver-est" data-id="' + parseInt(e.idInscripcion, 10) + '"><i class="fas fa-user-edit"></i> Ver plan</button> '
                + '<button type="button" class="btn btn-sm btn-outline-secondary pp-btn-fila pp-imp-est" data-id="' + parseInt(e.idInscripcion, 10) + '"'
                + (prog.venceGuardado && parseInt(e.TienePlan, 10) ? '' : ' disabled') + '><i class="fas fa-print"></i> Imprimir</button></td></tr>';
        }).join('') : '<tr><td colspan="6" class="pp-mensaje">El programa no tiene estudiantes inscritos.</td></tr>');
        $('#ppProgFiltro').trigger('input'); // mantener lo buscado en la lista
    }

    $('.pp-prog-opcion').on('click', function () {
        if (!prog) return;
        // Al cambiar inicio/final se vuelven a calcular las fechas de los módulos (las fijadas a mano se conservan)
        cargarPrograma(prog.programa.ProgramaID, $(this).data('vence'), true);
    });
    // Pago periódico: cada cambio recalcula las fechas (sábado o domingo → lunes, lo hace el servidor)
    var esperaPeriodo = null;
    // N° de cuotas escrito: queda como cambio sin guardar
    $('#ppNumeroCuotas').on('input', function () {
        $(this).data('escrito', true);
        if (prog) pintarPrograma();
    }).on('keydown', function (e) { if (['-', '+', 'e', 'E', '.', ','].indexOf(e.key) !== -1) e.preventDefault(); });
    $('#ppPagoCada, #ppPagoDia, #ppPagoDesde').on('change input', function () {
        if (!prog) return;
        var cada = parseInt($('#ppPagoCada').val(), 10), dia = parseInt($('#ppPagoDia').val(), 10), desde = $('#ppPagoDesde').val();
        if (!cada || !dia || dia < 1 || dia > 31 || !/^\d{4}-\d{2}$/.test(desde || '')) return;
        progPeriodo = { cada: cada, dia: dia, desde: desde };
        clearTimeout(esperaPeriodo);
        esperaPeriodo = setTimeout(function () { cargarPrograma(prog.programa.ProgramaID, 'periodico', true); }, 300);
    });
    $('#ppProgModulos').on('change', '.pp-prog-fecha', function () {
        var k = $(this).data('clave'), val = $(this).val();
        var m = prog.modulos.filter(function (x) { return String(x.Idmodulo) === String(k); })[0];
        if (!val || (m && val === m.FechaBase)) delete progFechas[k]; else progFechas[k] = val;
        cargarPrograma(prog.programa.ProgramaID, progVence, true);
    });
    $('#ppProgModulos').on('click', '.pp-prog-fecha-restaurar', function () {
        delete progFechas[$(this).data('clave')];
        cargarPrograma(prog.programa.ProgramaID, progVence, true);
    });
    $('#ppProgRestablecer').on('click', function () {
        progFechas = {};
        cargarPrograma(prog.programa.ProgramaID, progVence, true);
    });
    $('#ppProgGuardar').on('click', function () {
        if (!prog) return;
        var $btn = $(this).prop('disabled', true);
        var datos = { accion: 'guardarCalendario', programaID: prog.programa.ProgramaID, vence: progVence, conFechas: 1 };
        var n = numeroCuotasPantalla();
        if (prog.numeroCuotasMigracion) {
            if (!/^\d+$/.test(n) || +n < 1 || +n > 60) { alerta('No se guardó', 'El N° de cuotas del programa debe ser un número entero entre 1 y 60.'); $btn.prop('disabled', false); return; }
            datos.numeroCuotas = n;
        }
        $('#ppNumeroCuotas').data('escrito', false);
        if (progVence === 'periodico') { datos.pagoCada = progPeriodo.cada; datos.pagoDia = progPeriodo.dia; datos.pagoDesde = progPeriodo.desde; }
        $.each(progFechas, function (k, f) { datos['fechas[' + k + ']'] = f; });
        $.post(URL_AJAX, datos, null, 'json').done(function (r) {
            if (!r.success) { alerta('No se guardó', r.mensaje); $btn.prop('disabled', false); return; }
            var programaID = prog.programa.ProgramaID;
            cargarProgramas(programaID);
            cargarPrograma(programaID, null, false);
            // Ofrecer ver el plan general o los planes de los estudiantes (se abren en otra pestaña)
            Swal.fire({
                title: 'Calendario guardado',
                text: 'Las órdenes de cuota de este programa tomarán estas fechas. ¿Desea ver los planes de pago?',
                type: 'success',
                showCancelButton: true,
                confirmButtonText: '<i class="fas fa-file-pdf"></i> Plan general',
                cancelButtonText: '<i class="fas fa-print"></i> Planes de los estudiantes',
                showCloseButton: true,
                confirmButtonColor: '#1e3c72',
                cancelButtonColor: '#0f6674'
            }).then(function (res) {
                if (res.value) abrirPlanGeneral(programaID);
                else if (res.dismiss === Swal.DismissReason.cancel) window.open(URL_DOC_PROGRAMA + programaID, '_blank');
            });
        }).fail(function () { alerta('No se guardó', 'No se pudo guardar. Revise la conexión e intente de nuevo.'); $btn.prop('disabled', false); });
    });
    // Plan general del programa: el reporte PDF "Plan de pagos" (Reportes PDF > Por programa), en otra pestaña
    function abrirPlanGeneral(programaID) {
        var $f = $('<form method="post" action="ajax/reportes.ajax.php" target="_blank" style="display:none;">')
            .append($('<input type="hidden" name="tipo_reporte" value="plan_pagos">'))
            .append($('<input type="hidden" name="programa_id">').val(programaID))
            .append($('<input type="hidden" name="vence" value="inicio">'))
            .appendTo('body');
        $f[0].submit();
        $f.remove();
    }
    $('#ppProgGeneral').on('click', function () { if (prog) abrirPlanGeneral(prog.programa.ProgramaID); });
    $('#ppProgTodos').on('click', function () { if (prog) window.open(URL_DOC_PROGRAMA + prog.programa.ProgramaID, '_blank'); });
    $('#ppProgFiltro').on('input', function () {
        var t = $.trim($(this).val()).toUpperCase();
        $('#ppProgListaEst tr').each(function () { $(this).toggle(!t || $(this).text().toUpperCase().indexOf(t) !== -1); });
    });
    $('#ppProgListaEst').on('click', '.pp-ver-est', function () {
        pestana('estudiante');
        cargarDetalle($(this).data('id'), false);
    });
    $('#ppProgListaEst').on('click', '.pp-imp-est', function () {
        window.open(URL_DOC + $(this).data('id'), '_blank');
    });

    // =====================================================================
    // POR ESTUDIANTE
    // =====================================================================
    var actual = null;     // detalle de la inscripción elegida
    var fechas = {};       // {N° cuota: fecha} propias del estudiante en pantalla
    var esperaBusqueda = null;
    var consulta = 0;

    $('#ppBuscar').on('input', function () {
        clearTimeout(esperaBusqueda);
        var texto = $.trim($(this).val());
        if (texto.length < 2) {
            $('#ppResultados').html('<div class="pp-mensaje">Escriba al menos 2 letras o números del C.I. Solo salen las inscripciones vigentes.</div>');
            return;
        }
        esperaBusqueda = setTimeout(function () { buscar(texto); }, 300);
    });

    function buscar(texto) {
        var n = ++consulta;
        $('#ppResultados').html('<div class="pp-mensaje"><i class="fas fa-spinner fa-spin"></i> Buscando…</div>');
        $.post(URL_AJAX, { accion: 'buscar', texto: texto }, null, 'json').done(function (r) {
            if (n !== consulta) return;
            if (!r.success) { $('#ppResultados').html('<div class="pp-mensaje">' + esc(r.mensaje || 'No se pudo buscar') + '</div>'); return; }
            if (!r.inscripciones.length) { $('#ppResultados').html('<div class="pp-mensaje">No se encontraron inscripciones vigentes.</div>'); return; }
            $('#ppResultados').html(r.inscripciones.map(function (i) {
                var etiquetas = parseInt(i.TienePlan, 10) === 0
                    ? '<span class="pp-etiqueta falta">Sin plan de pago</span>'
                    : '<span class="pp-etiqueta">' + (parseInt(i.NumeroCuotas, 10) > 1 ? i.NumeroCuotas + ' cuotas' : 'Contado') + '</span>'
                      + (i.VencimientoPrograma ? '<span class="pp-etiqueta ok">Calendario: ' + ({ FINAL: 'al final', INICIO: 'al inicio', PERIODICO: 'día fijo' })[i.VencimientoPrograma] + '</span>'
                                               : '<span class="pp-etiqueta falta">Programa sin calendario</span>')
                      + (parseInt(i.FechasPropias, 10) || parseInt(i.CambiosCuotas, 10) ? '<span class="pp-etiqueta excepcion">Con excepciones</span>' : '');
                return '<button type="button" class="pp-resultado" data-id="' + parseInt(i.idInscripcion, 10) + '">'
                    + '<div><div class="pp-nombre">' + esc(i.NombreLista) + '</div>'
                    + '<div class="pp-sub">C.I. ' + esc(i.Ci + (i.Complemento ? '-' + i.Complemento : '')) + ' · '
                    + esc(i.NombrePrograma + (i.Version ? ' · ' + i.Version : '')) + ' · ' + esc(i.Sede || '') + (i.Codigo ? ' (' + esc(i.Codigo) + ')' : '') + '</div></div>'
                    + '<div class="pp-etiquetas">' + etiquetas + '</div></button>';
            }).join(''));
        }).fail(function () {
            if (n === consulta) $('#ppResultados').html('<div class="pp-mensaje">No se pudo buscar. Intente de nuevo.</div>');
        });
    }

    $('#ppResultados').on('click', '.pp-resultado', function () {
        $('.pp-resultado').removeClass('activo');
        $(this).addClass('activo');
        cargarDetalle($(this).data('id'), false);
    });

    function cargarDetalle(idInscripcion, conFechas) {
        var datos = { accion: 'detalle', idInscripcion: idInscripcion };
        if (conFechas) {
            datos.conFechas = 1;
            $.each(fechas, function (n, f) { datos['fechas[' + n + ']'] = f; });
        }
        $.post(URL_AJAX, datos, null, 'json').done(function (r) {
            if (!r.success) { alerta('Plan de pagos', r.mensaje); return; }
            var nueva = !actual || actual.inscripcion.idInscripcion !== r.inscripcion.idInscripcion;
            actual = r;
            fechas = {};
            if (r.calendario) r.calendario.cuotas.forEach(function (c) { if (c.editada) fechas[c.numero] = c.vence; });
            pintar();
            $('#ppDetalle').show();
            if (nueva) $('html, body').animate({ scrollTop: $('#ppDetalle').offset().top - 90 }, 250);
        }).fail(function () { alerta('Plan de pagos', 'No se pudo cargar el plan. Intente de nuevo.'); });
    }

    function hayCambios() { return !mismasFechas(fechas, actual.fechasGuardadas || {}); }

    function pintar() {
        var r = actual, i = r.inscripcion, cal = r.calendario, c0 = r.condiciones;
        $('#ppEstudiante').text(i.estudiante + ' · C.I. ' + i.ci);
        $('#ppPrograma').text(i.programa + ' · ' + (i.grado || '') + ' · ' + (i.sede || '') + (i.codigo ? ' (' + i.codigo + ')' : ''));
        $('#ppModalidad').text(cal ? (cal.numeroCuotas > 1 ? cal.numeroCuotas + ' cuotas' : 'Contado') : 'Sin plan');
        $('#ppCosto').text(bs(r.plan.costoTotal));
        $('#ppPagado').text(bs(r.plan.pagado));
        $('#ppSaldo').text(bs(r.plan.saldo));

        if (c0) {
            var ajuste = Math.abs(c0.descuentoPct) < 0.005 && Math.abs(c0.descuentoMonto) < 0.005 ? 'Ninguno'
                : ((c0.descuentoMonto < 0 || c0.descuentoPct < 0) ? 'Aumento ' : 'Descuento ')
                  + (Math.abs(c0.descuentoPct) >= 0.005 ? Math.abs(c0.descuentoPct) + ' % ' : '') + '(' + bs(Math.abs(c0.descuentoMonto)) + ')';
            var pares = [['Plan', c0.plan], ['Costo del programa', bs(c0.costoPrograma)], ['Descuento / aumento', ajuste],
                         ['Total a pagar', bs(c0.totalPagar)], ['Matrícula (aparte)', c0.matricula > 0 ? bs(c0.matricula) : 'Sin cobro'],
                         ['Cuenta de cuotas', c0.cuentaCuotas || 'La de la orden de pago']];
            $('#ppCondicionesLista').html(pares.map(function (p) { return '<div><dt>' + esc(p[0]) + '</dt><dd>' + esc(p[1]) + '</dd></div>'; }).join(''));
            $('#ppCondiciones').show();
        } else {
            $('#ppCondiciones').hide();
        }

        // Calendario del programa (las fechas vienen de ahí)
        $('#ppCalInfo').html(r.vencePrograma
            ? '<div class="pp-info"><i class="fas fa-calendar-check"></i> Calendario del programa: las cuotas vencen <strong>' + esc(r.textoVence) + '</strong>'
              + ' (definido por ' + esc(r.calendarioDefinidoPor || '-') + ' el ' + fecha(r.calendarioDefinidoEn) + '). <a class="pp-ir-programa">Ver o cambiar el calendario del programa</a></div>'
            : '');

        var avisos = [];
        if (!r.migracion) avisos.push('Falta ejecutar la migración 39 (mantenimiento/programa_calendario_pagos.sql): se puede ver pero no guardar.');
        if (!r.vencePrograma) avisos.push('El programa todavía no tiene calendario de pagos: defínalo en la pestaña "Por programa" para fijar las fechas e imprimir el plan. Abajo se muestra con el inicio de cada módulo.');
        if (!r.plan.tienePlan) avisos.push('El estudiante no tiene plan de pago registrado. Regístrelo primero en Matriculados (Plan de pago).');
        if (!r.modulos.length) avisos.push('El programa no tiene módulos registrados: cárguelos en Módulos para fechar las cuotas.');
        else if (cal && cal.cuotas.some(function (c) { return !c.vence; })) avisos.push('Algunas cuotas no tienen fecha: el módulo no tiene fecha registrada.');
        $('#ppAviso').html(avisos.map(aviso).join(''));

        var html = '';
        if (cal && r.modulos.length) {
            cal.cuotas.forEach(function (c) {
                var filas = c.hasta - c.desde + 1;
                var clase = c.estado.indexOf('VENCIDA') >= 0 ? 'VENCIDA' : c.estado;
                for (var k = c.desde; k <= c.hasta; k++) {
                    var m = r.modulos[k];
                    html += '<tr' + (k === c.desde ? ' class="pp-inicio-bloque"' : '') + '>'
                        + '<td class="pp-mod-n">' + (k + 1) + '</td><td class="text-nowrap">' + esc(m.codigo || 'MÓDULO ' + (k + 1)) + '</td>'
                        + '<td>' + esc(m.nombre) + '</td>';
                    if (k === c.desde) {
                        html += '<td class="pp-cuota" rowspan="' + filas + '"><strong>' + c.numero + '</strong></td>'
                            + '<td class="pp-cuota" rowspan="' + filas + '">' + inputFecha('pp-fecha-input', c.numero, c.vence, c.editada, !r.migracion || !r.vencePrograma, 'Fecha límite de la cuota ' + c.numero, c.venceModulo)
                            + (c.editada ? '<div class="pp-fecha-base" title="' + esc((r.plazos[c.numero] && r.plazos[c.numero].fecha === c.vence) ? 'Motivo: ' + (r.plazos[c.numero].motivo || '-') : 'Sin guardar') + '">Plazo ampliado · calendario: ' + (fecha(c.venceModulo) || 'sin fecha') + '</div>'
                               : (c.corrida ? '<div class="pp-fecha-base">Caía ' + diaSemana(c.corrida) + ' ' + fecha(c.corrida) + ': pasa al lunes</div>' : '')) + '</td>'
                            + '<td class="pp-cuota text-right" rowspan="' + filas + '">' + num(c.monto) + '</td>'
                            + '<td class="pp-cuota" rowspan="' + filas + '"><span class="pp-estado ' + clase + '">' + ESTADOS[c.estado] + '</span></td>';
                    }
                    html += '</tr>';
                }
            });
        }
        $('#ppCuotas').html(html || '<tr><td colspan="7" class="pp-mensaje">Sin cronograma.</td></tr>');

        var cambios = hayCambios();
        $('#ppDefinido').toggleClass('cambio', cambios).text(cambios
            ? 'Tiene plazos ampliados sin guardar: al guardar se le pedirá el motivo.'
            : 'Las fechas salen del calendario del programa. Para dar más tiempo a este estudiante en una cuota, elija una fecha posterior (plazo ampliado, con motivo). No se puede adelantar.');
        // Historial: plazos ampliados guardados (que siguen valiendo) y cambios del N° de cuotas
        var historial = [];
        $.each(r.plazos || {}, function (n, p) {
            if (!r.fechasGuardadas[n]) return;
            historial.push('<li><i class="fas fa-calendar-plus"></i> Cuota ' + esc(n) + ': plazo ampliado al ' + fecha(p.fecha) + ' por '
                + esc(p.quien || '-') + ' el ' + fecha(p.cuando) + (p.motivo ? ': ' + esc(p.motivo) : '') + '</li>');
        });
        (r.cambios || []).forEach(function (c) {
            if (c.esTotal) {
                // El motivo empieza con "Total a pagar: Bs. X → Bs. Y."
                historial.push('<li><i class="fas fa-coins"></i> ' + esc(c.motivo) + ' (por ' + esc(c.quien || '-') + ' el ' + fecha(c.cuando) + ')</li>');
                return;
            }
            historial.push('<li><i class="fas fa-random"></i> N° de cuotas cambiado de ' + c.antes + ' a ' + c.despues + ' (cuota ' + bs(c.monto) + ') por '
                + esc(c.quien || '-') + ' el ' + fecha(c.cuando) + ': ' + esc(c.motivo) + '</li>');
        });
        $('#ppHistorial').html(historial.join(''));

        var listo = r.migracion && r.plan.tienePlan && r.modulos.length > 0 && !!r.vencePrograma;
        $('#ppRestablecer').toggle(Object.keys(fechas).length > 0 && listo);
        $('#ppCambiarCuotas').prop('disabled', !(r.migracion && r.plan.tienePlan));
        $('#ppCambiarTotal').prop('disabled', !(r.migracion && r.plan.tienePlan && r.condiciones));
        $('#ppGuardar').prop('disabled', !listo)
            .html(cambios ? '<i class="fas fa-save"></i> Guardar plazo ampliado' : '<i class="fas fa-print"></i> Imprimir plan');
    }

    $('#ppCalInfo').on('click', '.pp-ir-programa', function () {
        pestana('programa');
        elegirPrograma(actual.inscripcion.programaID, true);
    });
    $('#ppCuotas').on('change', '.pp-fecha-input', function () {
        var n = $(this).data('clave'), val = $(this).val();
        var c = actual.calendario.cuotas[n - 1];
        // El plazo solo se amplía: una fecha anterior a la del calendario no vale
        if (val && c && c.venceModulo && val < c.venceModulo) {
            alerta('Solo se puede ampliar', 'La cuota ' + n + ' vence el ' + fecha(c.venceModulo) + ' según el calendario del programa. Elija esa fecha o una posterior.', 'warning');
            pintar();
            return;
        }
        if (!val || (c && val === c.venceModulo)) delete fechas[n]; else fechas[n] = val;
        cargarDetalle(actual.inscripcion.idInscripcion, true);
    });
    $('#ppCuotas').on('click', '.pp-fecha-input-restaurar', function () {
        delete fechas[$(this).data('clave')];
        cargarDetalle(actual.inscripcion.idInscripcion, true);
    });
    $('#ppRestablecer').on('click', function () {
        fechas = {};
        cargarDetalle(actual.inscripcion.idInscripcion, true);
    });

    // Sin cambios: imprime. Con plazos ampliados nuevos: pide el motivo y guarda (después se imprime).
    $('#ppGuardar').on('click', function () {
        if (!actual) return;
        var id = actual.inscripcion.idInscripcion;
        if (!hayCambios()) { window.open(URL_DOC + id, '_blank'); return; }
        var guardados = actual.fechasGuardadas || {};
        var nuevos = Object.keys(fechas).filter(function (n) { return guardados[n] !== fechas[n]; });
        var guardar = function (motivo) {
            var $btn = $('#ppGuardar').prop('disabled', true);
            var datos = { accion: 'guardarFechas', idInscripcion: id, conFechas: 1, motivo: motivo || '' };
            $.each(fechas, function (n, f) { datos['fechas[' + n + ']'] = f; });
            $.post(URL_AJAX, datos, null, 'json').done(function (r) {
                if (!r.success) { alerta('No se guardó', r.mensaje); return; }
                Swal.fire({ title: 'Plazo guardado', text: (r.ordenesActualizadas ? 'Se corrió la fecha de ' + r.ordenesActualizadas + ' orden(es) sin pagar. ' : 'Las órdenes de esas cuotas tomarán la nueva fecha. ') + 'Ya puede imprimir el plan.', type: 'success', timer: 2500, showConfirmButton: false });
                cargarDetalle(id, false);
            }).fail(function () {
                alerta('No se guardó', 'No se pudo guardar. Revise la conexión e intente de nuevo.');
            }).always(function () { $btn.prop('disabled', false); });
        };
        if (!nuevos.length) { guardar(''); return; } // solo se quitaron plazos: no hace falta motivo
        Swal.fire({
            title: 'Ampliar plazo',
            html: 'Cuota' + (nuevos.length > 1 ? 's ' : ' ') + nuevos.map(function (n) { return '<strong>' + esc(n) + '</strong> hasta el ' + fecha(fechas[n]); }).join(', ')
                + '.<br>¿Por qué se amplía?',
            input: 'text',
            inputPlaceholder: 'Ej.: lo solicitó por viaje; autorizado por Coordinación',
            inputAttributes: { maxlength: 255 },
            showCancelButton: true,
            confirmButtonText: 'Guardar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#1e3c72',
            inputValidator: function (v) { return $.trim(v || '').length < 5 ? 'Escriba el motivo (al menos 5 letras)' : undefined; }
        }).then(function (res) { if (res.value) guardar($.trim(res.value)); });
    });

    // ---------- Cambiar N° de cuotas ----------
    var esperaSim = null;
    $('#ppCambiarCuotas').on('click', function () {
        if (!actual || !actual.condiciones) return;
        $('#ppCuotasActual').html('Ahora: <strong>' + actual.condiciones.numeroCuotas + ' cuota(s)</strong> · pagado ' + bs(actual.plan.pagado) + ' · saldo ' + bs(actual.plan.saldo));
        $('#ppNuevoN').val('').attr('max', actual.condiciones.tipoPlan === 'DESCUENTO' ? 3 : 60);
        $('#ppNuevoMonto').val('');
        $('input[name="ppModoCuotas"][value="numero"]').prop('checked', true).trigger('change');
        $('#ppMotivo').val('');
        $('#ppSimulacion').html('');
        simActual = null;
        $('#ppConfirmarCuotas').prop('disabled', true);
        $('#ppModalCuotas').modal('show');
    });
    $('#ppModalCuotas').on('shown.bs.modal', function () { (porMonto() ? $('#ppNuevoMonto') : $('#ppNuevoN')).trigger('focus'); });
    function porMonto() { return $('input[name="ppModoCuotas"]:checked').val() === 'monto'; }
    // Lo que se envía según la forma elegida (null = falta el dato)
    function datosCambio() {
        if (porMonto()) {
            var m = parseFloat($('#ppNuevoMonto').val());
            return m > 0 ? { montoCuota: m.toFixed(2) } : null;
        }
        var n = parseInt($('#ppNuevoN').val(), 10);
        return n ? { numeroCuotas: n } : null;
    }
    $('input[name="ppModoCuotas"]').on('change', function () {
        $('#ppGrupoN').toggle(!porMonto());
        $('#ppGrupoMonto').toggle(porMonto());
        $('#ppConfirmarCuotas').html('<i class="fas fa-check"></i> ' + (porMonto() ? 'Cambiar monto' : 'Cambiar cuotas'));
        (porMonto() ? $('#ppNuevoMonto') : $('#ppNuevoN')).trigger('focus');
        simular();
    });
    function simular() {
        var datos = datosCambio();
        if (!datos) { $('#ppSimulacion').html(''); $('#ppConfirmarCuotas').prop('disabled', true); return; }
        $.post(URL_AJAX, $.extend({ accion: 'simularCuotas', idInscripcion: actual.inscripcion.idInscripcion }, datos), null, 'json').done(function (r) {
            var s = r.simulacion || {};
            if (!r.success || !s.ok) {
                $('#ppSimulacion').html('<div class="pp-sim error">' + esc(s.mensaje || r.mensaje || 'No se puede') + '</div>');
                simActual = null;
                $('#ppConfirmarCuotas').prop('disabled', true);
                return;
            }
            $('#ppSimulacion').html('<div class="pp-sim">' + (s.generadas ? s.generadas + ' cuota(s) ya pagada(s) quedan como están. ' : '')
                + 'El saldo de <strong>' + bs(s.saldo) + '</strong> se reparte en <strong>' + s.nuevas + ' cuota(s) de ' + bs(s.montoCuota) + '</strong>'
                + (s.nuevas > 1 && Math.abs(s.ultima - s.montoCuota) >= 0.005 ? ' (la última, ' + bs(s.ultima) + ')' : '')
                + '. En total, <strong>' + s.numeroCuotas + ' cuota(s)</strong>.</div>' + tablaNuevas(s));
            simActual = s;
            repartirUltima();
        });
    }

    // ---------- Cuotas nuevas: monto y fecha límite de cada una (2026-12-17) ----------
    // Primero salen en partes iguales; se puede cambiar el monto de cada cuota menos la
    // última, que se calcula sola con lo que falta del saldo. La fecha solo se amplía.
    var simActual = null;
    function tablaNuevas(s) {
        if (!s.cuotas || !s.cuotas.length) return '';
        var ultima = s.cuotas[s.cuotas.length - 1].numero;
        var filas = s.cuotas.map(function (c) {
            var esUltima = c.numero === ultima;
            var monto = esUltima
                ? '<span class="pp-nueva-ultima-monto"></span>'
                : '<input type="number" class="form-control pp-nueva-monto" data-numero="' + c.numero + '" min="0.01" step="0.01" value="' + Number(c.monto).toFixed(2) + '"'
                    + (s.montosPropios ? '' : ' disabled title="Para cambiar el monto de una cuota falta la migración 54"') + '>';
            var vence = s.conFechas
                ? '<input type="date" class="form-control pp-nueva-fecha" data-numero="' + c.numero + '" data-base="' + esc(c.vence || '') + '"'
                    + (c.vence ? ' min="' + esc(c.vence) + '"' : '') + ' value="' + esc(c.vence || '') + '">'
                : '<span class="text-muted">Sin calendario</span>';
            return '<tr' + (esUltima ? ' class="pp-nueva-ultima"' : '') + '><td>Cuota ' + c.numero + (esUltima ? ' <small class="text-muted">(lo que falta)</small>' : '') + '</td>'
                + '<td>' + vence + '</td><td class="text-right">' + monto + '</td></tr>';
        }).join('');
        return '<div class="pp-nuevas-wrap"><table class="pp-nuevas"><thead><tr><th>Cuota</th><th>Fecha límite</th><th class="text-right">Monto (Bs.)</th></tr></thead>'
            + '<tbody>' + filas + '</tbody><tfoot><tr><td colspan="2">Total</td><td class="text-right pp-nuevas-total"></td></tr></tfoot></table></div>';
    }
    // Recalcula la última cuota y habilita "Cambiar" solo si todo cuadra
    function repartirUltima() {
        var s = simActual;
        var error = '';
        if (s && s.cuotas && s.cuotas.length) {
            var suma = 0;
            $('#ppSimulacion .pp-nueva-monto').each(function () {
                var m = parseFloat($(this).val());
                if (!(m > 0)) error = 'Cada cuota debe tener un monto mayor a 0.';
                suma += m > 0 ? m : 0;
            });
            var ultima = Math.round((s.saldo - suma) * 100) / 100;
            if (s.cuotas.length > 1 && ultima <= 0) error = 'Los montos pasan el saldo (' + bs(s.saldo) + '): no queda nada para la última cuota.';
            $('#ppSimulacion .pp-nueva-ultima-monto').text(num(Math.max(0, ultima))).toggleClass('error', ultima <= 0);
            $('#ppSimulacion .pp-nuevas-total').html(bs(s.saldo));
            $('#ppSimulacion .pp-nueva-fecha').each(function () {
                var base = $(this).data('base'), v = $(this).val();
                if (base && v && v < base) error = 'La cuota ' + $(this).data('numero') + ' vence el ' + fecha(base) + ' según el calendario: solo se puede ampliar.';
            });
        }
        $('#ppSimulacion .pp-nuevas-error').remove();
        if (error) $('#ppSimulacion').append('<div class="pp-sim error pp-nuevas-error">' + esc(error) + '</div>');
        $('#ppConfirmarCuotas').prop('disabled', !!error || $.trim($('#ppMotivo').val()).length < 5);
    }
    $('#ppSimulacion').on('input change', '.pp-nueva-monto, .pp-nueva-fecha', repartirUltima);
    // Lo que se envía de la tabla: solo los montos y fechas que cambiaron
    function datosTabla() {
        var d = {};
        if (!simActual || !simActual.cuotas) return d;
        $('#ppSimulacion .pp-nueva-monto').each(function () {
            d['cuotaMonto[' + $(this).data('numero') + ']'] = $(this).val();
        });
        $('#ppSimulacion .pp-nueva-fecha').each(function () {
            if ($(this).val() && $(this).val() !== $(this).data('base')) d['cuotaFecha[' + $(this).data('numero') + ']'] = $(this).val();
        });
        return d;
    }
    $('#ppNuevoN, #ppNuevoMonto').on('input', function () { clearTimeout(esperaSim); esperaSim = setTimeout(simular, 300); });
    $('#ppMotivo').on('input', function () {
        if (simActual) { repartirUltima(); return; }
        $('#ppConfirmarCuotas').prop('disabled', $.trim($(this).val()).length < 5 || !$('#ppSimulacion .pp-sim').length || $('#ppSimulacion .pp-sim.error').length > 0);
    });
    $('#ppConfirmarCuotas').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        var datos = datosCambio();
        if (!datos) { $btn.prop('disabled', false); return; }
        $.post(URL_AJAX, $.extend({ accion: 'cambiarCuotas', idInscripcion: actual.inscripcion.idInscripcion, motivo: $.trim($('#ppMotivo').val()) }, datos, datosTabla()), null, 'json').done(function (r) {
            if (!r.success) { alerta('No se cambió', r.mensaje); $btn.prop('disabled', false); return; }
            $('#ppModalCuotas').modal('hide');
            Swal.fire({ title: 'Cuotas cambiadas', text: 'Las próximas órdenes de cuota salen con el monto nuevo.', type: 'success', timer: 2200, showConfirmButton: false });
            cargarDetalle(actual.inscripcion.idInscripcion, false);
        }).fail(function () { alerta('No se cambió', 'No se pudo guardar. Revise la conexión e intente de nuevo.'); $btn.prop('disabled', false); });
    });

    // ---------- Cambiar total a pagar (solo ADM) ----------
    function revisarTotal() {
        var t = parseFloat($('#ppNuevoTotal').val());
        var pagado = parseFloat(actual.plan.pagado) || 0;
        var error = '';
        if (!(t > 0)) { $('#ppTotalSim').html(''); }
        else if (Math.abs(t - actual.condiciones.totalPagar) < 0.005) error = 'Es el mismo total que ya tiene.';
        else if (t < pagado - 0.005) error = 'No puede ser menor a lo que ya pagó (' + bs(pagado) + ').';
        if (error) $('#ppTotalSim').html('<div class="pp-sim error">' + esc(error) + '</div>');
        else if (t > 0) $('#ppTotalSim').html('<div class="pp-sim">Total ' + bs(actual.condiciones.totalPagar) + ' → <strong>' + bs(t)
            + '</strong>. Con lo pagado (' + bs(pagado) + '), le quedará un saldo de <strong>' + bs(Math.max(0, t - pagado)) + '</strong>.</div>');
        $('#ppConfirmarTotal').prop('disabled', !(t > 0) || !!error || $.trim($('#ppMotivoTotal').val()).length < 5);
    }
    $('#ppCambiarTotal').on('click', function () {
        if (!actual || !actual.condiciones) return;
        $('#ppTotalActual').html('Ahora: total <strong>' + bs(actual.condiciones.totalPagar) + '</strong> · pagado ' + bs(actual.plan.pagado) + ' · saldo ' + bs(actual.plan.saldo));
        $('#ppNuevoTotal, #ppMotivoTotal').val('');
        $('#ppTotalSim').html('');
        $('#ppConfirmarTotal').prop('disabled', true);
        $('#ppModalTotal').modal('show');
    });
    $('#ppModalTotal').on('shown.bs.modal', function () { $('#ppNuevoTotal').trigger('focus'); });
    $('#ppNuevoTotal, #ppMotivoTotal').on('input', revisarTotal);
    $('#ppConfirmarTotal').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        $.post(URL_AJAX, { accion: 'cambiarTotal', idInscripcion: actual.inscripcion.idInscripcion,
                           total: $('#ppNuevoTotal').val(), motivo: $.trim($('#ppMotivoTotal').val()) }, null, 'json').done(function (r) {
            if (!r.success) { alerta('No se cambió', r.mensaje); $btn.prop('disabled', false); return; }
            $('#ppModalTotal').modal('hide');
            Swal.fire({ title: 'Total cambiado', text: 'Nuevo saldo: ' + bs(r.saldo) + '. Ya puede generar la orden de la cuota.', type: 'success', timer: 2600, showConfirmButton: false });
            cargarDetalle(actual.inscripcion.idInscripcion, false);
        }).fail(function () { alerta('No se cambió', 'No se pudo guardar. Revise la conexión e intente de nuevo.'); $btn.prop('disabled', false); });
    });

    // ---------- Inicio ----------
    cargarProgramas();
    // Abierta con ?inscripcion=ID (desde otra pantalla)
    var inicial = <?php echo $ppInscripcionInicial; ?>;
    if (inicial > 0) {
        pestana('estudiante');
        cargarDetalle(inicial, false);
        window.history.replaceState(null, '', window.location.pathname);
    }
});
</script>
