<?php
/**
 * Sexo de estudiantes, docentes y personal: M, F o NULL (sin registrar).
 * Columna Sexo de cada tabla (migración 58, mantenimiento/sexo_personas.sql). Sin la
 * migración todo sigue funcionando: el dato simplemente no se guarda ni se muestra.
 */

require_once file_exists(__DIR__ . '/conexion.modelo.php') ? __DIR__ . '/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';

class SexoModelo
{
    const NOMBRES = ['M' => 'MASCULINO', 'F' => 'FEMENINO'];
    // Tabla => columna que identifica a la persona al guardar
    const CLAVES = ['estudiante' => 'Ci', 'docente' => 'Ci', 'personal' => 'IdPersonal'];

    private static $existe = [];

    /** Valor del formulario o del Excel (M, F, Masculino, Femenino) → 'M', 'F' o null */
    public static function Normalizar($valor)
    {
        $v = strtoupper(trim((string) $valor));
        return isset(self::NOMBRES[$v]) ? $v : (array_search($v, self::NOMBRES, true) ?: null);
    }

    /** 'M' → 'MASCULINO'; sin registrar → '' */
    public static function Nombre($valor)
    {
        return self::NOMBRES[(string) $valor] ?? '';
    }

    /** ¿Ya se ejecutó la migración 58 en esa tabla? (una consulta por petición) */
    public static function ColumnaExiste($tabla)
    {
        if (!isset(self::CLAVES[$tabla])) return false;
        if (!isset(self::$existe[$tabla])) {
            try {
                self::$existe[$tabla] = (bool) Conexion::Conectar()->query("SHOW COLUMNS FROM `$tabla` LIKE 'Sexo'")->fetchColumn();
            } catch (PDOException $e) {
                self::$existe[$tabla] = false;
            }
        }
        return self::$existe[$tabla];
    }

    /** Para un SELECT: "e.Sexo", o "NULL AS Sexo" sin la migración */
    public static function Campo($tabla, $alias)
    {
        return self::ColumnaExiste($tabla) ? "$alias.Sexo" : 'NULL AS Sexo';
    }

    /**
     * Guarda el sexo de una persona ya registrada.
     * @param PDO|null $pdo la conexión con la transacción abierta, si la hay
     */
    public static function Guardar($tabla, $clave, $sexo, $pdo = null)
    {
        if (!self::ColumnaExiste($tabla)) return;
        $stmt = ($pdo ?: Conexion::Conectar())->prepare("UPDATE `$tabla` SET Sexo = :sexo WHERE `" . self::CLAVES[$tabla] . "` = :clave");
        $stmt->execute([':sexo' => self::Normalizar($sexo), ':clave' => $clave]);
    }
}
