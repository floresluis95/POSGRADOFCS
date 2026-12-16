<?php
/**
 * Carga rápida de pagos por programa (ADM; SEC si el ADM no la bloqueó; 2026-12-04).
 * Lista a los inscritos de un programa con su matrícula y sus cuotas PAGADAS, y deja
 * completar lo que falta (monto, fecha de pago, N° de voucher y foto) de un estudiante
 * a la vez, en una sola transacción.
 *
 * Reglas:
 *  - Cuotas ya registradas (de cualquier inscripción): se corrigen monto, fecha, voucher y foto.
 *    No cambia su Estado ni su orden de pago (igual que Historial de pagos).
 *  - Cuotas NUEVAS (2026-12-04: para cualquier inscrito, pedido de Luis: los que solo tenían
 *    matrícula salían "Completo"): PAGADAS y sin orden de pago. Se quitan solo las que no tienen
 *    orden. Si el estudiante tiene órdenes de cuota pendientes, la pantalla avisa (se anulan o
 *    validan en Matriculados). En inscritos normales el voucher es obligatorio.
 *  - Una inscripción de carga histórica sin plan recibe su pagoprograma al guardar (total =
 *    el escrito o el costo del programa), igual que la carga masiva con pagos: así el saldo
 *    de los reportes sale de lo cargado aquí.
 *  - Clínicas (2026-12-04): los pagos de clínica CONFIRMADOS (pagoclinica) se corrigen en
 *    cualquier inscripción (monto, fecha, voucher y foto; el monto también en su orden). Se agregan
 *    para cualquier inscrito (orden CLINICA ya CONFIRMADA + su pago, como si se hubiera pagado)
 *    y se quitan solo las agregadas así. No cuentan para el total ni el saldo del programa.
 *  - Voucher único en todo el sistema (VoucherModelo) y sin repetir en lo que se guarda;
 *    vacío = 'CARGA HISTÓRICA' (no es un voucher). Lo pagado no pasa el total del programa.
 */
require_once __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/voucher.modelo.php';
require_once __DIR__ . '/ordenpagoprincipal.modelo.php'; // OrdenPagoModelos::NumeroOrdenLibre (órdenes de clínica)
require_once __DIR__ . '/modulopagos_core.php';       // PagoModuloModelo::SqlCuotasDeOrden (N° de cuota)

class PagosRapidosModelo
{
    const VOUCHER_HISTORICO = 'CARGA HISTÓRICA';
    // Órdenes de clínica creadas aquí para inscritos normales (las de la carga histórica llevan VOUCHER_HISTORICO)
    const RESPONSABLE_RAPIDA = 'CARGA RÁPIDA DE PAGOS';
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
                   pp.IdPagoPrograma, pp.MontoTotalPagar, pp.NumeroCuotas, pp.ResponsableGeneracion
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

        // Pagos de clínica confirmados (las órdenes pendientes siguen en Matriculados)
        $stmt = $db->prepare("
            SELECT pcl.IdPagoClinica, pcl.idinscripcion, pcl.Monto, pcl.FechaPago, pcl.NumeroVoucher AS Voucher,
                   (pcl.FotoVoucher IS NOT NULL AND LENGTH(pcl.FotoVoucher) > 0) AS TieneFoto,
                   (LEFT(pcl.FotoVoucher, 4) = '%PDF') AS EsPdf,
                   op.NumeroOrden, (op.ResponsableGeneracion IN (?, ?)) AS DeCargaRapida
            FROM pagoclinica pcl
            INNER JOIN ordenpago op ON op.IdOrdenPago = pcl.IdOrdenPago
            INNER JOIN estudianteprograma ep ON ep.idInscripcion = pcl.idinscripcion
            WHERE ep.ProgramaID = ? AND pcl.Estado = 'PAGADO'
            ORDER BY pcl.idinscripcion, pcl.FechaPago, pcl.IdPagoClinica");
        $stmt->execute([self::VOUCHER_HISTORICO, self::RESPONSABLE_RAPIDA, (int) $programaID]);
        $clinicasPor = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            foreach (['TieneFoto', 'EsPdf', 'DeCargaRapida'] as $k) $c[$k] = (bool) $c[$k];
            $clinicasPor[$c['idinscripcion']][] = $c;
        }
        $programa['TieneClinica'] = self::TieneClinica($db, $programaID);

        // Órdenes de cuota sin validar: al cargar sus pagos aquí hay que anularlas o validarlas en Matriculados
        $stmt = $db->prepare("
            SELECT op.idinscripcion, COUNT(*) FROM ordenpago op
            INNER JOIN estudianteprograma ep ON ep.idInscripcion = op.idinscripcion
            WHERE ep.ProgramaID = ? AND op.Observaciones = 'CUOTA PROGRAMA' AND op.Estado IN ('PENDIENTE', 'EXTRAVIADO')
            GROUP BY op.idinscripcion");
        $stmt->execute([(int) $programaID]);
        $pendientesPor = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        foreach ($inscritos as &$i) {
            $i['Clinicas'] = $clinicasPor[$i['idInscripcion']] ?? [];
            $i['OrdenesPendientes'] = (int) ($pendientesPor[$i['idInscripcion']] ?? 0);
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
     * @param array $d total, matricula{monto, fecha, voucher}, cuotas[{id|null, clave, monto, fecha, voucher}], borrar[ids],
     *        clinicas[{id|null, clave, monto, fecha, voucher}], borrarClinicas[ids]
     * @param array $fotos ['matricula' => binario, 'cuota:<clave>' => binario, 'clinica:<clave>' => binario]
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
                if ($actuales[$id]['IdOrdenPago']) {
                    $errores[] = 'Solo se pueden quitar cuotas cargadas sin orden de pago (las de una orden se anulan en Matriculados)';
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

            // ----- Clínicas: corregir las confirmadas; agregar/quitar solo en carga histórica -----
            $stmt = $db->prepare("
                SELECT pcl.IdPagoClinica, pcl.IdOrdenPago, pcl.NumeroVoucher, op.ResponsableGeneracion
                FROM pagoclinica pcl INNER JOIN ordenpago op ON op.IdOrdenPago = pcl.IdOrdenPago
                WHERE pcl.idinscripcion = ? AND pcl.Estado = 'PAGADO' FOR UPDATE");
            $stmt->execute([(int) $idInscripcion]);
            $clinicasActuales = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $clinicasActuales[(int) $f['IdPagoClinica']] = $f;
            }
            $borrarClinicas = [];
            foreach ((array) ($d['borrarClinicas'] ?? []) as $id) {
                $id = (int) $id;
                if (!isset($clinicasActuales[$id])) continue;
                if (!in_array($clinicasActuales[$id]['ResponsableGeneracion'], [self::VOUCHER_HISTORICO, self::RESPONSABLE_RAPIDA], true)) {
                    $errores[] = 'Solo se pueden quitar pagos de clínica agregados aquí (los de una orden se anulan en Matriculados)';
                    continue;
                }
                $borrarClinicas[$id] = $clinicasActuales[$id]['IdOrdenPago'];
            }
            $clinicas = [];
            $nuevasClinicas = 0;
            foreach (array_values((array) ($d['clinicas'] ?? [])) as $k => $c) {
                $id = (int) ($c['id'] ?? 0);
                if ($id && isset($borrarClinicas[$id])) continue;
                $nombre = 'Clínica ' . ($k + 1);
                $monto = self::Monto($c['monto'] ?? '');
                $fechaTexto = trim((string) ($c['fecha'] ?? ''));
                $fecha = self::Fecha($fechaTexto);
                $clave = preg_replace('/[^a-z0-9_]/i', '', (string) ($c['clave'] ?? ''));
                $foto = $fotos['clinica:' . $clave] ?? null;
                if ($id) {
                    if (!isset($clinicasActuales[$id])) {
                        $errores[] = $nombre . ': el pago ya no está registrado (recargue la lista)';
                        continue;
                    }
                } else {
                    if (($monto === null || $monto === 0.0) && $fechaTexto === '' && trim((string) ($c['voucher'] ?? '')) === '' && !$foto) continue;
                    $nuevasClinicas++;
                }
                if ($monto === false || $monto === null || $monto <= 0) $errores[] = $nombre . ': escriba un monto válido';
                if ($fecha === false) $errores[] = $nombre . ': la fecha no es válida o es posterior a hoy';
                if ($fecha === null) $errores[] = $nombre . ': falta la fecha de pago';
                $v = $revisarVoucher($c['voucher'] ?? '', $id ? $clinicasActuales[$id]['NumeroVoucher'] : '', $nombre, 100);
                $clinicas[] = ['id' => $id, 'monto' => $monto, 'fecha' => $fecha, 'voucher' => $v, 'foto' => $foto];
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
            // (un pago de una orden que cubre varias cuotas ocupa hasta su última: 3-4 → sigue la 5)
            $ultimo = (int) $db->query(
                "SELECT COALESCE(MAX(pm.NumeroCuota + CASE WHEN op.IdOrdenPago IS NULL THEN 1 ELSE " . PagoModuloModelo::SqlCuotasDeOrden('op') . " END - 1), 0)
                 FROM pagomodulo pm LEFT JOIN ordenpago op ON op.IdOrdenPago = pm.IdOrdenPago
                 WHERE pm.idinscripcion = " . (int) $idInscripcion
            )->fetchColumn();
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

            // ----- Clínicas -----
            foreach ($borrarClinicas as $idPago => $idOrden) {
                $db->prepare("DELETE FROM pagoclinica WHERE IdPagoClinica = ? AND idinscripcion = ?")->execute([$idPago, (int) $idInscripcion]);
                $db->prepare("DELETE FROM ordenpago WHERE IdOrdenPago = ? AND idinscripcion = ? AND Observaciones = 'CLINICA' AND ResponsableGeneracion IN (?, ?)")
                   ->execute([(int) $idOrden, (int) $idInscripcion, self::VOUCHER_HISTORICO, self::RESPONSABLE_RAPIDA]);
            }
            $cuentaClinica = null;
            foreach ($clinicas as $c) {
                if ($c['id']) {
                    $sql = "UPDATE pagoclinica SET Monto = ?, FechaPago = ?, NumeroVoucher = ?" . ($c['foto'] !== null ? ", FotoVoucher = ?" : '')
                        . " WHERE IdPagoClinica = ? AND idinscripcion = ?";
                    $st = $db->prepare($sql);
                    $n = 1;
                    $st->bindValue($n++, $c['monto']);
                    $st->bindValue($n++, $c['fecha']);
                    $st->bindValue($n++, $c['voucher']);
                    if ($c['foto'] !== null) $st->bindValue($n++, $c['foto'], PDO::PARAM_LOB);
                    $st->bindValue($n++, $c['id'], PDO::PARAM_INT);
                    $st->bindValue($n, (int) $idInscripcion, PDO::PARAM_INT);
                    $st->execute();
                    // El historial y los reportes de clínicas muestran el monto de la orden
                    $db->prepare("UPDATE ordenpago SET MontoTotal = ? WHERE IdOrdenPago = ?")
                       ->execute([$c['monto'], (int) $clinicasActuales[$c['id']]['IdOrdenPago']]);
                    continue;
                }
                // Nueva (carga histórica): orden CLINICA ya confirmada y su pago, con la fecha del pago
                if ($cuentaClinica === null) {
                    $st = $db->prepare("SELECT ProgramaCuentaID FROM programacuenta WHERE ProgramaID = ? AND TipoCuenta = 'CLINICA' AND Estado = 1
                                        ORDER BY Principal DESC, ProgramaCuentaID LIMIT 1");
                    $st->execute([(int) $insc['ProgramaID']]);
                    $cuentaClinica = (int) $st->fetchColumn();
                }
                $numeroOrden = OrdenPagoModelos::NumeroOrdenLibre($db, 'CLI-' . str_pad($insc['EstudianteID'], 4, '0', STR_PAD_LEFT) . '-'
                    . str_pad($insc['ProgramaID'], 3, '0', STR_PAD_LEFT) . '-' . str_replace('-', '', $c['fecha']) . '-H');
                $momento = $c['fecha'] . ' 08:00:00';
                $db->prepare("
                    INSERT INTO ordenpago (EstudianteID, idinscripcion, ProgramaID, ProgramaCuentaID, MontoTotal, ResponsableGeneracion,
                        NumeroOrden, FechaGeneracion, FechaConfirmacion, Observaciones, Estado)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'CLINICA', 'CONFIRMADO')")
                   ->execute([$insc['EstudianteID'], (int) $idInscripcion, $insc['ProgramaID'], $cuentaClinica ?: null, $c['monto'],
                       $historica ? self::VOUCHER_HISTORICO : self::RESPONSABLE_RAPIDA, $numeroOrden, $momento, $momento]);
                $idOrden = (int) $db->lastInsertId();
                $st = $db->prepare("INSERT INTO pagoclinica (IdOrdenPago, idinscripcion, Monto, FechaPago, NumeroVoucher, FotoVoucher, ResponsableRegistro, Estado)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, 'PAGADO')");
                $st->bindValue(1, $idOrden, PDO::PARAM_INT);
                $st->bindValue(2, (int) $idInscripcion, PDO::PARAM_INT);
                $st->bindValue(3, $c['monto']);
                $st->bindValue(4, $c['fecha']);
                $st->bindValue(5, $c['voucher']);
                $st->bindValue(6, $c['foto'], $c['foto'] !== null ? PDO::PARAM_LOB : PDO::PARAM_NULL);
                $st->bindValue(7, 'Carga rápida de pagos');
                $st->execute();
            }

            $db->commit();
            $partes = [];
            if ($nuevas) $partes[] = $nuevas . ' cuota' . ($nuevas === 1 ? '' : 's') . ' nueva' . ($nuevas === 1 ? '' : 's');
            if ($nuevasClinicas) $partes[] = $nuevasClinicas . ' clínica' . ($nuevasClinicas === 1 ? '' : 's') . ' nueva' . ($nuevasClinicas === 1 ? '' : 's');
            return ['success' => true, 'mensaje' => 'Pagos guardados' . ($partes ? ' (' . implode(', ', $partes) . ')' : '')];
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Error en PagosRapidosModelo::GuardarModelo: ' . $e->getMessage());
            return self::Error('No se pudieron guardar los pagos');
        }
    }

    /* ¿El programa cobra clínicas? (cuenta CLINICA activa, igual que PagoClinicaModelo) */
    private static function TieneClinica(PDO $db, $programaID)
    {
        $st = $db->prepare("SELECT 1 FROM programacuenta WHERE ProgramaID = ? AND TipoCuenta = 'CLINICA' AND Estado = 1 LIMIT 1");
        $st->execute([(int) $programaID]);
        return (bool) $st->fetchColumn();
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
