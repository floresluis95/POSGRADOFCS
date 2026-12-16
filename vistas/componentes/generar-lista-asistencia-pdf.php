<?php
/**
 * Generar Lista de Asistencia en PDF usando TCPDF
 */

// El servidor tiene otra zona horaria configurada en php.ini; sin esto, las
// fechas impresas en el PDF no corresponden a la hora de Bolivia.
date_default_timezone_set('America/La_Paz');

// Habilitar reporte de errores para debug
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Iniciar búfer de salida
ob_start();

// Iniciar sesión
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validar sesión
if (!isset($_SESSION['Validar']) || !$_SESSION['Validar']) {
    ob_end_clean();
    die('Acceso denegado. Sesión no válida.');
}
// Listas de asistencia/calificaciones: solo Administración, Secretaría y Docentes
if (!in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC', 'AUX', 'DOC'], true)) {
    ob_end_clean();
    die('Acceso denegado.');
}

// Tamaño de hoja: carta u oficio (horizontal). En oficio la hoja es más ancha y
// entran más fechas. Si no se eligió, se muestra un cuadro para elegirlo; así
// sirve igual desde todos los botones que abren esta lista.
$papel = $_GET['papel'] ?? '';
if (!in_array($papel, ['carta', 'oficio'], true)) {
    ob_end_clean();
    $consulta = $_GET;
    unset($consulta['papel']);
    $base = 'generar-lista-asistencia-pdf.php?' . http_build_query($consulta) . '&papel=';
    $urlCarta = htmlspecialchars($base . 'carta', ENT_QUOTES, 'UTF-8');
    $urlOficio = htmlspecialchars($base . 'oficio', ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lista de asistencia</title>
<style>
  body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
         background: #f4f6f9; font-family: "Times New Roman", Times, serif; color: #1f2d3d; }
  .caja { background: #fff; border: 1px solid #d6dbe1; border-radius: 6px; padding: 26px 30px; width: 340px;
          box-shadow: 0 2px 10px rgba(0,0,0,.06); text-align: center; }
  h1 { font-size: 18px; margin: 0 0 4px; letter-spacing: .5px; }
  p { margin: 0 0 18px; color: #555; font-size: 14px; }
  .opciones { display: flex; gap: 12px; }
  a { flex: 1; display: block; padding: 12px 8px; border: 1px solid #0f6674; border-radius: 4px; color: #0f6674;
      text-decoration: none; font-size: 15px; }
  a small { display: block; color: #6c757d; font-size: 12px; margin-top: 3px; }
  a:hover, a:focus { background: #0f6674; color: #fff; outline: none; }
  a:hover small, a:focus small { color: #e6f2f3; }
</style>
</head>
<body>
  <div class="caja">
    <h1>LISTA DE ASISTENCIA</h1>
    <p>Elija el tamaño de hoja</p>
    <div class="opciones">
      <a href="{$urlCarta}" data-papel="carta">Carta<small>6 fechas</small></a>
      <a href="{$urlOficio}" data-papel="oficio">Oficio<small>8 fechas</small></a>
    </div>
  </div>
<script>
  // Recuerda la última hoja elegida y la deja marcada
  var ultima = localStorage.getItem('listaAsistenciaPapel') || 'carta';
  var enlaces = document.querySelectorAll('a[data-papel]');
  enlaces.forEach(function (a) {
    if (a.getAttribute('data-papel') === ultima) a.focus();
    a.addEventListener('click', function () { localStorage.setItem('listaAsistenciaPapel', a.getAttribute('data-papel')); });
  });
</script>
</body>
</html>
HTML;
    exit;
}

// Incluir archivos necesarios
try {
    require_once __DIR__ . '/../../vendor/tecnickcom/tcpdf/tcpdf.php';
    require_once file_exists(__DIR__ . '/../../modelos/conexion.modelo.php') ? __DIR__ . '/../../modelos/conexion.modelo.php' : __DIR__ . '/../../core/conexion.modelo.php';
    require_once __DIR__ . '/../../modelos/matricula.modelo.php'; // quién cursa el módulo (abandonos)
    require_once __DIR__ . '/../../modelos/institucion.modelo.php'; // datos y logos de la institución (encabezado)
    require_once __DIR__ . '/../../modelos/autoridad.modelo.php'; // nombre del coordinador (firma)
} catch (Exception $e) {
    ob_end_clean();
    die('Error al cargar librerías: ' . $e->getMessage());
}

// Recibir parámetros
$moduloID = $_GET['moduloID'] ?? '';
$programaID = $_GET['programaID'] ?? '';
$moduloNombre = $_GET['moduloNombre'] ?? '';
$moduloCodigo = $_GET['moduloCodigo'] ?? '';
$programaNombre = $_GET['programaNombre'] ?? '';
$grado = $_GET['grado'] ?? '';
$docenteNombre = $_GET['docenteNombre'] ?? '';

// Validar parámetros
if (empty($moduloID) || empty($programaID)) {
    ob_end_clean();
    die('Parámetros inválidos. ModuloID: ' . $moduloID . ', ProgramaID: ' . $programaID);
}

// Obtener lista de estudiantes inscritos en el módulo
try {
    $conexion = Conexion::Conectar();

    if (!$conexion) {
        throw new Exception('No se pudo conectar a la base de datos');
    }

    $sql = "SELECT
                e.EstudianteID,
                e.Nombre,
                e.Apaterno,
                e.Amaterno
            FROM estudiante e
            INNER JOIN estudianteprograma ep ON e.EstudianteID = ep.EstudianteID
            WHERE ep.ProgramaID = :programaID
            AND " . MatriculaModelos::SqlCursaModulo('ep', ':moduloID') . "
            ORDER BY e.Apaterno, e.Amaterno, e.Nombre";

    $stmt = $conexion->prepare($sql);
    $stmt->bindParam(':programaID', $programaID, PDO::PARAM_INT);
    $stmt->bindParam(':moduloID', $moduloID, PDO::PARAM_INT);
    $stmt->execute();
    $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($estudiantes)) {
        ob_end_clean();
        die('No se encontraron estudiantes inscritos en este programa. ProgramaID: ' . $programaID);
    }

} catch (Exception $e) {
    ob_end_clean();
    die('Error al consultar estudiantes: ' . $e->getMessage() . ' - Línea: ' . $e->getLine());
}

// Datos del módulo desde la base (los de la dirección solo si falta alguno): así el
// nombre, el código, las fechas y el docente son siempre los guardados.
try {
    $stmt = $conexion->prepare("
        SELECT m.nombremodulo, m.codigomodulo, m.FechaInicio, m.FechaFinal,
               p.NombrePrograma, p.GradoAcademico,
               -- Menciones adelante (Esp. Lic. NOMBRE APELLIDOS), igual que en la planilla de calificaciones
               TRIM(CONCAT_WS(' ', NULLIF(TRIM(d.Menciones), ''), d.Nombre, d.Apaterno, d.Amaterno)) AS NombreDocente
        FROM modulos m
        LEFT JOIN programa p ON p.ProgramaID = m.ProgramaId
        LEFT JOIN docente d ON d.DocenteID = m.DocenteID
        WHERE m.Idmodulo = :moduloID AND m.ProgramaId = :programaID
    ");
    $stmt->execute([':moduloID' => (int) $moduloID, ':programaID' => (int) $programaID]);
    $mod = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $mod = [];
}
$moduloNombre = !empty($mod['nombremodulo']) ? $mod['nombremodulo'] : $moduloNombre;
$moduloCodigo = !empty($mod['codigomodulo']) ? $mod['codigomodulo'] : $moduloCodigo;
$programaNombre = !empty($mod['NombrePrograma']) ? $mod['NombrePrograma'] : $programaNombre;
$grado = !empty($mod['GradoAcademico']) ? $mod['GradoAcademico'] : $grado;
$docenteNombre = !empty($mod['NombreDocente']) ? $mod['NombreDocente'] : $docenteNombre;
$fechaInicio = $mod['FechaInicio'] ?? null;
$fechaFin = $mod['FechaFinal'] ?? null;

// Los nombres se guardan con htmlspecialchars; se decodifican para no imprimir "&quot;"
$programaNombre = html_entity_decode($programaNombre, ENT_QUOTES, 'UTF-8');
$moduloNombre = html_entity_decode($moduloNombre, ENT_QUOTES, 'UTF-8');
$docenteNombre = html_entity_decode($docenteNombre, ENT_QUOTES, 'UTF-8');

// ================================================================
// DISEÑO (2026-12-05): formal (negro y gris claro, letra helvetica en datos y
// tabla), encabezado compacto, datos del programa sin recuadro y la tabla con
// FECHA + turnos MAÑANA / TARDE. Todo cabe en UNA hoja con las firmas: si hay
// muchos estudiantes se achican la altura de fila y la letra (hasta un mínimo;
// solo por debajo de él pasa a otra hoja).
// ================================================================
const AS_ETIQUETA = [232, 232, 232]; // fondo gris de cabeceras
const AS_GRIS = [70, 70, 70];

function asFechaCorta($ymd) {
    $ts = $ymd ? strtotime($ymd) : false;
    return $ts ? date('d/m/Y', $ts) : '____/____/______';
}

try {
    // Oficio: 21,59 x 33,02 cm (8,5 x 13")
    $pdf = new TCPDF('L', 'mm', $papel === 'oficio' ? [215.9, 330.2] : 'LETTER', true, 'UTF-8', false);
} catch (Exception $e) {
    ob_end_clean();
    die('Error al crear instancia de TCPDF: ' . $e->getMessage());
}

$pdf->SetCreator('Sistema de Gestión Académica - ' . InstitucionModelo::NombreSistema());
$pdf->SetAuthor(InstitucionModelo::Universidad());
$pdf->SetTitle('Lista de Asistencia - ' . $moduloCodigo);
$pdf->SetSubject('Lista de Asistencia');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$margen = 12;
$pdf->SetMargins($margen, 8, $margen);
$pdf->SetAutoPageBreak(false); // los saltos se controlan a mano
$pdf->setCellPaddings(1, 0, 1, 0);

$anchoUtil = $pdf->getPageWidth() - 2 * $margen;
$xDer = $margen + $anchoUtil;
// Fechas (clases) por hoja según el ancho: casillas MAÑANA/TARDE de al menos 15 mm
// (N° 9 mm + nombre 50 mm). Carta: 6 fechas (12 columnas); oficio: 8 (16 columnas).
define('AS_FECHAS', max(4, (int) floor(($anchoUtil - 9 - 50) / 30)));
// El encabezado empieza más abajo para dejar libre el borde superior y poder
// perforar la hoja sin perforar los logos ni el nombre de la institución.
$yInicio = 22;

// ---------- Encabezado institucional compacto (en cada hoja) ----------
$encabezado = function () use ($pdf, $margen, $anchoUtil, $xDer, $yInicio) {
    $logo = 15;
    $logoIzq = InstitucionModelo::LogoPdf('LOGO_IZQUIERDO');
    $logoDer = InstitucionModelo::LogoPdf('LOGO_DERECHO');
    if ($logoIzq) {
        $pdf->Image($logoIzq, $margen, $yInicio, $logo, $logo, '', '', '', true, 300, '', false, false, 0, 'CM');
    }
    if ($logoDer) {
        $pdf->Image($logoDer, $xDer - $logo, $yInicio, $logo, $logo, '', '', '', true, 300, '', false, false, 0, 'CM');
    }
    $anchoCentro = $anchoUtil - 2 * ($logo + 2);
    $pdf->SetXY($margen + $logo + 2, $yInicio);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('times', 'B', 12);
    $pdf->Cell($anchoCentro, 5, InstitucionModelo::Universidad(), 0, 2, 'C');
    $pdf->SetFont('times', 'B', 9.5);
    $pdf->Cell($anchoCentro, 4, InstitucionModelo::Facultad() . ' - ' . InstitucionModelo::Unidad(), 0, 2, 'C', false, '', 1);
    $pdf->SetFont('times', '', 6.5);
    $pdf->SetTextColorArray(AS_GRIS);
    $pdf->Cell($anchoCentro, 3, InstitucionModelo::DireccionCompleta(' - ', false) . ' - ' . InstitucionModelo::Ciudad(), 0, 2, 'C', false, '', 1);
    $pdf->SetTextColor(0, 0, 0);

    $y = max($pdf->GetY(), $yInicio + 15) + 1;
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetLineWidth(0.4);
    $pdf->Line($margen, $y, $xDer, $y);
    $pdf->SetLineWidth(0.15);
    $pdf->Line($margen, $y + 0.7, $xDer, $y + 0.7);
    $pdf->SetXY($margen, $y + 2.5);
};

$pdf->AddPage();
$encabezado();

// ---------- Datos del programa (sin recuadro): PROGRAMA y MÓDULO en negrita ----------
// Cada línea: "ETIQUETA: valor" a la izquierda y "ETIQUETA: valor" a la derecha
$anchoDer = 75;
// Un valor largo (ej. el nombre del módulo) baja a otra línea dentro de su columna:
// nunca se monta sobre GRADO / FECHA / INSCRITOS de la derecha.
$filaDato = function ($etiqueta, $valor, $negrita, $etiqueta2, $valor2) use ($pdf, $margen, $anchoUtil, $anchoDer) {
    $linea = 4.2;
    $separacion = 4; // aire entre la columna izquierda y la derecha
    $y = $pdf->GetY();
    $pdf->SetFont('times', 'B', 8.5);
    $wEt = $pdf->GetStringWidth($etiqueta) + 2.5;
    $wEt2 = $pdf->GetStringWidth($etiqueta2) + 2.5;
    $wVal = $anchoUtil - $anchoDer - $wEt - $separacion;
    $wVal2 = $anchoDer - $wEt2;

    // Alto de la fila según el texto que ocupe más líneas
    $pdf->SetFont('times', $negrita ? 'B' : '', 8.5);
    $lineas = $pdf->getNumLines($valor, $wVal);
    $pdf->SetFont('times', '', 8.5);
    $lineas = max($lineas, $pdf->getNumLines($valor2, $wVal2));
    $alto = $linea * max(1, $lineas);

    $pdf->SetFont('times', 'B', 8.5);
    $pdf->MultiCell($wEt, $linea, $etiqueta, 0, 'L', false, 0, $margen, $y);
    $pdf->SetFont('times', $negrita ? 'B' : '', 8.5);
    $pdf->MultiCell($wVal, $linea, $valor, 0, 'L', false, 0, $margen + $wEt, $y);
    $xDerCol = $margen + $anchoUtil - $anchoDer;
    $pdf->SetFont('times', 'B', 8.5);
    $pdf->MultiCell($wEt2, $linea, $etiqueta2, 0, 'L', false, 0, $xDerCol, $y);
    $pdf->SetFont('times', '', 8.5);
    $pdf->MultiCell($wVal2, $linea, $valor2, 0, 'L', false, 0, $xDerCol + $wEt2, $y);
    $pdf->SetXY($margen, $y + $alto);
};

$filaDato('PROGRAMA:', $programaNombre, true, 'GRADO:', $grado !== '' ? $grado : '—');
$filaDato('MÓDULO:', trim(($moduloCodigo !== '' ? $moduloCodigo . ' – ' : '') . $moduloNombre), true,
          'FECHA:', asFechaCorta($fechaInicio) . ' al ' . asFechaCorta($fechaFin));
$filaDato('DOCENTE:', $docenteNombre !== '' ? $docenteNombre : '—', false, 'INSCRITOS:', (string) count($estudiantes));

// ---------- Título ----------
$pdf->Ln(1);
$pdf->SetFont('times', 'B', 10);
$pdf->Cell($anchoUtil, 5, 'LISTA DE ASISTENCIA', 0, 1, 'C');
$pdf->Ln(1);

// ---------- Tabla: N° | NOMBRE COMPLETO | (fecha ___/___/___: MAÑANA | TARDE) x 4 ----------
$wNro = 9;
$wNombre = 50; // angosto: un nombre largo pasa a dos líneas
$wTurno = round(($anchoUtil - $wNro - $wNombre) / (AS_FECHAS * 2), 2);
$wNombre += $anchoUtil - ($wNro + $wNombre + $wTurno * AS_FECHAS * 2); // ajuste de redondeo
$altoFecha = 7.5;   // fila de las barras de la fecha: alta para escribirla a mano
$altoTurno = 4.5;   // fila MAÑANA | TARDE
$altoCabecera = $altoFecha + $altoTurno;

$cabeceraTabla = function () use ($pdf, $wNro, $wNombre, $wTurno, $altoCabecera, $altoFecha, $altoTurno) {
    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFillColorArray(AS_ETIQUETA);
    $pdf->SetLineWidth(0.2);
    $x = $pdf->GetX();
    $y = $pdf->GetY();
    $pdf->SetFont('times', 'B', 8);
    $pdf->MultiCell($wNro, $altoCabecera, 'N°', 1, 'C', true, 0, $x, $y, true, 0, false, true, $altoCabecera, 'M');
    $pdf->MultiCell($wNombre, $altoCabecera, 'NOMBRE COMPLETO', 1, 'C', true, 0, '', '', true, 0, false, true, $altoCabecera, 'M');
    $xFechas = $pdf->GetX();
    $pdf->SetFont('times', '', 8); // las barras de la fecha, en letra normal
    for ($i = 1; $i <= AS_FECHAS; $i++) {
        $pdf->Cell($wTurno * 2, $altoFecha, '_____ / _____ / _________', 1, 0, 'C', true, '', 1); // solo las barras: el docente escribe la fecha
    }
    $pdf->SetXY($xFechas, $y + $altoFecha);
    $pdf->SetFont('times', '', 7.5);
    for ($i = 1; $i <= AS_FECHAS; $i++) {
        $pdf->Cell($wTurno, $altoTurno, 'MAÑANA', 1, 0, 'C', true);
        $pdf->Cell($wTurno, $altoTurno, 'TARDE', 1, 0, 'C', true);
    }
    $pdf->SetXY($x, $y + $altoCabecera);
};

// Altura de fila: entre 6 y 9 mm para que entre una firma (se achica dentro de ese
// rango si hay muchos estudiantes; si aun así no entran, sigue en otra hoja)
$alturaPie = 19;                                   // indicación + firmas
$limiteHoja = $pdf->getPageHeight() - 6;
$espacioFilas = $limiteHoja - $alturaPie - $pdf->GetY() - $altoCabecera;
$total = max(1, count($estudiantes));
$altoFila = min(9, max(6, floor($espacioFilas / $total * 10) / 10));
$letraFila = max(5.5, min(8.5, round($altoFila * 1.45, 1)));

$cabeceraTabla();
foreach (array_values($estudiantes) as $indice => $estudiante) {
    // Solo con muchísimos estudiantes (altura mínima) se pasa a otra hoja
    if ($pdf->GetY() + $altoFila > $limiteHoja) {
        $pdf->AddPage();
        $encabezado();
        $cabeceraTabla(); // la cabecera se repite en cada hoja
    }
    // Apellido paterno, materno y nombre (igual que en las demás listas)
    $nombreCompleto = trim(preg_replace('/\s+/', ' ',
        ($estudiante['Apaterno'] ?? '') . ' ' . ($estudiante['Amaterno'] ?? '') . ' ' . ($estudiante['Nombre'] ?? '')));

    $pdf->SetFont('times', '', $letraFila);
    $pdf->Cell($wNro, $altoFila, $indice + 1, 1, 0, 'C');
    // Nombre en Times New Roman 10, hasta dos líneas, centrado en alto; si la fila es
    // baja y no entra, la letra se achica sola (fitcell)
    $pdf->SetFont('times', '', 10);
    $pdf->MultiCell($wNombre, $altoFila, $nombreCompleto, 1, 'L', false, 0, '', '', true, 0, false, true, $altoFila, 'M', true);
    for ($i = 1; $i <= AS_FECHAS * 2; $i++) {
        $pdf->Cell($wTurno, $altoFila, '', 1, $i === AS_FECHAS * 2 ? 1 : 0, 'C');
    }
}

// ---------- Pie: indicación + firmas (misma hoja que la tabla) ----------
if ($pdf->GetY() + $alturaPie > $limiteHoja) {
    $pdf->AddPage();
    $encabezado();
}
$pdf->Ln(1);
$pdf->SetFont('times', '', 7);
$pdf->SetTextColorArray(AS_GRIS);
$pdf->Cell($anchoUtil, 3.5, 'El estudiante firma en la casilla del turno (mañana o tarde) al que asistió en cada fecha.', 0, 1, 'L');
$pdf->SetTextColor(0, 0, 0);

$yFirma = $pdf->GetY() + 9;
$anchoFirma = 70;
$x1 = $margen + $anchoUtil * 0.25 - $anchoFirma / 2;
$x2 = $margen + $anchoUtil * 0.75 - $anchoFirma / 2;
$pdf->SetLineStyle(['width' => 0.2, 'dash' => '1,1', 'color' => [0, 0, 0]]);
$pdf->Line($x1, $yFirma, $x1 + $anchoFirma, $yFirma);
$pdf->Line($x2, $yFirma, $x2 + $anchoFirma, $yFirma);
$pdf->SetLineStyle(['width' => 0.2, 'dash' => 0, 'color' => [0, 0, 0]]);

$pdf->SetFont('times', '', 8);
$pdf->SetXY($x1, $yFirma + 0.8);
$pdf->Cell($anchoFirma, 3.5, $docenteNombre !== '' ? $docenteNombre : ' ', 0, 2, 'C', false, '', 1);
$pdf->SetFont('times', 'B', 8);
$pdf->Cell($anchoFirma, 3.5, 'DOCENTE', 0, 0, 'C');
// Segundo firmante: el coordinador, igual que en la planilla de calificaciones
// (nombre de Autoridades y cargo de Configuración; nunca escrito a mano)
$coordinadorNombre = AutoridadModelo::NombreParaDocumento(AutoridadModelo::ListarModelo(), 'COORDINADOR');
$pdf->SetFont('times', '', 8);
$pdf->SetXY($x2, $yFirma + 0.8);
$pdf->Cell($anchoFirma, 3.5, $coordinadorNombre, 0, 2, 'C', false, '', 1);
$pdf->SetFont('times', 'B', 8);
$pdf->Cell($anchoFirma, 3.5, InstitucionModelo::CargoFirma(), 0, 0, 'C', false, '', 1);

// ---------- Salida ----------
try {
    ob_end_clean();
    $nombreArchivo = 'Lista_Asistencia_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $moduloCodigo) . '_' . date('YmdHis') . '.pdf';
    $pdf->Output($nombreArchivo, 'I'); // I = se muestra en el navegador
} catch (Exception $e) {
    ob_end_clean();
    die('Error al generar PDF: ' . $e->getMessage());
}
exit;
