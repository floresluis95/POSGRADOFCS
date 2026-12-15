<?php
require_once __DIR__ . '/control-solicitud.php'; // corte de internet: sin envíos duplicados
/**
 * AJAX de Autoridades (Director y Coordinador de Posgrado).
 * Solo el ADM puede verlas y cambiarlas.
 */

require_once __DIR__ . '/validar-sesion.php';
ExigirSesionAjax(['ADM']);

require_once __DIR__ . '/../controladores/autoridad.controlador.php';
require_once __DIR__ . '/../modelos/configuracion.modelo.php';
require_once __DIR__ . '/../modelos/prestamotesis.modelo.php';

header('Content-Type: application/json; charset=utf-8');

switch ($_POST['accion'] ?? '') {
    case 'listar':
        echo json_encode(['success' => true, 'autoridades' => AutoridadModelo::ListarModelo()]);
        break;

    case 'guardar':
        echo json_encode(AutoridadControlador::GuardarControlador(
            $_POST['autoridades'] ?? null,
            AutoridadControlador::UsuarioSesion()
        ));
        break;

    // Parámetros académicos (tabla configuracion)
    case 'obtenerParametros':
        require_once __DIR__ . '/../modelos/configuracion.modelo.php';
        echo json_encode([
            'success' => true,
            'notaAprobacion' => ConfiguracionModelo::NotaAprobacion(),
            'detalle' => ConfiguracionModelo::Detalle('NOTA_APROBACION'),
            'plazoPrestamo' => PrestamoTesisModelo::PlazoDias(),
            'detallePlazo' => ConfiguracionModelo::Detalle('PLAZO_PRESTAMO_TESIS'),
        ]);
        break;

    // Días de préstamo de una tesis (Biblioteca de tesis)
    case 'guardarPlazoPrestamo':
        $dias = trim($_POST['plazoPrestamo'] ?? '');
        if (!ctype_digit($dias) || (int)$dias < 1 || (int)$dias > 90) {
            echo json_encode(['success' => false, 'mensaje' => 'El plazo debe ser un número entero de 1 a 90 días']);
            break;
        }
        $ok = ConfiguracionModelo::Guardar('PLAZO_PRESTAMO_TESIS', (int)$dias, AutoridadControlador::UsuarioSesion());
        echo json_encode([
            'success' => $ok,
            'mensaje' => $ok ? 'Plazo de préstamo: ' . (int)$dias . ' días' : 'No se pudo guardar',
        ]);
        break;

    case 'guardarNotaAprobacion':
        require_once __DIR__ . '/../modelos/configuracion.modelo.php';
        $nota = trim($_POST['notaAprobacion'] ?? '');
        if (!ctype_digit($nota) || (int)$nota < 1 || (int)$nota > 100) {
            echo json_encode(['success' => false, 'mensaje' => 'La nota mínima debe ser un número entero entre 1 y 100']);
            break;
        }
        $ok = ConfiguracionModelo::Guardar('NOTA_APROBACION', (int)$nota, AutoridadControlador::UsuarioSesion());
        echo json_encode([
            'success' => $ok,
            'mensaje' => $ok ? 'Nota mínima de aprobación actualizada a ' . (int)$nota : 'No se pudo guardar',
        ]);
        break;

    // Datos de la institución (encabezado de los reportes, firmas y pantallas)
    case 'obtenerInstitucion':
        require_once __DIR__ . '/../modelos/institucion.modelo.php';
        $campos = [];
        foreach (InstitucionModelo::TEXTOS as $clave => $campo) {
            $campos[$clave] = ['valor' => InstitucionModelo::Texto($clave), 'porDefecto' => $campo[1]];
        }
        $ultimo = null;
        foreach (array_keys(InstitucionModelo::TEXTOS) as $clave) {
            $d = ConfiguracionModelo::Detalle($clave);
            if ($d && $d['ResponsableActualizacion'] && (!$ultimo || $d['FechaActualizacion'] > $ultimo['FechaActualizacion'])) {
                $ultimo = $d;
            }
        }
        echo json_encode(['success' => true, 'campos' => $campos, 'actualizado' => $ultimo]);
        break;

    case 'guardarInstitucion':
        require_once __DIR__ . '/../modelos/institucion.modelo.php';
        $valores = is_array($_POST['institucion'] ?? null) ? $_POST['institucion'] : [];
        $ok = InstitucionModelo::GuardarTextos($valores, AutoridadControlador::UsuarioSesion());
        echo json_encode([
            'success' => $ok,
            'mensaje' => $ok ? 'Datos de la institución actualizados' : 'No se pudo guardar',
        ]);
        break;

    // Firma del coordinador y sello de Posgrado (imágenes) para las órdenes de pago
    // que genera el estudiante
    case 'estadoImagenesFirma':
        require_once __DIR__ . '/../modelos/institucion.modelo.php';
        $imagenes = [];
        foreach (ImagenFirmaModelo::Estado() as $clave => $detalle) {
            $png = $detalle ? ImagenFirmaModelo::Obtener($clave) : null;
            $imagenes[$clave] = [
                'nombre' => ImagenFirmaModelo::CLAVES[$clave],
                'imagen' => $png ? 'data:image/png;base64,' . base64_encode($png) : null,
                // Logo sin subir: se muestra el de por defecto (no se puede quitar)
                'porDefecto' => (!$png && isset(InstitucionModelo::LOGOS[$clave])) ? InstitucionModelo::LOGOS[$clave][1] : null,
                'actualizado' => $detalle,
            ];
        }
        echo json_encode(['success' => true, 'imagenes' => $imagenes]);
        break;

    case 'subirImagenFirma':
        require_once __DIR__ . '/../modelos/imagenfirma.modelo.php';
        $clave = $_POST['clave'] ?? '';
        $archivo = $_FILES['imagen'] ?? null;
        if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'mensaje' => 'Elija la imagen (PNG o JPG)']);
            break;
        }
        if ($archivo['size'] > 3 * 1024 * 1024) {
            echo json_encode(['success' => false, 'mensaje' => 'La imagen es muy grande (máx. 3 MB)']);
            break;
        }
        $resultado = ImagenFirmaModelo::Guardar($clave, file_get_contents($archivo['tmp_name']), AutoridadControlador::UsuarioSesion());
        echo json_encode(['success' => $resultado === true, 'mensaje' => $resultado === true ? 'Imagen guardada' : $resultado]);
        break;

    case 'quitarImagenFirma':
        require_once __DIR__ . '/../modelos/imagenfirma.modelo.php';
        $ok = isset(ImagenFirmaModelo::CLAVES[$_POST['clave'] ?? '']) && ImagenFirmaModelo::Quitar($_POST['clave']);
        echo json_encode(['success' => (bool)$ok, 'mensaje' => $ok ? 'Imagen quitada' : 'No se pudo quitar la imagen']);
        break;

    // Costos de los certificados por grado académico (configuracion COSTO_CERT_<TIPO>_<GRADO>),
    // pantalla Costos de certificados
    case 'obtenerCostosCertificados':
        require_once __DIR__ . '/../modelos/certificado.modelo.php';
        echo json_encode([
            'success' => true,
            'tipos' => CertificadoModelo::TiposDocumento(),
            'grados' => CertificadoModelo::GradosAcademicos(),
            'precios' => CertificadoModelo::PreciosCertificados(),
            // Otros certificados (sin documento): también tienen precio por grado
            'otros' => CertificadoModelo::ListarSinDocumentoModelo(false),
            'ultimaActualizacion' => CertificadoModelo::UltimoCambioPrecios(),
        ]);
        break;

    case 'guardarCostosCertificados':
        require_once __DIR__ . '/../modelos/certificado.modelo.php';
        $costos = is_array($_POST['costos'] ?? null) ? $_POST['costos'] : [];
        $responsable = AutoridadControlador::UsuarioSesion();
        $guardados = 0;
        $error = false;
        foreach (array_keys(CertificadoModelo::TiposDocumento()) as $tipo) {
            foreach (array_keys(CertificadoModelo::GradosAcademicos()) as $grado) {
                if (!isset($costos[$tipo]) || !is_array($costos[$tipo]) || !array_key_exists($grado, $costos[$tipo])) continue;
                $valor = str_replace(',', '.', trim((string)$costos[$tipo][$grado]));
                if ($valor !== '' && (!is_numeric($valor) || (float)$valor < 0)) {
                    $error = true;
                    continue;
                }
                // Vacío = sin precio definido (el formulario del certificado llega en blanco)
                $resultado = CertificadoModelo::GuardarPrecioCertificado($tipo, $grado, $valor, $responsable);
                if ($resultado === true) {
                    $guardados++;
                } elseif ($resultado === false) {
                    $error = true;
                }
            }
        }
        // Otros certificados: llegan como costos['SD<id>'][GRADO]
        foreach (CertificadoModelo::ListarSinDocumentoModelo(false) as $c) {
            $tipo = 'SD' . (int)$c['IdCertificadoSD'];
            if (!isset($costos[$tipo]) || !is_array($costos[$tipo])) continue;
            foreach (array_keys(CertificadoModelo::GradosAcademicos()) as $grado) {
                if (!array_key_exists($grado, $costos[$tipo])) continue;
                $valor = str_replace(',', '.', trim((string)$costos[$tipo][$grado]));
                if ($valor !== '' && (!is_numeric($valor) || (float)$valor < 0)) {
                    $error = true;
                    continue;
                }
                $resultado = CertificadoModelo::GuardarPrecioSinDocumento($c['IdCertificadoSD'], $grado, $valor, $responsable);
                if ($resultado === true) {
                    $guardados++;
                } elseif ($resultado === false) {
                    $error = true;
                }
            }
        }
        echo json_encode([
            'success' => !$error,
            'mensaje' => $error
                ? 'Algún costo no es válido o no se pudo guardar'
                : ($guardados ? 'Costos de certificados actualizados' : 'No hubo cambios'),
        ]);
        break;

    default:
        echo json_encode(['success' => false, 'mensaje' => 'Acción no válida']);
}
