<?php
/**
 * Modelo de Requisitos de Matriculación
 * `requisito` es el catálogo (Trámite B, fotocopia de carnet, ...) y
 * `requisitoinscripcion` guarda lo que entregó cada inscripción
 * (estudiante + programa). No bloquea la inscripción: solo registra.
 */

require_once file_exists(__DIR__ . '/conexion.modelo.php') ? __DIR__ . '/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';

class RequisitoModelo
{
    // Grados académicos de los programas (programa.GradoAcademico)
    const GRADOS = ['DIPLOMADO', 'ESPECIALIDAD', 'MAESTRIA', 'DOCTORADO'];

    /**
     * ¿Ya se ejecutaron las migraciones 49 y 50? (requisitos que se cobran con orden de
     * pago: requisito.IdCertificadoSD). Sin ellas todo funciona como antes.
     */
    public static function HayOrdenRequisito()
    {
        static $hay = null;
        if ($hay === null) {
            require_once __DIR__ . '/certificado.modelo.php';
            try {
                $hay = CertificadoModelo::HayOrdenCertificado()
                    && (bool)Conexion::Conectar()->query("SHOW COLUMNS FROM requisito LIKE 'IdCertificadoSD'")->fetch();
            } catch (PDOException $e) {
                $hay = false;
            }
        }
        return $hay;
    }

    /* Columnas de cobro (con alias c = certificadosindocumento ligado), o ceros sin la migración */
    private static function ColumnasCobro()
    {
        return self::HayOrdenRequisito()
            ? "r.IdCertificadoSD, IF(c.GeneraOrden = 1, 1, 0) AS ConOrden"
            : "NULL AS IdCertificadoSD, 0 AS ConOrden";
    }

    private static function JoinCobro()
    {
        return self::HayOrdenRequisito()
            ? " LEFT JOIN certificadosindocumento c ON c.IdCertificadoSD = r.IdCertificadoSD"
            : "";
    }

    /**
     * Condición SQL "el requisito r se pide en el grado del programa p": se pide si
     * no tiene grados asignados en `requisitogrado` (aplica a todos) o si uno de
     * ellos es el del programa. Requiere los alias r (requisito) y p (programa).
     */
    public static function CondicionGrado()
    {
        return "(NOT EXISTS (SELECT 1 FROM requisitogrado rg WHERE rg.IdRequisito = r.IdRequisito)
                 OR EXISTS (SELECT 1 FROM requisitogrado rg WHERE rg.IdRequisito = r.IdRequisito
                            AND rg.GradoAcademico = REPLACE(UPPER(TRIM(p.GradoAcademico)), 'Í', 'I')))";
    }

    /**
     * Requisitos activos del catálogo, en su orden. Con $programaID solo los que
     * se piden en el grado académico de ese programa.
     * @return array IdRequisito, Nombre, Obligatorio, Automatico
     */
    public static function ListarActivosModelo($programaID = null)
    {
        try {
            if ($programaID) {
                $stmt = Conexion::Conectar()->prepare(
                    "SELECT r.IdRequisito, r.Nombre, r.Obligatorio, r.Automatico
                     FROM requisito r
                     INNER JOIN programa p ON p.ProgramaID = :programaID
                     WHERE r.Estado = 1 AND " . self::CondicionGrado() . "
                     ORDER BY r.Orden, r.IdRequisito"
                );
                $stmt->execute([':programaID' => (int)$programaID]);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            $stmt = Conexion::Conectar()->prepare(
                "SELECT IdRequisito, Nombre, Obligatorio, Automatico FROM requisito WHERE Estado = 1 ORDER BY Orden, IdRequisito"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarActivosModelo (requisitos): " . $e->getMessage());
            return [];
        }
    }

    /**
     * Requisitos activos del grado de la inscripción, con lo entregado (los que
     * aún no tienen registro vienen con Entregado = 0).
     * @param int $idInscripcion
     * @return array
     */
    public static function ListarPorInscripcionModelo($idInscripcion)
    {
        try {
            // Con orden de pago: estado de su última orden (sin las anuladas) en esta inscripción
            $ordenEstado = self::HayOrdenRequisito()
                ? "(SELECT op.Estado FROM ordenpago op
                    INNER JOIN ordenpagocertificado opc ON opc.IdOrdenPago = op.IdOrdenPago
                    WHERE op.idinscripcion = ep.idInscripcion AND opc.IdCertificadoSD = r.IdCertificadoSD
                      AND op.Estado <> 'ANULADO'
                    ORDER BY op.IdOrdenPago DESC LIMIT 1)"
                : "NULL";
            $stmt = Conexion::Conectar()->prepare(
                "SELECT r.IdRequisito, r.Nombre, r.Obligatorio, r.Automatico, " . self::ColumnasCobro() . ",
                        $ordenEstado AS OrdenEstado,
                        COALESCE(ri.Entregado, 0) AS Entregado, ri.FechaEntrega, ri.Observacion,
                        ri.ResponsableRegistro, ri.FechaActualizacion
                 FROM requisito r
                 INNER JOIN estudianteprograma ep ON ep.idInscripcion = :idInscripcionGrado
                 INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                 LEFT JOIN requisitoinscripcion ri ON ri.IdRequisito = r.IdRequisito AND ri.idInscripcion = :idInscripcion" .
                 self::JoinCobro() . "
                 WHERE r.Estado = 1 AND " . self::CondicionGrado() . "
                 ORDER BY r.Orden, r.IdRequisito"
            );
            $stmt->execute([':idInscripcion' => $idInscripcion, ':idInscripcionGrado' => $idInscripcion]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarPorInscripcionModelo (requisitos): " . $e->getMessage());
            return [];
        }
    }

    public static function ExisteInscripcionModelo($idInscripcion)
    {
        try {
            $stmt = Conexion::Conectar()->prepare("SELECT 1 FROM estudianteprograma WHERE idInscripcion = :id");
            $stmt->execute([':id' => $idInscripcion]);
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error en ExisteInscripcionModelo (requisitos): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Guardar el estado de los requisitos de una inscripción, en una sola
     * transacción. Solo se tocan los requisitos recibidos; la fecha de entrega
     * se conserva si ya estaba registrada y vuelve a marcarse.
     * @param int $idInscripcion
     * @param array $requisitos [IdRequisito => ['entregado' => bool, 'fecha' => 'Y-m-d'|null, 'observacion' => string]]
     * @param string|null $responsable
     * @return bool
     */
    public static function GuardarModelo($idInscripcion, array $requisitos, $responsable)
    {
        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO requisitoinscripcion
                    (idInscripcion, IdRequisito, Entregado, FechaEntrega, Observacion, ResponsableRegistro)
                 SELECT :idInscripcion, r.IdRequisito, :entregado, :fecha, :observacion, :responsable
                 FROM requisito r WHERE r.IdRequisito = :idRequisito AND r.Estado = 1
                 ON DUPLICATE KEY UPDATE
                    Entregado = VALUES(Entregado),
                    FechaEntrega = VALUES(FechaEntrega),
                    Observacion = VALUES(Observacion),
                    ResponsableRegistro = VALUES(ResponsableRegistro)"
            );

            foreach ($requisitos as $idRequisito => $datos) {
                $entregado = !empty($datos['entregado']);
                $stmt->execute([
                    ':idInscripcion' => $idInscripcion,
                    ':idRequisito' => (int)$idRequisito,
                    ':entregado' => $entregado ? 1 : 0,
                    ':fecha' => $entregado ? ($datos['fecha'] ?: date('Y-m-d')) : null,
                    ':observacion' => $datos['observacion'] !== '' ? $datos['observacion'] : null,
                    ':responsable' => $responsable,
                ]);
            }

            $pdo->commit();
            return true;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en GuardarModelo (requisitos): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Marcar como entregados los requisitos automáticos (Ficha de inscripción,
     * Documento de compromiso...) de una inscripción recién validada. Si ya
     * estaban marcados se conserva su fecha de entrega.
     * @return bool
     */
    public static function MarcarAutomaticosModelo($idInscripcion, $fecha, $responsable)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "INSERT INTO requisitoinscripcion (idInscripcion, IdRequisito, Entregado, FechaEntrega, ResponsableRegistro)
                 SELECT ep.idInscripcion, r.IdRequisito, 1, :fecha, :responsable
                 FROM requisito r
                 INNER JOIN estudianteprograma ep ON ep.idInscripcion = :idInscripcion
                 INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                 WHERE r.Automatico = 1 AND r.Estado = 1 AND " . self::CondicionGrado() . "
                 ON DUPLICATE KEY UPDATE
                    FechaEntrega = IF(Entregado = 1 AND FechaEntrega IS NOT NULL, FechaEntrega, VALUES(FechaEntrega)),
                    Entregado = 1,
                    ResponsableRegistro = VALUES(ResponsableRegistro)"
            );
            return $stmt->execute([
                ':idInscripcion' => $idInscripcion,
                ':fecha' => $fecha,
                ':responsable' => $responsable,
            ]);
        } catch (PDOException $e) {
            error_log("Error en MarcarAutomaticosModelo (requisitos): " . $e->getMessage());
            return false;
        }
    }

    // ========================================
    // CATÁLOGO (pantalla "Catálogo de Requisitos", solo ADM)
    // ========================================

    /**
     * Todos los requisitos del catálogo, activos e inactivos, con cuántas
     * inscripciones lo tienen entregado.
     * @return array
     */
    public static function ListarCatalogoModelo()
    {
        try {
            // UsosCobro: pagos y órdenes de su certificado (0 y nadie lo entregó = se puede eliminar)
            $usosCobro = self::HayOrdenRequisito()
                ? "IF(r.IdCertificadoSD IS NULL, 0, " . CertificadoModelo::SqlUsosSinDocumento('r.IdCertificadoSD') . ")"
                : "0";
            $stmt = Conexion::Conectar()->prepare(
                "SELECT r.IdRequisito, r.Nombre, r.Obligatorio, r.Automatico, r.Orden, r.Estado, " . self::ColumnasCobro() . ",
                        $usosCobro AS UsosCobro,
                        (SELECT COUNT(*) FROM requisitoinscripcion ri
                         WHERE ri.IdRequisito = r.IdRequisito AND ri.Entregado = 1) AS Entregados,
                        (SELECT GROUP_CONCAT(rg.GradoAcademico ORDER BY FIELD(rg.GradoAcademico, 'DIPLOMADO', 'ESPECIALIDAD', 'MAESTRIA', 'DOCTORADO'))
                         FROM requisitogrado rg WHERE rg.IdRequisito = r.IdRequisito) AS Grados
                 FROM requisito r" . self::JoinCobro() . "
                 ORDER BY r.Estado DESC, r.Orden, r.IdRequisito"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarCatalogoModelo (requisitos): " . $e->getMessage());
            return [];
        }
    }

    /**
     * ¿Ya hay otro requisito con ese nombre? (sin distinguir mayúsculas)
     */
    public static function ExisteNombreModelo($nombre, $excluirId = 0)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT 1 FROM requisito WHERE LOWER(Nombre) = LOWER(:nombre) AND IdRequisito <> :id"
            );
            $stmt->execute([':nombre' => $nombre, ':id' => (int)$excluirId]);
            return (bool)$stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error en ExisteNombreModelo (requisitos): " . $e->getMessage());
            return true;
        }
    }

    /**
     * Crear (IdRequisito = 0) o editar un requisito del catálogo, con los grados
     * en que se pide (vacío = todos). Uno nuevo va al final si no se indica orden.
     * @param string[] $grados
     * @param bool|null $conOrden true = se cobra con orden de pago (crea o liga su certificado
     *        en Costos de certificados); false = ya no; null = no cambia
     * @return array|false ['id' => IdRequisito, 'idCertificadoSD' => int|null]
     */
    public static function GuardarCatalogoModelo($idRequisito, $nombre, $obligatorio, $automatico, $orden, array $grados, $conOrden = null)
    {
        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();
            if ($orden === null) {
                $orden = (int)$pdo->query("SELECT COALESCE(MAX(Orden), 0) + 1 FROM requisito")->fetchColumn();
            }

            if ($idRequisito > 0) {
                $stmt = $pdo->prepare(
                    "UPDATE requisito SET Nombre = :nombre, Obligatorio = :obligatorio, Automatico = :automatico, Orden = :orden
                     WHERE IdRequisito = :id"
                );
                $stmt->bindValue(':id', $idRequisito, PDO::PARAM_INT);
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO requisito (Nombre, Obligatorio, Automatico, Orden)
                     VALUES (:nombre, :obligatorio, :automatico, :orden)"
                );
            }
            $stmt->bindValue(':nombre', $nombre, PDO::PARAM_STR);
            $stmt->bindValue(':obligatorio', $obligatorio ? 1 : 0, PDO::PARAM_INT);
            $stmt->bindValue(':automatico', $automatico ? 1 : 0, PDO::PARAM_INT);
            $stmt->bindValue(':orden', $orden, PDO::PARAM_INT);
            $stmt->execute();

            if ($idRequisito <= 0) {
                $idRequisito = (int)$pdo->lastInsertId();
            }

            // Grados: se reemplazan por los elegidos (ninguno = se pide en todos)
            $pdo->prepare("DELETE FROM requisitogrado WHERE IdRequisito = :id")->execute([':id' => $idRequisito]);
            $stmtGrado = $pdo->prepare("INSERT INTO requisitogrado (IdRequisito, GradoAcademico) VALUES (:id, :grado)");
            foreach ($grados as $grado) {
                $stmtGrado->execute([':id' => $idRequisito, ':grado' => $grado]);
            }

            $idCertificadoSD = self::HayOrdenRequisito()
                ? self::SincronizarCobro($pdo, $idRequisito, $nombre, $conOrden)
                : null;

            $pdo->commit();
            return ['id' => $idRequisito, 'idCertificadoSD' => $idCertificadoSD];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en GuardarCatalogoModelo (requisitos): " . $e->getMessage());
            return false;
        }
    }

    /**
     * El requisito y su certificado de Costos de certificados son un solo registro:
     * - con orden: si no tiene certificado, liga el del mismo nombre o crea uno (precio por
     *   grado en el tarifario); queda con orden y con el mismo nombre y estado del requisito.
     * - sin orden: su certificado deja de cobrarse y se desactiva (se conserva lo pagado;
     *   si se vuelve a activar el cobro, se reutiliza).
     * @return int|null IdCertificadoSD ligado
     */
    private static function SincronizarCobro(PDO $pdo, $idRequisito, $nombre, $conOrden)
    {
        $stmt = $pdo->prepare("SELECT IdCertificadoSD, Estado FROM requisito WHERE IdRequisito = :id");
        $stmt->execute([':id' => $idRequisito]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);
        $idCertificadoSD = $req['IdCertificadoSD'] !== null ? (int)$req['IdCertificadoSD'] : null;
        $nombreCert = self::NombreCertificado($nombre);

        if ($conOrden === null) {
            // Sin cambio de cobro: solo el nombre del certificado sigue al del requisito
            if ($idCertificadoSD) {
                $pdo->prepare("UPDATE certificadosindocumento SET Nombre = :nombre WHERE IdCertificadoSD = :id")
                    ->execute([':nombre' => $nombreCert, ':id' => $idCertificadoSD]);
            }
            return $idCertificadoSD;
        }

        if (!$conOrden) {
            if ($idCertificadoSD) {
                $pdo->prepare("UPDATE certificadosindocumento SET Nombre = :nombre, GeneraOrden = 0, Activo = 0 WHERE IdCertificadoSD = :id")
                    ->execute([':nombre' => $nombreCert, ':id' => $idCertificadoSD]);
            }
            return $idCertificadoSD;
        }

        if (!$idCertificadoSD) {
            // Ya había un "otro certificado" con ese nombre (ej. Pro Biblioteca): se liga ese
            // (sin importar espacios ni tildes: PROBIBLIOTECA = PRO BIBLIOTECA)
            $idCertificadoSD = self::CertificadoConNombre($pdo, $nombreCert);
            if (!$idCertificadoSD) {
                $pdo->prepare("INSERT INTO certificadosindocumento (Nombre, Monto, GeneraOrden, Activo) VALUES (:nombre, 0, 1, 1)")
                    ->execute([':nombre' => $nombreCert]);
                $idCertificadoSD = (int)$pdo->lastInsertId();
            }
            $pdo->prepare("UPDATE requisito SET IdCertificadoSD = :cert WHERE IdRequisito = :id")
                ->execute([':cert' => $idCertificadoSD, ':id' => $idRequisito]);
        }
        $pdo->prepare("UPDATE certificadosindocumento SET Nombre = :nombre, GeneraOrden = 1, Activo = :activo WHERE IdCertificadoSD = :id")
            ->execute([':nombre' => $nombreCert, ':activo' => (int)$req['Estado'] === 1 ? 1 : 0, ':id' => $idCertificadoSD]);
        return $idCertificadoSD;
    }

    /** Nombre del certificado ligado: el del requisito en MAYÚSCULAS (como todo el catálogo) */
    public static function NombreCertificado($nombre)
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)$nombre)), 'UTF-8');
    }

    /**
     * ¿Otro "otro certificado" (no el de este requisito) ya usa ese nombre? Solo importa
     * si el requisito ya tiene su certificado: al renombrarlo chocaría.
     */
    public static function ChocaNombreCertificadoModelo($idRequisito, $nombre)
    {
        if (!self::HayOrdenRequisito() || (int)$idRequisito <= 0) {
            return false;
        }
        $pdo = Conexion::Conectar();
        $stmt = $pdo->prepare("SELECT IdCertificadoSD FROM requisito WHERE IdRequisito = :id");
        $stmt->execute([':id' => (int)$idRequisito]);
        $propio = (int)$stmt->fetchColumn();
        if (!$propio) {
            return false;
        }
        $otro = self::CertificadoConNombre($pdo, self::NombreCertificado($nombre), $propio);
        return $otro !== null;
    }

    /** Nombre para comparar: MAYÚSCULAS, sin espacios ni tildes (igual que CertificadoModelo) */
    private static function NombreComparable($nombre)
    {
        $nombre = strtr(mb_strtoupper((string)$nombre, 'UTF-8'), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
        return preg_replace('/[^A-Z0-9Ñ]/u', '', $nombre);
    }

    /** Id del valor (certificadosindocumento) con ese nombre, sin importar espacios ni tildes */
    private static function CertificadoConNombre($pdo, $nombre, $idExcluir = 0)
    {
        $buscado = self::NombreComparable($nombre);
        $stmt = $pdo->prepare("SELECT IdCertificadoSD, Nombre FROM certificadosindocumento WHERE IdCertificadoSD <> :id ORDER BY IdCertificadoSD");
        $stmt->execute([':id' => (int)$idExcluir]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            if (self::NombreComparable($fila['Nombre']) === $buscado) {
                return (int)$fila['IdCertificadoSD'];
            }
        }
        return null;
    }

    /**
     * Activar o desactivar un requisito. No se borra: las entregas ya
     * registradas se conservan y vuelven a verse si se reactiva. Si se cobra con
     * orden de pago, su certificado se activa o desactiva con él.
     * @return bool
     */
    public static function CambiarEstadoModelo($idRequisito, $estado)
    {
        try {
            $pdo = Conexion::Conectar();
            $stmt = $pdo->prepare("UPDATE requisito SET Estado = :estado WHERE IdRequisito = :id");
            $ok = $stmt->execute([':estado' => $estado ? 1 : 0, ':id' => (int)$idRequisito]);
            if ($ok && self::HayOrdenRequisito()) {
                $pdo->prepare("UPDATE certificadosindocumento c INNER JOIN requisito r ON r.IdCertificadoSD = c.IdCertificadoSD
                               SET c.Activo = :estado WHERE r.IdRequisito = :id AND c.GeneraOrden = 1")
                    ->execute([':estado' => $estado ? 1 : 0, ':id' => (int)$idRequisito]);
            }
            return $ok;
        } catch (PDOException $e) {
            error_log("Error en CambiarEstadoModelo (requisitos): " . $e->getMessage());
            return false;
        }
    }

    /**
     * Eliminar un requisito del catálogo solo si ningún estudiante lo entregó y, si se
     * cobra con orden de pago, nadie tiene orden ni pago de él. Se borran también sus
     * casillas guardadas sin marcar, sus grados y su certificado (precios y Titulación).
     * @return array ['success' => bool, 'mensaje' => string]
     */
    public static function EliminarCatalogoModelo($idRequisito)
    {
        $id = (int)$idRequisito;
        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();
            $columnaCert = self::HayOrdenRequisito() ? 'IdCertificadoSD' : 'NULL AS IdCertificadoSD';
            $stmt = $pdo->prepare("SELECT Nombre, $columnaCert FROM requisito WHERE IdRequisito = :id FOR UPDATE");
            $stmt->execute([':id' => $id]);
            $req = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$req) {
                $pdo->rollBack();
                return ['success' => false, 'mensaje' => 'El requisito ya no existe'];
            }

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM requisitoinscripcion WHERE IdRequisito = :id AND Entregado = 1");
            $stmt->execute([':id' => $id]);
            $entregados = (int)$stmt->fetchColumn();
            if ($entregados > 0) {
                $pdo->rollBack();
                return ['success' => false, 'mensaje' => 'No se puede eliminar: ' . $entregados .
                    ($entregados === 1 ? ' estudiante ya lo entregó' : ' estudiantes ya lo entregaron') . '. Desactívelo para que deje de pedirse.'];
            }

            $idCertificadoSD = $req['IdCertificadoSD'] !== null ? (int)$req['IdCertificadoSD'] : 0;
            if ($idCertificadoSD) {
                $usos = CertificadoModelo::UsosSinDocumento($pdo, $idCertificadoSD);
                if ($usos > 0) {
                    $pdo->rollBack();
                    return ['success' => false, 'mensaje' => 'No se puede eliminar: ya tiene ' . $usos .
                        ($usos === 1 ? ' orden o pago registrado' : ' órdenes o pagos registrados') . '. Desactívelo para que deje de pedirse.'];
                }
            }

            $pdo->prepare("DELETE FROM requisitoinscripcion WHERE IdRequisito = :id")->execute([':id' => $id]);
            $pdo->prepare("DELETE FROM requisitogrado WHERE IdRequisito = :id")->execute([':id' => $id]);
            $pdo->prepare("DELETE FROM requisito WHERE IdRequisito = :id")->execute([':id' => $id]);
            if ($idCertificadoSD) {
                CertificadoModelo::BorrarSinDocumento($pdo, $idCertificadoSD);
            }
            $pdo->commit();
            return ['success' => true, 'mensaje' => 'Requisito eliminado'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en EliminarCatalogoModelo (requisitos): " . $e->getMessage());
            return ['success' => false, 'mensaje' => 'No se pudo eliminar el requisito'];
        }
    }

    /**
     * Al validar el voucher de una orden de certificado: el requisito que se cobra con
     * ese certificado queda entregado en la inscripción, con la fecha del pago y el
     * voucher en la observación. Va dentro de la transacción del pago ($pdo).
     */
    public static function MarcarPagadoModelo(PDO $pdo, $idInscripcion, $idCertificadoSD, $fechaPago, $voucher, $responsable)
    {
        if (!self::HayOrdenRequisito()) {
            return;
        }
        $pdo->prepare(
            "INSERT INTO requisitoinscripcion (idInscripcion, IdRequisito, Entregado, FechaEntrega, Observacion, ResponsableRegistro)
             SELECT ep.idInscripcion, r.IdRequisito, 1, :fecha, :observacion, :responsable
             FROM requisito r
             INNER JOIN estudianteprograma ep ON ep.idInscripcion = :idInscripcion
             INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
             WHERE r.IdCertificadoSD = :cert AND " . self::CondicionGrado() . "
             ON DUPLICATE KEY UPDATE
                Entregado = 1,
                FechaEntrega = VALUES(FechaEntrega),
                Observacion = VALUES(Observacion),
                ResponsableRegistro = VALUES(ResponsableRegistro)"
        )->execute([
            ':idInscripcion' => (int)$idInscripcion,
            ':cert' => (int)$idCertificadoSD,
            ':fecha' => $fechaPago,
            ':observacion' => mb_substr('Pagado con orden de pago, voucher N° ' . $voucher, 0, 255),
            ':responsable' => $responsable,
        ]);
    }

    // ========================================
    // PORTAL DEL ESTUDIANTE
    // ========================================

    /**
     * Todas las inscripciones de un estudiante (un estudiante puede cursar dos
     * programas o haber culminado uno y empezado otro), con lo necesario para
     * saber en qué situación está cada programa: estado de la inscripción y
     * fechas de sus módulos.
     * @return array
     */
    public static function ListarInscripcionesEstudianteModelo($estudianteID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT ep.idInscripcion, ep.ProgramaID, ep.FechaInscripcion, ep.Estado,
                        p.NombrePrograma, p.GradoAcademico, p.Modulos AS ModulosPrograma,
                        (SELECT COUNT(*) FROM modulos m
                         WHERE m.ProgramaId = p.ProgramaID AND m.FechaFinal IS NOT NULL) AS ModulosConFecha,
                        (SELECT MAX(m.FechaFinal) FROM modulos m WHERE m.ProgramaId = p.ProgramaID) AS FinUltimoModulo
                 FROM estudianteprograma ep
                 INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                 WHERE ep.EstudianteID = :id AND ep.Estado IN ('ACTIVO', 'CONFIRMADO', 'ABANDONO')
                 ORDER BY ep.FechaInscripcion DESC, ep.idInscripcion DESC"
            );
            $stmt->execute([':id' => (int)$estudianteID]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarInscripcionesEstudianteModelo (requisitos): " . $e->getMessage());
            return [];
        }
    }
}
