<?php
/**
 * Planilla de matriculados en Excel (Reportes > Por programa), con los datos que pide la
 * planilla "Reg. ..." de Posgrado. Dos hojas:
 *  - MATRICULADOS: un bloque de tres filas por estudiante (en los pagos: monto, N° de
 *    voucher y fecha), agrupado por color: datos, documentación, pagos, clínicas, notas...
 *  - RESUMEN: datos del programa, cantidad de estudiantes, ingresos y módulos.
 *
 * Los datos salen de ReporteGestionModelo (mismos montos y notas que el Reporte final de
 * gestión). Las clínicas van aparte: no cuentan para el costo ni la deuda del programa.
 * Lo que el sistema no registra (categoría, resoluciones...) queda vacío para llenarlo.
 */
require_once __DIR__ . '/../core/libroexcel.php';
require_once __DIR__ . '/../modelos/reportegestion.modelo.php';
require_once __DIR__ . '/../modelos/requisito.modelo.php';
require_once __DIR__ . '/../modelos/institucion.modelo.php';
require_once __DIR__ . '/../modelos/planpagos.modelo.php';
require_once __DIR__ . '/../modelos/pagoclinica.modelo.php';
require_once __DIR__ . '/../modelos/sexo.modelo.php';
require_once __DIR__ . '/../modelos/estudiantes.modelo.php'; // códigos de expedido y complemento

class PlanillaMatriculadosControladores
{
    // Un color por grupo de columnas: [título (letra blanca), encabezado de columna]
    const COLORES = [
        'datos'      => ['0F6674', 'D5E8EB'],
        'documentos' => ['8A5A00', 'F8E9CC'],
        'pagos'      => ['2E6B34', 'DBEEDC'],
        'clinicas'   => ['6A3D8F', 'E9DDF3'],
        'notas'      => ['1F4E8C', 'D9E5F4'],
        'titulacion' => ['9C3F1E', 'F8DFD5'],
        'obs'        => ['555555', 'E6E6E6'],
    ];
    const OSCURO = '0F6674', CEBRA = 'F6F8F9', LETRA = 'Calibri';
    const HOJA = 'MATRICULADOS', HOJA_RESUMEN = 'RESUMEN';
    const DETALLE = ['Monto (Bs)', 'N° voucher', 'Fecha de pago'];

    // Descuentos sobre los ingresos, como en la planilla original (las clínicas no los llevan)
    const UTO_MATRICULA = 0.2, UTO_CUOTAS = 0.1, IVA_IT = 0.13;

    // Filas de la hoja MATRICULADOS
    const FILA_GRUPO = 4, FILA_TITULO = 5, FILA_INICIO = 6;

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
    private static function Texto($t)
    {
        return trim(html_entity_decode((string) $t, ENT_QUOTES, 'UTF-8'));
    }

    private static function Mayus($t)
    {
        return mb_strtoupper(self::Texto($t), 'UTF-8');
    }

    // Número si son solo dígitos (0 o vacío = sin teléfono)
    private static function Telefono($t)
    {
        $t = trim((string) $t);
        if ($t === '' || $t === '0') return null;
        return ctype_digit($t) && $t[0] !== '0' && strlen($t) < 15 ? (int) $t : $t;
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

    /** Clínicas ya pagadas (con voucher), de la más antigua a la más reciente: 1, 2, 3... */
    private static function ClinicasPagadas(array $historial)
    {
        $pagadas = array_filter($historial['Clinicas'] ?? [], function ($c) { return !empty($c['IdPagoClinica']); });
        usort($pagadas, function ($a, $b) {
            return strcmp((string) $a['FechaPago'], (string) $b['FechaPago']) ?: (int) $a['IdPagoClinica'] - (int) $b['IdPagoClinica'];
        });
        $lista = [];
        foreach ($pagadas as $k => $c) {
            $lista[$k + 1] = ['Monto' => $c['MontoTotal'], 'NumeroVoucher' => $c['NumeroVoucher'], 'FechaPago' => $c['FechaPago']];
        }
        return $lista;
    }

    private static function Armar(array $d)
    {
        $p = $d['programa'];
        $modulos = array_values($d['modulos']);
        $requisitos = array_values(RequisitoModelo::ListarActivosModelo($p['ProgramaID']));
        $numeroCuotas = max(1, PlanPagosModelo::NumeroCuotasDePrograma(
            ['NumeroCuotas' => $p['NumeroCuotas'] ?? null, 'Modulos' => count($modulos) ?: $p['Modulos']]));

        $cuotas = $clinicas = [];
        $nCuotas = $numeroCuotas;
        $nClinicas = PagoClinicaModelo::ProgramaTieneClinicaModelo($p['ProgramaID']) ? 1 : 0;
        foreach ($d['estudiantes'] as $i => $e) {
            $cuotas[$i] = self::CuotasPagadas($e['Historial'] ?: []);
            if ($cuotas[$i]) $nCuotas = max($nCuotas, max(array_keys($cuotas[$i])));
            $clinicas[$i] = self::ClinicasPagadas($e['Historial'] ?: []);
            $nClinicas = max($nClinicas, count($clinicas[$i]));
        }

        // ---- Columnas: [grupo, título, ancho, ¿título vertical?]; $C guarda en qué columna quedó cada una ----
        $columnas = $C = [];
        $agregar = function ($clave, $grupo, $titulo, $ancho, $vertical = false) use (&$columnas, &$C) {
            $columnas[] = [$grupo, $titulo, $ancho, $vertical];
            $C[$clave] = count($columnas);
        };
        foreach (['n' => ['N°', 5], 'nombre' => ['Apellidos y nombres', 34], 'ci' => ['C.I. / DNI', 13], 'sexo' => ['Sexo', 12],
                  'pais' => ['País', 10], 'nacimiento' => ['Fecha de nacimiento', 12], 'profesion' => ['Profesión', 24],
                  'universidad' => ['Universidad de egreso', 30], 'categoria' => ['Categoría', 12], 'telefono' => ['Teléfono fijo', 11],
                  'celular' => ['Celular', 11], 'correo' => ['Correo electrónico', 30], 'direccion' => ['Dirección', 28],
                  'situacion' => ['Situación', 14], 'beca' => ['Beca / descuento', 13], 'resacad' => ['Res. académica', 12],
                  'resecon' => ['Res. económica', 12]] as $clave => $c) $agregar($clave, 'datos', $c[0], $c[1]);
        foreach ($requisitos as $k => $r) $agregar('req' . $k, 'documentos', self::Mayus($r['Nombre']), 7.5, true);
        $agregar('costo', 'pagos', 'Costo total (Bs)', 12);
        $agregar('detalle', 'pagos', 'Detalle del pago', 14);
        $agregar('pago0', 'pagos', 'Matrícula', 12.5);
        for ($k = 1; $k <= $nCuotas; $k++) $agregar('pago' . $k, 'pagos', 'Cuota ' . $k, 12.5);
        $agregar('pagado', 'pagos', 'Total pagado (Bs)', 13);
        $agregar('deuda', 'pagos', 'Deuda (Bs)', 12);
        $agregar('estado', 'pagos', 'Estado de pago', 16);
        for ($k = 1; $k <= $nClinicas; $k++) $agregar('clinica' . $k, 'clinicas', 'Clínica ' . $k, 12.5);
        if ($nClinicas) $agregar('clinicas', 'clinicas', 'Total clínicas (Bs)', 13);
        foreach ($modulos as $k => $m) $agregar('mod' . $k, 'notas', 'M-' . ($k + 1) . ' ' . self::Mayus($m['Nombre']), 8, true);
        $agregar('promedio', 'notas', 'Promedio', 10);
        $agregar('aprobados', 'notas', 'Módulos aprobados', 11);
        foreach (['HISTORIAL_ACADEMICO' => 'HISTORIAL ACADÉMICO', 'CALIFICACIONES' => 'CERTIFICADO DE CALIFICACIONES',
                  'APROBACION_MONOGRAFIA' => 'ACTA DE APROBACIÓN', 'MEDIO_MAGNETICO' => 'CD / MEDIO MAGNÉTICO'] as $tipo => $t) $agregar($tipo, 'titulacion', $t, 7.5, true);
        $agregar('tramite', 'titulacion', 'Derecho de trámite (Bs)', 12);
        $agregar('titulo', 'titulacion', 'Título del trabajo de grado', 80);
        $agregar('defensa', 'titulacion', 'Fecha de defensa', 13);
        $agregar('calificacion', 'titulacion', 'Calificación', 12);
        $agregar('obs', 'obs', 'Observaciones pendientes', 45);

        $x = new LibroExcel(self::HOJA);
        $x->Escala(80, 45);
        self::Cabecera($x, $p, $columnas, $C);

        // ---- Estudiantes ----
        $R = ['LibroExcel', 'Ref'];
        $sumas = array_fill(0, $nCuotas + 1, 0.0); // matrícula y cada cuota
        $sumasClinicas = $nClinicas ? array_fill(1, $nClinicas, 0.0) : [];
        $t = ['deuda' => 0.0, 'clinicas' => 0.0, 'tramite' => 0.0];
        $cuenta = ['ACTIVO' => 0, 'ABANDONO' => 0, 'M' => 0, 'F' => 0, '' => 0];
        $f = self::FILA_INICIO;
        foreach ($d['estudiantes'] as $i => $e) {
            $fondo = $i % 2 ? ['fondo' => self::CEBRA] : [];
            $st = function (array $mas = []) use ($x, $fondo) {
                return $x->Estilo($mas + $fondo + ['fuente' => self::LETRA, 'letra' => 10, 'borde' => 'todo', 'h' => 'center', 'ajustar' => true]);
            };
            foreach ([0, 1, 2] as $k) $x->Alto($f + $k, $k ? 14.25 : 18);
            $bs = ['formato' => '#,##0.00', 'h' => 'right'];
            // Un dato por estudiante: ocupa sus tres filas
            $unir = function ($clave, $estilo) use ($x, $f, $C) {
                $x->Pintar($f, $C[$clave], $C[$clave], $estilo);
                $x->Pintar($f + 1, $C[$clave], $C[$clave], $estilo);
                $x->Pintar($f + 2, $C[$clave], $C[$clave], $estilo);
                $x->Combinar($f, $C[$clave], $f + 2, $C[$clave]);
            };
            $dato = function ($clave, $valor, array $mas = []) use ($x, $f, $C, $st, $unir) {
                $estilo = $st($mas);
                $x->Poner($f, $C[$clave], $valor, $estilo);
                $unir($clave, $estilo);
            };
            $formula = function ($clave, $formula, $valor, array $mas = []) use ($x, $f, $C, $st, $unir) {
                $estilo = $st($mas);
                $x->Formula($f, $C[$clave], $formula, $valor, $estilo);
                $unir($clave, $estilo);
            };
            $m = $e['Montos'] ?: ['CostoTotal' => 0, 'CostoMatricula' => 0, 'MontoDescuentoTotal' => 0, 'PorcentajeDescuento' => 0];
            $abandono = $e['Estado'] === 'ABANDONO';
            $izq = ['h' => 'left'];
            $chica = ['h' => 'left', 'letra' => 9];

            // Datos personales
            $sexo = (string) SexoModelo::Normalizar($e['Sexo']);
            $cuenta[$sexo]++;
            $cuenta[$abandono ? 'ABANDONO' : 'ACTIVO']++;
            $dato('n', $i + 1, ['negrita' => true]);
            $dato('nombre', self::Mayus($e['NombreLista']), $izq + ['negrita' => true]);
            $complemento = EstudiantesModelos::ComplementoLimpio($e['Complemento']);
            $exp = strtoupper(trim((string) $e['Exp']));
            $dato('ci', $e['Ci'] . ($complemento !== '' ? '-' . $complemento : '') . ($exp !== '' ? ' ' . $exp : ''));
            $dato('sexo', SexoModelo::Nombre($sexo));
            // Carnet expedido en un departamento de Bolivia; si no, se deja para llenar
            $dato('pais', in_array($exp, EstudiantesModelos::CODIGOS_EXPEDIDO, true) ? 'BOLIVIA' : '');
            $dato('nacimiento', LibroExcel::Serie($e['FechaNacimiento']), ['formato' => 'dd/mm/yyyy']);
            $dato('profesion', self::Mayus($e['NombreProfesion']), $chica);
            $dato('universidad', self::Mayus($e['NombreUniversidad']), $chica);
            $dato('telefono', self::Telefono($e['Telefono']), ['formato' => '0']);
            $dato('celular', self::Telefono($e['Celular']), ['formato' => '0']);
            $dato('correo', self::Texto($e['Correo']), $chica + ['color' => '0563C1']);
            $dato('direccion', self::Mayus($e['Direccion']), $chica);
            $dato('situacion', $abandono ? trim('ABANDONO ' . self::Mayus($e['ModuloAbandono'])) : 'ACTIVO',
                $abandono ? ['negrita' => true, 'color' => 'C00000'] : []);
            $porcentaje = (float) $m['PorcentajeDescuento'];
            $dato('beca', $porcentaje > 0 ? 'DESC. ' . rtrim(rtrim(number_format($porcentaje, 2, '.', ''), '0'), '.') . '%'
                : ((float) $m['MontoDescuentoTotal'] > 0 ? 'CON DESCUENTO' : 'NINGUNO'));
            foreach (['categoria', 'resacad', 'resecon'] as $vacia) $dato($vacia, null);

            // Requisitos entregados
            $entregado = [];
            foreach (RequisitoModelo::ListarPorInscripcionModelo($e['idInscripcion']) as $r) $entregado[(int) $r['IdRequisito']] = !empty($r['Entregado']);
            foreach ($requisitos as $k => $r) $dato('req' . $k, !empty($entregado[(int) $r['IdRequisito']]) ? 'SI' : 'NO');

            // Pagos del programa y clínicas: monto, voucher y fecha, uno debajo del otro
            foreach (self::DETALLE as $k => $texto) {
                $x->Poner($f + $k, $C['detalle'], $texto, $st(['letra' => 9, 'h' => 'right', 'negrita' => !$k, 'color' => $k ? '666666' : '000000']));
            }
            $pago = function ($clave, $c) use ($x, $f, $C, $st, $bs) {
                $monto = (float) ($c['Monto'] ?? 0);
                $x->Poner($f, $C[$clave], $monto > 0 ? $monto : null, $st($bs + ['letra' => 11]));
                $x->Poner($f + 1, $C[$clave], (string) ($c['NumeroVoucher'] ?? ''), $st(['h' => 'right', 'letra' => 9, 'color' => '666666', 'ajustar' => false]));
                $x->Poner($f + 2, $C[$clave], LibroExcel::Serie($c['FechaPago'] ?? null), $st(['h' => 'right', 'letra' => 9, 'color' => '666666', 'formato' => 'dd/mm/yyyy']));
                return $monto;
            };
            $montoMat = (float) $m['CostoMatricula'];
            $h = $e['Historial'] ?: ['nvauchermatricula' => '', 'FechaInscripcion' => null];
            $lista = [0 => ['Monto' => $montoMat, 'NumeroVoucher' => $h['nvauchermatricula'], 'FechaPago' => $montoMat > 0 ? $h['FechaInscripcion'] : null]] + $cuotas[$i];
            $pagado = 0.0;
            for ($k = 0; $k <= $nCuotas; $k++) {
                $monto = $pago('pago' . $k, $lista[$k] ?? []);
                $sumas[$k] += $monto;
                $pagado += $monto;
            }
            $pagadoClinicas = 0.0;
            for ($k = 1; $k <= $nClinicas; $k++) {
                $monto = $pago('clinica' . $k, $clinicas[$i][$k] ?? []);
                $sumasClinicas[$k] += $monto;
                $pagadoClinicas += $monto;
            }

            // Costo, pagado y deuda de cada uno, con su descuento
            $pagado = round($pagado, 2);
            $costo = round((float) $m['CostoTotal'], 2);
            // Al abandonar, lo que faltaba pagar no se cobra: no cuenta como deuda (igual que los demás reportes)
            $deuda = $abandono ? 0.0 : max(0, round($costo - $pagado, 2));
            $fuerte = $bs + ['letra' => 11, 'negrita' => true];
            $dato('costo', $costo, $bs);
            $formula('pagado', 'SUM(' . $R($f, $C['pago0']) . ':' . $R($f, $C['pago' . $nCuotas]) . ')', $pagado, $fuerte);
            if ($abandono) {
                $dato('deuda', null, $fuerte);
                $dato('estado', 'ABANDONO');
            } else {
                $formula('deuda', 'MAX(0,ROUND(' . $R($f, $C['costo']) . '-' . $R($f, $C['pagado']) . ',2))', $deuda, $fuerte);
                $formula('estado', 'IF(' . $R($f, $C['deuda']) . '<=0,"PAGO COMPLETO","CON DEUDA")', $deuda <= 0 ? 'PAGO COMPLETO' : 'CON DEUDA');
            }
            if ($nClinicas) {
                $formula('clinicas', 'SUM(' . $R($f, $C['clinica1']) . ':' . $R($f, $C['clinica' . $nClinicas]) . ')', round($pagadoClinicas, 2), $fuerte);
            }

            // Notas
            foreach ($modulos as $k => $mod) {
                $nota = $e['Notas'][(int) $mod['Idmodulo']] ?? null;
                $dato('mod' . $k, $nota === null ? null : (float) $nota, ['letra' => 11, 'formato' => '0']);
            }
            $dato('promedio', $e['Promedio'] === null ? null : (float) $e['Promedio'], ['letra' => 11, 'negrita' => true, 'formato' => '0.00']);
            $dato('aprobados', $e['Aprobados'] . ' de ' . count($modulos));

            // Certificados emitidos, derecho de trámite pagado y trabajo de grado
            $emitidos = [];
            $tramite = 0.0;
            foreach ($e['Certificados'] as $c) {
                if (in_array($c['Estado'], ['ANULADO', 'RECHAZADO'], true)) continue;
                $emitidos[$c['TipoDocumento']] = true;
                if ($c['TipoDocumento'] === 'TRAMITE') $tramite += (float) $c['Monto'];
            }
            foreach (['HISTORIAL_ACADEMICO', 'CALIFICACIONES', 'APROBACION_MONOGRAFIA', 'MEDIO_MAGNETICO'] as $tipo) $dato($tipo, isset($emitidos[$tipo]) ? 'SI' : 'NO');
            $dato('tramite', $tramite > 0 ? $tramite : null, $bs);
            $tesis = $e['Tesis'] ?: [];
            $defensa = ($e['Defensa'] && !in_array(strtoupper((string) $e['Defensa']['Estado']), ['CANCELADO', 'CANCELADA', 'ANULADO', 'ANULADA', 'INACTIVO'], true))
                ? $e['Defensa']['FechaDefensa'] : ($tesis['FechaAprobacion'] ?? null);
            $dato('titulo', self::Mayus($tesis['TituloTrabajo'] ?? ''), $chica);
            $dato('defensa', LibroExcel::Serie($defensa), ['formato' => 'dd/mm/yyyy']);
            $dato('calificacion', isset($tesis['CalificacionNumeral']) ? (float) $tesis['CalificacionNumeral'] : null, ['letra' => 11, 'negrita' => true]);
            $pendientes = array_filter($e['Observaciones'], function ($o) { return $o['Estado'] === 'PENDIENTE'; });
            $dato('obs', implode(' / ', array_map(function ($o) { return self::Texto($o['Detalle']); }, $pendientes)), $chica);

            foreach (['deuda' => $deuda, 'clinicas' => $pagadoClinicas, 'tramite' => $tramite] as $k => $v) $t[$k] += $v;
            $f += 3;
        }
        $fin = max($f - 1, self::FILA_INICIO);

        // ---- Resaltado naranja: falta documento, debe o nota reprobada (vacío = todavía sin nota) ----
        if ($d['estudiantes']) {
            $regla = function ($c1, $c2, $cond) use ($x, $R, $fin) {
                $x->Resaltar($R(self::FILA_INICIO, $c1) . ':' . $R($fin, $c2), $cond);
            };
            $primera = function ($c) use ($R) { return $R(self::FILA_INICIO, $c); };
            $minima = (float) $d['notaMinima'];
            if ($requisitos) $regla($C['req0'], $C['req' . (count($requisitos) - 1)], $primera($C['req0']) . '="NO"');
            $regla($C['HISTORIAL_ACADEMICO'], $C['MEDIO_MAGNETICO'], $primera($C['HISTORIAL_ACADEMICO']) . '="NO"');
            $regla($C['deuda'], $C['estado'], 'N($' . LibroExcel::Letra($C['deuda']) . self::FILA_INICIO . ')>0');
            foreach (array_merge($modulos ? [['mod0', 'mod' . (count($modulos) - 1)]] : [], [['calificacion', 'calificacion']]) as list($a, $b)) {
                $regla($C[$a], $C[$b], 'AND(ISNUMBER(' . $primera($C[$a]) . '),' . $primera($C[$a]) . '<' . $minima . ')');
            }
        }

        $filas = self::Totales($x, $C, $fin, $sumas, $sumasClinicas, $t);
        $x->Congelar(2, self::FILA_TITULO);
        $x->TitulosImpresion(self::FILA_GRUPO, self::FILA_TITULO, 1, 2);

        self::Resumen($x, $d, $modulos, $numeroCuotas, $C, $filas, $sumas, $t, $cuenta, $nClinicas);
        return $x->Bytes();
    }

    private static function NombrePrograma(array $p)
    {
        $grado = self::Mayus($p['GradoAcademico']);
        $nombre = self::Mayus($p['NombrePrograma']);
        return $grado === '' || strpos($nombre, $grado) === 0 ? $nombre : $grado . ': ' . $nombre;
    }

    /** Título, leyenda, grupos de color y nombre de cada columna */
    private static function Cabecera(LibroExcel $x, array $p, array $columnas, array $C)
    {
        $base = ['fuente' => self::LETRA, 'h' => 'left'];
        $x->Alto(1, 21);
        $x->Alto(2, 18);
        $x->Alto(3, 15);
        $x->Poner(1, 1, 'PLANILLA DE MATRICULADOS — ' . self::NombrePrograma($p), $x->Estilo($base + ['letra' => 15, 'negrita' => true, 'color' => self::OSCURO]));
        $x->Poner(2, 1, implode('  |  ', array_filter([self::Mayus(InstitucionModelo::Universidad()), 'DIRECCIÓN DE POSGRADO',
            'VERSIÓN: ' . self::Mayus($p['Version']), 'SEDE: ' . self::Mayus($p['Sede']), 'CÓDIGO: ' . self::Mayus($p['Codigo'])])),
            $x->Estilo($base + ['letra' => 11, 'negrita' => true]));
        $x->Poner(3, 1, 'Fondo naranja: falta el documento, tiene deuda o nota reprobada. Datos del programa, ingresos y módulos: hoja ' . self::HOJA_RESUMEN
            . '. Generado el ' . date('d/m/Y H:i') . '.', $x->Estilo($base + ['letra' => 9, 'color' => '666666']));

        $nombres = ['datos' => 'DATOS DEL ESTUDIANTE', 'documentos' => 'DOCUMENTACIÓN', 'pagos' => 'PAGOS DEL PROGRAMA', 'clinicas' => 'PAGO DE CLÍNICAS',
                    'notas' => 'NOTAS FINALES POR MÓDULO', 'titulacion' => 'TITULACIÓN Y TRABAJO DE GRADO', 'obs' => 'OBSERVACIONES'];
        $x->Alto(self::FILA_GRUPO, 21);
        $x->Alto(self::FILA_TITULO, 135);
        $tramos = [];
        foreach ($columnas as $k => list($grupo, $titulo, $ancho, $vertical)) {
            $c = $k + 1;
            $tramos[$grupo] = [$tramos[$grupo][0] ?? $c, $c];
            $x->Ancho($c, $ancho);
            $x->Poner(self::FILA_TITULO, $c, $titulo, $x->Estilo(['fuente' => self::LETRA, 'letra' => $vertical ? 8 : 10, 'negrita' => true, 'h' => 'center',
                'ajustar' => true, 'girar' => $vertical, 'borde' => 'todo', 'fondo' => self::COLORES[$grupo][1]]));
        }
        foreach ($tramos as $grupo => list($desde, $hasta)) {
            $estilo = $x->Estilo(['fuente' => self::LETRA, 'letra' => 11, 'negrita' => true, 'color' => 'FFFFFF', 'h' => 'center', 'borde' => 'todo',
                'ajustar' => true, 'fondo' => self::COLORES[$grupo][0]]);
            // El primer grupo se parte donde se congelan las columnas: así su título no se corta al desplazarse
            foreach ($grupo === 'datos' ? [[1, 2, 'ESTUDIANTE'], [3, $hasta, $nombres[$grupo]]] : [[$desde, $hasta, $nombres[$grupo]]] as list($a, $b, $texto)) {
                $x->Poner(self::FILA_GRUPO, $a, $texto, $estilo);
                $x->Pintar(self::FILA_GRUPO, $a, $b, $estilo);
                if ($b > $a) $x->Combinar(self::FILA_GRUPO, $a, self::FILA_GRUPO, $b);
            }
        }
    }

    /**
     * Totales al pie de cada columna de pago, con los descuentos (UTO e IVA-IT) del programa.
     * @return array fila de cada total: total, uto, iva, util
     */
    private static function Totales(LibroExcel $x, array $C, $fin, array $sumas, array $sumasClinicas, array $t)
    {
        $R = ['LibroExcel', 'Ref'];
        $n = count($sumas) - 1;
        $g = ['total' => $fin + 2, 'uto' => $fin + 3, 'iva' => $fin + 4, 'util' => $fin + 5];
        $estilo = function ($grupo, $fuerte) use ($x) {
            return $x->Estilo(['fuente' => self::LETRA, 'letra' => $fuerte ? 11 : 10, 'negrita' => $fuerte, 'h' => 'right', 'borde' => 'todo', 'formato' => '#,##0.00']
                + ($fuerte ? ['fondo' => self::COLORES[$grupo][1]] : []));
        };
        // Solo las filas del monto (las otras dos del estudiante son voucher y fecha)
        $det = $R(self::FILA_INICIO, $C['detalle'], true) . ':' . $R($fin, $C['detalle'], true);
        $suma = function ($c) use ($R, $det, $fin) {
            return 'SUMIF(' . $det . ',"' . self::DETALLE[0] . '",' . $R(self::FILA_INICIO, $c) . ':' . $R($fin, $c) . ')';
        };
        $textos = ['total' => 'TOTAL INGRESOS (Bs)', 'uto' => 'Descuento UTO (matrícula ' . self::UTO_MATRICULA * 100 . '%, cuotas ' . self::UTO_CUOTAS * 100 . '%)',
                   'iva' => 'Descuento IVA-IT (' . self::IVA_IT * 100 . '%)', 'util' => 'INGRESO ÚTIL (Bs)'];
        // En la columna del nombre, que está congelada: se lee aunque se desplace hasta los pagos
        $desde = $C['nombre'];
        foreach ($textos as $k => $texto) {
            $x->Alto($g[$k], 18);
            $x->Poner($g[$k], $desde, $texto, $x->Estilo(['fuente' => self::LETRA, 'letra' => $k === 'total' || $k === 'util' ? 11 : 9, 'negrita' => $k === 'total' || $k === 'util', 'h' => 'right']));
        }
        $x->Formula($g['total'], $C['deuda'], $suma($C['deuda']), round($t['deuda'], 2), $estilo('pagos', true));

        $totalUto = 0.0;
        foreach ($sumas as $k => $s) {
            $c = $C['pago' . $k];
            $uto = $k === 0 ? self::UTO_MATRICULA : self::UTO_CUOTAS;
            $totalUto += $s * $uto;
            $x->Formula($g['total'], $c, $suma($c), round($s, 2), $estilo('pagos', true));
            $x->Formula($g['uto'], $c, $R($g['total'], $c) . '*' . $uto, $s * $uto, $estilo('pagos', false));
            $x->Formula($g['iva'], $c, $R($g['total'], $c) . '*' . self::IVA_IT, $s * self::IVA_IT, $estilo('pagos', false));
            $x->Formula($g['util'], $c, $R($g['total'], $c) . '-' . $R($g['uto'], $c) . '-' . $R($g['iva'], $c), $s * (1 - $uto - self::IVA_IT), $estilo('pagos', true));
        }
        $total = array_sum($sumas);
        $valores = ['total' => $total, 'uto' => $totalUto, 'iva' => $total * self::IVA_IT, 'util' => $total * (1 - self::IVA_IT) - $totalUto];
        foreach ($g as $k => $fila) {
            $x->Formula($fila, $C['pagado'], 'SUM(' . $R($fila, $C['pago0']) . ':' . $R($fila, $C['pago' . $n]) . ')', $valores[$k], $estilo('pagos', $k === 'total' || $k === 'util'));
        }
        foreach ($sumasClinicas as $k => $s) $x->Formula($g['total'], $C['clinica' . $k], $suma($C['clinica' . $k]), round($s, 2), $estilo('clinicas', true));
        if ($sumasClinicas) $x->Formula($g['total'], $C['clinicas'], $suma($C['clinicas']), round($t['clinicas'], 2), $estilo('clinicas', true));
        $x->Formula($g['total'], $C['tramite'], $suma($C['tramite']), round($t['tramite'], 2), $estilo('titulacion', true));
        return $g;
    }

    /** Hoja RESUMEN: programa, estudiantes, ingresos y módulos */
    private static function Resumen(LibroExcel $x, array $d, array $modulos, $numeroCuotas, array $C, array $filas, array $sumas, array $t, array $cuenta, $nClinicas)
    {
        $p = $d['programa'];
        $x->NuevaHoja(self::HOJA_RESUMEN);
        $x->Escala(100, null);
        foreach ([2, 46, 30, 32, 15, 15, 15, 13, 13, 13, 13] as $k => $ancho) $x->Ancho($k + 1, $ancho);
        $R = ['LibroExcel', 'Ref'];
        $fuente = ['fuente' => self::LETRA, 'letra' => 10];
        $st = function (array $e) use ($x, $fuente) { return $x->Estilo($e + $fuente + ['borde' => 'todo', 'ajustar' => true]); };
        $seccion = function ($f, $texto, $grupo, $hasta) use ($x, $fuente) {
            $estilo = $x->Estilo(['letra' => 12, 'negrita' => true, 'color' => 'FFFFFF', 'h' => 'left', 'fondo' => self::COLORES[$grupo][0]] + $fuente);
            $x->Alto($f, 20);
            $x->Poner($f, 2, $texto, $estilo);
            $x->Pintar($f, 2, $hasta, $estilo);
            $x->Combinar($f, 2, $f, $hasta);
        };
        $titulos = function ($f, array $textos, $grupo) use ($x, $st) {
            $x->Alto($f, 30);
            foreach (array_values($textos) as $k => $texto) $x->Poner($f, 2 + $k, $texto, $st(['negrita' => true, 'h' => 'center', 'fondo' => self::COLORES[$grupo][1]]));
        };
        $bs = ['formato' => '#,##0.00', 'h' => 'right'];

        $x->Alto(1, 24);
        $x->Poner(1, 2, 'RESUMEN DEL PROGRAMA', $x->Estilo(['letra' => 16, 'negrita' => true, 'color' => self::OSCURO] + $fuente));
        $x->Poner(2, 2, self::Mayus(InstitucionModelo::Universidad()) . '  |  DIRECCIÓN DE POSGRADO', $x->Estilo(['negrita' => true] + $fuente));

        // ---- Datos del programa: dos datos por fila ----
        $finales = array_filter(array_column($modulos, 'FechaFinal'));
        $conclusion = $finales ? max($finales)
            : (!empty($p['FechaInicio']) && !empty($p['DuracionMeses']) ? date('Y-m-d', strtotime($p['FechaInicio'] . ' +' . (int) $p['DuracionMeses'] . ' months')) : null);
        $cuentas = ['CUOTAS' => '', 'CLINICA' => ''];
        $stmt = Conexion::Conectar()->prepare("SELECT DISTINCT TipoCuenta, NumeroCuenta FROM programacuenta WHERE ProgramaID = :id AND Estado = 1 AND TipoCuenta IN ('CUOTAS', 'CLINICA') ORDER BY NumeroCuenta");
        $stmt->execute([':id' => (int) $p['ProgramaID']]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) $cuentas[$c['TipoCuenta']] .= ($cuentas[$c['TipoCuenta']] !== '' ? ' / ' : '') . $c['NumeroCuenta'];
        $matricula = (float) $p['CostoMatricula'];
        $costo = (float) $p['Costo'];
        $fecha = ['formato' => 'dd/mm/yyyy', 'h' => 'left'];
        $monto = ['formato' => '#,##0.00', 'h' => 'left'];
        $f = 4;
        $seccion($f, 'DATOS DEL PROGRAMA', 'datos', 5);
        $datos = [
            [['Programa', self::NombrePrograma($p)]],
            [['Código', self::Mayus($p['Codigo'])], ['Matrícula (Bs)', $matricula, $monto]],
            [['Versión', self::Mayus($p['Version'])], ['Costo del programa (Bs)', $costo, $monto]],
            [['Sede', self::Mayus($p['Sede'])], ['N° de cuotas', $numeroCuotas]],
            [['Fecha de inicio', LibroExcel::Serie($p['FechaInicio']), $fecha], ['Pago por cuota (Bs)', round($costo / $numeroCuotas, 2), $monto]],
            [['Fecha de conclusión', LibroExcel::Serie($conclusion), $fecha], ['Total: matrícula + programa (Bs)', round($matricula + $costo, 2), $monto + ['negrita' => true]]],
            [['N° de módulos', count($modulos)], ['Cuenta de cuotas', $cuentas['CUOTAS']]],
            [['Nota mínima de aprobación', (float) $d['notaMinima']], ['Cuenta de clínicas', $cuentas['CLINICA'] !== '' ? $cuentas['CLINICA'] : ($nClinicas ? '' : 'NO TIENE CLÍNICAS')]],
            [['Res. CC', null], ['Res. HCU', null]],
            [['Res. CEUB', null], ['Cuenta auxiliar (PGAP)', null]],
        ];
        $etiqueta = $st(['negrita' => true, 'h' => 'left', 'fondo' => self::COLORES['datos'][1]]);
        foreach ($datos as $par) {
            $f++;
            $x->Alto($f, count($par) === 1 ? 24 : 17);
            foreach ($par as $k => $dato) {
                $valor = $st(($dato[2] ?? []) + ['h' => 'left', 'negrita' => count($par) === 1]);
                $x->Poner($f, 2 + 2 * $k, $dato[0], $etiqueta);
                $x->Poner($f, 3 + 2 * $k, $dato[1], $valor);
                if (count($par) === 1) { $x->Pintar($f, 4, 5, $valor); $x->Combinar($f, 3, $f, 5); }
            }
        }

        // ---- Estudiantes, al lado de los datos del programa ----
        $lado = $x->Estilo(['letra' => 12, 'negrita' => true, 'color' => 'FFFFFF', 'h' => 'left', 'fondo' => self::COLORES['documentos'][0]] + $fuente);
        $x->Poner(4, 7, 'ESTUDIANTES', $lado);
        $x->Pintar(4, 7, 9, $lado);
        $x->Combinar(4, 7, 4, 9);
        $total = count($d['estudiantes']);
        foreach (['Inscritos' => $total, 'Activos' => $cuenta['ACTIVO'], 'Abandonos' => $cuenta['ABANDONO'], 'Masculino' => $cuenta['M'],
                  'Femenino' => $cuenta['F'], 'Sexo sin registrar' => $cuenta['']] as $texto => $n) {
            $g = ($g ?? 4) + 1;
            $x->Poner($g, 7, $texto, $st(['negrita' => true, 'h' => 'left', 'fondo' => self::COLORES['documentos'][1]]));
            $x->Pintar($g, 8, 8, $etiqueta);
            $x->Combinar($g, 7, $g, 8);
            $x->Poner($g, 9, $n, $st(['h' => 'center', 'negrita' => $texto === 'Inscritos']));
        }

        // ---- Ingresos: enlazados con los totales de la hoja MATRICULADOS ----
        $f += 2;
        $seccion($f, 'INGRESOS (Bs)', 'pagos', 6);
        $f++;
        $titulos($f, ['Concepto', 'Ingresos', 'Descuento UTO', 'IVA-IT (' . self::IVA_IT * 100 . '%)', 'Ingreso útil'], 'pagos');
        $hoja = function ($k, $c) use ($R, $filas) { return "'" . self::HOJA . "'!" . $R($filas[$k], $c); };
        $soloCuotas = array_sum($sumas) - $sumas[0];
        $fila = function ($texto, array $celdas, $fuerte = false) use ($x, $st, $bs, &$f) {
            $f++;
            $x->Alto($f, 17);
            $mas = $fuerte ? ['negrita' => true, 'fondo' => self::COLORES['pagos'][1]] : [];
            $x->Poner($f, 2, $texto, $st($mas + ['h' => 'left']));
            foreach ([0, 1, 2, 3] as $k) {
                if (isset($celdas[$k])) $x->Formula($f, 3 + $k, $celdas[$k][0], $celdas[$k][1], $st($mas + $bs));
                else $x->Poner($f, 3 + $k, '—', $st($mas + ['h' => 'right']));
            }
            return $f;
        };
        $claves = ['total', 'uto', 'iva', 'util'];
        $partes = function ($s, $uto) { return [$s, $s * $uto, $s * self::IVA_IT, $s * (1 - $uto - self::IVA_IT)]; };
        $vMat = $partes($sumas[0], self::UTO_MATRICULA);
        $vCuo = $partes($soloCuotas, self::UTO_CUOTAS);
        $mat = $cuo = $sub = [];
        foreach ($claves as $k => $clave) {
            $mat[$k] = [$hoja($clave, $C['pago0']), $vMat[$k]];
            $cuo[$k] = [$hoja($clave, $C['pagado']) . '-' . $hoja($clave, $C['pago0']), $vCuo[$k]];
        }
        $f1 = $fila('Matrículas', $mat);
        $f2 = $fila('Cuotas', $cuo);
        foreach ($claves as $k => $clave) $sub[$k] = [$R($f1, 3 + $k) . '+' . $R($f2, 3 + $k), $vMat[$k] + $vCuo[$k]];
        $f3 = $fila('Subtotal del programa', $sub, true);
        $sumar = [$R($f3, 3)];
        if ($nClinicas) $sumar[] = $R($fila('Clínicas', [[$hoja('total', $C['clinicas']), $t['clinicas']]]), 3);
        $sumar[] = $R($fila('Derecho de trámite', [[$hoja('total', $C['tramite']), $t['tramite']]]), 3);
        $fila('TOTAL RECAUDADO', [[implode('+', $sumar), array_sum($sumas) + $t['clinicas'] + $t['tramite']]], true);
        $fila('Deuda por cobrar del programa', [[$hoja('total', $C['deuda']), $t['deuda']]]);

        // ---- Módulos ----
        $f += 2;
        $seccion($f, 'MÓDULOS', 'notas', 11);
        $f++;
        $titulos($f, ['Módulo', 'Docente', '', 'Inicio', 'Final', 'Informe de notas', 'Con nota', 'Aprobados', 'Reprobados', 'Promedio'], 'notas');
        $x->Combinar($f, 3, $f, 4);
        foreach ($modulos as $k => $m) {
            $f++;
            $nombre = 'M-' . ($k + 1) . ' ' . self::Mayus($m['Nombre']);
            $x->Alto($f, max(20, 14 * ceil(mb_strlen($nombre, 'UTF-8') / 38) + 4)); // según las líneas que ocupa el nombre
            $izq = $st(['h' => 'left']);
            $dia = $st(['h' => 'center', 'formato' => 'dd/mm/yyyy']);
            $num = $st(['h' => 'center']);
            $x->Poner($f, 2, $nombre, $st(['h' => 'left', 'negrita' => true]));
            $x->Poner($f, 3, self::Texto($m['DocenteMenciones'] . ' ' . $m['Docente']), $izq);
            $x->Pintar($f, 4, 4, $izq);
            $x->Combinar($f, 3, $f, 4);
            foreach (['FechaInicio', 'FechaFinal', 'FechaAprobacionNotas'] as $j => $campo) $x->Poner($f, 5 + $j, LibroExcel::Serie($m[$campo]), $dia);
            foreach (['ConNota', 'Aprobados', 'Reprobados'] as $j => $campo) $x->Poner($f, 8 + $j, (int) $m[$campo], $num);
            $x->Poner($f, 11, $m['Promedio'] === null ? null : (float) $m['Promedio'], $st(['h' => 'center', 'formato' => '0.00']));
        }
    }
}
