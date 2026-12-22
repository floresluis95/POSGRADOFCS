<?php
/**
 * Modelo de Calificaciones
 * Gestiona las calificaciones finales de los estudiantes
 */

require_once __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/configuracion.modelo.php'; // nota mínima de aprobación
require_once __DIR__ . '/matricula.modelo.php'; // quién cursa cada módulo (abandonos)

class CalificacionModelo
{
    /**
     * Obtener grados académicos disponibles
     * @return array
     */
    public static function ObtenerGradosAcademicosModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT DISTINCT GradoAcademico
                FROM programa
                WHERE Estado = 1
                ORDER BY GradoAcademico ASC"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerGradosAcademicosModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener programas por grado académico
     * @param string $gradoAcademico
     * @return array
     */
    public static function ObtenerProgramasPorGradoModelo($gradoAcademico)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    ProgramaID,
                    NombrePrograma,
                    Codigo,
                    GradoAcademico
                FROM programa
                WHERE GradoAcademico = :gradoAcademico
                AND Estado = 1
                ORDER BY NombrePrograma ASC"
            );
            $stmt->bindParam(":gradoAcademico", $gradoAcademico, PDO::PARAM_STR);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerProgramasPorGradoModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener módulos asignados a un docente por programa
     * @param int $docenteID
     * @param int $programaID
     * @return array
     */
    public static function ObtenerModulosDocentePorProgramaModelo($docenteID, $programaID)
    {
        try {
            // Primero verificar qué tabla de módulos usar
            // Verificamos si existe la tabla 'modulo' con el campo ProgramaID
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    ModuloID as Idmodulo,
                    NombreModulo as nombremodulo,
                    Codigo as codigomodulo,
                    DocenteID
                FROM modulo
                WHERE ProgramaID = :programaID
                AND DocenteID = :docenteID
                AND Estado = 1
                ORDER BY Codigo ASC"
            );
            $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
            $stmt->bindParam(":docenteID", $docenteID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            // Si falla, intentar con la tabla 'modulos' (con 's')
            try {
                $stmt = Conexion::Conectar()->prepare(
                    "SELECT DISTINCT
                        m.Idmodulo,
                        m.nombremodulo,
                        m.codigomodulo,
                        m.DocenteID
                    FROM modulos m
                    INNER JOIN estudianteprograma ep ON m.idinscripcion = ep.idInscripcion
                    WHERE ep.ProgramaID = :programaID
                    AND m.DocenteID = :docenteID
                    AND m.estadomodulo = 'ACTIVO'
                    ORDER BY m.codigomodulo ASC"
                );
                $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
                $stmt->bindParam(":docenteID", $docenteID, PDO::PARAM_INT);
                $stmt->execute();
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (PDOException $e2) {
                error_log("Error en ObtenerModulosDocentePorProgramaModelo: " . $e2->getMessage());
                return [];
            }
        }
    }

    /**
     * Obtener estudiantes inscritos en un módulo específico
     * @param int $moduloID
     * @param int $programaID
     * @return array
     */
    public static function ObtenerEstudiantesPorModuloModelo($moduloID, $programaID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    e.EstudianteID,
                    e.Nombre,
                    e.Apaterno,
                    e.Amaterno,
                    e.Ci,
                    ep.Estado AS EstadoInscripcion,
                    c.CalificacionID,
                    c.Nota,
                    c.FechaRegistro
                FROM estudiante e
                INNER JOIN estudianteprograma ep ON e.EstudianteID = ep.EstudianteID
                LEFT JOIN calificacion c ON e.EstudianteID = c.EstudianteID
                    AND c.Idmodulo = :moduloID
                    AND c.ProgramaId = :programaID
                WHERE ep.ProgramaID = :programaID
                AND " . MatriculaModelos::SqlCursaModulo('ep', ':moduloID') . "
                ORDER BY e.Apaterno, e.Amaterno, e.Nombre ASC"
            );
            $stmt->bindParam(":moduloID", $moduloID, PDO::PARAM_INT);
            $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerEstudiantesPorModuloModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Guardar o actualizar calificaciones
     * @param array $datos
     * @return string
     */
    public static function GuardarCalificacionesModelo($datos)
    {
        try {
            $pdo = Conexion::Conectar();
            $pdo->beginTransaction();

            $programaID = $datos['programaID'];
            $moduloID = $datos['moduloID'];
            $calificaciones = $datos['calificaciones'];
            // Fecha elegida en Registrar Notas (ya validada en el controlador); si no
            // llegó (página del docente), la de hoy como siempre. Al volver a guardar
            // con fecha elegida, también se corrige la de las notas ya registradas.
            $fechaElegida = !empty($datos['fechaRegistro']);
            $fechaRegistro = $fechaElegida ? $datos['fechaRegistro'] : date('Y-m-d');
            $actualizarFecha = $fechaElegida ? 'FechaRegistro = VALUES(FechaRegistro),' : '';

            // Obtener el ID del usuario actual de la sesión
            $usuarioRegistroID = null;
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }

            // El sistema guarda $_SESSION['Usuario'] pero no $_SESSION['ID']
            // Necesitamos obtener el ID basándonos en el Usuario
            if (isset($_SESSION['Usuario'])) {
                $stmtUser = $pdo->prepare("SELECT ID FROM usuario WHERE Usuario = :usuario LIMIT 1");
                $stmtUser->bindParam(":usuario", $_SESSION['Usuario'], PDO::PARAM_STR);
                $stmtUser->execute();
                $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);
                if ($userRow) {
                    $usuarioRegistroID = $userRow['ID'];
                }
            }

            // ¿Primer registro del módulo? (todavía no tiene ninguna nota)
            $stmtPrevias = $pdo->prepare("SELECT COUNT(*) FROM calificacion WHERE Idmodulo = :moduloID AND ProgramaId = :programaID");
            $stmtPrevias->execute([':moduloID' => $moduloID, ':programaID' => $programaID]);
            $primerRegistro = ((int) $stmtPrevias->fetchColumn()) === 0;

            $guardados = 0;
            $estado = 'REGISTRADO'; // Estado por defecto para las calificaciones

            foreach ($calificaciones as $calificacion) {
                $estudianteID = $calificacion['estudianteID'];
                $nota = $calificacion['nota'];

                // Validar nota
                if ($nota < 0 || $nota > 100) {
                    error_log("Nota fuera de rango: $nota para estudiante: $estudianteID");
                    continue;
                }

                // Log para debug
                error_log("Guardando calificación: EstudianteID=$estudianteID, ProgramaID=$programaID, ModuloID=$moduloID, Nota=$nota");

                // Verificar si ya existe la calificación para determinar si es INSERT o UPDATE
                $stmtCheck = $pdo->prepare(
                    "SELECT CalificacionID FROM calificacion
                    WHERE EstudianteID = :estudianteID
                    AND ProgramaId = :programaID
                    AND Idmodulo = :moduloID"
                );
                $stmtCheck->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
                $stmtCheck->bindParam(":programaID", $programaID, PDO::PARAM_INT);
                $stmtCheck->bindParam(":moduloID", $moduloID, PDO::PARAM_INT);
                $stmtCheck->execute();
                $existeCalificacion = $stmtCheck->fetch(PDO::FETCH_ASSOC);

                // Preparar statement individual para cada calificación
                $stmt = $pdo->prepare(
                    "INSERT INTO calificacion
                    (EstudianteID, ProgramaId, Idmodulo, Nota, estado, FechaRegistro, UsuarioRegistroID)
                    VALUES (:estudianteID, :programaID, :moduloID, :nota, :estado, :fechaRegistro, :usuarioRegistroID)
                    ON DUPLICATE KEY UPDATE
                    Nota = VALUES(Nota),
                    estado = VALUES(estado),
                    $actualizarFecha
                    UsuarioModificacionID = :usuarioModificacionID,
                    FechaModificacion = NOW()"
                );

                $stmt->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
                $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
                $stmt->bindParam(":moduloID", $moduloID, PDO::PARAM_INT);
                $stmt->bindParam(":nota", $nota, PDO::PARAM_STR);
                $stmt->bindParam(":estado", $estado, PDO::PARAM_STR);
                $stmt->bindParam(":fechaRegistro", $fechaRegistro, PDO::PARAM_STR);

                // Manejar usuarioRegistroID como NULL si no se encontró
                if ($usuarioRegistroID === null) {
                    $stmt->bindValue(":usuarioRegistroID", null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindParam(":usuarioRegistroID", $usuarioRegistroID, PDO::PARAM_INT);
                }

                // Bind para UsuarioModificacionID (solo se usa en UPDATE)
                if ($usuarioRegistroID === null) {
                    $stmt->bindValue(":usuarioModificacionID", null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindParam(":usuarioModificacionID", $usuarioRegistroID, PDO::PARAM_INT);
                }

                try {
                    if ($stmt->execute()) {
                        $guardados++;
                        error_log("Calificación guardada exitosamente para estudiante: $estudianteID");
                    } else {
                        error_log("Error al ejecutar statement para estudiante: $estudianteID - " . print_r($stmt->errorInfo(), true));
                    }
                } catch (PDOException $e) {
                    error_log("Error PDO al guardar calificación: " . $e->getMessage());
                }
            }

            if ($guardados > 0) {
                // Primer registro con fecha elegida: esa fecha queda como fecha de aprobación
                // del módulo (Historial Académico). Después el ADM la puede cambiar en Reporte
                // de Notas > Editar; volver a guardar notas ya no la toca.
                if ($primerRegistro && $fechaElegida) {
                    require_once __DIR__ . '/reportenotas.modelo.php';
                    if (ReporteNotasModelo::HayFechaAprobacionNotas()) {
                        $stmtAprob = $pdo->prepare("UPDATE modulos SET FechaAprobacionNotas = :fecha WHERE Idmodulo = :moduloID AND ProgramaId = :programaID");
                        $stmtAprob->execute([':fecha' => $fechaRegistro, ':moduloID' => $moduloID, ':programaID' => $programaID]);
                    }
                }
                $pdo->commit();
                return "exitoso";
            } else {
                $pdo->rollBack();
                return "error";
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en GuardarCalificacionesModelo: " . $e->getMessage());
            return "error";
        }
    }

    /**
     * SQL de la fecha de aprobación vigente de las notas de un módulo: la que quedó al
     * guardar las notas por primera vez o la que el ADM cambió en Reporte de Notas
     * (modulos.FechaAprobacionNotas, migración 45); en módulos de antes, la fecha de
     * registro de las notas (la última, como la muestra Reporte de Notas).
     * @param string $alias alias de la tabla modulos
     * @param string $programa expresión SQL del ProgramaID
     */
    public static function SqlFechaAprobacionModulo($alias, $programa)
    {
        require_once __DIR__ . '/reportenotas.modelo.php';
        $registro = "(SELECT DATE(MAX(cfa.FechaRegistro)) FROM calificacion cfa
                      WHERE cfa.Idmodulo = $alias.Idmodulo AND cfa.ProgramaId = $programa)";
        return ReporteNotasModelo::HayFechaAprobacionNotas()
            ? "COALESCE($alias.FechaAprobacionNotas, $registro)"
            : $registro;
    }

    /**
     * Fecha final de un módulo ('AAAA-MM-DD') o null si no tiene.
     */
    public static function ObtenerFechaFinalModuloModelo($moduloID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare("SELECT FechaFinal FROM modulos WHERE Idmodulo = :id LIMIT 1");
            $stmt->bindValue(':id', (int) $moduloID, PDO::PARAM_INT);
            $stmt->execute();
            $fecha = $stmt->fetchColumn();
            return $fecha ? substr($fecha, 0, 10) : null;
        } catch (PDOException $e) {
            error_log("Error en ObtenerFechaFinalModuloModelo: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Listar todos los docentes
     * @return array
     */
    public static function ListarTodosLosDocentesModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    DocenteID,
                    Ci,
                    Complemento,
                    Exp,
                    Nombre,
                    Apaterno,
                    Amaterno,
                    Especialidad,
                    CedulaProfesional,
                    Direccion,
                    Menciones
                FROM docente
                ORDER BY Apaterno, Amaterno, Nombre ASC"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarTodosLosDocentesModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Sedes que tienen al menos un módulo asignado a algún docente. Se usa
     * para el filtro previo a la selección de docente en "Registro de
     * Calificaciones".
     * @return array
     */
    public static function ObtenerSedesConAsignacionesModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT DISTINCT p.Sede
                 FROM modulos m
                 INNER JOIN programa p ON m.ProgramaId = p.ProgramaID
                 WHERE p.Sede IS NOT NULL AND p.Sede <> ''
                 ORDER BY p.Sede ASC"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerSedesConAsignacionesModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Programas que tienen al menos un módulo asignado a algún docente,
     * opcionalmente acotado a una sede. Se usa para el filtro previo a la
     * selección de docente en "Registro de Calificaciones".
     * @param string $sede
     * @return array
     */
    public static function ObtenerProgramasConAsignacionesModelo($sede = '')
    {
        try {
            $sql = "SELECT DISTINCT p.ProgramaID, p.NombrePrograma, p.GradoAcademico, p.Codigo as CodigoPrograma, p.Version, p.Estado, p.Sede
                    FROM modulos m
                    INNER JOIN programa p ON m.ProgramaId = p.ProgramaID";
            $parametros = [];

            if (!empty($sede)) {
                $sql .= " WHERE p.Sede = :sede";
                $parametros[':sede'] = $sede;
            }

            $sql .= " ORDER BY p.NombrePrograma ASC";

            $stmt = Conexion::Conectar()->prepare($sql);
            foreach ($parametros as $clave => $valor) {
                $stmt->bindValue($clave, $valor, PDO::PARAM_STR);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerProgramasConAsignacionesModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Módulos de un programa que ya tienen docente asignado, para el filtro
     * "Módulo" de "Registro de Calificaciones" (depende del Programa elegido).
     * Orden de creación: los códigos son romanos ("MODULO IX" < "MODULO V" como texto).
     * @param int $programaID
     * @return array
     */
    public static function ObtenerModulosConDocentePorProgramaModelo($programaID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT m.Idmodulo, m.nombremodulo, m.codigomodulo, m.estadomodulo AS EstadoModulo, m.DocenteID
                 FROM modulos m
                 WHERE m.ProgramaId = :programaID AND m.DocenteID IS NOT NULL AND m.DocenteID <> 0
                 ORDER BY m.Idmodulo"
            );
            $stmt->bindValue(':programaID', (int)$programaID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerModulosConDocentePorProgramaModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Docentes que tienen al menos un módulo asignado que coincide con la
     * sede, el programa y/o el código de programa indicados (todos opcionales).
     * Se usa para acotar el SELECT de docente de "Registro de Calificaciones"
     * según los filtros de Sede/Programa/Código elegidos.
     * @param string $sede
     * @param string|int $programaID
     * @param string $codigoPrograma
     * @return array
     */
    public static function ListarDocentesConAsignacionesFiltradoModelo($sede = '', $programaID = '', $codigoPrograma = '', $moduloID = '')
    {
        try {
            $sql = "SELECT DISTINCT
                        d.DocenteID, d.Ci, d.Complemento, d.Exp, d.Nombre, d.Apaterno, d.Amaterno,
                        d.Especialidad, d.Menciones
                    FROM docente d
                    INNER JOIN modulos m ON m.DocenteID = d.DocenteID
                    INNER JOIN programa p ON m.ProgramaId = p.ProgramaID";
            $condiciones = [];
            $parametros = [];

            if (!empty($sede)) {
                $condiciones[] = "p.Sede = :sede";
                $parametros[':sede'] = $sede;
            }
            if (!empty($programaID)) {
                $condiciones[] = "p.ProgramaID = :programaID";
                $parametros[':programaID'] = (int)$programaID;
            }
            if (!empty($codigoPrograma)) {
                $condiciones[] = "p.Codigo = :codigoPrograma";
                $parametros[':codigoPrograma'] = $codigoPrograma;
            }
            if (!empty($moduloID)) {
                $condiciones[] = "m.Idmodulo = :moduloID";
                $parametros[':moduloID'] = (int)$moduloID;
            }

            if (!empty($condiciones)) {
                $sql .= " WHERE " . implode(' AND ', $condiciones);
            }

            $sql .= " ORDER BY d.Apaterno, d.Amaterno, d.Nombre ASC";

            $stmt = Conexion::Conectar()->prepare($sql);
            foreach ($parametros as $clave => $valor) {
                $stmt->bindValue($clave, $valor, is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarDocentesConAsignacionesFiltradoModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener todas las asignaciones de un docente (módulos asignados con detalle)
     * @param int $docenteID
     * @return array
     */
    public static function ObtenerAsignacionesDocenteModelo($docenteID)
    {
        try {
            // Consulta para tabla modulos (con 's') usando ProgramaId directamente
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    " . self::SqlFechaAprobacionModulo('m', 'p.ProgramaID') . " AS FechaAprobacion,
                    m.Idmodulo,
                    m.nombremodulo,
                    m.codigomodulo,
                    m.DocenteID,
                    m.estadomodulo as EstadoModulo,
                    m.ValidadoPor,
                    m.FechaValidacion,
                    m.FechaInicio,
                    m.FechaFinal,
                    p.ProgramaID,
                    p.NombrePrograma,
                    p.GradoAcademico,
                    p.Codigo as CodigoPrograma,
                    p.Sigla,
                    p.Sede,
                    (SELECT COUNT(DISTINCT epm.EstudianteID)
                     FROM estudianteprograma epm
                     WHERE epm.ProgramaID = p.ProgramaID
                     AND " . MatriculaModelos::SqlCursaModulo('epm', 'm.Idmodulo') . ") as TotalEstudiantes,
                    (SELECT COUNT(*)
                     FROM calificacion c
                     WHERE c.Idmodulo = m.Idmodulo
                     AND c.ProgramaId = p.ProgramaID
                     AND c.Nota IS NOT NULL) as TotalCalificados,
                    (SELECT MAX(c.FechaRegistro)
                     FROM calificacion c
                     WHERE c.Idmodulo = m.Idmodulo
                     AND c.ProgramaId = p.ProgramaID) as UltimaCalificacion,
                    (SELECT c.estado
                     FROM calificacion c
                     WHERE c.Idmodulo = m.Idmodulo
                     AND c.ProgramaId = p.ProgramaID
                     LIMIT 1) as EstadoCalificacion,
                    (SELECT
                        CASE
                            WHEN u.DocenteID IS NOT NULL THEN CONCAT(d.Nombre, ' ', d.Apaterno)
                            WHEN u.EstudianteID IS NOT NULL THEN CONCAT(e.Nombre, ' ', e.Apaterno)
                            ELSE u.Usuario
                        END
                     FROM calificacion c
                     LEFT JOIN usuario u ON c.UsuarioRegistroID = u.ID
                     LEFT JOIN docente d ON u.DocenteID = d.DocenteID
                     LEFT JOIN estudiante e ON u.EstudianteID = e.EstudianteID
                     WHERE c.Idmodulo = m.Idmodulo
                     AND c.ProgramaId = p.ProgramaID
                     AND c.UsuarioRegistroID IS NOT NULL
                     LIMIT 1) as RegistradoPor,
                    (SELECT u.Tipo
                     FROM calificacion c
                     LEFT JOIN usuario u ON c.UsuarioRegistroID = u.ID
                     WHERE c.Idmodulo = m.Idmodulo
                     AND c.ProgramaId = p.ProgramaID
                     AND c.UsuarioRegistroID IS NOT NULL
                     LIMIT 1) as TipoUsuarioRegistro,
                    (SELECT CONCAT(d2.Nombre, ' ', d2.Apaterno)
                     FROM docente d2
                     WHERE d2.DocenteID = m.ValidadoPor
                     LIMIT 1) as NombreValidador
                FROM modulos m
                INNER JOIN programa p ON m.ProgramaId = p.ProgramaID
                WHERE m.DocenteID = :docenteID
                ORDER BY p.GradoAcademico, p.NombrePrograma, m.codigomodulo"
            );
            $stmt->bindParam(":docenteID", $docenteID, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (count($result) > 0) {
                return $result;
            }

            // Si no hay resultados, intentar con tabla modulo (sin 's')
            $stmt2 = Conexion::Conectar()->prepare(
                "SELECT
                    m.ModuloID as Idmodulo,
                    m.NombreModulo as nombremodulo,
                    m.Codigo as codigomodulo,
                    m.DocenteID,
                    p.ProgramaID,
                    p.NombrePrograma,
                    p.GradoAcademico,
                    p.Codigo as CodigoPrograma,
                    p.Sigla,
                    (SELECT COUNT(DISTINCT EstudianteID)
                     FROM estudianteprograma
                     WHERE ProgramaID = p.ProgramaID
                     AND Estado = 'ACTIVO') as TotalEstudiantes,
                    (SELECT COUNT(*)
                     FROM calificacion c
                     WHERE c.Idmodulo = m.ModuloID
                     AND c.ProgramaId = p.ProgramaID
                     AND c.Nota IS NOT NULL) as TotalCalificados,
                    (SELECT MAX(c.FechaRegistro)
                     FROM calificacion c
                     WHERE c.Idmodulo = m.ModuloID
                     AND c.ProgramaId = p.ProgramaID) as UltimaCalificacion,
                    (SELECT c.estado
                     FROM calificacion c
                     WHERE c.Idmodulo = m.ModuloID
                     AND c.ProgramaId = p.ProgramaID
                     LIMIT 1) as EstadoCalificacion,
                    (SELECT
                        CASE
                            WHEN u.DocenteID IS NOT NULL THEN CONCAT(d.Nombre, ' ', d.Apaterno)
                            WHEN u.EstudianteID IS NOT NULL THEN CONCAT(e.Nombre, ' ', e.Apaterno)
                            ELSE u.Usuario
                        END
                     FROM calificacion c
                     LEFT JOIN usuario u ON c.UsuarioRegistroID = u.ID
                     LEFT JOIN docente d ON u.DocenteID = d.DocenteID
                     LEFT JOIN estudiante e ON u.EstudianteID = e.EstudianteID
                     WHERE c.Idmodulo = m.ModuloID
                     AND c.ProgramaId = p.ProgramaID
                     AND c.UsuarioRegistroID IS NOT NULL
                     LIMIT 1) as RegistradoPor,
                    (SELECT u.Tipo
                     FROM calificacion c
                     LEFT JOIN usuario u ON c.UsuarioRegistroID = u.ID
                     WHERE c.Idmodulo = m.ModuloID
                     AND c.ProgramaId = p.ProgramaID
                     AND c.UsuarioRegistroID IS NOT NULL
                     LIMIT 1) as TipoUsuarioRegistro
                FROM modulo m
                INNER JOIN programa p ON m.ProgramaID = p.ProgramaID
                WHERE m.DocenteID = :docenteID
                AND m.Estado = 1
                ORDER BY p.GradoAcademico, p.NombrePrograma, m.Codigo"
            );
            $stmt2->bindParam(":docenteID", $docenteID, PDO::PARAM_INT);
            $stmt2->execute();
            return $stmt2->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("Error en ObtenerAsignacionesDocenteModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener información del docente por CI (usuario)
     * @param string $ci - CI del docente (que coincide con usuario.Usuario)
     * @return array|null
     */
    public static function ObtenerDocentePorCIModelo($ci)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    DocenteID,
                    Ci,
                    Complemento,
                    Exp,
                    Nombre,
                    Apaterno,
                    Amaterno,
                    Especialidad,
                    Menciones
                FROM docente
                WHERE Ci = :ci
                LIMIT 1"
            );
            $stmt->bindParam(":ci", $ci, PDO::PARAM_STR);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerDocentePorCIModelo: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Obtener información del docente por ID de usuario
     * @param int $usuarioID
     * @return array|null
     */
    public static function ObtenerDocentePorUsuarioModelo($usuarioID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    d.DocenteID,
                    d.Nombre,
                    d.Apaterno,
                    d.Amaterno,
                    d.Ci
                FROM docente d
                INNER JOIN usuario u ON d.Ci = u.Usuario
                WHERE u.IdUsuario = :usuarioID
                LIMIT 1"
            );
            $stmt->bindParam(":usuarioID", $usuarioID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerDocentePorUsuarioModelo: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Buscar calificaciones por diferentes criterios
     * @param string $tipoBusqueda - 'ci', 'nombre', 'apellido'
     * @param string $valor - Valor a buscar
     * @param int|null $programaID - ID del programa (opcional)
     * @return array
     */
    public static function BuscarCalificacionesEstudianteModelo($tipoBusqueda, $valor, $programaID = null)
    {
        try {
            // Fecha que se muestra: la de aprobación del módulo que el ADM fija en Reporte de
            // Notas (migración 45); si no tiene, la fecha en que se registró la nota.
            require_once __DIR__ . '/reportenotas.modelo.php';
            $fechaAprobacion = ReporteNotasModelo::HayFechaAprobacionNotas()
                ? 'COALESCE(m.FechaAprobacionNotas, c.FechaRegistro)'
                : 'c.FechaRegistro';

            $sql = "SELECT
                        e.EstudianteID,
                        e.Ci,
                        e.Complemento,
                        e.Exp,
                        e.Nombre,
                        e.Apaterno,
                        e.Amaterno,
                        m.nombremodulo as NombreModulo,
                        m.codigomodulo as CodigoModulo,
                        c.Nota,
                        c.estado as Estado,
                        $fechaAprobacion AS FechaRegistro,
                        p.ProgramaID,
                        p.NombrePrograma,
                        p.GradoAcademico,
                        (SELECT ep.Estado FROM estudianteprograma ep
                         WHERE ep.EstudianteID = e.EstudianteID AND ep.ProgramaID = p.ProgramaID
                         ORDER BY (ep.Estado = 'ACTIVO') DESC LIMIT 1) AS EstadoInscripcion
                    FROM calificacion c
                    INNER JOIN estudiante e ON c.EstudianteID = e.EstudianteID
                    INNER JOIN modulos m ON c.Idmodulo = m.Idmodulo
                    INNER JOIN programa p ON c.ProgramaId = p.ProgramaID
                    WHERE 1=1";

            $params = [];

            // Agregar condición según tipo de búsqueda
            switch ($tipoBusqueda) {
                // Un solo buscador: números = C.I. (empieza por); texto = cada palabra
                // debe estar en el nombre completo, en cualquier orden ("ala ilsen").
                case 'general':
                    if (preg_match('/^\d+$/', $valor)) {
                        $sql .= " AND e.Ci LIKE :valor";
                        $params[':valor'] = $valor . '%';
                    } else {
                        $palabras = array_slice(preg_split('/\s+/u', $valor, -1, PREG_SPLIT_NO_EMPTY), 0, 5);
                        foreach ($palabras as $i => $palabra) {
                            $sql .= " AND CONCAT_WS(' ', e.Nombre, e.Apaterno, e.Amaterno) LIKE :p$i";
                            $params[":p$i"] = '%' . $palabra . '%';
                        }
                    }
                    break;
                case 'ci':
                    $sql .= " AND e.Ci LIKE :valor";
                    $params[':valor'] = "%$valor%";
                    break;
                case 'nombre':
                    $sql .= " AND e.Nombre LIKE :valor";
                    $params[':valor'] = "%$valor%";
                    break;
                case 'apellido':
                    $sql .= " AND (e.Apaterno LIKE :valor OR e.Amaterno LIKE :valor)";
                    $params[':valor'] = "%$valor%";
                    break;
            }

            // Agregar filtro de programa si se especifica
            if ($programaID !== null && $programaID !== '') {
                $sql .= " AND c.ProgramaId = :programaID";
                $params[':programaID'] = $programaID;
            }

            // Orden de los módulos por su número (MODULO II antes que MODULO X)
            $sql .= " ORDER BY e.Apaterno, e.Amaterno, e.Nombre, p.NombrePrograma, m.Idmodulo LIMIT 500";

            $stmt = Conexion::Conectar()->prepare($sql);

            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }

            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("Error en BuscarCalificacionesEstudianteModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener todas las calificaciones de un estudiante específico
     * @param int $estudianteID
     * @return array
     */
    public static function ObtenerCalificacionesPorEstudianteModelo($estudianteID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    c.CalificacionID,
                    c.Nota,
                    c.estado,
                    c.FechaRegistro,
                    m.nombremodulo as NombreModulo,
                    m.codigomodulo as CodigoModulo,
                    p.NombrePrograma,
                    p.GradoAcademico,
                    p.ProgramaID
                FROM calificacion c
                INNER JOIN modulos m ON c.Idmodulo = m.Idmodulo
                INNER JOIN programa p ON c.ProgramaId = p.ProgramaID
                WHERE c.EstudianteID = :estudianteID
                ORDER BY p.NombrePrograma, m.codigomodulo"
            );
            $stmt->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("Error en ObtenerCalificacionesPorEstudianteModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener lista de programas con calificaciones registradas
     * @return array
     */
    public static function ObtenerProgramasConCalificacionesModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT DISTINCT
                    p.ProgramaID,
                    p.NombrePrograma,
                    p.Codigo,
                    p.GradoAcademico
                FROM programa p
                INNER JOIN calificacion c ON p.ProgramaID = c.ProgramaId
                WHERE p.Estado = 1
                ORDER BY p.GradoAcademico, p.NombrePrograma"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("Error en ObtenerProgramasConCalificacionesModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener estudiante por ID
     * @param int $estudianteID - ID del estudiante
     * @return array|null
     */
    public static function ObtenerEstudiantePorIDModelo($estudianteID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    EstudianteID,
                    Ci,
                    Complemento,
                    Exp,
                    Nombre,
                    Apaterno,
                    Amaterno,
                    Correo,
                    Telefono,
                    Celular,
                    Direccion,
                    Estado
                FROM estudiante
                WHERE EstudianteID = :estudianteID
                AND Estado = 1
                LIMIT 1"
            );
            $stmt->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerEstudiantePorIDModelo: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Obtener estudiante por CI (usuario)
     * @param string $ci - CI del estudiante
     * @return array|null
     */
    public static function ObtenerEstudiantePorCIModelo($ci)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    EstudianteID,
                    Ci,
                    Complemento,
                    Exp,
                    Nombre,
                    Apaterno,
                    Amaterno,
                    Correo,
                    Telefono,
                    Celular,
                    Direccion,
                    Estado
                FROM estudiante
                WHERE Ci = :ci
                AND Estado = 1
                LIMIT 1"
            );
            $stmt->bindParam(":ci", $ci, PDO::PARAM_STR);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerEstudiantePorCIModelo: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Obtener programas inscritos de un estudiante
     * @param int $estudianteID
     * @return array
     */
    public static function ObtenerProgramasEstudianteModelo($estudianteID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT DISTINCT
                    p.ProgramaID,
                    p.NombrePrograma,
                    p.Codigo,
                    p.GradoAcademico,
                    p.Version,
                    p.Estado AS EstadoPrograma,
                    ep.FechaInscripcion,
                    ep.Estado,
                    (SELECT COUNT(*)
                     FROM calificacion c
                     WHERE c.EstudianteID = :estudianteID
                     AND c.ProgramaId = p.ProgramaID) as TotalModulosConNota
                FROM programa p
                INNER JOIN estudianteprograma ep ON p.ProgramaID = ep.ProgramaID
                WHERE ep.EstudianteID = :estudianteID
                AND ep.Estado = 'ACTIVO'
                ORDER BY ep.FechaInscripcion DESC, p.NombrePrograma"
            );
            $stmt->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerProgramasEstudianteModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener calificaciones de un estudiante por programa
     * @param int $estudianteID
     * @param int $programaID
     * @return array
     */
    public static function ObtenerCalificacionesEstudianteProgramaModelo($estudianteID, $programaID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    c.CalificacionID,
                    c.Nota,
                    c.estado,
                    c.FechaRegistro,
                    m.nombremodulo as NombreModulo,
                    m.codigomodulo as CodigoModulo,
                    m.Idmodulo,
                    d.Nombre as DocenteNombre,
                    d.Apaterno as DocenteApaterno,
                    d.Amaterno as DocenteAmaterno,
                    p.NombrePrograma,
                    p.GradoAcademico
                FROM calificacion c
                INNER JOIN modulos m ON c.Idmodulo = m.Idmodulo
                INNER JOIN programa p ON c.ProgramaId = p.ProgramaID
                LEFT JOIN docente d ON m.DocenteID = d.DocenteID
                WHERE c.EstudianteID = :estudianteID
                AND c.ProgramaId = :programaID
                ORDER BY m.codigomodulo ASC"
            );
            $stmt->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
            $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerCalificacionesEstudianteProgramaModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener resumen de calificaciones de un estudiante
     * @param int $estudianteID
     * @param int $programaID
     * @return array
     */
    public static function ObtenerResumenCalificacionesModelo($estudianteID, $programaID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    COUNT(*) as TotalModulos,
                    SUM(CASE WHEN c.Nota >= " . ConfiguracionModelo::NotaAprobacion() . " THEN 1 ELSE 0 END) as ModulosAprobados,
                    SUM(CASE WHEN c.Nota < " . ConfiguracionModelo::NotaAprobacion() . " THEN 1 ELSE 0 END) as ModulosReprobados,
                    ROUND(AVG(c.Nota), 0) as PromedioGeneral,
                    MAX(c.Nota) as NotaMaxima,
                    MIN(c.Nota) as NotaMinima
                FROM calificacion c
                WHERE c.EstudianteID = :estudianteID
                AND c.ProgramaId = :programaID"
            );
            $stmt->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
            $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerResumenCalificacionesModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Verificar si existe índice único en la tabla calificacion
     * Si no existe, lo crea para evitar duplicados
     */
    public static function VerificarIndiceUnicoCalificacion()
    {
        try {
            $pdo = Conexion::Conectar();

            // Verificar si existe el índice
            $stmt = $pdo->prepare(
                "SHOW INDEX FROM calificacion WHERE Key_name = 'idx_estudiante_programa_modulo'"
            );
            $stmt->execute();
            $result = $stmt->fetch();

            if (!$result) {
                // Crear índice único
                $pdo->exec(
                    "ALTER TABLE calificacion
                    ADD UNIQUE INDEX idx_estudiante_programa_modulo (EstudianteID, ProgramaId, Idmodulo)"
                );
                error_log("Índice único creado en tabla calificacion");
            }
        } catch (PDOException $e) {
            error_log("Error al verificar índice único: " . $e->getMessage());
        }
    }

    /**
     * Validar y cerrar un módulo
     * Cambia el estado del módulo a VALIDADO para que ya no se pueda editar
     * @param int $moduloID
     * @param int $usuarioID - ID del usuario que valida (normalmente el docente)
     * @return array
     */
    public static function ValidarCerrarModuloModelo($moduloID, $usuarioID)
    {
        try {
            $pdo = Conexion::Conectar();
            $pdo->beginTransaction();

            // Obtener el DocenteID del usuario si es docente
            $docenteID = null;
            $stmtUser = $pdo->prepare(
                "SELECT DocenteID FROM usuario WHERE ID = :usuarioID LIMIT 1"
            );
            $stmtUser->bindParam(":usuarioID", $usuarioID, PDO::PARAM_INT);
            $stmtUser->execute();
            $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if ($userRow && $userRow['DocenteID']) {
                $docenteID = $userRow['DocenteID'];
            }

            // Verificar que el módulo existe y pertenece al docente
            $stmtCheck = $pdo->prepare(
                "SELECT Idmodulo, DocenteID, estadomodulo
                FROM modulos
                WHERE Idmodulo = :moduloID"
            );
            $stmtCheck->bindParam(":moduloID", $moduloID, PDO::PARAM_INT);
            $stmtCheck->execute();
            $modulo = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$modulo) {
                $pdo->rollBack();
                return [
                    'status' => 'error',
                    'message' => 'Módulo no encontrado'
                ];
            }

            // Verificar que el docente es el propietario del módulo (opcional, se puede comentar si el admin debe poder validar cualquier módulo)
            // if ($docenteID && $modulo['DocenteID'] != $docenteID) {
            //     $pdo->rollBack();
            //     return [
            //         'status' => 'error',
            //         'message' => 'No tiene permisos para validar este módulo'
            //     ];
            // }

            // Verificar que el módulo no esté ya validado o cerrado
            if ($modulo['estadomodulo'] == 'VALIDADO' || $modulo['estadomodulo'] == 'CERRADO') {
                $pdo->rollBack();
                return [
                    'status' => 'warning',
                    'message' => 'El módulo ya está validado o cerrado'
                ];
            }

            // Actualizar el estado del módulo a VALIDADO
            $stmt = $pdo->prepare(
                "UPDATE modulos
                SET estadomodulo = 'VALIDADO',
                    ValidadoPor = :usuarioID,
                    FechaValidacion = NOW()
                WHERE Idmodulo = :moduloID"
            );
            $stmt->bindParam(":usuarioID", $usuarioID, PDO::PARAM_INT);
            $stmt->bindParam(":moduloID", $moduloID, PDO::PARAM_INT);

            if ($stmt->execute()) {
                $pdo->commit();
                return [
                    'status' => 'success',
                    'message' => 'Módulo validado y cerrado exitosamente'
                ];
            } else {
                $pdo->rollBack();
                return [
                    'status' => 'error',
                    'message' => 'Error al validar el módulo'
                ];
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en ValidarCerrarModuloModelo: " . $e->getMessage());
            return [
                'status' => 'error',
                'message' => 'Error al validar el módulo: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Reabrir un módulo validado
     * Solo puede hacerlo un administrador
     * @param int $moduloID
     * @param int $usuarioID
     * @return array
     */
    public static function ReabrirModuloModelo($moduloID, $usuarioID)
    {
        try {
            $pdo = Conexion::Conectar();
            $pdo->beginTransaction();

            // Verificar que el usuario es administrador
            $stmtUser = $pdo->prepare(
                "SELECT Tipo FROM usuario WHERE ID = :usuarioID LIMIT 1"
            );
            $stmtUser->bindParam(":usuarioID", $usuarioID, PDO::PARAM_INT);
            $stmtUser->execute();
            $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if (!$userRow || $userRow['Tipo'] != 'ADM') {
                $pdo->rollBack();
                return [
                    'status' => 'error',
                    'message' => 'Solo los administradores pueden reabrir módulos validados'
                ];
            }

            // Reabrir el módulo
            $stmt = $pdo->prepare(
                "UPDATE modulos
                SET estadomodulo = 'ACTIVO',
                    ValidadoPor = NULL,
                    FechaValidacion = NULL
                WHERE Idmodulo = :moduloID"
            );
            $stmt->bindParam(":moduloID", $moduloID, PDO::PARAM_INT);

            if ($stmt->execute()) {
                $pdo->commit();
                return [
                    'status' => 'success',
                    'message' => 'Módulo reabierto exitosamente'
                ];
            } else {
                $pdo->rollBack();
                return [
                    'status' => 'error',
                    'message' => 'Error al reabrir el módulo'
                ];
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en ReabrirModuloModelo: " . $e->getMessage());
            return [
                'status' => 'error',
                'message' => 'Error al reabrir el módulo: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Verificar si un usuario puede editar calificaciones de un módulo
     * @param int $moduloID
     * @param int $usuarioID
     * @return array
     */
    public static function VerificarPermisoEdicionModelo($moduloID, $usuarioID)
    {
        try {
            $pdo = Conexion::Conectar();

            // Obtener estado del módulo
            $stmtModulo = $pdo->prepare(
                "SELECT estadomodulo FROM modulos WHERE Idmodulo = :moduloID LIMIT 1"
            );
            $stmtModulo->bindParam(":moduloID", $moduloID, PDO::PARAM_INT);
            $stmtModulo->execute();
            $modulo = $stmtModulo->fetch(PDO::FETCH_ASSOC);

            if (!$modulo) {
                return [
                    'permitido' => false,
                    'mensaje' => 'Módulo no encontrado'
                ];
            }

            // Si el módulo está activo, permitir edición
            if ($modulo['estadomodulo'] == 'ACTIVO') {
                return [
                    'permitido' => true,
                    'mensaje' => 'Módulo abierto para edición'
                ];
            }

            // Si el módulo está validado o cerrado, verificar si es administrador
            $stmtUser = $pdo->prepare(
                "SELECT Tipo FROM usuario WHERE ID = :usuarioID LIMIT 1"
            );
            $stmtUser->bindParam(":usuarioID", $usuarioID, PDO::PARAM_INT);
            $stmtUser->execute();
            $usuario = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if ($usuario && $usuario['Tipo'] == 'ADM') {
                return [
                    'permitido' => true,
                    'mensaje' => 'Permitido por privilegios de administrador'
                ];
            }

            return [
                'permitido' => false,
                'mensaje' => 'El módulo está cerrado. Solo un administrador puede editar.'
            ];

        } catch (PDOException $e) {
            error_log("Error en VerificarPermisoEdicionModelo: " . $e->getMessage());
            return [
                'permitido' => false,
                'mensaje' => 'Error al verificar permisos'
            ];
        }
    }

    /**
     * Situación académica de un estudiante en un programa: todos los módulos del programa
     * (en el orden en que se crearon) con su nota, aunque todavía no esté calificado.
     * @return array|null ['estudiante' => [...], 'programa' => [...], 'modulos' => [... 'Nota' => ?float]]
     *                    null si el estudiante no está inscrito en ese programa
     */
    public static function SituacionAcademicaModelo($estudianteID, $programaID)
    {
        try {
            $pdo = Conexion::Conectar();
            $stmt = $pdo->prepare(
                "SELECT e.EstudianteID, e.Ci, e.Complemento, e.Exp, e.Nombre, e.Apaterno, e.Amaterno,
                        p.ProgramaID, p.NombrePrograma, p.GradoAcademico, p.Version, p.Sede,
                        ep.Estado AS EstadoInscripcion, ep.IdModuloAbandono
                 FROM estudianteprograma ep
                 INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
                 INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                 WHERE ep.EstudianteID = :estudianteID AND ep.ProgramaID = :programaID
                 ORDER BY (ep.Estado = 'ACTIVO') DESC LIMIT 1"
            );
            $stmt->execute([':estudianteID' => $estudianteID, ':programaID' => $programaID]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$fila) {
                return null;
            }

            $stmt = $pdo->prepare(
                "SELECT m.Idmodulo, m.nombremodulo AS NombreModulo, c.Nota
                 FROM modulos m
                 LEFT JOIN calificacion c ON c.Idmodulo = m.Idmodulo AND c.EstudianteID = :estudianteID
                 WHERE m.ProgramaId = :programaID
                   AND (m.estadomodulo != 'INACTIVO' OR c.Nota IS NOT NULL) -- con nota, sale siempre
                 ORDER BY m.Idmodulo"
            );
            $stmt->execute([':estudianteID' => $estudianteID, ':programaID' => $programaID]);

            return [
                'estudiante' => $fila,
                'programa' => $fila,
                'modulos' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            ];
        } catch (PDOException $e) {
            error_log("Error en SituacionAcademicaModelo: " . $e->getMessage());
            return null;
        }
    }
}

// Verificar índice único al cargar el modelo
CalificacionModelo::VerificarIndiceUnicoCalificacion();
?>
