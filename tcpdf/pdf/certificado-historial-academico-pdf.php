<?php
/**
 * Historial Académico - PDF
 * Se imprime SOLO el contenido (sin membrete propio) porque el papel ya viene
 * pre-impreso desde Posgrado Central (Universidad Técnica de Oruro), en hoja
 * oficio boliviano horizontal (13 x 8.5 in = 330.2 x 215.9 mm).
 * Las coordenadas se midieron sobre el formato escaneado; si la impresora
 * corre el papel unos milímetros, se ajustan en el bloque "COORDENADAS".
 *
 * Con completo=1 (demostración) dibuja también todo el formato en la misma hoja oficio
 * y NO registra la emisión.
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();
if (!isset($_SESSION['Validar']) || $_SESSION['Validar'] !== true) {
    die('Acceso no autorizado. Sesión inválida.');
}
// Los certificados los emite solo Administración o Secretaría (un estudiante no puede
// generarlos, y así tampoco saltarse el bloqueo de calificaciones por pago vencido).
if (!in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC'], true)) {
    die('Acceso no autorizado.');
}

require_once '../../vendor/autoload.php';
require_once '../../modelos/certificado.modelo.php';
require_once __DIR__ . '/formatos-certificados.php';

date_default_timezone_set('America/La_Paz');

$estudianteID = intval($_POST['estudianteID'] ?? 0);
$programaID = intval($_POST['programaID'] ?? 0);
$nombre = $_POST['nombre'] ?? '';
$programa = $_POST['programa'] ?? '';
$nivel = CertificadoModelo::GradoLegible($_POST['nivel'] ?? ''); // MAESTRIA → MAESTRÍA
$vaucher = CertificadoModelo::NormalizarVoucher($_POST['vaucher'] ?? '');
if ($vaucher === false) {
    die('Error: El N° de voucher solo puede tener letras y números (y un guion entre las dos partes)');
}
$fecha = $_POST['fecha'] ?? '';
$completo = !empty($_POST['completo']); // demostración con el formato completo

if (!$estudianteID || !$programaID || empty($nombre) || empty($fecha)) {
    die('Error: Faltan datos requeridos para generar el historial académico');
}

// Los módulos y notas se vuelven a consultar desde la BD (no se confía en el POST)
$modulos = CertificadoModelo::ObtenerModulosCalificadosModelo($estudianteID, $programaID);

if (empty($modulos)) {
    die('Error: El estudiante no tiene calificaciones registradas en este programa');
}

// Fechas de aprobación cambiadas a mano en la pantalla ("Editar fechas"): solo para este
// historial, {"Idmodulo":"AAAA-MM-DD"}. Las que faltan o no son fechas válidas usan la de
// registro de la nota. Viajan en $_POST, así que quedan guardadas con el documento.
$fechasAprobacion = json_decode((string)($_POST['fechasAprobacion'] ?? ''), true);
$fechasAprobacion = is_array($fechasAprobacion) ? $fechasAprobacion : [];
foreach ($modulos as &$mod) {
    $editada = (string)($fechasAprobacion[$mod['Idmodulo']] ?? '');
    $fechaValida = DateTime::createFromFormat('Y-m-d', $editada);
    if ($fechaValida && $fechaValida->format('Y-m-d') === $editada) {
        $mod['FechaRegistro'] = $editada;
    }
}
unset($mod);

// El N° de voucher es único en todo el sistema (también entre certificados). La
// demostración (completo=1) no registra nada, así que no se revisa.
$voucherRepetido = empty($_POST['completo']) ? CertificadoModelo::VoucherRepetidoMensaje($vaucher, intval($_POST['idDocumento'] ?? 0)) : null;
if ($voucherRepetido) {
    die('Error: ' . htmlspecialchars($voucherRepetido));
}

// Se guardan los datos del formulario para poder reimprimirlo (y corregirlo) desde
// Registro de documentos; con idDocumento es una reimpresión de ese registro.
// En la vista previa (antes de generar) y en la demostración no se registra nada.
if (!CertificadoModelo::EsVistaPrevia() && !$completo) {
    CertificadoModelo::RegistrarEmisionModelo(
        'HISTORIAL_ACADEMICO', $estudianteID, $programaID, $nombre, $vaucher, $_SESSION['IdUsuario'] ?? null,
        $_POST, intval($_POST['idDocumento'] ?? 0)
    );
}

/**
 * "MODULO I" -> "MOD.I" (así se abrevia en el formato pre-impreso)
 */
function siglaModuloHistorial($codigoModulo)
{
    return str_ireplace('MODULO ', 'MOD.', trim($codigoModulo));
}

$mesesEspanolMinuscula = [
    1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
    5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
    9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'
];

$timestampFecha = strtotime($fecha);
$fechaTexto = (int) date('j', $timestampFecha) . ' de ' . $mesesEspanolMinuscula[(int) date('n', $timestampFecha)] . ' de ' . date('Y', $timestampFecha);

// ===================================
// COORDENADAS (mm) - Hoja OFICIO boliviano horizontal: papel real 33 x 21,5 cm
// (2026-12-03: NO usar el tamaño del Word HISTORIAL_ACADEMICO.docx, que es 8,5 x 14").
// Medidas tomadas del papel pre-impreso escaneado a 200 ppp
// (img20261203_15481765.pdf, 2026-12-03), medidas desde el borde izquierdo y el
// borde de arriba del papel. Ese escaneo no alcanza los últimos ~15 mm de la
// derecha: el final de los renglones y de la tabla se completó por simetría.
// Todo se escribe DENTRO de las celdas/líneas del papel, con margen interno,
// y la letra se achica sola si el texto no entra.
// ===================================
const HIST_ANCHO_HOJA = 330.2;
const HIST_ALTO_HOJA = 215.9;
const HIST_PADDING = 1.5;          // separación del texto respecto a las líneas impresas
// Letra Times New Roman (fuente base de TCPDF, no necesita archivos), tamaño 12;
// solo se achica si el texto no entra en su casilla o renglón.
const HIST_FUENTE = 'times';
const HIST_TAMANO = 12;
// Corrección de la IMPRESORA: cuánto corre el papel al imprimir (positivo = los datos
// van más a la derecha; negativo = a la izquierda). El formato dibujado
// (demostración) no se mueve. Las coordenadas de abajo son las del papel real.
// 2026-12-03: encabezado 3 cm y tabla 5 cm a la izquierda de 16,2 mm, luego todo
// 3 cm a la derecha, según las impresiones de Luis. Después, la tabla de modo que
// "MOD.I" empiece a 2 cm del borde izquierdo de la hoja (15,7 + 1,5 + 2,8 = 20 mm),
// y luego 1,4 cm más a la derecha (MOD.I a 3,4 cm del borde).
const HIST_DX_ENCABEZADO = 16.2 - 30 + 30;   // nombre, N°, programa, nivel y fecha
const HIST_DX_TABLA = 2.8 + 14;              // módulo, nombre del módulo, calif. y fecha de aprob.
// Ajustes por columna dentro de la tabla (mm, negativo = a la izquierda)
const HIST_RECORTE_NOMBRE = 7.0;   // el nombre del módulo termina 0,7 cm antes (empieza igual)
const HIST_DX_NOTA = -5.0;         // calificación
const HIST_DX_FECHA = -5.0;        // fecha de aprobación
// Interlineado sencillo para los nombres de módulo (y el renglón de toda la fila)
const HIST_INTERLINEADO = 1.0;
// Si un nombre de módulo es tan largo que no entra en su renglón, se junta el
// interlineado SOLO de ese nombre, hasta este mínimo, sin cambiar la letra; la letra
// se achica únicamente si ni con el interlineado mínimo entra.
const HIST_INTERLINEADO_MINIMO = 0.8;

// Campos del encabezado: [x inicial, x final, línea base]. Cada campo empieza
// ~1,3 mm después de su etiqueta y termina antes de la etiqueta siguiente; la
// letra queda ~0,9 mm por encima de los puntos (los puntos van en base + 1,5).
$CAMPOS = [
    'nombre'   => [62.0, 218.5, 46.1],   // "NOMBRES Y APELLIDOS:" termina en 60,7; "N°" empieza en 220,2
    'vaucher'  => [225.5, 315.0, 46.8],  // "N°" termina en 224,0
    'programa' => [40.0, 315.0, 52.6],   // "PROGRAMA:" termina en 38,4
    'nivel'    => [28.8, 193.0, 58.8],   // "NIVEL:" termina en 27,3; "FECHA:" empieza en 194,6
    'fecha'    => [208.8, 315.0, 59.3],  // "FECHA:" termina en 207,3
];

// Cuerpo de la tabla (debajo de la cabecera "Módulo / Asignatura / Calif. / Fecha")
$Y_CUERPO_INI = 76.5;
$Y_CUERPO_FIN = 176.0;

// Columnas de cada bloque: [x inicial, x final] = las líneas verticales impresas
$BLOQUES = [
    // Bloque izquierdo: MOD.I - MOD.VI
    ['sigla' => [15.7, 41.9], 'nombre' => [41.9, 123.8], 'nota' => [123.8, 139.9], 'fecha' => [139.9, 166.0]],
    // Bloque derecho: MOD.VII - MOD.XII
    ['sigla' => [166.0, 192.2], 'nombre' => [192.2, 274.7], 'nota' => [274.7, 290.4], 'fecha' => [290.4, 316.4]],
];
$MODULOS_POR_BLOQUE = 6;

/**
 * Escribe un texto en una línea del encabezado, sin pasarse del final de la
 * línea impresa: si no entra, reduce la letra (hasta 6 pt).
 */
function campoHistorial($pdf, array $campo, $texto, $estilo, $tamano)
{
    [$xIni, $xFin, $base] = $campo;
    $ancho = $xFin - $xIni - HIST_PADDING;
    $pdf->SetFont(HIST_FUENTE, $estilo, $tamano);
    while ($tamano > 6 && $pdf->GetStringWidth($texto) > $ancho) {
        $tamano -= 0.5;
        $pdf->SetFont(HIST_FUENTE, $estilo, $tamano);
    }
    $alto = $tamano * 0.3528 * 1.25;            // alto de la línea según la letra
    $pdf->SetXY($xIni + HIST_PADDING / 2, $base - $alto + 0.6);
    $pdf->Cell($ancho, $alto, $texto, 0, 0, 'L', false, '', 1); // 1 = comprime si aún no entra
}

/**
 * Alto que necesita cada fila (módulo) de un bloque con la letra y el interlineado dados.
 */
function altosFilasHistorial($pdf, array $filas, array $bloque, $tamano, $interlineado = HIST_INTERLINEADO)
{
    $pdf->SetFont(HIST_FUENTE, 'I', $tamano);
    $anchoNombre = $bloque['nombre'][1] - $bloque['nombre'][0] - 2 * HIST_PADDING;
    $altoLinea = $tamano * 0.3528 * $interlineado;
    $altos = [];
    foreach ($filas as $fila) {
        $lineas = max(1, $pdf->getNumLines($fila['nombre'], $anchoNombre, false, true, 0, 0));
        $altos[] = $lineas * $altoLinea + 2 * HIST_PADDING;
    }
    return $altos;
}

// ===================================
// GENERACIÓN DEL PDF
// ===================================
$pdf = new TCPDF('L', 'mm', array(HIST_ALTO_HOJA, HIST_ANCHO_HOJA), true, 'UTF-8', false);
$correlativo = $completo ? CertificadoModelo::ContarEmitidosModelo('HISTORIAL_ACADEMICO') + 1 : 0;
$pdf->SetCreator('Sistema de Gestión Académica - Posgrado FCS');
$pdf->SetAuthor('Posgrado FCS - Universidad Técnica de Oruro');
$pdf->SetTitle('Historial Académico - ' . $nombre);
$pdf->SetSubject('Historial Académico');

$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(0, 0, 0);
$pdf->SetAutoPageBreak(false);
$pdf->setCellPaddings(0, 0, 0, 0);

$modulosPorHoja = array_chunk($modulos, $MODULOS_POR_BLOQUE * count($BLOQUES));

// Columnas donde se escriben los datos: sobre el papel pre-impreso, con los ajustes
// por columna (HIST_RECORTE_NOMBRE, HIST_DX_NOTA, HIST_DX_FECHA); en la demostración,
// las mismas del formato dibujado.
$BLOQUES_DATOS = $BLOQUES;
if (!$completo) {
    foreach ($BLOQUES_DATOS as &$b) {
        $b['nombre'][1] -= HIST_RECORTE_NOMBRE;
        $b['nota'] = [$b['nota'][0] + HIST_DX_NOTA, $b['nota'][1] + HIST_DX_NOTA];
        $b['fecha'] = [$b['fecha'][0] + HIST_DX_FECHA, $b['fecha'][1] + HIST_DX_FECHA];
    }
    unset($b);
}

foreach ($modulosPorHoja as $chunk) {
    $pdf->AddPage();
    if ($completo) {
        dibujarFormatoHistorial($pdf, $CAMPOS, $BLOQUES, $Y_CUERPO_INI, $Y_CUERPO_FIN, $correlativo);
    }
    $pdf->SetTextColor(0, 0, 0);
    // Sobre el papel pre-impreso, los datos se corren HIST_DX_* (corrección de la
    // impresora). En la demostración el formato y los datos salen juntos: no se corren.
    $pdf->StartTransform();
    $pdf->Translate($completo ? 0 : HIST_DX_ENCABEZADO, 0);

    // Encabezado (se repite en cada hoja)
    // Nombre en cursiva; N°, programa, nivel y fecha en negrita
    // Ajuste propio de cada campo (mm, positivo = a la derecha), sobre HIST_DX_ENCABEZADO;
    // el ancho se acorta lo mismo para no pasarse del final del renglón.
    $correr = function (array $c, $dx = 0) use ($completo) {
        if ($completo) {
            return $c;
        }
        // sin pasar de 5 mm antes del borde derecho de la hoja
        return [$c[0] + $dx, min($c[1], HIST_ANCHO_HOJA - 5 - HIST_DX_ENCABEZADO), $c[2]];
    };
    campoHistorial($pdf, $correr($CAMPOS['nombre'], 10), mb_strtoupper($nombre, 'UTF-8'), 'I', HIST_TAMANO);
    campoHistorial($pdf, $correr($CAMPOS['vaucher']), mb_strtoupper($vaucher, 'UTF-8'), 'B', HIST_TAMANO);
    campoHistorial($pdf, $correr($CAMPOS['programa'], 15), mb_strtoupper($programa, 'UTF-8'), 'B', HIST_TAMANO);
    campoHistorial($pdf, $correr($CAMPOS['nivel'], 15), mb_strtoupper($nivel, 'UTF-8'), 'B', HIST_TAMANO);
    campoHistorial($pdf, $correr($CAMPOS['fecha'], 15), $fechaTexto, 'B', HIST_TAMANO);
    $pdf->StopTransform();
    $pdf->StartTransform();
    $pdf->Translate($completo ? 0 : HIST_DX_TABLA, 0);

    // Filas de cada bloque (6 módulos a la izquierda, 6 a la derecha)
    $altoDisponible = $Y_CUERPO_FIN - $Y_CUERPO_INI - 2 * HIST_PADDING;

    // Filas de cada bloque
    $filasPorBloque = [];
    foreach ($BLOQUES_DATOS as $i => $bloque) {
        $filas = [];
        foreach (array_slice($chunk, $i * $MODULOS_POR_BLOQUE, $MODULOS_POR_BLOQUE) as $mod) {
            $filas[] = [
                'sigla' => siglaModuloHistorial($mod['codigomodulo']),
                'nombre' => mb_strtoupper(trim($mod['nombremodulo']), 'UTF-8'),
                'nota' => (string)intval($mod['Nota']),
                'fecha' => !empty($mod['FechaRegistro']) ? date('d/m/Y', strtotime($mod['FechaRegistro'])) : '-',
            ];
        }
        $filasPorBloque[$i] = $filas;
    }

    // Seis renglones iguales por bloque, a la misma altura en los dos bloques
    // (MOD.I al lado de MOD.VII...). Un solo tamaño de letra para toda la hoja:
    // HIST_TAMANO, y solo se achica si algún nombre no entra en su renglón ni con el
    // interlineado mínimo (los largos primero se acomodan juntando su interlineado).
    $altoParejo = $altoDisponible / $MODULOS_POR_BLOQUE;
    $tamano = HIST_TAMANO;
    foreach ($BLOQUES_DATOS as $i => $bloque) {
        while ($filasPorBloque[$i] && $tamano > 6
            && max(altosFilasHistorial($pdf, $filasPorBloque[$i], $bloque, $tamano, HIST_INTERLINEADO_MINIMO)) > $altoParejo) {
            $tamano -= 0.5;
        }
    }
    // Interlineado de cada nombre: el sencillo si entra; si no, el más grande que lo
    // deja dentro de su renglón (sin bajar de HIST_INTERLINEADO_MINIMO).
    foreach ($BLOQUES_DATOS as $i => $bloque) {
        foreach ($filasPorBloque[$i] as $k => $fila) {
            $r = HIST_INTERLINEADO;
            while ($r > HIST_INTERLINEADO_MINIMO + 0.001
                && altosFilasHistorial($pdf, [$fila], $bloque, $tamano, $r)[0] > $altoParejo) {
                $r -= 0.05;
            }
            $filasPorBloque[$i][$k]['interlineado'] = max($r, HIST_INTERLINEADO_MINIMO);
        }
    }

    foreach ($BLOQUES_DATOS as $i => $bloque) {
        $filas = $filasPorBloque[$i];
        if (!$filas) {
            continue;
        }
        $altos = array_fill(0, count($filas), $altoParejo);

        // Interlineado sencillo y todo alineado arriba: el primer renglón del nombre
        // queda en la misma línea recta que la sigla, la nota y la fecha.
        $pdf->setCellHeightRatio(HIST_INTERLINEADO);
        $altoLinea = $tamano * 0.3528 * HIST_INTERLINEADO;
        $y = $Y_CUERPO_INI + HIST_PADDING;
        foreach ($filas as $k => $fila) {
            $yTexto = $y + HIST_PADDING;

            // Sigla y nombre del módulo en cursiva; calificación y fecha en negrita
            $pdf->SetFont(HIST_FUENTE, 'I', $tamano);
            [$x0, $x1] = $bloque['sigla'];
            $pdf->SetXY($x0 + HIST_PADDING, $yTexto);
            $pdf->Cell($x1 - $x0 - 2 * HIST_PADDING, $altoLinea, $fila['sigla'], 0, 0, 'L', false, '', 1, false, 'T', 'T');

            $pdf->SetFont(HIST_FUENTE, 'I', $tamano);
            [$x0, $x1] = $bloque['nombre'];
            $pdf->setCellHeightRatio($fila['interlineado']);
            $pdf->MultiCell($x1 - $x0 - 2 * HIST_PADDING, $tamano * 0.3528 * $fila['interlineado'], $fila['nombre'], 0, 'L', false, 0,
                $x0 + HIST_PADDING, $yTexto, true, 0, false, true, 0, 'T');
            $pdf->setCellHeightRatio(HIST_INTERLINEADO);

            $pdf->SetFont(HIST_FUENTE, 'B', $tamano);
            [$x0, $x1] = $bloque['nota'];
            $pdf->SetXY($x0 + HIST_PADDING, $yTexto);
            $pdf->Cell($x1 - $x0 - 2 * HIST_PADDING, $altoLinea, $fila['nota'], 0, 0, 'C', false, '', 1, false, 'T', 'T');

            $pdf->SetFont(HIST_FUENTE, 'B', $tamano);
            [$x0, $x1] = $bloque['fecha'];
            $pdf->SetXY($x0 + HIST_PADDING, $yTexto);
            $pdf->Cell($x1 - $x0 - 2 * HIST_PADDING, $altoLinea, $fila['fecha'], 0, 0, 'C', false, '', 1, false, 'T', 'T');

            $y += $altos[$k];
        }
        $pdf->setCellHeightRatio(1.25);
    }
    $pdf->StopTransform();
}

if (CertificadoModelo::EsVistaPrevia()) {
    CertificadoModelo::MarcarVistaPrevia($pdf, true);
}

if (ob_get_contents()) {
    ob_end_clean();
}

$nombreArchivo = ($completo ? 'Demostracion_' : '') . 'Historial_Academico_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $nombre) . '_' . date('Ymd') . '.pdf';
$pdf->Output($nombreArchivo, 'I');
exit;
