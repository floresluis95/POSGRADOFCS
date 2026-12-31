<?php
require_once __DIR__ . '/../core/conexion.modelo.php';
require_once 'planpago.modelo.php';
require_once __DIR__ . '/voucher.modelo.php';
require_once __DIR__ . '/modulopagos_core.php'; // PagoModuloModelo::SqlCuotasDeOrden (N° de cuota)

/**
 * Modelo de Orden de Pago (Preregistro)
 * Gestiona el preregistro de estudiantes sin voucher
 */
class OrdenPagoModelos
{
    /**
     * Nombre del usuario con sesión, para guardarlo como responsable de una orden o
     * de un registro de pago. Antes se armaba con $_SESSION['Nombre'] y ['Apellido'],
     * que el login nunca define, y quedaba siempre vacío.
     * @return string|null
     */
    public static function ResponsableSesion()
    {
        $nombre = trim(($_SESSION['Nombres'] ?? '') . ' ' . ($_SESSION['ApellidoPaterno'] ?? '') . ' ' . ($_SESSION['ApellidoMaterno'] ?? ''));
        $nombre = preg_replace('/\s+/', ' ', $nombre);
        if ($nombre === '') {
            $nombre = trim($_SESSION['Usuario'] ?? '');
        }
        return $nombre !== '' ? mb_substr($nombre, 0, 200) : null;
    }

    /**
     * N° de orden libre a partir de la base (ej. ORD-0021-001-20261015161320). La base
     * lleva fecha y hora al segundo: dos órdenes del mismo estudiante y programa en el
     * mismo segundo (marcar voucher extraviado y generar la siguiente, un doble clic)
     * chocaban con el índice único NumeroOrden. Se agrega -2, -3... si ya existe.
     * @param PDO $pdo
     * @param string $base
     * @return string
     */
    public static function NumeroOrdenLibre($pdo, $base)
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM ordenpago WHERE NumeroOrden = :numero");
        $numero = $base;
        for ($i = 2; $i < 100; $i++) {
            $stmt->execute([':numero' => $numero]);
            if ((int)$stmt->fetchColumn() === 0) {
                return $numero;
            }
            $numero = $base . '-' . $i;
        }
        return $base . '-' . uniqid();
    }

    /**
     * Marcar una orden de cuota o clínica PENDIENTE como de voucher extraviado.
     * @param int $idOrdenPago
     * @param string $motivo
     * @param string|null $responsable Usuario que la marca
     * @return bool false si la orden no existe, no está pendiente o no es de cuota/clínica
     */
    public static function MarcarVoucherExtraviadoModelo($idOrdenPago, $motivo, $responsable)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "UPDATE ordenpago
                 SET Estado = 'EXTRAVIADO', MotivoExtraviado = :motivo, FechaExtraviado = NOW(),
                     ResponsableExtraviado = :responsable
                 WHERE IdOrdenPago = :id AND Estado = 'PENDIENTE'
                 AND Observaciones IN ('CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO')"
            );
            $stmt->execute([':motivo' => $motivo, ':responsable' => $responsable, ':id' => (int)$idOrdenPago]);
            return $stmt->rowCount() === 1;
        } catch (PDOException $e) {
            error_log("Error en MarcarVoucherExtraviadoModelo: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Quitar el "voucher por validar" (EXTRAVIADO) de una orden de cuota, clínica o
     * certificado sin pago registrado (solo ADM; 2026-12-17). Dos opciones:
     *   $eliminar = true:  se borra la orden (se marcó o se generó por error).
     *   $eliminar = false: vuelve a PENDIENTE (se cancela el "por validar"); no se deja si
     *                      ya hay otra orden pendiente del mismo tipo para la inscripción.
     * @return array ['status' => 'exitoso'|'error', 'mensaje' => string]
     */
    public static function QuitarPorValidarModelo($idOrdenPago, $eliminar, $responsable = null)
    {
        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT IdOrdenPago, NumeroOrden, Observaciones, MontoFinal, EstudianteID, idinscripcion
                 FROM ordenpago
                 WHERE IdOrdenPago = :id AND Estado = 'EXTRAVIADO'
                 AND Observaciones IN ('CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO')
                 FOR UPDATE"
            );
            $stmt->execute([':id' => (int)$idOrdenPago]);
            $orden = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$orden) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'La orden ya no está como voucher por validar (fue validada, anulada o eliminada)'];
            }
            $stmt = $pdo->prepare(
                "SELECT (SELECT COUNT(*) FROM pagomodulo WHERE IdOrdenPago = :id1)
                      + (SELECT COUNT(*) FROM pagoclinica WHERE IdOrdenPago = :id2)"
            );
            $stmt->execute([':id1' => (int)$idOrdenPago, ':id2' => (int)$idOrdenPago]);
            if ((int)$stmt->fetchColumn() > 0) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'La orden ya tiene un pago registrado: no se puede quitar'];
            }

            if ($eliminar) {
                $pdo->prepare("DELETE FROM ordenpagomodulo WHERE IdOrdenPago = :id")->execute([':id' => (int)$idOrdenPago]);
                $pdo->prepare("DELETE FROM ordenpago WHERE IdOrdenPago = :id AND Estado = 'EXTRAVIADO'")->execute([':id' => (int)$idOrdenPago]);
                $mensaje = 'Orden eliminada';
            } else {
                // Dos órdenes pendientes de cuota (o de clínica) a la vez confunden el cobro
                if ($orden['idinscripcion'] && in_array($orden['Observaciones'], ['CUOTA PROGRAMA', 'CLINICA'], true)) {
                    $stmt = $pdo->prepare(
                        "SELECT NumeroOrden FROM ordenpago
                         WHERE idinscripcion = :i AND Observaciones = :o AND Estado = 'PENDIENTE' AND IdOrdenPago <> :id LIMIT 1"
                    );
                    $stmt->execute([':i' => (int)$orden['idinscripcion'], ':o' => $orden['Observaciones'], ':id' => (int)$idOrdenPago]);
                    $otra = $stmt->fetchColumn();
                    if ($otra) {
                        $pdo->rollBack();
                        return ['status' => 'error', 'mensaje' => 'Ya tiene otra orden pendiente (' . $otra . '). Elimine esa o elimine esta en vez de volverla a pendiente'];
                    }
                }
                $pdo->prepare(
                    "UPDATE ordenpago SET Estado = 'PENDIENTE', MotivoExtraviado = NULL, FechaExtraviado = NULL, ResponsableExtraviado = NULL
                     WHERE IdOrdenPago = :id AND Estado = 'EXTRAVIADO'"
                )->execute([':id' => (int)$idOrdenPago]);
                $mensaje = 'La orden volvió a pendiente';
            }
            $pdo->commit();

            error_log(sprintf(
                'Orden de pago con voucher por validar %s: Id %d, N° %s, %s, Bs. %s, EstudianteID %s, por %s',
                $eliminar ? 'ELIMINADA' : 'VUELTA A PENDIENTE',
                $orden['IdOrdenPago'], $orden['NumeroOrden'], $orden['Observaciones'],
                $orden['MontoFinal'], $orden['EstudianteID'], $responsable ?: '-'
            ));
            return ['status' => 'exitoso', 'mensaje' => $mensaje];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Error en QuitarPorValidarModelo: ' . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'No se pudo quitar el voucher por validar'];
        }
    }

    /**
     * Eliminar DE VERDAD (DELETE) una orden de cuota o de clínica que todavía no se
     * validó: solo PENDIENTE (incluye las vencidas, que siguen PENDIENTE con la fecha
     * pasada) y sin ningún pago ligado. No toca EXTRAVIADO (el estudiante ya pagó) ni
     * CONFIRMADO/ANULADO. Los módulos que cubría (ordenpagomodulo) se borran con ella.
     * Solo ADM (lo controla ordenpago.ajax.php). Queda una línea en el log de PHP.
     * @param int $idOrdenPago
     * @param string|null $responsable
     * @return array ['status' => 'exitoso'|'error', 'mensaje' => string]
     */
    public static function EliminarOrdenPendienteModelo($idOrdenPago, $responsable = null)
    {
        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT IdOrdenPago, NumeroOrden, Observaciones, MontoFinal, EstudianteID
                 FROM ordenpago
                 WHERE IdOrdenPago = :id AND Estado = 'PENDIENTE'
                 AND Observaciones IN ('CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO')
                 FOR UPDATE"
            );
            $stmt->execute([':id' => (int)$idOrdenPago]);
            $orden = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$orden) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'La orden ya no está pendiente (fue validada, anulada o eliminada) o no es de cuota, clínica ni certificado'];
            }

            // Seguridad: si por algún motivo ya tiene un pago registrado, no se borra
            $stmt = $pdo->prepare(
                "SELECT (SELECT COUNT(*) FROM pagomodulo WHERE IdOrdenPago = :id1)
                      + (SELECT COUNT(*) FROM pagoclinica WHERE IdOrdenPago = :id2)"
            );
            $stmt->execute([':id1' => (int)$idOrdenPago, ':id2' => (int)$idOrdenPago]);
            if ((int)$stmt->fetchColumn() > 0) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'La orden ya tiene un pago registrado: no se puede eliminar'];
            }

            $pdo->prepare("DELETE FROM ordenpagomodulo WHERE IdOrdenPago = :id")->execute([':id' => (int)$idOrdenPago]);
            $pdo->prepare("DELETE FROM ordenpago WHERE IdOrdenPago = :id AND Estado = 'PENDIENTE'")->execute([':id' => (int)$idOrdenPago]);
            $pdo->commit();

            error_log(sprintf(
                'Orden de pago ELIMINADA: Id %d, N° %s, %s, Bs. %s, EstudianteID %s, por %s',
                $orden['IdOrdenPago'], $orden['NumeroOrden'], $orden['Observaciones'],
                $orden['MontoFinal'], $orden['EstudianteID'], $responsable ?: '-'
            ));
            return ['status' => 'exitoso', 'mensaje' => 'Orden eliminada'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en EliminarOrdenPendienteModelo: " . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'No se pudo eliminar la orden'];
        }
    }

    /**
     * Separar una orden PENDIENTE que cubre varias cuotas en una orden por cuota: Tesoro
     * entregó un voucher por cada una (2026-12-31). La orden original queda con la primera
     * cuota y conserva su número; las demás llevan el mismo con -2, -3... Todas quedan
     * PENDIENTES y cada voucher se registra como siempre. No cambia el total ni el N° de
     * las cuotas. Los módulos se reparten según el calendario del plan (o en orden).
     * @param int $idOrdenPago
     * @param array $montos Monto de cada cuota, en orden; deben sumar el total de la orden
     * @param string|null $responsable
     * @return array ['status' => 'exitoso'|'error', 'mensaje' => string]
     */
    public static function SepararOrdenCuotasModelo($idOrdenPago, array $montos, $responsable = null)
    {
        require_once __DIR__ . '/planpagos.modelo.php'; // módulos y fecha límite de cada cuota
        $error = function ($mensaje) { return ['status' => 'error', 'mensaje' => $mensaje]; };
        if (!PagoModuloModelo::TieneCuotasCubiertas()) {
            return $error('Falta ejecutar la migración 53 (ordenpago_cuotas_cubiertas.sql)');
        }
        $id = (int)$idOrdenPago;
        $pdo = Conexion::Conectar();
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT IdOrdenPago, NumeroOrden, idinscripcion, EstudianteID, MontoTotal, FechaVencimiento, CuotasCubiertas
                 FROM ordenpago
                 WHERE IdOrdenPago = :id AND Estado = 'PENDIENTE' AND Observaciones = 'CUOTA PROGRAMA'
                 FOR UPDATE"
            );
            $stmt->execute([':id' => $id]);
            $orden = $stmt->fetch(PDO::FETCH_ASSOC);
            $n = $orden ? (int)$orden['CuotasCubiertas'] : 0;
            $mensaje = null;
            if (!$orden) {
                $mensaje = 'La orden ya no está pendiente (fue validada, anulada o eliminada)';
            } elseif ($n < 2) {
                $mensaje = 'Esta orden ya es de una sola cuota';
            } elseif (count($montos) !== $n) {
                $mensaje = 'Escriba el monto de las ' . $n . ' cuotas';
            }
            if ($mensaje === null) {
                $montos = array_map(function ($m) { return is_numeric($m) ? round((float)$m, 2) : 0.0; }, array_values($montos));
                if (min($montos) <= 0) {
                    $mensaje = 'El monto de cada cuota debe ser mayor a 0';
                } elseif (abs(array_sum($montos) - (float)$orden['MontoTotal']) > 0.001) {
                    $mensaje = sprintf('Las cuotas suman Bs. %.2f y la orden es de Bs. %.2f', array_sum($montos), $orden['MontoTotal']);
                }
            }
            if ($mensaje === null) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM pagomodulo WHERE IdOrdenPago = :id");
                $stmt->execute([':id' => $id]);
                if ((int)$stmt->fetchColumn() > 0) {
                    $mensaje = 'La orden ya tiene un pago registrado: no se puede separar';
                }
            }
            if ($mensaje === null) {
                // El N° de cuota es la posición de la orden: las nuevas irían después de una posterior
                $stmt = $pdo->prepare(
                    "SELECT NumeroOrden FROM ordenpago
                     WHERE idinscripcion = :i AND Observaciones = 'CUOTA PROGRAMA' AND Estado <> 'ANULADO' AND IdOrdenPago > :id LIMIT 1"
                );
                $stmt->execute([':i' => (int)$orden['idinscripcion'], ':id' => $id]);
                if ($posterior = $stmt->fetchColumn()) {
                    $mensaje = 'Hay una orden de cuota posterior (' . $posterior . '): al separar cambiaría el N° de las cuotas';
                }
            }
            if ($mensaje !== null) {
                $pdo->rollBack();
                return $error($mensaje);
            }

            // Módulos y fecha límite de cada cuota según el plan (antes de tocar la orden)
            $primera = PagoModuloModelo::NumeroCuotaDeOrdenModelo($pdo, $id);
            $stmt = $pdo->prepare("SELECT IdModulo FROM ordenpagomodulo WHERE IdOrdenPago = :id ORDER BY IdModulo");
            $stmt->execute([':id' => $id]);
            $modulos = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $vence = [];
            $cuotaDeModulo = [];
            for ($k = 0; $k < $n; $k++) {
                $segunPlan = PlanPagosModelo::CuotaParaOrden((int)$orden['idinscripcion'], $primera + $k);
                $vence[$k] = $k > 0 && !empty($segunPlan['vence']) ? $segunPlan['vence'] : $orden['FechaVencimiento'];
                foreach (array_intersect($modulos, $segunPlan['modulos'] ?? []) as $m) {
                    if (!isset($cuotaDeModulo[$m])) $cuotaDeModulo[$m] = $k;
                }
            }
            if (!$cuotaDeModulo) {
                foreach ($modulos as $j => $m) $cuotaDeModulo[$m] = intdiv($j * $n, count($modulos));
            }

            $pdo->prepare("UPDATE ordenpago SET MontoTotal = :m, CuotasCubiertas = 1 WHERE IdOrdenPago = :id")
                ->execute([':m' => $montos[0], ':id' => $id]);
            $insertar = $pdo->prepare(
                "INSERT INTO ordenpago
                    (EstudianteID, idinscripcion, ProgramaID, ProgramaCuentaID, MontoTotal, FechaVencimiento,
                     ResponsableGeneracion, Firma, NombreFactura, NitCiFactura, NumeroOrden, FechaGeneracion,
                     Observaciones, Estado, CuotasCubiertas)
                 SELECT EstudianteID, idinscripcion, ProgramaID, ProgramaCuentaID, :m, :v,
                     ResponsableGeneracion, Firma, NombreFactura, NitCiFactura, :numero, FechaGeneracion,
                     Observaciones, 'PENDIENTE', 1
                 FROM ordenpago WHERE IdOrdenPago = :id"
            );
            $mover = $pdo->prepare("UPDATE ordenpagomodulo SET IdOrdenPago = :nueva WHERE IdOrdenPago = :id AND IdModulo = :m");
            for ($k = 1; $k < $n; $k++) {
                $insertar->execute([
                    ':m' => $montos[$k], ':v' => $vence[$k] ?: null,
                    ':numero' => self::NumeroOrdenLibre($pdo, $orden['NumeroOrden']), ':id' => $id
                ]);
                $nueva = (int)$pdo->lastInsertId();
                foreach (array_keys($cuotaDeModulo, $k, true) as $m) {
                    $mover->execute([':nueva' => $nueva, ':id' => $id, ':m' => $m]);
                }
            }
            $pdo->commit();

            error_log(sprintf(
                'Orden de pago SEPARADA en %d cuotas: Id %d, N° %s, Bs. %s, EstudianteID %s, por %s',
                $n, $id, $orden['NumeroOrden'], $orden['MontoTotal'], $orden['EstudianteID'], $responsable ?: '-'
            ));
            return ['status' => 'exitoso', 'mensaje' => 'Orden separada en ' . $n . ' cuotas'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en SepararOrdenCuotasModelo: " . $e->getMessage());
            return $error('No se pudo separar la orden');
        }
    }

    /**
     * FechaGeneracion de una orden nueva (matrícula o cuota) a partir de la fecha del
     * formulario (Y-m-d). Por defecto es hoy; con la casilla "Modificar fecha" se puede
     * poner otra, pero nunca una fecha futura. Se le añade la hora actual para que las
     * órdenes del mismo día sigan ordenándose por hora de registro.
     * @param string|null $fecha
     * @return string|false 'Y-m-d H:i:s', o false si la fecha no es válida o es futura
     */
    public static function FechaGeneracionDesdeFormulario($fecha)
    {
        $fecha = trim((string)$fecha);
        if ($fecha === '') {
            return date('Y-m-d H:i:s');
        }
        $d = DateTime::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha || $fecha > date('Y-m-d')) {
            return false;
        }
        return $fecha . ' ' . date('H:i:s');
    }

    /**
     * Validar el voucher de la matrícula ya cancelada e inscribir formalmente al estudiante.
     * Este es el único punto donde se escribe en `estudianteprograma`: recién aquí la
     * inscripción pasa a ser real. La orden de pago pasa a Estado = 'CONFIRMADO'.
     *
     * Opcionalmente, en la misma transacción, registra el plan de pago del PROGRAMA
     * (Regular/Descuento/Grupal) definido antes de validar el voucher.
     *
     * @param int $idOrdenPago
     * @param string $numeroVoucher
     * @param string|null $fechaInscripcion
     * @param string|null $fotoVoucher Contenido binario de la imagen del voucher (opcional)
     * @param array|null $planPago Datos del plan de pago del programa (opcional, ver PagoProgramaModelos)
     * @return array
     *
     * Si se cobra o no la matrícula lo define el Pre-Registro: una orden de matrícula en
     * Bs. 0 (exonerada) se valida sin voucher; cualquier otra exige N° y foto del voucher.
     */
    // Voucher de matrícula que se registra después (Inscripción > "Registrar el voucher después")
    const VOUCHER_POR_VALIDAR = 'POR VALIDAR';
    const MOTIVO_MATRICULA_POR_VALIDAR = 'Inscrito sin voucher de matrícula: se registra después en Inscripción';

    /**
     * $matriculaDespues = true: el estudiante queda inscrito (con su plan, para generar
     * las órdenes de cuota) aunque no trajo el voucher de matrícula. La matrícula queda
     * sin pagar (montoPagado 0, voucher "POR VALIDAR") y su orden en EXTRAVIADO ("Voucher
     * por validar"); el voucher se registra luego con RegistrarVoucherMatriculaPendienteModelo.
     */
    public static function ValidarVoucherMatriculaModelo($idOrdenPago, $numeroVoucher, $fechaInscripcion = null, $fotoVoucher = null, $planPago = null, $matriculaDespues = false)
    {
        try {
            $pdo = Conexion::Conectar();
            $pdo->beginTransaction();

            // Traer la orden de pago (debe seguir PENDIENTE)
            $stmt = $pdo->prepare(
                "SELECT * FROM ordenpago WHERE IdOrdenPago = :idOrdenPago AND Estado = 'PENDIENTE' FOR UPDATE"
            );
            $stmt->bindParam(":idOrdenPago", $idOrdenPago, PDO::PARAM_INT);
            $stmt->execute();
            $orden = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$orden) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'La orden de pago no existe o ya no está pendiente'];
            }

            // Una orden de clínica nunca se valida como matrícula: su pago va aparte (pagoclinica)
            if ($orden['Observaciones'] === 'CLINICA') {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'Esta es una orden de clínica; su pago se registra en la pestaña Clínicas'];
            }
            // Ni una de certificado (su pago se registra en la pestaña Certificados)
            if ($orden['Observaciones'] === 'CERTIFICADO') {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'Esta es una orden de certificado; su pago se registra en la pestaña Certificados'];
            }

            // Un estudiante no puede quedar inscrito dos veces (activo) en el mismo programa
            $stmtDup = $pdo->prepare(
                "SELECT idInscripcion FROM estudianteprograma
                 WHERE EstudianteID = :estudianteID AND ProgramaID = :programaID
                 AND Estado IN ('ACTIVO', 'CONFIRMADO')"
            );
            $stmtDup->bindParam(":estudianteID", $orden['EstudianteID'], PDO::PARAM_INT);
            $stmtDup->bindParam(":programaID", $orden['ProgramaID'], PDO::PARAM_INT);
            $stmtDup->execute();

            if ($stmtDup->fetch()) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'El estudiante ya está inscrito en este programa'];
            }

            // Matrícula exonerada en Pre-Registro (orden de matrícula en Bs. 0): no hay voucher
            $matriculaExonerada = self::MatriculaExoneradaEnOrden($orden);

            if ($matriculaDespues) {
                if ($matriculaExonerada) {
                    $matriculaDespues = false; // no hay voucher que esperar
                } elseif ((int)$orden['PagoCompleto'] === 1) {
                    $pdo->rollBack();
                    return ['status' => 'error', 'mensaje' => 'Al contado el voucher paga todo el programa: no se puede dejar para después'];
                }
            }

            if ($matriculaExonerada) {
                $numeroVoucher = 'SIN MATRÍCULA';
                $fotoVoucher = null;
            } elseif ($matriculaDespues) {
                $numeroVoucher = self::VOUCHER_POR_VALIDAR;
                $fotoVoucher = null;
            } else {
                if (trim((string)$numeroVoucher) === '' || mb_strtoupper(trim((string)$numeroVoucher), 'UTF-8') === 'SIN MATRÍCULA') {
                    $pdo->rollBack();
                    return ['status' => 'error', 'mensaje' => 'El N° de voucher es requerido'];
                }
                if (!VoucherModelo::FormatoVoucherValido($numeroVoucher)) {
                    $pdo->rollBack();
                    return ['status' => 'error', 'mensaje' => VoucherModelo::MENSAJE_FORMATO_VOUCHER];
                }
                if (empty($fotoVoucher)) {
                    $pdo->rollBack();
                    return ['status' => 'error', 'mensaje' => 'La foto del voucher es obligatoria'];
                }
                // El N° de voucher es único: no puede estar ya en otra matrícula, cuota o clínica
                $usadoEn = VoucherModelo::VoucherYaUsadoModelo($numeroVoucher, $pdo);
                if ($usadoEn !== null) {
                    $pdo->rollBack();
                    return ['status' => 'error', 'mensaje' => VoucherModelo::MensajeVoucherRepetido($numeroVoucher, $usadoEn)];
                }
            }

            // Inscripción formal: única escritura en estudianteprograma
            $fechaInscripcionFinal = !empty($fechaInscripcion) ? $fechaInscripcion : date('Y-m-d');

            $costomatriculaFinal = $orden['CostoMatricula'];
            // Voucher para después: la matrícula se debe (costomatricula) pero no está pagada
            $montoPagadoFinal = $matriculaDespues ? 0 : $orden['MontoFinal'];

            // Al Contado (programa completo): el voucher es el pago del programa y se guarda como
            // su única cuota, ya pagada (más abajo). Sin matrícula, la inscripción queda "SIN
            // MATRÍCULA"; con matrícula, el mismo voucher paga también la matrícula (la parte
            // de la orden guardada en CostoMatricula) y la cuota es el resto.
            $programaCompleto = (int)$orden['PagoCompleto'] === 1;
            $voucherPrograma = null;
            $fotoPrograma = null;
            $montoCuotaPrograma = floatval($orden['MontoFinal']);
            if ($programaCompleto) {
                $voucherPrograma = $numeroVoucher;
                $fotoPrograma = $fotoVoucher;
                $matriculaEnOrden = round(floatval($orden['CostoMatricula']), 2);
                if ($matriculaEnOrden > 0) {
                    $stmtCostoMat = $pdo->prepare("SELECT CostoMatricula FROM programa WHERE ProgramaID = :p");
                    $stmtCostoMat->execute([':p' => $orden['ProgramaID']]);
                    $costoMatriculaLista = floatval($stmtCostoMat->fetchColumn());
                    $costomatriculaFinal = $matriculaEnOrden;
                    $montoPagadoFinal = $matriculaEnOrden;
                    $orden['MontoDescuento'] = max(0, round($costoMatriculaLista - $matriculaEnOrden, 2));
                    $montoCuotaPrograma = round(floatval($orden['MontoFinal']) - $matriculaEnOrden, 2);
                } else {
                    $numeroVoucher = 'SIN MATRÍCULA';
                    $fotoVoucher = null;
                    $costomatriculaFinal = 0;
                    $montoPagadoFinal = 0;
                    $orden['MontoDescuento'] = 0; // el de la orden es descuento del programa, no de matrícula
                }
            }

            $stmtInsert = $pdo->prepare(
                "INSERT INTO estudianteprograma
                (EstudianteID, ProgramaID, costomatricula, montoPagado, pagoCompleto,
                 porcentajeDescuento, montoDescuento, nvauchermatricula, FechaInscripcion, foto, Estado)
                VALUES
                (:estudianteID, :programaID, :costomatricula, :montoPagado, :pagoCompleto,
                 :porcentajeDescuento, :montoDescuento, :nvauchermatricula, :fechaInscripcion, :foto, 'ACTIVO')"
            );
            $stmtInsert->bindParam(":estudianteID", $orden['EstudianteID'], PDO::PARAM_INT);
            $stmtInsert->bindParam(":programaID", $orden['ProgramaID'], PDO::PARAM_INT);
            $stmtInsert->bindParam(":costomatricula", $costomatriculaFinal);
            $stmtInsert->bindParam(":montoPagado", $montoPagadoFinal);
            $stmtInsert->bindParam(":pagoCompleto", $orden['PagoCompleto'], PDO::PARAM_INT);
            $stmtInsert->bindParam(":porcentajeDescuento", $orden['PorcentajeDescuento']);
            $stmtInsert->bindParam(":montoDescuento", $orden['MontoDescuento']);
            $stmtInsert->bindParam(":nvauchermatricula", $numeroVoucher, PDO::PARAM_STR);
            $stmtInsert->bindParam(":fechaInscripcion", $fechaInscripcionFinal, PDO::PARAM_STR);
            $stmtInsert->bindParam(":foto", $fotoVoucher, PDO::PARAM_LOB);

            if (!$stmtInsert->execute()) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'No se pudo inscribir al estudiante'];
            }

            $idInscripcion = $pdo->lastInsertId();

            // Confirmar la orden de pago y enlazarla con la inscripción recién creada
            if ($matriculaDespues) {
                // Inscrito, pero la orden de matrícula sigue sin cobrar: "Voucher por validar"
                $pdo->prepare(
                    "UPDATE ordenpago
                     SET Estado = 'EXTRAVIADO', idInscripcion = :idInscripcion, MotivoExtraviado = :motivo,
                         FechaExtraviado = NOW(), ResponsableExtraviado = :responsable
                     WHERE IdOrdenPago = :idOrdenPago"
                )->execute([
                    ':idInscripcion' => $idInscripcion, ':motivo' => self::MOTIVO_MATRICULA_POR_VALIDAR,
                    ':responsable' => self::ResponsableSesion(), ':idOrdenPago' => $idOrdenPago,
                ]);
            } else {
                $stmtUpdate = $pdo->prepare(
                    "UPDATE ordenpago
                     SET Estado = 'CONFIRMADO', FechaConfirmacion = NOW(), idInscripcion = :idInscripcion
                     WHERE IdOrdenPago = :idOrdenPago"
                );
                $stmtUpdate->bindParam(":idInscripcion", $idInscripcion, PDO::PARAM_INT);
                $stmtUpdate->bindParam(":idOrdenPago", $idOrdenPago, PDO::PARAM_INT);
                $stmtUpdate->execute();
            }

            // El plan de pago del programa (Regular/Contado/Grupal) y su % de descuento se
            // definen en Pre-Registro y quedan DEFINITIVOS en este mismo momento,
            // automáticamente, sin volver a pedirlos aquí. Un llamador puede seguir pasando
            // $planPago explícito (por compatibilidad); si no lo pasa, se deriva de la orden.
            if ($planPago === null && !empty($orden['PlanPropuestoTipo'])) {
                $stmtCostoPrograma = $pdo->prepare("SELECT Costo FROM programa WHERE ProgramaID = :programaID");
                $stmtCostoPrograma->bindParam(":programaID", $orden['ProgramaID'], PDO::PARAM_INT);
                $stmtCostoPrograma->execute();
                $filaPrograma = $stmtCostoPrograma->fetch(PDO::FETCH_ASSOC);

                // El enum de pagoprograma.TipoPlan usa 'DESCUENTO' para lo que en el resto
                // del sistema se llama "Plan al Contado" (PlanPropuestoTipo usa 'CONTADO').
                $tipoPlanFinal = $orden['PlanPropuestoTipo'] === 'CONTADO' ? 'DESCUENTO' : $orden['PlanPropuestoTipo'];

                $planPago = [
                    'idInscripcion' => $idInscripcion,
                    'EstudianteID' => $orden['EstudianteID'],
                    'ProgramaID' => $orden['ProgramaID'],
                    'CostoTotalPrograma' => $filaPrograma ? floatval($filaPrograma['Costo']) : 0,
                    'TipoPlan' => $tipoPlanFinal,
                    'NumeroCuotas' => $orden['PlanPropuestoNumeroCuotas'] ?? null,
                    'MontoCuota' => $orden['PlanPropuestoMontoCuota'] ?? null,
                    // Total escrito a mano en Pre-Registro (null = se calcula con el %)
                    'MontoTotalPagar' => $orden['PlanPropuestoMontoPrograma'] ?? null,
                    'PorcentajeDescuento' => $orden['PlanPropuestoPorcentaje'] ?? 0,
                    'CodigoGrupo' => $orden['PlanPropuestoCodigoGrupo'] ?? null
                ];
            }

            // Plan Grupal: CantidadInscritosGrupo = integrantes ya matriculados (con éste)
            if (!empty($planPago['CodigoGrupo'])) {
                $stmtCantidad = $pdo->prepare(
                    "SELECT COUNT(*) FROM pagoprograma WHERE CodigoGrupo = :codigo AND ProgramaID = :programaID AND Estado != 'ANULADO'"
                );
                $stmtCantidad->bindParam(":codigo", $planPago['CodigoGrupo'], PDO::PARAM_STR);
                $stmtCantidad->bindValue(":programaID", (int)$orden['ProgramaID'], PDO::PARAM_INT);
                $stmtCantidad->execute();
                $planPago['CantidadInscritosGrupo'] = (int)$stmtCantidad->fetchColumn() + 1;
            }

            if (!empty($planPago) && !empty($planPago['TipoPlan'])) {
                $planPago['idInscripcion'] = $idInscripcion;
                $planPago['EstudianteID'] = $orden['EstudianteID'];
                $planPago['ProgramaID'] = $orden['ProgramaID'];

                $resultadoPlan = PagoProgramaModelos::InsertarPlanEnTransaccion($pdo, $planPago);
                if ($resultadoPlan['status'] !== 'exitoso') {
                    $pdo->rollBack();
                    return $resultadoPlan;
                }

                // Monto de cada cuota definido en Pre-Registro ("Definir cada cuota")
                if (!empty($orden['PlanPropuestoMontos']) && self::TieneMontosCuotasPreregistro($pdo)) {
                    self::GuardarMontosCuotasPreregistro($pdo, $orden, $idInscripcion);
                }

                // Los demás integrantes del grupo quedan con la misma cantidad
                if (!empty($planPago['CodigoGrupo'])) {
                    $stmtGrupo = $pdo->prepare(
                        "UPDATE pagoprograma SET CantidadInscritosGrupo = :cantidad
                         WHERE CodigoGrupo = :codigo AND ProgramaID = :programaID AND Estado != 'ANULADO'"
                    );
                    $stmtGrupo->bindParam(":cantidad", $planPago['CantidadInscritosGrupo'], PDO::PARAM_INT);
                    $stmtGrupo->bindValue(":programaID", (int)$orden['ProgramaID'], PDO::PARAM_INT);
                    $stmtGrupo->bindParam(":codigo", $planPago['CodigoGrupo'], PDO::PARAM_STR);
                    $stmtGrupo->execute();
                }
            }

            // Programa completo: el voucher queda como la cuota 1 PAGADA (saldo del programa en
            // 0) y la orden cubre todos los módulos (solo control, como las órdenes de cuota)
            if ($programaCompleto) {
                $stmtCuota = $pdo->prepare(
                    "INSERT INTO pagomodulo
                     (idinscripcion, IdOrdenPago, NumeroCuota, montocuota, fechapago, nvaucher, fmodulo, Estado)
                     VALUES (:idinscripcion, :idOrdenPago, 1, :monto, :fechapago, :nvaucher, :fmodulo, 'PAGADO')"
                );
                $stmtCuota->bindValue(":idinscripcion", $idInscripcion, PDO::PARAM_INT);
                $stmtCuota->bindValue(":idOrdenPago", $idOrdenPago, PDO::PARAM_INT);
                $stmtCuota->bindValue(":monto", $montoCuotaPrograma);
                $stmtCuota->bindValue(":fechapago", $fechaInscripcionFinal, PDO::PARAM_STR);
                $stmtCuota->bindValue(":nvaucher", $voucherPrograma, PDO::PARAM_STR);
                $stmtCuota->bindValue(":fmodulo", $fotoPrograma, PDO::PARAM_LOB);
                $stmtCuota->execute();

                $stmtModulos = $pdo->prepare(
                    "INSERT IGNORE INTO ordenpagomodulo (IdOrdenPago, IdModulo)
                     SELECT :idOrdenPago, Idmodulo FROM modulos WHERE ProgramaId = :programaID"
                );
                $stmtModulos->execute([':idOrdenPago' => $idOrdenPago, ':programaID' => $orden['ProgramaID']]);
            }

            $pdo->commit();

            return [
                'status' => 'exitoso',
                'matriculaPorValidar' => $matriculaDespues,
                'mensaje' => $matriculaDespues
                    ? 'El estudiante quedó inscrito. El voucher de matrícula queda por validar.'
                    : 'Voucher validado. El estudiante quedó inscrito formalmente.',
                'idInscripcion' => $idInscripcion,
                'estudianteID' => $orden['EstudianteID'],
                'programaID' => $orden['ProgramaID']
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en ValidarVoucherMatriculaModelo: " . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'Error en el servidor: ' . $e->getMessage()];
        }
    }

    /**
     * Registra el voucher de matrícula de un estudiante que se inscribió sin él
     * ("Registrar el voucher después"): la matrícula queda pagada con el monto de su orden
     * y la orden pasa de EXTRAVIADO ("Voucher por validar") a CONFIRMADO.
     * @return array ['status' => 'exitoso'|'error', 'mensaje']
     */
    public static function RegistrarVoucherMatriculaPendienteModelo($idOrdenPago, $numeroVoucher, $fotoVoucher)
    {
        try {
            $pdo = Conexion::Conectar();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                "SELECT * FROM ordenpago
                 WHERE IdOrdenPago = :id AND Estado = 'EXTRAVIADO' AND idInscripcion IS NOT NULL
                 AND COALESCE(Observaciones, '') NOT IN ('CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO')
                 FOR UPDATE"
            );
            $stmt->execute([':id' => (int)$idOrdenPago]);
            $orden = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$orden) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'Esta matrícula ya no tiene el voucher por validar (ya se registró o se eliminó la inscripción)'];
            }
            $idInscripcion = (int)($orden['idinscripcion'] ?? $orden['idInscripcion'] ?? 0); // la columna es idinscripcion
            $numeroVoucher = trim((string)$numeroVoucher);
            if ($numeroVoucher === '') {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'El N° de voucher es requerido'];
            }
            if (!VoucherModelo::FormatoVoucherValido($numeroVoucher)) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => VoucherModelo::MENSAJE_FORMATO_VOUCHER];
            }
            if (empty($fotoVoucher)) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'La foto del voucher es obligatoria'];
            }
            $usadoEn = VoucherModelo::VoucherYaUsadoModelo($numeroVoucher, $pdo);
            if ($usadoEn !== null) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => VoucherModelo::MensajeVoucherRepetido($numeroVoucher, $usadoEn)];
            }

            $stmtIns = $pdo->prepare(
                "UPDATE estudianteprograma
                 SET nvauchermatricula = :voucher, foto = :foto, montoPagado = :monto
                 WHERE idInscripcion = :id AND nvauchermatricula = :porValidar"
            );
            $stmtIns->bindValue(':voucher', $numeroVoucher, PDO::PARAM_STR);
            $stmtIns->bindValue(':foto', $fotoVoucher, PDO::PARAM_LOB);
            $stmtIns->bindValue(':monto', round((float)$orden['MontoFinal'], 2));
            $stmtIns->bindValue(':id', (int)$idInscripcion, PDO::PARAM_INT);
            $stmtIns->bindValue(':porValidar', self::VOUCHER_POR_VALIDAR, PDO::PARAM_STR);
            $stmtIns->execute();
            if ($stmtIns->rowCount() !== 1) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'La inscripción ya no tiene la matrícula por validar'];
            }
            $pdo->prepare("UPDATE ordenpago SET Estado = 'CONFIRMADO', FechaConfirmacion = NOW() WHERE IdOrdenPago = :id")
                ->execute([':id' => (int)$idOrdenPago]);
            $pdo->commit();
            return ['status' => 'exitoso', 'mensaje' => 'Voucher de matrícula registrado.', 'idInscripcion' => $idInscripcion];
        } catch (PDOException $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            error_log("Error en RegistrarVoucherMatriculaPendienteModelo: " . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'Error en el servidor: ' . $e->getMessage()];
        }
    }

    /**
     * ¿Se puede guardar el monto de cada cuota desde Pre-Registro? Necesita la columna
     * ordenpago.PlanPropuestoMontos (migración 55) y la tabla planpagomonto (migración 54).
     */
    public static function TieneMontosCuotasPreregistro($pdo = null)
    {
        static $tiene = null;
        if ($tiene === null) {
            try {
                $pdo = $pdo ?: Conexion::Conectar();
                $tiene = (bool)$pdo->query("SHOW COLUMNS FROM ordenpago LIKE 'PlanPropuestoMontos'")->fetch()
                    && (bool)$pdo->query("SHOW TABLES LIKE 'planpagomonto'")->fetch();
            } catch (Exception $e) {
                $tiene = false;
            }
        }
        return $tiene;
    }

    /**
     * Montos de cada cuota pactados en Pre-Registro: [N° cuota => monto] (sin la última,
     * que lleva lo que falta). Se guardan en planpagomonto solo los distintos a la cuota
     * del plan, y solo si todavía dejan algo para la última (si el total cambió, no valen).
     */
    private static function GuardarMontosCuotasPreregistro($pdo, $orden, $idInscripcion)
    {
        $lista = json_decode((string)($orden['PlanPropuestoMontos'] ?? ''), true);
        if (!is_array($lista) || !$lista) return;
        $stmtPlan = $pdo->prepare(
            "SELECT NumeroCuotas, MontoCuota, MontoTotalPagar FROM pagoprograma
             WHERE idInscripcion = :id AND Estado != 'ANULADO' ORDER BY IdPagoPrograma DESC LIMIT 1"
        );
        $stmtPlan->execute([':id' => (int)$idInscripcion]);
        $plan = $stmtPlan->fetch(PDO::FETCH_ASSOC);
        if (!$plan || (int)$plan['NumeroCuotas'] !== count($lista) + 1) return;
        $montos = array_map(function ($m) { return round((float)$m, 2); }, array_values($lista));
        if (round((float)$plan['MontoTotalPagar'] - array_sum($montos), 2) <= 0) return;
        $quien = self::ResponsableSesion();
        $ins = $pdo->prepare("INSERT INTO planpagomonto (idInscripcion, NumeroCuota, Monto, RegistradoPor) VALUES (:id, :n, :m, :quien)");
        foreach ($montos as $i => $m) {
            if ($m <= 0 || abs($m - (float)$plan['MontoCuota']) < 0.005) continue;
            $ins->execute([':id' => (int)$idInscripcion, ':n' => $i + 1, ':m' => $m, ':quien' => $quien]);
        }
    }

    /**
     * La matrícula se exoneró en Pre-Registro ("Cobrar matrícula" sin marcar): orden de
     * matrícula (no de programa completo) por Bs. 0.
     * @param array $orden Fila de ordenpago
     * @return bool
     */
    public static function MatriculaExoneradaEnOrden($orden)
    {
        return (int)$orden['PagoCompleto'] !== 1 && floatval($orden['MontoFinal']) <= 0;
    }

    /**
     * Actualizar los datos de facturación (nombre, NIT/CI, firma) de una orden de pago
     * ya generada, antes de imprimir la boleta. El "responsable" (usuario que generó la
     * orden en el sistema) no se toca aquí: se captura una sola vez, de la sesión, al
     * crear la orden, y queda fijo para fines de auditoría.
     * @param array $datos
     * @return bool
     */
    public static function ActualizarFacturacionOrdenModelo($datos)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "UPDATE ordenpago
                 SET NombreFactura = :nombreFactura,
                     NitCiFactura = :nitCiFactura,
                     Firma = :firma
                 WHERE IdOrdenPago = :idOrdenPago"
            );
            $stmt->bindParam(":nombreFactura", $datos['nombreFactura'], PDO::PARAM_STR);
            $stmt->bindParam(":nitCiFactura", $datos['nitCiFactura'], PDO::PARAM_STR);
            $stmt->bindParam(":firma", $datos['firma'], PDO::PARAM_STR);
            $stmt->bindParam(":idOrdenPago", $datos['idOrdenPago'], PDO::PARAM_INT);
            return $stmt->execute();
        } catch (PDOException $e) {
            error_log("Error en ActualizarFacturacionOrdenModelo: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Valida el monto de un pre-registro (al crearlo y al editarlo).
     * - Programa completo: debe ser mayor a 0.
     * - Solo matrícula: debe ser la matrícula con el descuento del plan, o Bs. 0 si está
     *   exonerada. Excepción: si el estudiante egresó de una universidad PRIVADA, EXTRANJERA
     *   o DE CONVENIO, el monto es editable (la coordinación puede cobrar más), así que solo
     *   se exige que no sea MENOR al esperado.
     * @return string|null Mensaje de error, o null si el monto es válido
     */
    private static function ValidarMontoPreregistro($pdo, $estudianteID, $costoMatriculaPrograma, $pagoCompleto, $montoPagado, $porcentajeDescuento, $matriculaExonerada)
    {
        if ($pagoCompleto) {
            return $montoPagado > 0 ? null : 'El monto del programa completo debe ser mayor a 0';
        }

        $montoEsperado = $matriculaExonerada ? 0 : round($costoMatriculaPrograma * (1 - $porcentajeDescuento / 100), 2);

        $stmtTipoUniv = $pdo->prepare(
            "SELECT u.TipoUniversidad FROM estudiante e
             LEFT JOIN universidad u ON e.IdUniversidad = u.IdUniversidad
             WHERE e.EstudianteID = :estudianteID"
        );
        $stmtTipoUniv->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
        $stmtTipoUniv->execute();
        $tipoUniversidad = $stmtTipoUniv->fetchColumn();

        $matriculaEditable = in_array($tipoUniversidad, ['PRIVADA', 'EXTRANJERA', 'CONVENIO'], true);

        $cumpleMonto = $matriculaEditable
            ? ($montoPagado - $montoEsperado) >= -0.01
            : abs($montoPagado - $montoEsperado) <= 0.01;

        if ($cumpleMonto) {
            return null;
        }

        return sprintf(
            $matriculaEditable
                ? 'El monto de matrícula no puede ser menor a Bs. %.2f (matrícula Bs. %.2f con %.2f%% de descuento). Monto ingresado: Bs. %.2f'
                : 'El monto de matrícula debe ser Bs. %.2f (matrícula Bs. %.2f con %.2f%% de descuento). Monto ingresado: Bs. %.2f',
            $montoEsperado,
            $costoMatriculaPrograma,
            $porcentajeDescuento,
            $montoPagado
        );
    }

    /**
     * Plan Grupal: ¿hay órdenes vigentes (no anuladas ni vencidas) del programa con este código de grupo?
     * @return bool
     */
    private static function GrupoExisteEnPrograma($pdo, $codigoGrupo, $programaID)
    {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM ordenpago
             WHERE PlanPropuestoCodigoGrupo = :codigo AND ProgramaID = :programaID
             AND Estado IN ('PENDIENTE', 'CONFIRMADO') LIMIT 1"
        );
        $stmt->bindParam(":codigo", $codigoGrupo, PDO::PARAM_STR);
        $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
        $stmt->execute();
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Nombre corto del programa para el código de grupo: su Sigla o, si no tiene, las
     * iniciales del nombre sin "DE", "EN", "Y"... (MAESTRÍA EN ORTODONCIA → MO)
     */
    public static function NombreCortoPrograma(array $programa)
    {
        $sigla = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($programa['Sigla'] ?? '')));
        if ($sigla !== '') return substr($sigla, 0, 20);
        $nombre = strtr(mb_strtoupper((string)($programa['NombrePrograma'] ?? ''), 'UTF-8'),
            ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ü' => 'U']);
        $iniciales = '';
        foreach (preg_split('/[^A-Z0-9]+/', $nombre, -1, PREG_SPLIT_NO_EMPTY) as $p) {
            if (!in_array($p, ['DE', 'DEL', 'EN', 'Y', 'LA', 'LAS', 'LOS', 'EL', 'E', 'CON', 'PARA'], true)) $iniciales .= $p[0];
        }
        return $iniciales !== '' ? substr($iniciales, 0, 20) : 'PROG';
    }

    /**
     * Plan Grupal: código para un grupo nuevo del programa: GR-1-<NOMBRE CORTO>, GR-2-...
     * El número sigue a los grupos que el programa ya tuvo (también anulados, para no
     * repetir). Si otro programa (p. ej. otra versión con la misma sigla) ya usa ese
     * código, se le agrega el número del programa para que sea único.
     * @return string
     */
    public static function SiguienteCodigoGrupo($pdo, $programaID, ?array $programa = null)
    {
        if ($programa === null) {
            $stmtP = $pdo->prepare("SELECT Sigla, NombrePrograma FROM programa WHERE ProgramaID = :id");
            $stmtP->bindValue(":id", (int)$programaID, PDO::PARAM_INT);
            $stmtP->execute();
            $programa = $stmtP->fetch(PDO::FETCH_ASSOC) ?: [];
        }
        $corto = self::NombreCortoPrograma($programa);
        $stmt = $pdo->prepare(
            "SELECT DISTINCT PlanPropuestoCodigoGrupo FROM ordenpago
             WHERE ProgramaID = :programaID AND PlanPropuestoCodigoGrupo IS NOT NULL"
        );
        $stmt->bindValue(":programaID", (int)$programaID, PDO::PARAM_INT);
        $stmt->execute();
        $usados = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $n = count($usados) + 1;
        $enUso = $pdo->prepare("SELECT 1 FROM ordenpago WHERE PlanPropuestoCodigoGrupo = :codigo LIMIT 1");
        while (true) {
            $codigo = 'GR-' . $n . '-' . $corto;
            if (in_array($codigo, $usados, true)) { $n++; continue; }
            $enUso->execute([':codigo' => $codigo]);
            if (!$enUso->fetchColumn()) return $codigo;
            $codigo = substr('GR-' . $n . '-' . $corto, 0, 24) . '-P' . (int)$programaID;
            $enUso->execute([':codigo' => $codigo]);
            if (!$enUso->fetchColumn()) return $codigo;
            $n++;
        }
    }

    /**
     * Plan de pago del Pre-Registro: revisa los montos escritos en el Paso 3 y hace las
     * cuentas. Es la ÚNICA fuente de los montos que se guardan (la pantalla hace las
     * mismas cuentas solo para mostrarlas).
     *  - A cuotas (REGULAR) y Grupal: la orden cobra la matrícula; el total del programa
     *    (por defecto su costo en Programas, editable) se paga en N cuotas (por defecto
     *    las de Plan de pagos, editable); la cuota se calcula (CuotaRedondeada; la última
     *    ajusta). Cambiar N no cambia el total.
     *  - Al contado: una sola orden por matrícula + colegiatura (la base) con el % de
     *    descuento sobre la base. La matrícula cobrada lleva el mismo %; el resto es el
     *    programa, que queda como 1 cuota pagada al validar el voucher.
     * @param array $programa CostoMatricula, Costo
     * @param array $d PlanPropuestoTipo, MontoMatricula, MontoColegiatura (total del
     *                 programa), NumeroCuotas (vacío = Plan de pagos), PorcentajeContado
     * @return array ['ok' => false, 'mensaje'] o ['ok' => true, montos de la orden y del plan]
     */
    public static function CalcularPlanPreregistro(array $programa, array $d)
    {
        $no = function ($m) { return ['ok' => false, 'mensaje' => $m]; };
        $bs = function ($m) { return 'Bs. ' . number_format($m, 2, ',', '.'); };
        // Número escrito: null si está vacío o no es número
        $num = function ($k) use ($d) {
            $v = isset($d[$k]) ? trim((string)$d[$k]) : '';
            return ($v === '' || !is_numeric($v)) ? null : round((float)$v, 2);
        };
        $tipo = in_array($d['PlanPropuestoTipo'] ?? '', ['REGULAR', 'CONTADO', 'GRUPAL'], true) ? $d['PlanPropuestoTipo'] : '';
        if ($tipo === '') return $no('Elija el plan de pago: A cuotas, Al contado o Grupal');

        $costoMatricula = round((float)$programa['CostoMatricula'], 2);
        $costoPrograma = round((float)$programa['Costo'], 2);
        // % equivalente del total del programa frente a su costo (negativo = aumento)
        $porcentajePrograma = function ($total) use ($costoPrograma) {
            return $costoPrograma > 0 ? max(-100, min(100, round(($costoPrograma - $total) * 100 / $costoPrograma, 2))) : 0;
        };

        $matricula = $num('MontoMatricula');
        if ($matricula === null) return $no('Escriba el monto de la matrícula (0 si no se cobra)');
        if ($matricula < 0) return $no('La matrícula no puede ser negativa');
        if ($costoMatricula > 0 && $matricula - $costoMatricula * 2 > 0.005) {
            return $no('La matrícula (' . $bs($matricula) . ') no puede pasar del doble de su costo (' . $bs($costoMatricula * 2) . ')');
        }

        // Total del programa (colegiatura): en los tres planes; por defecto su costo
        $colegiatura = $num('MontoColegiatura');
        if ($colegiatura === null || $colegiatura <= 0) return $no('Escriba el total del programa, mayor a 0');
        if ($costoPrograma > 0 && $colegiatura - $costoPrograma * 2 > 0.005) {
            return $no('El total del programa (' . $bs($colegiatura) . ') no puede pasar del doble de su costo (' . $bs($costoPrograma * 2) . ')');
        }

        if ($tipo === 'CONTADO') {
            $p = $num('PorcentajeContado');
            if ($p === null) $p = 0;
            if ($p < 0 || $p > 100) return $no('El descuento al contado debe estar entre 0 y 100 %');
            $base = round($matricula + $colegiatura, 2);
            $descuento = round($base * $p / 100, 2);
            $total = round($base - $descuento, 2);
            if ($total <= 0) return $no('El total a pagar al contado debe ser mayor a 0');
            $matriculaCobrada = round($matricula * (1 - $p / 100), 2);
            $programaPagar = round($total - $matriculaCobrada, 2);
            return [
                'ok' => true, 'Tipo' => 'CONTADO', 'PagoCompleto' => 1,
                'MontoTotal' => $base, 'MontoDescuento' => $descuento, 'PorcentajeDescuento' => $p,
                'MontoFinal' => $total, 'CostoMatricula' => $matriculaCobrada,
                'NumeroCuotas' => 1, 'MontoCuota' => $programaPagar, 'MontoPrograma' => $programaPagar,
                'PorcentajePrograma' => $porcentajePrograma($programaPagar),
            ];
        }

        // A cuotas y Grupal: N° de cuotas escrito (por defecto el de Plan de pagos) y cuota
        // calculada: el N° de cuotas nunca cambia el total del programa, solo la cuota
        $textoN = isset($d['NumeroCuotas']) ? trim((string)$d['NumeroCuotas']) : '';
        if ($textoN === '') {
            $n = PagoProgramaModelos::NumeroCuotasDePrograma($programa);
        } elseif (!ctype_digit($textoN) || (int)$textoN < 1 || (int)$textoN > 60) {
            return $no('El N° de cuotas debe ser un número entero entre 1 y 60');
        } else {
            $n = (int)$textoN;
        }
        $cuota = PagoProgramaModelos::CuotaRedondeada($colegiatura, $n);

        // "Definir cada cuota": montos escritos de las cuotas 1..N-1 (la última = lo que
        // falta del total). Vacío = todas iguales. La suma nunca cambia el total del programa.
        $montosCuotas = [];
        $textoMontos = trim((string)($d['MontosCuotas'] ?? ''));
        if ($textoMontos !== '' && $n > 1) {
            $lista = json_decode($textoMontos, true);
            if (!is_array($lista) || count($lista) !== $n - 1) {
                return $no('Los montos de cada cuota no coinciden con el N° de cuotas: vuelva a revisarlos');
            }
            $suma = 0.0;
            foreach (array_values($lista) as $i => $m) {
                if (!is_numeric($m) || round((float)$m, 2) <= 0) {
                    return $no('El monto de la cuota ' . ($i + 1) . ' debe ser mayor a 0');
                }
                $montosCuotas[$i + 1] = round((float)$m, 2);
                $suma = round($suma + $montosCuotas[$i + 1], 2);
            }
            if (round($colegiatura - $suma, 2) <= 0) {
                return $no('Las cuotas 1 a ' . ($n - 1) . ' suman ' . $bs($suma) . ' y no dejan nada para la última (total del programa ' . $bs($colegiatura) . ')');
            }
            // Si todas quedaron como las calculadas, no hay montos propios
            $distintas = array_filter($montosCuotas, function ($m) use ($cuota) { return abs($m - $cuota) >= 0.005; });
            if (!$distintas) $montosCuotas = [];
        }

        $descuentoMatricula = max(0, round($costoMatricula - $matricula, 2));
        return [
            'MontosCuotas' => $montosCuotas,
            'ok' => true, 'Tipo' => $tipo, 'PagoCompleto' => 0,
            'MontoTotal' => round($matricula + $descuentoMatricula, 2), 'MontoDescuento' => $descuentoMatricula,
            'PorcentajeDescuento' => $costoMatricula > 0 ? min(100, round($descuentoMatricula * 100 / $costoMatricula, 2)) : 0,
            'MontoFinal' => $matricula, 'CostoMatricula' => $matricula,
            'NumeroCuotas' => $n, 'MontoCuota' => $cuota, 'MontoPrograma' => $colegiatura,
            'PorcentajePrograma' => $porcentajePrograma($colegiatura),
        ];
    }

    /**
     * Plan Grupal: grupos vigentes de un programa, con sus integrantes, para elegir en
     * Pre-Registro a qué grupo se suma el estudiante.
     * @param int $programaID
     * @return array [['CodigoGrupo', 'Cantidad', 'Integrantes'], ...]
     */
    public static function ListarGruposProgramaModelo($programaID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT op.PlanPropuestoCodigoGrupo AS CodigoGrupo, op.IdOrdenPago,
                        TRIM(CONCAT_WS(' ', e.Apaterno, e.Amaterno, e.Nombre)) AS Nombre,
                        TRIM(CONCAT(e.Ci, IF(COALESCE(e.Complemento, '') <> '', CONCAT('-', e.Complemento), ''))) AS Ci,
                        op.CostoMatricula, op.PlanPropuestoNumeroCuotas AS NumeroCuotas,
                        op.PlanPropuestoMontoCuota AS MontoCuota, op.PlanPropuestoMontoPrograma AS MontoPrograma
                 FROM ordenpago op
                 INNER JOIN estudiante e ON e.EstudianteID = op.EstudianteID
                 WHERE op.ProgramaID = :programaID AND op.PlanPropuestoCodigoGrupo IS NOT NULL
                 AND op.Estado IN ('PENDIENTE', 'CONFIRMADO')
                 ORDER BY op.IdOrdenPago"
            );
            $stmt->bindParam(":programaID", $programaID, PDO::PARAM_INT);
            $stmt->execute();
            $grupos = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $c = $f['CodigoGrupo'];
                if (!isset($grupos[$c])) $grupos[$c] = ['CodigoGrupo' => $c, 'Cantidad' => 0, 'Miembros' => []];
                $grupos[$c]['Cantidad']++;
                $grupos[$c]['Miembros'][] = ['Nombre' => $f['Nombre'], 'Ci' => $f['Ci']];
                // Plan del grupo: el del último que se sumó
                $grupos[$c]['Plan'] = [
                    'Matricula' => $f['CostoMatricula'] !== null ? (float)$f['CostoMatricula'] : null,
                    'NumeroCuotas' => $f['NumeroCuotas'] !== null ? (int)$f['NumeroCuotas'] : null,
                    'MontoCuota' => $f['MontoCuota'] !== null ? (float)$f['MontoCuota'] : null,
                    'MontoPrograma' => $f['MontoPrograma'] !== null ? (float)$f['MontoPrograma'] : null,
                ];
            }
            foreach ($grupos as &$g) {
                usort($g['Miembros'], function ($a, $b) { return strcoll($a['Nombre'], $b['Nombre']); });
                // Texto de siempre (compatibilidad): "APELLIDOS NOMBRE, ..."
                $g['Integrantes'] = implode(', ', array_column($g['Miembros'], 'Nombre'));
            }
            unset($g);
            return array_values($grupos);
        } catch (PDOException $e) {
            error_log("Error en ListarGruposProgramaModelo: " . $e->getMessage());
            return [];
        }
    }
    /**
     * Registrar orden de pago (sin tocar estudianteprograma)
     * @param array $datos - Datos de la orden de pago
     * @return array - ['status' => 'exitoso'/'duplicado'/'error', 'idOrdenPago' => ID, 'numeroOrden' => NUM]
     */
    public static function RegistrarPreregistroModelo($datos)
    {
        $fechaGeneracion = self::FechaGeneracionDesdeFormulario($datos['FechaInscripcion'] ?? '');
        if ($fechaGeneracion === false) {
            return ['status' => 'error', 'mensaje' => 'La fecha de la orden no es válida o es posterior a hoy'];
        }

        try {
            $pdo = Conexion::Conectar();
            $pdo->beginTransaction();

            // Verificar si el estudiante ya está inscrito ACTIVAMENTE en el mismo programa: el
            // pre-registro (de matrícula o, al Contado sin matrícula, del programa completo)
            // es siempre para inscribirse.
            $stmtCheck = $pdo->prepare(
                "SELECT idInscripcion FROM estudianteprograma
                 WHERE EstudianteID = :estudianteID
                 AND ProgramaID = :programaID
                 AND Estado IN ('ACTIVO', 'CONFIRMADO')"
            );
            $stmtCheck->bindParam(":estudianteID", $datos['EstudianteID'], PDO::PARAM_INT);
            $stmtCheck->bindParam(":programaID", $datos['ProgramaID'], PDO::PARAM_INT);
            $stmtCheck->execute();

            if ($stmtCheck->fetch()) {
                $pdo->rollBack();
                return [
                    'status' => 'duplicado',
                    'mensaje' => 'El estudiante ya tiene una inscripción activa en este programa'
                ];
            }

            // Un estudiante solo puede tener UN pre-registro pendiente por programa (1:1), sea
            // de matrícula o del programa completo. Las cuotas y clínicas no cuentan.
            $stmtCheckPendiente = $pdo->prepare(
                "SELECT IdOrdenPago FROM ordenpago
                 WHERE EstudianteID = :estudianteID
                 AND ProgramaID = :programaID
                 AND Estado = 'PENDIENTE'
                 AND COALESCE(Observaciones, '') NOT IN ('CLINICA', 'CUOTA PROGRAMA', 'CERTIFICADO')"
            );
            $stmtCheckPendiente->bindParam(":estudianteID", $datos['EstudianteID'], PDO::PARAM_INT);
            $stmtCheckPendiente->bindParam(":programaID", $datos['ProgramaID'], PDO::PARAM_INT);
            $stmtCheckPendiente->execute();

            if ($stmtCheckPendiente->fetch()) {
                $pdo->rollBack();
                return [
                    'status' => 'duplicado',
                    'mensaje' => 'El estudiante ya tiene un pre-registro pendiente para este programa'
                ];
            }

            // Programa: costos de lista y nombre corto (para el código de grupo)
            $stmtPrograma = $pdo->prepare(
                // * = también NumeroCuotas (Plan de pagos), si ya se ejecutó la migración 44
                "SELECT * FROM programa WHERE ProgramaID = :programaID"
            );
            $stmtPrograma->bindParam(":programaID", $datos['ProgramaID'], PDO::PARAM_INT);
            $stmtPrograma->execute();
            $programa = $stmtPrograma->fetch(PDO::FETCH_ASSOC);

            if (!$programa) {
                $pdo->rollBack();
                return [
                    'status' => 'error',
                    'mensaje' => 'Programa no encontrado'
                ];
            }

            // Plan de pago del Paso 3 (A cuotas / Al contado / Grupal): el servidor vuelve a
            // hacer todas las cuentas con los montos escritos, sin confiar en los totales
            // que calculó la pantalla (ver CalcularPlanPreregistro)
            $plan = self::CalcularPlanPreregistro($programa, $datos);
            if (!$plan['ok']) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => $plan['mensaje']];
            }
            // Si lo que mostró la pantalla no es lo mismo que calcula el servidor, no se guarda
            if (isset($datos['MontoAPagar']) && abs(floatval($datos['MontoAPagar']) - $plan['MontoFinal']) > 0.01) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'El total de la orden no coincide (pantalla Bs. '
                    . number_format(floatval($datos['MontoAPagar']), 2, ',', '.') . ', servidor Bs. '
                    . number_format($plan['MontoFinal'], 2, ',', '.') . '). Vuelva a revisar los montos.'];
            }
            // Montos propios por cuota: necesitan las migraciones 54 y 55
            $montosCuotas = $plan['MontosCuotas'] ?? [];
            if ($montosCuotas && !self::TieneMontosCuotasPreregistro($pdo)) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'Para definir el monto de cada cuota falta ejecutar las migraciones 54 y 55 '
                    . '(mantenimiento/plan_montos_inscripcion_eliminada.sql y mantenimiento/ordenpago_montos_cuotas.sql). '
                    . 'Mientras tanto, deje las cuotas iguales.'];
            }
            $pagoCompleto = $plan['PagoCompleto'] === 1;
            $datos['pagoCompleto'] = $plan['PagoCompleto'];
            // Validar que la cuenta elegida (a la que el estudiante debe depositar) exista,
            // esté activa y sea de este programa y del tipo que corresponde: MATRICULA si se
            // paga la matrícula; CUOTAS si es al Contado sin matrícula (la orden cobra el
            // programa completo, que se deposita en la cuenta de cuotas).
            $tipoCuentaEsperado = $pagoCompleto ? 'CUOTAS' : 'MATRICULA';
            $programaCuentaID = !empty($datos['ProgramaCuentaID']) ? (int)$datos['ProgramaCuentaID'] : null;
            if ($programaCuentaID) {
                $stmtCuenta = $pdo->prepare(
                    "SELECT ProgramaCuentaID FROM programacuenta
                     WHERE ProgramaCuentaID = :id AND ProgramaID = :programaID
                     AND TipoCuenta = :tipo AND Estado = 1"
                );
                $stmtCuenta->bindParam(":id", $programaCuentaID, PDO::PARAM_INT);
                $stmtCuenta->bindParam(":programaID", $datos['ProgramaID'], PDO::PARAM_INT);
                $stmtCuenta->bindParam(":tipo", $tipoCuentaEsperado, PDO::PARAM_STR);
                $stmtCuenta->execute();

                if (!$stmtCuenta->fetch()) {
                    $pdo->rollBack();
                    return [
                        'status' => 'error',
                        'mensaje' => $pagoCompleto
                            ? 'Al Contado se paga el programa completo: elija una cuenta de CUOTAS del programa'
                            : 'Esta orden cobra la matrícula: elija una cuenta de MATRÍCULA del programa'
                    ];
                }
            }

            // Generar número de orden único ANTES de insertar
            // Usar timestamp para garantizar unicidad
            $numeroOrden = 'ORD-' . date('YmdHis') . '-' . rand(1000, 9999);

            // Montos de ESTA orden: la matrícula (A cuotas / Grupal) o matrícula + programa con
            // el descuento sobre el total (Al contado). MontoTotal = sin descuento.
            $montoTotal = $plan['MontoTotal'];
            $montoDescuento = $plan['MontoDescuento'];
            $porcentajeDescuento = $plan['PorcentajeDescuento'];
            $montoFinal = $plan['MontoFinal'];
            $costoMatricula = $plan['CostoMatricula'];

            // Obtener responsable (usuario de sesión si existe)
            // La sesión ya está iniciada desde plantilla.php
            $responsable = OrdenPagoModelos::ResponsableSesion();

            $observaciones = isset($datos['Observaciones']) ? $datos['Observaciones'] : null;

            // Plan de pago del PROGRAMA propuesto ahora; queda definitivo al validar el voucher
            // (ValidarVoucherMatriculaModelo crea `pagoprograma` con estos valores)
            $planTipo = $plan['Tipo'];
            $planNumeroCuotas = $plan['NumeroCuotas'];
            $planMontoCuota = $plan['MontoCuota'];
            $planMontoPrograma = $plan['MontoPrograma'];
            $planPorcentaje = $plan['PorcentajePrograma'];

            // Plan Grupal: el grupo se arma aquí. Sin código = grupo nuevo (GR-n-SIGLA); con
            // código, tiene que ser un grupo ya existente del MISMO programa.
            $planCodigoGrupo = null;
            if ($planTipo === 'GRUPAL') {
                $codigoPedido = trim((string)($datos['PlanPropuestoCodigoGrupo'] ?? ''));
                if ($codigoPedido === '') {
                    $planCodigoGrupo = self::SiguienteCodigoGrupo($pdo, $datos['ProgramaID'], $programa);
                } elseif (!self::GrupoExisteEnPrograma($pdo, $codigoPedido, $datos['ProgramaID'])) {
                    $pdo->rollBack();
                    return ['status' => 'error', 'mensaje' => 'El grupo elegido no existe o es de otro programa'];
                } else {
                    $planCodigoGrupo = $codigoPedido;
                }
            }
            // INSERTAR SOLO EN ORDENPAGO - NO tocar estudianteprograma
            $stmtOrden = $pdo->prepare(
                "INSERT INTO ordenpago
                (NumeroOrden, idInscripcion, EstudianteID, ProgramaID, ProgramaCuentaID,
                 MontoTotal, MontoDescuento, PorcentajeDescuento, MontoFinal,
                 PagoCompleto, CostoMatricula, FechaGeneracion, Observaciones,
                 PlanPropuestoTipo, PlanPropuestoNumeroCuotas, PlanPropuestoMontoCuota, PlanPropuestoPorcentaje, PlanPropuestoMontoPrograma, PlanPropuestoCodigoGrupo,
                 NombreFactura, NitCiFactura, ResponsableGeneracion, Firma, Estado)
                VALUES
                (:numeroOrden, NULL, :estudianteID, :programaID, :programaCuentaID,
                 :montoTotal, :montoDescuento, :porcentajeDescuento, :montoFinal,
                 :pagoCompleto, :costoMatricula, :fechaGeneracion, :observaciones,
                 :planTipo, :planNumeroCuotas, :planMontoCuota, :planPorcentaje, :planMontoPrograma, :planCodigoGrupo,
                 :nombreFactura, :nitCiFactura, :responsable, :firma, 'PENDIENTE')"
            );

            $stmtOrden->bindParam(":numeroOrden", $numeroOrden, PDO::PARAM_STR);
            $stmtOrden->bindParam(":estudianteID", $datos['EstudianteID'], PDO::PARAM_INT);
            $stmtOrden->bindParam(":programaID", $datos['ProgramaID'], PDO::PARAM_INT);
            if ($programaCuentaID) {
                $stmtOrden->bindParam(":programaCuentaID", $programaCuentaID, PDO::PARAM_INT);
            } else {
                $stmtOrden->bindValue(":programaCuentaID", null, PDO::PARAM_NULL);
            }
            $stmtOrden->bindParam(":montoTotal", $montoTotal);
            $stmtOrden->bindParam(":montoDescuento", $montoDescuento);
            $stmtOrden->bindParam(":porcentajeDescuento", $porcentajeDescuento);
            $stmtOrden->bindParam(":montoFinal", $montoFinal);
            $stmtOrden->bindParam(":pagoCompleto", $datos['pagoCompleto'], PDO::PARAM_INT);
            $stmtOrden->bindParam(":costoMatricula", $costoMatricula);
            $stmtOrden->bindParam(":fechaGeneracion", $fechaGeneracion, PDO::PARAM_STR);
            $stmtOrden->bindParam(":observaciones", $observaciones, PDO::PARAM_STR);
            $stmtOrden->bindParam(":planTipo", $planTipo, PDO::PARAM_STR);
            if ($planNumeroCuotas !== null) {
                $stmtOrden->bindParam(":planNumeroCuotas", $planNumeroCuotas, PDO::PARAM_INT);
            } else {
                $stmtOrden->bindValue(":planNumeroCuotas", null, PDO::PARAM_NULL);
            }
            $stmtOrden->bindValue(":planMontoCuota", $planMontoCuota, $planMontoCuota === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmtOrden->bindParam(":planPorcentaje", $planPorcentaje);
            $stmtOrden->bindValue(":planMontoPrograma", $planMontoPrograma, $planMontoPrograma === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmtOrden->bindValue(":planCodigoGrupo", $planCodigoGrupo, $planCodigoGrupo === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmtOrden->bindParam(":nombreFactura", $datos['NombreFactura'], PDO::PARAM_STR);
            $stmtOrden->bindParam(":nitCiFactura", $datos['NitCiFactura'], PDO::PARAM_STR);
            $stmtOrden->bindParam(":responsable", $responsable, PDO::PARAM_STR);
            $stmtOrden->bindParam(":firma", $datos['Firma'], PDO::PARAM_STR);

            if (!$stmtOrden->execute()) {
                $pdo->rollBack();
                error_log("Error al insertar en ordenpago: " . print_r($stmtOrden->errorInfo(), true));
                return ['status' => 'error', 'mensaje' => 'Error al registrar la orden de pago'];
            }

            $idOrdenPago = $pdo->lastInsertId();
            error_log("ORDEN DE PAGO REGISTRADA: ID={$idOrdenPago}, Número={$numeroOrden}");

            // Monto de cada cuota (sin la última): pasa a planpagomonto al validar el voucher
            if ($montosCuotas) {
                $pdo->prepare("UPDATE ordenpago SET PlanPropuestoMontos = :m WHERE IdOrdenPago = :id")
                    ->execute([':m' => json_encode(array_values($montosCuotas)), ':id' => $idOrdenPago]);
            }

            $pdo->commit();

            return [
                'status' => 'exitoso',
                'idOrdenPago' => $idOrdenPago,
                'numeroOrden' => $numeroOrden,
                'mensaje' => 'Orden de pago creada exitosamente'
            ];

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en RegistrarPreregistroModelo: " . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'Error en el servidor: ' . $e->getMessage()];
        }
    }

    /**
     * Listar preregistros (órdenes de pago pendientes)
     * @return array
     */
    public static function ListarPreregistrosModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    op.IdOrdenPago,
                    op.NumeroOrden,
                    op.EstudianteID,
                    op.ProgramaID,
                    op.CostoMatricula as costomatricula,
                    op.MontoFinal as montoPagado,
                    op.PagoCompleto as pagoCompleto,
                    op.PorcentajeDescuento as porcentajeDescuento,
                    op.MontoDescuento as montoDescuento,
                    op.PlanPropuestoTipo,
                    op.PlanPropuestoNumeroCuotas,
                    op.PlanPropuestoMontoCuota,
                    op.PlanPropuestoPorcentaje,
                    op.PlanPropuestoMontoPrograma,
                    op.FechaGeneracion,
                    op.Estado,
                    e.Nombre,
                    e.Apaterno,
                    e.Amaterno,
                    e.Ci,
                    e.Correo,
                    e.Celular,
                    p.NombrePrograma,
                    p.GradoAcademico,
                    p.Codigo as CodigoPrograma,
                    p.Sede,
                    p.Version AS VersionPrograma,
                    p.Estado AS EstadoPrograma
                FROM ordenpago op
                INNER JOIN estudiante e ON op.EstudianteID = e.EstudianteID
                INNER JOIN programa p ON op.ProgramaID = p.ProgramaID
                WHERE op.Estado = 'PENDIENTE'
                AND op.idInscripcion IS NULL
                ORDER BY op.FechaGeneracion DESC"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarPreregistrosModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Buscar preregistros pendientes (para validar voucher en Inscripción) por CI,
     * nombre o apellidos del estudiante.
     * @param string $termino
     * @return array
     */
    public static function BuscarPreregistrosPendientesModelo($termino)
    {
        try {
            $like = '%' . $termino . '%';
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    op.IdOrdenPago,
                    op.NumeroOrden,
                    op.EstudianteID,
                    op.ProgramaID,
                    op.MontoFinal as montoPagado,
                    op.PagoCompleto as pagoCompleto,
                    op.Observaciones,
                    op.FechaGeneracion,
                    (op.Estado = 'EXTRAVIADO') AS PorValidar,
                    e.Nombre,
                    e.Apaterno,
                    e.Amaterno,
                    e.Ci,
                    p.NombrePrograma,
                    p.Codigo as CodigoPrograma
                FROM ordenpago op
                INNER JOIN estudiante e ON op.EstudianteID = e.EstudianteID
                INNER JOIN programa p ON op.ProgramaID = p.ProgramaID
                WHERE (
                    (op.Estado = 'PENDIENTE' AND op.idInscripcion IS NULL)
                    -- Inscritos sin voucher de matrícula (Registrar el voucher después)
                    OR (op.Estado = 'EXTRAVIADO' AND op.idInscripcion IS NOT NULL
                        AND COALESCE(op.Observaciones, '') NOT IN ('CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO'))
                )
                AND (
                    e.Ci LIKE :like1
                    OR e.Nombre LIKE :like2
                    OR e.Apaterno LIKE :like3
                    OR e.Amaterno LIKE :like4
                    OR CONCAT(e.Apaterno, ' ', e.Amaterno, ' ', e.Nombre) LIKE :like5
                )
                ORDER BY op.FechaGeneracion DESC
                LIMIT 30"
            );
            $stmt->bindParam(":like1", $like, PDO::PARAM_STR);
            $stmt->bindParam(":like2", $like, PDO::PARAM_STR);
            $stmt->bindParam(":like3", $like, PDO::PARAM_STR);
            $stmt->bindParam(":like4", $like, PDO::PARAM_STR);
            $stmt->bindParam(":like5", $like, PDO::PARAM_STR);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en BuscarPreregistrosPendientesModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener un preregistro puntual (para precargar el modal de edición)
     * @param int $idOrdenPago
     * @return array|null
     */
    // $incluirPorValidar: también la orden de matrícula de un inscrito sin voucher (Inscripción)
    public static function ObtenerPreregistroModelo($idOrdenPago, $incluirPorValidar = false)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    op.IdOrdenPago,
                    op.NumeroOrden,
                    op.EstudianteID,
                    op.ProgramaID,
                    op.FechaGeneracion,
                    op.CostoMatricula,
                    op.MontoFinal,
                    op.PagoCompleto,
                    op.PorcentajeDescuento,
                    op.MontoDescuento,
                    op.PlanPropuestoTipo,
                    op.PlanPropuestoNumeroCuotas,
                    op.PlanPropuestoMontoCuota,
                    op.PlanPropuestoPorcentaje,
                    op.PlanPropuestoMontoPrograma,
                    op.PlanPropuestoCodigoGrupo,
                    op.NombreFactura,
                    op.NitCiFactura,
                    op.ResponsableGeneracion,
                    op.Firma,
                    op.Observaciones,
                    op.Estado,
                    e.Nombre,
                    e.Apaterno,
                    e.Amaterno,
                    e.Ci,
                    e.Complemento,
                    e.Exp,
                    e.Correo,
                    e.Celular,
                    p.NombrePrograma,
                    p.Codigo AS CodigoPrograma,
                    p.GradoAcademico,
                    p.Sede,
                    p.Version,
                    COALESCE(
                        (SELECT pc.NumeroCuenta FROM programacuenta pc
                         WHERE pc.ProgramaCuentaID = op.ProgramaCuentaID),
                        (SELECT pc.NumeroCuenta FROM programacuenta pc
                         WHERE pc.ProgramaID = p.ProgramaID
                           AND pc.TipoCuenta = IF(op.PagoCompleto = 1, 'CUOTAS', 'MATRICULA')
                           AND pc.Principal = 1 AND pc.Estado = 1
                         LIMIT 1),
                        p.NumeroTramite
                    ) AS NumeroTramite,
                    p.Costo AS CostoPrograma,
                    -- Detalle de la cuenta a depositar (para el modal de detalle):
                    -- la elegida en el pre-registro o, si no se guardó, la principal
                    -- de matrícula del programa (misma regla que NumeroTramite).
                    op.ProgramaCuentaID IS NOT NULL AS CuentaElegida,
                    cta.TipoCuenta AS CuentaTipo,
                    cta.NumeroCuenta AS CuentaNumero,
                    cta.Banco AS CuentaBanco,
                    cta.Principal AS CuentaPrincipal
                FROM ordenpago op
                INNER JOIN estudiante e ON op.EstudianteID = e.EstudianteID
                INNER JOIN programa p ON op.ProgramaID = p.ProgramaID
                LEFT JOIN programacuenta cta ON cta.ProgramaCuentaID = COALESCE(
                    op.ProgramaCuentaID,
                    (SELECT pc.ProgramaCuentaID FROM programacuenta pc
                     WHERE pc.ProgramaID = p.ProgramaID
                       AND pc.TipoCuenta = IF(op.PagoCompleto = 1, 'CUOTAS', 'MATRICULA')
                       AND pc.Principal = 1 AND pc.Estado = 1
                     LIMIT 1)
                )
                WHERE op.IdOrdenPago = :idOrdenPago AND (op.Estado = 'PENDIENTE'
                    OR (:porValidar = 1 AND op.Estado = 'EXTRAVIADO' AND op.idInscripcion IS NOT NULL
                        AND COALESCE(op.Observaciones, '') NOT IN ('CUOTA PROGRAMA', 'CLINICA', 'CERTIFICADO')))"
            );
            $stmt->bindParam(":idOrdenPago", $idOrdenPago, PDO::PARAM_INT);
            $stmt->bindValue(":porValidar", $incluirPorValidar ? 1 : 0, PDO::PARAM_INT);
            $stmt->execute();
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            return $fila ?: null;
        } catch (PDOException $e) {
            error_log("Error en ObtenerPreregistroModelo: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Actualizar el monto/descuento/fecha de un preregistro (solo si sigue PENDIENTE).
     * Solo toca la tabla ordenpago; estudianteprograma no se ve afectada.
     * @param array $datos
     * @return array
     */
    public static function ActualizarPreregistroModelo($datos)
    {
        try {
            $pdo = Conexion::Conectar();
            $pdo->beginTransaction();

            // El tipo de orden y el descuento se toman de la orden guardada: el modal de
            // edición solo envía monto y fecha (antes el descuento quedaba en 0 al editar).
            $stmtOrden = $pdo->prepare(
                "SELECT op.EstudianteID, op.PagoCompleto, op.MontoFinal, op.PorcentajeDescuento, op.MontoDescuento,
                        op.CostoMatricula AS CostoMatriculaOrden, p.CostoMatricula
                 FROM ordenpago op
                 INNER JOIN programa p ON p.ProgramaID = op.ProgramaID
                 WHERE op.IdOrdenPago = :idOrdenPago AND op.Estado = 'PENDIENTE'
                 AND COALESCE(op.Observaciones, '') NOT IN ('CLINICA', 'CERTIFICADO')
                 FOR UPDATE"
            );
            $stmtOrden->bindParam(":idOrdenPago", $datos['idOrdenPago'], PDO::PARAM_INT);
            $stmtOrden->execute();
            $orden = $stmtOrden->fetch(PDO::FETCH_ASSOC);

            if (!$orden) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => 'El preregistro ya no está pendiente o no existe'];
            }

            $pagoCompleto = (int)$orden['PagoCompleto'] === 1;
            // Programa completo: el monto es el total del plan pactado; para cambiarlo se
            // anula el pre-registro y se rehace (aquí solo cambia la fecha)
            $montoFinal = $pagoCompleto ? floatval($orden['MontoFinal']) : floatval($datos['montoPagado']);
            $montoDescuento = floatval($orden['MontoDescuento']);
            $porcentajeDescuento = floatval($orden['PorcentajeDescuento']);

            // Una matrícula exonerada (orden en Bs. 0) puede seguir en 0
            $matriculaExonerada = abs(floatval($orden['MontoFinal'])) < 0.005 && abs($montoFinal) < 0.005;

            $errorMonto = self::ValidarMontoPreregistro(
                $pdo, $orden['EstudianteID'], floatval($orden['CostoMatricula']), $pagoCompleto,
                $montoFinal, $porcentajeDescuento, $matriculaExonerada
            );
            if ($errorMonto !== null) {
                $pdo->rollBack();
                return ['status' => 'error', 'mensaje' => $errorMonto];
            }

            $montoTotal = $montoFinal + $montoDescuento;
            // Al Contado la orden guarda aparte la matrícula que cobra (0 = sin matrícula)
            $costomatricula = $pagoCompleto ? floatval($orden['CostoMatriculaOrden']) : $montoFinal;

            $stmt = $pdo->prepare(
                "UPDATE ordenpago
                 SET CostoMatricula = :costomatricula,
                     MontoFinal = :montoFinal,
                     MontoTotal = :montoTotal,
                     PorcentajeDescuento = :porcentajeDescuento,
                     MontoDescuento = :montoDescuento,
                     FechaGeneracion = :fechaInscripcion
                 WHERE IdOrdenPago = :idOrdenPago AND Estado = 'PENDIENTE'"
            );
            $stmt->bindParam(":costomatricula", $costomatricula);
            $stmt->bindParam(":montoFinal", $montoFinal);
            $stmt->bindParam(":montoTotal", $montoTotal);
            $stmt->bindParam(":porcentajeDescuento", $porcentajeDescuento);
            $stmt->bindParam(":montoDescuento", $montoDescuento);
            $stmt->bindParam(":fechaInscripcion", $datos['FechaInscripcion'], PDO::PARAM_STR);
            $stmt->bindParam(":idOrdenPago", $datos['idOrdenPago'], PDO::PARAM_INT);
            // (no se revisa rowCount: guardar sin cambios da 0 filas y no es un error;
            // la orden ya se comprobó PENDIENTE arriba, bloqueada con FOR UPDATE)
            $stmt->execute();

            $pdo->commit();
            return ['status' => 'exitoso', 'mensaje' => 'Preregistro actualizado correctamente'];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en ActualizarPreregistroModelo: " . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'Error en el servidor: ' . $e->getMessage()];
        }
    }

    /**
     * Anular (cancelar) un preregistro pendiente. No se elimina físicamente:
     * se marca como ANULADO para conservar historial/auditoría.
     * Solo toca la tabla ordenpago; estudianteprograma no se ve afectada
     * (nunca llegó a tener un registro para este preregistro).
     * @param int $idOrdenPago
     * @param string|null $motivo Motivo de la anulación (Matriculados lo exige; Pre-Registro no lo envía)
     * @param string|null $responsable Quién la anula
     * @return array
     */
    public static function AnularPreregistroModelo($idOrdenPago, $motivo = null, $responsable = null)
    {
        try {
            $pdo = Conexion::Conectar();
            try {
                $stmt = $pdo->prepare(
                    "UPDATE ordenpago SET Estado = 'ANULADO', MotivoAnulacion = :motivo,
                            FechaAnulacion = NOW(), ResponsableAnulacion = :responsable
                     WHERE IdOrdenPago = :idOrdenPago AND Estado = 'PENDIENTE'"
                );
                $stmt->execute([':motivo' => $motivo, ':responsable' => $responsable, ':idOrdenPago' => (int)$idOrdenPago]);
            } catch (PDOException $e) {
                if ($e->getCode() !== '42S22') throw $e;
                // Migración 28 pendiente (sin columnas del motivo): se anula igual
                $stmt = $pdo->prepare("UPDATE ordenpago SET Estado = 'ANULADO' WHERE IdOrdenPago = :idOrdenPago AND Estado = 'PENDIENTE'");
                $stmt->execute([':idOrdenPago' => (int)$idOrdenPago]);
            }

            if ($stmt->rowCount() === 0) {
                return ['status' => 'error', 'mensaje' => 'El preregistro ya no está pendiente o no existe'];
            }

            return ['status' => 'exitoso', 'mensaje' => 'Preregistro anulado correctamente'];
        } catch (PDOException $e) {
            error_log("Error en AnularPreregistroModelo: " . $e->getMessage());
            return ['status' => 'error', 'mensaje' => 'No se pudo anular la orden'];
        }
    }

    /**
     * Ordenes de pago de cuota vencidas (fecha límite ya pasada y sin pagar
     * todavía), para el aviso de mora al ingresar al sistema y para
     * marcarlas en el Calendario Académico.
     * @return array
     */
    public static function ObtenerOrdenesVencidasModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    op.IdOrdenPago, op.NumeroOrden, op.MontoTotal, op.FechaVencimiento, op.ProgramaID,
                    e.EstudianteID, e.Ci, e.Nombre, e.Apaterno, e.Amaterno, e.Celular,
                    p.NombrePrograma, p.Sede
                 FROM ordenpago op
                 INNER JOIN estudiante e ON e.EstudianteID = op.EstudianteID
                 INNER JOIN programa p ON p.ProgramaID = op.ProgramaID
                 WHERE op.Estado = 'PENDIENTE'
                 AND op.ListaModulos IS NULL AND COALESCE(op.Observaciones, '') NOT IN ('CLINICA', 'CERTIFICADO')
                 AND op.FechaVencimiento IS NOT NULL
                 AND op.FechaVencimiento < CURDATE()
                 ORDER BY op.FechaVencimiento ASC"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerOrdenesVencidasModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Órdenes por cobrar del Panel: matrícula y cuotas pendientes de estudiantes inscritos
     * (mismo criterio que la tarjeta "Órdenes por cobrar" de TableroModelo::Resumen).
     * Primero las vencidas y las que vencen antes; las que no tienen fecha, al final.
     * @return array
     */
    public static function ObtenerOrdenesPorCobrarModelo()
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    op.IdOrdenPago, op.NumeroOrden, op.MontoTotal, op.FechaVencimiento, op.FechaGeneracion,
                    op.ProgramaID, op.Observaciones,
                    e.EstudianteID, e.Ci, e.Nombre, e.Apaterno, e.Amaterno, e.Celular,
                    p.NombrePrograma, p.Sede
                 FROM ordenpago op
                 INNER JOIN estudiante e ON e.EstudianteID = op.EstudianteID
                 INNER JOIN programa p ON p.ProgramaID = op.ProgramaID
                 WHERE op.Estado = 'PENDIENTE'
                 AND op.idinscripcion IS NOT NULL
                 AND op.ListaModulos IS NULL AND COALESCE(op.Observaciones, '') NOT IN ('CLINICA', 'CERTIFICADO')
                 ORDER BY op.FechaVencimiento IS NULL, op.FechaVencimiento ASC, e.Apaterno, e.Amaterno, e.Nombre"
            );
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerOrdenesPorCobrarModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Ordenes de pago de cuota con fecha límite definida, dentro de un rango
     * de fechas (para mostrarlas como marcadores en el Calendario Académico,
     * ya sea vencidas o próximas a vencer).
     * @param string|null $desde
     * @param string|null $hasta
     * @param int|null $programaID
     * @param string|null $sede
     * @param int|null $estudianteID Si se indica, solo trae los vencimientos de ese estudiante
     *                                (para que el propio Estudiante vea su fecha límite, no la de otros)
     * @return array
     */
    /**
     * Todas las órdenes de pago (matrícula/cuota del programa y pago de módulos)
     * de un estudiante, en cualquier estado, para que él mismo las consulte e
     * imprima las que le correspondan.
     * @param int $estudianteID
     * @return array
     */
    public static function ListarOrdenesPorEstudianteModelo($estudianteID)
    {
        try {
            $stmt = Conexion::Conectar()->prepare(
                "SELECT
                    op.IdOrdenPago, op.NumeroOrden, op.ProgramaID, op.ListaModulos, op.MontoTotal,
                    op.MontoDescuento, op.MontoFinal, op.PagoCompleto, op.CostoMatricula, op.FechaGeneracion,
                    op.FechaVencimiento, op.FechaConfirmacion, op.Estado, op.Observaciones,
                    -- N° de cuota y total del plan (igual que en la lista del personal)
                    -- (una orden que cubre varias cuotas da el N° de la primera)
                    CASE WHEN op.Observaciones = 'CUOTA PROGRAMA' AND op.Estado <> 'ANULADO' THEN
                        (SELECT COALESCE(SUM(" . PagoModuloModelo::SqlCuotasDeOrden('o2') . "), 0) + 1 FROM ordenpago o2
                         WHERE o2.idinscripcion = op.idinscripcion AND o2.Observaciones = 'CUOTA PROGRAMA'
                         AND o2.Estado <> 'ANULADO' AND o2.IdOrdenPago < op.IdOrdenPago)
                    END AS NumeroCuota,
                    " . PagoModuloModelo::SqlCuotasDeOrden('op') . " AS CuotasCubiertas,
                    (SELECT pp.NumeroCuotas FROM pagoprograma pp
                     WHERE pp.idInscripcion = op.idinscripcion AND pp.Estado <> 'ANULADO'
                     ORDER BY pp.IdPagoPrograma DESC LIMIT 1) AS CuotasPlan,
                    p.NombrePrograma, p.Codigo AS CodigoPrograma, p.GradoAcademico, p.Sede, p.Version AS VersionPrograma, p.Estado AS EstadoPrograma
                 FROM ordenpago op
                 INNER JOIN programa p ON p.ProgramaID = op.ProgramaID
                 WHERE op.EstudianteID = :estudianteID
                 -- De la última generada a la primera, por cómo se crearon (la fecha de la
                 -- orden se puede modificar a mano; el Id sigue el orden real y el de las cuotas)
                 ORDER BY op.IdOrdenPago DESC"
            );
            $stmt->bindParam(":estudianteID", $estudianteID, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ListarOrdenesPorEstudianteModelo: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Tipo de una orden según cómo se generó: MODULOS (legado, ligado a
     * ListaModulos), CUOTA (cuota del programa), CLINICA, o MATRICULA (el resto:
     * las del Pre-Registro).
     * @param array $orden fila de ordenpago con ListaModulos y Observaciones
     * @return string
     */
    public static function TipoDeOrden($orden)
    {
        if (!empty($orden['ListaModulos'])) {
            return 'MODULOS';
        }
        if (($orden['Observaciones'] ?? '') === 'CUOTA PROGRAMA') {
            return 'CUOTA';
        }
        if (($orden['Observaciones'] ?? '') === 'CLINICA') {
            return 'CLINICA';
        }
        if (($orden['Observaciones'] ?? '') === 'CERTIFICADO') {
            return 'CERTIFICADO';
        }
        return 'MATRICULA';
    }

    /**
     * Todas las órdenes de pago generadas (de cualquier estudiante y tipo), para la
     * pantalla "Órdenes de pago" del personal. Se filtra por fecha de generación en
     * el servidor; tipo, estado, programa y búsqueda se filtran en la pantalla.
     * @param string|null $desde Y-m-d
     * @param string|null $hasta Y-m-d
     * @return array
     */
    public static function ListarOrdenesGeneradasModelo($desde = null, $hasta = null)
    {
        try {
            $sql = "SELECT
                        op.IdOrdenPago, op.NumeroOrden, op.ProgramaID, op.ListaModulos, op.MontoTotal,
                        op.MontoFinal, op.PagoCompleto, op.CostoMatricula, op.FechaGeneracion, op.FechaVencimiento,
                        op.FechaConfirmacion, op.Estado, op.Observaciones, op.ResponsableGeneracion,
                        op.MotivoExtraviado, op.FechaExtraviado, op.ResponsableExtraviado,
                        op.MotivoAnulacion, op.FechaAnulacion, op.ResponsableAnulacion,
                        -- N° de cuota: posición entre las órdenes de cuota no anuladas de la
                        -- inscripción (PagoModuloModelo::NumeroCuotaDeOrdenModelo) y total del plan
                        -- (una orden que cubre varias cuotas da el N° de la primera)
                        CASE WHEN op.Observaciones = 'CUOTA PROGRAMA' AND op.Estado <> 'ANULADO' THEN
                            (SELECT COALESCE(SUM(" . PagoModuloModelo::SqlCuotasDeOrden('o2') . "), 0) + 1 FROM ordenpago o2
                             WHERE o2.idinscripcion = op.idinscripcion AND o2.Observaciones = 'CUOTA PROGRAMA'
                             AND o2.Estado <> 'ANULADO' AND o2.IdOrdenPago < op.IdOrdenPago)
                            -- más las cuotas pagadas sin orden (Carga rápida de pagos), que van antes
                            + (SELECT COUNT(*) FROM pagomodulo pso WHERE pso.idinscripcion = op.idinscripcion
                               AND pso.IdOrdenPago IS NULL AND pso.Estado = 'PAGADO')
                        END AS NumeroCuota,
                        " . PagoModuloModelo::SqlCuotasDeOrden('op') . " AS CuotasCubiertas,
                        (SELECT pp.NumeroCuotas FROM pagoprograma pp
                         WHERE pp.idInscripcion = op.idinscripcion AND pp.Estado <> 'ANULADO'
                         ORDER BY pp.IdPagoPrograma DESC LIMIT 1) AS CuotasPlan,
                        op.idinscripcion, e.EstudianteID, e.Nombre, e.Apaterno, e.Amaterno, e.Ci, e.Complemento, e.Exp,
                        p.NombrePrograma, p.Codigo AS CodigoPrograma, p.GradoAcademico, p.Sede, p.Version AS VersionPrograma, p.Estado AS EstadoPrograma
                    FROM ordenpago op
                    INNER JOIN estudiante e ON e.EstudianteID = op.EstudianteID
                    INNER JOIN programa p ON p.ProgramaID = op.ProgramaID
                    WHERE 1 = 1";
            $params = [];
            if (!empty($desde)) {
                $sql .= " AND op.FechaGeneracion >= :desde";
                $params[':desde'] = substr($desde, 0, 10) . ' 00:00:00';
            }
            if (!empty($hasta)) {
                $sql .= " AND op.FechaGeneracion <= :hasta";
                $params[':hasta'] = substr($hasta, 0, 10) . ' 23:59:59';
            }
            $sql .= " ORDER BY op.FechaGeneracion DESC, op.IdOrdenPago DESC";

            $stmt = Conexion::Conectar()->prepare($sql);
            $stmt->execute($params);
            $ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Cuotas pagadas SIN orden (Carga rápida de pagos, carga masiva): salen
            // como cuota pagada, sin N° de orden y con la fecha del pago
            $sql = "SELECT
                        NULL AS IdOrdenPago, NULL AS NumeroOrden, ep.ProgramaID, NULL AS ListaModulos, pm.montocuota AS MontoTotal,
                        0 AS MontoFinal, 0 AS PagoCompleto, 0 AS CostoMatricula,
                        DATE_FORMAT(COALESCE(pm.fechapago, DATE(pm.FechaRegistro)), '%Y-%m-%d') AS FechaGeneracion, NULL AS FechaVencimiento,
                        pm.fechapago AS FechaConfirmacion, 'CONFIRMADO' AS Estado, 'CUOTA PROGRAMA' AS Observaciones,
                        NULL AS ResponsableGeneracion,
                        NULL AS MotivoExtraviado, NULL AS FechaExtraviado, NULL AS ResponsableExtraviado,
                        NULL AS MotivoAnulacion, NULL AS FechaAnulacion, NULL AS ResponsableAnulacion,
                        pm.NumeroCuota,
                        (SELECT pp.NumeroCuotas FROM pagoprograma pp
                         WHERE pp.idInscripcion = pm.idinscripcion AND pp.Estado <> 'ANULADO'
                         ORDER BY pp.IdPagoPrograma DESC LIMIT 1) AS CuotasPlan,
                        pm.idinscripcion, e.EstudianteID, e.Nombre, e.Apaterno, e.Amaterno, e.Ci, e.Complemento, e.Exp,
                        p.NombrePrograma, p.Codigo AS CodigoPrograma, p.GradoAcademico, p.Sede, p.Version AS VersionPrograma, p.Estado AS EstadoPrograma,
                        pm.Idpagomodulo, pm.nvaucher AS VoucherSinOrden, 1 AS SinOrden
                    FROM pagomodulo pm
                    INNER JOIN estudianteprograma ep ON ep.idInscripcion = pm.idinscripcion
                    INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
                    INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                    WHERE pm.IdOrdenPago IS NULL AND pm.Estado = 'PAGADO'";
            $params = [];
            if (!empty($desde)) {
                $sql .= " AND COALESCE(pm.fechapago, DATE(pm.FechaRegistro)) >= :desde";
                $params[':desde'] = substr($desde, 0, 10);
            }
            if (!empty($hasta)) {
                $sql .= " AND COALESCE(pm.fechapago, DATE(pm.FechaRegistro)) <= :hasta";
                $params[':hasta'] = substr($hasta, 0, 10);
            }
            $stmt = Conexion::Conectar()->prepare($sql);
            $stmt->execute($params);
            $sinOrden = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($sinOrden) {
                $ordenes = array_merge($ordenes, $sinOrden);
                // Juntas, de la más reciente a la más antigua
                usort($ordenes, function ($a, $b) {
                    return strcmp((string)$b['FechaGeneracion'], (string)$a['FechaGeneracion'])
                        ?: ((int)($b['IdOrdenPago'] ?? 0) <=> (int)($a['IdOrdenPago'] ?? 0));
                });
            }
            return $ordenes;
        } catch (PDOException $e) {
            error_log("Error en ListarOrdenesGeneradasModelo: " . $e->getMessage());
            return [];
        }
    }

    public static function ObtenerVencimientosPorRangoModelo($desde = null, $hasta = null, $programaID = null, $sede = null, $estudianteID = null)
    {
        try {
            $sql = "SELECT
                        op.IdOrdenPago, op.NumeroOrden, op.MontoTotal, op.FechaVencimiento, op.ProgramaID,
                        e.EstudianteID, e.Nombre, e.Apaterno, e.Amaterno, e.Celular,
                        p.NombrePrograma, p.Codigo AS CodigoPrograma, p.GradoAcademico, p.Sede, p.Version AS VersionPrograma, p.Estado AS EstadoPrograma
                    FROM ordenpago op
                    INNER JOIN estudiante e ON e.EstudianteID = op.EstudianteID
                    INNER JOIN programa p ON p.ProgramaID = op.ProgramaID
                    WHERE op.Estado = 'PENDIENTE'
                    AND op.ListaModulos IS NULL AND COALESCE(op.Observaciones, '') NOT IN ('CLINICA', 'CERTIFICADO')
                    AND op.FechaVencimiento IS NOT NULL";

            $params = [];
            if (!empty($desde)) {
                $sql .= " AND op.FechaVencimiento >= :desde";
                $params[':desde'] = substr($desde, 0, 10);
            }
            if (!empty($hasta)) {
                $sql .= " AND op.FechaVencimiento <= :hasta";
                $params[':hasta'] = substr($hasta, 0, 10);
            }
            if (!empty($programaID)) {
                $sql .= " AND op.ProgramaID = :programaID";
                $params[':programaID'] = $programaID;
            }
            if (!empty($sede)) {
                $sql .= " AND p.Sede = :sede";
                $params[':sede'] = $sede;
            }
            if (!empty($estudianteID)) {
                $sql .= " AND op.EstudianteID = :estudianteID";
                $params[':estudianteID'] = $estudianteID;
            }

            $sql .= " ORDER BY op.FechaVencimiento ASC";

            $stmt = Conexion::Conectar()->prepare($sql);
            foreach ($params as $key => $val) {
                $stmt->bindValue($key, $val);
            }
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error en ObtenerVencimientosPorRangoModelo: " . $e->getMessage());
            return [];
        }
    }
}
