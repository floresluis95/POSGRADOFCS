<?php
/**
 * Plan de pagos que se entrega al estudiante (página Plan de pagos, solo ADM y SEC).
 * Mismo diseño que el Recibo de pago del historial (recibo-pago-modulos.php): hoja carta,
 * negro y grises, pocas líneas y ajuste automático a una sola hoja.
 * Datos: condiciones del pre-registro (pagoprograma), todos los módulos del programa y
 * la fecha límite de cada cuota (según el calendario del programa).
 * ?idinscripcion=ID → la hoja de un estudiante; ?programa=ID → la de todos los estudiantes
 * del programa con plan de pago, una por página.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['Validar']) || $_SESSION['Validar'] !== true || !in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC'], true)) die('Acceso denegado');

$idinscripcion = isset($_GET['idinscripcion']) ? intval($_GET['idinscripcion']) : 0;
$programaID = isset($_GET['programa']) ? intval($_GET['programa']) : 0;
if ($idinscripcion === 0 && $programaID === 0) die('ID de inscripción inválido');

require_once __DIR__ . '/../../modelos/planpagos.modelo.php';
require_once __DIR__ . '/../../modelos/institucion.modelo.php'; // datos y logos de la institución (encabezado)
require_once __DIR__ . '/../../modelos/personalcargo.modelo.php'; // nombre y cargo de quien imprime
require_once __DIR__ . '/../../modelos/autoridad.modelo.php';   // firma del Coordinador

date_default_timezone_set("America/La_Paz");
$fechaGeneracion = date('d/m/Y H:i:s');

// Sin plan que mostrar: una página simple con el motivo y, si se puede, el enlace para resolverlo
$avisoSinPlan = function ($mensaje, $enlace = null, $textoEnlace = '') {
    $h = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Plan de pagos</title>'
        . '<style>body{font-family:Arial,sans-serif;background:#e9ecef;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center}'
        . '.caja{background:#fff;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.12);padding:28px 32px;max-width:520px;text-align:center;color:#1f2937}'
        . 'h1{font-size:18px;margin:0 0 10px;color:#1e3c72}p{font-size:14px;line-height:1.5;margin:0 0 18px}'
        . 'a{display:inline-block;background:#1e3c72;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-size:14px}a:hover{background:#0f6674}</style></head>'
        . '<body><div class="caja"><h1>Plan de pagos</h1><p>' . $h($mensaje) . '</p>'
        . ($enlace ? '<a href="' . $h($enlace) . '">' . $h($textoEnlace) . '</a>' : '') . '</div></body></html>';
    exit;
};
$sinCalendario = 'El programa todavía no tiene calendario de pagos. Defínalo en la página Plan de pagos (pestaña "Por programa") y vuelva a abrir este plan.';

// Inscripciones a imprimir: una, o todas las del programa (por apellido)
if ($programaID) {
    if (!PlanPagosModelo::VencimientoPrograma($programaID)) $avisoSinPlan($sinCalendario, '../../planpagos', 'Ir a Plan de pagos');
    $ids = array_map(function ($r) { return (int)$r['idInscripcion']; }, array_filter(
        PlanPagosModelo::BuscarInscripciones('', $programaID), function ($r) { return (int)$r['TienePlan'] > 0; }));
    if (!$ids) $avisoSinPlan('Ningún estudiante del programa tiene plan de pago registrado.');
} else {
    $ids = [$idinscripcion];
}
$detalles = [];
foreach ($ids as $id) {
    $d = PlanPagosModelo::DetalleInscripcion($id);
    $error = !$d ? 'Inscripción no encontrada o no vigente'
        : (!$d['resumen']['tienePlan'] || !$d['plan'] ? 'El estudiante no tiene plan de pago registrado.'
        : (empty($d['modulos']) ? 'El programa no tiene módulos registrados.'
        : (!$d['vence'] ? $sinCalendario : null)));
    if ($error && !$programaID) {
        $avisoSinPlan($error, $d && !$d['vence'] && $d['resumen']['tienePlan'] ? '../../planpagos?inscripcion=' . (int)$id : null, 'Definir el calendario del programa');
    }
    if (!$error) $detalles[] = $d;
}
if (!$detalles) $avisoSinPlan('No hay planes de pago para imprimir.');

$e = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
$bs = function ($m) { return 'Bs. ' . number_format((float)$m, 2); };
$fecha = function ($f) { return $f ? date('d/m/Y', strtotime($f)) : '-'; };
$pct = function ($v) { return rtrim(rtrim(number_format(abs((float)$v), 2), '0'), '.') . ' %'; };
$coordinador = AutoridadModelo::NombreParaDocumento(AutoridadModelo::ListarModelo(), 'COORDINADOR');
$cargoFirma = InstitucionModelo::CargoFirma() ?: 'Coordinador';
$meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$tituloPagina = $programaID
    ? 'Planes de pago - ' . $detalles[0]['inscripcion']['NombrePrograma'] . ' (' . count($detalles) . ' estudiantes)'
    : 'Plan de pagos - ' . trim($detalles[0]['inscripcion']['NombreCompleto']);
?>
<!DOCTYPE html><html lang="es"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $e($tituloPagina); ?></title>
<?php include __DIR__ . '/plan-pagos-estilos.php'; ?>
</head>
<body>

<button onclick="window.print()" class="btn-imprimir no-print">🖨️ Imprimir / Guardar PDF<?php echo count($detalles) > 1 ? ' (' . count($detalles) . ' hojas)' : ''; ?></button>
<div id="medidaHoja"></div>

<?php foreach ($detalles as $detalle):
$idinscripcion = (int)$detalle['inscripcion']['idInscripcion'];
$numeroPlan = 'PP-' . str_pad($idinscripcion, 6, '0', STR_PAD_LEFT);
$i = $detalle['inscripcion'];
$p = $detalle['plan'];
$modulos = $detalle['modulos'];
$vence = $detalle['vence'];
$cal = PlanPagosModelo::CalendarioInscripcion($detalle);
$n = $cal['numeroCuotas'];

$nombreCompleto = trim($i['NombreCompleto']);
$ciCompleto = $i['Ci'] . (!empty($i['Complemento']) ? '-' . $i['Complemento'] : '') . (!empty($i['Exp']) ? ' ' . $i['Exp'] : '');
$version = $i['Version'] ?: 'V-1';

// Condiciones pactadas en el pre-registro
$ajustePct = (float)$p['PorcentajeDescuento'];
$ajusteMonto = (float)$p['MontoDescuento'];
$textoAjuste = abs($ajustePct) < 0.005 && abs($ajusteMonto) < 0.005 ? 'Ninguno'
    : (($ajusteMonto < 0 || $ajustePct < 0) ? 'Aumento ' : 'Descuento ') . (abs($ajustePct) >= 0.005 ? $pct($ajustePct) . ' · ' : '') . $bs(abs($ajusteMonto));
$montoCuota = $cal['cuotas'][0]['monto'];
$ultima = end($cal['cuotas'])['monto'];
$fijas = count($detalle['fijos']); // cuotas ya pagadas que quedaron fijas al cambiar el N° de cuotas
$matricula = (float)$i['costomatricula'];
$hayEditadas = in_array(true, array_column($cal['cuotas'], 'editada'), true);
$hayCorridas = (bool)array_filter($cal['cuotas'], function ($c) { return !$c['editada'] && !empty($c['corrida']); });
$haySinFecha = in_array(null, array_column($cal['cuotas'], 'vence'), true);

$ciudad = trim(preg_split('/\s+-\s+|,/', InstitucionModelo::Ciudad() ?: $i['Sede'])[0]);
$lugarFecha = InstitucionModelo::Formal($ciudad) . ', ' . (int)date('j') . ' de ' . $meses[(int)date('n') - 1] . ' de ' . date('Y');
?>
<div class="papel"><div class="hoja">

<div class="header">
    <div class="logo"><img src="<?php echo InstitucionModelo::LogoSrc('LOGO_IZQUIERDO', '../../'); ?>" alt=""></div>
    <div class="header-content">
        <h3><?php echo $e(InstitucionModelo::Universidad()); ?></h3>
        <h4><?php echo $e(InstitucionModelo::Facultad()); ?></h4>
        <h4><?php echo $e(InstitucionModelo::Unidad()); ?></h4>
        <p><?php echo $e(InstitucionModelo::DireccionCompleta(' · ')); ?></p>
    </div>
    <div class="logo"><img src="<?php echo InstitucionModelo::LogoSrc('LOGO_DERECHO', '../../'); ?>" alt=""></div>
</div>

<div class="titulo-doc">
    <h2>PLAN DE PAGOS</h2>
    <div class="datos-doc">
        <span class="numero-doc">N° <?php echo $numeroPlan; ?></span>
        Emisión: <?php echo $fechaGeneracion; ?>
    </div>
</div>

<div class="info-estudiante">
    <div><span class="etq">Estudiante</span><span class="nombre"><?php echo $e($nombreCompleto); ?></span></div>
    <div><span class="etq">C.I.</span><strong><?php echo $e($ciCompleto); ?></strong></div>
    <div><span class="etq">Programa</span><span class="programa"><?php echo $e($i['NombrePrograma']); ?></span></div>
    <div><span class="etq">Grado · Código</span><?php echo $e($i['GradoAcademico']); ?> · <strong><?php echo $e($i['Codigo'] ?: '-'); ?></strong></div>
    <div><span class="etq">Versión · Sede · Inicio del programa</span><?php echo $e($version); ?> · <?php echo $e($i['Sede']); ?> · <?php echo $fecha($i['InicioPrograma']); ?></div>
    <div><span class="etq">Fecha de inscripción</span><?php echo $fecha($i['FechaInscripcion']); ?></div>
</div>

<div class="seccion">
<div class="seccion-titulo">Condiciones económicas <span class="seccion-nota">según pre-inscripción</span></div>
<div class="condiciones">
    <div><span class="etq">Plan de pago</span><strong><?php echo $e(PlanPagosModelo::NombrePlan($p['TipoPlan'])); ?></strong><?php
        echo !empty($p['CodigoGrupo']) ? '<br><span class="gris">Grupo ' . $e($p['CodigoGrupo']) . '</span>' : ''; ?></div>
    <div><span class="etq">Costo del programa</span><strong><?php echo $bs($p['CostoTotalPrograma']); ?></strong></div>
    <div><span class="etq">Descuento / aumento</span><strong><?php echo $e($textoAjuste); ?></strong></div>
    <div><span class="etq">Total del programa a pagar</span><strong><?php echo $bs($p['MontoTotalPagar']); ?></strong></div>
    <?php if ($fijas > 0): // N° de cuotas cambiado: las pagadas quedaron con su monto; las nuevas, con el nuevo ?>
    <div><span class="etq">Cuotas</span><strong><?php echo $n; ?> cuotas</strong><br><span class="gris"><?php
        echo $fijas . ' ya pagada' . ($fijas === 1 ? '' : 's') . ' · ' . ($n - $fijas) . ' de ' . $bs($p['MontoCuota'])
            . ($n - $fijas > 1 && abs($ultima - (float)$p['MontoCuota']) >= 0.005 ? ' (última ' . $bs($ultima) . ')' : ''); ?></span></div>
    <?php else: ?>
    <div><span class="etq">Cuotas</span><strong><?php echo $n === 1 ? 'Pago único' : $n . ' de ' . $bs($montoCuota); ?></strong><?php
        echo $n > 1 && abs($ultima - $montoCuota) >= 0.005 ? '<br><span class="gris">Última: ' . $bs($ultima) . '</span>' : ''; ?></div>
    <?php endif; ?>
    <div><span class="etq">Vencimiento</span><strong><?php echo $e(ucfirst(PlanPagosModelo::TextoVencimiento($vence, $detalle['periodo'], true))); ?></strong></div>
    <div class="ancho"><span class="etq">Cuenta de depósito de cuotas</span><strong><?php echo $e($i['CuentaCuotas'] ?: 'La indicada en la orden de pago de cada cuota'); ?></strong></div>
    <div class="ancho"><span class="etq">Matrícula (se paga aparte)</span><strong><?php echo $matricula > 0 ? $bs($matricula) : 'Sin cobro'; ?></strong><?php
        echo $matricula > 0 && (float)$i['DescuentoMatriculaPct'] > 0 ? ' <span class="gris">(incluye descuento de ' . $pct($i['DescuentoMatriculaPct']) . ')</span>' : ''; ?></div>
    <div class="ancho"><span class="etq">Clínicas</span>Se pagan aparte, con su propia orden de pago</div>
</div>
</div>

<div class="seccion">
<div class="seccion-titulo">Cronograma de pagos <span class="seccion-nota">cada cuota vence <?php echo $e(PlanPagosModelo::TextoVencimiento($vence, $detalle['periodo'])); ?></span></div>
<table class="tabla"><thead>
<tr><th class="c">N°</th><th>Módulo</th><th>Denominación del módulo</th>
    <th class="c">Cuota</th><th class="c">Fecha límite</th><th class="num">Monto</th></tr>
</thead><tbody>
<?php foreach ($cal['cuotas'] as $c):
    $filas = $c['hasta'] - $c['desde'] + 1;
    for ($k = $c['desde']; $k <= $c['hasta']; $k++):
        $m = $modulos[$k]; ?>
<tr<?php echo $k === $c['desde'] ? ' class="bloque"' : ''; ?>>
<td class="c gris"><?php echo $k + 1; ?></td>
<td class="nw"><?php echo $e($m['CodigoModulo'] ?: 'MÓDULO ' . ($k + 1)); ?></td>
<td><?php echo $e(mb_strtoupper($m['NombreModulo'], 'UTF-8')); ?></td>
<?php if ($k === $c['desde']): ?>
<td class="cuota" rowspan="<?php echo $filas; ?>"><?php echo $c['numero'] . ' de ' . $n; ?></td>
<td class="cuota" rowspan="<?php echo $filas; ?>"><?php echo $c['vence'] ? $fecha($c['vence']) . ($c['editada'] ? ' *' : (!empty($c['corrida']) ? ' **' : '')) : 'Por definir'; ?></td>
<td class="cuota num" rowspan="<?php echo $filas; ?>"><?php echo $bs($c['monto']); ?></td>
<?php endif; ?>
</tr>
<?php endfor; endforeach; ?>
<tr class="total"><td colspan="5" class="num">TOTAL DEL PROGRAMA</td><td class="num"><?php echo $bs(array_sum(array_column($cal['cuotas'], 'monto'))); ?></td></tr>
</tbody></table>
<?php if ($hayEditadas || $hayCorridas || $haySinFecha): ?>
<div class="notas">
    <?php if ($hayEditadas): ?>(*) Plazo ampliado para este estudiante: <?php
        echo $e(implode('; ', array_map(function ($c) use ($detalle, $fecha) {
            $motivo = $detalle['plazos'][$c['numero']]['Motivo'] ?? '';
            return 'cuota ' . $c['numero'] . ' del ' . $fecha($c['venceModulo']) . ' al ' . $fecha($c['vence']) . ($motivo ? ' (' . $motivo . ')' : '');
        }, array_filter($cal['cuotas'], function ($c) { return $c['editada']; })))); ?>. <?php endif; ?>
    <?php if ($hayCorridas): ?>(**) La fecha caía en sábado o domingo: vence el lunes siguiente. <?php endif; ?>
    <?php if ($haySinFecha): ?>"Por definir": el módulo aún no tiene fecha; la cuota vencerá en la fecha que se le asigne.<?php endif; ?>
</div>
<?php endif; ?>
</div>

<div class="seccion">
<div class="seccion-titulo">Compromiso de pago</div>
<div class="compromiso">
Yo, <strong><?php echo $e(mb_strtoupper($nombreCompleto, 'UTF-8')); ?></strong>, con cédula de identidad N° <strong><?php echo $e($ciCompleto); ?></strong>,
en mi condición de estudiante del programa <strong><?php echo $e(mb_strtoupper($i['NombrePrograma'], 'UTF-8')); ?></strong>
(<?php echo $e($i['GradoAcademico']); ?>, <?php echo $e($version); ?>), declaro conocer y aceptar las condiciones económicas y el
cronograma de pagos que anteceden, y me comprometo a cancelar cada cuota hasta su fecha límite, mediante depósito en la cuenta
señalada y con la orden de pago correspondiente. Tomo conocimiento de que la matrícula y las clínicas se cancelan por separado y de
que, si un módulo fuera reprogramado, la Coordinación comunicará la nueva fecha límite de la cuota respectiva.
</div>
<div class="lugar-fecha"><?php echo $e($lugarFecha); ?></div>
</div>

<div class="firmas">
    <div class="firma"><strong><?php echo $e(mb_strtoupper($nombreCompleto, 'UTF-8')); ?></strong>C.I. <?php echo $e($ciCompleto); ?><br>ESTUDIANTE</div>
    <div class="firma"><strong><?php echo $e($coordinador); ?></strong><?php echo $e(mb_strtoupper($cargoFirma, 'UTF-8')); ?></div>
</div>

<div class="footer">
<p>Calendario de pagos del programa definido por <?php echo $e($i['VencimientoDefinidoPor'] ?: '-'); ?> el <?php echo $fecha($i['VencimientoDefinidoEn']); ?>.<?php if (!empty($detalle['cambios'])): $cb = $detalle['cambios'][0]; ?> N° de cuotas cambiado de <?php echo (int)$cb['NumeroCuotasAnterior']; ?> a <?php echo (int)$cb['NumeroCuotasNuevo']; ?> el <?php echo $fecha($cb['RegistradoEn']); ?> (<?php echo $e($cb['Motivo']); ?>).<?php endif; ?> Sistema de Gestión Académica</p>
<p style="color:#999">Generado el <?php echo $fechaGeneracion; ?> | Impreso por: <?php echo htmlspecialchars(PersonalCargoModelo::TextoResponsable()); ?></p>
</div>

</div></div>
<?php endforeach; ?>

<script>
// Si el contenido no entra en una hoja carta, se reduce proporcionalmente para que entre
// (hasta 55 %), igual que el Recibo de pago. Se calcula al cargar y antes de imprimir.
function ajustarAHoja() {
    var alto = document.getElementById('medidaHoja').offsetHeight;
    document.querySelectorAll('.hoja').forEach(function (hoja) {
        hoja.style.zoom = 1;
        var contenido = hoja.scrollHeight;
        hoja.style.zoom = contenido > alto ? Math.max(0.55, alto / contenido * 0.98).toFixed(3) : 1;
    });
}
window.addEventListener('load', ajustarAHoja);
window.addEventListener('beforeprint', ajustarAHoja);
</script>
</body></html>
