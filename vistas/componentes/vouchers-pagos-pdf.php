<?php
/**
 * Vouchers de pago de una inscripción en un PDF (Historial de pagos, 2026-12-17):
 * todas las fotos (matrícula, cuotas, clínicas, certificados), cada una en su recuadro
 * con lo que paga, N° de voucher, fecha y monto. Hoja carta, a lo sumo 2 hojas: la
 * cuadrícula se elige para que las fotos salgan lo más grandes posible. Las fotos van en
 * alta resolución (solo se giran si el celular las guardó de lado y se limitan a 2400 px).
 * Se abre desde Historial de pagos: ?idInscripcion=
 */
date_default_timezone_set('America/La_Paz');
ini_set('display_errors', 0);
ini_set('memory_limit', '768M');
set_time_limit(120);
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Solo el personal (los que ven Historial de pagos)
if (empty($_SESSION['Validar']) || !in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC', 'AUX'], true)) {
    ob_end_clean();
    http_response_code(403);
    die('Acceso denegado');
}

require_once __DIR__ . '/../../vendor/tecnickcom/tcpdf/tcpdf.php';
require_once __DIR__ . '/../../modelos/historialpagos.modelo.php';
require_once __DIR__ . '/../../modelos/institucion.modelo.php';

$resultado = HistorialPagosModelos::VouchersDeInscripcionModelo((int)($_GET['idInscripcion'] ?? 0));
if (!$resultado) {
    ob_end_clean();
    http_response_code(404);
    die('No se encontró la inscripción');
}
$d = $resultado['datos'];
$estudiante = mb_strtoupper(trim($d['Apaterno'] . ' ' . $d['Amaterno'] . ' ' . $d['Nombre']), 'UTF-8');
$ci = $d['Ci'] . (!empty($d['Complemento']) ? '-' . $d['Complemento'] : '');
$programa = trim($d['NombrePrograma'] . (!empty($d['Version']) ? ' · ' . $d['Version'] : ''));

/**
 * Foto lista para el PDF: JPEG derecho (orientación EXIF aplicada), lado mayor ≤ 2400 px.
 * @return array ['jpg' => bytes, 'w' => px, 'h' => px] | ['pdf' => true] | null
 */
function PrepararFotoVoucher($bin)
{
    if ($bin === null || $bin === '') return null;
    if (strncmp($bin, '%PDF', 4) === 0) return ['pdf' => true];
    $img = @imagecreatefromstring($bin);
    if (!$img) return null;

    // Las fotos del celular vienen "de lado" con la orientación en el EXIF
    if (function_exists('exif_read_data') && strncmp($bin, "\xFF\xD8", 2) === 0) {
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bin));
        $giro = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($giro) {
            $girada = imagerotate($img, $giro, 0);
            if ($girada) { imagedestroy($img); $img = $girada; }
        }
    }

    $w = imagesx($img);
    $h = imagesy($img);
    $max = 2400;
    if (max($w, $h) > $max) {
        $f = $max / max($w, $h);
        $nw = (int)round($w * $f);
        $nh = (int)round($h * $f);
        $chica = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($chica, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        $img = $chica;
        $w = $nw;
        $h = $nh;
    }
    // Fondo blanco (PNG con transparencia) y JPEG de alta calidad
    $lienzo = imagecreatetruecolor($w, $h);
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
    imagecopy($lienzo, $img, 0, 0, 0, 0, $w, $h);
    imagedestroy($img);
    ob_start();
    imagejpeg($lienzo, null, 92);
    $jpg = ob_get_clean();
    imagedestroy($lienzo);
    return ['jpg' => $jpg, 'w' => $w, 'h' => $h];
}

$vouchers = [];
foreach ($resultado['vouchers'] as $v) {
    $v['img'] = PrepararFotoVoucher($v['Foto']);
    unset($v['Foto']);
    if ($v['img'] !== null) $vouchers[] = $v;
}
unset($resultado);

class VouchersPDF extends TCPDF
{
    public $estudiante = '';
    public $ci = '';
    public $programa = '';

    // Encabezado compacto en cada hoja: institución, título y a quién pertenece
    public function Header()
    {
        $ancho = $this->getPageWidth();
        $logo = 11;
        $izq = InstitucionModelo::LogoPdf('LOGO_IZQUIERDO');
        $der = InstitucionModelo::LogoPdf('LOGO_DERECHO');
        if ($izq) $this->Image($izq, 8, 6, $logo, $logo, '', '', '', false, 300, '', false, false, 0, 'CM');
        if ($der) $this->Image($der, $ancho - 8 - $logo, 6, $logo, $logo, '', '', '', false, 300, '', false, false, 0, 'CM');
        $this->SetTextColor(0);
        $this->SetXY(22, 6);
        $this->SetFont('helvetica', 'B', 10.5);
        $this->Cell($ancho - 44, 4.5, 'VOUCHERS DE PAGO', 0, 1, 'C');
        $this->SetX(22);
        $this->SetFont('helvetica', '', 7);
        $this->Cell($ancho - 44, 3.2, trim(InstitucionModelo::Universidad() . ' · ' . InstitucionModelo::Unidad(), ' ·'), 0, 1, 'C');
        $this->SetX(22);
        $this->SetFont('helvetica', 'B', 8);
        $this->Cell($ancho - 44, 3.8, $this->estudiante . '   ·   C.I. ' . $this->ci, 0, 1, 'C');
        $this->SetX(22);
        $this->SetFont('helvetica', '', 7.5);
        $this->Cell($ancho - 44, 3.4, $this->programa, 0, 1, 'C', false, '', 1);
        $this->SetDrawColor(30, 60, 114);
        $this->SetLineWidth(0.4);
        $this->Line(8, 22, $ancho - 8, 22);
    }

    public function Footer()
    {
        $this->SetY(-7);
        $this->SetFont('helvetica', '', 6.5);
        $this->SetTextColor(110);
        $this->Cell(0, 3, 'Generado el ' . date('d/m/Y H:i') . '   ·   Hoja ' . $this->getAliasNumPage() . ' de ' . $this->getAliasNbPages(), 0, 0, 'R');
    }
}

$pdf = new VouchersPDF('P', 'mm', 'LETTER', true, 'UTF-8', false);
$pdf->estudiante = $estudiante;
$pdf->ci = $ci;
$pdf->programa = $programa;
$pdf->SetCreator('Sistema Posgrado FCS');
$pdf->SetTitle('Vouchers de pago - ' . $estudiante);
$pdf->SetMargins(8, 24, 8);
$pdf->SetAutoPageBreak(false);
$pdf->setJPEGQuality(100); // las fotos ya van comprimidas: no volver a comprimir

$margen = 8;
$arriba = 24;
$abajo = 8;
$anchoUtil = $pdf->getPageWidth() - 2 * $margen;
$altoUtil = $pdf->getPageHeight() - $arriba - $abajo;
$separacion = 3;
$altoEtiqueta = 8.4; // dos renglones sobre cada foto

if (!$vouchers) {
    $pdf->AddPage();
    $pdf->SetFont('helvetica', '', 11);
    $pdf->SetXY($margen, 40);
    $pdf->Cell($anchoUtil, 8, 'Este estudiante no tiene fotos de voucher registradas en este programa.', 0, 1, 'C');
    ob_end_clean();
    $pdf->Output('vouchers.pdf', 'I');
    exit;
}

/**
 * Columnas que dejan las fotos más grandes para $n fotos de proporción media $prop (alto/ancho).
 */
function MejorCuadricula($n, $prop, $anchoUtil, $altoUtil, $separacion, $altoEtiqueta)
{
    $mejor = null;
    for ($cols = 1; $cols <= $n; $cols++) {
        $filas = (int)ceil($n / $cols);
        $celdaW = ($anchoUtil - $separacion * ($cols - 1)) / $cols;
        $celdaH = ($altoUtil - $separacion * ($filas - 1)) / $filas;
        $fotoH = $celdaH - $altoEtiqueta - 1.5;
        if ($fotoH < 15) continue;
        $anchoFoto = min($celdaW - 2, ($fotoH - 2) / $prop);
        if ($mejor === null || $anchoFoto > $mejor['anchoFoto'] + 0.01) {
            $mejor = ['cols' => $cols, 'filas' => $filas, 'celdaW' => $celdaW, 'celdaH' => $celdaH, 'anchoFoto' => $anchoFoto];
        }
    }
    return $mejor;
}

// Hasta 6 fotos en una hoja; más, repartidas en dos hojas
$total = count($vouchers);
$paginas = $total <= 6 ? [$vouchers] : array_chunk($vouchers, (int)ceil($total / 2));

$fmtFecha = function ($f) {
    return $f ? date('d/m/Y', strtotime($f)) : '-';
};

foreach ($paginas as $grupo) {
    $pdf->AddPage();
    $props = [];
    foreach ($grupo as $v) {
        $props[] = isset($v['img']['pdf']) ? 1.3 : $v['img']['h'] / max(1, $v['img']['w']);
    }
    $prop = array_sum($props) / count($props);
    $g = MejorCuadricula(count($grupo), $prop, $anchoUtil, $altoUtil, $separacion, $altoEtiqueta);
    // Si sobra alto, las filas se juntan arriba (no se estiran las celdas)
    $altoFila = min($g['celdaH'], $altoEtiqueta + 1.5 + $g['anchoFoto'] * $prop + 3);

    foreach ($grupo as $i => $v) {
        $col = $i % $g['cols'];
        $fila = intdiv($i, $g['cols']);
        $x = $margen + $col * ($g['celdaW'] + $separacion);
        $y = $arriba + $fila * ($altoFila + $separacion);
        $w = $g['celdaW'];
        $h = $altoFila;

        // Recuadro y franja con lo que paga
        $pdf->SetDrawColor(150, 160, 175);
        $pdf->SetLineWidth(0.25);
        $pdf->Rect($x, $y, $w, $h);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->Rect($x, $y, $w, 4.4, 'F');
        $pdf->SetTextColor(255);
        $pdf->SetFont('helvetica', 'B', 8);
        $estado = ($v['Estado'] ?? 'PAGADO') !== 'PAGADO' ? ' (' . $v['Estado'] . ')' : '';
        $pdf->SetXY($x + 1, $y + 0.3);
        $pdf->Cell($w - 2, 3.8, $v['Titulo'] . $estado, 0, 0, 'L', false, '', 1);
        $pdf->SetXY($x + 1, $y + 0.3);
        $pdf->Cell($w - 2, 3.8, 'Bs ' . number_format((float)$v['Monto'], 2, ',', '.'), 0, 0, 'R');
        $pdf->SetTextColor(20);
        $pdf->SetFont('helvetica', '', 7.2);
        $pdf->SetXY($x + 1, $y + 4.6);
        $pdf->Cell($w - 2, 3.6, 'Voucher N° ' . ($v['NumeroVoucher'] ?: '-') . '   ·   Pagado el ' . $fmtFecha($v['FechaPago']), 0, 0, 'L', false, '', 1);

        // Foto centrada en el espacio que queda, sin deformarla
        $areaX = $x + 1;
        $areaY = $y + $altoEtiqueta + 0.5;
        $areaW = $w - 2;
        $areaH = $h - $altoEtiqueta - 1.5;
        if (isset($v['img']['pdf'])) {
            $pdf->SetFillColor(243, 244, 246);
            $pdf->Rect($areaX, $areaY, $areaW, $areaH, 'F');
            $pdf->SetFont('helvetica', 'I', 8);
            $pdf->SetTextColor(90);
            $pdf->SetXY($areaX, $areaY + $areaH / 2 - 4);
            $pdf->MultiCell($areaW, 4, "El voucher se subió en PDF.\nVéalo en Historial de pagos.", 0, 'C');
            continue;
        }
        $propFoto = $v['img']['h'] / max(1, $v['img']['w']);
        $fw = $areaW;
        $fh = $fw * $propFoto;
        if ($fh > $areaH) {
            $fh = $areaH;
            $fw = $fh / $propFoto;
        }
        $pdf->Image('@' . $v['img']['jpg'], $areaX + ($areaW - $fw) / 2, $areaY + ($areaH - $fh) / 2, $fw, $fh,
            'JPG', '', '', false, 300, '', false, false, 0);
    }
}

ob_end_clean();
$archivo = 'vouchers-' . preg_replace('/[^A-Za-z0-9]+/', '-', $d['Apaterno'] . '-' . $d['Nombre']) . '.pdf';
$pdf->Output($archivo, 'I');
