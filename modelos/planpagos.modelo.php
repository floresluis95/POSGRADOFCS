<?php
/**
 * Calendario de pagos del programa y plan de pagos de cada estudiante.
 *
 * Por PROGRAMA se define cuándo vencen las cuotas (programa.VencimientoCuota):
 *   INICIO / FINAL: con el inicio o el final de cada módulo y, si hace falta, la fecha
 *                   límite de algún módulo a mano (modulos.FechaLimitePago);
 *   PERIODICO:      cada N meses un día fijo desde un mes (PagoCadaMeses, PagoDia,
 *                   PagoDesde); si cae sábado o domingo pasa al lunes siguiente.
 * Así todos los estudiantes que pagan en las mismas cuotas tienen las mismas fechas. Las cuotas de cada estudiante se reparten sobre los módulos
 * en bloques seguidos y vencen con el primer módulo de su bloque.
 *
 * Excepciones por ESTUDIANTE (solo ADM y SEC): plazo ampliado de una cuota, solo a una
 * fecha POSTERIOR a la del calendario y con motivo (planpagofecha), y cambio del N° de cuotas (pagoprograma + pagoprogramacambio): las
 * cuotas ya pagadas quedan fijas y lo que falta se reparte en las nuevas.
 *
 * Con el calendario definido, las órdenes de cuota (personal y Mis órdenes de pago)
 * toman de aquí su fecha límite y los módulos que cubren (CuotaParaOrden).
 * Migración 39: mantenimiento/programa_calendario_pagos.sql.
 */
require_once __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/modulopagos_core.php';
require_once __DIR__ . '/planpago.modelo.php';             // CuotaRedondeada()
require_once __DIR__ . '/ordenpagoprincipal.modelo.php';   // ResponsableSesion()

class PlanPagosModelo
{
    // ¿Ya se ejecutó la migración 39? Sin ella todo funciona como antes y no se guarda nada.
    public static function TieneMigracion()
    {
        static $tiene = null;
        if ($tiene === null) {
            try {
                $db = Conexion::Conectar();
                $tiene = (bool)$db->query("SHOW COLUMNS FROM programa LIKE 'VencimientoCuota'")->fetch()
                    && (bool)$db->query("SHOW COLUMNS FROM programa LIKE 'PagoCadaMeses'")->fetch()
                    && (bool)$db->query("SHOW COLUMNS FROM modulos LIKE 'FechaLimitePago'")->fetch()
                    && (bool)$db->query("SHOW COLUMNS FROM pagoprograma LIKE 'CuotasFijas'")->fetch()
                    && (bool)$db->query("SHOW TABLES LIKE 'planpagofecha'")->fetch()
                    && (bool)$db->query("SHOW COLUMNS FROM planpagofecha LIKE 'Motivo'")->fetch()
                    && (bool)$db->query("SHOW TABLES LIKE 'pagoprogramacambio'")->fetch();
            } catch (Exception $e) {
                $tiene = false;
            }
        }
        return $tiene;
    }

    // ¿Ya se ejecutó la migración 54 (planpagomonto)? Sin ella las cuotas salen todas
    // iguales (monto del plan) y no se puede guardar un monto propio por cuota.
    public static function TieneMontosPropios()
    {
        static $tiene = null;
        if ($tiene === null) {
            try {
                $tiene = (bool)Conexion::Conectar()->query("SHOW TABLES LIKE 'planpagomonto'")->fetch();
            } catch (Exception $e) {
                $tiene = false;
            }
        }
        return $tiene;
    }

    /**
     * Montos propios de las cuotas de una inscripción (los que se cambiaron a mano al
     * cambiar el plan): [N° cuota => monto]. Las cuotas que no están aquí salen del plan.
     */
    public static function MontosPropios($idInscripcion)
    {
        if (!self::TieneMontosPropios()) return [];
        $stmt = Conexion::Conectar()->prepare("SELECT NumeroCuota, Monto FROM planpagomonto WHERE idInscripcion = :id ORDER BY NumeroCuota");
        $stmt->execute([':id' => (int)$idInscripcion]);
        $res = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) $res[(int)$f['NumeroCuota']] = round((float)$f['Monto'], 2);
        return $res;
    }

    // Montos propios de todos los estudiantes de un programa: [idInscripcion => [N° cuota => monto]]
    public static function MontosPropiosPrograma($programaID)
    {
        if (!self::TieneMontosPropios()) return [];
        $stmt = Conexion::Conectar()->prepare(
            "SELECT m.idInscripcion, m.NumeroCuota, m.Monto FROM planpagomonto m
             INNER JOIN estudianteprograma ep ON ep.idInscripcion = m.idInscripcion
             WHERE ep.ProgramaID = :p"
        );
        $stmt->execute([':p' => (int)$programaID]);
        $res = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) $res[(int)$f['idInscripcion']][(int)$f['NumeroCuota']] = round((float)$f['Monto'], 2);
        return $res;
    }

    // ¿Ya se ejecutó la migración 44 (programa.NumeroCuotas)? Sin ella el N° de cuotas
    // del programa es siempre uno por módulo y no se puede guardar.
    public static function TieneNumeroCuotas()
    {
        static $tiene = null;
        if ($tiene === null) {
            try {
                $tiene = (bool)Conexion::Conectar()->query("SHOW COLUMNS FROM programa LIKE 'NumeroCuotas'")->fetch();
            } catch (Exception $e) {
                $tiene = false;
            }
        }
        return $tiene;
    }

    /**
     * N° de cuotas en que se paga el programa: el definido en Plan de pagos o, si no
     * se definió, uno por módulo (mínimo 1). Lo usa Pre-Registro.
     * @param array $programa fila de programa (NumeroCuotas, Modulos)
     */
    public static function NumeroCuotasDePrograma(array $programa)
    {
        return PagoProgramaModelos::NumeroCuotasDePrograma($programa);
    }

    // ---------------------------------------------------------------------
    // CÁLCULO DEL CALENDARIO
    // ---------------------------------------------------------------------

    // Fecha límite de pago de un módulo: la fijada a mano o su inicio/final
    public static function FechaLimiteModulo(array $m, $vence)
    {
        if (!empty($m['FechaLimitePago'])) return $m['FechaLimitePago'];
        return ($vence === 'final' ? $m['FechaFinal'] : $m['FechaInicio']) ?: null;
    }

    // Sábado o domingo → lunes siguiente
    public static function DiaHabil($fecha)
    {
        if (!$fecha) return $fecha;
        $d = new DateTime($fecha);
        $dia = (int)$d->format('N'); // 6 sábado, 7 domingo
        if ($dia >= 6) $d->modify('+' . (8 - $dia) . ' days');
        return $d->format('Y-m-d');
    }

    /**
     * Fecha de la cuota N° $k con pago periódico: el día $periodo['dia'] del mes
     * desde + (k-1)·cada (día 31 en un mes corto: su último día), en día hábil.
     * @return array [fecha hábil, fecha original si se corrió por fin de semana o null]
     */
    public static function FechaPeriodica(array $periodo, $k)
    {
        $base = new DateTime(substr($periodo['desde'], 0, 7) . '-01');
        $base->modify('+' . (((int)$k - 1) * (int)$periodo['cada']) . ' months');
        $dia = min((int)$periodo['dia'], (int)$base->format('t'));
        $original = $base->format('Y-m-') . str_pad($dia, 2, '0', STR_PAD_LEFT);
        $habil = self::DiaHabil($original);
        return [$habil, $habil !== $original ? $original : null];
    }

    // Periodo válido ['cada' 1-12, 'dia' 1-31, 'desde' AAAA-MM-01] o null
    public static function PeriodoValido($cada, $dia, $desde)
    {
        $cada = (int)$cada;
        $dia = (int)$dia;
        $desde = trim((string)$desde);
        if (preg_match('/^\d{4}-\d{2}$/', $desde)) $desde .= '-01';
        $desde = self::FechaValida(substr($desde, 0, 7) . '-01');
        if ($cada < 1 || $cada > 12 || $dia < 1 || $dia > 31 || !$desde) return null;
        return ['cada' => $cada, 'dia' => $dia, 'desde' => $desde];
    }

    // "al inicio del primer módulo que cubre", "cada 2 meses, el día 10 (...)" (para los textos)
    public static function TextoVencimiento($vence, $periodo = null, $corto = false)
    {
        if ($vence === 'periodico' && $periodo) {
            $cada = (int)$periodo['cada'] === 1 ? 'cada mes' : 'cada ' . (int)$periodo['cada'] . ' meses';
            return $cada . ', el día ' . (int)$periodo['dia'] . ($corto ? '' : ' (si cae sábado o domingo, el lunes siguiente)');
        }
        return ($vence === 'final' ? 'al final' : 'al inicio') . ($corto ? ' de cada módulo' : ' del primer módulo que cubre');
    }

    /**
     * Calendario de un plan de $n cuotas sobre los módulos del programa. Los módulos se
     * reparten en bloques seguidos (12 cuotas y 12 módulos: una por módulo; 2 cuotas:
     * I–VI y VII–XII) y cada cuota vence con el primer módulo de su bloque.
     * Montos: las primeras cuotas con el monto de $fijos (ya pagadas antes de un cambio
     * del N° de cuotas); las demás, $montoCuota y lo que falta en la última (como al
     * generar las órdenes); sin monto de cuota, partes iguales.
     * Con $vence 'periodico' la fecha sale de $periodo (cada N meses, día fijo), no del módulo.
     * @param string $vence 'inicio', 'final' o 'periodico'
     * @return array [['numero','desde','hasta','vence','monto'], ...] (desde/hasta: índices de módulo)
     */
    public static function Calendario(array $modulos, $n, $total, $montoCuota, $vence, array $fijos = [], $periodo = null, array $propios = [])
    {
        // $propios: [N° cuota => monto] cambiados a mano en Plan de pagos (migración 54);
        // la última cuota sigue llevando todo lo que falta
        $m = count($modulos);
        $n = max(1, (int)$n, count($fijos));
        $total = round((float)$total, 2);
        $restantes = max(1, $n - count($fijos));
        $montoCuota = (float)$montoCuota > 0 ? (float)$montoCuota : round(($total - array_sum($fijos)) / $restantes, 2);
        $cuotas = [];
        $acumulado = 0;
        for ($k = 1; $k <= $n; $k++) {
            $desde = $m ? (int)floor(($k - 1) * $m / $n) : null;
            $hasta = $m ? max($desde, (int)floor($k * $m / $n) - 1) : null;
            $falta = max(0, round($total - $acumulado, 2));
            if ($k <= count($fijos)) {
                $monto = round((float)$fijos[$k - 1], 2);
            } else {
                $monto = $k === $n ? $falta : min(isset($propios[$k]) ? $propios[$k] : $montoCuota, $falta);
            }
            $acumulado = round($acumulado + $monto, 2);
            $corrida = null;
            if ($vence === 'periodico' && $periodo) {
                list($fecha, $corrida) = self::FechaPeriodica($periodo, $k);
            } else {
                $fecha = $desde !== null ? self::FechaLimiteModulo($modulos[$desde], $vence) : null;
            }
            $cuotas[] = [
                'numero' => $k,
                'desde' => $desde,
                'hasta' => $hasta,
                'vence' => $fecha,
                'venceModulo' => $fecha,
                'corrida' => $corrida,   // fecha que caía en sábado o domingo
                'editada' => false,
                'monto' => $monto,
            ];
        }
        return $cuotas;
    }

    /**
     * Marca cada cuota según lo pagado (cubre las cuotas en orden): PAGADA, PARCIAL o
     * PENDIENTE, con "_VENCIDA" si ya pasó su fecha sin estar pagada.
     * @return array [cuotas con 'estado', número de vencidas]
     */
    public static function EstadoCuotas(array $cuotas, $pagado, $hoy = null)
    {
        $hoy = $hoy ?: date('Y-m-d');
        $pagado = (float)$pagado;
        $vencidas = 0;
        $acumulado = 0;
        foreach ($cuotas as &$c) {
            $antes = $acumulado;
            $acumulado = round($acumulado + $c['monto'], 2);
            if ($pagado >= $acumulado - 0.009) {
                $c['estado'] = 'PAGADA';
            } elseif ($pagado > $antes + 0.009) {
                $c['estado'] = 'PARCIAL';
            } else {
                $c['estado'] = 'PENDIENTE';
            }
            if ($c['estado'] !== 'PAGADA' && $c['vence'] && $c['vence'] < $hoy) {
                $c['estado'] .= '_VENCIDA';
                $vencidas++;
            }
        }
        unset($c);
        return [$cuotas, $vencidas];
    }

    /**
     * Pone sobre el calendario los plazos ampliados de un estudiante ([N° cuota => fecha]).
     * Solo valen si son POSTERIORES a la fecha del calendario: el plazo propio sirve para
     * ampliar, nunca para adelantar (si el calendario cambió y la fecha quedó antes, manda el calendario).
     */
    public static function AplicarFechas(array $cuotas, array $fechas)
    {
        foreach ($cuotas as &$c) {
            $f = $fechas[$c['numero']] ?? null;
            if ($f && (!$c['venceModulo'] || $f > $c['venceModulo'])) {
                $c['vence'] = $f;
                $c['editada'] = true;
            }
        }
        unset($c);
        return $cuotas;
    }

    // "MODULO I" o "MODULO I – MODULO VI" (el código del módulo; si no tiene, su número)
    public static function TextoModulos(array $modulos, array $cuota)
    {
        if ($cuota['desde'] === null) return '-';
        $nombre = function ($i) use ($modulos) {
            return $modulos[$i]['CodigoModulo'] ?: 'MÓDULO ' . ($i + 1);
        };
        return $cuota['desde'] === $cuota['hasta'] ? $nombre($cuota['desde']) : $nombre($cuota['desde']) . ' – ' . $nombre($cuota['hasta']);
    }

    // 'AAAA-MM-DD' válida o null
    public static function FechaValida($f)
    {
        $f = trim((string)$f);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $f, $m)) return null;
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] >= 2000 && (int)$m[1] <= 2100 ? $f : null;
    }

    // "REGULAR (EN CUOTAS)", "AL CONTADO" o "GRUPAL" (en pagoprograma, Al Contado se guarda como DESCUENTO)
    public static function NombrePlan($tipoPlan)
    {
        return ['REGULAR' => 'REGULAR (EN CUOTAS)', 'DESCUENTO' => 'AL CONTADO', 'GRUPAL' => 'GRUPAL'][$tipoPlan] ?? ($tipoPlan ?: '-');
    }

    // ---------------------------------------------------------------------
    // CALENDARIO DEL PROGRAMA
    // ---------------------------------------------------------------------

    // Módulos del programa (los que se dictan), en orden, con su fecha límite fijada a mano
    public static function ModulosPrograma($programaID)
    {
        $stmt = Conexion::Conectar()->prepare(
            "SELECT Idmodulo, codigomodulo AS CodigoModulo, nombremodulo AS NombreModulo, FechaInicio, FechaFinal, "
            . (self::TieneMigracion() ? "FechaLimitePago" : "NULL AS FechaLimitePago") . "
             FROM modulos WHERE ProgramaId = :id AND estadomodulo != 'INACTIVO'
             ORDER BY Idmodulo"
        );
        $stmt->execute([':id' => (int)$programaID]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Pago periódico guardado de un programa (null si no es periódico)
    public static function PeriodoPrograma($programaID)
    {
        if (!self::TieneMigracion()) return null;
        $stmt = Conexion::Conectar()->prepare("SELECT VencimientoCuota, PagoCadaMeses, PagoDia, PagoDesde FROM programa WHERE ProgramaID = :id");
        $stmt->execute([':id' => (int)$programaID]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        return $p && $p['VencimientoCuota'] === 'PERIODICO' ? self::PeriodoValido($p['PagoCadaMeses'], $p['PagoDia'], $p['PagoDesde']) : null;
    }

    // 'inicio', 'final', 'periodico' o null (sin calendario definido)
    public static function VencimientoPrograma($programaID)
    {
        if (!self::TieneMigracion()) return null;
        $stmt = Conexion::Conectar()->prepare("SELECT VencimientoCuota FROM programa WHERE ProgramaID = :id");
        $stmt->execute([':id' => (int)$programaID]);
        $v = $stmt->fetchColumn();
        return $v ? strtolower($v) : null;
    }

    // Programas ACTIVOS para elegir en la página (los más recientes primero), con su calendario
    public static function ListarProgramas()
    {
        $conVence = self::TieneMigracion();
        return Conexion::Conectar()->query(
            "SELECT p.ProgramaID, p.NombrePrograma, p.Version, p.Sede, p.GradoAcademico, p.Codigo, p.FechaInicio, "
            . ($conVence ? "p.VencimientoCuota, p.PagoCadaMeses, p.PagoDia" : "NULL AS VencimientoCuota, NULL AS PagoCadaMeses, NULL AS PagoDia") . ",
                    (SELECT COUNT(*) FROM modulos m WHERE m.ProgramaId = p.ProgramaID AND m.estadomodulo != 'INACTIVO') AS Modulos,
                    (SELECT COUNT(*) FROM estudianteprograma ep WHERE ep.ProgramaID = p.ProgramaID AND ep.Estado IN ('ACTIVO', 'CONFIRMADO')) AS Estudiantes
             FROM programa p
             WHERE p.Estado = 1
             ORDER BY p.FechaInicio DESC, p.NombrePrograma"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Calendario de un programa: datos del programa, inicio/final guardado y módulos con
     * la fecha límite de cada uno (para la vista previa: con $vence en vez del guardado).
     */
    public static function CalendarioPrograma($programaID, $vence = null, $periodo = null)
    {
        $conVence = self::TieneMigracion();
        $stmt = Conexion::Conectar()->prepare(
            "SELECT ProgramaID, NombrePrograma, Version, Sede, GradoAcademico, Codigo, FechaInicio, Modulos, "
            . (self::TieneNumeroCuotas() ? "NumeroCuotas, " : "NULL AS NumeroCuotas, ")
            . ($conVence ? "VencimientoCuota, VencimientoDefinidoPor, VencimientoDefinidoEn, PagoCadaMeses, PagoDia, PagoDesde"
                         : "NULL AS VencimientoCuota, NULL AS VencimientoDefinidoPor, NULL AS VencimientoDefinidoEn, NULL AS PagoCadaMeses, NULL AS PagoDia, NULL AS PagoDesde") . "
             FROM programa WHERE ProgramaID = :id"
        );
        $stmt->execute([':id' => (int)$programaID]);
        $prog = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prog) return null;
        $guardado = $prog['VencimientoCuota'] ? strtolower($prog['VencimientoCuota']) : null;
        $vence = $vence ?: ($guardado ?: 'inicio');
        $modulos = self::ModulosPrograma($programaID);
        $venceModulo = $vence === 'final' ? 'final' : 'inicio';
        foreach ($modulos as &$m) {
            $m['FechaBase'] = ($venceModulo === 'final' ? $m['FechaFinal'] : $m['FechaInicio']) ?: null;
            $m['FechaLimite'] = self::FechaLimiteModulo($m, $venceModulo);
        }
        unset($m);

        // Pago periódico: el de pantalla, el guardado o uno sugerido (cada mes, desde el mes
        // del primer módulo y el día en que empieza)
        $periodoGuardado = $guardado === 'periodico' ? self::PeriodoValido($prog['PagoCadaMeses'], $prog['PagoDia'], $prog['PagoDesde']) : null;
        if (!$periodo) $periodo = $periodoGuardado;
        if (!$periodo) {
            $inicio = ($modulos[0]['FechaInicio'] ?? null) ?: ($prog['FechaInicio'] ?: date('Y-m-d'));
            $periodo = ['cada' => 1, 'dia' => (int)substr($inicio, 8, 2), 'desde' => substr($inicio, 0, 7) . '-01'];
        }
        // Fechas del pago periódico para el plan más largo del programa (al menos tantas como módulos)
        $stmt = Conexion::Conectar()->prepare(
            "SELECT MAX(pp.NumeroCuotas) FROM pagoprograma pp INNER JOIN estudianteprograma ep ON ep.idInscripcion = pp.idInscripcion
             WHERE ep.ProgramaID = :id AND pp.Estado != 'ANULADO' AND ep.Estado IN ('ACTIVO', 'CONFIRMADO')"
        );
        $stmt->execute([':id' => (int)$programaID]);
        $maxCuotas = min(60, max(1, (int)$stmt->fetchColumn(), count($modulos), (int)$prog['NumeroCuotas']));
        $fechasPeriodo = [];
        for ($k = 1; $k <= $maxCuotas; $k++) {
            list($f, $corrida) = self::FechaPeriodica($periodo, $k);
            $fechasPeriodo[] = ['numero' => $k, 'vence' => $f, 'corrida' => $corrida];
        }
        // N° de cuotas del programa (Plan de pagos); sin definir = uno por módulo
        $prog['NumeroCuotasDefinido'] = $prog['NumeroCuotas'] !== null;
        $prog['NumeroCuotas'] = self::NumeroCuotasDePrograma(['NumeroCuotas' => $prog['NumeroCuotas'], 'Modulos' => count($modulos) ?: $prog['Modulos']]);
        return ['programa' => $prog, 'numeroCuotasMigracion' => self::TieneNumeroCuotas(), 'venceGuardado' => $guardado, 'vence' => $vence, 'modulos' => $modulos,
                'periodo' => $periodo, 'periodoGuardado' => $periodoGuardado, 'fechasPeriodo' => $fechasPeriodo, 'migracion' => $conVence];
    }

    /**
     * Guarda el calendario del programa: inicio/final y las fechas límite fijadas a mano
     * ([Idmodulo => 'AAAA-MM-DD']; solo se guardan las que difieren del inicio/final).
     */
    public static function GuardarCalendarioPrograma($programaID, $vence, array $fechas, $periodo = null, $numeroCuotas = null)
    {
        if ($vence === 'periodico' && !$periodo) return 'sin_periodo';
        // Solo programas activos reciben calendario
        $stmt = Conexion::Conectar()->prepare("SELECT Estado FROM programa WHERE ProgramaID = :id");
        $stmt->execute([':id' => (int)$programaID]);
        if ((string)$stmt->fetchColumn() !== '1') return 'inactivo';
        if (!self::TieneMigracion()) return 'sin_migracion';
        $db = Conexion::Conectar();
        $modulos = self::ModulosPrograma($programaID);
        $db->beginTransaction();
        try {
            $periodico = $vence === 'periodico';
            // N° de cuotas del programa (migración 44): lo usa Pre-Registro
            if ($numeroCuotas !== null && self::TieneNumeroCuotas()) {
                $db->prepare("UPDATE programa SET NumeroCuotas = :n WHERE ProgramaID = :id")
                    ->execute([':n' => (int)$numeroCuotas, ':id' => (int)$programaID]);
            }
            $db->prepare(
                "UPDATE programa SET VencimientoCuota = :v, VencimientoDefinidoPor = :quien, VencimientoDefinidoEn = NOW(),
                        PagoCadaMeses = :cada, PagoDia = :dia, PagoDesde = :desde
                 WHERE ProgramaID = :id"
            )->execute([
                ':v' => $periodico ? 'PERIODICO' : ($vence === 'final' ? 'FINAL' : 'INICIO'),
                ':quien' => OrdenPagoModelos::ResponsableSesion(),
                ':cada' => $periodico ? $periodo['cada'] : null,
                ':dia' => $periodico ? $periodo['dia'] : null,
                ':desde' => $periodico ? $periodo['desde'] : null,
                ':id' => (int)$programaID,
            ]);
            // Con pago periódico no se tocan las fechas fijadas a mano en los módulos (no se usan)
            if ($periodico) {
                $db->commit();
                return 'ok';
            }
            $upd = $db->prepare("UPDATE modulos SET FechaLimitePago = :f WHERE Idmodulo = :id AND ProgramaId = :p");
            foreach ($modulos as $m) {
                $base = ($vence === 'final' ? $m['FechaFinal'] : $m['FechaInicio']) ?: null;
                $f = $fechas[(int)$m['Idmodulo']] ?? null;
                $upd->execute([':f' => ($f && $f !== $base) ? $f : null, ':id' => (int)$m['Idmodulo'], ':p' => (int)$programaID]);
            }
            $db->commit();
            return 'ok';
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    // ---------------------------------------------------------------------
    // PLAN DE CADA ESTUDIANTE
    // ---------------------------------------------------------------------

    /**
     * Fechas de cuotas cambiadas a estudiantes: [idInscripcion => [N° cuota => fecha]].
     * Con $idInscripcion, solo las de esa inscripción. Vacío si falta la migración.
     */
    public static function FechasEditadas($programaID = null, $idInscripcion = null)
    {
        if (!self::TieneMigracion()) return [];
        $stmt = Conexion::Conectar()->prepare(
            "SELECT f.idInscripcion, f.NumeroCuota, f.FechaVence FROM planpagofecha f"
            . ($idInscripcion ? " WHERE f.idInscripcion = :id"
                              : " INNER JOIN estudianteprograma ep ON ep.idInscripcion = f.idInscripcion WHERE ep.ProgramaID = :id")
        );
        $stmt->execute([':id' => (int)($idInscripcion ?: $programaID)]);
        $res = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $res[(int)$f['idInscripcion']][(int)$f['NumeroCuota']] = $f['FechaVence'];
        }
        return $res;
    }

    // Plazos ampliados de una inscripción con su motivo: [N° cuota => ['FechaVence','Motivo','RegistradoPor','RegistradoEn']]
    public static function PlazosAmpliados($idInscripcion)
    {
        if (!self::TieneMigracion()) return [];
        $stmt = Conexion::Conectar()->prepare(
            "SELECT NumeroCuota, FechaVence, Motivo, RegistradoPor, RegistradoEn FROM planpagofecha WHERE idInscripcion = :id ORDER BY NumeroCuota"
        );
        $stmt->execute([':id' => (int)$idInscripcion]);
        $res = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) $res[(int)$f['NumeroCuota']] = $f;
        return $res;
    }

    // Estudiantes del programa con N° de cuotas cambiado: [idInscripcion => cuotas fijas]
    public static function CuotasFijasPrograma($programaID)
    {
        if (!self::TieneMigracion()) return [];
        $stmt = Conexion::Conectar()->prepare(
            "SELECT idInscripcion, CuotasFijas FROM pagoprograma
             WHERE ProgramaID = :id AND Estado != 'ANULADO' AND CuotasFijas > 0"
        );
        $stmt->execute([':id' => (int)$programaID]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Montos de las primeras $cantidad cuotas pagadas (las que quedaron fijas al cambiar el
     * N° de cuotas). Se toman de los pagos registrados (pagomodulo) y no de las órdenes:
     * los programas cargados desde Excel tienen pagos sin orden.
     */
    public static function MontosFijos($idInscripcion, $cantidad)
    {
        if ((int)$cantidad <= 0) return [];
        // Un pago de una orden que cubre varias cuotas (migración 53) se reparte en partes
        // iguales entre ellas (la última lleva los centavos que sobren)
        $stmt = Conexion::Conectar()->prepare(
            "SELECT pm.montocuota, CASE WHEN op.IdOrdenPago IS NULL THEN 1 ELSE " . PagoModuloModelo::SqlCuotasDeOrden('op') . " END AS cuotas
             FROM pagomodulo pm LEFT JOIN ordenpago op ON op.IdOrdenPago = pm.IdOrdenPago
             WHERE pm.idinscripcion = :id AND pm.Estado = 'PAGADO'
             ORDER BY pm.NumeroCuota, pm.Idpagomodulo"
        );
        $stmt->execute([':id' => (int)$idInscripcion]);
        $montos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $n = max(1, (int)$f['cuotas']);
            $parte = floor((float)$f['montocuota'] / $n * 100) / 100;
            for ($k = 1; $k <= $n; $k++) {
                $montos[] = $k < $n ? $parte : round((float)$f['montocuota'] - $parte * ($n - 1), 2);
            }
            if (count($montos) >= (int)$cantidad) break;
        }
        return array_slice($montos, 0, (int)$cantidad);
    }

    /**
     * Inscripciones vigentes que coinciden con un C.I. o con el nombre (todas las palabras),
     * por apellido; o todas las de un programa ($programaID).
     */
    public static function BuscarInscripciones($texto, $programaID = 0)
    {
        $texto = trim(preg_replace('/\s+/', ' ', (string)$texto));
        $condiciones = [];
        $params = [];
        if ($programaID > 0) {
            $condiciones[] = "ep.ProgramaID = :programa";
            $params[':programa'] = (int)$programaID;
        } else {
            if (mb_strlen($texto) < 2) return [];
            if (ctype_digit(str_replace([' ', '-'], '', $texto))) {
                $condiciones[] = "CAST(e.Ci AS CHAR) LIKE :ci";
                $params[':ci'] = preg_replace('/\D/', '', explode('-', $texto)[0]) . '%';
            } else {
                foreach (array_slice(explode(' ', $texto), 0, 5) as $i => $palabra) {
                    $condiciones[] = "CONCAT_WS(' ', e.Nombre, e.Apaterno, e.Amaterno) LIKE :p$i";
                    $params[":p$i"] = '%' . $palabra . '%';
                }
            }
        }
        $conVence = self::TieneMigracion();
        $stmt = Conexion::Conectar()->prepare(
            "SELECT ep.idInscripcion, ep.ProgramaID, ep.Estado,
                    e.Ci, e.Complemento, TRIM(CONCAT_WS(' ', e.Apaterno, e.Amaterno, e.Nombre)) AS NombreLista,
                    p.NombrePrograma, p.Version, p.Sede, p.GradoAcademico, p.Codigo, "
                    . ($conVence ? "p.VencimientoCuota AS VencimientoPrograma" : "NULL AS VencimientoPrograma") . ",
                    (SELECT pp.NumeroCuotas FROM pagoprograma pp WHERE pp.idInscripcion = ep.idInscripcion AND pp.Estado != 'ANULADO'
                     ORDER BY pp.IdPagoPrograma DESC LIMIT 1) AS NumeroCuotas,
                    (SELECT COUNT(*) FROM pagoprograma pp WHERE pp.idInscripcion = ep.idInscripcion AND pp.Estado != 'ANULADO') AS TienePlan"
                    . ($conVence ? ",
                    (SELECT COUNT(*) FROM planpagofecha f WHERE f.idInscripcion = ep.idInscripcion) AS FechasPropias,
                    (SELECT COUNT(*) FROM pagoprogramacambio c WHERE c.idInscripcion = ep.idInscripcion) AS CambiosCuotas"
                                 : ", 0 AS FechasPropias, 0 AS CambiosCuotas") . "
             FROM estudianteprograma ep
             INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
             INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
             WHERE ep.Estado IN ('ACTIVO', 'CONFIRMADO') AND " . implode(' AND ', $condiciones) . "
             ORDER BY e.Apaterno, e.Amaterno, e.Nombre, p.FechaInicio DESC
             LIMIT " . ($programaID > 0 ? 500 : 30)
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Todo lo que hace falta para mostrar e imprimir el plan de una inscripción: estudiante,
     * programa (con su calendario), condiciones del pre-registro, módulos, resumen de pagos,
     * fechas propias y cambios del N° de cuotas.
     * @return array|null null si la inscripción no existe o no está vigente
     */
    public static function DetalleInscripcion($idInscripcion)
    {
        $conVence = self::TieneMigracion();
        $db = Conexion::Conectar();
        $stmt = $db->prepare(
            "SELECT ep.idInscripcion, ep.ProgramaID, ep.Estado, ep.FechaInscripcion, ep.costomatricula,
                    ep.porcentajeDescuento AS DescuentoMatriculaPct, ep.montoDescuento AS DescuentoMatriculaMonto,
                    e.EstudianteID, e.Ci, e.Complemento, e.Exp, e.Celular, e.Correo,
                    TRIM(CONCAT_WS(' ', e.Apaterno, e.Amaterno, e.Nombre)) AS NombreLista,
                    TRIM(CONCAT_WS(' ', e.Nombre, e.Apaterno, e.Amaterno)) AS NombreCompleto,
                    p.NombrePrograma, p.Version, p.Sede, p.GradoAcademico, p.Codigo, p.FechaInicio AS InicioPrograma,
                    p.DuracionMeses, "
                    . ($conVence ? "p.VencimientoCuota, p.VencimientoDefinidoPor, p.VencimientoDefinidoEn, p.PagoCadaMeses, p.PagoDia, p.PagoDesde,"
                                 : "NULL AS VencimientoCuota, NULL AS VencimientoDefinidoPor, NULL AS VencimientoDefinidoEn, NULL AS PagoCadaMeses, NULL AS PagoDia, NULL AS PagoDesde,") . "
                    (SELECT CONCAT_WS(' · ', pc.Banco, CONCAT('Cuenta N° ', pc.NumeroCuenta)) FROM programacuenta pc
                     WHERE pc.ProgramaID = ep.ProgramaID AND pc.TipoCuenta = 'CUOTAS' AND pc.Estado = 1
                     ORDER BY pc.Principal DESC, pc.ProgramaCuentaID LIMIT 1) AS CuentaCuotas
             FROM estudianteprograma ep
             INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
             INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
             WHERE ep.idInscripcion = :id AND ep.Estado IN ('ACTIVO', 'CONFIRMADO')"
        );
        $stmt->execute([':id' => (int)$idInscripcion]);
        $insc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$insc) return null;

        // Condiciones pactadas en el pre-registro (plan vigente)
        $stmt = $db->prepare(
            "SELECT IdPagoPrograma, TipoPlan, NumeroCuotas, MontoCuota, CostoTotalPrograma, PorcentajeDescuento, MontoDescuento,
                    MontoTotalPagar, CodigoGrupo, FechaRegistro" . ($conVence ? ", CuotasFijas" : ", 0 AS CuotasFijas") . "
             FROM pagoprograma WHERE idInscripcion = :id AND Estado != 'ANULADO'
             ORDER BY IdPagoPrograma DESC LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idInscripcion]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $cambios = [];
        if ($conVence) {
            $stmt = $db->prepare("SELECT * FROM pagoprogramacambio WHERE idInscripcion = :id ORDER BY IdCambio DESC");
            $stmt->execute([':id' => (int)$idInscripcion]);
            $cambios = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'inscripcion' => $insc,
            'plan' => $plan,
            'modulos' => self::ModulosPrograma($insc['ProgramaID']),
            'resumen' => PagoModuloModelo::ObtenerResumenPagoProgramaModelo($insc['idInscripcion'], $insc['ProgramaID']),
            'vence' => $insc['VencimientoCuota'] ? strtolower($insc['VencimientoCuota']) : null,
            'periodo' => $insc['VencimientoCuota'] === 'PERIODICO' ? self::PeriodoValido($insc['PagoCadaMeses'], $insc['PagoDia'], $insc['PagoDesde']) : null,
            'fechas' => self::FechasEditadas(null, $idInscripcion)[(int)$idInscripcion] ?? [],
            'plazos' => self::PlazosAmpliados($idInscripcion),
            'fijos' => $plan ? self::MontosFijos($idInscripcion, (int)$plan['CuotasFijas']) : [],
            'propios' => self::MontosPropios($idInscripcion),
            'cambios' => $cambios,
            'migracion' => $conVence,
        ];
    }

    /**
     * Cronograma con estado de cada cuota para una inscripción (pantalla y documento).
     * Sin calendario del programa se usa el inicio de cada módulo.
     * @param array|null $fechas fechas propias a mostrar (null = las guardadas)
     * @return array ['cuotas' => [...], 'vencidas' => int, 'numeroCuotas' => int]
     */
    public static function CalendarioInscripcion(array $detalle, $fechas = null)
    {
        $r = $detalle['resumen'];
        $n = max(1, (int)($r['numeroCuotasPlan'] ?? 0));
        $cuotas = self::Calendario($detalle['modulos'], $n, $r['costoTotal'], $r['montoCuotaPlan'] ?? 0, $detalle['vence'] ?: 'inicio', $detalle['fijos'], $detalle['periodo'] ?? null, $detalle['propios'] ?? []);
        $cuotas = self::AplicarFechas($cuotas, $fechas === null ? $detalle['fechas'] : $fechas);
        list($cuotas, $vencidas) = self::EstadoCuotas($cuotas, $r['totalPagado']);
        return ['cuotas' => $cuotas, 'vencidas' => $vencidas, 'numeroCuotas' => count($cuotas)];
    }

    /**
     * Guarda los plazos ampliados de un estudiante ([N° cuota => fecha], ya validados:
     * posteriores al calendario). Los que no cambian conservan su motivo, quién y cuándo;
     * los nuevos o cambiados llevan $motivo.
     */
    public static function GuardarFechasEstudiante($idInscripcion, array $fechas, $motivo = '')
    {
        if (!self::TieneMigracion()) return 'sin_migracion';
        $db = Conexion::Conectar();
        $quien = OrdenPagoModelos::ResponsableSesion();
        $antes = self::PlazosAmpliados($idInscripcion);
        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM planpagofecha WHERE idInscripcion = :id")->execute([':id' => (int)$idInscripcion]);
            $ins = $db->prepare(
                "INSERT INTO planpagofecha (idInscripcion, NumeroCuota, FechaVence, Motivo, RegistradoPor, RegistradoEn)
                 VALUES (:id, :n, :f, :motivo, :quien, :cuando)"
            );
            foreach ($fechas as $n => $f) {
                $igual = isset($antes[$n]) && $antes[$n]['FechaVence'] === $f;
                $ins->execute([
                    ':id' => (int)$idInscripcion, ':n' => (int)$n, ':f' => $f,
                    ':motivo' => $igual ? $antes[$n]['Motivo'] : mb_substr($motivo, 0, 255),
                    ':quien' => $igual ? $antes[$n]['RegistradoPor'] : $quien,
                    ':cuando' => $igual ? $antes[$n]['RegistradoEn'] : date('Y-m-d H:i:s'),
                ]);
            }
            $db->commit();
            return 'ok';
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Qué pasaría al cambiar el N° de cuotas (vista previa) o null + mensaje si no se puede.
     * Reglas: sin órdenes de cuota por pagar; las cuotas ya pagadas quedan
     * fijas; lo que falta se reparte en las cuotas nuevas (redondeo de Pre-Registro);
     * Al Contado, hasta 3 cuotas.
     * @return array ['ok' => bool, 'mensaje' => string, 'generadas', 'saldo', 'montoCuota', 'ultima', 'nuevas']
     */
    public static function SimularCambioCuotas(array $detalle, $nuevoN, $montoFijo = null)
    {
        $plan = $detalle['plan'];
        $r = $detalle['resumen'];
        $nuevoN = (int)$nuevoN;
        $montoFijo = $montoFijo !== null ? round((float)$montoFijo, 2) : null;
        $no = function ($m) { return ['ok' => false, 'mensaje' => $m]; };
        if (!$plan) return $no('El estudiante no tiene plan de pago registrado.');

        $stmt = Conexion::Conectar()->prepare(
            "SELECT NumeroOrden, Estado FROM ordenpago
             WHERE idinscripcion = :id AND Observaciones = 'CUOTA PROGRAMA' AND Estado <> 'ANULADO'
             ORDER BY IdOrdenPago"
        );
        $stmt->execute([':id' => (int)$detalle['inscripcion']['idInscripcion']]);
        $ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($ordenes as $o) {
            if ($o['Estado'] !== 'CONFIRMADO') {
                return $no('Tiene la orden de cuota ' . $o['NumeroOrden'] . ' sin pagar (o con voucher por validar). Primero regístrela como pagada o anúlela.');
            }
        }
        // Cuotas ya pagadas (quedan fijas): por los pagos registrados, no por las órdenes
        // (un pago de una orden que cubre varias cuotas cuenta como todas ellas)
        $stmt = Conexion::Conectar()->prepare(
            "SELECT COALESCE(SUM(CASE WHEN op.IdOrdenPago IS NULL THEN 1 ELSE " . PagoModuloModelo::SqlCuotasDeOrden('op') . " END), 0)
             FROM pagomodulo pm LEFT JOIN ordenpago op ON op.IdOrdenPago = pm.IdOrdenPago
             WHERE pm.idinscripcion = :id AND pm.Estado = 'PAGADO'"
        );
        $stmt->execute([':id' => (int)$detalle['inscripcion']['idInscripcion']]);
        $generadas = (int)$stmt->fetchColumn();
        $saldo = round((float)$r['saldoPendiente'], 2);
        if ($saldo <= 0) return $no('El programa ya está pagado en su totalidad: no hay cuotas que repartir.');
        $maximo = $plan['TipoPlan'] === 'DESCUENTO' ? 3 : 60;

        // Por monto de cuota: todas de ese monto y lo que sobra se suma a la última
        // (saldo 17 000 con cuotas de 2700 → 6 cuotas: 5 de 2700 y la última de 3500)
        if ($montoFijo !== null) {
            if ($montoFijo <= 0) return $no('Escriba el monto de cada cuota.');
            $nuevas = max(1, (int)floor(round($saldo / $montoFijo, 6)));
            $nuevoN = $generadas + $nuevas;
            if ($nuevoN > $maximo) return $no($maximo === 3 ? 'Al Contado se paga en hasta 3 cuotas: el monto es muy bajo.' : 'Saldrían más de 60 cuotas: el monto es muy bajo.');
            $monto = $nuevas === 1 ? $saldo : $montoFijo;
            if ($nuevoN === (int)$plan['NumeroCuotas'] && abs($monto - (float)$plan['MontoCuota']) < 0.005) {
                return $no('Ya tiene ese plan: ' . $nuevoN . ' cuotas de ' . number_format($monto, 2, '.', '') . '.');
            }
            return self::ConCuotasNuevas($detalle, [
                'ok' => true,
                'mensaje' => '',
                'generadas' => $generadas,
                'saldo' => $saldo,
                'nuevas' => $nuevas,
                'numeroCuotas' => $nuevoN,
                'montoCuota' => $monto,
                'ultima' => round($saldo - $monto * ($nuevas - 1), 2),
            ]);
        }

        if ($nuevoN <= $generadas) return $no('Ya tiene ' . $generadas . ' cuota(s) pagada(s): el nuevo N° de cuotas debe ser mayor.');
        if ($nuevoN > $maximo) return $no($maximo === 3 ? 'Al Contado se paga en hasta 3 cuotas.' : 'Máximo 60 cuotas.');
        // Con el mismo N° de cuotas también se puede: sirve para cambiar montos o fechas (2026-12-17)

        $nuevas = $nuevoN - $generadas;
        // El saldo se divide entre las cuotas nuevas (redondeo de Pre-Registro); después
        // se puede cambiar el monto de cada una en la tabla (CuotasNuevas)
        $monto = PagoProgramaModelos::CuotaRedondeada($saldo, $nuevas);
        return self::ConCuotasNuevas($detalle, [
            'ok' => true,
            'mensaje' => '',
            'generadas' => $generadas,
            'saldo' => $saldo,
            'nuevas' => $nuevas,
            'numeroCuotas' => $nuevoN,
            'montoCuota' => $monto,
            'ultima' => round($saldo - $monto * ($nuevas - 1), 2),
        ]);
    }

    /**
     * Agrega a la simulación las cuotas nuevas (las que siguen a las pagadas) con su monto
     * en partes iguales y su fecha límite según el calendario, para editarlas en pantalla:
     * 'cuotas' => [['numero', 'monto', 'vence' (o null)], ...]
     */
    private static function ConCuotasNuevas(array $detalle, array $sim)
    {
        $id = (int)$detalle['inscripcion']['idInscripcion'];
        $fijos = self::MontosFijos($id, $sim['generadas']);
        $total = round(array_sum($fijos) + $sim['saldo'], 2);
        $cal = self::Calendario($detalle['modulos'], $sim['numeroCuotas'], $total, $sim['montoCuota'],
            $detalle['vence'] ?: 'inicio', $fijos, $detalle['periodo'] ?? null);
        $sim['cuotas'] = [];
        foreach (array_slice($cal, count($fijos)) as $c) {
            $sim['cuotas'][] = ['numero' => $c['numero'], 'monto' => $c['monto'], 'vence' => $detalle['vence'] ? $c['vence'] : null];
        }
        $sim['conFechas'] = (bool)$detalle['vence'];
        $sim['montosPropios'] = self::TieneMontosPropios();
        return $sim;
    }

    /**
     * Cambia el N° de cuotas (o el monto de cada cuota, con $montoFijo) de un estudiante, con
     * motivo: ver SimularCambioCuotas. Desde 2026-12-17 también, por cada cuota nueva:
     *   $montos [N° => monto]: monto propio (todas menos la última, que lleva lo que falta);
     *           se guardan en planpagomonto solo los distintos al del plan (migración 54).
     *   $fechas [N° => AAAA-MM-DD]: fecha límite propia, solo posterior a la del calendario
     *           (plazo ampliado en planpagofecha, con el mismo motivo).
     */
    public static function CambiarNumeroCuotas($idInscripcion, $nuevoN, $motivo, $montoFijo = null, array $montos = [], array $fechas = [])
    {
        if (!self::TieneMigracion()) return ['ok' => false, 'mensaje' => 'Falta ejecutar la migración 39 (mantenimiento/programa_calendario_pagos.sql).'];
        $detalle = self::DetalleInscripcion($idInscripcion);
        if (!$detalle) return ['ok' => false, 'mensaje' => 'La inscripción no existe o ya no está vigente.'];
        $sim = self::SimularCambioCuotas($detalle, $nuevoN, $montoFijo);
        if (!$sim['ok']) return $sim;
        $nuevoN = $sim['numeroCuotas'];

        // Montos propios: la última cuota es lo que falta del saldo y debe quedar mayor a 0
        $propios = [];
        $fechasNuevas = [];
        $ultima = end($sim['cuotas']);
        $suma = 0.0;
        foreach ($sim['cuotas'] as $c) {
            $n = (int)$c['numero'];
            if ($ultima && $n === (int)$ultima['numero']) continue;
            $m = isset($montos[$n]) ? round((float)$montos[$n], 2) : (float)$c['monto'];
            if ($m <= 0) return ['ok' => false, 'mensaje' => 'El monto de la cuota ' . $n . ' debe ser mayor a 0.'];
            if (abs($m - (float)$sim['montoCuota']) >= 0.005) $propios[$n] = $m;
            $suma = round($suma + $m, 2);
        }
        if ($ultima && round($sim['saldo'] - $suma, 2) <= 0) {
            return ['ok' => false, 'mensaje' => 'Los montos suman Bs. ' . number_format($suma, 2, ',', '.') . ' y no dejan nada para la última cuota (saldo Bs. '
                . number_format($sim['saldo'], 2, ',', '.') . ').'];
        }
        if ($propios && !self::TieneMontosPropios()) {
            return ['ok' => false, 'mensaje' => 'Para guardar un monto distinto por cuota falta ejecutar la migración 54 (mantenimiento/plan_montos_inscripcion_eliminada.sql).'];
        }
        // Fechas: solo para ampliar el plazo (igual que en la tabla del cronograma)
        foreach ($sim['cuotas'] as $c) {
            $n = (int)$c['numero'];
            $f = isset($fechas[$n]) ? self::FechaValida($fechas[$n]) : null;
            if (!$f || $f === $c['vence']) continue;
            if ($c['vence'] && $f < $c['vence']) {
                return ['ok' => false, 'mensaje' => 'La cuota ' . $n . ' vence el ' . date('d/m/Y', strtotime($c['vence'])) . ' según el calendario: solo se puede ampliar.'];
            }
            $fechasNuevas[$n] = $f;
        }
        $plan = $detalle['plan'];
        $quien = OrdenPagoModelos::ResponsableSesion();
        $db = Conexion::Conectar();
        $db->beginTransaction();
        try {
            $db->prepare(
                "UPDATE pagoprograma SET NumeroCuotas = :n, MontoCuota = :m, CuotasFijas = :f WHERE IdPagoPrograma = :id"
            )->execute([':n' => (int)$nuevoN, ':m' => $sim['montoCuota'], ':f' => $sim['generadas'], ':id' => (int)$plan['IdPagoPrograma']]);
            $db->prepare(
                "INSERT INTO pagoprogramacambio (IdPagoPrograma, idInscripcion, NumeroCuotasAnterior, MontoCuotaAnterior,
                     NumeroCuotasNuevo, MontoCuotaNuevo, CuotasGeneradas, MontoPagado, Motivo, RegistradoPor)
                 VALUES (:pp, :id, :na, :ma, :nn, :mn, :g, :pag, :motivo, :quien)"
            )->execute([
                ':pp' => (int)$plan['IdPagoPrograma'], ':id' => (int)$idInscripcion,
                ':na' => $plan['NumeroCuotas'], ':ma' => $plan['MontoCuota'],
                ':nn' => (int)$nuevoN, ':mn' => $sim['montoCuota'], ':g' => $sim['generadas'],
                ':pag' => round((float)$detalle['resumen']['totalPagado'], 2),
                ':motivo' => mb_substr($motivo, 0, 255), ':quien' => $quien,
            ]);
            // Las fechas propias de cuotas que cambian de lugar ya no valen
            $db->prepare("DELETE FROM planpagofecha WHERE idInscripcion = :id AND NumeroCuota > :g")
               ->execute([':id' => (int)$idInscripcion, ':g' => $sim['generadas']]);
            $insFecha = $db->prepare(
                "INSERT INTO planpagofecha (idInscripcion, NumeroCuota, FechaVence, Motivo, RegistradoPor, RegistradoEn)
                 VALUES (:id, :n, :f, :motivo, :quien, NOW())"
            );
            foreach ($fechasNuevas as $n => $f) {
                $insFecha->execute([':id' => (int)$idInscripcion, ':n' => $n, ':f' => $f, ':motivo' => mb_substr($motivo, 0, 255), ':quien' => $quien]);
            }
            // Montos propios de las cuotas nuevas (los de antes ya no valen)
            if (self::TieneMontosPropios()) {
                $db->prepare("DELETE FROM planpagomonto WHERE idInscripcion = :id AND NumeroCuota > :g")
                   ->execute([':id' => (int)$idInscripcion, ':g' => $sim['generadas']]);
                $insMonto = $db->prepare("INSERT INTO planpagomonto (idInscripcion, NumeroCuota, Monto, RegistradoPor) VALUES (:id, :n, :m, :quien)");
                foreach ($propios as $n => $m) {
                    $insMonto->execute([':id' => (int)$idInscripcion, ':n' => $n, ':m' => $m, ':quien' => $quien]);
                }
            }
            $db->commit();
            return ['ok' => true, 'mensaje' => '', 'montosCambiados' => count($propios), 'fechasCambiadas' => count($fechasNuevas)] + $sim;
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    // Prefijo del motivo con que se guarda en pagoprogramacambio un cambio del total a pagar
    // (así el historial lo distingue de un cambio del N° de cuotas)
    const PREFIJO_CAMBIO_TOTAL = 'Total a pagar: ';

    /**
     * Cambia el total a pagar del programa SOLO para este estudiante (con motivo; 2026-12-17).
     * Caso: pagó con el costo antiguo (sin descuento) antes de que existiera el sistema, y su
     * plan quedó con el costo ya descontado: sus cuotas pasaban el total y no se podía generar
     * la orden siguiente. No toca el costo del programa ni a los demás estudiantes.
     * El total no puede quedar por debajo de lo ya pagado (más lo de vouchers extraviados).
     * Las cuotas siguen igual: la diferencia la absorbe la última (ver Calendario).
     */
    public static function CambiarTotalPagar($idInscripcion, $nuevoTotal, $motivo)
    {
        $no = function ($m) { return ['ok' => false, 'mensaje' => $m]; };
        if (!self::TieneMigracion()) return $no('Falta ejecutar la migración 39 (mantenimiento/programa_calendario_pagos.sql).');
        $detalle = self::DetalleInscripcion($idInscripcion);
        if (!$detalle) return $no('La inscripción no existe o ya no está vigente.');
        $plan = $detalle['plan'];
        if (!$plan) return $no('El estudiante no tiene plan de pago registrado.');
        $r = $detalle['resumen'];
        $nuevoTotal = round((float)$nuevoTotal, 2);
        $anterior = round((float)$plan['MontoTotalPagar'], 2);
        if ($nuevoTotal <= 0) return $no('Escriba el nuevo total a pagar.');
        if (abs($nuevoTotal - $anterior) < 0.005) return $no('Es el mismo total que ya tiene.');
        $minimo = round((float)$r['totalPagado'] + (float)$r['montoEnEspera'], 2);
        if ($nuevoTotal < $minimo - 0.005) {
            return $no('El total no puede ser menor a lo que ya pagó (Bs. ' . number_format($minimo, 2, ',', '.') . ').');
        }

        // Mismo criterio que la Carga rápida de pagos: costo = el mayor; descuento = costo - total
        $costo = max(round((float)$plan['CostoTotalPrograma'], 2), $nuevoTotal);
        $descuento = round($costo - $nuevoTotal, 2);
        $porcentaje = $costo > 0 ? min(100, round($descuento / $costo * 100, 2)) : 0;
        $texto = self::PREFIJO_CAMBIO_TOTAL . 'Bs. ' . number_format($anterior, 2, ',', '.') . ' → Bs. ' . number_format($nuevoTotal, 2, ',', '.') . '. ';

        $db = Conexion::Conectar();
        $db->beginTransaction();
        try {
            $db->prepare(
                "UPDATE pagoprograma SET CostoTotalPrograma = :c, MontoDescuento = :d, PorcentajeDescuento = :p, MontoTotalPagar = :t
                 WHERE IdPagoPrograma = :id"
            )->execute([':c' => $costo, ':d' => $descuento, ':p' => $porcentaje, ':t' => $nuevoTotal, ':id' => (int)$plan['IdPagoPrograma']]);
            // Historial: mismas cuotas antes y después; el motivo lleva el total anterior y el nuevo
            $db->prepare(
                "INSERT INTO pagoprogramacambio (IdPagoPrograma, idInscripcion, NumeroCuotasAnterior, MontoCuotaAnterior,
                     NumeroCuotasNuevo, MontoCuotaNuevo, CuotasGeneradas, MontoPagado, Motivo, RegistradoPor)
                 VALUES (:pp, :id, :n, :m, :n2, :m2, :g, :pag, :motivo, :quien)"
            )->execute([
                ':pp' => (int)$plan['IdPagoPrograma'], ':id' => (int)$idInscripcion,
                ':n' => $plan['NumeroCuotas'], ':m' => $plan['MontoCuota'],
                ':n2' => (int)$plan['NumeroCuotas'], ':m2' => (float)$plan['MontoCuota'],
                ':g' => (int)$plan['CuotasFijas'], ':pag' => round((float)$r['totalPagado'], 2),
                ':motivo' => mb_substr($texto . $motivo, 0, 255), ':quien' => OrdenPagoModelos::ResponsableSesion(),
            ]);
            $db->commit();
            return ['ok' => true, 'mensaje' => '', 'anterior' => $anterior, 'total' => $nuevoTotal,
                    'saldo' => max(0, round($nuevoTotal - (float)$r['totalPagado'], 2))];
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Al ampliar (o quitar) el plazo de una cuota que ya tiene su orden sin pagar, la orden
     * toma la nueva fecha límite (si no, la prórroga no serviría: el bloqueo de
     * calificaciones mira la fecha de la orden). Las órdenes sin pagar siguen a las cuotas
     * pagadas, como en el formulario de órdenes: la primera es la cuota (pagadas + 1).
     *   Ampliado:      la orden se corre a la nueva fecha, nunca se acorta.
     *   Plazo quitado: vuelve a la fecha del calendario solo si tenía la del plazo quitado.
     * @param array $cambios [N° cuota => ['antes' => fecha ampliada anterior|null, 'nueva' => fecha que vale ahora, 'ampliado' => bool]]
     * @return int órdenes actualizadas
     */
    public static function ActualizarOrdenesPlazo($idInscripcion, array $cambios)
    {
        if (!$cambios) return 0;
        $db = Conexion::Conectar();
        $stmt = $db->prepare("SELECT COUNT(*) FROM pagomodulo WHERE idinscripcion = :id AND Estado = 'PAGADO'");
        $stmt->execute([':id' => (int)$idInscripcion]);
        $pagadas = (int)$stmt->fetchColumn();
        $stmt = $db->prepare(
            "SELECT IdOrdenPago, FechaVencimiento FROM ordenpago
             WHERE idinscripcion = :id AND Observaciones = 'CUOTA PROGRAMA' AND Estado IN ('PENDIENTE', 'EXTRAVIADO')
             ORDER BY IdOrdenPago"
        );
        $stmt->execute([':id' => (int)$idInscripcion]);
        $upd = $db->prepare("UPDATE ordenpago SET FechaVencimiento = :f WHERE IdOrdenPago = :id AND Estado IN ('PENDIENTE', 'EXTRAVIADO')");
        $n = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $j => $o) {
            $c = $cambios[$pagadas + $j + 1] ?? null;
            if (!$c || !$c['nueva']) continue;
            $f = $o['FechaVencimiento'];
            $mover = $c['ampliado'] ? (!$f || $f < $c['nueva']) : ($c['antes'] && $f === $c['antes']);
            if ($mover && $f !== $c['nueva']) {
                $upd->execute([':f' => $c['nueva'], ':id' => (int)$o['IdOrdenPago']]);
                $n += $upd->rowCount();
            }
        }
        return $n;
    }

    // ---------------------------------------------------------------------
    // CALENDARIO ACADÉMICO
    // ---------------------------------------------------------------------

    /**
     * Fechas de pago de los programas ACTIVOS con calendario, para el Calendario del
     * personal: una por fecha y programa (no una por estudiante).
     *   Día fijo:      "Cuota N" (todas las fechas del plan más largo del programa).
     *   Inicio/final:  la fecha límite de cada módulo (ahí vencen las cuotas que empiezan en él).
     * @return array [['ProgramaID','NombrePrograma','CodigoPrograma','GradoAcademico','Sede','Fecha','Texto','Vence'], ...]
     */
    public static function FechasCalendarioProgramas($desde = null, $hasta = null, $programaID = null, $sede = null)
    {
        if (!self::TieneMigracion()) return [];
        $sql = "SELECT ProgramaID FROM programa WHERE Estado = 1 AND VencimientoCuota IS NOT NULL";
        $params = [];
        if ($programaID) { $sql .= " AND ProgramaID = :p"; $params[':p'] = (int)$programaID; }
        if ($sede) { $sql .= " AND Sede = :s"; $params[':s'] = $sede; }
        $stmt = Conexion::Conectar()->prepare($sql);
        $stmt->execute($params);
        $desde = $desde ? substr($desde, 0, 10) : null;
        $hasta = $hasta ? substr($hasta, 0, 10) : null;
        $res = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            $cal = self::CalendarioPrograma($pid);
            if (!$cal) continue;
            $p = $cal['programa'];
            $fechas = [];
            if ($cal['vence'] === 'periodico') {
                foreach ($cal['fechasPeriodo'] as $c) $fechas[] = [$c['vence'], 'Cuota ' . $c['numero']];
            } else {
                foreach ($cal['modulos'] as $k => $m) {
                    if ($m['FechaLimite']) $fechas[] = [$m['FechaLimite'], 'Cuota del ' . ($m['CodigoModulo'] ?: 'módulo ' . ($k + 1))];
                }
            }
            foreach ($fechas as $f) {
                if (($desde && $f[0] < $desde) || ($hasta && $f[0] > $hasta)) continue;
                $res[] = [
                    'ProgramaID' => (int)$pid, 'NombrePrograma' => $p['NombrePrograma'] . ' · ' . ($p['Version'] ?: 'V-1'),
                    'CodigoPrograma' => $p['Codigo'], 'GradoAcademico' => $p['GradoAcademico'], 'Sede' => $p['Sede'],
                    'Fecha' => $f[0], 'Texto' => $f[1], 'Vence' => self::TextoVencimiento($cal['vence'], $cal['periodo'], true),
                ];
            }
        }
        return $res;
    }

    /**
     * Cuotas del plan de un estudiante para su Calendario: las que aún no paga y todavía no
     * tienen orden de cuota (las que ya tienen orden salen con la fecha de la orden).
     * @param array $inscripciones [ProgramaID => idInscripcion]
     */
    public static function CuotasCalendarioEstudiante(array $inscripciones, $desde = null, $hasta = null)
    {
        if (!self::TieneMigracion()) return [];
        $desde = $desde ? substr($desde, 0, 10) : null;
        $hasta = $hasta ? substr($hasta, 0, 10) : null;
        $res = [];
        foreach ($inscripciones as $idInsc) {
            $d = self::DetalleInscripcion($idInsc);
            if (!$d || !$d['vence'] || !$d['resumen']['tienePlan'] || empty($d['modulos'])) continue;
            // Órdenes de cuota + cuotas pagadas sin orden (Carga rápida de pagos)
            $conOrden = PagoModuloModelo::CuotasNumeradasModelo(Conexion::Conectar(), (int)$idInsc);
            $i = $d['inscripcion'];
            $cuotasPlan = self::CalendarioInscripcion($d)['cuotas'];
            foreach ($cuotasPlan as $c) {
                if ($c['estado'] === 'PAGADA' || $c['numero'] <= $conOrden || !$c['vence']) continue;
                if (($desde && $c['vence'] < $desde) || ($hasta && $c['vence'] > $hasta)) continue;
                $res[] = [
                    'ProgramaID' => (int)$i['ProgramaID'], 'NombrePrograma' => $i['NombrePrograma'] . ' · ' . ($i['Version'] ?: 'V-1'),
                    'CodigoPrograma' => $i['Codigo'], 'GradoAcademico' => $i['GradoAcademico'], 'Sede' => $i['Sede'],
                    'Fecha' => $c['vence'], 'Numero' => $c['numero'], 'Total' => count($cuotasPlan),
                    'Monto' => $c['monto'], 'Ampliado' => $c['editada'],
                ];
            }
        }
        return $res;
    }

    // ---------------------------------------------------------------------
    // ÓRDENES DE CUOTA
    // ---------------------------------------------------------------------

    /**
     * Fecha límite y módulos de la cuota N° $numero de una inscripción, según el
     * calendario del programa (y las fechas propias del estudiante). La fecha va aunque
     * ya haya pasado (la orden sale vencida). null si el programa no tiene calendario
     * definido: las órdenes siguen como antes.
     * @return array|null ['numero', 'vence' (o null si el módulo no tiene fecha), 'modulos' => [Idmodulo, ...]]
     */
    public static function CuotaParaOrden($idInscripcion, $numero)
    {
        try {
            if (!self::TieneMigracion()) return null;
            $detalle = self::DetalleInscripcion($idInscripcion);
            if (!$detalle || !$detalle['vence'] || !$detalle['resumen']['tienePlan'] || empty($detalle['modulos'])) return null;
            $cal = self::CalendarioInscripcion($detalle);
            $cuota = $cal['cuotas'][(int)$numero - 1] ?? null;
            if (!$cuota) return null;
            $modulos = [];
            for ($k = $cuota['desde']; $k <= $cuota['hasta']; $k++) {
                $modulos[] = (int)$detalle['modulos'][$k]['Idmodulo'];
            }
            return ['numero' => (int)$numero, 'vence' => $cuota['vence'], 'modulos' => $modulos];
        } catch (Exception $e) {
            error_log('PlanPagosModelo::CuotaParaOrden: ' . $e->getMessage());
            return null;
        }
    }
}
