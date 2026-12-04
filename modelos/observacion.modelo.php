<?php
/**
 * Observaciones del estudiante (por inscripción), desde Matriculados.
 * El personal anota lo que está mal o falta revisar (pagos mal registrados, datos,
 * documentos...). Queda PENDIENTE hasta marcarla RESUELTA con lo que se hizo.
 * Tabla: observacioninscripcion (migración 47, mantenimiento/observacion_inscripcion.sql).
 * Mientras la migración no se ejecute, la lista de Matriculados funciona igual (sin conteos).
 */

require_once file_exists(__DIR__ . '/conexion.modelo.php') ? __DIR__ . '/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';

class ObservacionModelo
{
    const TIPOS = [
        'PAGOS' => 'Pagos',
        'DATOS' => 'Datos del estudiante',
        'DOCUMENTOS' => 'Documentos',
        'ACADEMICO' => 'Académico',
        'OTRO' => 'Otro',
    ];
    const DETALLE_MAXIMO = 2000;
    const SOLUCION_MAXIMA = 500;

    private static $existe = null;

    /** ¿Ya se ejecutó la migración 47? (se consulta una sola vez por petición) */
    public static function TablaExiste()
    {
        if (self::$existe === null) {
            try {
                self::$existe = (bool) Conexion::Conectar()->query("SHOW TABLES LIKE 'observacioninscripcion'")->fetchColumn();
            } catch (PDOException $e) {
                self::$existe = false;
            }
        }
        return self::$existe;
    }

    /** Columnas para la lista de Matriculados: pendientes y total de la inscripción */
    public static function SqlConteos($alias = 'ep')
    {
        if (!self::TablaExiste()) {
            return "0 AS ObservacionesPendientes, 0 AS ObservacionesTotal";
        }
        return "(SELECT COUNT(*) FROM observacioninscripcion oi WHERE oi.idInscripcion = $alias.idInscripcion AND oi.Estado = 'PENDIENTE') AS ObservacionesPendientes,
                (SELECT COUNT(*) FROM observacioninscripcion oi WHERE oi.idInscripcion = $alias.idInscripcion) AS ObservacionesTotal";
    }

    private static function Responsable()
    {
        $nombre = trim(preg_replace('/\s+/', ' ', ($_SESSION['Nombres'] ?? '') . ' ' . ($_SESSION['ApellidoPaterno'] ?? '') . ' ' . ($_SESSION['ApellidoMaterno'] ?? '')));
        if ($nombre === '') $nombre = trim($_SESSION['Usuario'] ?? '');
        return $nombre !== '' ? mb_substr($nombre, 0, 200) : null;
    }

    /** Observaciones de una inscripción, las pendientes primero y las más nuevas arriba */
    public static function ListarModelo($idInscripcion)
    {
        if (!self::TablaExiste()) return [];
        $stmt = Conexion::Conectar()->prepare(
            "SELECT IdObservacion, Tipo, Detalle, Estado, ResponsableRegistro, FechaRegistro,
                    Solucion, ResponsableSolucion, FechaSolucion
             FROM observacioninscripcion WHERE idInscripcion = :id
             ORDER BY Estado = 'RESUELTA', FechaRegistro DESC, IdObservacion DESC"
        );
        $stmt->execute([':id' => (int) $idInscripcion]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array ['success' => bool, 'mensaje' => string] */
    public static function RegistrarModelo($idInscripcion, $tipo, $detalle)
    {
        if (!self::TablaExiste()) return self::SinTabla();
        $detalle = trim((string) $detalle);
        $tipo = isset(self::TIPOS[$tipo]) ? $tipo : 'OTRO';
        if ($detalle === '') return ['success' => false, 'mensaje' => 'Escriba la observación'];
        if (mb_strlen($detalle) > self::DETALLE_MAXIMO) {
            return ['success' => false, 'mensaje' => 'La observación es muy larga (máximo ' . self::DETALLE_MAXIMO . ' letras)'];
        }
        $db = Conexion::Conectar();
        $existe = $db->prepare("SELECT 1 FROM estudianteprograma WHERE idInscripcion = :id");
        $existe->execute([':id' => (int) $idInscripcion]);
        if (!$existe->fetchColumn()) return ['success' => false, 'mensaje' => 'La inscripción no existe'];

        $stmt = $db->prepare(
            "INSERT INTO observacioninscripcion (idInscripcion, Tipo, Detalle, Estado, ResponsableRegistro, FechaRegistro)
             VALUES (:id, :tipo, :detalle, 'PENDIENTE', :resp, NOW())"
        );
        $stmt->execute([':id' => (int) $idInscripcion, ':tipo' => $tipo, ':detalle' => $detalle, ':resp' => self::Responsable()]);
        return ['success' => true, 'mensaje' => 'Observación registrada'];
    }

    /** Marca como resuelta (con lo que se hizo, opcional) */
    public static function ResolverModelo($idObservacion, $solucion)
    {
        if (!self::TablaExiste()) return self::SinTabla();
        $solucion = trim((string) $solucion);
        if (mb_strlen($solucion) > self::SOLUCION_MAXIMA) {
            return ['success' => false, 'mensaje' => 'El texto es muy largo (máximo ' . self::SOLUCION_MAXIMA . ' letras)'];
        }
        $stmt = Conexion::Conectar()->prepare(
            "UPDATE observacioninscripcion
             SET Estado = 'RESUELTA', Solucion = :sol, ResponsableSolucion = :resp, FechaSolucion = NOW()
             WHERE IdObservacion = :id AND Estado = 'PENDIENTE'"
        );
        $stmt->execute([':sol' => $solucion !== '' ? $solucion : null, ':resp' => self::Responsable(), ':id' => (int) $idObservacion]);
        return $stmt->rowCount()
            ? ['success' => true, 'mensaje' => 'Marcada como resuelta']
            : ['success' => false, 'mensaje' => 'La observación ya estaba resuelta o no existe'];
    }

    /** Vuelve a pendiente (se resolvió por error) */
    public static function ReabrirModelo($idObservacion)
    {
        if (!self::TablaExiste()) return self::SinTabla();
        $stmt = Conexion::Conectar()->prepare(
            "UPDATE observacioninscripcion
             SET Estado = 'PENDIENTE', Solucion = NULL, ResponsableSolucion = NULL, FechaSolucion = NULL
             WHERE IdObservacion = :id AND Estado = 'RESUELTA'"
        );
        $stmt->execute([':id' => (int) $idObservacion]);
        return $stmt->rowCount()
            ? ['success' => true, 'mensaje' => 'Vuelve a estar pendiente']
            : ['success' => false, 'mensaje' => 'La observación no está resuelta o no existe'];
    }

    /** Solo ADM (lo controla el ajax) */
    public static function EliminarModelo($idObservacion)
    {
        if (!self::TablaExiste()) return self::SinTabla();
        $stmt = Conexion::Conectar()->prepare("DELETE FROM observacioninscripcion WHERE IdObservacion = :id");
        $stmt->execute([':id' => (int) $idObservacion]);
        return $stmt->rowCount()
            ? ['success' => true, 'mensaje' => 'Observación eliminada']
            : ['success' => false, 'mensaje' => 'La observación no existe'];
    }

    /**
     * Informe de observaciones: filtros sede, programaID, grado, estado (PENDIENTE/RESUELTA/null),
     * tipo. Ordenado por sede, grado, programa y apellido del estudiante.
     */
    public static function InformeModelo(array $f)
    {
        if (!self::TablaExiste()) return [];
        $sql = "SELECT oi.*, ep.ProgramaID, ep.Estado AS EstadoInscripcion,
                       e.Ci, e.Complemento, e.Apaterno, e.Amaterno, e.Nombre,
                       TRIM(CONCAT_WS(' ', e.Apaterno, e.Amaterno, e.Nombre)) AS NombreLista,
                       p.NombrePrograma, p.Version, p.Sede, p.GradoAcademico, p.Codigo
                FROM observacioninscripcion oi
                INNER JOIN estudianteprograma ep ON ep.idInscripcion = oi.idInscripcion
                INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
                INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                WHERE 1 = 1";
        $p = [];
        if (!empty($f['sede'])) { $sql .= " AND p.Sede = :sede"; $p[':sede'] = $f['sede']; }
        if (!empty($f['programaID'])) { $sql .= " AND ep.ProgramaID = :programa"; $p[':programa'] = (int) $f['programaID']; }
        if (!empty($f['grado'])) { $sql .= " AND p.GradoAcademico = :grado"; $p[':grado'] = $f['grado']; }
        if (!empty($f['estado'])) { $sql .= " AND oi.Estado = :estado"; $p[':estado'] = $f['estado']; }
        if (!empty($f['tipo'])) { $sql .= " AND oi.Tipo = :tipo"; $p[':tipo'] = $f['tipo']; }
        $sql .= " ORDER BY p.Sede, p.GradoAcademico, p.NombrePrograma, p.Version, e.Apaterno, e.Amaterno, e.Nombre,
                  oi.Estado = 'RESUELTA', oi.FechaRegistro";
        $stmt = Conexion::Conectar()->prepare($sql);
        $stmt->execute($p);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function SinTabla()
    {
        return ['success' => false, 'mensaje' => 'Falta ejecutar la migración 47 (mantenimiento/observacion_inscripcion.sql)'];
    }
}
