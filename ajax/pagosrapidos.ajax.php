<?php
require_once __DIR__ . '/control-solicitud.php'; // corte de internet: sin envíos duplicados
/**
 * AJAX de Carga rápida de pagos (ADM, y SEC si no está bloqueada; ver modelos/pagosrapidos.modelo.php):
 *  - listar:  inscritos del programa con su matrícula y cuotas pagadas.
 *  - guardar: pagos de una inscripción (datos en JSON + fotos como archivos).
 *  - permisoSecretaria: solo ADM; habilita (1) o bloquea (0) la página para Secretaría.
 */
require_once __DIR__ . '/validar-sesion.php';
ExigirSesionAjax(['ADM', 'SEC']);
require_once __DIR__ . '/../controladores/enlaces.controlador.php';
require_once __DIR__ . '/../modelos/configuracion.modelo.php';

// Secretaría entra solo mientras el ADM no la bloquee (botón "Secretaría" de la página)
$esAdm = ($_SESSION['Tipo'] ?? '') === 'ADM';
if (!$esAdm && !EnlacesControladores::PagosRapidosSecretaria()) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'mensaje' => 'El administrador bloqueó la Carga rápida de pagos para Secretaría']);
    exit;
}

require_once __DIR__ . '/../modelos/pagosrapidos.modelo.php';

header('Content-Type: application/json; charset=utf-8');

/* Foto del voucher subida (jpg, png o webp de hasta 5 MB): binario; sin archivo → null; inválida → mensaje */
function FotoSubida($archivo, $nombre)
{
    if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        return ['error' => $nombre . ': no se pudo subir la foto'];
    }
    if ($archivo['size'] > PagosRapidosModelo::FOTO_MAXIMA) {
        return ['error' => $nombre . ': la foto es muy grande (máximo 5 MB)'];
    }
    $info = @getimagesize($archivo['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return ['error' => $nombre . ': la foto debe ser una imagen JPG, PNG o WEBP'];
    }
    return file_get_contents($archivo['tmp_name']);
}

$accion = $_POST['accion'] ?? '';
switch ($accion) {
    case 'listar':
        $datos = PagosRapidosModelo::ListarModelo((int) ($_POST['programaID'] ?? 0));
        echo json_encode($datos ? ['success' => true] + $datos : ['success' => false, 'mensaje' => 'Elija un programa']);
        break;

    case 'guardar':
        $idInscripcion = (int) ($_POST['idInscripcion'] ?? 0);
        $datos = json_decode((string) ($_POST['datos'] ?? ''), true);
        if (!$idInscripcion || !is_array($datos)) {
            echo json_encode(['success' => false, 'mensaje' => 'Datos incompletos']);
            break;
        }
        // Fotos: foto_matricula, foto_cuota_<clave> y foto_clinica_<clave> (la clave de la fila en pantalla)
        $fotos = [];
        $errores = [];
        foreach ($_FILES as $campo => $archivo) {
            if ($campo === 'foto_matricula') {
                $clave = 'matricula';
                $nombre = 'Matrícula';
            } elseif (preg_match('/^foto_(cuota|clinica)_([a-z0-9_]+)$/i', $campo, $m)) {
                $clave = strtolower($m[1]) . ':' . $m[2];
                $nombre = strtolower($m[1]) === 'cuota' ? 'Foto de una cuota' : 'Foto de una clínica';
            } else {
                continue;
            }
            $foto = FotoSubida($archivo, $nombre);
            if (is_array($foto)) {
                $errores[] = $foto['error'];
            } elseif ($foto !== null) {
                $fotos[$clave] = $foto;
            }
        }
        if ($errores) {
            echo json_encode(['success' => false, 'mensaje' => implode("\n", $errores)]);
            break;
        }
        echo json_encode(PagosRapidosModelo::GuardarModelo($idInscripcion, $datos, $fotos));
        break;

    case 'permisoSecretaria':
        if (!$esAdm) {
            echo json_encode(['success' => false, 'mensaje' => 'Solo el administrador cambia este permiso']);
            break;
        }
        $habilitar = ($_POST['habilitar'] ?? '') === '1';
        $responsable = trim(($_SESSION['Nombres'] ?? '') . ' ' . ($_SESSION['ApellidoPaterno'] ?? '')) ?: ($_SESSION['Usuario'] ?? null);
        $ok = ConfiguracionModelo::Guardar(EnlacesControladores::CLAVE_PAGOS_RAPIDOS_SEC, $habilitar ? '1' : '0', $responsable);
        echo json_encode($ok
            ? ['success' => true, 'habilitada' => $habilitar]
            : ['success' => false, 'mensaje' => 'No se pudo guardar el permiso']);
        break;

    default:
        echo json_encode(['success' => false, 'mensaje' => 'Acción no reconocida']);
}
