<?php
require_once __DIR__ . '/control-solicitud.php'; // corte de internet: sin envíos duplicados
require_once __DIR__ . '/validar-sesion.php';
ExigirSesionAjax(['ADM', 'SEC']); // Plan de pagos: Administración y Secretaría

/**
 * AJAX de la página "Plan de pagos".
 * Por programa (todos sus estudiantes con las mismas fechas):
 *   programas            → lista para elegir
 *   calendarioPrograma   → módulos con su fecha límite (vista previa con lo elegido en pantalla) y estudiantes
 *   guardarCalendario    → inicio/final y fechas límite fijadas a mano por módulo
 * Excepciones por estudiante:
 *   buscar               → inscripciones vigentes por C.I. o nombre
 *   detalle              → condiciones del pre-registro y cronograma (vista previa con fechas en pantalla)
 *   guardarFechas        → fechas propias de sus cuotas
 *   simularCuotas        → qué pasaría al cambiar el N° de cuotas (o el monto de cada cuota: montoCuota)
 *   cambiarCuotas        → cambia el N° de cuotas o el monto de cada cuota (con motivo), y el monto
 *                          y la fecha límite de cada cuota nueva (cuotaMonto[N], cuotaFecha[N])
 *   cambiarTotal         → total a pagar propio del estudiante (solo ADM, con motivo)
 * El documento para el estudiante: vistas/componentes/plan-pagos-estudiante.php.
 */
require_once __DIR__ . '/../modelos/planpagos.modelo.php';

$accion = $_POST['accion'] ?? '';
$idInscripcion = (int)($_POST['idInscripcion'] ?? 0);
$programaID = (int)($_POST['programaID'] ?? 0);
$venceElegido = in_array($_POST['vence'] ?? '', ['inicio', 'final', 'periodico'], true) ? $_POST['vence'] : null;

// Pago periódico elegido en pantalla (cada N meses, día, desde el mes AAAA-MM)
$periodoElegido = isset($_POST['pagoCada']) ? PlanPagosModelo::PeriodoValido($_POST['pagoCada'], $_POST['pagoDia'] ?? 0, $_POST['pagoDesde'] ?? '') : null;

// Cambio del plan por monto de cuota (en vez de N° de cuotas): todas de ese monto y el resto, en la última
$montoFijo = isset($_POST['montoCuota']) && is_numeric(str_replace(',', '.', $_POST['montoCuota'])) ? (float)str_replace(',', '.', $_POST['montoCuota']) : null;

// Fechas editadas en pantalla: fechas[clave] = AAAA-MM-DD (clave: N° de cuota o Idmodulo).
// null = usar las guardadas.
$fechasPantalla = null;
if (!empty($_POST['conFechas'])) {
    $fechasPantalla = [];
    foreach ((array)($_POST['fechas'] ?? []) as $k => $f) {
        $f = PlanPagosModelo::FechaValida($f);
        if ((int)$k > 0 && $f) $fechasPantalla[(int)$k] = $f;
    }
}

header('Content-Type: application/json; charset=utf-8');
$sinMigracion = 'Falta ejecutar la migración 39 (mantenimiento/programa_calendario_pagos.sql) en la base de datos.';

try {
    switch ($accion) {
        // ---------------- POR PROGRAMA ----------------
        case 'programas':
            echo json_encode(['success' => true, 'programas' => PlanPagosModelo::ListarProgramas(), 'migracion' => PlanPagosModelo::TieneMigracion()]);
            break;

        case 'calendarioPrograma':
            $cal = PlanPagosModelo::CalendarioPrograma($programaID, $venceElegido, $periodoElegido);
            if (!$cal) {
                echo json_encode(['success' => false, 'mensaje' => 'Programa no encontrado']);
                break;
            }
            foreach ($cal['modulos'] as &$m) {
                if ($fechasPantalla !== null) {
                    $m['FechaLimite'] = $fechasPantalla[(int)$m['Idmodulo']] ?? $m['FechaBase'];
                }
                $m['Editada'] = $m['FechaLimite'] !== $m['FechaBase'];
            }
            unset($m);
            $cal['estudiantes'] = PlanPagosModelo::BuscarInscripciones('', $programaID);
            echo json_encode(['success' => true] + $cal);
            break;

        case 'guardarCalendario':
            if (!$programaID || !$venceElegido) {
                echo json_encode(['success' => false, 'mensaje' => 'Elija el programa y cuándo vencen las cuotas']);
                break;
            }
            // N° de cuotas del programa: entero de 1 a 60 (vacío = no se cambia)
            $textoCuotas = trim((string)($_POST['numeroCuotas'] ?? ''));
            $numeroCuotas = null;
            if ($textoCuotas !== '') {
                if (!ctype_digit($textoCuotas) || (int)$textoCuotas < 1 || (int)$textoCuotas > 60) {
                    echo json_encode(['success' => false, 'mensaje' => 'El N° de cuotas del programa debe ser un número entero entre 1 y 60.']);
                    break;
                }
                if (!PlanPagosModelo::TieneNumeroCuotas()) {
                    echo json_encode(['success' => false, 'mensaje' => 'Falta ejecutar la migración 44 (mantenimiento/programa_numero_cuotas.sql) para guardar el N° de cuotas.']);
                    break;
                }
                $numeroCuotas = (int)$textoCuotas;
            }
            $r = PlanPagosModelo::GuardarCalendarioPrograma($programaID, $venceElegido, $fechasPantalla ?: [], $periodoElegido, $numeroCuotas);
            echo json_encode($r === 'ok' ? ['success' => true]
                : ['success' => false, 'mensaje' => $r === 'sin_periodo' ? 'Revise cada cuántos meses, el día (1 a 31) y el mes del primer pago.'
                    : ($r === 'inactivo' ? 'El programa está inactivo: solo los programas activos pueden tener calendario de pagos.' : $sinMigracion)]);
            break;

        // ---------------- POR ESTUDIANTE ----------------
        case 'buscar':
            echo json_encode(['success' => true, 'inscripciones' => PlanPagosModelo::BuscarInscripciones(mb_substr((string)($_POST['texto'] ?? ''), 0, 80))]);
            break;

        case 'detalle':
            $detalle = PlanPagosModelo::DetalleInscripcion($idInscripcion);
            if (!$detalle) {
                echo json_encode(['success' => false, 'mensaje' => 'La inscripción no existe o ya no está vigente']);
                break;
            }
            $calendario = $detalle['resumen']['tienePlan'] && $detalle['modulos'] ? PlanPagosModelo::CalendarioInscripcion($detalle, $fechasPantalla) : null;
            $i = $detalle['inscripcion'];
            $p = $detalle['plan'];
            echo json_encode([
                'success' => true,
                'inscripcion' => [
                    'idInscripcion' => (int)$i['idInscripcion'],
                    'programaID' => (int)$i['ProgramaID'],
                    'estudiante' => $i['NombreLista'],
                    'ci' => $i['Ci'] . (!empty($i['Complemento']) ? '-' . $i['Complemento'] : ''),
                    'programa' => $i['NombrePrograma'] . (!empty($i['Version']) ? ' · ' . $i['Version'] : ''),
                    'codigo' => $i['Codigo'],
                    'sede' => $i['Sede'],
                    'grado' => $i['GradoAcademico'],
                ],
                // Lo pactado en el pre-registro (plan vigente)
                'condiciones' => $p ? [
                    'plan' => PlanPagosModelo::NombrePlan($p['TipoPlan']) . (!empty($p['CodigoGrupo']) ? ' · ' . $p['CodigoGrupo'] : ''),
                    'tipoPlan' => $p['TipoPlan'],
                    'numeroCuotas' => (int)$p['NumeroCuotas'],
                    'costoPrograma' => (float)$p['CostoTotalPrograma'],
                    'descuentoPct' => (float)$p['PorcentajeDescuento'],
                    'descuentoMonto' => (float)$p['MontoDescuento'],
                    'totalPagar' => (float)$p['MontoTotalPagar'],
                    'matricula' => (float)$i['costomatricula'],
                    'cuentaCuotas' => $i['CuentaCuotas'],
                ] : null,
                'plan' => [
                    'tienePlan' => $detalle['resumen']['tienePlan'],
                    'costoTotal' => $detalle['resumen']['costoTotal'],
                    'pagado' => $detalle['resumen']['totalPagado'],
                    'saldo' => $detalle['resumen']['saldoPendiente'],
                ],
                'modulos' => array_map(function ($m) {
                    return ['codigo' => $m['CodigoModulo'], 'nombre' => $m['NombreModulo'], 'inicio' => $m['FechaInicio'], 'final' => $m['FechaFinal']];
                }, $detalle['modulos']),
                'vencePrograma' => $detalle['vence'],
                'textoVence' => $detalle['vence'] ? PlanPagosModelo::TextoVencimiento($detalle['vence'], $detalle['periodo'], true) : '',
                'calendarioDefinidoPor' => $i['VencimientoDefinidoPor'],
                'calendarioDefinidoEn' => $i['VencimientoDefinidoEn'],
                // Solo los plazos guardados que aún amplían (si el calendario cambió y quedaron antes, no valen)
                'fechasGuardadas' => (object)($calendario ? array_filter($detalle['fechas'], function ($f, $n) use ($detalle) {
                    $c = PlanPagosModelo::CalendarioInscripcion($detalle, [])['cuotas'][$n - 1] ?? null;
                    return $c && (!$c['venceModulo'] || $f > $c['venceModulo']);
                }, ARRAY_FILTER_USE_BOTH) : []),
                // Plazos ampliados guardados, con motivo: {N° cuota: {fecha, motivo, quien, cuando}}
                'plazos' => (object)array_map(function ($p) {
                    return ['fecha' => $p['FechaVence'], 'motivo' => $p['Motivo'], 'quien' => $p['RegistradoPor'], 'cuando' => $p['RegistradoEn']];
                }, $detalle['plazos']),
                'cambios' => array_map(function ($c) {
                    return ['antes' => (int)$c['NumeroCuotasAnterior'], 'despues' => (int)$c['NumeroCuotasNuevo'], 'monto' => (float)$c['MontoCuotaNuevo'],
                            // Cambio del total a pagar (no del N° de cuotas): el motivo ya dice de cuánto a cuánto
                            'esTotal' => strpos((string)$c['Motivo'], PlanPagosModelo::PREFIJO_CAMBIO_TOTAL) === 0,
                            'motivo' => $c['Motivo'], 'quien' => $c['RegistradoPor'], 'cuando' => $c['RegistradoEn']];
                }, $detalle['cambios']),
                'calendario' => $calendario,
                'migracion' => $detalle['migracion'],
            ]);
            break;

        case 'guardarFechas':
            $detalle = PlanPagosModelo::DetalleInscripcion($idInscripcion);
            if (!$detalle || !$detalle['resumen']['tienePlan']) {
                echo json_encode(['success' => false, 'mensaje' => !$detalle ? 'La inscripción no existe o ya no está vigente' : 'El estudiante no tiene plan de pago registrado.']);
                break;
            }
            // Plazo ampliado: solo fechas POSTERIORES a la del calendario, de cuotas que existen;
            // los nuevos o cambiados llevan motivo
            $base = PlanPagosModelo::CalendarioInscripcion($detalle, []);
            $antes = $detalle['plazos'];
            $fechas = [];
            $nuevos = 0;
            $error = null;
            foreach ($base['cuotas'] as $c) {
                $f = $fechasPantalla[$c['numero']] ?? null;
                if (!$f || $f === $c['vence']) continue;
                if ($c['vence'] && $f < $c['vence']) {
                    $error = 'La cuota ' . $c['numero'] . ' vence el ' . date('d/m/Y', strtotime($c['vence']))
                        . ' según el calendario del programa: el plazo solo se puede ampliar (una fecha posterior).';
                    break;
                }
                $fechas[$c['numero']] = $f;
                if (!isset($antes[$c['numero']]) || $antes[$c['numero']]['FechaVence'] !== $f) $nuevos++;
            }
            $motivo = trim((string)($_POST['motivo'] ?? ''));
            if (!$error && $nuevos && mb_strlen($motivo) < 5) $error = 'Escriba el motivo de la ampliación del plazo (al menos 5 letras).';
            if ($error) {
                echo json_encode(['success' => false, 'mensaje' => $error]);
                break;
            }
            $r = PlanPagosModelo::GuardarFechasEstudiante($idInscripcion, $fechas, $motivo);
            if ($r !== 'ok') {
                echo json_encode(['success' => false, 'mensaje' => $sinMigracion]);
                break;
            }
            // Las órdenes ya generadas (sin pagar) de las cuotas con plazo nuevo o quitado toman la fecha que vale ahora
            $cambiosOrden = [];
            foreach ($base['cuotas'] as $c) {
                $n = $c['numero'];
                $antesF = $antes[$n]['FechaVence'] ?? null;
                $ahora = $fechas[$n] ?? null;
                if ($antesF === $ahora) continue;
                $cambiosOrden[$n] = ['antes' => $antesF, 'nueva' => $ahora ?: $c['vence'], 'ampliado' => (bool)$ahora];
            }
            echo json_encode(['success' => true, 'editadas' => count($fechas),
                              'ordenesActualizadas' => PlanPagosModelo::ActualizarOrdenesPlazo($idInscripcion, $cambiosOrden)]);
            break;

        case 'simularCuotas':
            $detalle = PlanPagosModelo::DetalleInscripcion($idInscripcion);
            if (!$detalle) {
                echo json_encode(['success' => false, 'mensaje' => 'La inscripción no existe o ya no está vigente']);
                break;
            }
            $sim = PlanPagosModelo::SimularCambioCuotas($detalle, (int)($_POST['numeroCuotas'] ?? 0), $montoFijo);
            echo json_encode(['success' => true, 'simulacion' => $sim]);
            break;

        case 'cambiarCuotas':
            $motivo = trim((string)($_POST['motivo'] ?? ''));
            if (mb_strlen($motivo) < 5) {
                echo json_encode(['success' => false, 'mensaje' => 'Escriba el motivo del cambio (al menos 5 letras).']);
                break;
            }
            // Monto y fecha límite de cada cuota nueva, editados en la tabla del cambio: cuotaMonto[N], cuotaFecha[N]
            $montosCuota = [];
            foreach ((array)($_POST['cuotaMonto'] ?? []) as $n => $m) {
                $m = str_replace(',', '.', trim((string)$m));
                if ((int)$n > 0 && is_numeric($m)) $montosCuota[(int)$n] = (float)$m;
            }
            $fechasCuota = [];
            foreach ((array)($_POST['cuotaFecha'] ?? []) as $n => $f) {
                if ((int)$n > 0 && trim((string)$f) !== '') $fechasCuota[(int)$n] = (string)$f;
            }
            $r = PlanPagosModelo::CambiarNumeroCuotas($idInscripcion, (int)($_POST['numeroCuotas'] ?? 0), $motivo, $montoFijo, $montosCuota, $fechasCuota);
            echo json_encode(['success' => $r['ok'], 'mensaje' => $r['mensaje']] + $r);
            break;

        // Total a pagar propio de un estudiante (solo ADM, con motivo; 2026-12-17)
        case 'cambiarTotal':
            if (($_SESSION['Tipo'] ?? '') !== 'ADM') {
                echo json_encode(['success' => false, 'mensaje' => 'Solo el administrador cambia el total a pagar']);
                break;
            }
            $motivo = trim((string)($_POST['motivo'] ?? ''));
            if (mb_strlen($motivo) < 5) {
                echo json_encode(['success' => false, 'mensaje' => 'Escriba el motivo del cambio (al menos 5 letras).']);
                break;
            }
            $totalTexto = str_replace(',', '.', trim((string)($_POST['total'] ?? '')));
            if (!is_numeric($totalTexto)) {
                echo json_encode(['success' => false, 'mensaje' => 'Escriba el nuevo total a pagar.']);
                break;
            }
            $r = PlanPagosModelo::CambiarTotalPagar($idInscripcion, (float)$totalTexto, $motivo);
            echo json_encode(['success' => $r['ok'], 'mensaje' => $r['mensaje']] + $r);
            break;

        default:
            echo json_encode(['success' => false, 'mensaje' => 'Acción no válida']);
    }
} catch (Exception $e) {
    error_log('Error en planpagos.ajax.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'mensaje' => 'No se pudo completar la operación']);
}
