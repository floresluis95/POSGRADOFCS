<?php
/**
 * Controlador de Calificaciones
 * Gestiona las acciones relacionadas con las calificaciones finales
 */

require_once file_exists(__DIR__ . '/../modelos/conexion.modelo.php') ? __DIR__ . '/../modelos/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/../modelos/plazocuotaprograma.modelo.php';

class CalificacionControlador
{
    /**
     * Listar grados académicos disponibles
     */
    public function ListarGradosAcademicosControlador()
    {
        $grados = CalificacionModelo::ObtenerGradosAcademicosModelo();

        foreach ($grados as $grado) {
            echo '<option value="' . htmlspecialchars($grado['GradoAcademico']) . '">' .
                 htmlspecialchars($grado['GradoAcademico']) . '</option>';
        }
    }

    /**
     * Obtener programas por grado académico (AJAX)
     */
    public function ObtenerProgramasPorGradoControlador()
    {
        if (isset($_POST['gradoAcademico'])) {
            $gradoAcademico = $_POST['gradoAcademico'];
            $programas = CalificacionModelo::ObtenerProgramasPorGradoModelo($gradoAcademico);

            echo json_encode([
                'status' => 'success',
                'data' => $programas
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Grado académico no especificado'
            ]);
        }
    }

    /**
     * Obtener módulos asignados al docente por programa (AJAX)
     */
    public function ObtenerModulosDocenteControlador()
    {
        if (isset($_POST['programaID']) && isset($_POST['docenteID'])) {
            $programaID = intval($_POST['programaID']);
            $docenteID = intval($_POST['docenteID']);

            $modulos = CalificacionModelo::ObtenerModulosDocentePorProgramaModelo($docenteID, $programaID);

            echo json_encode([
                'status' => 'success',
                'data' => $modulos
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Parámetros incompletos'
            ]);
        }
    }

    /**
     * Obtener estudiantes inscritos en un módulo (AJAX)
     */
    public function ObtenerEstudiantesPorModuloControlador()
    {
        if (isset($_POST['moduloID']) && isset($_POST['programaID'])) {
            $moduloID = intval($_POST['moduloID']);
            $programaID = intval($_POST['programaID']);

            $estudiantes = CalificacionModelo::ObtenerEstudiantesPorModuloModelo($moduloID, $programaID);

            echo json_encode([
                'status' => 'success',
                'data' => $estudiantes
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Parámetros incompletos'
            ]);
        }
    }

    /**
     * Guardar calificaciones finales (AJAX)
     */
    public function GuardarCalificacionesControlador()
    {
        if (isset($_POST['programaID']) && isset($_POST['moduloID']) && isset($_POST['calificaciones'])) {
            $datos = [
                'programaID' => intval($_POST['programaID']),
                'moduloID' => intval($_POST['moduloID']),
                'calificaciones' => json_decode($_POST['calificaciones'], true)
            ];

            // Validar que hay calificaciones
            if (empty($datos['calificaciones'])) {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No hay calificaciones para guardar'
                ]);
                return;
            }

            // Las calificaciones son enteras de 0 a 100: con decimales no se guarda nada
            foreach ($datos['calificaciones'] as $i => $c) {
                $nota = trim((string)($c['nota'] ?? ''));
                if (!preg_match('/^\d{1,3}$/', $nota) || (int)$nota > 100) {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'La nota "' . $nota . '" no es válida: las calificaciones son números enteros de 0 a 100, sin decimales'
                    ]);
                    return;
                }
                $datos['calificaciones'][$i]['nota'] = (int)$nota;
            }

            // Fecha de registro elegida en el formulario de Registrar Notas (rnotasestudiante):
            // después de la fecha final del módulo, no posterior a hoy, ni domingo ni feriado.
            // La página del docente (reportecalificaciones) no la manda: ahí queda la de hoy.
            if (isset($_POST['fechaRegistro'])) {
                $errorFecha = self::ValidarFechaRegistro($_POST['fechaRegistro'], $datos['moduloID']);
                if ($errorFecha !== null) {
                    echo json_encode(['status' => 'error', 'message' => $errorFecha]);
                    return;
                }
                $datos['fechaRegistro'] = $_POST['fechaRegistro'];
            }

            $resultado = CalificacionModelo::GuardarCalificacionesModelo($datos);

            if ($resultado === 'exitoso') {
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Calificaciones guardadas exitosamente'
                ]);
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Error al guardar las calificaciones'
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Datos incompletos'
            ]);
        }
    }

    /**
     * Revisa la fecha de registro de las calificaciones de un módulo.
     * @return string|null mensaje de error, o null si la fecha sirve
     */
    public static function ValidarFechaRegistro($fecha, $moduloID)
    {
        if (trim((string) $fecha) === '') {
            return 'Elija la fecha de registro de las calificaciones';
        }
        // Misma regla que la fecha de aprobación de Reporte de Notas
        require_once __DIR__ . '/../modelos/feriados.modelo.php';
        return Feriados::ProblemaFechaNotas($fecha, CalificacionModelo::ObtenerFechaFinalModuloModelo($moduloID), 'La fecha de registro');
    }

    /**
     * Listar todos los docentes para el SELECT
     */
    public function ListarDocentesSelectControlador()
    {
        $docentes = CalificacionModelo::ListarTodosLosDocentesModelo();

        foreach ($docentes as $docente) {
            $nombreCompleto = $docente['Nombre'] . ' ' . $docente['Apaterno'] . ' ' . $docente['Amaterno'];
            $ci = $docente['Ci'];
            if (!empty($docente['Complemento'])) {
                $ci .= '-' . $docente['Complemento'];
            }
            $ci .= ' ' . $docente['Exp'];

            $especialidad = !empty($docente['Especialidad']) ? $docente['Especialidad'] : 'No especificada';
            $menciones = !empty($docente['Menciones']) ? $docente['Menciones'] : '';

            echo '<option value="' . $docente['DocenteID'] . '"
                         data-nombre="' . htmlspecialchars($nombreCompleto) . '"
                         data-ci="' . htmlspecialchars($ci) . '"
                         data-especialidad="' . htmlspecialchars($especialidad) . '"
                         data-menciones="' . htmlspecialchars($menciones) . '">' .
                 htmlspecialchars($nombreCompleto) . ' - ' . htmlspecialchars($ci) .
                 '</option>';
        }
    }

    /**
     * Listar sedes con al menos un módulo asignado, para el filtro previo a
     * elegir docente (AJAX)
     */
    public function ListarSedesAsignacionesControlador()
    {
        $sedes = CalificacionModelo::ObtenerSedesConAsignacionesModelo();

        echo json_encode([
            'status' => 'success',
            'data' => $sedes
        ]);
    }

    /**
     * Listar programas con al menos un módulo asignado, opcionalmente
     * acotado a una sede, para el filtro previo a elegir docente (AJAX)
     */
    public function ListarProgramasAsignacionesControlador()
    {
        $sede = isset($_POST['sede']) ? trim($_POST['sede']) : '';
        $programas = CalificacionModelo::ObtenerProgramasConAsignacionesModelo($sede);

        echo json_encode([
            'status' => 'success',
            'data' => $programas
        ]);
    }

    /**
     * Listar los módulos (con docente asignado) del programa elegido, para
     * el filtro "Módulo" previo a elegir docente (AJAX)
     */
    public function ListarModulosAsignacionesControlador()
    {
        $programaID = isset($_POST['programaID']) ? (int)$_POST['programaID'] : 0;
        $modulos = $programaID > 0 ? CalificacionModelo::ObtenerModulosConDocentePorProgramaModelo($programaID) : [];

        echo json_encode([
            'status' => 'success',
            'data' => $modulos
        ]);
    }

    /**
     * Listar docentes cuyas asignaciones coinciden con la sede y/o el
     * programa y/o código de programa indicados, para poblar el SELECT de
     * docente según esos filtros (AJAX)
     */
    public function ListarDocentesFiltradosControlador()
    {
        $sede = isset($_POST['sede']) ? trim($_POST['sede']) : '';
        $programaID = isset($_POST['programaID']) ? trim($_POST['programaID']) : '';
        $codigoPrograma = isset($_POST['codigoPrograma']) ? trim($_POST['codigoPrograma']) : '';
        $moduloID = isset($_POST['moduloID']) ? (int)$_POST['moduloID'] : 0;

        $docentes = CalificacionModelo::ListarDocentesConAsignacionesFiltradoModelo($sede, $programaID, $codigoPrograma, $moduloID);

        $data = array_map(function ($docente) {
            $nombreCompleto = $docente['Nombre'] . ' ' . $docente['Apaterno'] . ' ' . $docente['Amaterno'];
            $ci = $docente['Ci'];
            if (!empty($docente['Complemento'])) {
                $ci .= '-' . $docente['Complemento'];
            }
            $ci .= ' ' . $docente['Exp'];

            return [
                'DocenteID' => $docente['DocenteID'],
                'NombreCompleto' => $nombreCompleto,
                'CI' => $ci,
                'Especialidad' => !empty($docente['Especialidad']) ? $docente['Especialidad'] : 'No especificada',
                'Menciones' => !empty($docente['Menciones']) ? $docente['Menciones'] : ''
            ];
        }, $docentes);

        echo json_encode([
            'status' => 'success',
            'data' => $data
        ]);
    }

    /**
     * Obtener asignaciones de un docente (AJAX)
     */
    public function ObtenerAsignacionesDocenteControlador()
    {
        if (isset($_POST['docenteID'])) {
            $docenteID = intval($_POST['docenteID']);
            $asignaciones = CalificacionModelo::ObtenerAsignacionesDocenteModelo($docenteID);

            echo json_encode([
                'status' => 'success',
                'data' => $asignaciones
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'ID de docente no especificado'
            ]);
        }
    }

    /**
     * Obtener información del docente logueado (para vista de docentes)
     */
    public function ObtenerDocenteLogueadoControlador()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION['Usuario'])) {
            $ci = $_SESSION['Usuario'];
            $docente = CalificacionModelo::ObtenerDocentePorCIModelo($ci);

            if ($docente) {
                // Agregar nombre completo
                $docente['NombreCompleto'] = $docente['Nombre'] . ' ' . $docente['Apaterno'] . ' ' . $docente['Amaterno'];
                $docente['CICompleto'] = $docente['Ci'];
                if (!empty($docente['Complemento'])) {
                    $docente['CICompleto'] .= '-' . $docente['Complemento'];
                }
                $docente['CICompleto'] .= ' ' . $docente['Exp'];

                echo json_encode([
                    'status' => 'success',
                    'data' => $docente
                ]);
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No se encontró un docente asociado a este usuario'
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Sesión no válida'
            ]);
        }
    }

    /**
     * Buscar calificaciones de estudiantes (AJAX)
     * Para vista de búsqueda de calificaciones
     */
    public function BuscarCalificacionesControlador()
    {
        if (isset($_POST['tipoBusqueda']) && isset($_POST['valorBusqueda'])) {
            $tipoBusqueda = $_POST['tipoBusqueda'];
            $valorBusqueda = trim($_POST['valorBusqueda']);
            $programaID = isset($_POST['programaID']) ? $_POST['programaID'] : null;

            // Validar que el valor de búsqueda no esté vacío (mínimo 3 caracteres)
            if (empty($valorBusqueda) || mb_strlen($valorBusqueda, 'UTF-8') < 3) {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Escriba al menos 3 caracteres (C.I., nombre o apellido)'
                ]);
                return;
            }

            // Validar tipo de búsqueda
            $tiposValidos = ['general', 'ci', 'nombre', 'apellido'];
            if (!in_array($tipoBusqueda, $tiposValidos)) {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Tipo de búsqueda no válido'
                ]);
                return;
            }

            $resultados = CalificacionModelo::BuscarCalificacionesEstudianteModelo(
                $tipoBusqueda,
                $valorBusqueda,
                $programaID
            );

            echo json_encode([
                'status' => 'success',
                'data' => $resultados,
                'total' => count($resultados)
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Parámetros incompletos'
            ]);
        }
    }

    /**
     * Obtener programas con calificaciones registradas (AJAX)
     */
    public function ObtenerProgramasConCalificacionesControlador()
    {
        $programas = CalificacionModelo::ObtenerProgramasConCalificacionesModelo();

        echo json_encode([
            'status' => 'success',
            'data' => $programas
        ]);
    }

    /**
     * Listar programas con calificaciones para SELECT
     */
    public function ListarProgramasCalificacionesSelectControlador()
    {
        $programas = CalificacionModelo::ObtenerProgramasConCalificacionesModelo();

        foreach ($programas as $programa) {
            echo '<option value="' . $programa['ProgramaID'] . '">' .
                 htmlspecialchars($programa['NombrePrograma']) . ' (' .
                 htmlspecialchars($programa['GradoAcademico']) . ')' .
                 '</option>';
        }
    }

    /**
     * Obtener información del estudiante logueado (AJAX)
     */
    public function ObtenerEstudianteLogueadoControlador()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION['Usuario'])) {
            $ci = $_SESSION['Usuario'];
            $estudiante = CalificacionModelo::ObtenerEstudiantePorCIModelo($ci);

            if ($estudiante) {
                // Agregar nombre completo
                $estudiante['NombreCompleto'] = $estudiante['Nombre'] . ' ' .
                                                 $estudiante['Apaterno'] . ' ' .
                                                 $estudiante['Amaterno'];
                $estudiante['CICompleto'] = $estudiante['Ci'];
                if (!empty($estudiante['Complemento'])) {
                    $estudiante['CICompleto'] .= '-' . $estudiante['Complemento'];
                }
                $estudiante['CICompleto'] .= ' ' . $estudiante['Exp'];

                echo json_encode([
                    'status' => 'success',
                    'data' => $estudiante
                ]);
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No se encontró un estudiante asociado a este usuario'
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Sesión no válida'
            ]);
        }
    }

    /**
     * Obtener programas inscritos del estudiante logueado (AJAX)
     */
    public function ObtenerProgramasEstudianteControlador()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Verificar que la sesión tenga EstudianteID
        if (isset($_SESSION['EstudianteID']) && !empty($_SESSION['EstudianteID'])) {
            $estudianteID = $_SESSION['EstudianteID'];

            // Obtener datos completos del estudiante
            $estudiante = CalificacionModelo::ObtenerEstudiantePorIDModelo($estudianteID);

            if ($estudiante) {
                $programas = CalificacionModelo::ObtenerProgramasEstudianteModelo($estudianteID);

                // Programas con pago vencido: su historial queda desactivado (misma regla que
                // PlazoCuotaProgramaModelo::TieneBloqueoProgramaModelo, que el servidor aplica
                // al pedir las calificaciones).
                $bloqueos = [];
                foreach (PlazoCuotaProgramaModelo::ObtenerAvisoEstudianteModelo($estudianteID) as $aviso) {
                    $bloqueos[(int)$aviso['ProgramaID']] = $aviso;
                }
                foreach ($programas as &$programa) {
                    $bloqueo = $bloqueos[(int)$programa['ProgramaID']] ?? null;
                    $programa['Bloqueado'] = $bloqueo !== null;
                    $programa['FechaVencida'] = $bloqueo ? $bloqueo['FechaPlazo'] : null;
                    $programa['DiasVencido'] = $bloqueo ? (int)$bloqueo['DiasVencido'] : 0;
                }
                unset($programa);

                echo json_encode([
                    'status' => 'success',
                    'data' => $programas,
                    'estudiante' => [
                        'EstudianteID' => $estudiante['EstudianteID'],
                        'NombreCompleto' => $estudiante['Nombre'] . ' ' .
                                           $estudiante['Apaterno'] . ' ' .
                                           $estudiante['Amaterno'],
                        'CI' => $estudiante['Ci']
                    ]
                ]);
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No se encontró un estudiante con ID: ' . $estudianteID
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'No hay un estudiante asociado a esta sesión. Por favor, cierre sesión e inicie nuevamente.'
            ]);
        }
    }

    /**
     * Obtener calificaciones del estudiante por programa (AJAX)
     */
    public function ObtenerCalificacionesEstudianteProgramaControlador()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_POST['programaID'])) {
            $programaID = intval($_POST['programaID']);

            // Verificar que la sesión tenga EstudianteID
            if (isset($_SESSION['EstudianteID']) && !empty($_SESSION['EstudianteID'])) {
                $estudianteID = $_SESSION['EstudianteID'];

                // El plazo de cuota de este programa venció y aún tiene una orden de
                // pago pendiente: se bloquea la consulta hasta que regularice su pago.
                if (PlazoCuotaProgramaModelo::TieneBloqueoProgramaModelo($estudianteID, $programaID)) {
                    echo json_encode([
                        'status' => 'bloqueado',
                        'message' => 'Tiene una cuota pendiente vencida en este programa. Debe regularizar su pago para poder ver sus calificaciones.'
                    ]);
                    exit();
                }

                $calificaciones = CalificacionModelo::ObtenerCalificacionesEstudianteProgramaModelo(
                    $estudianteID,
                    $programaID
                );

                $resumen = CalificacionModelo::ObtenerResumenCalificacionesModelo(
                    $estudianteID,
                    $programaID
                );

                echo json_encode([
                    'status' => 'success',
                    'data' => $calificaciones,
                    'resumen' => $resumen
                ]);
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No hay un estudiante asociado a esta sesión. Por favor, cierre sesión e inicie nuevamente.'
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'ID de programa no especificado'
            ]);
        }
    }

    /**
     * Validar y cerrar un módulo (AJAX)
     */
    public function ValidarCerrarModuloControlador()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_POST['moduloID'])) {
            $moduloID = intval($_POST['moduloID']);

            // Obtener el ID del usuario actual
            if (isset($_SESSION['Usuario'])) {
                $pdo = Conexion::Conectar();
                $stmt = $pdo->prepare("SELECT ID FROM usuario WHERE Usuario = :usuario LIMIT 1");
                $stmt->bindParam(":usuario", $_SESSION['Usuario'], PDO::PARAM_STR);
                $stmt->execute();
                $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($userRow) {
                    $usuarioID = $userRow['ID'];
                    $resultado = CalificacionModelo::ValidarCerrarModuloModelo($moduloID, $usuarioID);
                    echo json_encode($resultado);
                } else {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Usuario no encontrado'
                    ]);
                }
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Sesión no válida'
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'ID de módulo no especificado'
            ]);
        }
    }

    /**
     * Reabrir un módulo validado (AJAX)
     * Solo administradores
     */
    public function ReabrirModuloControlador()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_POST['moduloID'])) {
            $moduloID = intval($_POST['moduloID']);

            // Obtener el ID del usuario actual
            if (isset($_SESSION['Usuario'])) {
                $pdo = Conexion::Conectar();
                $stmt = $pdo->prepare("SELECT ID FROM usuario WHERE Usuario = :usuario LIMIT 1");
                $stmt->bindParam(":usuario", $_SESSION['Usuario'], PDO::PARAM_STR);
                $stmt->execute();
                $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($userRow) {
                    $usuarioID = $userRow['ID'];
                    $resultado = CalificacionModelo::ReabrirModuloModelo($moduloID, $usuarioID);
                    echo json_encode($resultado);
                } else {
                    echo json_encode([
                        'status' => 'error',
                        'message' => 'Usuario no encontrado'
                    ]);
                }
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Sesión no válida'
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'ID de módulo no especificado'
            ]);
        }
    }

    /**
     * Planillas ya generadas de un módulo (AJAX), para volver a imprimirlas.
     * El docente solo recibe las de sus módulos (lo valida el modelo).
     */
    public function ListarPlanillasGuardadasControlador()
    {
        require_once __DIR__ . '/../modelos/planillaguardada.modelo.php';
        $moduloID = intval($_POST['moduloID'] ?? 0);
        $programaID = intval($_POST['programaID'] ?? 0);
        if ($moduloID <= 0 || $programaID <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetros incompletos']);
            return;
        }
        if (!PlanillaGuardadaModelo::PuedeVerModulo($programaID, $moduloID)) {
            echo json_encode(['status' => 'error', 'message' => 'Este módulo no está asignado a su cuenta']);
            return;
        }
        echo json_encode([
            'status' => 'success',
            'data' => PlanillaGuardadaModelo::Listar($programaID, $moduloID, trim((string)($_POST['moduloCodigo'] ?? '')))
        ]);
    }

    /**
     * Verificar permiso de edición para un módulo (AJAX)
     */
    public function VerificarPermisoEdicionControlador()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_POST['moduloID'])) {
            $moduloID = intval($_POST['moduloID']);

            // Obtener el ID del usuario actual
            if (isset($_SESSION['Usuario'])) {
                $pdo = Conexion::Conectar();
                $stmt = $pdo->prepare("SELECT ID, Tipo FROM usuario WHERE Usuario = :usuario LIMIT 1");
                $stmt->bindParam(":usuario", $_SESSION['Usuario'], PDO::PARAM_STR);
                $stmt->execute();
                $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($userRow) {
                    $usuarioID = $userRow['ID'];
                    $resultado = CalificacionModelo::VerificarPermisoEdicionModelo($moduloID, $usuarioID);
                    $resultado['tipoUsuario'] = $userRow['Tipo'];
                    echo json_encode($resultado);
                } else {
                    echo json_encode([
                        'permitido' => false,
                        'mensaje' => 'Usuario no encontrado'
                    ]);
                }
            } else {
                echo json_encode([
                    'permitido' => false,
                    'mensaje' => 'Sesión no válida'
                ]);
            }
        } else {
            echo json_encode([
                'permitido' => false,
                'mensaje' => 'ID de módulo no especificado'
            ]);
        }
    }
}
?>
