<?php
require_once __DIR__ . '/control-solicitud.php'; // corte de internet: sin envíos duplicados
require_once __DIR__ . '/validar-sesion.php';
ExigirSesionAjax(['ADM', 'SEC', 'AUX']); // Solo el personal (no estudiantes ni docentes)
/**
 * AJAX para Pago de Certificados con orden de pago (pestaña "Certificados" del modal
 * Gestión de Pagos). Anular, voucher extraviado y eliminar reutilizan las acciones de
 * ordenpago.ajax.php, igual que las clínicas.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../controladores/pagocertificado.controlador.php';

if (!isset($_SESSION['Validar']) || !$_SESSION['Validar'] || ($_SESSION['Tipo'] ?? '') === 'EST') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'mensaje' => 'Sesión no válida']);
    exit;
}

$controlador = new PagoCertificadoControlador();

// Ver la foto del voucher (GET, se abre como imagen/archivo, no JSON)
if (isset($_GET['verVoucher'])) {
    $controlador->MostrarFotoVoucherControlador($_GET['verVoucher']);
}

header('Content-Type: application/json; charset=utf-8');

switch ($_POST['accion'] ?? '') {
    case 'obtenerEstado':
        echo json_encode($controlador->ObtenerEstadoControlador());
        break;

    case 'registrarOrden':
        echo json_encode($controlador->RegistrarOrdenControlador());
        break;

    case 'registrarPago':
        echo json_encode($controlador->RegistrarPagoControlador());
        break;

    default:
        echo json_encode(['success' => false, 'mensaje' => 'Acción no válida']);
}
