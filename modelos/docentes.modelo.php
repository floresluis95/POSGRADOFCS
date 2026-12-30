<?php
  require_once __DIR__ . '/../core/conexion.modelo.php';
  require_once __DIR__ . '/sexo.modelo.php'; // M / F (migración 58)
  //docentes
  class DocentesModelo{
    /** Mensaje del último error al guardar (lo muestra el controlador). */
    public static $UltimoError = '';

    /* LISTAR TODOS LOS DOCENTES */
    public static function ListaDocenteModelo()
    {
         $stmt = Conexion::Conectar()->prepare
        ("SELECT * FROM docente ORDER BY Apaterno, Amaterno, Nombre");
        $stmt -> execute();
        return $stmt -> fetchAll();
        $stmt =null;
    }

    /* LISTAR DOCENTES CON INFORMACIÓN DE USUARIO */
    public static function ListaDocenteActivoModelo()
    {
        $stmt = Conexion::Conectar()->prepare("SELECT d.*,
                                                u.Usuario, u.Estado as EstadoUsuario
                                                FROM docente d
                                                LEFT JOIN usuario u ON d.DocenteID = u.DocenteID
                                                ORDER BY d.DocenteID DESC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* BUSCAR DOCENTES EN TODA LA BD (no solo los cargados en la vista) */
    public static function BuscarDocentesActivoModelo($patron)
    {
        $like = '%' . $patron . '%';
        $stmt = Conexion::Conectar()->prepare("SELECT d.*,
                                                u.Usuario, u.Estado as EstadoUsuario
                                                FROM docente d
                                                LEFT JOIN usuario u ON d.DocenteID = u.DocenteID
                                                WHERE d.Ci LIKE :patron
                                                   OR d.Complemento LIKE :patron
                                                   OR d.Nombre LIKE :patron
                                                   OR d.Apaterno LIKE :patron
                                                   OR d.Amaterno LIKE :patron
                                                   OR d.MatriculaNacional LIKE :patron
                                                   OR d.CedulaProfesional LIKE :patron
                                                   OR d.Correo LIKE :patron
                                                   OR d.Especialidad LIKE :patron
                                                   OR d.Menciones LIKE :patron
                                                   OR u.Usuario LIKE :patron
                                                ORDER BY d.DocenteID DESC");
        $stmt->bindValue(':patron', $like, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    public static function RegistrarDocenteModelo($DatosDocentes)
    {
          $stmt = Conexion::Conectar()->prepare("
            INSERT INTO `docente` (
                `Ci`,
                `Complemento`,
                `Exp`,
                `Nombre`,
                `Apaterno`,
                `Amaterno`,
                `FechaNacimiento`,
                `CedulaProfesional`,
                `MatriculaNacional`,
                `Especialidad`,
                `Menciones`,
                `Direccion`,
                `Correo`,
                `Tel`,
                `Cel`,
                `EsExtranjero`,
                `Pais`,
                `Region`
            )
            VALUES (
                :Ci,
                :Complemento,
                :Exp,
                :Nombre,
                :Apaterno,
                :Amaterno,
                :FechaNacimiento,
                :CedulaProfesional,
                :MatriculaNacional,
                :Especialidad,
                :Menciones,
                :Direccion,
                :Correo,
                :Tel,
                :Cel,
                :EsExtranjero,
                :Pais,
                :Region
                )");
                $stmt->bindParam(":Ci",                $DatosDocentes['Ci'],                PDO::PARAM_STR);
                $stmt->bindParam(":Complemento",       $DatosDocentes['Complemento'],       PDO::PARAM_STR);
                $stmt->bindParam(":Exp",               $DatosDocentes['Exp'],               PDO::PARAM_STR);
                $stmt->bindParam(":Nombre",            $DatosDocentes['Nombre'],            PDO::PARAM_STR);
                $stmt->bindParam(":Apaterno",          $DatosDocentes['Apaterno'],          PDO::PARAM_STR);
                $stmt->bindParam(":Amaterno",          $DatosDocentes['Amaterno'],          PDO::PARAM_STR);
                $stmt->bindParam(":FechaNacimiento",   $DatosDocentes['FechaNacimiento'],   PDO::PARAM_STR);
                $stmt->bindParam(":CedulaProfesional", $DatosDocentes['CedulaProfesional'], PDO::PARAM_STR);
                $stmt->bindParam(":MatriculaNacional", $DatosDocentes['MatriculaNacional'], PDO::PARAM_STR);
                $stmt->bindParam(":Especialidad",      $DatosDocentes['Especialidad'],      PDO::PARAM_STR);
                $stmt->bindParam(":Menciones",         $DatosDocentes['Menciones'],         PDO::PARAM_STR);
                $stmt->bindParam(":Direccion",         $DatosDocentes['Direccion'],         PDO::PARAM_STR);
                $stmt->bindParam(":Correo",            $DatosDocentes['Correo'],            PDO::PARAM_STR);
                $stmt->bindParam(":Tel",               $DatosDocentes['Tel'],               PDO::PARAM_STR);
                $stmt->bindParam(":Cel",               $DatosDocentes['Cel'],               PDO::PARAM_STR);
                $stmt->bindParam(":EsExtranjero",      $DatosDocentes['EsExtranjero'],      PDO::PARAM_INT);
                $stmt->bindParam(":Pais",              $DatosDocentes['Pais'],              PDO::PARAM_STR);
                $stmt->bindParam(":Region",            $DatosDocentes['Region'],            PDO::PARAM_STR);

        // Con MySQL estricto (servidor) un campo largo o una fecha vacía lanzan excepción:
        // se guarda el motivo para que el controlador lo muestre
        self::$UltimoError = '';
        try {
            if ($stmt->execute()) {
                if (array_key_exists('Sexo', $DatosDocentes)) SexoModelo::Guardar('docente', $DatosDocentes['Ci'], $DatosDocentes['Sexo']);
                return 'exitoso';
            }
            self::$UltimoError = (string)($stmt->errorInfo()[2] ?? '');
        } catch (PDOException $e) {
            self::$UltimoError = $e->getMessage();
        }
        error_log("Error SQL al registrar docente: " . self::$UltimoError);
        return 'error';
    }
    /**
     * Al escribir el C.I. en "Nuevo docente": ¿ya es docente? ¿fue estudiante?
     * Si fue estudiante devuelve sus datos para autocompletar el formulario (la persona
     * queda registrada además como docente; su cuenta de estudiante no cambia).
     * @return array{tipo:string, docente?:array, estudiante?:array, programas?:array}
     */
    public static function DatosPorCiModelo($ci)
    {
        $ci = trim((string)$ci);
        if ($ci === '') return ['tipo' => 'nuevo'];
        $db = Conexion::Conectar();

        $stmt = $db->prepare("SELECT DocenteID, Nombre, Apaterno, Amaterno, Estado FROM docente WHERE Ci = :ci LIMIT 1");
        $stmt->execute([':ci' => $ci]);
        if ($docente = $stmt->fetch(PDO::FETCH_ASSOC)) {
            return ['tipo' => 'docente', 'docente' => $docente];
        }

        // estudiante.Ci es numérico: se compara como texto para no confundir "0123" con "123"
        $stmt = $db->prepare(
            "SELECT EstudianteID, Ci, Complemento, Exp, Nombre, Apaterno, Amaterno, FechaNacimiento,
                    Correo, Direccion, Telefono, Celular, " . SexoModelo::Campo('estudiante', 'estudiante') . "
             FROM estudiante WHERE CAST(Ci AS CHAR) = :ci ORDER BY EstudianteID DESC LIMIT 1"
        );
        $stmt->execute([':ci' => $ci]);
        $est = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$est) return ['tipo' => 'nuevo'];

        $stmt = $db->prepare(
            "SELECT p.NombrePrograma, p.Version, p.GradoAcademico
             FROM estudianteprograma ep INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
             WHERE ep.EstudianteID = :id ORDER BY ep.idInscripcion DESC"
        );
        $stmt->execute([':id' => (int)$est['EstudianteID']]);
        $programas = array_map(function ($p) {
            return trim($p['NombrePrograma'] . ($p['Version'] ? ' · ' . $p['Version'] : ''));
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));

        return ['tipo' => 'estudiante', 'estudiante' => $est, 'programas' => $programas];
    }

    public static function BuscarDocenteModelo($Ci)
    {
        $stmt = Conexion::Conectar()->prepare("SELECT * FROM `docente` WHERE Ci = :Ci");
        $stmt->bindParam(":Ci", $Ci, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /* EDITAR DOCENTE */
    public static function EditarDocenteModelo($DatosDocente)
    {
        $stmt = Conexion::Conectar()->prepare("UPDATE `docente` SET
            `Complemento` = :Complemento,
            `Exp` = :Exp,
            `Nombre` = :Nombre,
            `Apaterno` = :Apaterno,
            `Amaterno` = :Amaterno,
            `FechaNacimiento` = :FechaNacimiento,
            `CedulaProfesional` = :CedulaProfesional,
            `MatriculaNacional` = :MatriculaNacional,
            `Especialidad` = :Especialidad,
            `Menciones` = :Menciones,
            `Direccion` = :Direccion,
            `Correo` = :Correo,
            `Tel` = :Tel,
            `Cel` = :Cel,
            `EsExtranjero` = :EsExtranjero,
            `Pais` = :Pais,
            `Region` = :Region
            WHERE `Ci` = :Ci");

        $stmt->bindParam(":Ci", $DatosDocente['Ci'], PDO::PARAM_STR);
        $stmt->bindParam(":Complemento", $DatosDocente['Complemento'], PDO::PARAM_STR);
        $stmt->bindParam(":Exp", $DatosDocente['Exp'], PDO::PARAM_STR);
        $stmt->bindParam(":Nombre", $DatosDocente['Nombre'], PDO::PARAM_STR);
        $stmt->bindParam(":Apaterno", $DatosDocente['Apaterno'], PDO::PARAM_STR);
        $stmt->bindParam(":Amaterno", $DatosDocente['Amaterno'], PDO::PARAM_STR);
        $stmt->bindParam(":FechaNacimiento", $DatosDocente['FechaNacimiento'], PDO::PARAM_STR);
        $stmt->bindParam(":CedulaProfesional", $DatosDocente['CedulaProfesional'], PDO::PARAM_STR);
        $stmt->bindParam(":MatriculaNacional", $DatosDocente['MatriculaNacional'], PDO::PARAM_STR);
        $stmt->bindParam(":Especialidad", $DatosDocente['Especialidad'], PDO::PARAM_STR);
        $stmt->bindParam(":Menciones", $DatosDocente['Menciones'], PDO::PARAM_STR);
        $stmt->bindParam(":Direccion", $DatosDocente['Direccion'], PDO::PARAM_STR);
        $stmt->bindParam(":Correo", $DatosDocente['Correo'], PDO::PARAM_STR);
        $stmt->bindParam(":Tel", $DatosDocente['Tel'], PDO::PARAM_STR);
        $stmt->bindParam(":Cel", $DatosDocente['Cel'], PDO::PARAM_STR);
        $stmt->bindParam(":EsExtranjero", $DatosDocente['EsExtranjero'], PDO::PARAM_INT);
        $stmt->bindParam(":Pais", $DatosDocente['Pais'], PDO::PARAM_STR);
        $stmt->bindParam(":Region", $DatosDocente['Region'], PDO::PARAM_STR);

        self::$UltimoError = '';
        try {
            if ($stmt->execute()) {
                if (array_key_exists('Sexo', $DatosDocente)) SexoModelo::Guardar('docente', $DatosDocente['Ci'], $DatosDocente['Sexo']);
                return 'exitoso';
            }
            self::$UltimoError = (string)($stmt->errorInfo()[2] ?? '');
        } catch (PDOException $e) {
            self::$UltimoError = $e->getMessage();
        }
        error_log('Error SQL al editar docente: ' . self::$UltimoError);
        return 'error';
    }

    /* CAMBIAR ESTADO DEL DOCENTE (ELIMINAR LÓGICO) */
    public static function CambiarEstadoDocenteModelo($Ci)
    {
        $stmt = Conexion::Conectar()->prepare("UPDATE docente SET Estado = 0 WHERE Ci = :Ci");
        $stmt->bindParam(":Ci", $Ci, PDO::PARAM_STR);
        return $stmt->execute() ? "exitoso" : "error";
    }

    /* REACTIVAR DOCENTE */
    public static function CambiarEstadosDocenteModelo($Ci)
    {
        $stmt = Conexion::Conectar()->prepare("UPDATE docente SET Estado = 1 WHERE Ci = :Ci");
        $stmt->bindParam(":Ci", $Ci, PDO::PARAM_STR);
        return $stmt->execute() ? "exitoso" : "error";
    }

    /* VERIFICAR SI EL DOCENTE TIENE MÓDULOS ASIGNADOS */
    public static function VerificarModulosAsignadosModelo($DocenteID)
    {
        $stmt = Conexion::Conectar()->prepare("SELECT COUNT(*) as total FROM modulos WHERE DocenteID = :DocenteID AND estadomodulo = 'ACTIVO'");
        $stmt->bindParam(":DocenteID", $DocenteID, PDO::PARAM_INT);
        $stmt->execute();
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        return $resultado['total'] > 0;
    }

    /* CARGA DOCENTE: todos los módulos con docente asignado (vigentes y concluidos), con su
       programa, grado y año. El año es el de inicio del módulo o, si no lo tiene, el del
       programa. Lo usa la sección "Carga docente" de Asignación Docente. */
    public static function CargaDocenteModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare("SELECT
                    d.DocenteID, d.Ci, d.Nombre, d.Apaterno, d.Amaterno, d.Especialidad, d.Estado AS EstadoDocente,
                    m.Idmodulo, m.codigomodulo, m.nombremodulo, m.estadomodulo, m.FechaInicio, m.FechaFinal,
                    p.ProgramaID, p.NombrePrograma, p.GradoAcademico, p.Sede, p.Version, p.Estado AS EstadoPrograma,
                    YEAR(COALESCE(m.FechaInicio, p.FechaInicio)) AS Anio
                FROM modulos m
                INNER JOIN docente d ON d.DocenteID = m.DocenteID
                INNER JOIN programa p ON p.ProgramaID = m.ProgramaId
                ORDER BY d.Apaterno, d.Amaterno, d.Nombre, Anio DESC, p.GradoAcademico, p.NombrePrograma, m.Idmodulo");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en CargaDocenteModelo: " . $e->getMessage());
            return [];
        }
    }

    /* OBTENER DOCENTE POR ID */
    public static function ObtenerDocentePorIDModelo($DocenteID)
    {
        $stmt = Conexion::Conectar()->prepare("SELECT * FROM docente WHERE DocenteID = :DocenteID");
        $stmt->bindParam(":DocenteID", $DocenteID, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /* DAR DE BAJA DOCENTE (CAMBIAR ESTADO) */
    public static function DarDeBajaDocenteModelo($DocenteID)
    {
        $stmt = Conexion::Conectar()->prepare("UPDATE docente SET Estado = 0 WHERE DocenteID = :DocenteID");
        $stmt->bindParam(":DocenteID", $DocenteID, PDO::PARAM_INT);
        return $stmt->execute() ? "exitoso" : "error";
    }

    /**
     * Verifica si un docente tiene actividad real (módulos o cursos
     * asignados, en cualquier estado) que impida borrarlo físicamente.
     * A diferencia de VerificarModulosAsignadosModelo (que solo mira
     * módulos ACTIVOS para decidir si se puede "Dar de baja"), aquí se
     * cuenta cualquier módulo porque la FK es RESTRICT sin importar el
     * estado del módulo.
     */
    public static function VerificarDependenciasDocenteModelo($DocenteID)
    {
        $pdo = Conexion::Conectar();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM modulos WHERE DocenteID = :id");
        $stmt->bindParam(":id", $DocenteID, PDO::PARAM_INT);
        $stmt->execute();
        $modulos = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM asignacion_profesor_curso WHERE ProfesorID = :id");
        $stmt->bindParam(":id", $DocenteID, PDO::PARAM_INT);
        $stmt->execute();
        $cursosAsignados = (int) $stmt->fetchColumn();

        return [
            'bloqueado'       => ($modulos + $cursosAsignados) > 0,
            'modulos'         => $modulos,
            'cursosAsignados' => $cursosAsignados,
        ];
    }

    /**
     * Borra físicamente a un docente registrado por error. Solo procede si
     * no tiene módulos ni cursos asignados (en ningún estado). La cuenta de
     * usuario asociada (login) se borra junto con el docente ya que no
     * tiene sentido sin él.
     */
    public static function EliminarDocenteModelo($DocenteID)
    {
        $dependencias = self::VerificarDependenciasDocenteModelo($DocenteID);

        if ($dependencias['bloqueado']) {
            return [
                'status'  => 'bloqueado',
                'mensaje' => 'El docente tiene módulos o cursos asignados y no se puede eliminar. Use "Dar de baja" en su lugar.',
            ];
        }

        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("DELETE FROM usuario WHERE DocenteID = :id");
            $stmt->bindParam(":id", $DocenteID, PDO::PARAM_INT);
            $stmt->execute();

            $stmt = $pdo->prepare("DELETE FROM docente WHERE DocenteID = :id");
            $stmt->bindParam(":id", $DocenteID, PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'El docente no existe o ya fue eliminado'];
            }

            $pdo->commit();
            return ['status' => 'exitoso', 'mensaje' => 'Docente eliminado correctamente'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en EliminarDocenteModelo: " . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'No se pudo eliminar: existen registros relacionados que lo impiden'];
        }
    }
  }