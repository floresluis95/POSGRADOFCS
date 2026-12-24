<?php
/**
 * Planilla de matriculados en Excel (Reportes > Por programa): réplica de la planilla
 * "Reg. ..." que Posgrado llenaba a mano, con los datos del sistema.
 * Tres filas por estudiante: monto, N° de voucher y fecha de cada pago.
 *
 * Los datos salen de ReporteGestionModelo (mismos montos y notas que el Reporte final de
 * gestión). Lo que el sistema no registra (categoría, género, resoluciones...) queda vacío
 * para llenarlo en Excel.
 */
require_once __DIR__ . '/../core/libroexcel.php';
require_once __DIR__ . '/../modelos/reportegestion.modelo.php';
require_once __DIR__ . '/../modelos/requisito.modelo.php';
require_once __DIR__ . '/../modelos/institucion.modelo.php';
require_once __DIR__ . '/../modelos/planpagos.modelo.php';
require_once __DIR__ . '/../modelos/estudiantes.modelo.php'; // códigos de expedido y complemento

class PlanillaMatriculadosControladores
{
    // Colores de la planilla original
    const VERDE = 'C2D69A', VERDE_CLARO = 'D7E4BC', NARANJA = 'FBD4B4', NARANJA_CLARO = 'FDE9D9',
          CELESTE = 'B8CCE4', AZUL = '002060', ROJO = 'FF0000', GRIS = 'D9D9D9';

    // Descuentos sobre los ingresos, como en la planilla original
    const UTO_MATRICULA = 0.2, UTO_CUOTAS = 0.1, IVA_IT = 0.13;

    /** Envía el archivo al navegador. @return bool false si el programa no existe */
    public static function Descargar($programaID)
    {
        $d = $programaID ? ReporteGestionModelo::DatosModelo($programaID) : null;
        if (!$d) return false;
        $bytes = self::Armar($d);
        $codigo = trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $d['programa']['Codigo']), '_') ?: $programaID;
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Planilla_Matriculados_' . $codigo . '_' . date('d-m-Y') . '.xlsx"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-cache');
        echo $bytes;
        return true;
    }

    // Los textos se guardan con htmlspecialchars: se decodifican antes de escribirlos
    private static function Mayus($t)
    {
        return mb_strtoupper(trim(html_entity_decode((string) $t, ENT_QUOTES, 'UTF-8')), 'UTF-8');
    }

    /** Pagos validados por N° de cuota; sin número (o repetido) van a la siguiente cuota libre */
    private static function CuotasPagadas(array $historial)
    {
        $cuotas = $sueltas = [];
        foreach ($historial['Cuotas'] ?? [] as $c) {
            if ($c['Estado'] !== 'PAGADO') continue;
            $n = (int) $c['NumeroCuota'];
            if ($n > 0 && !isset($cuotas[$n])) $cuotas[$n] = $c; else $sueltas[] = $c;
        }
        foreach ($sueltas as $c) {
            for ($n = 1; isset($cuotas[$n]); $n++);
            $cuotas[$n] = $c;
        }
        return $cuotas;
    }

    /** "M-1 NOMBRE (docente Del ... al ... Inf. ...)" */
    private static function TextoModulo(array $m)
    {
        $f = function ($x) { return $x ? date('d/m/Y', strtotime($x)) : ''; };
        $detalle = trim(html_entity_decode(trim($m['DocenteMenciones'] . ' ' . $m['Docente']), ENT_QUOTES, 'UTF-8')
            . ($m['FechaInicio'] ? ' Del ' . $f($m['FechaInicio']) : '')
            . ($m['FechaFinal'] ? ' al ' . $f($m['FechaFinal']) : '')
            . ($m['FechaAprobacionNotas'] ? ' Inf. ' . $f($m['FechaAprobacionNotas']) : ''));
        return self::Mayus($m['Nombre']) . ($detalle !== '' ? ' (' . $detalle . ')' : '');
    }

    private static function Armar(array $d)
    {
        $p = $d['programa'];
        $modulos = array_values($d['modulos']);
        $requisitos = RequisitoModelo::ListarActivosModelo($p['ProgramaID']);
        $matricula = (float) $p['CostoMatricula'];
        $numeroCuotas = max(1, PlanPagosModelo::NumeroCuotasDePrograma(
            ['NumeroCuotas' => $p['NumeroCuotas'] ?? null, 'Modulos' => count($modulos) ?: $p['Modulos']]));

        $pagos = [];
        $nC = $numeroCuotas;
        foreach ($d['estudiantes'] as $i => $e) {
            $pagos[$i] = self::CuotasPagadas($e['Historial'] ?: []);
            if ($pagos[$i]) $nC = max($nC, max(array_keys($pagos[$i])));
        }
        $nR = max(1, count($requisitos));
        $nM = max(1, count($modulos));

        // ---- Columnas (el número de requisitos, cuotas y módulos depende del programa) ----
        $cReq = 19;                       // S
        $cTram = $cReq + $nR + 1;
        $cMat = $cTram + 2;
        $cCuota = $cMat + 1;
        $cFinC = $cMat + $nC;
        $cTotal = $cFinC + 2;
        $cObs = $cTotal + 2;
        $cDeuda = $cObs + 2;
        $cMod = $cDeuda + 3;
        $cFinM = $cMod + $nM - 1;
        $cTit = $cFinM + 2;               // HIS, CER, ACTA, CD
        $cTesis = $cTit + 5;              // TÍTULO, FECHA, CALF.

        // ---- Filas: el encabezado crece si hay más de 19 módulos (o 17 requisitos) ----
        $extra = max(0, $nM - 19, $nR - 17);
        $cab = 22 + $extra;               // grupos; $cab + 1 = títulos de columna
        $ini = $cab + 3;                  // primer estudiante
        $min = (float) $d['notaMinima'];

        $x = new LibroExcel('PLANILLA OFICIAL');
        $R = ['LibroExcel', 'Ref'];
        $st = function (array $e) use ($x) { return $x->Estilo($e); };

        $anchos = [1 => 1.14, 3.71, 31, 1.71, 10.5, 8.57, 4, 9, 16, 31, 12, 10, 10.5, 27, 9.3, 9.3, 10.5, 1.71];
        foreach ($anchos as $c => $a) $x->Ancho($c, $a);
        for ($c = $cReq; $c < $cReq + $nR; $c++) $x->Ancho($c, 3.71);
        foreach ([$cTram - 1, $cTram + 1, $cTotal - 1, $cTotal + 1, $cObs + 1, $cDeuda + 1, $cDeuda + 2, $cFinM + 1, $cTit + 4] as $c) $x->Ancho($c, 1.71);
        $x->Ancho($cTram, 7.71);
        for ($c = $cMat; $c <= $cFinC; $c++) $x->Ancho($c, 11);
        $x->Ancho($cTotal, 12);
        $x->Ancho($cObs, 17);
        $x->Ancho($cDeuda, 11.3);
        for ($c = $cMod; $c <= $cFinM; $c++) $x->Ancho($c, 6.29);
        for ($c = $cTit; $c < $cTit + 4; $c++) $x->Ancho($c, 6);
        $x->Ancho($cTesis, 105.7);
        $x->Ancho($cTesis + 1, 24);
        $x->Ancho($cTesis + 2, 7);

        // ---- Encabezado: institución, franja y título ----
        $inst = $st(['fuente' => 'Times New Roman', 'letra' => 10, 'negrita' => true]);
        $x->Poner(2, 6, self::Mayus(InstitucionModelo::Universidad()), $inst);
        $x->Poner(3, 6, 'DIRECCIÓN DE POSGRADO', $inst);
        $x->Pintar(5, 2, 9, $st(['fondo' => self::ROJO]));
        $x->Pintar(5, 10, 15, $st(['fondo' => self::AZUL]));
        $x->Poner(8, 5, 'PLANILLA DE MATRICULADOS', $st(['letra' => 20, 'negrita' => true, 'h' => 'left']));
        $x->Combinar(8, 5, 10, 15);

        self::CuadroPrograma($x, $d, $matricula, $numeroCuotas);

        // ---- Escalera de requisitos: cada uno en su columna, con su número hacia abajo ----
        $marca = $st(['negrita' => true, 'h' => 'center', 'fondo' => self::NARANJA_CLARO]);
        $marcaPar = $st(['h' => 'center']);
        foreach ($requisitos as $k => $r) {
            $f0 = max(2, 19 + $extra - $nR) + $k;
            $col = $cReq + $k;
            $impar = $k % 2 === 0;
            $x->Poner($f0, $col + 1, self::Mayus($r['Nombre']), $st(['negrita' => $impar] + ($impar ? ['fondo' => self::NARANJA_CLARO] : [])));
            if ($impar) $x->Pintar($f0, $col + 2, max($cMat + 1, $col + 8), $st(['fondo' => self::NARANJA_CLARO]));
            for ($f = $f0; $f < $cab; $f++) $x->Poner($f, $col, $k + 1, $impar ? $marca : $marcaPar);
        }

        // ---- Escalera de módulos: M-1 con su docente y fechas; "x" hacia abajo ----
        foreach ($modulos as $k => $m) {
            $f0 = 3 + $k;
            $col = $cMod + $k;
            $fondo = $k % 2 === 0 ? ['fondo' => self::VERDE_CLARO] : [];
            $x->Poner($f0, $col, 'M-' . ($k + 1), $st(['letra' => 10, 'negrita' => true, 'h' => 'center'] + $fondo));
            $x->Poner($f0, $col + 1, self::TextoModulo($m), $st(['letra' => 10, 'negrita' => true] + $fondo));
            if ($fondo) $x->Pintar($f0, $col + 2, $cTesis + 2, $st($fondo));
            for ($f = $f0 + 1; $f < $cab; $f++) $x->Poner($f, $col, 'x', $st(['letra' => 10, 'negrita' => (bool) $fondo, 'h' => 'center'] + $fondo));
        }

        // ---- Resumen de costos sobre la columna T. PAGO ----
        $et = $st(['letra' => 10, 'h' => 'right']);
        $val = $st(['letra' => 10, 'h' => 'right']);
        $valB = $st(['letra' => 10, 'h' => 'right', 'negrita' => true]);
        $costo = (float) $p['Costo'];
        $total = round($matricula + $costo, 2);
        $x->Poner(17, $cFinC, 'MATRICULA', $et);
        $x->Formula(17, $cTotal, 'E17', $matricula, $valB);
        $x->Poner(18, $cFinC, 'CUOTA', $et);
        $x->Formula(18, $cTotal, 'E18', $costo / $numeroCuotas, $st(['letra' => 10, 'h' => 'right', 'formato' => '#,##0.00']));
        $x->Poner(19, $cFinC, 'Nº cuota', $et);
        $x->Formula(19, $cTotal, 'E19', $numeroCuotas, $val);
        $x->Poner(20, $cFinC, 'SUB TOT CUOTAS', $et);
        $x->Formula(20, $cTotal, 'ROUND((' . $R(18, $cTotal) . '*' . $R(19, $cTotal) . ')+' . $R(17, $cTotal) . ',2)', $total, $valB);

        self::Cabecera($x, $cab, compact('cReq', 'nR', 'cTram', 'cMat', 'nC', 'cFinC', 'cTotal', 'cObs', 'cDeuda', 'cMod', 'nM', 'cFinM', 'cTit', 'cTesis'), $total);

        // ---- Estudiantes ----
        $b = ['borde' => 'todo'];
        $E = [
            'n' => $st($b + ['h' => 'center']), 'nombre' => $st($b + ['h' => 'left', 'ajustar' => true]),
            'dato' => $st($b + ['letra' => 8, 'ajustar' => true]), 'datoN' => $st($b + ['letra' => 8, 'h' => 'left', 'formato' => '0']),
            'correo' => $st($b + ['letra' => 9, 'color' => '0000FF', 'ajustar' => true]),
            'sino' => $st($b + ['h' => 'center']), 'tramite' => $st($b + ['h' => 'center', 'fondo' => self::GRIS]),
            'monto' => $st($b + ['h' => 'right']), 'total' => $st($b + ['letra' => 11, 'h' => 'right']),
            'obs' => $st($b + ['h' => 'left', 'ajustar' => true]), 'nota' => $st($b + ['letra' => 11, 'h' => 'center', 'formato' => '0']),
            'titulo' => $st($b + ['fuente' => 'Calibri', 'h' => 'left', 'ajustar' => true]),
            'fecha' => $st($b + ['letra' => 10, 'negrita' => true, 'h' => 'center', 'formato' => 'dd/mm/yyyy']),
            'calf' => $st($b + ['letra' => 10, 'negrita' => true, 'h' => 'center']),
            'chico' => $st($b + ['letra' => 5]), 'chicoGris' => $st($b + ['letra' => 5, 'fondo' => self::GRIS]),
            'voucher' => $st($b + ['letra' => 5, 'h' => 'right']), 'fechaPago' => $st($b + ['letra' => 5, 'h' => 'right', 'formato' => 'd/m/yyyy']),
        ];
        $sumas = array_fill(0, $nC + 1, 0.0); // matrícula y cada cuota
        $sumaTramite = 0.0;
        $f = $ini;
        foreach ($d['estudiantes'] as $i => $e) {
            $x->Alto($f, 24.95);
            $x->Alto($f + 1, 6.95);
            $x->Alto($f + 2, 6.95);
            $m = $e['Montos'] ?: ['CostoTotal' => 0, 'CostoMatricula' => 0, 'MontoDescuentoTotal' => 0, 'PorcentajeDescuento' => 0];

            // Datos personales
            if ($i === 0) $x->Poner($f, 2, 1, $E['n']);
            else $x->Formula($f, 2, $R($f - 3, 2) . '+1', $i + 1, $E['n']);
            $x->Poner($f, 3, self::Mayus($e['NombreLista']), $E['nombre']);
            $porcentaje = (float) $m['PorcentajeDescuento'];
            $x->Poner($f, 5, $porcentaje > 0 ? 'DESC. ' . rtrim(rtrim(number_format($porcentaje, 2, '.', ''), '0'), '.') . '%'
                : ((float) $m['MontoDescuentoTotal'] > 0 ? 'CON DESCUENTO' : 'NINGUNO'), $E['dato']);
            $complemento = EstudiantesModelos::ComplementoLimpio($e['Complemento']);
            $x->Poner($f, 6, $complemento === '' ? (int) $e['Ci'] : $e['Ci'] . '-' . $complemento, $E['datoN']);
            $x->Combinar($f, 6, $f, 7);
            // Carnet expedido en un departamento de Bolivia; si no, se deja para llenar
            $x->Poner($f, 8, in_array(strtoupper(trim((string) $e['Exp'])), EstudiantesModelos::CODIGOS_EXPEDIDO, true) ? 'BOLIVIA' : '', $E['dato']);
            $x->Poner($f, 9, self::Mayus($e['NombreProfesion']), $E['dato']);
            $x->Poner($f, 10, self::Mayus($e['NombreUniversidad']), $E['dato']);
            $x->Poner($f, 12, self::Telefono($e['Telefono']), $E['datoN']);
            $x->Poner($f, 13, self::Telefono($e['Celular']), $E['datoN']);
            $x->Poner($f, 14, html_entity_decode((string) $e['Correo'], ENT_QUOTES, 'UTF-8'), $E['correo']);
            $x->Pintar($f, 5, 17, $E['dato']);

            // Requisitos entregados
            $entregado = [];
            foreach (RequisitoModelo::ListarPorInscripcionModelo($e['idInscripcion']) as $r) $entregado[(int) $r['IdRequisito']] = !empty($r['Entregado']);
            foreach ($requisitos as $k => $r) $x->Poner($f, $cReq + $k, !empty($entregado[(int) $r['IdRequisito']]) ? 'SI' : 'NO', $E['sino']);
            $x->Pintar($f, $cReq, $cReq + $nR - 1, $E['sino']);

            // Certificados emitidos (y el derecho de trámite pagado)
            $emitidos = [];
            $tramite = 0.0;
            foreach ($e['Certificados'] as $c) {
                if (in_array($c['Estado'], ['ANULADO', 'RECHAZADO'], true)) continue;
                $emitidos[$c['TipoDocumento']] = true;
                if ($c['TipoDocumento'] === 'TRAMITE') $tramite += (float) $c['Monto'];
            }
            $sumaTramite += $tramite;
            $x->Poner($f, $cTram, $tramite > 0 ? $tramite : null, $E['tramite']);

            // Pagos: monto, voucher y fecha
            $pagado = 0.0;
            $montoMat = (float) $m['CostoMatricula'];
            $h = $e['Historial'] ?: ['nvauchermatricula' => '', 'FechaInscripcion' => null];
            $lista = [0 => ['Monto' => $montoMat, 'NumeroVoucher' => $h['nvauchermatricula'], 'FechaPago' => $montoMat > 0 ? $h['FechaInscripcion'] : null]] + $pagos[$i];
            foreach ($lista as $k => $c) {
                $monto = (float) $c['Monto'];
                $sumas[$k] += $monto;
                $pagado += $monto;
                $x->Poner($f, $cMat + $k, $monto > 0 ? $monto : null, $E['monto']);
                $x->Poner($f + 1, $cMat + $k, (string) $c['NumeroVoucher'], $E['voucher']);
                $x->Poner($f + 2, $cMat + $k, LibroExcel::Serie($c['FechaPago']), $E['fechaPago']);
            }
            $x->Pintar($f, $cMat, $cFinC, $E['monto']);

            // Total pagado, observación y deuda (según el costo de cada uno, con su descuento)
            $pagado = round($pagado, 2);
            $costoEst = round((float) $m['CostoTotal'], 2);
            $deuda = max(0, round($costoEst - $pagado, 2));
            $x->Formula($f, $cTotal, 'SUM(' . $R($f, $cMat) . ':' . $R($f, $cFinC) . ')', $pagado, $E['total']);
            if ($e['Estado'] === 'ABANDONO') {
                // Lo que faltaba pagar no se cobra: no cuenta como deuda (igual que los demás reportes)
                $x->Poner($f, $cObs, trim('ABANDONO ' . self::Mayus($e['ModuloAbandono'])), $E['obs']);
                $x->Poner($f, $cDeuda, null, $E['total']);
            } else {
                $x->Formula($f, $cObs, 'IF(' . $R($f, $cDeuda) . '<=0,"PAGO COMPLETO","DEUDOR")', $deuda <= 0 ? 'PAGO COMPLETO' : 'DEUDOR', $E['obs']);
                $referencia = abs($costoEst - $total) < 0.005 ? $R($cab + 1, $cTotal, true) : sprintf('%.2F', $costoEst);
                $x->Formula($f, $cDeuda, 'MAX(0,ROUND(' . $referencia . '-' . $R($f, $cTotal) . ',2))', $deuda, $E['total']);
            }

            // Notas, trámites de titulación y trabajo de grado
            foreach ($modulos as $k => $mod) {
                $nota = $e['Notas'][(int) $mod['Idmodulo']] ?? null;
                $x->Poner($f, $cMod + $k, $nota === null ? null : (float) $nota, $E['nota']);
            }
            $x->Pintar($f, $cMod, $cFinM, $E['nota']);
            foreach (['HISTORIAL_ACADEMICO', 'CALIFICACIONES', 'APROBACION_MONOGRAFIA', 'MEDIO_MAGNETICO'] as $k => $tipo) {
                $x->Poner($f, $cTit + $k, isset($emitidos[$tipo]) ? 'SI' : 'NO', $E['sino']);
            }
            $t = $e['Tesis'] ?: [];
            $defensa = ($e['Defensa'] && !in_array(strtoupper((string) $e['Defensa']['Estado']), ['CANCELADO', 'CANCELADA', 'ANULADO', 'ANULADA', 'INACTIVO'], true))
                ? $e['Defensa']['FechaDefensa'] : ($t['FechaAprobacion'] ?? null);
            $x->Poner($f, $cTesis, self::Mayus($t['TituloTrabajo'] ?? ''), $E['titulo']);
            $x->Poner($f, $cTesis + 1, LibroExcel::Serie($defensa), $E['fecha']);
            $x->Poner($f, $cTesis + 2, isset($t['CalificacionNumeral']) ? (float) $t['CalificacionNumeral'] : null, $E['calf']);

            // Filas del voucher y de la fecha: solo la cuadrícula
            foreach ([$f + 1, $f + 2] as $g) {
                foreach ([[2, 3], [5, 17], [$cReq, $cReq + $nR - 1], [$cMat, $cFinC], [$cTotal, $cTotal], [$cObs, $cObs], [$cDeuda, $cDeuda],
                          [$cMod, $cFinM], [$cTit, $cTit + 3], [$cTesis, $cTesis + 2]] as list($a, $z)) $x->Pintar($g, $a, $z, $E['chico']);
                $x->Poner($g, $cTram, null, $E['chicoGris']);
            }
            $f += 3;
        }
        $fin = $f - 1;

        // ---- Resaltado naranja: falta requisito, debe, nota baja o sin nota, sin defensa ----
        if ($d['estudiantes']) {
            // Solo la fila principal de cada estudiante (la columna B tiene su número)
            $regla = function ($c1, $c2, $cond) use ($x, $R, $ini, $fin) {
                $x->Resaltar($R($ini, $c1) . ':' . $R($fin, $c2), 'AND(ISNUMBER($B' . $ini . '),' . $cond . ')');
            };
            $regla($cReq, $cReq + $nR - 1, $R($ini, $cReq) . '="NO"');
            $regla($cTit, $cTit + 3, $R($ini, $cTit) . '="NO"');
            foreach ([$cTotal, $cObs, $cDeuda] as $c) $regla($c, $c, 'N($' . LibroExcel::Letra($cDeuda) . $ini . ')>0');
            $regla($cMod, $cFinM, $R($ini, $cMod) . '<' . $min);
            $regla($cTesis + 1, $cTesis + 1, $R($ini, $cTesis + 1) . '=""');
            $regla($cTesis + 2, $cTesis + 2, $R($ini, $cTesis + 2) . '<' . $min);
        }

        self::Totales($x, $ini, $fin, $sumas, $sumaTramite, $cTram, $cMat, $cFinC, $cTotal);

        $x->Congelar(3, $cab + 2);
        $x->TitulosImpresion($cab, $cab + 1, 2, 3);
        return $x->Bytes();
    }

    // Número si son solo dígitos (0 o vacío = sin teléfono)
    private static function Telefono($t)
    {
        $t = trim((string) $t);
        if ($t === '' || $t === '0') return null;
        return ctype_digit($t) && $t[0] !== '0' && strlen($t) < 15 ? (int) $t : $t;
    }

    /** Cuadro con los datos del programa (C12:O21) */
    private static function CuadroPrograma(LibroExcel $x, array $d, $matricula, $numeroCuotas)
    {
        $p = $d['programa'];
        $finales = array_filter(array_column($d['modulos'], 'FechaFinal'));
        $conclusion = $finales ? max($finales)
            : (!empty($p['FechaInicio']) && !empty($p['DuracionMeses']) ? date('Y-m-d', strtotime($p['FechaInicio'] . ' +' . (int) $p['DuracionMeses'] . ' months')) : null);
        $stmt = Conexion::Conectar()->prepare("SELECT DISTINCT NumeroCuenta FROM programacuenta WHERE ProgramaID = :id AND Estado = 1 AND TipoCuenta = 'CUOTAS' ORDER BY NumeroCuenta");
        $stmt->execute([':id' => (int) $p['ProgramaID']]);
        $cuenta = implode(' / ', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $tn = ['fuente' => 'Times New Roman'];
        $grande = $tn + ['letra' => 15, 'negrita' => true];
        $mes = ['letra' => 12, 'h' => 'left', 'formato' => 'mmm-yy'];
        $num = ['letra' => 12, 'h' => 'left'];
        $cuotaExacta = sprintf('%.2F', (float) $p['Costo']) . '/' . $numeroCuotas;
        // fila => [etiqueta, ¿negrita?, [columna => [valor, estilo, fórmula]]]
        $filas = [
            12 => ['GRADO ACADÉMICO:', true, [5 => [self::Mayus($p['GradoAcademico']), $grande]]],
            13 => ['PROGRAMA POSGRADO:', true, [5 => [self::Mayus($p['NombrePrograma']), $grande]]],
            14 => ['VERSION:', true, [5 => [self::Mayus($p['Version']), $grande + ['color' => 'FFFFFF', 'fondo' => self::AZUL]]]],
            15 => ['SEDE:', true, [5 => [self::Mayus($p['Sede']), $tn + ['letra' => 12, 'negrita' => true]]]],
            16 => ['PERIODO:', true, [5 => ['INICIO:', $tn + ['letra' => 12, 'negrita' => true]], 6 => [LibroExcel::Serie($p['FechaInicio']), $mes],
                   12 => ['CONCLUSIÓN:', ['letra' => 12, 'negrita' => true, 'h' => 'right']], 13 => [LibroExcel::Serie($conclusion), $mes]]],
            17 => ['MATRICULA:', false, [5 => [$matricula, $num], 6 => ['Bs.', ['letra' => 12]], 12 => ['RES. CC:', ['letra' => 12, 'h' => 'right']]]],
            18 => ['PAGO POR CUOTAS:', false, [5 => [(float) $p['Costo'] / $numeroCuotas, ['formato' => '#,##0.00'] + $num, $cuotaExacta], 6 => ['Bs.', ['letra' => 12]],
                   12 => ['RES. HCU:', ['letra' => 12, 'h' => 'right']]]],
            19 => ['NUMERO DE CUOTAS:', false, [5 => [$numeroCuotas, $num], 12 => ['RES. CEUB:', ['letra' => 12, 'h' => 'right']]]],
            20 => ['TOTAL PROGRAMA:', true, [5 => [round($matricula + (float) $p['Costo'], 2), ['letra' => 11, 'negrita' => true] + $num, 'ROUND(E17+(E18*E19),2)'],
                   6 => ['Bs.', ['letra' => 12, 'negrita' => true]]]],
            21 => ['CUENTA AUXILIAR:', false, [5 => ['PGAP:', $tn + ['letra' => 12, 'negrita' => true]], 9 => ['CODIGO:', $tn + ['letra' => 12, 'negrita' => true, 'h' => 'right']],
                   10 => [$cuenta, $tn + ['letra' => 12, 'negrita' => true]]]],
        ];
        foreach ($filas as $f => list($etiqueta, $negrita, $celdas)) {
            $x->Alto($f, $f <= 14 ? 19.5 : 16.5);
            $celdas[3] = [$etiqueta, $tn + ['letra' => 12, 'negrita' => $negrita]];
            for ($c = 3; $c <= 15; $c++) {
                $v = $celdas[$c] ?? [null, $f === 14 && $c >= 6 && $c <= 8 ? ['fondo' => self::AZUL] : ['letra' => 12]];
                $borde = ($c === 3 ? 'l:medium ' : '') . ($c === 15 ? 'r:medium ' : '')
                    . ($f === 12 || $f === 21 || ($f === 20 && $c <= 7) ? 't:medium ' : '')
                    . ($f === 16 || $f === 21 ? 'b:medium ' : '') . ($c === 12 && $f >= 17 && $f <= 19 ? 'l:thin' : '');
                $estilo = $x->Estilo($v[1] + ['borde' => trim($borde)]);
                if (isset($v[2])) $x->Formula($f, $c, $v[2], $v[0], $estilo); else $x->Poner($f, $c, $v[0], $estilo);
            }
        }
    }

    /** Las dos filas de títulos de la tabla */
    private static function Cabecera(LibroExcel $x, $cab, array $c, $total)
    {
        extract($c);
        $x->Alto($cab, 21.75);
        $x->Alto($cab + 1, 27.75);
        $x->Alto($cab + 2, 12);
        $t = function ($fondo, $mas = []) use ($x) {
            return $x->Estilo($mas + ['negrita' => true, 'h' => 'center', 'ajustar' => true, 'borde' => 'todo', 'fondo' => $fondo]);
        };
        $verde = $t(self::VERDE);
        $grupo = function ($desde, $hasta, $texto, $estilo) use ($x, $cab) {
            $x->Poner($cab, $desde, $texto, $estilo);
            $x->Pintar($cab, $desde, $hasta, $estilo);
            if ($hasta > $desde) $x->Combinar($cab, $desde, $cab, $hasta);
        };
        $grupo($cReq, $cReq + $nR - 1, 'DOCUMENTACION', $verde);
        $grupo($cMat, $cFinC, 'INGRESOS', $verde);
        $grupo($cTotal, $cTotal, 'T. PAGO', $verde);
        $grupo($cMod, $cFinM, 'CALIF. FINALES MODULO', $verde);
        $grupo($cTit, $cTit + 3, 'TRAM. TITULACION', $t(self::NARANJA));
        $grupo($cTesis, $cTesis + 2, 'TESIS DE GRADO', $t(self::NARANJA));

        $chico = $t(self::VERDE, ['letra' => 8]);
        $x->Poner($cab, $cTram, 'Derecho tramite (Bs)', $chico);
        $x->Poner($cab + 1, $cTram, null, $chico);
        $x->Combinar($cab, $cTram, $cab + 1, $cTram);

        $f = $cab + 1;
        $textos = [2 => 'Nº', 'Apellidos y Nombres', 5 => 'PROG. BECA', 'C.I. y/o DNI', '', 'PAIS', 'PROFESION', 'UNIVERSIDAD', 'CATEGORIA',
                   'Telf. Fijo', 'Telf. Cel.', 'E-mail', 'GENERO', 'RES. ACAD', 'RES. ECON.', $cMat => 'Matricula', $cObs => 'OBSERVACION', $cDeuda => 'TOTAL DEUDA'];
        foreach ($textos as $col => $texto) $x->Poner($f, $col, $texto, $verde);
        $x->Combinar($f, 6, $f, 7);
        for ($k = 1; $k <= $nR; $k++) $x->Poner($f, $cReq + $k - 1, $k, $verde);
        for ($k = 1; $k <= $nC; $k++) $x->Poner($f, $cMat + $k, $k, $verde);
        $x->Formula($f, $cTotal, LibroExcel::Ref(20, $cTotal), $total, $t(self::VERDE, ['letra' => 12]));
        for ($k = 1; $k <= $nM; $k++) $x->Poner($f, $cMod + $k - 1, 'M-' . $k, $verde);
        $celeste = $t(self::CELESTE);
        foreach (['HIS', 'CER', 'ACTA', 'CD'] as $k => $texto) $x->Poner($f, $cTit + $k, $texto, $celeste);
        foreach (['TITULO', 'FECHA DE DEFENSA', 'CALF.'] as $k => $texto) $x->Poner($f, $cTesis + $k, $texto, $celeste);
    }

    /** Total de ingresos, descuentos (UTO e IVA-IT) e ingreso útil */
    private static function Totales(LibroExcel $x, $ini, $fin, array $sumas, $sumaTramite, $cTram, $cMat, $cFinC, $cTotal)
    {
        $R = ['LibroExcel', 'Ref'];
        $f = max($fin, $ini) + 3;
        $et = $x->Estilo(['negrita' => true, 'h' => 'right']);
        $fuerte = $x->Estilo(['letra' => 10, 'negrita' => true, 'h' => 'center', 'borde' => 'todo', 'formato' => '#,##0.00']);
        $suave = $x->Estilo(['letra' => 9, 'h' => 'center', 'borde' => 'todo', 'formato' => '#,##0.00']);
        // Solo la fila del monto: es la única con N° en la columna B (las otras son voucher y fecha)
        $suma = function ($c) use ($R, $ini, $fin) {
            $fin = max($fin, $ini);
            return 'SUMIF($B$' . $ini . ':$B$' . $fin . ',">0",' . $R($ini, $c) . ':' . $R($fin, $c) . ')';
        };
        $x->Poner($f, $cTram - 1, 'TOTAL INGRESOS:', $et);
        $x->Formula($f, $cTram, $suma($cTram), $sumaTramite, $fuerte);
        $x->Poner($f + 2, $cTram - 1, 'DESC. INGRESOS A LA UTO (MATRÍCULA ' . self::UTO_MATRICULA * 100 . '%, CUOTAS ' . self::UTO_CUOTAS * 100 . '%):', $et);
        $x->Poner($f + 3, $cTram - 1, 'DESC. (IVA-IT) ' . self::IVA_IT * 100 . '%:', $et);
        $x->Poner($f + 5, $cTram - 1, 'TOTAL INGRESOS UTIL:', $et);
        foreach ([0, 2, 3, 5] as $k) $x->Alto($f + $k, 19.5);

        $t = [0.0, 0.0, 0.0];
        foreach ($sumas as $k => $s) {
            $c = $cMat + $k;
            $uto = $k === 0 ? self::UTO_MATRICULA : self::UTO_CUOTAS;
            $x->Formula($f, $c, $suma($c), round($s, 2), $fuerte);
            $x->Formula($f + 2, $c, $R($f, $c) . '*' . $uto, $s * $uto, $suave);
            $x->Formula($f + 3, $c, $R($f, $c) . '*' . self::IVA_IT, $s * self::IVA_IT, $suave);
            $x->Formula($f + 5, $c, $R($f, $c) . '-' . $R($f + 2, $c) . '-' . $R($f + 3, $c), $s * (1 - $uto - self::IVA_IT), $fuerte);
            $t[0] += $s;
            $t[1] += $s * $uto;
            $t[2] += $s * self::IVA_IT;
        }
        foreach ([$f => $t[0], $f + 2 => $t[1], $f + 3 => $t[2], $f + 5 => $t[0] - $t[1] - $t[2]] as $g => $v) {
            $x->Formula($g, $cTotal, 'SUM(' . $R($g, $cMat) . ':' . $R($g, $cFinC) . ')', $v, $g === $f + 2 || $g === $f + 3 ? $suave : $fuerte);
        }
    }
}
