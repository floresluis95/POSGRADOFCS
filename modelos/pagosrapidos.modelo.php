<?php
/**
 * Carga rápida de pagos por programa (solo ADM, 2026-12-04).
 * Lista a los inscritos de un programa con su matrícula y sus cuotas PAGADAS, y deja
 * completar lo que falta (monto, fecha de pago, N° de voucher y foto) de un estudiante
 * a la vez, en una sola transacción.
 *
 * Reglas:
 *  - Cuotas ya registradas (de cualquier inscripción): se corrigen monto, fecha, voucher y foto.
 *    No cambia su Estado ni su orden de pago (igual que Historial de pagos).
 *  - Cuotas NUEVAS y borrar cuotas: solo en inscripciones de la CARGA HISTÓRICA (carga masiva
 *    desde Excel), que no tienen órdenes de pago. Las demás pagan con su orden (Matriculados).
 *  - Una inscripción de carga histórica sin plan recibe su pagoprograma al guardar (total =
 *    el escrito o el costo del programa), igual que la carga masiva con pagos: así el saldo
 *    de los reportes sale de lo cargado aquí.
 *  - Voucher único en todo el sistema (VoucherModelo) y sin repetir en lo que se guarda;
 *    vacío = 'CARGA HISTÓRICA' (no es un voucher). Lo pagado no pasa el total del programa.
 */
require_once __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/voucher.modelo.php';

class PagosRapidosModelo
{
    const VOUCHER_HISTORICO = 'CARGA HISTÓRICA';
    const MAX_CUOTAS = 36;
    const FOTO_MAXIMA = 5242880; // 5 MB

    /* Programas para el select (con cuántos inscritos tiene cada uno) */
    public static function ProgramasModelo()
    {
        return Conexion::Conectar()->query("
            SELECT p.ProgramaID, p.NombrePrograma, p.Version, p.Sede, p.Estado, p.Costo, p.Codigo, p.GradoAcademico,
                   (SELECT COUNT(*) FROM estudianteprograma ep WHERE ep.ProgramaID = p.ProgramaID) AS Inscritos
            FROM programa p
            ORDER BY p.FechaInicio DESC, p.NombrePrograma")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Inscritos del programa (por apellido) con su plan, matrícula y cuotas pagadas.
     * @return array|null null si el programa no existe
     */
    public static function ListarModelo($programaID)
    {
        $db = Conexion::Conectar();
        $stmt = $db->prepare("SELECT ProgramaID, NombrePrograma, Version, Sede, Costo FROM programa WHERE ProgramaID = ?");
        $stmt->execute([(int) $programaID]);
        $programa = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$programa) {
            return null;
        }

        $stmt = $db->prepare("
            SELECT ep.idInscripcion, ep.Estado AS EstadoInscripcion, ep.FechaInscripcion,
                   ep.costomatricula AS MontoMatricula, ep.nvauchermatricula AS VoucherMatricula,
                   (ep.foto IS NOT NULL AND LENGTH(ep.foto) > 0) AS FotoMatricula,
                   e.EstudianteID, e.Ci, e.Complemento, e.Nombre, e.Apaterno, e.Amaterno,
                   pp.IdPagoPrograma, pp.MontoTotalPagar, pp.ResponsableGeneracion
            FROM estudianteprograma ep
            INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
            LEFT JOIN pagoprograma pp ON pp.idInscripcion = ep.idInscripcion
            WHERE ep.ProgramaID = ?
            ORDER BY e.Apaterno, e.Amaterno, e.Nombre");
        $stmt->execute([(int) $programaID]);
        $inscritos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->prepare("
            SELECT pm.Idpagomodulo, pm.idinscripcion, pm.NumeroCuota, pm.montocuota AS Monto, pm.fechapago AS FechaPago,
                   pm.nvaucher AS Voucher, (pm.fmodulo IS NOT NULL AND LENGTH(pm.fmodulo) > 0) AS TieneFoto,
                   pm.IdOrdenPago
            FROM pagomodulo pm
            INNER JOIN estudianteprograma ep ON ep.idInscripcion = pm.idinscripcion
            WHERE ep.ProgramaID = ? AND pm.Estado = 'PAGADO'
            ORDER BY pm.idinscripcion, COALESCE(pm.NumeroCuota, 9999), pm.fechapago, pm.Idpagomodulo");
        $stmt->execute([(int) $programaID]);
        $cuotasPor = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $c['TieneFoto'] = (bool) $c['TieneFoto'];
            $cuotasPor[$c['idinscripcion']][] = $c;
        }

        foreach ($inscritos as &$i) {
            $i['Historica'] = self::EsHistorica($i['VoucherMatricula'], $i['ResponsableGeneracion']);
            $i['FotoMatricula'] = (bool) $i['FotoMatricula'];
            // Total del programa para el estudiante: su plan; sin plan (carga histórica) = costo
            $i['TotalPagar'] = $i['MontoTotalPagar'] !== null ? (float) $i['MontoTotalPagar']
                : ($i['Historica'] ? (float) $programa['Costo'] : 0.0);
            $i['Cuotas'] = $cuotasPor[$i['idInscripcion']] ?? [];
            unset($i['ResponsableGeneracion']);
        }
        unset($i);
        return ['programa' => $programa, 'inscritos' => $inscritos];
    }

    /**
     * Guarda los pagos de UNA inscripción (todo o nada).
     * @param array $d total, matricula{monto, fecha, voucher}, cuotas[{id|null, clave, monto, fecha, voucher}], borrar[ids]
     * @param array $fotos ['matricula' => binario, 'cuota:<clave>' => binario]
     * @return array ['success' => bool, 'mensaje' => string]
     */
    public static function GuardarModelo($idInscripcion, array $d, array $fotos)
    {
        $db = Conexion::Conectar();
        try {
            $db->beginTransaction();
            $stmt = $db->prepare("
                SELECT ep.idInscripcion, ep.EstudianteID, ep.ProgramaID, ep.costomatricula, ep.nvauchermatricula,
                       ep.FechaInscripcion, p.Costo,
                       pp.IdPagoPrograma, pp.MontoTotalPagar, pp.CostoTotalPrograma, pp.ResponsableGeneracion
                FROM estudianteprograma ep
                INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                LEFT JOIN pagoprograma pp ON pp.idInscripcion = ep.idInscripcion
                WHERE ep.idInscripcion = ? FOR UPDATE");
            $stmt->execute([(int) $idInscripcion]);
            $insc = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$insc) {
                $db->rollBack();
                return self::Error('No se encontró la inscripción');
            }
            $historica = self::EsHistorica($insc['nvauchermatricula'], $insc['ResponsableGeneracion']);
            $planHistorico = $insc['IdPagoPrograma'] && $insc['ResponsableGeneracion'] === self::VOUCHER_HISTORICO;

            $stmt = $db->prepare("SELECT Idpagomodulo, nvaucher, IdOrdenPago, Estado FROM pagomodulo WHERE idinscripcion = ? FOR UPDATE");
            $stmt->execute([(int) $idInscripcion]);
            $actuales = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $actuales[(int) $f['Idpagomodulo']] = $f;
            }

            $errores = [];
            $vistos = [];
            // Voucher: vacío = CARGA HISTÓRICA (solo en carga histórica); si cambió, no puede estar usado
            $revisarVoucher = function ($nuevo, $anterior, $nombre, $largo) use ($db, $historica, &$errores, &$vistos) {
                $nuevo = trim((string) $nuevo);
                if ($nuevo === '' || mb_strtoupper($nuevo, 'UTF-8') === self::VOUCHER_HISTORICO) {
                    if (!$historica) {
                        $errores[] = $nombre . ': falta el N° de voucher';
                        return null;
                    }
                    return self::VOUCHER_HISTORICO;
                }
                $clave = strtolower($nuevo);
                $sinCambio = $clave === strtolower(trim((string) $anterior));
                // El que ya tenía guardado se respeta aunque sea de un formato anterior (ej. SIN MATRÍCULA)
                if (!$sinCambio && (!VoucherModelo::FormatoVoucherValido($nuevo) || strlen($nuevo) > $largo)) {
                    $errores[] = $nombre . ': ' . VoucherModelo::MENSAJE_FORMATO_VOUCHER;
                    return null;
                }
                if (isset($vistos[$clave])) {
                    $errores[] = $nombre . ': el voucher ' . $nuevo . ' ya está en ' . $vistos[$clave];
                    return null;
                }
                $vistos[$clave] = $nombre;
                if (!$sinCambio && ($donde = VoucherModelo::VoucherYaUsadoModelo($nuevo, $db))) {
                    $errores[] = $nombre . ': ' . VoucherModelo::MensajeVoucherRepetido($nuevo, $donde);
                    return null;
                }
                return $nuevo;
            };

            // ----- Total del programa (solo carga histórica: es su plan) -----
            $total = null;
            if ($historica && (!$insc['IdPagoPrograma'] || $planHistorico)) {
                $total = self::Monto($d['total'] ?? '');
                if ($total === false || $total === null || $total <= 0) {
                    $total = $insc['IdPagoPrograma'] ? (float) $insc['MontoTotalPagar'] : (float) $insc['Costo'];
                }
                if ($total <= 0) {
                    $errores[] = 'Escriba el total a pagar del programa (el programa no tiene costo en el sistema)';
                }
            }
            $totalPrograma = $total !== null ? $total
                : ($insc['IdPagoPrograma'] ? (float) $insc['MontoTotalPagar'] : (float) $insc['Costo']);

            // ----- Matrícula -----
            $mat = null;
            if (isset($d['matricula']) && is_array($d['matricula'])) {
                $m = $d['matricula'];
                $monto = self::Monto($m['monto'] ?? '');
                $fecha = self::Fecha($m['fecha'] ?? '');
                $voucher = trim((string) ($m['voucher'] ?? ''));
                $hayDatos = $voucher !== '' || ($monto !== null && $monto !== false && $monto > 0) || isset($fotos['matricula']);
                if ($hayDatos) {
                    if ($monto === false || $monto === null || $monto <= 0) $errores[] = 'Matrícula: escriba un monto válido';
                    if ($fecha === false) $errores[] = 'Matrícula: la fecha no es válida o es posterior a hoy';
                    $v = $revisarVoucher($voucher, $insc['nvauchermatricula'], 'Matrícula', 25);
                    $mat = ['monto' => $monto, 'fecha' => $fecha ?: $insc['FechaInscripcion'], 'voucher' => $v];
                }
            }

            // ----- Cuotas a borrar (solo carga histórica y sin orden de pago) -----
            $borrar = [];
            foreach ((array) ($d['borrar'] ?? []) as $id) {
                $id = (int) $id;
                if (!isset($actuales[$id])) continue;
                if (!$historica || $actuales[$id]['IdOrdenPago']) {
                    $errores[] = 'Solo se pueden quitar cuotas de la carga histórica (sin orden de pago)';
                    continue;
                }
                $borrar[$id] = true;
            }

            // ----- Cuotas: corregir las que existen y agregar nuevas -----
            $cuotas = [];
            $nuevas = 0;
            foreach (array_values((array) ($d['cuotas'] ?? [])) as $k => $c) {
                $id = (int) ($c['id'] ?? 0);
                if ($id && isset($borrar[$id])) continue;
                $nombre = 'Cuota ' . ($k + 1);
                $monto = self::Monto($c['monto'] ?? '');
                $fechaTexto = trim((string) ($c['fecha'] ?? ''));
                $fecha = self::Fecha($fechaTexto);
                $clave = preg_replace('/[^a-z0-9_]/i', '', (string) ($c['clave'] ?? ''));
                $foto = $fotos['cuota:' . $clave] ?? null;

                if ($id) {
                    if (!isset($actuales[$id]) || $actuales[$id]['Estado'] !== 'PAGADO') {
                        $errores[] = $nombre . ': la cuota ya no está registrada como pagada (recargue la lista)';
                        continue;
                    }
                } else {
                    // Fila nueva vacía: se ignora
                    if (($monto === null || $monto === 0.0) && $fechaTexto === '' && trim((string) ($c['voucher'] ?? '')) === '' && !$foto) continue;
                    if (!$historica) {
                        $errores[] = 'Las cuotas nuevas de este estudiante se registran con su orden de pago (Matriculados)';
                        continue;
                    }
                    $nuevas++;
                }
                if ($monto === false || $monto === null || $monto <= 0) $errores[] = $nombre . ': escriba un monto válido';
                if ($fecha === false) $errores[] = $nombre . ': la fecha no es válida o es posterior a hoy';
                if ($fecha === null) $errores[] = $nombre . ': falta la fecha de pago';
                $v = $revisarVoucher($c['voucher'] ?? '', $id ? $actuales[$id]['nvaucher'] : '', $nombre, 100);
                $cuotas[] = ['id' => $id, 'monto' => $monto, 'fecha' => $fecha, 'voucher' => $v, 'foto' => $foto];
            }
            if (count($cuotas) > self::MAX_CUOTAS) {
                $errores[] = 'Son demasiadas cuotas (máximo ' . self::MAX_CUOTAS . ')';
            }

            if ($errores) {
                $db->rollBack();
                return self::Error(implode("\n", array_unique($errores)));
            }

            // Lo pagado (cuotas que quedan, incluidas las que no vinieron en el envío) no pasa el total
            $pagado = 0.0;
            $enviadas = array_column($cuotas, 'monto', 'id');
            foreach ($actuales as $id => $f) {
                if ($f['Estado'] === 'PAGADO' && !isset($borrar[$id]) && !isset($enviadas[$id])) {
                    $pagado += (float) $db->query("SELECT montocuota FROM pagomodulo WHERE Idpagomodulo = " . (int) $id)->fetchColumn();
                }
            }
            $pagado = round($pagado + array_sum(array_column($cuotas, 'monto')), 2);
            if ($totalPrograma > 0 && $pagado > $totalPrograma + 0.009) {
                $db->rollBack();
                return self::Error('Las cuotas suman Bs. ' . number_format($pagado, 2, ',', '.') . ' y pasan el total a pagar del programa (Bs. '
                    . number_format($totalPrograma, 2, ',', '.') . ')');
            }

            // ----- Guardar -----
            if ($total !== null) {
                $costo = max((float) $insc['Costo'], $total);
                $descuento = round($costo - $total, 2);
                $porcentaje = $costo > 0 ? min(100, round($descuento / $costo * 100, 2)) : 0;
                $numCuotas = max(1, count($cuotas) + count(array_filter($actuales, function ($f, $id) use ($borrar, $enviadas) {
                    return $f['Estado'] === 'PAGADO' && !isset($borrar[$id]) && !isset($enviadas[$id]);
                }, ARRAY_FILTER_USE_BOTH)));
                if ($insc['IdPagoPrograma']) {
                    $db->prepare("UPDATE pagoprograma SET CostoTotalPrograma = ?, NumeroCuotas = ?, PorcentajeDescuento = ?,
                                      MontoDescuento = ?, MontoTotalPagar = ? WHERE IdPagoPrograma = ?")
                       ->execute([$costo, $numCuotas, $porcentaje, $descuento, $total, $insc['IdPagoPrograma']]);
                } else {
                    $db->prepare("
                        INSERT INTO pagoprograma (idInscripcion, EstudianteID, ProgramaID, CostoTotalPrograma, TipoPlan, NumeroCuotas, MontoCuota,
                            PorcentajeDescuento, MontoDescuento, MontoTotalPagar, CantidadInscritosGrupo, ResponsableGeneracion, Observaciones, Estado)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, 'ACTIVO')")
                       ->execute([$insc['idInscripcion'], $insc['EstudianteID'], $insc['ProgramaID'], $costo,
                           ($descuento > 0 && $numCuotas <= 1) ? 'DESCUENTO' : 'REGULAR', $numCuotas,
                           $cuotas ? $cuotas[0]['monto'] : null, $porcentaje, $descuento, $total,
                           self::VOUCHER_HISTORICO, 'Registrado en Carga rápida de pagos']);
                }
            }

            if ($mat) {
                $sql = "UPDATE estudianteprograma SET costomatricula = ?, montoPagado = ?, nvauchermatricula = ?, FechaInscripcion = ?"
                    . (isset($fotos['matricula']) ? ", foto = ?" : '') . " WHERE idInscripcion = ?";
                $st = $db->prepare($sql);
                $n = 1;
                $st->bindValue($n++, $mat['monto']);
                $st->bindValue($n++, $mat['monto']);
                $st->bindValue($n++, $mat['voucher']);
                $st->bindValue($n++, $mat['fecha']);
                if (isset($fotos['matricula'])) $st->bindValue($n++, $fotos['matricula'], PDO::PARAM_LOB);
                $st->bindValue($n, (int) $idInscripcion, PDO::PARAM_INT);
                $st->execute();
            }

            if ($borrar) {
                $db->prepare("DELETE FROM pagomodulo WHERE idinscripcion = ? AND IdOrdenPago IS NULL AND Idpagomodulo IN ("
                    . implode(',', array_map('intval', array_keys($borrar))) . ")")->execute([(int) $idInscripcion]);
            }

            // Número de la cuota nueva: después de la última registrada
            $ultimo = (int) $db->query("SELECT COALESCE(MAX(NumeroCuota), 0) FROM pagomodulo WHERE idinscripcion = " . (int) $idInscripcion)->fetchColumn();
            foreach ($cuotas as $c) {
                if ($c['id']) {
                    $sql = "UPDATE pagomodulo SET montocuota = ?, fechapago = ?, nvaucher = ?" . ($c['foto'] !== null ? ", fmodulo = ?" : '')
                        . " WHERE Idpagomodulo = ? AND idinscripcion = ?";
                    $st = $db->prepare($sql);
                    $n = 1;
                    $st->bindValue($n++, $c['monto']);
                    $st->bindValue($n++, $c['fecha']);
                    $st->bindValue($n++, $c['voucher']);
                    if ($c['foto'] !== null) $st->bindValue($n++, $c['foto'], PDO::PARAM_LOB);
                    $st->bindValue($n++, $c['id'], PDO::PARAM_INT);
                    $st->bindValue($n, (int) $idInscripcion, PDO::PARAM_INT);
                    $st->execute();
                } else {
                    $st = $db->prepare("INSERT INTO pagomodulo (idinscripcion, IdOrdenPago, NumeroCuota, montocuota, fechapago, nvaucher, fmodulo, Estado)
                                        VALUES (?, NULL, ?, ?, ?, ?, ?, 'PAGADO')");
                    $st->bindValue(1, (int) $idInscripcion, PDO::PARAM_INT);
                    $st->bindValue(2, ++$ultimo, PDO::PARAM_INT);
                    $st->bindValue(3, $c['monto']);
                    $st->bindValue(4, $c['fecha']);
                    $st->bindValue(5, $c['voucher']);
                    $st->bindValue(6, $c['foto'], $c['foto'] !== null ? PDO::PARAM_LOB : PDO::PARAM_NULL);
                    $st->execute();
                }
            }

            $db->commit();
            return ['success' => true, 'mensaje' => 'Pagos guardados' . ($nuevas ? ' (' . $nuevas . ' cuota' . ($nuevas === 1 ? '' : 's') . ' nueva' . ($nuevas === 1 ? '' : 's') . ')' : '')];
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Error en PagosRapidosModelo::GuardarModelo: ' . $e->getMessage());
            return self::Error('No se pudieron guardar los pagos');
        }
    }

    /* Inscripción de la carga masiva: matrícula o plan marcados como CARGA HISTÓRICA */
    private static function EsHistorica($voucherMatricula, $responsablePlan)
    {
        return trim((string) $voucherMatricula) === self::VOUCHER_HISTORICO || $responsablePlan === self::VOUCHER_HISTORICO;
    }

    private static function Error($mensaje)
    {
        return ['success' => false, 'mensaje' => $mensaje];
    }

    /* "1500", "1500.50", "1.500,50", "Bs. 1500" → float; vacío → null; no válido → false */
    public static function Monto($valor)
    {
        $v = preg_replace('/^bs\.?/i', '', str_replace(' ', '', trim((string) $valor)));
        if ($v === '') return null;
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v)) {
            $v = str_replace(',', '', $v);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $v)) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        } else {
            $v = str_replace(',', '.', $v);
        }
        if (!is_numeric($v) || (float) $v < 0 || (float) $v > 9999999) return false;
        return round((float) $v, 2);
    }

    /* "AAAA-MM-DD" (input date) → misma; vacío → null; no válida o futura → false */
    public static function Fecha($valor)
    {
        $valor = trim((string) $valor);
        if ($valor === '') return null;
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (int) $m[1] < 1990 || $valor > date('Y-m-d')) {
            return false;
        }
        return $valor;
    }
}
