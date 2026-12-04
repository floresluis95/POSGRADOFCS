<?php
require_once __DIR__ . '/control-solicitud.php'; // corte de internet: sin envíos duplicados
/**
 * AJAX de Observaciones del estudiante (ventana "Observaciones" de Matriculados).
 * Ver y anotar: ADM, SEC y AUX. Resolver / reabrir: ADM y SEC. Eliminar: solo ADM.
 */
require_once __DIR__ . '/validar-sesion.php';

$accion = $_POST['accion'] ?? '';
if ($accion === 'eliminar') {
    ExigirSesionAjax(['ADM']);
} elseif (in_array($accion, ['resolver', 'reabrir'], true)) {
    ExigirSesionAjax(['ADM', 'SEC']);
} else {
    ExigirSesionAjax(['ADM', 'SEC', 'AUX']);
}

require_once __DIR__ . '/../modelos/observacion.modelo.php';

header('Content-Type: application/json; charset=utf-8');

try {
    switch ($accion) {
        case 'listar':
            $tipo = $_SESSION['Tipo'] ?? '';
            echo json_encode([
                'success' => true,
                'migracion' => ObservacionModelo::TablaExiste(),
                'observaciones' => ObservacionModelo::ListarModelo((int) ($_POST['idInscripcion'] ?? 0)),
                'tipos' => ObservacionModelo::TIPOS,
                'puedeResolver' => in_array($tipo, ['ADM', 'SEC'], true),
                'puedeEliminar' => $tipo === 'ADM',
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'registrar':
            echo json_encode(ObservacionModelo::RegistrarModelo((int) ($_POST['idInscripcion'] ?? 0), $_POST['tipo'] ?? '', $_POST['detalle'] ?? ''), JSON_UNESCAPED_UNICODE);
            break;

        case 'resolver':
            echo json_encode(ObservacionModelo::ResolverModelo((int) ($_POST['idObservacion'] ?? 0), $_POST['solucion'] ?? ''), JSON_UNESCAPED_UNICODE);
            break;

        case 'reabrir':
            echo json_encode(ObservacionModelo::ReabrirModelo((int) ($_POST['idObservacion'] ?? 0)), JSON_UNESCAPED_UNICODE);
            break;

        case 'eliminar':
            echo json_encode(ObservacionModelo::EliminarModelo((int) ($_POST['idObservacion'] ?? 0)), JSON_UNESCAPED_UNICODE);
            break;

        default:
            echo json_encode(['success' => false, 'mensaje' => 'Acción no reconocida']);
    }
} catch (PDOException $e) {
    error_log('observacion.ajax: ' . $e->getMessage());
    echo json_encode(['success' => false, 'mensaje' => 'No se pudo guardar. Intente de nuevo.']);
}
