<?php // Estilos de la hoja Plan de pagos (plan-pagos-estudiante.php) ?>
<style>
/* Hoja carta con márgenes de 10 mm (área útil 195.9 x 259.4 mm), igual que el Recibo de pago.
   Para imprimir con poca tinta: sin fondos de color, negro y grises, líneas finas y claras. */
@page{size:letter;margin:10mm}
*{margin:0;padding:0;box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{font-family:Arial,sans-serif;font-size:9pt;line-height:1.25;color:#111;background:#e9ecef}

.papel{width:215.9mm;min-height:279.4mm;padding:10mm;margin:15px auto;background:#fff;box-shadow:0 2px 12px rgba(0,0,0,.15)}
.hoja{width:195.9mm}

.header{display:flex;align-items:center;justify-content:space-between;padding-bottom:4px;border-bottom:1.5px solid #111}
.header-content{text-align:center;flex-grow:1;margin:0 8px;line-height:1.15}
.header-content h3{font-size:11pt}
.header-content h4{font-size:9pt}
.header-content p{font-size:7.5pt;color:#555}
.logo{width:60px;text-align:center}
.logo img{max-width:100%;max-height:52px}

.titulo-doc{display:flex;justify-content:space-between;align-items:flex-end;margin:8px 0 6px}
.titulo-doc h2{font-size:13pt;letter-spacing:1.5px}
.titulo-doc .datos-doc{text-align:right;font-size:7.5pt;color:#555;line-height:1.4}
.numero-doc{display:block;font-size:9.5pt;font-weight:bold;color:#111}

/* Etiqueta pequeña y gris pegada a su dato */
.etq{display:block;font-size:6.5pt;font-weight:bold;letter-spacing:.3px;text-transform:uppercase;color:#666;margin-bottom:1px}

/* Marco con los datos del estudiante */
.info-estudiante{border:1px solid #888;display:grid;grid-template-columns:2fr 1fr;margin-bottom:8px}
.info-estudiante > div{padding:4px 8px}
.info-estudiante > div:nth-child(odd){border-right:1px solid #ddd}
.info-estudiante > div:nth-child(n+3){border-top:1px solid #ddd}
.info-estudiante .nombre{font-size:11pt;font-weight:bold}
.info-estudiante .programa{font-size:9.5pt;font-weight:bold}

.seccion{margin:8px 0}
.seccion-titulo{padding:3px 8px;font-size:8pt;font-weight:bold;letter-spacing:.5px;text-transform:uppercase;background:#ebebeb;color:#111}
.seccion-nota{font-weight:normal;text-transform:none;font-size:7.5pt;color:#666;margin-left:6px}

/* Condiciones: rejilla de datos con líneas claras */
.condiciones{border:1px solid #888;border-top:none;display:grid;grid-template-columns:repeat(4,1fr)}
.condiciones > div{padding:4px 8px;border-right:1px solid #ddd;border-top:1px solid #ddd}
.condiciones > div:nth-child(4n){border-right:none}
.condiciones > div:nth-child(-n+4){border-top:none}
.condiciones strong{font-size:9.5pt}
.condiciones .ancho{grid-column:span 2}

/* Cronograma: sin líneas verticales; una línea fina bajo cada fila y una más marcada entre cuotas */
.tabla{width:100%;border-collapse:collapse}
.tabla th,.tabla td{padding:3px 6px;font-size:8pt;border-bottom:1px solid #e3e3e3;vertical-align:middle}
.tabla th{font-size:6.5pt;font-weight:bold;letter-spacing:.3px;text-transform:uppercase;color:#666;text-align:left;border-bottom:1px solid #999;white-space:nowrap}
.tabla .c{text-align:center}
.tabla .num{text-align:right;white-space:nowrap}
.tabla .nw{white-space:nowrap}
.tabla .gris{color:#666}
.tabla tr.bloque td{border-top:1px solid #999}
.tabla td.cuota{border-left:1px solid #ddd;font-weight:bold;text-align:center;white-space:nowrap}
.tabla td.cuota.num{text-align:right}
.tabla tr.total td{font-weight:bold;border-top:1px solid #888;border-bottom:none;font-size:8.5pt}
.notas{font-size:7pt;color:#555;margin-top:3px;font-style:italic}

/* Compromiso */
.compromiso{padding:5px 8px;border-left:3px solid #111;margin-top:6px;font-size:8.5pt;text-align:justify;line-height:1.4}
.lugar-fecha{text-align:right;margin-top:8px;font-size:9pt}

/* Firmas */
.firmas{display:flex;justify-content:space-around;margin-top:42px;text-align:center}
.firma{width:42%;border-top:1px solid #111;padding-top:3px;font-size:8pt;line-height:1.35}
.firma strong{display:block;font-size:8.5pt}

.footer{margin-top:14px;padding-top:5px;border-top:1px solid #ddd;text-align:center;font-size:7.5pt;line-height:1.3;color:#666}

/* Varias hojas (todos los estudiantes del programa): una por página */
.papel + .papel{page-break-before:always;break-before:page}

.btn-imprimir{position:fixed;bottom:15px;right:15px;background:#1e3c72;color:#fff;border:none;padding:10px 20px;border-radius:20px;font-size:11pt;cursor:pointer}

/* Medida del área útil de la hoja, para el ajuste automático */
#medidaHoja{position:absolute;visibility:hidden;height:259.4mm;width:1px;top:0;left:0}

@media print{
    .no-print{display:none}
    body{background:#fff}
    .papel{width:auto;min-height:0;padding:0;margin:0;box-shadow:none}
}
</style>
