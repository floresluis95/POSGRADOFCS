<?php
/**
 * Modelo de Pago de Certificados con orden de pago (migración 49)
 *
 * Los "otros certificados" (sin documento) marcados en Costos de certificados como
 * "Con orden de pago" se cobran con la misma secuencia que las clínicas:
 *  1. Orden de pago: fila de `ordenpago` con Observaciones = 'CERTIFICADO' (Estado
 *     PENDIENTE, monto = precio del grado del programa, editable) y su certificado en
 *     `ordenpagocertificado`. Se deposita en la cuenta CERTIFICADOS del programa.
 *  2. Se imprime el PDF oficial (vistas/componentes/orden-pago-pdf.php).
 *  3. Al registrar el voucher (con foto) la orden queda CONFIRMADA y el pago se registra
 *     en `documentoemitido` (SIN_DOCUMENTO), igual que en Registro de documentos: así
 *     cuenta para la titulación, sale en el recibo de certificados y en Pagos recibidos.
 * Solo puede haber una orden de certificado pendiente a la vez por inscripción.
 */

require_once file_exists(__DIR__ . '/conexion.modelo.php') ? __DIR__ . '/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/ordenpagoprincipal.modelo.php'; // OrdenPagoModelos::NumeroOrdenLibre
require_once __DIR__ . '/certificado.modelo.php';
require_once __DIR__ . '/requisito.modelo.php'; // requisitos que se cobran con orden (migración 50)

class PagoCertificadoModelo
{
    const MARCA_ORDEN = 'CERTIFICADO';
    const TIPO_CUENTA = 'CERTIFICADOS';

    /**
     * Certificados activos que se cobran con orden de pago, con el precio del grado
     * del programa.
     * @return array [['IdCertificadoSD', 'Nombre', 'Precio'], ...]
     */
    public static function CertificadosConOrdenModelo($programaID)
    {
        if (!CertificadoModelo::HayOrdenCertificado()) {
            return [];
        }
        $stmt = Conexion::Conectar()->prepare("SELECT GradoAcademico FROM programa WHERE ProgramaID = :id");
        $stmt->execute([':id' => (int)$programaID]);
        $grado = (string)$stmt->fetchColumn();
        $claveGrado = strtr(mb_strtoupper(trim($grado), 'UTF-8'), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);

        // Los que son el cobro de un requisito de matrícula solo se ofrecen si ese requisito
        // se pide en el grado del programa (ej. Pro Biblioteca solo en Maestría)
        $noAplican = [];
        if (RequisitoModelo::HayOrdenRequisito()) {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT r.IdCertificadoSD FROM requisito r
                 INNER JOIN programa p ON p.ProgramaID = :id
                 WHERE r.IdCertificadoSD IS NOT NULL AND NOT " . RequisitoModelo::CondicionGrado()
            );
            $stmt->execute([':id' => (int)$programaID]);
            $noAplican = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }

        $lista = [];
        foreach (CertificadoModelo::ListarSinDocumentoModelo(true) as $c) {
            if ((int)$c['GeneraOrden'] !== 1 || in_array((int)$c['IdCertificadoSD'], $noAplican, true)) continue;
            $lista[] = [
                'IdCertificadoSD' => (int)$c['IdCertificadoSD'],
                'Nombre' => $c['Nombre'],
                'Precio' => $c['Precios'][$claveGrado] ?? null,
            ];
        }
        return $lista;
    }

    /**
     * Orden de certificado PENDIENTE de una inscripción (solo una a la vez), con el
     * certificado que cobra y el N° de cuenta a depositar.
     * @return array|null
     */
    public static function ObtenerOrdenPendienteModelo($idinscripcion)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT op.IdOrdenPago, op.NumeroOrden, op.MontoTotal, op.FechaGeneracion, op.FechaVencimiento,
                        op.NombreFactura, op.NitCiFactura, op.Firma, opc.IdCertificadoSD, opc.NombreCertificado,
                        COALESCE(
                            (SELECT pc.NumeroCuenta FROM programacuenta pc WHERE pc.ProgramaCuentaID = op.ProgramaCuentaID),
                            (SELECT pc.NumeroCuenta FROM programacuenta pc
                             WHERE pc.ProgramaID = op.ProgramaID AND pc.TipoCuenta = :tipo AND pc.Principal = 1 AND pc.Estado = 1
                             LIMIT 1)
                        ) AS NumeroCuentaDeposito
                 FROM ordenpago op
                 INNER JOIN ordenpagocertificado opc ON opc.IdOrdenPago = op.IdOrdenPago
                 WHERE op.idinscripcion = :idinscripcion
                 AND op.Estado = 'PENDIENTE'
                 AND op.Observaciones = :marca
                 ORDER BY op.FechaGeneracion DESC
                 LIMIT 1"
            );
            $stmt->execute([
                ':idinscripcion' => $idinscripcion,
                ':tipo' => self::TIPO_CUENTA,
                ':marca' => self::MARCA_ORDEN,
            ]);
            $orden = $stmt->fetch(PDO::FETCH_ASSOC);
            return $orden ?: null;
        } catch (PDOException $e) {
            error_log("Error en ObtenerOrdenPendienteModelo (certificado): " . $e->getMessage());
            return null;
        }
    }

    /**
     * Registrar una orden de pago de certificado (Estado PENDIENTE).
     * @param array $datos EstudianteID, idinscripcion, ProgramaID, IdCertificadoSD, ProgramaCuentaID|null,
     *        MontoTotal, FechaVencimiento|null, ResponsableGeneracion|null, Firma, FechaGeneracion,
     *        NombreFactura, NitCiFactura
     * @return array ['estado' => 'exitoso'|'validacion'|'error', 'mensaje' => ..., 'numeroOrden', 'idOrdenPago']
     */
    public static function RegistrarOrdenModelo($datos)
    {
        $pdo = Conexion::Conectar();
        try {
            // El certificado debe estar activo y cobrarse con orden de pago
            $stmtCert = $pdo->prepare(
                "SELECT Nombre FROM certificadosindocumento WHERE IdCertificadoSD = :id AND Activo = 1 AND GeneraOrden = 1"
            );
            $stmtCert->execute([':id' => (int)$datos['IdCertificadoSD']]);
            $nombreCertificado = $stmtCert->fetchColumn();
            if ($nombreCertificado === false) {
                return ['estado' => 'validacion', 'mensaje' => 'Elija un certificado que se cobre con orden de pago'];
            }

            // La cuenta: la del propio certificado en este programa (tipo = nombre del certificado,
            // sin importar espacios: PRO BIBLIOTECA = PROBIBLIOTECA) o, si no tiene, una CERTIFICADOS
            $condicionTipo = "(REPLACE(TipoCuenta, ' ', '') = REPLACE(:tipoCert, ' ', '') OR TipoCuenta = :tipo)";
            $parametrosTipo = [':tipoCert' => $nombreCertificado, ':tipo' => self::TIPO_CUENTA, ':programaID' => $datos['ProgramaID']];
            if (!empty($datos['ProgramaCuentaID'])) {
                $stmtCuenta = $pdo->prepare(
                    "SELECT 1 FROM programacuenta
                     WHERE ProgramaCuentaID = :id AND ProgramaID = :programaID AND $condicionTipo AND Estado = 1"
                );
                $stmtCuenta->execute([':id' => $datos['ProgramaCuentaID']] + $parametrosTipo);
                if (!$stmtCuenta->fetchColumn()) {
                    return ['estado' => 'validacion', 'mensaje' => 'La cuenta seleccionada no es válida para este certificado en este programa'];
                }
            } else {
                $stmtCuenta = $pdo->prepare(
                    "SELECT 1 FROM programacuenta WHERE ProgramaID = :programaID AND $condicionTipo AND Estado = 1 LIMIT 1"
                );
                $stmtCuenta->execute($parametrosTipo);
                if (!$stmtCuenta->fetchColumn()) {
                    return ['estado' => 'validacion', 'mensaje' => 'El programa no tiene cuenta para ' . $nombreCertificado . ' ni de CERTIFICADOS. Regístrela en Programas > Cuentas o con el enlace bajo "Cuenta de depósito"'];
                }
            }

            if (self::ObtenerOrdenPendienteModelo($datos['idinscripcion'])) {
                return ['estado' => 'validacion', 'mensaje' => 'Ya existe una orden de certificado pendiente para esta inscripción. Valide su voucher, anúlela o elimínela antes de generar otra'];
            }

            $numeroOrden = OrdenPagoModelos::NumeroOrdenLibre($pdo,
                'CER-' . str_pad($datos['EstudianteID'], 4, '0', STR_PAD_LEFT) . '-' .
                str_pad($datos['ProgramaID'], 3, '0', STR_PAD_LEFT) . '-' .
                date('YmdHis'));

            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "INSERT INTO ordenpago
                 (EstudianteID, idinscripcion, ProgramaID, ProgramaCuentaID, MontoTotal, FechaVencimiento,
                  ResponsableGeneracion, Firma, NombreFactura, NitCiFactura, NumeroOrden, FechaGeneracion, Observaciones, Estado)
                 VALUES
                 (:estudianteID, :idinscripcion, :programaID, :programaCuentaID, :montoTotal, :fechaVencimiento,
                  :responsable, :firma, :nombreFactura, :nitCiFactura, :numeroOrden, :fechaGeneracion, :marca, 'PENDIENTE')"
            );
            $stmt->execute([
                ':estudianteID' => $datos['EstudianteID'],
                ':idinscripcion' => $datos['idinscripcion'],
                ':programaID' => $datos['ProgramaID'],
                ':programaCuentaID' => $datos['ProgramaCuentaID'] ?: null,
                ':montoTotal' => $datos['MontoTotal'],
                ':fechaVencimiento' => $datos['FechaVencimiento'] ?: null,
                ':responsable' => $datos['ResponsableGeneracion'],
                ':firma' => $datos['Firma'],
                ':nombreFactura' => $datos['NombreFactura'],
                ':nitCiFactura' => $datos['NitCiFactura'],
                ':numeroOrden' => $numeroOrden,
                ':fechaGeneracion' => $datos['FechaGeneracion'] ?? date('Y-m-d H:i:s'),
                ':marca' => self::MARCA_ORDEN,
            ]);
            $idOrdenPago = (int)$pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO ordenpagocertificado (IdOrdenPago, IdCertificadoSD, NombreCertificado)
                 VALUES (:idOrdenPago, :idCertificadoSD, :nombre)"
            )->execute([
                ':idOrdenPago' => $idOrdenPago,
                ':idCertificadoSD' => (int)$datos['IdCertificadoSD'],
                ':nombre' => $nombreCertificado,
            ]);
            $pdo->commit();

            return [
                'estado' => 'exitoso',
                'mensaje' => 'Orden de pago de certificado registrada',
                'numeroOrden' => $numeroOrden,
                'idOrdenPago' => $idOrdenPago,
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en RegistrarOrdenModelo (certificado): " . $e->getMessage());
            return ['estado' => 'error', 'mensaje' => 'Error al registrar la orden de pago del certificado'];
        }
    }

    /**
     * Registrar el voucher de la orden de certificado pendiente (o de la elegida con
     * voucher extraviado) y confirmarla; el pago queda en documentoemitido. Una sola
     * transacción.
     * @param array $datos idinscripcion, FechaPago, NumeroVoucher, FotoVoucher, ResponsableRegistro,
     *        UsuarioID, IdOrdenPago|null
     * @return array ['estado' => 'exitoso'|'sin_orden'|'error', 'mensaje' => ..., 'idDocumento']
     */
    public static function RegistrarPagoModelo($datos)
    {
        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();

            // FOR UPDATE: dos registros a la vez no confirman la misma orden
            $sql = "SELECT op.IdOrdenPago, op.MontoTotal, op.EstudianteID, op.ProgramaID,
                           opc.IdCertificadoSD, opc.NombreCertificado
                    FROM ordenpago op
                    INNER JOIN ordenpagocertificado opc ON opc.IdOrdenPago = op.IdOrdenPago
                    WHERE op.idinscripcion = :idinscripcion AND op.Observaciones = :marca";
            $parametros = [':idinscripcion' => $datos['idinscripcion'], ':marca' => self::MARCA_ORDEN];
            if (!empty($datos['IdOrdenPago'])) {
                $sql .= " AND op.IdOrdenPago = :id AND op.Estado IN ('PENDIENTE', 'EXTRAVIADO')";
                $parametros[':id'] = (int)$datos['IdOrdenPago'];
            } else {
                $sql .= " AND op.Estado = 'PENDIENTE' ORDER BY op.FechaGeneracion ASC LIMIT 1";
            }
            $stmtOrden = $pdo->prepare($sql . " FOR UPDATE");
            $stmtOrden->execute($parametros);
            $orden = $stmtOrden->fetch(PDO::FETCH_ASSOC);

            if (!$orden) {
                $pdo->rollBack();
                return ['estado' => 'sin_orden', 'mensaje' => 'No hay una orden de certificado pendiente. Genere primero la orden de pago'];
            }

            $stmt = $pdo->prepare(
                "SELECT CONCAT_WS(' ', e.Nombre, e.Apaterno, e.Amaterno) FROM estudiante e WHERE e.EstudianteID = :id"
            );
            $stmt->execute([':id' => $orden['EstudianteID']]);
            $nombreEstudiante = (string)$stmt->fetchColumn();

            // El pago queda como en Registro de documentos (Otros certificados)
            $datosDoc = [
                'nombreCertificado' => $orden['NombreCertificado'],
                'vaucher' => $datos['NumeroVoucher'],
                'monto' => number_format((float)$orden['MontoTotal'], 2, '.', ''),
                'fechaPago' => $datos['FechaPago'],
                'idOrdenPago' => (string)$orden['IdOrdenPago'],
            ];
            $stmt = $pdo->prepare(
                "INSERT INTO documentoemitido
                    (TipoDocumento, NombreCertificado, IdCertificadoSD, EstudianteID, ProgramaID, NombreEstudiante,
                     NumeroVaucher, Monto, FechaPago, Datos, UsuarioEmisorID)
                 VALUES
                    (:tipo, :nombreCertificado, :idCertificadoSD, :estudianteID, :programaID, :nombre,
                     :vaucher, :monto, :fechaPago, :datos, :usuarioID)"
            );
            $stmt->execute([
                ':tipo' => CertificadoModelo::TIPO_SIN_DOCUMENTO,
                ':nombreCertificado' => $orden['NombreCertificado'],
                ':idCertificadoSD' => (int)$orden['IdCertificadoSD'],
                ':estudianteID' => (int)$orden['EstudianteID'],
                ':programaID' => (int)$orden['ProgramaID'],
                ':nombre' => mb_strtoupper($nombreEstudiante, 'UTF-8'),
                ':vaucher' => $datos['NumeroVoucher'],
                ':monto' => round((float)$orden['MontoTotal'], 2),
                ':fechaPago' => $datos['FechaPago'],
                ':datos' => json_encode($datosDoc, JSON_UNESCAPED_UNICODE),
                ':usuarioID' => $datos['UsuarioID'],
            ]);
            $idDocumento = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "UPDATE ordenpagocertificado
                 SET IdDocumento = :idDocumento, FechaPago = :fechaPago, NumeroVoucher = :voucher,
                     FotoVoucher = :foto, ResponsableRegistro = :responsable, FechaRegistro = NOW()
                 WHERE IdOrdenPago = :idOrdenPago"
            );
            $stmt->bindValue(':idDocumento', $idDocumento, PDO::PARAM_INT);
            $stmt->bindValue(':fechaPago', $datos['FechaPago'], PDO::PARAM_STR);
            $stmt->bindValue(':voucher', $datos['NumeroVoucher'], PDO::PARAM_STR);
            $stmt->bindValue(':foto', $datos['FotoVoucher'], PDO::PARAM_LOB);
            $stmt->bindValue(':responsable', $datos['ResponsableRegistro'], $datos['ResponsableRegistro'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':idOrdenPago', $orden['IdOrdenPago'], PDO::PARAM_INT);
            $stmt->execute();

            $pdo->prepare("UPDATE ordenpago SET Estado = 'CONFIRMADO', FechaConfirmacion = NOW() WHERE IdOrdenPago = :id")
                ->execute([':id' => $orden['IdOrdenPago']]);

            // Si es el cobro de un requisito de matrícula, el requisito queda entregado
            RequisitoModelo::MarcarPagadoModelo($pdo, $datos['idinscripcion'], $orden['IdCertificadoSD'],
                $datos['FechaPago'], $datos['NumeroVoucher'], $datos['ResponsableRegistro']);

            $pdo->commit();
            return ['estado' => 'exitoso', 'mensaje' => 'Pago del certificado registrado y orden confirmada', 'idDocumento' => $idDocumento];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en RegistrarPagoModelo (certificado): " . $e->getMessage());
            return ['estado' => 'error', 'mensaje' => 'Error al registrar el pago del certificado'];
        }
    }

    /**
     * Órdenes de certificado de una inscripción (sin las anuladas), con su voucher si ya
     * se pagaron.
     * @return array
     */
    public static function ListarPorInscripcionModelo($idinscripcion)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT op.IdOrdenPago, op.NumeroOrden, op.MontoTotal, op.FechaGeneracion, op.FechaVencimiento, op.Estado,
                        op.MotivoExtraviado, op.FechaExtraviado, op.ResponsableExtraviado,
                        opc.IdCertificadoSD, opc.NombreCertificado, opc.IdDocumento, opc.FechaPago, opc.NumeroVoucher,
                        (opc.FotoVoucher IS NOT NULL) AS TieneFoto,
                        (LEFT(opc.FotoVoucher, 4) = '%PDF') AS EsPdf
                 FROM ordenpago op
                 INNER JOIN ordenpagocertificado opc ON opc.IdOrdenPago = op.IdOrdenPago
                 WHERE op.idinscripcion = :idinscripcion
                 AND op.Observaciones = :marca
                 AND op.Estado <> 'ANULADO'
                 ORDER BY op.FechaGeneracion DESC"
            );
            $stmt->execute([':idinscripcion' => $idinscripcion, ':marca' => self::MARCA_ORDEN]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarPorInscripcionModelo (certificado): " . $e->getMessage());
            return [];
        }
    }

    /**
     * Foto del voucher de una orden de certificado (binario) o null.
     * @return string|null
     */
    public static function ObtenerFotoVoucherModelo($idOrdenPago)
    {
        try {
            $stmt = Conexion::Conectar()->prepare("SELECT FotoVoucher FROM ordenpagocertificado WHERE IdOrdenPago = :id");
            $stmt->execute([':id' => (int)$idOrdenPago]);
            $foto = $stmt->fetchColumn();
            return $foto !== false && $foto !== null ? $foto : null;
        } catch (PDOException $e) {
            error_log("Error en ObtenerFotoVoucherModelo (certificado): " . $e->getMessage());
            return null;
        }
    }
}
