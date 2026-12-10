<?php
/**
 * Nombre y cargo de quien imprime un reporte (usuario con sesión).
 * El cargo lo escribe el ADM en Usuarios > Editar (personal.Cargo, migración 48,
 * mantenimiento/personal_cargo.sql). Sin cargo, o sin la migración, se usa el nombre del rol.
 */

require_once file_exists(__DIR__ . '/conexion.modelo.php') ? __DIR__ . '/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';

class PersonalCargoModelo
{
    const MAXIMO = 120;
    const ROLES = ['ADM' => 'Administrador', 'SEC' => 'Secretaría', 'AUX' => 'Auxiliar', 'DOC' => 'Docente'];

    private static $existe = null;

    /** ¿Ya se ejecutó la migración 48? (una sola consulta por petición) */
    public static function ColumnaExiste()
    {
        if (self::$existe === null) {
            try {
                self::$existe = (bool) Conexion::Conectar()->query("SHOW COLUMNS FROM personal LIKE 'Cargo'")->fetchColumn();
            } catch (PDOException $e) {
                self::$existe = false;
            }
        }
        return self::$existe;
    }

    /** Cargo guardado de una persona del personal ('' si no tiene) */
    public static function Cargo($idPersonal)
    {
        if (!(int) $idPersonal || !self::ColumnaExiste()) return '';
        try {
            $stmt = Conexion::Conectar()->prepare("SELECT Cargo FROM personal WHERE IdPersonal = :id");
            $stmt->execute([':id' => (int) $idPersonal]);
            return trim((string) $stmt->fetchColumn());
        } catch (PDOException $e) {
            return '';
        }
    }

    /**
     * Quien imprime: ['nombre' => 'LUIS UÑO FLORES', 'cargo' => 'Ing. de Sistemas...'].
     * Se lee de la base en cada reporte: si el ADM cambia el cargo, sale sin volver a ingresar.
     */
    public static function ResponsableImpresion()
    {
        $nombre = trim(preg_replace('/\s+/', ' ', ($_SESSION['Nombres'] ?? '') . ' ' . ($_SESSION['ApellidoPaterno'] ?? '') . ' ' . ($_SESSION['ApellidoMaterno'] ?? '')));
        if ($nombre === '') $nombre = trim((string) ($_SESSION['Usuario'] ?? ''));
        $cargo = self::Cargo($_SESSION['IdPersonal'] ?? 0);
        if ($cargo === '') $cargo = self::ROLES[$_SESSION['Tipo'] ?? ''] ?? '';
        return ['nombre' => $nombre, 'cargo' => $cargo];
    }

    /** En una línea: "LUIS UÑO FLORES — Ing. de Sistemas" */
    public static function TextoResponsable()
    {
        $r = self::ResponsableImpresion();
        return $r['nombre'] . ($r['cargo'] !== '' ? ' — ' . $r['cargo'] : '');
    }
}
