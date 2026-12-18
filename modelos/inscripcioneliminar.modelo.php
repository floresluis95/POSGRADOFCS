<?php
/**
 * Eliminar una inscripción registrada por error (Matriculados > Eliminar inscripción,
 * solo ADM, con motivo; 2026-12-17). Sirve para volver a inscribir al estudiante cuando
 * se equivocaron al registrar sus pagos.
 *
 * Se borran: la inscripción (estudianteprograma), su plan (pagoprograma, cambios,
 * fechas y montos propios), sus pagos de cuotas y clínicas, sus órdenes de cuota,
 * clínica y certificado, sus requisitos y sus observaciones.
 * La orden de matrícula del Pre-Registro NO se borra: vuelve a PENDIENTE (sin
 * inscripción), así aparece otra vez en Inscripción para volver a inscribirlo (o se
 * corrige o anula en Pre-Registro).
 * No se deja borrar si ya tiene notas, certificados emitidos, trabajo de grado o
 * defensa: eso ya no es un error de registro (para eso está Marcar abandono).
 * Antes de borrar se guarda una copia en inscripcioneliminada (migración 54).
 */
require_once __DIR__ . '/../core/conexion.modelo.php';

class InscripcionEliminarModelo
{
    // Órdenes que no son la de matrícula del Pre-Registro
    const ORDENES_DE_INSCRIPCION = "('CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO')";

    public static function TieneMigracion()
    {
        try {
            return (bool)Conexion::Conectar()->query("SHOW TABLES LIKE 'inscripcioneliminada'")->fetch();
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Qué se borraría y qué lo impide.
     * @return array|null ['inscripcion', 'cuenta' => [...], 'bloqueos' => [texto, ...]]
     */
    public static function Revisar($idInscripcion)
    {
        $db = Conexion::Conectar();
        $stmt = $db->prepare(
            "SELECT ep.idInscripcion, ep.EstudianteID, ep.ProgramaID, ep.Estado,
                    TRIM(CONCAT_WS(' ', e.Apaterno, e.Amaterno, e.Nombre)) AS Estudiante, e.Ci,
                    CONCAT(p.NombrePrograma, IF(p.Version IS NULL OR p.Version = '', '', CONCAT(' · ', p.Version))) AS Programa
             FROM estudianteprograma ep
             INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
             INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
             WHERE ep.idInscripcion = :id"
        );
        $stmt->execute([':id' => (int)$idInscripcion]);
        $insc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$insc) return null;

        $contar = function ($sql, array $p) use ($db) {
            $st = $db->prepare($sql);
            $st->execute($p);
            return (int)$st->fetchColumn();
        };
        $id = [':id' => (int)$idInscripcion];
        $ep = [':e' => (int)$insc['EstudianteID'], ':p' => (int)$insc['ProgramaID']];

        $cuenta = [
            'pagosCuotas' => $contar("SELECT COUNT(*) FROM pagomodulo WHERE idinscripcion = :id", $id),
            'pagosClinicas' => $contar("SELECT COUNT(*) FROM pagoclinica WHERE idinscripcion = :id", $id),
            'ordenes' => $contar("SELECT COUNT(*) FROM ordenpago WHERE idinscripcion = :id AND Observaciones IN " . self::ORDENES_DE_INSCRIPCION, $id),
            'ordenMatricula' => $contar("SELECT COUNT(*) FROM ordenpago WHERE idinscripcion = :id AND COALESCE(Observaciones, '') NOT IN " . self::ORDENES_DE_INSCRIPCION, $id),
        ];

        $bloqueos = [];
        $notas = $contar("SELECT COUNT(*) FROM calificacion WHERE EstudianteID = :e AND ProgramaId = :p", $ep);
        if ($notas) $bloqueos[] = 'Tiene ' . $notas . ' nota(s) registrada(s) en el programa';
        $docs = $contar("SELECT COUNT(*) FROM documentoemitido WHERE EstudianteID = :e AND ProgramaID = :p", $ep);
        if ($docs) $bloqueos[] = 'Tiene ' . $docs . ' certificado(s) o pago(s) de certificado emitidos';
        if ($contar("SELECT COUNT(*) FROM trabajogrado WHERE EstudianteID = :e AND ProgramaID = :p", $ep)) $bloqueos[] = 'Tiene trabajo de grado registrado';
        if ($contar("SELECT COUNT(*) FROM cronogramadefensa WHERE EstudianteID = :e AND ProgramaID = :p", $ep)) $bloqueos[] = 'Tiene una defensa programada';

        return ['inscripcion' => $insc, 'cuenta' => $cuenta, 'bloqueos' => $bloqueos];
    }

    // Filas de una tabla para la copia (sin las fotos: son imágenes, no datos)
    private static function Filas(PDO $db, $sql, array $p)
    {
        $st = $db->prepare($sql);
        $st->execute($p);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($filas as &$f) {
            foreach (['foto', 'fmodulo', 'FotoVoucher', 'Foto'] as $col) {
                if (array_key_exists($col, $f)) $f[$col] = $f[$col] !== null ? '(imagen)' : null;
            }
        }
        unset($f);
        return $filas;
    }

    // ¿Existe la tabla? (las de migraciones que pueden faltar)
    private static function Existe(PDO $db, $tabla)
    {
        return (bool)$db->query("SHOW TABLES LIKE " . $db->quote($tabla))->fetch();
    }

    /**
     * Borra la inscripción (ver arriba). Todo en una transacción.
     * @return array ['ok' => bool, 'mensaje' => string]
     */
    public static function Eliminar($idInscripcion, $motivo, $responsable)
    {
        $no = function ($m) { return ['ok' => false, 'mensaje' => $m]; };
        if (!self::TieneMigracion()) return $no('Falta ejecutar la migración 54 (mantenimiento/plan_montos_inscripcion_eliminada.sql).');
        $motivo = trim(preg_replace('/\s+/u', ' ', (string)$motivo));
        if (mb_strlen($motivo) < 5) return $no('Escriba el motivo (al menos 5 letras).');

        $rev = self::Revisar($idInscripcion);
        if (!$rev) return $no('La inscripción ya no existe.');
        if ($rev['bloqueos']) return $no('No se puede eliminar: ' . implode('; ', $rev['bloqueos']) . '. Si dejó el programa, use "Marcar abandono".');
        $insc = $rev['inscripcion'];
        $id = (int)$idInscripcion;
        $p = [':id' => $id];

        $db = Conexion::Conectar();
        $db->beginTransaction();
        try {
            // Bloquea la inscripción mientras se copia y se borra
            $st = $db->prepare("SELECT idInscripcion FROM estudianteprograma WHERE idInscripcion = :id FOR UPDATE");
            $st->execute($p);
            if (!$st->fetch()) {
                $db->rollBack();
                return $no('La inscripción ya no existe.');
            }

            // ----- Copia de todo lo que se borra -----
            $ordenes = self::Filas($db, "SELECT * FROM ordenpago WHERE idinscripcion = :id", $p);
            $idsOrdenes = array_map('intval', array_column(array_filter($ordenes, function ($o) {
                return in_array($o['Observaciones'], ['CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO'], true);
            }), 'IdOrdenPago'));
            $copia = [
                'inscripcion' => self::Filas($db, "SELECT * FROM estudianteprograma WHERE idInscripcion = :id", $p),
                'plan' => self::Filas($db, "SELECT * FROM pagoprograma WHERE idInscripcion = :id", $p),
                'pagosCuotas' => self::Filas($db, "SELECT * FROM pagomodulo WHERE idinscripcion = :id", $p),
                'pagosClinicas' => self::Filas($db, "SELECT * FROM pagoclinica WHERE idinscripcion = :id", $p),
                'ordenes' => $ordenes,
                'requisitos' => self::Filas($db, "SELECT * FROM requisitoinscripcion WHERE idInscripcion = :id", $p),
                'observaciones' => self::Existe($db, 'observacioninscripcion') ? self::Filas($db, "SELECT * FROM observacioninscripcion WHERE idInscripcion = :id", $p) : [],
                'cambiosPlan' => self::Existe($db, 'pagoprogramacambio') ? self::Filas($db, "SELECT * FROM pagoprogramacambio WHERE idInscripcion = :id", $p) : [],
                'fechasPropias' => self::Existe($db, 'planpagofecha') ? self::Filas($db, "SELECT * FROM planpagofecha WHERE idInscripcion = :id", $p) : [],
                'montosPropios' => self::Filas($db, "SELECT * FROM planpagomonto WHERE idInscripcion = :id", $p),
            ];
            $json = json_encode($copia, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $db->prepare(
                "INSERT INTO inscripcioneliminada (idInscripcion, EstudianteID, ProgramaID, Estudiante, Programa, Datos, Motivo, EliminadoPor)
                 VALUES (:id, :e, :p, :est, :prog, :datos, :motivo, :quien)"
            )->execute([
                ':id' => $id, ':e' => (int)$insc['EstudianteID'], ':p' => (int)$insc['ProgramaID'],
                ':est' => mb_substr($insc['Estudiante'] . ' (C.I. ' . $insc['Ci'] . ')', 0, 200),
                ':prog' => mb_substr((string)$insc['Programa'], 0, 300),
                ':datos' => $json, ':motivo' => mb_substr($motivo, 0, 255), ':quien' => $responsable,
            ]);

            // ----- Borrar (primero lo que apunta a la inscripción) -----
            $db->prepare("DELETE FROM pagomodulo WHERE idinscripcion = :id")->execute($p);
            $db->prepare("DELETE FROM pagoclinica WHERE idinscripcion = :id")->execute($p);
            if ($idsOrdenes) {
                // ordenpagomodulo y ordenpagocertificado se borran solos (ON DELETE CASCADE)
                $db->exec("DELETE FROM ordenpago WHERE IdOrdenPago IN (" . implode(',', $idsOrdenes) . ")");
            }
            // La orden de matrícula vuelve a PENDIENTE, sin inscripción: sale otra vez en Inscripción
            $db->prepare(
                "UPDATE ordenpago SET Estado = 'PENDIENTE', idinscripcion = NULL, FechaConfirmacion = NULL,
                     MotivoExtraviado = NULL, FechaExtraviado = NULL, ResponsableExtraviado = NULL
                 WHERE idinscripcion = :id"
            )->execute($p);
            foreach (['observacioninscripcion', 'pagoprogramacambio', 'planpagofecha', 'planpagomonto', 'requisitoinscripcion'] as $tabla) {
                if (self::Existe($db, $tabla)) $db->prepare("DELETE FROM $tabla WHERE idInscripcion = :id")->execute($p);
            }
            $db->prepare("DELETE FROM pagoprograma WHERE idInscripcion = :id")->execute($p);
            $db->prepare("DELETE FROM estudianteprograma WHERE idInscripcion = :id")->execute($p);

            $db->commit();
            return [
                'ok' => true,
                'mensaje' => 'Inscripción eliminada.' . ($rev['cuenta']['ordenMatricula']
                    ? ' Su orden de matrícula volvió a pendiente: puede inscribirlo otra vez en Inscripción (o corregir la orden en Pre-Registro).'
                    : ' Para inscribirlo otra vez, hágale un nuevo Pre-Registro.'),
            ];
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('InscripcionEliminarModelo::Eliminar: ' . $e->getMessage());
            return $no('No se pudo eliminar la inscripción: ' . $e->getMessage());
        }
    }
}
