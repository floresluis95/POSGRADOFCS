<?php
	$Validar = new FuncionesControladores();
	$Validar -> ValidarSessionControlador();
	date_default_timezone_set("America/La_Paz");
require_once 'controladores/inscripcionmodulo.controlador.php';
?>

<!-- Estilos de la vista: van antes del contenido para que no se vea sin estilo al cargar -->
<style>
    /* =========================================================
       Modal "Gestión de Pagos del Programa" (prefijo gp-)
       Todo queda acotado a #modalInscribirModulo para no afectar otras vistas.
       ========================================================= */
    #modalInscribirModulo {
        --gp-primario: #1e3c72;
        --gp-primario-suave: #eef2f9;
        --gp-texto: #1f2937;
        --gp-texto-2: #6b7280;
        --gp-borde: #e5e7eb;
        --gp-fondo: #f7f8fa;
        --gp-exito: #15803d;
        --gp-exito-suave: #ecfdf3;
        --gp-alerta: #b45309;
        --gp-alerta-suave: #fffbeb;
        --gp-peligro: #b91c1c;
    }
    #modalInscribirModulo .modal-content {
        border: 0;
        border-radius: 12px;
        overflow: hidden;
        color: var(--gp-texto);
    }

    /* Encabezado */
    #modalInscribirModulo .gp-header {
        background: var(--gp-primario);
        color: #fff;
        border: 0;
        padding: 18px 24px;
        align-items: flex-start;
    }
    #modalInscribirModulo .gp-eyebrow {
        display: block;
        font-size: 11px;
        letter-spacing: .08em;
        text-transform: uppercase;
        color: rgba(255, 255, 255, .65);
        margin-bottom: 2px;
    }
    #modalInscribirModulo .gp-header .modal-title {
        color: #fff;
        font-size: 18px;
        font-weight: 600;
        line-height: 1.3;
    }
    #modalInscribirModulo .gp-header-sub {
        font-size: 13px;
        color: rgba(255, 255, 255, .8);
        margin-top: 2px;
    }
    #modalInscribirModulo .gp-header .close {
        color: #fff;
        opacity: .7;
        text-shadow: none;
        margin: -6px -8px -6px auto;
    }
    #modalInscribirModulo .gp-header .close:hover { opacity: 1; }

    /* Resumen + pestañas (zona fija bajo el encabezado) */
    #modalInscribirModulo .gp-top {
        background: #fff;
        border-bottom: 1px solid var(--gp-borde);
        padding: 16px 24px 0;
    }
    #modalInscribirModulo .gp-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }
    #modalInscribirModulo .gp-stat {
        background: var(--gp-fondo);
        border-radius: 8px;
        padding: 10px 14px;
    }
    #modalInscribirModulo .gp-stat-label {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--gp-texto-2);
    }
    #modalInscribirModulo .gp-stat-valor {
        font-size: 18px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    #modalInscribirModulo .gp-stat-valor small { font-size: 12px; font-weight: 500; color: var(--gp-texto-2); }
    #modalInscribirModulo .gp-stat.is-pagado .gp-stat-valor { color: var(--gp-exito); }
    #modalInscribirModulo .gp-stat.is-saldo .gp-stat-valor { color: var(--gp-primario); }
    #modalInscribirModulo .gp-progreso {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-top: 12px;
        font-size: 12px;
        color: var(--gp-texto-2);
    }
    #modalInscribirModulo .gp-progreso .progress {
        flex: 1;
        height: 6px;
        border-radius: 3px;
        background: var(--gp-borde);
    }
    #modalInscribirModulo .gp-progreso .progress-bar { background: var(--gp-primario); }
    #modalInscribirModulo .gp-progreso .progress-bar.is-completo { background: var(--gp-exito); }
    #modalInscribirModulo .gp-aviso {
        border-radius: 8px;
        padding: 10px 14px;
        font-size: 13px;
        background: var(--gp-alerta-suave);
        color: var(--gp-alerta);
    }

    #modalInscribirModulo .gp-tabs {
        margin-top: 14px;
        border: 0;
        gap: 4px;
    }
    #modalInscribirModulo .gp-tabs .nav-link {
        border: 0;
        border-bottom: 2px solid transparent;
        border-radius: 0;
        padding: 10px 14px;
        font-size: 13px;
        font-weight: 500;
        color: var(--gp-texto-2);
        background: transparent;
    }
    #modalInscribirModulo .gp-tabs .nav-link i { margin-right: 6px; }
    /* Número de paso en las pestañas: 1 Generar orden → 2 Registrar voucher */
    #modalInscribirModulo .gp-paso {
        display: inline-flex; align-items: center; justify-content: center;
        width: 20px; height: 20px; margin-right: 6px; border-radius: 50%;
        background: #e3e7ef; color: var(--gp-texto-2); font-size: 11.5px; font-weight: 700;
    }
    #modalInscribirModulo .gp-tabs .nav-link.active .gp-paso { background: var(--gp-primario); color: #fff; }
    #modalInscribirModulo .gp-tabs .nav-link:hover { color: var(--gp-texto); }
    #modalInscribirModulo .gp-tabs .nav-link.active {
        color: var(--gp-primario);
        border-bottom-color: var(--gp-primario);
        font-weight: 600;
    }

    /* Cuerpo */
    #modalInscribirModulo .modal-body {
        background: var(--gp-fondo);
        padding: 20px 24px;
    }
    #modalInscribirModulo .gp-cargando {
        text-align: center;
        color: var(--gp-texto-2);
        padding: 24px 0;
        font-size: 13px;
    }
    #modalInscribirModulo .gp-section {
        background: #fff;
        border: 1px solid var(--gp-borde);
        border-radius: 10px;
        padding: 18px 20px;
        margin-bottom: 16px;
    }
    #modalInscribirModulo .tab-pane > :last-child { margin-bottom: 0; }
    #modalInscribirModulo .gp-section-flush { padding: 0; overflow: hidden; }
    #modalInscribirModulo .gp-section-flush .gp-section-title { padding: 14px 20px 10px; margin: 0; }
    #modalInscribirModulo .gp-section-title {
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--gp-texto-2);
        margin-bottom: 14px;
    }
    #modalInscribirModulo .gp-section-title i { margin-right: 6px; }
    #modalInscribirModulo .gp-label {
        font-size: 12px;
        font-weight: 600;
        color: var(--gp-texto);
        margin-bottom: 4px;
    }
    #modalInscribirModulo .gp-req { color: var(--gp-peligro); }
    #modalInscribirModulo .gp-ayuda { font-size: 12px; color: var(--gp-texto-2); margin-top: 4px; }
    #modalInscribirModulo .form-control {
        border-color: var(--gp-borde);
        border-radius: 6px;
        font-size: 13px;
    }
    #modalInscribirModulo .form-control:focus {
        border-color: var(--gp-primario);
        box-shadow: 0 0 0 3px rgba(30, 60, 114, .12);
    }
    #modalInscribirModulo .gp-file { font-size: 12px; }
    #modalInscribirModulo .gp-file::file-selector-button {
        border: 1px solid var(--gp-borde);
        background: #fff;
        border-radius: 6px;
        padding: 6px 12px;
        margin-right: 10px;
        cursor: pointer;
    }
    #modalInscribirModulo .gp-actions {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        flex-wrap: wrap;
        padding-top: 4px;
    }

    /* Monto a generar */
    #modalInscribirModulo .gp-monto {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }
    /* Módulo(s) que cubre la cuota (ordenpagomodulos.js): casillas en dos columnas */
    #modalInscribirModulo .op-modulos-cuota { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 12px; max-height: 260px; overflow-y: auto; }
    #modalInscribirModulo .op-modulo { display: flex; align-items: flex-start; gap: 8px; margin: 0; padding: 7px 10px; border: 1px solid var(--gp-borde); border-radius: 8px; font-size: 12.5px; cursor: pointer; background: #fff; }
    #modalInscribirModulo .op-modulo input { margin-top: 2px; width: 15px; height: 15px; accent-color: #1e3c72; flex-shrink: 0; }
    #modalInscribirModulo .op-modulo:has(input:checked:not(:disabled)) { background: #eef3fb; border-color: #c9d6ee; }
    #modalInscribirModulo .op-modulo.is-cubierto { background: #f6f7f9; color: #6b7280; cursor: default; }
    @media (max-width: 575.98px) { #modalInscribirModulo .op-modulos-cuota { grid-template-columns: 1fr; } }

    /* Cuotas por pagar (ordenpagomodulos.js): las que siguen, para marcar las que paga la orden */
    #modalInscribirModulo .op-cuotas-lista { display: flex; flex-wrap: wrap; gap: 4px; max-height: 96px; overflow-y: auto; }
    #modalInscribirModulo .op-cuota-item { display: inline-flex; align-items: center; gap: 5px; margin: 0; padding: 2px 8px; border: 1px solid var(--gp-borde); border-radius: 999px; background: #fff; cursor: pointer; font-size: 11.5px; line-height: 1.6; }
    #modalInscribirModulo .op-cuota-item input { width: 12px; height: 12px; margin: 0; accent-color: #0f6674; flex-shrink: 0; }
    #modalInscribirModulo .op-cuota-num { font-weight: 600; color: #2f3e4d; }
    #modalInscribirModulo .op-cuota-num small { font-weight: 400; color: #6b7280; }
    #modalInscribirModulo .op-cuota-monto { color: #6b7280; white-space: nowrap; }
    #modalInscribirModulo .op-cuota-item.is-marcada { background: #e8f4f6; border-color: #0f6674; }
    #modalInscribirModulo .op-cuota-item.is-marcada .op-cuota-num,
    #modalInscribirModulo .op-cuota-item.is-marcada .op-cuota-monto { color: #0f6674; }
    /* Hover uniforme del sistema (la primera cuota va siempre: sin hover) */
    #modalInscribirModulo .op-cuota-item:not(:has(input:disabled)):hover { background: #0f6674; border-color: #0f6674; }
    #modalInscribirModulo .op-cuota-item:not(:has(input:disabled)):hover :is(.op-cuota-num, .op-cuota-num small, .op-cuota-monto) { color: #fff; }
    #modalInscribirModulo .op-cuota-item:has(input:disabled) { cursor: default; }

    /* Validar voucher de cuota (pestaña Cuotas del programa): franja con la cuota
       (#cuotaPendienteInfo) y debajo el formulario en una sola fila */
    #modalInscribirModulo .vc-orden { background: #fff; border: 1px solid var(--gp-borde); border-bottom: 0; border-radius: 6px 6px 0 0; }
    #modalInscribirModulo .vc-orden-cab {
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
        padding: 10px 14px; border-left: 3px solid #f59e0b; border-radius: 6px 0 0 0;
    }
    #modalInscribirModulo .vc-orden-titulo { font-size: 14px; font-weight: 600; color: var(--gp-texto); }
    #modalInscribirModulo .vc-orden-meta { font-size: 12px; color: var(--gp-texto-2); margin-top: 1px; }
    /* Varias órdenes de cuota pendientes: cuál se valida después */
    #modalInscribirModulo .vc-orden-despues { padding: 7px 12px; font-size: 12px; color: #1e3c72; background: #eef2f9; border-top: 1px solid #dbe3f1; }
    #modalInscribirModulo .vc-orden-monto { font-size: 18px; font-weight: 600; color: var(--gp-primario); font-variant-numeric: tabular-nums; white-space: nowrap; }

    #modalInscribirModulo .vc-validar { background: #fff; border: 1px solid var(--gp-borde); border-radius: 0 0 6px 6px; margin-bottom: 14px; }
    #modalInscribirModulo .vc-campos {
        display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 12px; align-items: end;
        padding: 12px 14px; border-top: 1px solid var(--gp-borde);
    }
    #modalInscribirModulo .vc-campos .form-control { height: 34px; }
    #modalInscribirModulo .vc-input-numero { font-weight: 600; letter-spacing: .3px; }
    /* N° de voucher (largo - corto, voucher-partes.js): más compacto y más legible */
    #modalInscribirModulo .vc-campo .voucher-partes { max-width: 300px; }
    #modalInscribirModulo .vc-campo .voucher-partes .form-control {
        height: 32px; padding: 2px 10px; font-size: 15px; font-weight: 700; color: #111827;
        letter-spacing: .5px; border: 1px solid #9aa6bd; background: #fff;
    }
    #modalInscribirModulo .vc-campo .voucher-partes .form-control:focus { border-color: var(--gp-primario); box-shadow: 0 0 0 2px rgba(30, 60, 114, .15); }
    #modalInscribirModulo .vc-campo .voucher-partes .form-control::placeholder { font-weight: 400; color: #a0aec0; letter-spacing: 0; }
    #modalInscribirModulo .vc-campo .voucher-partes .vp-guion { height: 32px; padding: 0 6px; border-color: #9aa6bd; }
    #modalInscribirModulo .vc-campo .voucher-partes .input-group > .vp-corto { flex-basis: 72px; width: 72px; max-width: 72px; }
    #modalInscribirModulo .vc-campo .voucher-partes .vp-se-guarda { font-size: 11px; margin-top: 2px; }
    #modalInscribirModulo .vc-foto { display: flex; align-items: center; gap: 6px; }
    #modalInscribirModulo .vc-foto .btn { height: 34px; display: inline-flex; align-items: center; font-size: 12px; }
    #modalInscribirModulo .vc-foto .captura-foto-boton { margin-top: 0 !important; }

    /* Resumen que se confirma antes de guardar el voucher de la cuota (SweetAlert) */
    .vc-confirmar .swal2-title { font-size: 20px; }
    .vc-confirmar-tabla { width: 100%; font-size: 14px; text-align: left; margin-bottom: 10px; }
    .vc-confirmar-tabla th { color: #6c757d; font-weight: 500; padding: 5px 10px 5px 0; width: 38%; white-space: nowrap; }
    .vc-confirmar-tabla td { color: #212529; padding: 5px 0; border-bottom: 1px solid #edf0f4; }
    .vc-confirmar-tabla th label { font-weight: 600; color: #212529; }
    .vc-confirmar-input { height: 36px; font-weight: 600; max-width: 190px; border-color: #2a78d6; }
    .vc-confirmar-tabla tr:last-child td { border-bottom: 0; }
    .vc-confirmar-fecha { display: flex; gap: 8px; align-items: flex-start; text-align: left; font-size: 13px; padding: 8px 10px; border-radius: 6px; background: #f1f6fd; color: #23466e; }
    .vc-confirmar-fecha.is-hoy { background: #fff6dd; color: #6b4e00; }
    .vc-confirmar-fecha .fa { margin-top: 3px; }
    .vc-confirmar-foto { display: block; max-width: 100%; max-height: 220px; margin: 12px auto 0; border: 1px solid #e3e7ee; border-radius: 6px; }
    #modalInscribirModulo .vc-miniatura {
        flex: 0 0 34px; width: 34px; height: 34px; overflow: hidden;
        display: flex; align-items: center; justify-content: center;
        border: 1px dashed #c7cdd8; border-radius: 4px; background: var(--gp-fondo); color: #a0aec0; font-size: 14px;
    }
    #modalInscribirModulo .vc-miniatura.is-lleno { border-style: solid; border-color: var(--gp-borde); color: var(--gp-peligro); }
    #modalInscribirModulo .vc-miniatura img { width: 100%; height: 100%; object-fit: cover; cursor: zoom-in; }
    #modalInscribirModulo .vc-pie { display: flex; justify-content: flex-end; padding: 0 14px 12px; }
    #modalInscribirModulo .vc-pie .btn { font-weight: 600; padding: 6px 16px; }
    #modalInscribirModulo .vc-ver-foto { margin-left: 6px; font-size: 11.5px; white-space: nowrap; }
    @media (max-width: 767.98px) {
        #modalInscribirModulo .vc-campos { grid-template-columns: 1fr; }
        #modalInscribirModulo .vc-pie .btn { width: 100%; }
    }

    /* Voucher extraviado (cuotas y clínicas): caja con el motivo y lista de las órdenes
       que esperan su voucher (ordenpagomodulos.js, inscripcionmodulo.js, ordenpagoclinica.js).
       Misma paleta del modal: azul institucional, sin colores de alerta. */
    #modalInscribirModulo .vx-caja {
        margin: 0 14px 14px; border: 1px solid var(--gp-borde); border-left: 3px solid var(--gp-primario);
        border-radius: 6px; background: #fff; overflow: hidden;
    }
    #modalInscribirModulo .vx-caja-cab {
        padding: 8px 12px; background: var(--gp-primario-suave); border-bottom: 1px solid var(--gp-borde);
        font-size: 13px; font-weight: 600; color: var(--gp-primario);
    }
    #modalInscribirModulo .vx-caja-cuerpo { padding: 10px 12px 12px; }
    #modalInscribirModulo .vx-caja .vx-motivo { font-size: 13px; resize: vertical; }
    #modalInscribirModulo .vx-nota { margin-top: 6px; font-size: 12px; color: var(--gp-texto-2); line-height: 1.45; }
    #modalInscribirModulo .vx-aviso { margin-top: 6px; font-size: 12px; color: var(--gp-peligro); }
    #modalInscribirModulo .vx-pie { display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; }
    #modalInscribirModulo .vx-pie .btn { font-weight: 600; }
    /* Lista de órdenes con voucher por validar: en rojo y compacta (llama la atención) */
    #modalInscribirModulo .vx-lista { border: 1px solid #f5c2c2; border-left: 3px solid var(--gp-peligro); border-radius: 6px; background: #fff; margin-bottom: 12px; }
    #modalInscribirModulo .vx-lista-titulo { padding: 5px 12px; font-size: 11.5px; font-weight: 600; color: var(--gp-peligro); background: #fef2f2; border-bottom: 1px solid #f5c2c2; }
    #modalInscribirModulo .vx-lista-titulo span { color: #b45454; }
    #modalInscribirModulo .vx-item { display: flex; align-items: center; gap: 10px; padding: 6px 12px; }
    #modalInscribirModulo .vx-item + .vx-item { border-top: 1px solid #fbe0e0; }
    #modalInscribirModulo .vx-item-datos { flex: 1 1 auto; min-width: 0; }
    #modalInscribirModulo .vx-item-titulo { font-size: 12px; font-weight: 600; color: var(--gp-peligro); }
    #modalInscribirModulo .vx-item-meta { font-size: 11px; color: var(--gp-texto-2); }
    #modalInscribirModulo .vx-item-monto { font-size: 12.5px; font-weight: 600; color: var(--gp-peligro); white-space: nowrap; font-variant-numeric: tabular-nums; }
    /* El "danger" del tema es fucsia: el botón usa el mismo rojo de la lista */
    #modalInscribirModulo .vx-item .btn-registrar-extraviada {
        padding: 2px 10px; font-size: 11.5px; background: #fff;
        border: 1px solid var(--gp-peligro) !important; color: var(--gp-peligro) !important;
    }
    #modalInscribirModulo .vx-item .btn-registrar-extraviada:hover,
    #modalInscribirModulo .vx-item .btn-registrar-extraviada:focus { background: var(--gp-peligro) !important; color: #fff !important; box-shadow: none; }
    #modalInscribirModulo .gp-chip.is-extraviado { background: var(--gp-primario-suave); color: var(--gp-primario); }
    /* "Anular orden" y "Voucher extraviado": enlaces con fondo suave al pasar el mouse
       (el tema pintaba un fondo morado) */
    #modalInscribirModulo #btnAnularOrdenCuota,
    #modalInscribirModulo #clBtnAnular,
    #modalInscribirModulo .btn-abrir-extraviado {
        padding: 5px 10px; border-radius: 6px; font-weight: 500; text-decoration: none;
        transition: background-color .15s ease, color .15s ease;
    }
    #modalInscribirModulo .btn-abrir-extraviado { color: var(--gp-primario); }
    #modalInscribirModulo #btnAnularOrdenCuota:hover,
    #modalInscribirModulo #clBtnAnular:hover { background: #fef2f2 !important; color: var(--gp-peligro) !important; text-decoration: none; }
    #modalInscribirModulo .btn-abrir-extraviado:hover { background: var(--gp-primario-suave) !important; color: var(--gp-primario) !important; text-decoration: none; }
    #modalInscribirModulo #btnAnularOrdenCuota:focus, #modalInscribirModulo #btnAnularOrdenCuota:active,
    #modalInscribirModulo #clBtnAnular:focus, #modalInscribirModulo #clBtnAnular:active,
    #modalInscribirModulo .btn-abrir-extraviado:focus,
    #modalInscribirModulo .btn-abrir-extraviado:active { box-shadow: none !important; text-decoration: none; }
    #modalInscribirModulo .btn-abrir-extraviado:focus:not(:hover) { background: transparent !important; color: var(--gp-primario); }
    /* Tras el clic queda enfocado: al quitar el puntero el tema lo pintaba lila */
    #modalInscribirModulo #btnAnularOrdenCuota:focus:not(:hover),
    #modalInscribirModulo #clBtnAnular:focus:not(:hover) { background: transparent !important; color: var(--gp-peligro) !important; }
    /* "Eliminar" (solo ADM): igual que "Anular orden", siempre rojo */
    #modalInscribirModulo .btn-abrir-eliminar { padding: 5px 10px; border-radius: 6px; font-weight: 500; text-decoration: none; }
    #modalInscribirModulo .btn-abrir-eliminar:hover { background: #fef2f2 !important; color: var(--gp-peligro) !important; text-decoration: none; }
    #modalInscribirModulo .btn-abrir-eliminar:focus, #modalInscribirModulo .btn-abrir-eliminar:active { box-shadow: none !important; text-decoration: none; }
    #modalInscribirModulo .btn-abrir-eliminar:focus:not(:hover) { background: transparent !important; color: var(--gp-peligro) !important; }
    /* Caja para anular: el mismo formato que "Voucher por validar", con acento rojo */
    #modalInscribirModulo .vx-caja-anular { border-left-color: var(--gp-peligro); }
    #modalInscribirModulo .vx-caja-eliminar .vx-caja-cuerpo .vx-nota { color: #991b1b; }
    #modalInscribirModulo .vx-caja-anular .vx-caja-cab { background: #fef2f2; color: var(--gp-peligro); }

    /* Formulario de orden de clínica en pasos (ordenpagoclinica.js) */
    #modalInscribirModulo .cl-paso + .cl-paso { border-top: 1px solid var(--gp-borde); padding-top: 12px; }
    #modalInscribirModulo .cl-paso-titulo {
        display: flex; align-items: center; gap: 8px; margin-bottom: 10px;
        font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; color: var(--gp-primario);
    }
    #modalInscribirModulo .cl-paso-num {
        display: inline-flex; align-items: center; justify-content: center; width: 20px; height: 20px;
        border-radius: 50%; background: var(--gp-primario); color: #fff; font-size: 11px;
    }
    #modalInscribirModulo .cl-ayuda { display: block; margin-top: 4px; font-size: 11.5px; color: var(--gp-texto-2); }
    #modalInscribirModulo .btn-registrar-extraviada { white-space: nowrap; font-weight: 600; }
    /* Orden con voucher extraviado elegida para registrar su voucher */
    #modalInscribirModulo .vc-orden-cab.is-extraviada { border-left-color: var(--gp-primario); background: var(--gp-primario-suave); }

    /* Orden de pago de cuota (ordenpagomodulos.js): cabecera con la cuota, campos en
       dos columnas, factura y módulos en líneas plegables y un solo botón al pie */
    #modalInscribirModulo .op-form { background: #fff; border: 1px solid var(--gp-borde); border-radius: 6px; }
    #modalInscribirModulo .op-cab {
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
        padding: 10px 14px; border-bottom: 1px solid var(--gp-borde);
    }
    #modalInscribirModulo .op-cab.is-pendiente { border-left: 3px solid #f59e0b; border-radius: 6px 0 0 0; }
    #modalInscribirModulo .op-cab-titulo { font-size: 14px; font-weight: 600; color: var(--gp-texto); }
    #modalInscribirModulo .op-cab-titulo .gp-chip { margin-left: 6px; vertical-align: 1px; }
    #modalInscribirModulo .op-cab-meta { font-size: 12px; color: var(--gp-texto-2); margin-top: 1px; }
    #modalInscribirModulo .op-cab-monto { font-size: 18px; font-weight: 600; color: var(--gp-primario); font-variant-numeric: tabular-nums; white-space: nowrap; }
    #modalInscribirModulo .op-cuerpo { padding: 12px 14px 4px; }
    #modalInscribirModulo .op-cuerpo .form-group { margin-bottom: 12px; }
    #modalInscribirModulo .op-cuerpo .form-control { height: 34px; padding: 4px 10px; }
    #modalInscribirModulo .op-cuerpo .input-group .btn { height: 34px; padding: 0 10px; }
    #modalInscribirModulo .op-cuerpo .gp-monto-input { height: 34px; padding: 0 10px; border-radius: 6px; }
    #modalInscribirModulo .op-cuerpo .gp-monto-input input { font-size: 16px; width: 100%; }
    #modalInscribirModulo .op-atajos { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px; }
    #modalInscribirModulo .op-atajo {
        border: 1px solid var(--gp-borde); background: #fff; color: var(--gp-texto-2);
        border-radius: 4px; padding: 2px 8px; font-size: 11.5px; cursor: pointer;
    }
    #modalInscribirModulo .op-atajo:hover { border-color: var(--gp-primario); color: var(--gp-primario); }
    #modalInscribirModulo .op-atajo.is-activo { background: var(--gp-primario-suave); border-color: var(--gp-primario); color: var(--gp-primario); font-weight: 600; }
    #modalInscribirModulo .op-aviso-monto { margin-top: 6px; font-size: 12px; color: var(--gp-peligro); }

    /* Factura y módulos: una línea cada uno con "Cambiar" */
    #modalInscribirModulo .op-plegable { border-top: 1px solid var(--gp-borde); margin: 0 -14px; }
    #modalInscribirModulo .op-plegable-cab {
        width: 100%; display: flex; justify-content: space-between; align-items: center; gap: 10px;
        background: none; border: 0; padding: 8px 14px; text-align: left; font-size: 12.5px; color: var(--gp-texto-2); cursor: pointer;
    }
    #modalInscribirModulo .op-plegable-cab > span:first-child { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #modalInscribirModulo .op-plegable-cab strong { color: var(--gp-texto); font-weight: 600; }
    #modalInscribirModulo .op-plegable-accion { flex-shrink: 0; font-size: 12px; color: var(--gp-primario); font-weight: 600; }
    #modalInscribirModulo .op-plegable-cab.is-abierto .op-plegable-accion { color: var(--gp-texto-2); }
    #modalInscribirModulo .op-plegable-cuerpo { padding: 0 14px 12px; }

    #modalInscribirModulo .op-pie {
        display: flex; justify-content: flex-end; align-items: center; gap: 8px; flex-wrap: wrap;
        padding: 10px 14px; border-top: 1px solid var(--gp-borde); background: var(--gp-fondo); border-radius: 0 0 6px 6px;
    }
    #modalInscribirModulo .op-pie .btn { font-weight: 600; padding: 6px 16px; }
    #modalInscribirModulo .op-pie .btn-link { padding-left: 0; font-weight: 500; }
    @media (max-width: 575.98px) {
        #modalInscribirModulo .op-pie .btn-primary { width: 100%; }
    }
    #modalInscribirModulo .gp-monto-input {
        display: flex;
        align-items: center;
        border: 1px solid var(--gp-borde);
        border-radius: 8px;
        padding: 4px 12px;
        background: #fff;
    }
    #modalInscribirModulo .gp-monto-input:focus-within {
        border-color: var(--gp-primario);
        box-shadow: 0 0 0 3px rgba(30, 60, 114, .12);
    }
    #modalInscribirModulo .gp-monto-input span { font-weight: 600; color: var(--gp-texto-2); margin-right: 6px; }
    #modalInscribirModulo .gp-monto-input input {
        border: 0;
        outline: 0;
        width: 150px;
        font-size: 22px;
        font-weight: 600;
        color: var(--gp-primario);
        text-align: right;
        font-variant-numeric: tabular-nums;
        background: transparent;
    }
    #modalInscribirModulo .gp-monto-fijo {
        font-size: 22px;
        font-weight: 600;
        color: var(--gp-primario);
        font-variant-numeric: tabular-nums;
    }

    /* Orden pendiente */
    #modalInscribirModulo .gp-orden {
        border-left: 3px solid #f59e0b;
    }
    #modalInscribirModulo .gp-orden-fila {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
    }
    #modalInscribirModulo .gp-orden-num { font-weight: 600; }
    #modalInscribirModulo .gp-orden-meta { font-size: 12px; color: var(--gp-texto-2); margin-top: 2px; }
    #modalInscribirModulo .gp-orden-monto {
        font-size: 22px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        text-align: right;
    }
    #modalInscribirModulo .gp-orden .gp-actions {
        justify-content: flex-start;
        border-top: 1px solid var(--gp-borde);
        margin-top: 14px;
        padding-top: 14px;
    }
    #modalInscribirModulo .gp-estado-vacio {
        text-align: center;
        padding: 28px 16px;
        color: var(--gp-texto-2);
    }
    #modalInscribirModulo .gp-estado-vacio i { font-size: 28px; margin-bottom: 10px; display: block; }
    #modalInscribirModulo .gp-estado-vacio h6 { color: var(--gp-texto); font-weight: 600; margin-bottom: 4px; }
    #modalInscribirModulo .gp-estado-vacio.is-exito i { color: var(--gp-exito); }
    #modalInscribirModulo .gp-estado-vacio.is-alerta i { color: #f59e0b; }

    /* Chips de estado */
    #modalInscribirModulo .gp-chip {
        display: inline-block;
        padding: 2px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        background: var(--gp-fondo);
        color: var(--gp-texto-2);
    }
    #modalInscribirModulo .gp-chip.is-pendiente { background: var(--gp-alerta-suave); color: var(--gp-alerta); }
    #modalInscribirModulo .gp-chip.is-pagado { background: var(--gp-exito-suave); color: var(--gp-exito); }
    #modalInscribirModulo .gp-chip.is-rechazado { background: #fef2f2; color: var(--gp-peligro); }

    /* Mensajes dentro de las pestañas (orden pendiente, sin orden, etc.) */
    #modalInscribirModulo .gp-nota {
        display: flex;
        align-items: center;
        gap: 10px;
        border-radius: 8px;
        padding: 10px 14px;
        font-size: 13px;
        margin-bottom: 16px;
        background: var(--gp-primario-suave);
        color: var(--gp-primario);
    }
    #modalInscribirModulo .gp-nota.is-neutra { background: #fff; border: 1px dashed var(--gp-borde); color: var(--gp-texto-2); }
    #modalInscribirModulo .gp-nota.is-exito { background: var(--gp-exito-suave); color: var(--gp-exito); }
    #modalInscribirModulo .gp-nota.is-alerta { background: var(--gp-alerta-suave); color: var(--gp-alerta); }
    #modalInscribirModulo .gp-nota .btn { margin-left: auto; white-space: nowrap; }

    /* Tablas */
    #modalInscribirModulo .gp-table { font-size: 13px; }
    #modalInscribirModulo .gp-table thead th {
        background: var(--gp-fondo);
        border-top: 1px solid var(--gp-borde);
        border-bottom: 1px solid var(--gp-borde);
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: var(--gp-texto-2);
        padding: 8px 12px;
    }
    #modalInscribirModulo .gp-table td {
        border-top: 1px solid var(--gp-borde);
        padding: 10px 12px;
        vertical-align: middle;
    }
    #modalInscribirModulo .gp-table th:first-child,
    #modalInscribirModulo .gp-table td:first-child { padding-left: 20px; }
    #modalInscribirModulo .gp-table th:last-child,
    #modalInscribirModulo .gp-table td:last-child { padding-right: 20px; }
    #modalInscribirModulo .gp-table .text-right { font-variant-numeric: tabular-nums; }
    #modalInscribirModulo .gp-table td { white-space: nowrap; }
    #modalInscribirModulo .gp-vacio { text-align: center; color: var(--gp-texto-2); padding: 20px !important; white-space: normal; }

    /* Botones y enlaces con el color institucional (el tema usa otro primario) */
    #modalInscribirModulo a:not(.btn):not(.nav-link) { color: var(--gp-primario); }
    #modalInscribirModulo .btn-link { color: var(--gp-primario); }
    #modalInscribirModulo .btn-link.text-danger,
    #modalInscribirModulo .text-danger { color: var(--gp-peligro) !important; }
    #modalInscribirModulo .btn-primary {
        background: var(--gp-primario);
        border-color: var(--gp-primario);
        color: #fff;
    }
    #modalInscribirModulo .btn-primary:hover:not(:disabled),
    #modalInscribirModulo .btn-primary:focus {
        background: #16305c;
        border-color: #16305c;
        color: #fff;
    }
    #modalInscribirModulo .btn-primary:disabled { opacity: .45; }
    #modalInscribirModulo .btn-outline-secondary {
        border-color: var(--gp-borde);
        color: var(--gp-texto);
        background: #fff;
    }
    #modalInscribirModulo .btn-outline-secondary:hover { background: var(--gp-fondo); color: var(--gp-texto); }
    #modalInscribirModulo .gp-footer .btn-light { border: 1px solid var(--gp-borde); background: #fff; }

    #modalInscribirModulo .gp-footer {
        background: #fff;
        border-top: 1px solid var(--gp-borde);
        padding: 12px 24px;
    }

    @media (max-width: 575.98px) {
        #modalInscribirModulo .gp-header,
        #modalInscribirModulo .gp-top,
        #modalInscribirModulo .modal-body { padding-left: 16px; padding-right: 16px; }
        #modalInscribirModulo .gp-stats { grid-template-columns: 1fr; gap: 8px; }
        #modalInscribirModulo .gp-tabs { flex-wrap: nowrap; overflow-x: auto; }
        #modalInscribirModulo .gp-tabs .nav-link { white-space: nowrap; }
    }

    /* =========================================================
       Modal "Módulos inscritos" (prefijo mi-): mismo lenguaje que Gestión de Pagos.
       Acotado a #modalVerModulos. El contenido lo arma inscripcionmodulo.js.
       ========================================================= */
    #modalVerModulos {
        --mi-primario: #1e3c72;
        --mi-primario-suave: #eef2f9;
        --mi-texto: #1f2937;
        --mi-texto-2: #6b7280;
        --mi-borde: #e5e7eb;
        --mi-fondo: #f7f8fa;
        --mi-exito: #15803d;
        --mi-exito-suave: #ecfdf3;
        --mi-alerta: #b45309;
        --mi-alerta-suave: #fffbeb;
        --mi-peligro: #b91c1c;
        --mi-peligro-suave: #fef2f2;
        --mi-info: #1d4ed8;
        --mi-info-suave: #eff6ff;
    }
    #modalVerModulos .modal-content { border: 0; border-radius: 12px; overflow: hidden; color: var(--mi-texto); }
    #modalVerModulos .mi-header { background: var(--mi-primario); color: #fff; border: 0; padding: 18px 24px; align-items: flex-start; }
    #modalVerModulos .mi-eyebrow { display: block; font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: rgba(255,255,255,.65); margin-bottom: 2px; }
    #modalVerModulos .mi-header .modal-title { color: #fff; font-size: 18px; font-weight: 600; line-height: 1.3; }
    #modalVerModulos .mi-header-sub { font-size: 13px; color: rgba(255,255,255,.8); margin-top: 2px; }
    #modalVerModulos .mi-header .close { color: #fff; opacity: .7; text-shadow: none; margin: -6px -8px -6px auto; }
    #modalVerModulos .mi-header .close:hover { opacity: 1; }

    #modalVerModulos .modal-body { background: var(--mi-fondo); padding: 20px 24px; }
    #modalVerModulos .mi-cargando { text-align: center; color: var(--mi-texto-2); padding: 32px 0; font-size: 13px; }

    /* Resumen académico */
    #modalVerModulos .mi-stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; }
    #modalVerModulos .mi-stat { background: #fff; border: 1px solid var(--mi-borde); border-radius: 8px; padding: 10px 14px; }
    #modalVerModulos .mi-stat-label { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--mi-texto-2); }
    #modalVerModulos .mi-stat-valor { font-size: 20px; font-weight: 600; font-variant-numeric: tabular-nums; }
    #modalVerModulos .mi-stat.is-aprobado .mi-stat-valor { color: var(--mi-exito); }
    #modalVerModulos .mi-stat.is-reprobado .mi-stat-valor { color: var(--mi-peligro); }
    #modalVerModulos .mi-stat.is-promedio .mi-stat-valor { color: var(--mi-primario); }
    #modalVerModulos .mi-progreso { display: flex; align-items: center; gap: 10px; margin: 12px 0 16px; font-size: 12px; color: var(--mi-texto-2); }
    #modalVerModulos .mi-progreso .progress { flex: 1; height: 6px; border-radius: 3px; background: var(--mi-borde); }
    #modalVerModulos .mi-progreso .progress-bar { background: var(--mi-exito); }

    /* Tabla de módulos */
    #modalVerModulos .mi-tabla-wrap { background: #fff; border: 1px solid var(--mi-borde); border-radius: 8px; overflow: hidden; }
    #modalVerModulos .mi-tabla { width: 100%; margin: 0; font-size: 13px; }
    #modalVerModulos .mi-tabla thead th {
        position: sticky; top: 0; z-index: 1;
        background: var(--mi-primario-suave); color: var(--mi-primario);
        font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em;
        border: 0; border-bottom: 1px solid var(--mi-borde); padding: 10px 12px; white-space: nowrap;
    }
    #modalVerModulos .mi-tabla td { border: 0; border-bottom: 1px solid var(--mi-borde); padding: 10px 12px; vertical-align: middle; }
    #modalVerModulos .mi-tabla tbody tr:last-child td { border-bottom: 0; }
    #modalVerModulos .mi-tabla tbody tr:hover { background: #fafbfc; }
    #modalVerModulos .mi-num { color: var(--mi-texto-2); font-variant-numeric: tabular-nums; width: 1%; }
    #modalVerModulos .mi-codigo { display: block; font-size: 11px; font-weight: 600; letter-spacing: .05em; color: var(--mi-primario); text-transform: uppercase; }
    #modalVerModulos .mi-nombre { font-weight: 600; line-height: 1.35; }
    #modalVerModulos .mi-fechas { display: block; font-size: 12px; color: var(--mi-texto-2); margin-top: 2px; }
    #modalVerModulos .mi-docente { line-height: 1.35; }
    #modalVerModulos .mi-docente small { display: block; font-size: 11px; color: var(--mi-texto-2); }
    #modalVerModulos .mi-nota { font-size: 16px; font-weight: 600; font-variant-numeric: tabular-nums; }
    #modalVerModulos .mi-nota.is-aprobado { color: var(--mi-exito); }
    #modalVerModulos .mi-nota.is-reprobado { color: var(--mi-peligro); }

    /* Etiquetas suaves (estado del módulo, cuota y resultado) */
    #modalVerModulos .mi-tag { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; background: var(--mi-fondo); color: var(--mi-texto-2); border: 1px solid var(--mi-borde); }
    #modalVerModulos .mi-tag.is-exito { background: var(--mi-exito-suave); color: var(--mi-exito); border-color: #bbf7d0; }
    #modalVerModulos .mi-tag.is-peligro { background: var(--mi-peligro-suave); color: var(--mi-peligro); border-color: #fecaca; }
    #modalVerModulos .mi-tag.is-alerta { background: var(--mi-alerta-suave); color: var(--mi-alerta); border-color: #fde68a; }
    #modalVerModulos .mi-tag.is-info { background: var(--mi-info-suave); color: var(--mi-info); border-color: #bfdbfe; }
    #modalVerModulos .mi-sub { display: block; font-size: 11px; color: var(--mi-texto-2); margin-top: 2px; }

    #modalVerModulos .mi-vacio { text-align: center; color: var(--mi-texto-2); padding: 32px 16px; }
    #modalVerModulos .mi-vacio i { font-size: 28px; margin-bottom: 8px; display: block; }

    #modalVerModulos .mi-footer { background: #fff; border-top: 1px solid var(--mi-borde); padding: 12px 24px; justify-content: space-between; }
    #modalVerModulos .mi-leyenda { font-size: 12px; color: var(--mi-texto-2); }
    #modalVerModulos .mi-footer .btn-light { border: 1px solid var(--mi-borde); background: #fff; }

    @media (max-width: 991.98px) {
        #modalVerModulos .mi-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 575.98px) {
        #modalVerModulos .mi-header, #modalVerModulos .modal-body { padding-left: 16px; padding-right: 16px; }
        #modalVerModulos .mi-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    }

    /* =========================================================
       PÁGINA DE MATRICULADOS (prefijo mt-): filtros y lista.
       Mismo lenguaje visual que Programas, Reporte de Notas y Estudiantes.
       Las filas las arma InscripcionModuloControladores (badges con estilo
       en línea: por eso algunos ajustes llevan !important).
       ========================================================= */
    .mt {
        --mt-primario: #1e3c72;
        --mt-primario-suave: #eef2f9;
        --mt-texto: #1f2937;
        --mt-texto-2: #64748b;
        --mt-borde: #e3e7ef;
    }

    .mt-card {
        background: #fff;
        border: 1px solid var(--mt-borde);
        border-radius: 14px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, .05);
        overflow: hidden;
        margin-bottom: 18px;
    }
    .mt-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px 16px;
        padding: 18px 24px;
        border-bottom: 1px solid var(--mt-borde);
    }
    .mt-card-head h3 { font-size: 16px; font-weight: 700; margin: 0; color: var(--mt-texto); }
    .mt-card-head h3 i { color: var(--mt-primario); margin-right: 4px; }
    .mt-card-head p { font-size: 12.5px; color: var(--mt-texto-2); margin: 3px 0 0; }
    .mt-card-head .btn-abrir-panel { height: 40px; display: inline-flex; align-items: center; gap: 6px; padding: 0 16px; }
    .mt-card-body { padding: 20px 24px; }

    .mt-label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: var(--mt-texto);
        margin-bottom: 6px;
    }
    .mt-label i { color: var(--mt-primario); width: 14px; }
    .mt .btn-abrir-panel.btn-block { height: 38px; display: flex; align-items: center; justify-content: center; gap: 6px; }

    /* ---------- Tabla ---------- */
    .mt-tabla {
        margin-bottom: 0;
        font-size: 13px;
        border: 1px solid var(--mt-borde);
        border-radius: 10px;
        border-collapse: separate;
        border-spacing: 0;
        overflow: hidden;
    }
    .mt-tabla thead th {
        background: #f8fafc;
        color: var(--mt-texto-2);
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .4px;
        border-top: 0;
        border-bottom: 1px solid var(--mt-borde);
        vertical-align: middle;
        padding: 12px 10px;
    }
    .mt-tabla td {
        vertical-align: middle;
        border-color: #eef1f6;
        color: var(--mt-texto);
        padding: 11px 10px;
    }
    .mt-tabla tbody tr { transition: background-color .15s ease; }
    .mt-tabla tbody tr:hover { background-color: #f8fafc; }

    /* Etiquetas de la fila (tipo de pago, estado): pastillas suaves */
    .mt-tabla .badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px !important;
        border-radius: 999px;
        font-size: 11px !important;
        font-weight: 600;
    }
    .mt-tabla .badge-success { background: #e7f6ee; color: #2f855a; }
    .mt-tabla .badge-warning { background: #fff6e0; color: #b7791f; }
    .mt-tabla .badge-danger  { background: #fdecec; color: #c53030; }
    .mt-tabla .badge-info,
    .mt-tabla .badge-primary { background: var(--mt-primario-suave); color: var(--mt-primario); }
    /* Versión del programa junto a su nombre (fila de la tabla) */
    .mt-version {
        display: inline-block; margin-left: 4px; padding: 0 6px; border-radius: 8px;
        background: #eef2f9; color: #1e3c72; font-size: 11px; font-weight: 600; white-space: nowrap;
    }
    /* Código del programa, pequeño y gris, en la lista del filtro Programa */
    .mt-opcion-codigo { display: block; font-size: 11px; color: #94a3b8; }
    .select2-results__option--highlighted .mt-opcion-codigo { color: inherit; opacity: .85; }

    /* Menú de acciones de cada fila */
    .dropdown-menu {
        border: 1px solid var(--mt-borde, #e3e7ef);
        border-radius: 10px;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .12);
        padding: 6px;
    }
    .dropdown-item {
        border-radius: 6px;
        padding: 8px 14px;
        font-size: 13px;
    }
    .dropdown-item:hover { background-color: #eef2f9; color: #1e3c72; }
    .dropdown-item i { width: 20px; margin-right: 8px; color: #1e3c72; }

    /* Menú de acciones de la tabla: compacto (filas bajas, etiquetas cortas) */
    .mt-acciones { min-width: 0; width: max-content; padding: 4px; font-size: 12.5px; }
    .mt-acciones .dropdown-item { padding: 5px 10px; font-size: 12.5px; line-height: 1.3; }
    .mt-acciones .dropdown-item i { width: 16px; margin-right: 6px; text-align: center; }
    .mt-acciones .dropdown-divider { margin: 3px 0; }
    .mt-acciones .btn-marcar-abandono[data-nuevo-estado="ABANDONO"],
    .mt-acciones .btn-marcar-abandono[data-nuevo-estado="ABANDONO"] i { color: #c53030; }
    .mt-acciones .btn-marcar-abandono[data-nuevo-estado="ACTIVO"],
    .mt-acciones .btn-marcar-abandono[data-nuevo-estado="ACTIVO"] i { color: #2f855a; }

    .btn-gestionar-pagos { white-space: nowrap; }
    /* Órdenes de pago del estudiante (fuera del menú ⚙): azul institucional, contorno */
    .mt-btn-ordenes {
        white-space: nowrap; background: #fff; color: #1e3c72; border: 1px solid #1e3c72;
    }
    .mt-btn-ordenes:hover, .mt-btn-ordenes:focus { background: #1e3c72; color: #fff; text-decoration: none; }

    /* Tabla compacta (2026-12-04): nombre del estudiante en una sola línea y columnas
       angostas; la columna Programa toma el espacio que sobra */
    .mt-tabla td { padding: 8px 7px; }
    .mt-tabla thead th { padding: 10px 7px; }
    .mt-tabla .mt-col-estudiante { white-space: nowrap; }
    .mt-tabla .mt-nombre { font-size: 12.5px; }
    .mt-tabla .mt-ci { display: block; color: #94a3b8; font-size: 11px; }
    .mt-tabla .mt-col-chica { font-size: 12px; white-space: nowrap; }
    .mt-tabla td:nth-child(3) { font-size: 12px; line-height: 1.35; }
    .mt-tabla .badge { padding: 3px 8px !important; font-size: 10.5px !important; white-space: nowrap; }
    .mt-tabla .btn-group > .btn { padding: 4px 8px; font-size: 12px; }
    .mt-tabla .mt-requisitos { padding: 3px 8px; font-size: 11.5px; }

    /* Observaciones del estudiante: botón de la fila (el número = pendientes) */
    .mt-btn-observaciones { position: relative; background: #fff; color: #64748b; border: 1px solid #cbd5e1; }
    .mt-btn-observaciones.tiene-pendientes { color: #b45309; border-color: #f59e0b; background: #fffbeb; }
    .mt-btn-observaciones:hover, .mt-btn-observaciones:focus { background: #0f6674; border-color: #0f6674; color: #fff; }
    .mt-obs-num { position: absolute; top: -7px; right: -7px; min-width: 17px; height: 17px; padding: 0 4px; border-radius: 9px;
                  background: #dc2626; color: #fff; font-size: 10px; font-weight: 700; line-height: 17px; z-index: 2; }
    .mt-card-head-botones { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }

    /* Ventana de observaciones (prefijo ob-) */
    .ob-nueva { background: #f8fafc; border: 1px solid #e3e7ef; border-radius: 10px; padding: 12px; margin-bottom: 14px; }
    .ob-tipos { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
    .ob-tipos label { margin: 0; cursor: pointer; }
    .ob-tipos input { position: absolute; opacity: 0; }
    .ob-tipos span { display: inline-block; border: 1px solid #cbd5e1; border-radius: 20px; padding: 4px 12px; font-size: 12.5px; font-weight: 600; color: #475569; background: #fff; }
    .ob-tipos input:checked + span { background: #1e3c72; border-color: #1e3c72; color: #fff; }
    .ob-tipos span:hover { background: #0f6674; border-color: #0f6674; color: #fff; }
    .ob-nueva textarea { resize: vertical; min-height: 70px; font-size: 13px; }
    .ob-nueva-pie { display: flex; justify-content: space-between; align-items: center; margin-top: 8px; font-size: 11.5px; color: #94a3b8; }
    .ob-lista { max-height: 380px; overflow-y: auto; }
    .ob-item { border: 1px solid #e3e7ef; border-left: 4px solid #f59e0b; border-radius: 8px; padding: 10px 12px; margin-bottom: 8px; background: #fff; }
    .ob-item.resuelta { border-left-color: #22c55e; background: #fbfdfb; }
    .ob-item-cab { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; font-size: 11.5px; color: #64748b; margin-bottom: 4px; }
    .ob-chip { font-size: 10.5px; font-weight: 700; padding: 1px 8px; border-radius: 10px; background: #eef2f9; color: #1e3c72; }
    .ob-chip.pendiente { background: #fef3c7; color: #92400e; }
    .ob-chip.resuelta { background: #dcfce7; color: #166534; }
    .ob-detalle { font-size: 13px; color: #1f2937; white-space: pre-line; }
    .ob-solucion { margin-top: 6px; font-size: 12px; color: #166534; background: #f0fdf4; border-radius: 6px; padding: 5px 8px; white-space: pre-line; }
    .ob-acciones { margin-left: auto; display: flex; gap: 4px; }
    .ob-acciones button { border: 1px solid #cbd5e1; background: #fff; border-radius: 6px; font-size: 11.5px; padding: 2px 8px; color: #334155; }
    .ob-acciones button:hover { background: #0f6674; border-color: #0f6674; color: #fff; }
    .ob-acciones button.ob-eliminar:hover { background: #c53030; border-color: #c53030; }
    .ob-vacio { text-align: center; color: #94a3b8; padding: 18px; font-size: 13px; }

    /* ---------- Ventanas secundarias (detalles, módulos, foto, plan grupal) ---------- */
    .mt-modal-head {
        background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
        border-bottom: 0;
    }
    .mt-modal-head .modal-title,
    .mt-modal-head .modal-title i { color: #fff !important; font-weight: 700; }
    .mt-modal-head .close,
    .mt-modal-head .close span { color: #fff !important; opacity: .9; text-shadow: none; }
    #modalVerDetalles .modal-content,
    #modalVerModulos .modal-content,
    #modalFotoVoucher .modal-content { border: 0; border-radius: 14px; overflow: hidden; }

    /* N° de voucher sobre la foto (visor grande y vista previa) para comparar */
    .fv-numero {
        display: flex; align-items: center; justify-content: center; gap: 8px; flex-wrap: wrap;
        margin-bottom: 12px; padding: 8px 14px; border-radius: 10px;
        background: #eef2f9; color: #1e3c72; font-size: 13px;
    }
    .fv-numero strong { font-size: 20px; letter-spacing: .5px; font-variant-numeric: tabular-nums; }
    .fv-numero.is-vacio { background: #fff6e0; color: #b7791f; }

    .modal-header.bg-primary {
        background-color: #1e3c72 !important;
    }

    #detallesModulo {
        background-color: #f8f9fa;
        border-left: 4px solid #1e3c72;
    }

    /* Modal Ver Detalles: cabecera del estudiante y secciones Contacto / Programa / Matrícula */
    #modalVerDetalles .alert-info {
        background: #eef2f9;
        border: 0;
        border-left: 4px solid #1e3c72;
        border-radius: 10px;
        color: #1f2937;
    }
    /* Etiquetas del detalle (estado, tipo de pago): pastillas suaves como en la tabla */
    #modalVerDetalles .badge { padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; }
    #modalVerDetalles .badge-success { background: #e7f6ee; color: #2f855a; }
    #modalVerDetalles .badge-warning { background: #fff6e0; color: #b7791f; }
    #modalVerDetalles .badge-danger  { background: #fdecec; color: #c53030; }

    #modalVerDetalles .detalle-seccion {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        color: #1e3c72;
        border-bottom: 1px solid #e3e7ef;
        padding-bottom: 6px;
        margin: 16px 0 10px;
    }
    #modalVerDetalles .detalle-label {
        display: block;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .3px;
        color: #64748b;
        margin-bottom: 0;
    }
    #modalVerDetalles .detalle-valor {
        margin-bottom: 10px;
        color: #1f2937;
    }

    /* Badge para mostrar información */
    .badge-custom {
        padding: 5px 12px;
        border-radius: 15px;
        font-size: 11px;
        font-weight: 500;
    }

    @media (max-width: 767.98px) {
        .mt-card-head { flex-direction: column; align-items: flex-start; }
        .mt-card-head, .mt-card-body { padding-left: 16px; padding-right: 16px; }
    }

    /* ====================================
       ESTILOS PARA TARJETAS DE MÓDULOS
       ==================================== */
    .modulos-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 12px;
        max-height: 500px;
        overflow-y: auto;
        padding: 10px;
        background: #f8f9fa;
        border-radius: 8px;
    }

    .modulo-card {
        background: white;
        border: 2px solid #ddd;
        border-radius: 8px;
        padding: 10px;
        cursor: pointer;
        transition: all 0.3s ease;
        position: relative;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
    }

    .modulo-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
    }

    /* Tarjeta de módulo PAGADO (verde) */
    .modulo-card.pagado {
        border-color: #28a745;
        background: linear-gradient(135deg, #d4edda 0%, #f1f9f4 100%);
        cursor: default;
    }

    .modulo-card.pagado::before {
        content: "✓";
        position: absolute;
        top: 8px;
        right: 8px;
        background: #28a745;
        color: white;
        width: 24px;
        height: 24px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 14px;
    }

    .modulo-card.pagado:hover {
        transform: none;
        cursor: not-allowed;
    }

    /* Tarjeta de módulo PENDIENTE (rojo) */
    .modulo-card.pendiente {
        border-color: #dc3545;
        background: linear-gradient(135deg, #f8d7da 0%, #fff5f5 100%);
    }

    .modulo-card.pendiente::before {
        content: "!";
        position: absolute;
        top: 8px;
        right: 8px;
        background: #dc3545;
        color: white;
        width: 24px;
        height: 24px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 16px;
    }

    .modulo-card.pendiente:hover {
        border-color: #bd2130;
        background: linear-gradient(135deg, #f5c6cb 0%, #ffe0e3 100%);
    }

    /* Tarjeta seleccionada */
    .modulo-card.seleccionado {
        border-color: #007bff;
        background: linear-gradient(135deg, #cce5ff 0%, #e7f3ff 100%);
        box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.3);
    }

    .modulo-card-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 8px;
    }

    .modulo-card-codigo {
        background: #1e3c72;
        color: white;
        padding: 3px 8px;
        border-radius: 4px;
        font-size: 11px;
        font-weight: bold;
    }

    .modulo-card-titulo {
        font-size: 13px;
        font-weight: 600;
        color: #333;
        margin: 8px 0;
        padding-right: 30px;
        line-height: 1.2;
        min-height: 32px;
    }

    .modulo-card-docente {
        font-size: 11px;
        color: #666;
        margin-top: 6px;
        padding: 4px 0;
    }

    .modulo-card-docente i {
        color: #1e3c72;
        margin-right: 4px;
    }

    /* Información de pago (solo en tarjetas pagadas) */
    .modulo-card-pago-info {
        margin-top: 8px;
        padding: 6px;
        background: rgba(40, 167, 69, 0.1);
        border-radius: 4px;
        font-size: 10px;
    }

    .modulo-card-pago-info p {
        margin: 2px 0;
        color: #155724;
    }

    /* Scroll personalizado */
    .modulos-grid::-webkit-scrollbar {
        width: 8px;
    }

    .modulos-grid::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 10px;
    }

    .modulos-grid::-webkit-scrollbar-thumb {
        background: #1e3c72;
        border-radius: 10px;
    }

    .modulos-grid::-webkit-scrollbar-thumb:hover {
        background: #5568d3;
    }

    /* Responsive para tarjetas */
    @media (max-width: 768px) {
        .modulos-grid {
            grid-template-columns: 1fr;
            gap: 10px;
        }

        .modulo-card-titulo {
            font-size: 14px;
        }
    }

    /* Checkbox en tarjetas */
    .modulo-checkbox {
        pointer-events: none;
    }

    .modulo-card.seleccionable {
        cursor: pointer;
    }

    /* Filtros en una sola fila alineada abajo: Programa toma el espacio libre y
       Sede, Estado y Requisitos quedan compactos (en celular pasan a otra línea) */
    .mt-filtros {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 12px 16px;
    }
    .mt-filtro { min-width: 0; }
    .mt-filtro-sede { flex: 0 0 180px; }
    .mt-filtro-grado { flex: 0 0 190px; }
    .mt-filtro-programa { flex: 1 1 280px; }
    .mt-filtro-estado { flex: 0 0 140px; }
    .mt-filtro-requisitos { flex: 0 0 150px; }
    .mt-filtro-titulacion { flex: 0 0 150px; }
    .mt-filtro-boton { flex: 0 0 auto; }
    /* A la vista: Sede, Grado, Programa, Estado, Más filtros y Limpiar. Debajo (plegados):
       Requisitos y Titulación. Se ordena con "order" para no mover los controles. */
    .mt-filtro-sede { order: 1; }
    .mt-filtro-grado { order: 2; }
    .mt-filtro-programa { order: 3; }
    .mt-filtro-estado { order: 4; }
    .mt-filtro-mas { order: 5; flex: 0 0 auto; }
    .mt-filtro-boton { order: 6; }
    .mt-filtros-salto { order: 7; flex-basis: 100%; height: 0; }
    .mt-filtro-secundario { order: 8; }
    .mt-filtros:not(.con-secundarios) .mt-filtro-secundario,
    .mt-filtros:not(.con-secundarios) .mt-filtros-salto { display: none; }
    .mt-filtros-activos {
        display: inline-block; min-width: 18px; padding: 0 5px; margin-left: 4px;
        border-radius: 9px; background: #0f6674; color: #fff; font-size: 11px; line-height: 18px;
    }
    #btnMasFiltros[aria-expanded="true"] { background: #e7f1f3; }
    @media (max-width: 575px) {
        .mt-filtro-mas { flex-basis: 100%; }
        .mt-filtro-mas .btn { width: 100%; }
        .mt-filtro-sede, .mt-filtro-grado, .mt-filtro-programa, .mt-filtro-boton { flex-basis: 100%; }
        .mt-filtro-estado, .mt-filtro-requisitos, .mt-filtro-titulacion { flex: 1 1 0; }
        .mt-filtro-boton .btn { width: 100%; }
    }

    /* Estilos para Select2 */
    .select2-container {
        width: 100% !important;
        display: block !important;
    }

    .select2-container--default .select2-selection--single {
        height: 38px !important;
        border: 1px solid #ced4da !important;
        border-radius: 0.25rem !important;
        padding: 0 !important;
        display: flex !important;
        align-items: center !important;
        background-color: #fff !important;
    }

    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px !important;
        /* El bundle del tema le pone padding vertical propio a este mismo
           elemento; hay que anular los cuatro lados (no solo left/right)
           para que no se siga sumando y el texto no se salga de la caja. */
        padding: 0 28px 0 12px !important;
        color: #495057 !important;
        font-size: 14px !important;
        display: block !important;
    }

    .select2-container--default .select2-selection--single .select2-selection__arrow {
        /* El bundle del tema posiciona esta flecha con "top: 50%" sin
           transform, así que un top fijo la deja corrida hacia arriba;
           top+translateY(-50%) la centra sin importar el alto real de la caja. */
        top: 50% !important;
        transform: translateY(-50%) !important;
        height: auto !important;
        right: 5px !important;
    }

    .select2-dropdown {
        border: 1px solid #ced4da !important;
        border-radius: 0.25rem !important;
        box-shadow: 0 4px 8px rgba(0,0,0,0.15) !important;
        background-color: #fff !important;
    }

    .select2-container--default .select2-results__option--highlighted[aria-selected] {
        background-color: #1e3c72 !important;
        color: white !important;
    }
    /* =========================================================
       REQUISITOS DE MATRICULACIÓN (prefijo rq- y .mt-requisitos)
       ========================================================= */
    /* Celda de la tabla: pastilla que abre la ventana de requisitos */
    .mt-requisitos {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border: 1px solid transparent;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .mt-requisitos.is-completo { background: #e7f6ee; color: #2f855a; }
    .mt-requisitos.is-pendiente { background: #fff6e0; color: #b7791f; }
    .mt-requisitos:hover { border-color: currentColor; box-shadow: 0 2px 6px rgba(15, 23, 42, .1); }
    /* Debajo de la pastilla: certificados para la titulación (solo programas concluidos) */
    .mt-titulacion {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin-top: 4px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }
    .mt-titulacion.is-completo { color: #2f855a; }
    .mt-titulacion.is-pendiente { color: #c05621; }
    a.mt-titulacion:hover { text-decoration: underline; }

    #modalRequisitos .modal-content { border: 0; border-radius: 14px; overflow: hidden; }
    .rq-barra { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
    .rq-contador { font-size: 13px; color: #b7791f; }
    .rq-contador.is-completo { color: #2f855a; }
    .rq-lista { display: flex; flex-direction: column; gap: 8px; }
    .rq-item {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr);
        align-items: center;
        gap: 6px 14px;
        padding: 10px 14px;
        border: 1px solid #e3e7ef;
        border-radius: 12px;
        background: #fff;
        transition: background-color .15s ease, border-color .15s ease;
    }
    .rq-item.is-entregado { background: #f3faf6; border-color: #c6e9d4; }
    /* Requisito que se cobra: botón a su orden de pago (debajo del nombre) */
    .rq-orden { grid-column: 1 / -1; justify-self: start; margin-left: 32px; padding: 3px 10px; font-size: 12px; font-weight: 600;
                border: 1px solid #e0b252; border-radius: 999px; background: #fdf6e3; color: #8a5a00; cursor: pointer; }
    .rq-orden.is-pendiente { border-color: #0f6674; background: #e6f2f4; color: #0f6674; }
    .rq-orden:hover { background: #0f6674; border-color: #0f6674; color: #fff; }
    .rq-check { display: flex; align-items: center; gap: 10px; margin: 0; cursor: pointer; }
    .rq-check input { position: absolute; opacity: 0; pointer-events: none; }
    .rq-caja {
        width: 22px;
        height: 22px;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 2px solid #cbd5e1;
        border-radius: 6px;
        background: #fff;
        color: transparent;
        font-size: 11px;
        transition: all .15s ease;
    }
    .rq-check input:checked + .rq-caja { background: #2f855a; border-color: #2f855a; color: #fff; }
    .rq-check input:focus-visible + .rq-caja { box-shadow: 0 0 0 3px rgba(30, 60, 114, .2); }
    .rq-nombre { font-size: 13.5px; font-weight: 600; color: #1f2937; }
    .rq-nombre small { color: #64748b; font-weight: 500; }
    .rq-datos { display: flex; gap: 8px; }
    .rq-datos .rq-fecha { max-width: 160px; }
    .rq-datos .form-control { height: 36px; font-size: 13px; border-radius: 8px; border: 1px solid #d8dde8; }
    .rq-registro { grid-column: 1 / -1; font-size: 11.5px; color: #64748b; padding-left: 32px; }
    .rq-ayuda { margin: 14px 0 0; padding: 10px 14px; background: #eef2f9; border-radius: 10px; font-size: 12.5px; color: #334155; }
    .rq-ayuda i { color: #1e3c72; margin-right: 4px; }
    .rq-vacio { text-align: center; padding: 24px; color: #64748b; }

    @media (max-width: 767.98px) {
        .rq-item { grid-template-columns: 1fr; }
        .rq-datos { flex-direction: column; }
        .rq-datos .rq-fecha { max-width: none; }
    }

</style>
  <!-- Header móvil: botón para desplegar el menú lateral en pantallas pequeñas -->
  <div id="kt_header_mobile" class="kt-header-mobile kt-header-mobile--fixed">
    <div class="kt-header-mobile__logo">
      <a href="panel">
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

	<?php
			$NavBar = new FuncionesControladores();
			$NavBar -> NavBarControlador();
		?>
        <button class="kt-aside-close " id="kt_aside_close_btn"><i class="la la-close"></i></button>
		<?php
			$Sidebar = new FuncionesControladores();
			$Sidebar -> SidebarControlador();
		?>

<!-- Content -->
<div class="kt-content kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor" id="kt_content">

    <!-- Subheader -->
    <div class="kt-subheader kt-grid__item" id="kt_subheader">
      <div class="kt-container">
        <div class="kt-subheader__main">
          <h2>MATRICULADOS</h2>
          <span class="kt-subheader__separator kt-hidden"></span>
          <div class="kt-subheader__breadcrumbs">
            <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
            <span class="kt-subheader__breadcrumbs-separator"></span>
            <a href="#" class="kt-subheader__breadcrumbs-link">
              <h3>ESTUDIANTES MATRICULADOS</h3>
            </a>
          </div>
        </div>
        <div class="kt-subheader__toolbar">
          <div class="kt-subheader__wrapper">
            <div id="lafecha" style="font-size:13pt"></div>
          </div>
        </div>
      </div>
    </div>

    <div class="kt-container kt-container--fluid kt-grid__item kt-grid__item--fluid">
      <div class="mt">

        <!-- Filtros -->
        <div class="mt-card">
            <div class="mt-card-head">
                <div>
                    <h3><i class="fa fa-filter"></i> Filtrar matriculados</h3>
                    <p>Elija sede, grado y programa. Requisitos y titulación están en <strong>Más filtros</strong>.</p>
                </div>
            </div>
            <div class="mt-card-body">
                <div class="mt-filtros">
                    <div class="mt-filtro mt-filtro-sede">
                        <label class="mt-label" for="selectSedeFiltro"><i class="fa fa-map-marker-alt"></i> Sede</label>
                        <select class="form-control select2-uniforme" id="selectSedeFiltro" style="width: 100%;">
                            <option value="">Todas las sedes...</option>
                            <?php
                            require_once 'modelos/programa.modelo.php';
                            $sedesMatriculados = ProgramasModelos::ListarSedesModelo();
                            foreach ($sedesMatriculados as $sedeOpcion) {
                                $sedeValor = htmlspecialchars($sedeOpcion, ENT_QUOTES);
                                echo '<option value="' . $sedeValor . '">' . $sedeValor . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <?php $programas = ProgramasModelos::ListaProgramaModelo(); ?>
                    <div class="mt-filtro mt-filtro-grado">
                        <label class="mt-label" for="selectGradoFiltro"><i class="fa fa-graduation-cap"></i> Grado académico</label>
                        <select class="form-control select2-uniforme" id="selectGradoFiltro" style="width: 100%;">
                            <option value="">Todos los grados...</option>
                            <?php
                            // Grados de los programas registrados (Especialidad, Maestría, Diplomado...)
                            $gradosMatriculados = array_unique(array_filter(array_map(function ($p) {
                                return trim($p['GradoAcademico'] ?? '');
                            }, $programas)));
                            sort($gradosMatriculados);
                            foreach ($gradosMatriculados as $gradoOpcion) {
                                $gradoValor = htmlspecialchars($gradoOpcion, ENT_QUOTES);
                                echo '<option value="' . $gradoValor . '">' . $gradoValor . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mt-filtro mt-filtro-programa">
                        <label class="mt-label" for="selectProgramaFiltro"><i class="fa fa-university"></i> Programa</label>
                        <select class="form-control select2-uniforme" id="selectProgramaFiltro" style="width: 100%;">
                            <option value="">Todos los programas...</option>
                            <?php
                            foreach ($programas as $prog) {
                                $programaID = htmlspecialchars($prog['ProgramaID'] ?? '', ENT_QUOTES);
                                $nombrePrograma = htmlspecialchars($prog['NombrePrograma'] ?? '', ENT_QUOTES);
                                $codigo = htmlspecialchars($prog['Codigo'] ?? '', ENT_QUOTES);
                                $grado = htmlspecialchars($prog['GradoAcademico'] ?? '', ENT_QUOTES);
                                $sedePrograma = htmlspecialchars($prog['Sede'] ?? '', ENT_QUOTES);
                                $versionPrograma = htmlspecialchars(($prog['Version'] ?? '') ?: 'V-1', ENT_QUOTES);

                                // Se ve el nombre y la versión; el código va pequeño en la lista (select2)
                                echo '<option value="' . $programaID . '" data-grado="' . $grado . '" data-sede="' . $sedePrograma . '" data-codigo="' . $codigo . '">';
                                echo htmlspecialchars(EtiquetaPrograma($prog, $programas), ENT_QUOTES);
                                echo '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mt-filtro mt-filtro-estado">
                        <label class="mt-label" for="selectEstadoFiltro"><i class="fa fa-user-check"></i> Estado</label>
                        <select class="form-control select2-uniforme" id="selectEstadoFiltro" style="width: 100%;">
                            <option value="ACTIVO" selected>Activos</option>
                            <option value="ABANDONO">Abandonos</option>
                            <option value="TODOS">Todos</option>
                        </select>
                    </div>
                    <div class="mt-filtro mt-filtro-requisitos mt-filtro-secundario">
                        <label class="mt-label" for="selectRequisitosFiltro"><i class="fa fa-clipboard-check"></i> Requisitos</label>
                        <select class="form-control select2-uniforme" id="selectRequisitosFiltro" style="width: 100%;">
                            <option value="" selected>Todos</option>
                            <option value="INCOMPLETOS">Incompletos</option>
                            <option value="COMPLETOS">Completos</option>
                        </select>
                    </div>
                    <div class="mt-filtro mt-filtro-titulacion mt-filtro-secundario" title="Certificados para la titulación (solo programas concluidos)">
                        <label class="mt-label" for="selectTitulacionFiltro"><i class="fa fa-graduation-cap"></i> Titulación</label>
                        <select class="form-control select2-uniforme" id="selectTitulacionFiltro" style="width: 100%;">
                            <option value="" selected>Todos</option>
                            <option value="LISTOS">Listos</option>
                            <option value="FALTAN">Les faltan</option>
                        </select>
                    </div>
                    <!-- Requisitos y titulación se usan menos: quedan plegados en
                         "Más filtros" (el número dice cuántos están en uso) -->
                    <div class="mt-filtro mt-filtro-mas">
                        <button type="button" class="btn btn-abrir-panel" id="btnMasFiltros" aria-expanded="false" aria-controls="mtFiltrosSecundarios">
                            <i class="fa fa-sliders-h"></i> Más filtros <span class="mt-filtros-activos" id="mtFiltrosActivos" hidden></span>
                        </button>
                    </div>
                    <div class="mt-filtro mt-filtro-boton">
                        <button type="button" class="btn btn-abrir-panel btn-block" id="btnLimpiarFiltro">
                            <i class="fa fa-times"></i> Limpiar filtros
                        </button>
                    </div>
                    <!-- Salto de línea: los filtros de "Más filtros" van en la fila de abajo -->
                    <div class="mt-filtros-salto" id="mtFiltrosSecundarios" aria-hidden="true"></div>
                </div>
            </div>
        </div>

        <!-- Tabla de Estudiantes Matriculados -->
        <div class="mt-card">
            <div class="mt-card-head">
                <div>
                    <h3><i class="fa fa-user-graduate"></i> Estudiantes matriculados</h3>
                    <p>Para cobrar una cuota o clínica pulse <strong>Orden</strong> en la fila del estudiante; <i class="fa fa-comment-dots"></i> anota una observación.</p>
                </div>
                <div class="mt-card-head-botones">
                <!-- Lista de asistencia de un módulo (llega elegido el programa del filtro) -->
                <button type="button" class="btn btn-outline-primary btn-abrir-panel" data-lista-asistencia data-programa-desde="#selectProgramaFiltro" title="PDF para firmar la asistencia de un módulo">
                    <i class="fa fa-clipboard-list"></i> Lista de asistencia
                </button>
                <?php if (in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC'], true)): ?>
                <!-- Informe de observaciones con los filtros de arriba (Reportes PDF) -->
                <button type="button" class="btn btn-outline-primary btn-abrir-panel" id="btnInformeObservaciones" title="PDF con las observaciones de los estudiantes, según los filtros de arriba">
                    <i class="fa fa-comment-dots"></i> Informe de observaciones
                </button>
                <?php endif; ?>
                <?php if (EnlacesControladores::PuedeVerPagina($_SESSION['Tipo'] ?? '', 'certificadocalificaciones')): ?>
                <!-- Acceso directo a Certificados (el AUX no los ve: no tiene esas páginas) -->
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-primary btn-abrir-panel dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-certificate"></i> Certificados
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
                        <a class="dropdown-item" href="certificadocalificaciones"><i class="fa fa-file-alt"></i> Certificado de Calificaciones</a>
                        <a class="dropdown-item" href="certificadohistorialacademico"><i class="fa fa-file-alt"></i> Historial Académico</a>
                        <a class="dropdown-item" href="certificadoaprobacionmonografia"><i class="fa fa-file-alt"></i> Aprobación Programa de Posgrado</a>
                        <a class="dropdown-item" href="certificadomediomagnetico"><i class="fa fa-file-alt"></i> Medio Magnético</a>
                        <a class="dropdown-item" href="certificadorevision"><i class="fa fa-file-alt"></i> Certificado de Revisión</a>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="registrodocumentos"><i class="fa fa-folder-open"></i> Registro de Documentos</a>
                    </div>
                </div>
                <?php endif; ?>
                </div>
            </div>

            <div class="mt-card-body">
                <div class="table-responsive">
                    <table class="table mt-tabla" id="tablaMatriculados" data-exportar="Matriculados">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 34px;">#</th>
                                <th>Estudiante</th>
                                <th>Programa</th>
                                <th class="text-center" style="width: 70px;">Sede</th>
                                <th class="text-center" style="width: 105px;">Pago</th>
                                <th class="text-center" style="width: 80px;">Requisitos</th>
                                <th class="text-center" style="width: 80px;">Inscripción</th>
                                <th class="text-center" style="width: 160px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="tablaMatriculadosBody">
                            <?php
                                $listar = new InscripcionModuloControladores();
                                $listar->ListarEstudiantesMatriculadosControlador();
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

      </div>
    </div>
</div>

<!-- Modal Ver Detalles del Estudiante Matriculado -->
<div class="modal fade" id="modalVerDetalles" tabindex="-1" role="dialog" aria-labelledby="modalVerDetallesLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header mt-modal-head">
                <h5 class="modal-title text-white" id="modalVerDetallesLabel">
                    <i class="fa fa-user-circle"></i> Detalles del Estudiante Matriculado
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <!-- La tabla solo identifica al estudiante (nombre, CI, programa, sede,
                 tipo de pago, fecha). Aquí va lo que NO está en la tabla: contacto,
                 datos administrativos del programa y el desglose de la matrícula. -->
            <div class="modal-body">
                <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap">
                    <div>
                        <h5 class="mb-0"><i class="fa fa-user"></i> <strong id="detalleEstudianteNombre"></strong></h5>
                        <small><i class="fa fa-id-card"></i> CI: <span id="detalleEstudianteCI"></span></small>
                    </div>
                    <span id="detalleEstado" class="badge"></span>
                </div>
                <div class="alert alert-danger py-2" id="detalleAbandono" style="display:none;"><i class="fa fa-user-times"></i> <span></span></div>

                <h6 class="detalle-seccion"><i class="fa fa-address-book"></i> Contacto</h6>
                <div class="row">
                    <div class="col-md-4"><label class="detalle-label">Celular</label><p id="detalleCelular" class="detalle-valor"></p></div>
                    <div class="col-md-4"><label class="detalle-label">Correo</label><p id="detalleCorreo" class="detalle-valor text-break"></p></div>
                    <div class="col-md-4"><label class="detalle-label">Profesión</label><p id="detalleProfesion" class="detalle-valor"></p></div>
                </div>

                <h6 class="detalle-seccion"><i class="fa fa-graduation-cap"></i> Programa</h6>
                <div class="row">
                    <div class="col-md-12"><p id="detalleProgramaNombre" class="detalle-valor font-weight-bold"></p></div>
                    <div class="col-md-3"><label class="detalle-label">Código</label><p id="detalleCodigo" class="detalle-valor"></p></div>
                    <div class="col-md-3"><label class="detalle-label">Versión</label><p id="detalleVersion" class="detalle-valor"></p></div>
                    <div class="col-md-3"><label class="detalle-label">Sede</label><p id="detalleSede" class="detalle-valor"></p></div>
                    <div class="col-md-3"><label class="detalle-label">N° Trámite</label><p id="detalleTramite" class="detalle-valor"></p></div>
                </div>

                <h6 class="detalle-seccion"><i class="fa fa-money"></i> Matrícula</h6>
                <div class="row">
                    <div class="col-md-4"><label class="detalle-label">Fecha de inscripción</label><p id="detalleFecha" class="detalle-valor"></p></div>
                    <div class="col-md-4"><label class="detalle-label">Tipo de pago</label><p id="detalleTipoPago" class="detalle-valor"></p></div>
                    <div class="col-md-4"><label class="detalle-label">N° Voucher</label><p id="detalleVoucher" class="detalle-valor"></p></div>
                    <div class="col-md-4"><label class="detalle-label">Fecha de la orden</label><p id="detalleFechaOrden" class="detalle-valor"></p></div>
                    <div class="col-md-4"><label class="detalle-label">Costo de matrícula</label><p id="detalleCosto" class="detalle-valor text-primary font-weight-bold"></p></div>
                    <div class="col-md-4"><label class="detalle-label">Descuento</label><p id="detalleDescuento" class="detalle-valor"></p></div>
                    <div class="col-md-4"><label class="detalle-label">Monto pagado</label><p id="detalleMontoPagado" class="detalle-valor font-weight-bold"></p></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fa fa-times"></i> Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Ver Módulos Inscritos -->
<div class="modal fade" id="modalVerModulos" tabindex="-1" role="dialog" aria-labelledby="modalVerModulosLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <!-- Encabezado: estudiante y programa (como en Gestión de Pagos) -->
            <div class="modal-header mi-header">
                <div>
                    <span class="mi-eyebrow">Módulos inscritos · avance académico</span>
                    <h5 class="modal-title" id="modalVerModulosLabel"><span id="modulosEstudianteNombre"></span></h5>
                    <div class="mi-header-sub"><i class="fa fa-graduation-cap"></i> <span id="modulosProgramaNombre"></span></div>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="contenidoModulos">
                    <div class="mi-cargando"><i class="fa fa-spinner fa-spin"></i> Cargando módulos...</div>
                </div>
            </div>
            <div class="modal-footer mi-footer">
                <span class="mi-leyenda" id="modulosLeyenda"></span>
                <button type="button" class="btn btn-light" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal unificado: Plan de Pago del Programa + Registrar Pago de Módulo -->
<div class="modal fade" id="modalInscribirModulo" tabindex="-1" role="dialog" aria-labelledby="modalInscribirModuloLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <!-- Encabezado: estudiante y programa (fijo, sin importar la pestaña) -->
            <div class="modal-header gp-header">
                <div class="gp-header-info">
                    <h5 class="modal-title" id="modalInscribirModuloLabel"><span id="infoEstudianteNombre"></span></h5>
                    <div class="gp-header-sub"><i class="fa fa-graduation-cap"></i> <span id="infoProgramaNombre"></span></div>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <!-- Resumen del programa (costo / pagado / saldo) y pestañas: fijos arriba del contenido -->
            <div class="gp-top">
                <div id="resumenPagoPrograma">
                    <div class="gp-cargando"><i class="fa fa-spinner fa-spin"></i> Cargando resumen...</div>
                </div>

                <!-- Pestañas: Orden de Pago (paso inicial) / Cuotas / Clínicas -->
                <ul class="nav gp-tabs" id="tabsGestionPagos" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" id="tab-orden-pago-link" data-toggle="tab" href="#tab-orden-pago" role="tab">
                            <span class="gp-paso">1</span> Generar orden
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="tab-pago-modulos-link" data-toggle="tab" href="#tab-pago-modulos" role="tab">
                            <span class="gp-paso">2</span> Registrar voucher
                        </a>
                    </li>
                    <!-- Solo se muestra si el programa tiene una cuenta CLINICA activa (ordenpagoclinica.js) -->
                    <li class="nav-item" id="tab-clinica-item" style="display:none;">
                        <a class="nav-link" id="tab-clinica-link" data-toggle="tab" href="#tab-clinica" role="tab">
                            <i class="fa fa-stethoscope"></i> Clínicas
                        </a>
                    </li>
                    <!-- Solo si hay certificados "Con orden de pago" en Costos de certificados (ordenpagocertificado.js) -->
                    <li class="nav-item" id="tab-certificado-item" style="display:none;">
                        <a class="nav-link" id="tab-certificado-link" data-toggle="tab" href="#tab-certificado" role="tab">
                            <i class="fa fa-certificate"></i> Valores
                        </a>
                    </li>
                </ul>
            </div>

            <div class="modal-body">

                <input type="hidden" name="estudianteID" id="estudianteID">
                <input type="hidden" name="programaID" id="programaID">
                <input type="hidden" name="idinscripcion" id="idinscripcion">

                <div class="tab-content">

                    <!-- Pestaña: Orden de Pago (se emite ANTES de pagar, para que el estudiante pague y luego suba el voucher) -->
                    <div class="tab-pane fade show active" id="tab-orden-pago" role="tabpanel">
                        <div id="ordenPagoContenido">
                            <div class="gp-cargando"><i class="fa fa-spinner fa-spin"></i> Cargando...</div>
                        </div>
                    </div>

                    <!-- Pestaña: Cuotas del Programa (antes "Pago de Módulos"; las cuotas ya no
                         están ligadas a módulos, su número y monto son libres) -->
                    <div class="tab-pane fade" id="tab-pago-modulos" role="tabpanel">

                        <!-- Órdenes con voucher extraviado: se les registra el voucher cuando Tesoro dé el código -->
                        <div id="cuotasExtraviadas"></div>

                        <!-- Estado de la cuota: orden a validar, o aviso si no hay orden / ya pagó (inscripcionmodulo.js) -->
                        <div id="cuotaPendienteInfo"></div>

                        <!-- Validación del voucher: solo visible si hay una orden pendiente -->
                        <div class="vc-validar" id="seccionValidarCuota" style="display:none;">
                            <form id="formPagoModulo" enctype="multipart/form-data" novalidate>
                                <input type="hidden" name="montoCuota" id="montoCuota">
                                <!-- La fecha del depósito se elige en el resumen que se confirma antes de guardar -->
                                <input type="hidden" name="fechaPago" id="fechaPago">

                                <div class="vc-campos">
                                    <div class="vc-campo">
                                        <label class="gp-label" for="numeroVaucher">N° de voucher</label>
                                        <input type="text" class="form-control vc-input-numero" name="numeroVaucher" id="numeroVaucher"
                                               autocomplete="off" required data-voucher-partes>
                                    </div>
                                    <div class="vc-campo vc-campo-foto">
                                        <label class="gp-label">Voucher</label>
                                        <!-- Miniatura (clic = ver en grande) + Archivo; captura-foto.js agrega "Cámara" después del input -->
                                        <div class="vc-foto">
                                            <div class="vc-miniatura" id="previewFotoVoucher" title="Sin foto"><i class="fa fa-image"></i></div>
                                            <label class="btn btn-sm btn-outline-secondary mb-0" for="fmodulo"><i class="fa fa-upload"></i> Archivo</label>
                                            <input type="file" class="d-none" name="fmodulo" id="fmodulo"
                                                   accept="image/*,.pdf" data-captura-foto required>
                                        </div>
                                    </div>
                                </div>

                                <div class="vc-pie">
                                    <button type="submit" id="btnGuardarPagoCuota" class="btn btn-primary" disabled>Validar pago</button>
                                </div>
                            </form>
                        </div>

                        <div class="gp-section gp-section-flush">
                            <!-- Corregir un pago (voucher, fechas, monto o foto): Historial de pagos del
                                 estudiante, ya sin menú propio (se entra desde aquí o desde el menú de la fila) -->
                            <div class="gp-section-title d-flex justify-content-between align-items-center">
                                <span>Historial de cuotas</span>
                                <a href="historialpagos" id="gpLinkHistorialPagos" class="small font-weight-normal" title="Ver todos sus pagos y corregir voucher, fechas, monto o foto">
                                    <i class="fa fa-pen"></i> Corregir un pago
                                </a>
                            </div>
                            <div class="table-responsive">
                                <table class="table gp-table mb-0">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width:70px;">N°</th>
                                            <th class="text-right">Monto</th>
                                            <th class="text-center" title="Fecha en que se generó la orden de pago">F. orden</th>
                                            <th class="text-center">F. pago</th>
                                            <th>Voucher</th>
                                            <th class="text-center">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tablaCuotasBody">
                                        <tr><td colspan="6" class="gp-vacio">Sin cuotas registradas</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Pestaña: Clínicas (orden de pago de monto libre a la cuenta CLINICA del
                         programa; se confirma registrando su voucher). Contenido en ordenpagoclinica.js -->
                    <div class="tab-pane fade" id="tab-clinica" role="tabpanel">
                        <!-- Los pagos de clínica no se suman al costo ni al saldo del programa -->
                        <div id="clinicaContenido"></div>

                        <div class="gp-section gp-section-flush">
                            <div class="gp-section-title d-flex justify-content-between">
                                <span>Historial de clínicas</span>
                                <span id="clinicaTotalPagado"></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table gp-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>N° orden</th>
                                            <th class="text-right">Monto</th>
                                            <th class="text-center" title="Fecha en que se generó la orden de pago">F. orden</th>
                                            <th class="text-center">F. pago</th>
                                            <th>Voucher</th>
                                            <th class="text-center">Estado</th>
                                            <th class="text-center" style="width:60px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="tablaClinicasBody">
                                        <tr><td colspan="7" class="gp-vacio">Sin clínicas registradas</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Pestaña: Certificados con orden de pago (precio del grado, cuenta CERTIFICADOS;
                         al validar el voucher queda registrado como en Registro de documentos).
                         Contenido en ordenpagocertificado.js -->
                    <div class="tab-pane fade" id="tab-certificado" role="tabpanel">
                        <div id="certificadoContenido"></div>

                        <div class="gp-section gp-section-flush">
                            <div class="gp-section-title d-flex justify-content-between">
                                <span>Historial de valores</span>
                                <span id="certificadoTotalPagado"></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table gp-table mb-0">
                                    <thead>
                                        <tr>
                                            <th>N° orden</th>
                                            <th>Valor</th>
                                            <th class="text-right">Monto</th>
                                            <th class="text-center" title="Fecha en que se generó la orden de pago">F. orden</th>
                                            <th class="text-center">F. pago</th>
                                            <th>Voucher</th>
                                            <th class="text-center">Estado</th>
                                            <th class="text-center" style="width:60px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="tablaCertificadosBody">
                                        <tr><td colspan="8" class="gp-vacio">Sin certificados con orden de pago</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

            <div class="modal-footer gp-footer">
                <button type="button" class="btn btn-light" data-dismiss="modal">
                    Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Foto del voucher (vista previa antes de guardar, o del historial de
     cuotas ya registradas). Tamaño de imagen fijo por CSS para que todas se vean
     igual sin importar su resolución original. -->
<div class="modal fade" id="modalFotoVoucher" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header mt-modal-head">
                <h5 class="modal-title"><i class="fa fa-image"></i> Foto del voucher</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body text-center">
                <!-- N° de voucher registrado/digitado, para compararlo con el de la foto -->
                <div id="numeroVoucherGrande" class="fv-numero" style="display:none;"></div>
                <img id="imagenVoucherGrande" src="" alt="Foto del voucher" style="width:500px; max-width:100%; height:500px; object-fit:contain; border-radius:10px; background:#f8f9fa;">
            </div>
        </div>
    </div>
</div>

<!-- Modal: Requisitos de matriculación (requisitos.js) -->
<div class="modal fade" id="modalRequisitos" tabindex="-1" role="dialog" aria-labelledby="modalRequisitosLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header mt-modal-head">
                <div>
                    <small style="display:block;font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:#fff;opacity:.75;">Requisitos de matriculación</small>
                    <h5 class="modal-title" id="modalRequisitosLabel"><i class="fa fa-clipboard-check"></i> <span id="rqEstudiante"></span></h5>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="rq-barra">
                    <span id="rqContador" class="rq-contador"></span>
                    <button type="button" class="btn btn-abrir-panel btn-sm" id="rqMarcarTodos"><i class="fa fa-check-double"></i> Marcar todos</button>
                </div>
                <div id="rqLista" class="rq-lista"></div>
                <p class="rq-ayuda"><i class="fa fa-info-circle"></i> Marque los documentos que el estudiante ya entregó. Si falta alguno, la inscripción sigue vigente: la tabla solo lo marca como pendiente.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="rqGuardar"><i class="fa fa-save"></i> Guardar requisitos</button>
            </div>
        </div>
    </div>
</div>

<!-- Observaciones del estudiante (observaciones.js → ajax/observacion.ajax.php) -->
<div class="modal fade" id="modalObservaciones" tabindex="-1" role="dialog" aria-labelledby="modalObservacionesLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header mt-modal-head">
                <div>
                    <small style="display:block;font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:#fff;opacity:.75;" id="obPrograma">Observaciones</small>
                    <h5 class="modal-title" id="modalObservacionesLabel"><i class="fa fa-comment-dots"></i> <span id="obEstudiante"></span></h5>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="ob-nueva">
                    <div class="ob-tipos" id="obTipos"></div>
                    <textarea class="form-control" id="obDetalle" maxlength="2000" placeholder="¿Qué está mal o falta revisar? Ej.: la cuota 3 se registró con el voucher de la cuota 2"></textarea>
                    <div class="ob-nueva-pie">
                        <span id="obContador">0 / 2000</span>
                        <button type="button" class="btn btn-primary btn-sm" id="obGuardar"><i class="fa fa-plus"></i> Anotar</button>
                    </div>
                </div>
                <div class="ob-lista" id="obLista"></div>
            </div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="vistas/recursos/assets/vendors/general/jquery/dist/jquery.js"></script>
<script src="https://cdn.datatables.net/1.10.24/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.10.24/js/dataTables.bootstrap4.min.js"></script>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="vistas/recursos/assets/js/scripts/inscripcionmodulo.js?v=<?php echo time(); ?>"></script>
<!-- Solo el ADM ve "Eliminar" en las órdenes de cuota/clínica pendientes -->
<script>window.esAdminOrdenes = <?php echo (($_SESSION['Tipo'] ?? '') === 'ADM') ? 'true' : 'false'; ?>;</script>
<script src="vistas/recursos/assets/js/scripts/quitar-por-validar.js?v=<?php echo time(); ?>"></script>
<script src="vistas/recursos/assets/js/scripts/ordenpagomodulos.js?v=<?php echo time(); ?>"></script>
<script src="vistas/recursos/assets/js/scripts/ordenpagoclinica.js?v=<?php echo time(); ?>"></script>
<script src="vistas/recursos/assets/js/scripts/ordenpagocertificado.js?v=<?php echo time(); ?>"></script>
<script src="vistas/recursos/assets/js/scripts/requisitos.js?v=<?php echo time(); ?>"></script>
<script src="vistas/recursos/assets/js/scripts/observaciones.js?v=<?php echo filemtime(__DIR__ . '/../recursos/assets/js/scripts/observaciones.js'); ?>"></script>


<!-- Script para filtro por programa -->
<script>
// Filtros guardados en esta pestaña del navegador (2026-12-04): al ir a otra pantalla y
// volver, la lista se vuelve a mostrar con los mismos filtros, la misma búsqueda y página.
// Se leen aquí, antes de que la tabla se arme, para que nada los pise. "Limpiar filtros"
// los deja en blanco; llegando desde Inscripción (?buscar=CI) no se reponen.
const MT_CLAVE_FILTROS = 'matriculados.filtros';
const mtFiltrosGuardados = (function() {
    if (new URLSearchParams(window.location.search).get('buscar')) return null;
    try { return JSON.parse(sessionStorage.getItem(MT_CLAVE_FILTROS) || 'null'); } catch (e) { return null; }
})();
// Búsqueda, página y tamaño de página que se aplican una vez, al reponer la lista
let mtTablaPendiente = null;
$(document).ready(function() {
    console.log('=== FILTRO DE MATRICULADOS POR PROGRAMA ===');

    // Inicializar Select2 (mismo tamaño/estilo en Sede, Programa y Estado)
    const idiomaSelect2 = {
        noResults: function() {
            return "No se encontraron resultados";
        },
        searching: function() {
            return "Buscando...";
        }
    };
    $('.select2-uniforme').not('#selectProgramaFiltro').select2({ width: '100%', language: idiomaSelect2 });

    // Programa: se ve el nombre y la versión; el código va pequeño en la lista y
    // también se puede buscar por él (y por la sede)
    $('#selectProgramaFiltro').select2({
        width: '100%',
        language: idiomaSelect2,
        templateResult: function(opcion) {
            const codigo = opcion.element ? $(opcion.element).attr('data-codigo') : '';
            if (!codigo) return opcion.text;
            return $('<span>').text(opcion.text).append($('<small class="mt-opcion-codigo">').text(codigo));
        },
        matcher: function(params, data) {
            const buscado = $.trim(params.term || '').toUpperCase();
            if (!buscado) return data;
            const $op = $(data.element || []);
            const texto = (data.text + ' ' + ($op.attr('data-codigo') || '') + ' ' + ($op.attr('data-sede') || '')).toUpperCase();
            return texto.indexOf(buscado) !== -1 ? data : null;
        }
    });

    // Función para cargar estudiantes filtrados por programa, sede y/o estado
    function cargarEstudiantes(programaID, sede, estado) {
        console.log('>>> Cargando estudiantes. ProgramaID:', programaID || 'TODOS', '| Sede:', sede || 'TODAS', '| Estado:', estado || 'ACTIVO');

        // Destruir DataTable si existe
        if ($.fn.DataTable.isDataTable('#tablaMatriculados')) {
            $('#tablaMatriculados').DataTable().destroy();
        }

        // Mostrar mensaje de carga
        $('#tablaMatriculadosBody').html('<tr><td colspan="8" class="text-center"><i class="fa fa-spinner fa-spin"></i> Cargando estudiantes...</td></tr>');

        // Petición AJAX
        $.ajax({
            url: 'ajax/inscripcionmodulo.ajax.php',
            type: 'POST',
            data: {
                accion: 'cargarTablaMatriculados',
                programaIDFiltro: programaID || '',
                sedeFiltro: sede || '',
                estadoFiltro: estado || 'ACTIVO',
                gradoFiltro: $('#selectGradoFiltro').val() || '',
                requisitosFiltro: $('#selectRequisitosFiltro').val() || '',
                titulacionFiltro: $('#selectTitulacionFiltro').val() || ''
            },
            success: function(response) {
                console.log('✓ Estudiantes cargados correctamente');
                $('#tablaMatriculadosBody').html(response);

                // Verificar si hay datos reales (sin colspan)
                const $firstRow = $('#tablaMatriculadosBody tr:first');
                const hasColspan = $firstRow.find('td[colspan]').length > 0;

                if (!hasColspan) {
                    // Inicializar DataTable solo si hay datos
                    try {
                        $('#tablaMatriculados').DataTable({
                            language: {
                                processing: "Procesando...",
                                search: "Buscar:",
                                searchPlaceholder: "CI, nombre o apellido...",
                                lengthMenu: "Mostrar _MENU_ registros",
                                info: "Mostrando _START_ a _END_ de _TOTAL_ estudiantes",
                                infoEmpty: "Mostrando 0 a 0 de 0 estudiantes",
                                infoFiltered: "(filtrado de _MAX_ estudiantes totales)",
                                infoPostFix: "",
                                loadingRecords: "Cargando...",
                                zeroRecords: "No se encontraron estudiantes",
                                emptyTable: "No hay estudiantes matriculados",
                                paginate: {
                                    first: "Primero",
                                    previous: "Anterior",
                                    next: "Siguiente",
                                    last: "Último"
                                }
                            },
                            order: [[0, 'asc']],
                            pageLength: mtTablaPendiente ? mtTablaPendiente.largo : 25,
                            displayStart: mtTablaPendiente ? mtTablaPendiente.pagina * mtTablaPendiente.largo : 0,
                            search: { search: mtTablaPendiente ? mtTablaPendiente.buscar : '' },
                            responsive: true
                        });
                        console.log('✓ DataTable inicializado');
                    } catch (error) {
                        console.error('✗ Error al inicializar DataTable:', error);
                    }
                }
                mtTablaPendiente = null;   // búsqueda/página repuestas: desde aquí se guarda cada cambio
            },
            error: function(xhr, status, error) {
                mtTablaPendiente = null;
                console.error('✗ Error al cargar estudiantes:', error);
                $('#tablaMatriculadosBody').html('<tr><td colspan="8" class="text-center text-danger"><i class="fa fa-exclamation-triangle"></i> Error al cargar los estudiantes</td></tr>');
            }
        });
    }

    // Evento al cambiar el programa, la sede o el estado (se combinan los 3 filtros)
    $('#selectProgramaFiltro').on('change', function() {
        const programaID = $(this).val();
        const sede = $('#selectSedeFiltro').val();
        const estado = $('#selectEstadoFiltro').val();
        console.log('>>> Programa seleccionado:', programaID);
        cargarEstudiantes(programaID, sede, estado);
    });

    $('#selectSedeFiltro').on('change', function() {
        programasDelFiltro();
        const sede = $(this).val();
        const programaID = $('#selectProgramaFiltro').val();
        const estado = $('#selectEstadoFiltro').val();
        console.log('>>> Sede seleccionada:', sede);
        cargarEstudiantes(programaID, sede, estado);
    });

    $('#selectEstadoFiltro').on('change', function() {
        const estado = $(this).val();
        const programaID = $('#selectProgramaFiltro').val();
        const sede = $('#selectSedeFiltro').val();
        console.log('>>> Estado seleccionado:', estado);
        cargarEstudiantes(programaID, sede, estado);
    });

    // Sede y grado: la lista de programas muestra solo los de esa sede y ese grado (las
    // opciones se guardan al cargar y se vuelven a armar; Select2 no oculta opciones sueltas)
    const $opcionesPrograma = $('#selectProgramaFiltro option').clone();
    function programasDelFiltro() {
        const grado = $('#selectGradoFiltro').val() || '';
        const sede = $('#selectSedeFiltro').val() || '';
        const $sel = $('#selectProgramaFiltro');
        const elegido = $sel.val();
        $sel.empty().append($opcionesPrograma.filter(function() {
            return !this.value || ((!grado || $(this).attr('data-grado') === grado) &&
                                   (!sede || $(this).attr('data-sede') === sede));
        }).clone());
        // Si el programa elegido no es de esa sede o grado, vuelve a "Todos"
        $sel.val($sel.find('option[value="' + elegido + '"]').length ? elegido : '').trigger('change.select2');
    }
    $('#selectGradoFiltro').on('change', function() {
        programasDelFiltro();
        window.refrescarTablaMatriculados();
    });

    // Evento al limpiar filtro
    $('#btnLimpiarFiltro').on('click', function() {
        $('#selectGradoFiltro').val('').trigger('change.select2');
        $('#selectSedeFiltro').val('').trigger('change.select2');
        programasDelFiltro();
        console.log('>>> Limpiando filtro');
        // trigger('change') en los tres: con Select2 un .val() plano no
        // actualiza el texto visible del combo.
        $('#selectSedeFiltro').val('').trigger('change');
        $('#selectEstadoFiltro').val('ACTIVO').trigger('change');
        $('#selectRequisitosFiltro').val('').trigger('change.select2');
        $('#selectTitulacionFiltro').val('').trigger('change.select2');
        $('#selectProgramaFiltro').val('').trigger('change');
        contarSecundarios(); // change.select2 no avisa al contador de "Más filtros"
    });

    $('#selectRequisitosFiltro, #selectTitulacionFiltro').on('change', function() {
        window.refrescarTablaMatriculados();
    });

    // "Más filtros": abre o pliega Requisitos y Titulación. El número dice
    // cuántos están en uso, así se nota un filtro activo aunque el panel esté plegado.
    function mostrarSecundarios(abrir) {
        $('.mt-filtros').toggleClass('con-secundarios', abrir);
        $('#btnMasFiltros').attr('aria-expanded', abrir ? 'true' : 'false');
    }
    function contarSecundarios() {
        const enUso = ['#selectRequisitosFiltro', '#selectTitulacionFiltro']
            .filter(function(id) { return !!$(id).val(); }).length;
        $('#mtFiltrosActivos').text(enUso).prop('hidden', !enUso);
    }
    $('#btnMasFiltros').on('click', function() {
        mostrarSecundarios($(this).attr('aria-expanded') !== 'true');
    });
    $('#selectRequisitosFiltro, #selectTitulacionFiltro').on('change', contarSecundarios);
    contarSecundarios();

    // Expuesto globalmente para que inscripcionmodulo.js pueda refrescar la tabla
    // tras marcar/revertir un abandono, sin perder los filtros actuales.
    window.refrescarTablaMatriculados = function() {
        cargarEstudiantes(
            $('#selectProgramaFiltro').val(),
            $('#selectSedeFiltro').val(),
            $('#selectEstadoFiltro').val()
        );
    };

    // ===== Guardar y reponer los filtros (ver MT_CLAVE_FILTROS arriba) =====
    function guardarFiltros() {
        const dt = $.fn.DataTable.isDataTable('#tablaMatriculados') ? $('#tablaMatriculados').DataTable() : null;
        const datos = {
            sede: $('#selectSedeFiltro').val() || '',
            grado: $('#selectGradoFiltro').val() || '',
            programa: $('#selectProgramaFiltro').val() || '',
            estado: $('#selectEstadoFiltro').val() || 'ACTIVO',
            requisitos: $('#selectRequisitosFiltro').val() || '',
            titulacion: $('#selectTitulacionFiltro').val() || '',
            buscar: dt ? dt.search() : '',
            pagina: dt ? dt.page() : 0,
            largo: dt ? dt.page.len() : 25
        };
        try { sessionStorage.setItem(MT_CLAVE_FILTROS, JSON.stringify(datos)); } catch (e) { /* navegador sin almacenamiento */ }
    }
    $('#selectSedeFiltro, #selectGradoFiltro, #selectProgramaFiltro, #selectEstadoFiltro, #selectRequisitosFiltro, #selectTitulacionFiltro')
        .on('change', guardarFiltros);
    // La tabla se vuelve a crear con cada filtro: se escucha desde el documento
    $(document).on('search.dt page.dt length.dt', '#tablaMatriculados', function() {
        if (!mtTablaPendiente) guardarFiltros();
    });

    (function reponerFiltros(g) {
        if (!g) return;
        const cambiado = g.sede || g.grado || g.programa || g.requisitos || g.titulacion || g.buscar
            || (g.estado && g.estado !== 'ACTIVO') || g.pagina > 0 || (g.largo && g.largo !== 25);
        if (!cambiado) return;
        const poner = function(id, valor) {
            const $s = $(id);
            if (valor && $s.find('option[value="' + String(valor).replace(/"/g, '') + '"]').length) {
                $s.val(valor).trigger('change.select2');
            }
        };
        poner('#selectSedeFiltro', g.sede);
        poner('#selectGradoFiltro', g.grado);
        programasDelFiltro();                    // lista de programas de esa sede y grado
        poner('#selectProgramaFiltro', g.programa);
        poner('#selectEstadoFiltro', g.estado);
        poner('#selectRequisitosFiltro', g.requisitos);
        poner('#selectTitulacionFiltro', g.titulacion);
        contarSecundarios();
        if (g.requisitos || g.titulacion) mostrarSecundarios(true);
        mtTablaPendiente = { buscar: g.buscar || '', pagina: parseInt(g.pagina, 10) || 0, largo: parseInt(g.largo, 10) || 25 };
        window.refrescarTablaMatriculados();
    })(mtFiltrosGuardados);
    if (!mtFiltrosGuardados) guardarFiltros();   // llegando con ?buscar=: se empieza de cero

    console.log('=== FILTRO INICIALIZADO ===');
});
</script>

<?php include __DIR__ . '/modulos/lista-asistencia-rapida.php'; // ventana "Lista de asistencia" ?>
