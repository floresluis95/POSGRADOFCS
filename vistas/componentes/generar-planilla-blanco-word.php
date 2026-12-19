<?php
/**
 * Planilla de calificaciones EN BLANCO, en Word (.docx), para que el docente la
 * llene a mano. Mismo formato que la planilla oficial en PDF
 * (generar-pdf-calificaciones-tcpdf.php): encabezado con logos, cuadro PROGRAMA /
 * MÓDULO / DOCENTE / FECHA, tabla POSGRADUANTES / CALIFICACIÓN, escala y firmas;
 * pero las columnas NUM. y LITERAL van vacías y la fecha de firma con rayas.
 *
 * Los posgraduantes son los que cursan el módulo (sin abandonos), igual que en la
 * lista de asistencia, ordenados por apellido paterno, materno y nombre.
 *
 * El .docx se arma a mano (XML + ZIP sin comprimir) para no depender de la
 * extensión zip ni de librerías nuevas en el servidor.
 */

date_default_timezone_set('America/La_Paz');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['Validar']) || !$_SESSION['Validar']) {
    ob_end_clean();
    die('Acceso denegado. Sesión no válida.');
}
if (!in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC', 'AUX', 'DOC'], true)) {
    ob_end_clean();
    die('Acceso denegado.');
}

require_once file_exists(__DIR__ . '/../../modelos/conexion.modelo.php') ? __DIR__ . '/../../modelos/conexion.modelo.php' : __DIR__ . '/../../core/conexion.modelo.php';
require_once __DIR__ . '/../../modelos/matricula.modelo.php';        // quién cursa el módulo (abandonos)
require_once __DIR__ . '/../../modelos/institucion.modelo.php';      // datos y logos de la institución
require_once __DIR__ . '/../../modelos/configuracion.modelo.php';    // nota mínima (escala)
require_once __DIR__ . '/../../modelos/autoridad.modelo.php';        // nombre del coordinador (firma)
require_once __DIR__ . '/../../modelos/planillaguardada.modelo.php'; // el docente solo ve sus módulos

$moduloID = (int) ($_GET['moduloID'] ?? 0);
$programaID = (int) ($_GET['programaID'] ?? 0);
if ($moduloID <= 0 || $programaID <= 0) {
    ob_end_clean();
    die('Parámetros inválidos.');
}
if (!PlanillaGuardadaModelo::PuedeVerModulo($programaID, $moduloID)) {
    ob_end_clean();
    http_response_code(403);
    die('No tiene permisos para descargar la planilla de este módulo.');
}

// ---------- Datos ----------
try {
    $conexion = Conexion::Conectar();
    $stmt = $conexion->prepare("
        SELECT m.nombremodulo, m.codigomodulo, m.FechaInicio, m.FechaFinal,
               p.NombrePrograma, p.Sigla,
               TRIM(CONCAT_WS(' ', NULLIF(TRIM(d.Menciones), ''), d.Nombre, d.Apaterno, d.Amaterno)) AS NombreDocente
        FROM modulos m
        LEFT JOIN programa p ON p.ProgramaID = m.ProgramaId
        LEFT JOIN docente d ON d.DocenteID = m.DocenteID
        WHERE m.Idmodulo = :moduloID AND m.ProgramaId = :programaID
    ");
    $stmt->execute([':moduloID' => $moduloID, ':programaID' => $programaID]);
    $mod = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mod) {
        ob_end_clean();
        die('No se encontró el módulo.');
    }

    $stmt = $conexion->prepare("
        SELECT e.Nombre, e.Apaterno, e.Amaterno
        FROM estudiante e
        INNER JOIN estudianteprograma ep ON e.EstudianteID = ep.EstudianteID
        WHERE ep.ProgramaID = :programaID
          AND " . MatriculaModelos::SqlCursaModulo('ep', ':moduloID') . "
        ORDER BY e.Apaterno, e.Amaterno, e.Nombre
    ");
    $stmt->bindValue(':programaID', $programaID, PDO::PARAM_INT);
    $stmt->bindValue(':moduloID', $moduloID, PDO::PARAM_INT);
    $stmt->execute();
    $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    ob_end_clean();
    error_log('generar-planilla-blanco-word: ' . $e->getMessage());
    die('Error al consultar los datos del módulo.');
}

// Los nombres se guardan con htmlspecialchars: se decodifican antes de escribirlos
$dec = function ($t) { return html_entity_decode((string) $t, ENT_QUOTES, 'UTF-8'); };
$programaNombre = $dec($mod['NombrePrograma']);
$moduloNombre = $dec($mod['nombremodulo']);
$moduloCodigo = $dec($mod['codigomodulo']);
$docenteNombre = $dec($mod['NombreDocente']);
$sigla = $dec($mod['Sigla']);
$moduloTexto = trim(($moduloCodigo !== '' ? $moduloCodigo . ' – ' : '') . $moduloNombre);
// En la columna MÓDULO solo va el número ("MÓDULO III" → "III")
$moduloNumero = trim(preg_replace('/^\s*m(ó|o|Ó|O)dulo\s*/iu', '', $moduloCodigo));
$notaMinima = ConfiguracionModelo::NotaAprobacion();
$coordinadorNombre = AutoridadModelo::NombreParaDocumento(AutoridadModelo::ListarModelo(), 'COORDINADOR');
// "Oruro - Bolivia" → "Oruro" (para la línea de lugar y fecha)
$ciudad = trim(preg_replace('/\s*[-,].*$/u', '', InstitucionModelo::Ciudad()));

function pbFechaLarga($ymd) {
    $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
              'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $ts = $ymd ? strtotime($ymd) : false;
    return $ts ? date('j', $ts) . ' de ' . $meses[(int) date('n', $ts)] . ' del ' . date('Y', $ts) : '__________';
}

// ---------- Ayudas para el XML de Word ----------
// Medidas: twips (1 mm = 56,7 twips); imágenes en EMU (1 mm = 36000)
function pbX($t) { return htmlspecialchars((string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function pbTw($mm) { return (int) round($mm * 56.6929); }

/** Párrafo con un texto. $o: b, size (pt), align, after (pt), before (pt), borde inferior */
function pbP($texto, array $o = []) {
    $ppr = '<w:spacing w:before="' . (int) (($o['before'] ?? 0) * 20) . '" w:after="' . (int) (($o['after'] ?? 0) * 20) . '" w:line="240" w:lineRule="auto"/>';
    if (!empty($o['bordeInf'])) {
        $ppr .= '<w:pBdr><w:bottom w:val="' . $o['bordeInf'] . '" w:sz="' . ($o['bordeSz'] ?? 6) . '" w:space="1" w:color="000000"/></w:pBdr>';
    }
    $ppr .= '<w:jc w:val="' . ($o['align'] ?? 'left') . '"/>';
    $runs = '';
    foreach ((array) $texto as $i => $linea) {
        $runs .= pbR($linea, $o, $i > 0);
    }
    return '<w:p><w:pPr>' . $ppr . '</w:pPr>' . $runs . '</w:p>';
}

function pbR($texto, array $o = [], $saltoAntes = false) {
    $rpr = '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman"/>';
    if (!empty($o['b'])) $rpr .= '<w:b/>';
    $sz = (int) round(($o['size'] ?? 10) * 2);
    $rpr .= '<w:sz w:val="' . $sz . '"/><w:szCs w:val="' . $sz . '"/>';
    return '<w:r><w:rPr>' . $rpr . '</w:rPr>' . ($saltoAntes ? '<w:br/>' : '')
         . '<w:t xml:space="preserve">' . pbX($texto) . '</w:t></w:r>';
}

/** Celda. $o: w (twips), span, fill, vAlign, bordes ('todos'|'ninguno'|xml propio) */
function pbTc($contenido, array $o = []) {
    $tcpr = '<w:tcW w:w="' . (int) $o['w'] . '" w:type="dxa"/>';
    if (!empty($o['span'])) $tcpr .= '<w:gridSpan w:val="' . (int) $o['span'] . '"/>';
    if (isset($o['bordes'])) $tcpr .= '<w:tcBorders>' . $o['bordes'] . '</w:tcBorders>';
    if (!empty($o['fill'])) $tcpr .= '<w:shd w:val="clear" w:color="auto" w:fill="' . $o['fill'] . '"/>';
    $tcpr .= '<w:vAlign w:val="' . ($o['vAlign'] ?? 'center') . '"/>';
    return '<w:tc><w:tcPr>' . $tcpr . '</w:tcPr>' . $contenido . '</w:tc>';
}

/** Tabla. $anchos en twips; $filas = [['alto' => tw|null, 'cabecera' => bool, 'celdas' => xml]] */
function pbTabla(array $anchos, array $filas, $conBordes = true, $jc = 'center') {
    $b = $conBordes ? 'single' : 'nil';
    $bordes = '';
    foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $lado) {
        $bordes .= '<w:' . $lado . ' w:val="' . $b . '" w:sz="4" w:space="0" w:color="000000"/>';
    }
    $xml = '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($anchos) . '" w:type="dxa"/><w:jc w:val="' . $jc . '"/>'
         . '<w:tblBorders>' . $bordes . '</w:tblBorders><w:tblLayout w:type="fixed"/>'
         . '<w:tblCellMar><w:left w:w="57" w:type="dxa"/><w:right w:w="57" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
    foreach ($anchos as $a) $xml .= '<w:gridCol w:w="' . (int) $a . '"/>';
    $xml .= '</w:tblGrid>';
    foreach ($filas as $f) {
        $trpr = '<w:cantSplit/>';
        if (!empty($f['cabecera'])) $trpr .= '<w:tblHeader/>';
        if (!empty($f['alto'])) $trpr .= '<w:trHeight w:val="' . (int) $f['alto'] . '" w:hRule="' . ($f['regla'] ?? 'exact') . '"/>';
        $xml .= '<w:tr><w:trPr>' . $trpr . '</w:trPr>' . $f['celdas'] . '</w:tr>';
    }
    return $xml . '</w:tbl>';
}

// ---------- Logos (PNG/JPG en word/media) ----------
$medios = [];      // nombreArchivo => bytes
$relaciones = [];  // rId => nombreArchivo
function pbLogo($clave, $ladoMm, array &$medios, array &$relaciones) {
    $origen = InstitucionModelo::LogoPdf($clave);
    if (!$origen) return '';
    $bytes = $origen[0] === '@' ? substr($origen, 1) : @file_get_contents($origen);
    $info = $bytes ? @getimagesizefromstring($bytes) : false;
    if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) return '';
    $ext = $info[2] === IMAGETYPE_PNG ? 'png' : 'jpeg';
    $n = count($medios) + 1;
    $archivo = 'logo' . $n . '.' . $ext;
    $rId = 'rIdImg' . $n;
    $medios[$archivo] = $bytes;
    $relaciones[$rId] = $archivo;
    // Cabe en un cuadro de $ladoMm sin deformarse (igual que en el PDF)
    $escala = min($ladoMm / $info[0], $ladoMm / $info[1]);
    $cx = (int) round($info[0] * $escala * 36000);
    $cy = (int) round($info[1] * $escala * 36000);
    return '<w:p><w:pPr><w:spacing w:before="0" w:after="0"/><w:jc w:val="center"/></w:pPr><w:r><w:drawing>'
        . '<wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
        . '<wp:docPr id="' . $n . '" name="Logo ' . $n . '"/>'
        . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
        . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<pic:nvPicPr><pic:cNvPr id="' . $n . '" name="' . $archivo . '"/><pic:cNvPicPr/></pic:nvPicPr>'
        . '<pic:blipFill><a:blip r:embed="' . $rId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
        . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
        . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
}

// ---------- Cuerpo del documento ----------
$margenMm = 22;
$anchoUtil = pbTw(215.9 - 2 * $margenMm); // hoja carta
$gris = 'E8E8E8';
$sinBordes = '<w:top w:val="nil"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/>';
$cuerpo = '';

// Encabezado institucional: logo | textos | logo
$wLogo = pbTw(23);
$logoIzq = pbLogo('LOGO_IZQUIERDO', 21, $medios, $relaciones) ?: pbP('');
$logoDer = pbLogo('LOGO_DERECHO', 21, $medios, $relaciones) ?: pbP('');
$textos = pbP(InstitucionModelo::Universidad(), ['b' => true, 'size' => 14, 'align' => 'center'])
        . pbP(InstitucionModelo::Facultad(), ['b' => true, 'size' => 11, 'align' => 'center'])
        . pbP(InstitucionModelo::Unidad(), ['b' => true, 'size' => 11, 'align' => 'center'])
        . pbP(InstitucionModelo::DireccionCompleta(' - ', false), ['size' => 8, 'align' => 'center'])
        . pbP(InstitucionModelo::Ciudad(), ['size' => 8, 'align' => 'center']);
$cuerpo .= pbTabla([$wLogo, $anchoUtil - 2 * $wLogo, $wLogo], [[
    'celdas' => pbTc($logoIzq, ['w' => $wLogo]) . pbTc($textos, ['w' => $anchoUtil - 2 * $wLogo]) . pbTc($logoDer, ['w' => $wLogo]),
]], false);
// Doble línea bajo el encabezado
$cuerpo .= pbP('', ['size' => 4, 'bordeInf' => 'double', 'bordeSz' => 6, 'after' => 8]);

// Cuadro de datos del módulo
$wEt = (int) round($anchoUtil * 0.35);
$wVal = $anchoUtil - $wEt;
$filaDato = function ($etiqueta, $valor) use ($wEt, $wVal, $gris) {
    return ['alto' => pbTw(6), 'regla' => 'atLeast', 'celdas' =>
        pbTc(pbP($etiqueta, ['b' => true, 'align' => 'center']), ['w' => $wEt, 'fill' => $gris])
      . pbTc(pbP($valor, ['align' => 'center']), ['w' => $wVal, 'span' => 2])];
};
$mitad = (int) floor($wVal / 2);
$cuerpo .= pbTabla([$wEt, $mitad, $wVal - $mitad], [
    $filaDato('PROGRAMA:', $programaNombre . ($sigla !== '' ? ' (' . $sigla . ')' : '')),
    $filaDato('MÓDULO:', $moduloTexto),
    $filaDato('DOCENTE:', $docenteNombre !== '' ? $docenteNombre : '—'),
    ['alto' => pbTw(6), 'regla' => 'atLeast', 'celdas' =>
        pbTc(pbP('FECHA:', ['b' => true, 'align' => 'center']), ['w' => $wEt, 'fill' => $gris])
      . pbTc(pbP(pbFechaLarga($mod['FechaInicio']), ['align' => 'center']), ['w' => $mitad])
      . pbTc(pbP(pbFechaLarga($mod['FechaFinal']), ['align' => 'center']), ['w' => $wVal - $mitad])],
]);

// Título
$cuerpo .= pbP('PLANILLA DE CALIFICACIONES', ['b' => true, 'size' => 11, 'align' => 'center', 'before' => 6, 'after' => 12, 'bordeInf' => 'single', 'bordeSz' => 4]);

// Tabla: N° | NOMBRE COMPLETO | SIGLA | MÓDULO | NUM. | LITERAL (proporciones del formato)
$proporcion = [36, 265, 97, 85, 58, 146];
$w = array_map(function ($p) use ($anchoUtil, $proporcion) { return (int) floor($anchoUtil * $p / array_sum($proporcion)); }, $proporcion);
$w[1] += $anchoUtil - array_sum($w);
$cab = ['b' => true, 'size' => 9.5, 'align' => 'center'];
$filas = [
    ['cabecera' => true, 'alto' => pbTw(5.5), 'celdas' =>
        pbTc(pbP('POSGRADUANTES', $cab), ['w' => $w[0] + $w[1] + $w[2] + $w[3], 'span' => 4, 'fill' => $gris])
      . pbTc(pbP('CALIFICACIÓN', $cab), ['w' => $w[4] + $w[5], 'span' => 2, 'fill' => $gris])],
    ['cabecera' => true, 'alto' => pbTw(5.5), 'celdas' => implode('', array_map(function ($t, $i) use ($w, $cab, $gris) {
        return pbTc(pbP($t, $cab), ['w' => $w[$i], 'fill' => $gris]);
    }, ['N°', 'NOMBRE COMPLETO', 'SIGLA', 'MÓDULO', 'NUM.', 'LITERAL'], array_keys($w)))],
];
$letra = ['size' => 9.5];
// Filas un poco más altas que en el PDF (8 mm) para escribir la nota a mano
$altoFila = pbTw(8);
foreach (array_values($estudiantes) as $i => $e) {
    $nombre = trim(preg_replace('/\s+/', ' ', $dec($e['Apaterno']) . ' ' . $dec($e['Amaterno']) . ' ' . $dec($e['Nombre'])));
    $filas[] = ['alto' => $altoFila, 'celdas' =>
        pbTc(pbP((string) ($i + 1), $letra + ['align' => 'center']), ['w' => $w[0]])
      . pbTc(pbP($nombre, $letra), ['w' => $w[1]])
      . pbTc(pbP($sigla, $letra + ['align' => 'center']), ['w' => $w[2]])
      . pbTc(pbP($moduloNumero, $letra + ['align' => 'center']), ['w' => $w[3]])
      . pbTc(pbP(''), ['w' => $w[4]])
      . pbTc(pbP(''), ['w' => $w[5]])];
}
if (empty($estudiantes)) {
    $filas[] = ['alto' => pbTw(10), 'celdas' => pbTc(pbP('No hay estudiantes inscritos en este módulo', ['align' => 'center']), ['w' => $anchoUtil, 'span' => 6])];
}
$cuerpo .= pbTabla($w, $filas);

// Escala de calificación (nota mínima de Configuración, nunca escrita a mano)
$cuerpo .= pbP('', ['after' => 10]);
$wEsc1 = pbTw(42);
$wEsc2 = pbTw(46);
$cajaEscala = pbTabla([pbTw(17), pbTw(29)], [
    ['celdas' => pbTc(pbP('0  –  ' . ($notaMinima - 1)), ['w' => pbTw(17)]) . pbTc(pbP('REPROBADO'), ['w' => pbTw(29)])],
    ['celdas' => pbTc(pbP($notaMinima . '  –  100'), ['w' => pbTw(17)]) . pbTc(pbP('APROBADO'), ['w' => pbTw(29)])],
], false, 'left');
$bordeCaja = '<w:top w:val="single" w:sz="4" w:color="000000"/><w:left w:val="single" w:sz="4" w:color="000000"/>'
           . '<w:bottom w:val="single" w:sz="4" w:color="000000"/><w:right w:val="single" w:sz="4" w:color="000000"/>';
$cuerpo .= pbTabla([$wEsc1, $wEsc2], [['celdas' =>
    pbTc(pbP('ESCALA DE CALIFICACIÓN', ['size' => 8.5]), ['w' => $wEsc1, 'bordes' => $sinBordes])
  . pbTc($cajaEscala . pbP('', ['size' => 2]), ['w' => $wEsc2, 'bordes' => $bordeCaja])]], false, 'left');

// Lugar y fecha: en blanco, para llenarla al firmar
$cuerpo .= pbP($ciudad . ', ______ de ____________________ del ________', ['align' => 'right', 'before' => 12, 'after' => 0]);

// Firmas: línea punteada encima del nombre y el cargo
$wFirma = (int) floor(($anchoUtil - pbTw(16)) / 2);
$punteada = '<w:top w:val="dotted" w:sz="6" w:space="0" w:color="000000"/><w:left w:val="nil"/><w:bottom w:val="nil"/><w:right w:val="nil"/>';
$firma = function ($nombre, $cargo) {
    return pbP($nombre !== '' ? $nombre : ' ', ['b' => true, 'size' => 9.5, 'align' => 'center'])
         . pbP($cargo, ['size' => 9, 'align' => 'center']);
};
$cuerpo .= pbP('', ['after' => 40]);
$cuerpo .= pbTabla([$wFirma, $anchoUtil - 2 * $wFirma, $wFirma], [['celdas' =>
    pbTc($firma($docenteNombre, 'DOCENTE'), ['w' => $wFirma, 'bordes' => $punteada, 'vAlign' => 'top'])
  . pbTc(pbP(''), ['w' => $anchoUtil - 2 * $wFirma, 'bordes' => $sinBordes])
  . pbTc($firma($coordinadorNombre, InstitucionModelo::CargoFirma()), ['w' => $wFirma, 'bordes' => $punteada, 'vAlign' => 'top'])]], false);
$cuerpo .= pbP('', ['size' => 2]); // Word pide un párrafo después de la última tabla

$margenTw = pbTw($margenMm);
$documento = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
    . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
    . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
    . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
    . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:body>'
    . $cuerpo
    . '<w:sectPr><w:pgSz w:w="12240" w:h="15840"/>'
    . '<w:pgMar w:top="' . pbTw(10) . '" w:right="' . $margenTw . '" w:bottom="' . pbTw(12) . '" w:left="' . $margenTw . '" w:header="0" w:footer="0" w:gutter="0"/>'
    . '</w:sectPr></w:body></w:document>';

// ---------- Paquete .docx ----------
$tipos = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Default Extension="png" ContentType="image/png"/>'
    . '<Default Extension="jpeg" ContentType="image/jpeg"/>'
    . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
    . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
    . '</Types>';
$relsRaiz = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
    . '</Relationships>';
$relsDoc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rIdEstilos" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
foreach ($relaciones as $rId => $archivo) {
    $relsDoc .= '<Relationship Id="' . $rId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $archivo . '"/>';
}
$relsDoc .= '</Relationships>';
// Estilo base: Times New Roman 10, sin espacio entre párrafos
$estilos = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
    . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:cs="Times New Roman" w:eastAsia="Times New Roman"/>'
    . '<w:sz w:val="20"/><w:szCs w:val="20"/><w:lang w:val="es-BO"/></w:rPr></w:rPrDefault>'
    . '<w:pPrDefault><w:pPr><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
    . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
    . '</w:styles>';

$archivos = [
    '[Content_Types].xml' => $tipos,
    '_rels/.rels' => $relsRaiz,
    'word/document.xml' => $documento,
    'word/styles.xml' => $estilos,
    'word/_rels/document.xml.rels' => $relsDoc,
];
foreach ($medios as $archivo => $bytes) {
    $archivos['word/media/' . $archivo] = $bytes;
}

/** ZIP sin compresión (método 0): basta para un .docx y no necesita la extensión zip */
function pbZip(array $archivos) {
    $datos = '';
    $central = '';
    $hora = getdate();
    $dosHora = ($hora['hours'] << 11) | ($hora['minutes'] << 5) | intdiv($hora['seconds'], 2);
    $dosFecha = (($hora['year'] - 1980) << 9) | ($hora['mon'] << 5) | $hora['mday'];
    foreach ($archivos as $nombre => $contenido) {
        $crc = crc32($contenido);
        $largo = strlen($contenido);
        $desplazamiento = strlen($datos);
        $comun = pack('vvvvVVVvv', 0x0800, 0, $dosHora, $dosFecha, $crc, $largo, $largo, strlen($nombre), 0);
        $datos .= pack('Vv', 0x04034b50, 20) . $comun . $nombre . $contenido;
        $central .= pack('Vvv', 0x02014b50, 20, 20) . $comun . pack('vvvVV', 0, 0, 0, 0, $desplazamiento) . $nombre;
    }
    return $datos . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($archivos), count($archivos), strlen($central), strlen($datos), 0);
}

$zip = pbZip($archivos);
$nombreArchivo = 'Planilla_en_blanco_' . trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', $moduloCodigo !== '' ? $moduloCodigo : 'modulo'), '_') . '.docx';

ob_end_clean();
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Content-Length: ' . strlen($zip));
header('Cache-Control: private, no-cache');
echo $zip;
exit;
