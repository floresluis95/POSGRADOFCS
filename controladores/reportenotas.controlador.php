<?php
/**
 * Controlador de Reporte de Notas
 * Gestiona las acciones relacionadas con los reportes de calificaciones
 */

class ReporteNotasControlador
{
    /**
     * Listar programas con información de módulos (para la tabla principal)
     */
    public function ListarProgramasConModulosControlador()
    {
        $programas = ReporteNotasModelo::ObtenerTodosProgramasConModulosModelo();
        $contador = 0;

        foreach ($programas as $programa) {
            $contador++;

            // Determinar badge del grado académico
            $badgeGrado = '';
            switch (strtoupper($programa['GradoAcademico'])) {
                case 'MAESTRIA':
                case 'MAESTRÍA':
                    $badgeGrado = '<span class="badge badge-danger">MAESTRÍA</span>';
                    break;
                case 'DIPLOMADO':
                    $badgeGrado = '<span class="badge badge-primary">DIPLOMADO</span>';
                    break;
                case 'ESPECIALIDAD':
                    $badgeGrado = '<span class="badge badge-success">ESPECIALIDAD</span>';
                    break;
                default:
                    $badgeGrado = '<span class="badge badge-secondary">' . htmlspecialchars($programa['GradoAcademico']) . '</span>';
            }

            // data-*: los filtros de la página (Sede, Grado, Programa) filtran por estos valores
            echo '<tr data-programa-id="' . (int) $programa['ProgramaID'] . '"'
                . ' data-sede="' . htmlspecialchars($programa['Sede'] ?? '', ENT_QUOTES) . '"'
                . ' data-grado="' . htmlspecialchars(trim($programa['GradoAcademico'] ?? ''), ENT_QUOTES) . '">';
            echo '<td class="text-center">' . $contador . '</td>';
            echo '<td><strong>' . htmlspecialchars($programa['NombrePrograma']) . '</strong>'
                . ' <span class="rnt-version">' . htmlspecialchars(($programa['Version'] ?? '') ?: 'V-1') . '</span></td>';
            echo '<td class="text-center">' . htmlspecialchars($programa['Sede'] ?? '') . '</td>';
            echo '<td class="text-center">' . $badgeGrado . '</td>';
            echo '<td class="text-center">' . htmlspecialchars($programa['CodigoPrograma']) . '</td>';
            echo '<td class="text-center">' . ($programa['TotalModulos'] ?: '0') . '</td>';
            echo '<td class="text-center">' . ($programa['TotalEstudiantes'] ?: '0') . '</td>';
            echo '<td class="text-center">
                    <button type="button" class="btn btn-info btn-sm btnVerModulos"
                            data-programa-id="' . $programa['ProgramaID'] . '"
                            data-programa-nombre="' . htmlspecialchars($programa['NombrePrograma']) . '"
                            data-toggle="modal"
                            data-target="#ModalModulosPrograma"
                            title="Ver módulos">
                        <i class="fa fa-list"></i> Ver Módulos
                    </button>
                  </td>';
            echo '</tr>';
        }

        if ($contador == 0) {
            echo '<tr><td colspan="8" class="text-center text-muted">No hay programas registrados</td></tr>';
        }
    }

    /**
     * Obtener módulos de un programa (AJAX)
     */
    public function ObtenerModulosProgramaControlador()
    {
        if (isset($_POST['programaID'])) {
            $programaID = intval($_POST['programaID']);
            $modulos = ReporteNotasModelo::ObtenerModulosPorProgramaModelo($programaID);

            echo json_encode([
                'status' => 'success',
                'data' => $modulos
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'ID de programa no especificado'
            ]);
        }
    }

    /**
     * Obtener estudiantes con notas (AJAX)
     */
    public function ObtenerEstudiantesConNotasControlador()
    {
        if (isset($_POST['moduloID']) && isset($_POST['programaID'])) {
            $moduloID = intval($_POST['moduloID']);
            $programaID = intval($_POST['programaID']);

            $estudiantes = ReporteNotasModelo::ObtenerEstudiantesConNotasModelo($moduloID, $programaID);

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
     * Obtener auditoría completa de un módulo (AJAX)
     */
    public function ObtenerAuditoriaModuloControlador()
    {
        if (isset($_POST['moduloID']) && isset($_POST['programaID'])) {
            $moduloID = intval($_POST['moduloID']);
            $programaID = intval($_POST['programaID']);

            $auditoria = ReporteNotasModelo::ObtenerAuditoriaModuloModelo($moduloID, $programaID);
            $resumen = ReporteNotasModelo::ObtenerResumenAuditoriaModelo($moduloID, $programaID);

            echo json_encode([
                'status' => 'success',
                'data' => $auditoria,
                'resumen' => $resumen
            ]);
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Parámetros incompletos'
            ]);
        }
    }

    /**
     * Planillas de calificaciones ya generadas de un módulo (AJAX), para
     * volver a abrirlas e imprimirlas tal como salieron.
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
        echo json_encode([
            'status' => 'success',
            'data' => PlanillaGuardadaModelo::Listar($programaID, $moduloID, trim((string)($_POST['moduloCodigo'] ?? '')))
        ]);
    }

    /**
     * Obtener resumen de auditoría (AJAX)
     */
    public function ObtenerResumenAuditoriaControlador()
    {
        if (isset($_POST['moduloID']) && isset($_POST['programaID'])) {
            $moduloID = intval($_POST['moduloID']);
            $programaID = intval($_POST['programaID']);

            $resumen = ReporteNotasModelo::ObtenerResumenAuditoriaModelo($moduloID, $programaID);

            if ($resumen) {
                echo json_encode([
                    'status' => 'success',
                    'data' => $resumen
                ]);
            } else {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No se pudo obtener el resumen de auditoría'
                ]);
            }
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Parámetros incompletos'
            ]);
        }
    }

    /**
     * Resetear (borrar) las calificaciones de un módulo (AJAX). Solo ADM y con
     * motivo: la copia de las notas queda en calificacionreseteo.
     */
    /**
     * Cambiar la fecha de aprobación de las notas de un módulo (la que sale en el
     * Historial Académico). Solo ADM. fecha vacía = volver a la fecha de registro.
     */
    public function GuardarFechaAprobacionNotasControlador()
    {
        if (($_SESSION['Tipo'] ?? '') !== 'ADM') {
            echo json_encode(['status' => 'error', 'message' => 'Solo un administrador puede cambiar la fecha de aprobación']);
            return;
        }
        if (!ReporteNotasModelo::HayFechaAprobacionNotas()) {
            echo json_encode(['status' => 'error', 'message' => 'Falta ejecutar la migración 45 (mantenimiento/modulo_fecha_aprobacion.sql)']);
            return;
        }

        $moduloID = intval($_POST['moduloID'] ?? 0);
        $programaID = intval($_POST['programaID'] ?? 0);
        $fecha = trim($_POST['fecha'] ?? '');

        if ($moduloID <= 0 || $programaID <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetros incompletos']);
            return;
        }
        if ($fecha === '') {
            $fecha = null;
        } else {
            $valida = DateTime::createFromFormat('Y-m-d', $fecha);
            if (!$valida || $valida->format('Y-m-d') !== $fecha) {
                echo json_encode(['status' => 'error', 'message' => 'La fecha no es válida']);
                return;
            }
            if ($fecha > date('Y-m-d')) {
                echo json_encode(['status' => 'error', 'message' => 'La fecha de aprobación no puede ser posterior a hoy']);
                return;
            }
            // Las notas se aprueban cuando el módulo ya terminó: nunca antes de su fecha final
            $fechaFinal = ReporteNotasModelo::ObtenerFechaFinalModuloModelo($moduloID, $programaID);
            if ($fechaFinal && $fecha < $fechaFinal) {
                echo json_encode(['status' => 'error', 'message' => 'La fecha de aprobación no puede ser anterior a la fecha final del módulo (' . date('d/m/Y', strtotime($fechaFinal)) . ')']);
                return;
            }
        }

        if (!ReporteNotasModelo::GuardarFechaAprobacionNotasModelo($moduloID, $programaID, $fecha)) {
            echo json_encode(['status' => 'error', 'message' => 'No se pudo guardar la fecha']);
            return;
        }
        echo json_encode([
            'status' => 'success',
            'message' => $fecha === null
                ? 'Se volvió a usar la fecha en que se registró cada nota'
                : 'Fecha de aprobación guardada: ' . date('d/m/Y', strtotime($fecha)),
        ]);
    }

    public function ResetearCalificacionesModuloControlador()
    {
        if (($_SESSION['Tipo'] ?? '') !== 'ADM') {
            echo json_encode(['status' => 'error', 'message' => 'Solo un administrador puede resetear calificaciones']);
            return;
        }

        $moduloID = intval($_POST['moduloID'] ?? 0);
        $programaID = intval($_POST['programaID'] ?? 0);
        $motivo = trim($_POST['motivo'] ?? '');

        if ($moduloID <= 0 || $programaID <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetros incompletos']);
            return;
        }
        if (mb_strlen($motivo) < 5) {
            echo json_encode(['status' => 'error', 'message' => 'Indique el motivo del reseteo']);
            return;
        }

        $borradas = ReporteNotasModelo::ResetearCalificacionesModuloModelo(
            $moduloID, $programaID, $_SESSION['Usuario'] ?? null, mb_substr($motivo, 0, 255)
        );

        if ($borradas === false) {
            echo json_encode(['status' => 'error', 'message' => 'No se pudieron resetear las calificaciones']);
        } elseif ($borradas === 0) {
            echo json_encode(['status' => 'error', 'message' => 'El módulo no tiene calificaciones registradas']);
        } else {
            echo json_encode(['status' => 'success', 'message' => 'Se borraron ' . $borradas . ' calificación(es) del módulo', 'borradas' => $borradas]);
        }
    }
}
?>
