// @ts-check
import zlib from 'node:zlib';
import { test, expect } from '@playwright/test';
import { sql, valor, unico, ingresar, ajax, estudianteInscrito, generarOrdenCuota, pagarCuota, IMAGEN_VOUCHER, PROGRAMA_ID } from './ayudantes-proceso.js';

// Pantalla Reportes: categorías en pestañas y los reportes nuevos (estado de cuenta, saldos,
// consolidado de notas, movimientos e ingresos por mes) responden con un PDF.

const esPdf = async (page, form) => {
  const r = await page.request.post('ajax/reportes.ajax.php', { form });
  expect(r.status(), form.tipo_reporte).toBe(200);
  const cuerpo = await r.body();
  expect(cuerpo.subarray(0, 4).toString(), `"${form.tipo_reporte}" debe ser un PDF (respondió: ${cuerpo.subarray(0, 200).toString()})`).toBe('%PDF');
};

test('las categorías se cambian con las pestañas', async ({ page }) => {
  await ingresar(page, 'sec');
  await page.goto('reportes');
  await expect(page.locator('#rp-estudiantes')).toBeVisible();
  await expect(page.locator('#rp-cuentas')).toBeHidden();
  await page.locator('.rp-tab[data-panel="rp-cuentas"]').click();
  await expect(page.locator('#rp-cuentas')).toBeVisible();
  await expect(page.locator('#rpCuentas input[name="tipo_reporte"]')).toHaveCount(4);
  await expect(page.locator('#rp-estudiantes')).toBeHidden();
});

test('los reportes nuevos generan PDF con datos y sin datos', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  expect((await generarOrdenCuota(page, inscrito, '1000')).success).toBe(true);
  await pagarCuota(page, inscrito.idInscripcion, '1000', unico() + '-02');
  expect(valor(`SELECT COUNT(*) FROM pagomodulo WHERE idinscripcion = ${inscrito.idInscripcion} AND Estado = 'PAGADO'`)).toBe('1');
  const ci = String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${inscrito.estudianteID}`));
  const cuenta = String(valor(`SELECT NumeroCuenta FROM programacuenta WHERE ProgramaID = ${PROGRAMA_ID} AND Estado = 1 LIMIT 1`) ?? '');
  const hoy = new Date().toISOString().slice(0, 10);
  const programa = String(PROGRAMA_ID);

  await esPdf(page, { tipo_reporte: 'estado_cuenta', ci });
  await esPdf(page, { tipo_reporte: 'estado_cuenta', ci: '1' }); // no existe
  await esPdf(page, { tipo_reporte: 'saldos', programa_id: programa });
  await esPdf(page, { tipo_reporte: 'saldos', solo_con_saldo: '1' });
  await esPdf(page, { tipo_reporte: 'notas_programa', programa_id: programa });
  await esPdf(page, { tipo_reporte: 'notas_programa', programa_id: '' }); // falta elegir
  await esPdf(page, { tipo_reporte: 'movimientos', numero_cuenta: cuenta, fecha_desde: '2020-01-01', fecha_hasta: hoy });
  await esPdf(page, { tipo_reporte: 'movimientos', concepto: 'CLINICA', fecha_desde: '1990-01-01', fecha_hasta: '1990-01-02' }); // vacío
  await esPdf(page, { tipo_reporte: 'ingresos_mes', programa_id: programa });
  await esPdf(page, { tipo_reporte: 'cuentas_programa', programa_id: programa });
  await esPdf(page, { tipo_reporte: 'cuentas_programa', fecha_desde: '1990-01-01', fecha_hasta: '1990-01-02' }); // sin pagos: igual muestra las cuentas
});

test('por cuenta: un solo cuadro con periodos, filtros según el reporte y resumen igual al PDF', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  await page.goto('reportes');
  await page.locator('.rp-tab[data-panel="rp-cuentas"]').click();
  const form = page.locator('#rpCuentas');
  const opcion = (tipo) => form.locator('.rp-opcion', { has: page.locator(`input[value="${tipo}"]`) });
  const frase = page.locator('#rpCuFrase');
  const cifras = page.locator('#rpCuCifras');

  // Entra con "Este mes" y Recaudación: sin filtros de cuenta, y avisa de lo por cobrar
  await expect(form.locator('.rp-chip.activo')).toHaveText('Este mes');
  await expect(frase).toContainText('Recaudación por cuenta del 01/');
  await expect(page.locator('#rpCuNota')).toContainText('por cobrar');
  await expect(form.locator('#concepto_cuentas')).toBeHidden();
  await expect(cifras).toContainText('Total recaudado', { timeout: 15_000 });

  // Movimientos: aparecen cuenta y concepto; los montos son los de la base
  await opcion('movimientos').click();
  await expect(form.locator('#concepto_cuentas')).toBeVisible();
  await form.locator('[data-periodo="todo"]').click();
  await form.locator('#concepto_cuentas').selectOption('MATRICULA');
  await page.evaluate((id) => jQuery('#programa_cuentas').val(id).trigger('change'), String(PROGRAMA_ID));
  await expect(frase).toContainText('de todas las fechas');
  await expect(frase).toContainText('solo matrícula');
  const [n, monto] = String(valor(`SELECT CONCAT(COUNT(*), '|', SUM(montoPagado)) FROM estudianteprograma WHERE montoPagado > 0 AND ProgramaID = ${PROGRAMA_ID}`)).split('|');
  const enBs = Number(monto).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  await expect(cifras.locator('.es-total')).toContainText(`${n} pagos`, { timeout: 15_000 });
  await expect(cifras.locator('.es-total b')).toHaveText('Bs. ' + enBs);

  // Se genera directo, con lo elegido y sin preguntar
  const pedido = page.context().waitForEvent('request', (r) => r.method() === 'POST' && r.url().includes('reportes.ajax.php'));
  await form.locator('button[type="submit"]').click();
  const enviado = new URLSearchParams((await pedido).postData() ?? '');
  expect(enviado.get('tipo_reporte')).toBe('movimientos');
  expect(enviado.get('concepto')).toBe('MATRICULA');
  expect(enviado.get('fecha_desde')).toBe('');

  // Sin pagos: lo dice y no deja sacar un PDF vacío; Recaudación sí (muestra las cuentas)
  await form.locator('[data-periodo="elegir"]').click();
  await form.locator('#desde_cuentas').fill('1990-01-01');
  await form.locator('#hasta_cuentas').fill('1990-01-31');
  await expect(cifras).toContainText('No hay pagos', { timeout: 15_000 });
  await expect(form.locator('button[type="submit"]')).toBeDisabled();
  await opcion('recaudacion').click();
  await expect(form.locator('button[type="submit"]')).toBeEnabled({ timeout: 15_000 });
  await expect(frase).toContainText('del 01/01/1990 al 31/01/1990');

  await page.locator('#rpCuLimpiar').click();
  await expect(form.locator('.rp-chip.activo')).toHaveText('Este mes');
  await expect(page.locator('#programa_cuentas')).toHaveValue('');
  expect(inscrito.idInscripcion).toBeTruthy();
});

test('programas y fechas de módulos: tarjeta y PDF con y sin filtros', async ({ page }) => {
  await ingresar(page, 'sec');
  await page.goto('reportes');
  await page.locator('.rp-tab[data-panel="rp-programas"]').click();
  await expect(page.locator('#rp-programas .rp-card')).toHaveCount(10);
  await expect(page.locator('#rp-programas .rp-card').filter({ hasText: 'Programas y fechas de módulos' })).toBeVisible();
  const gestion = String(valor(`SELECT YEAR(FechaInicio) FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
  await esPdf(page, { tipo_reporte: 'fechas_programas' });
  await esPdf(page, { tipo_reporte: 'fechas_programas', programa_id: String(PROGRAMA_ID), gestion });
  await esPdf(page, { tipo_reporte: 'fechas_programas', sede: 'NO EXISTE' });
  await esPdf(page, { tipo_reporte: 'gestion', programa_id: String(PROGRAMA_ID) }); // comparte el salto de página
});

test('reporte final de gestión: se puede sacar por sexo', async ({ page }) => {
  await ingresar(page, 'sec');
  await page.goto('reportes');
  await page.locator('.rp-tab[data-panel="rp-programas"]').click();
  const tarjeta = page.locator('#rp-programas .rp-card').filter({ hasText: 'Reporte final de gestión' });
  await expect(tarjeta.locator('input[value="sexo"]')).toBeChecked();
  // Sin marcar la casilla salen todos (no se envía el sexo); al marcarla recién se elige cuál
  const enviado = () => tarjeta.locator('form').evaluate((f) => new FormData(/** @type {HTMLFormElement} */ (f)).get('sexo'));
  const valido = () => tarjeta.locator('form').evaluate((f) => /** @type {HTMLFormElement} */ (f).checkValidity());
  const casilla = tarjeta.getByLabel('Sacar solo de un sexo');
  await expect(casilla).not.toBeChecked();
  await expect(tarjeta.getByLabel('Femenino')).toBeHidden();
  expect(await enviado()).toBeNull();
  await casilla.check();
  await expect(tarjeta.getByLabel('Masculino')).toBeVisible();
  expect(await valido()).toBe(false); // falta elegir cuál
  await tarjeta.getByLabel('Femenino').check();
  expect(await enviado()).toBe('F');
  expect(await valido()).toBe(true);
  if (process.env.CAPTURA) await tarjeta.screenshot({ path: process.env.CAPTURA });
  await casilla.uncheck();
  await expect(tarjeta.getByLabel('Femenino')).toBeHidden();
  expect(await enviado()).toBeNull();
  for (const sexo of ['', 'M', 'F', 'X']) {
    await esPdf(page, { tipo_reporte: 'gestion', programa_id: String(PROGRAMA_ID), sexo });
  }
});

test('planilla de matriculados: descarga un Excel con los pagos y notas del programa', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  expect((await generarOrdenCuota(page, inscrito, '1234')).success).toBe(true);
  const voucher = unico() + '-03';
  await pagarCuota(page, inscrito.idInscripcion, '1234', voucher);
  sql(`UPDATE estudiante SET Sexo = 'F' WHERE EstudianteID = ${inscrito.estudianteID}`);
  sql(`INSERT INTO trabajogrado (EstudianteID, ProgramaID, TituloTrabajo, FechaEntrega, FechaAprobacion)
    VALUES (${inscrito.estudianteID}, ${PROGRAMA_ID}, 'TRABAJO DE PRUEBA', '2019-03-04', '2019-05-06')`);
  const clinica = await ajax(page, 'pagoclinica.ajax.php', {
    accion: 'registrarOrden', estudianteID: String(inscrito.estudianteID), idinscripcion: String(inscrito.idInscripcion),
    programaID: String(PROGRAMA_ID), montoTotal: '376', firma: 'FIRMANTE DE PRUEBA',
  });
  expect(clinica.success, clinica.mensaje).toBe(true);
  const voucherClinica = unico() + '-04';
  const pagoClinica = await ajax(page, 'pagoclinica.ajax.php', {
    accion: 'registrarPago', idinscripcion: String(inscrito.idInscripcion), fechaPago: new Date().toISOString().slice(0, 10), numeroVoucher: voucherClinica,
  }, { fotoVoucher: IMAGEN_VOUCHER });
  expect(pagoClinica.success, pagoClinica.mensaje).toBe(true);

  await page.goto('reportes');
  await page.locator('.rp-tab[data-panel="rp-programas"]').click();
  const tarjeta = page.locator('#rp-programas .rp-card').filter({ hasText: 'Planilla de matriculados (Excel)' });
  await expect(tarjeta.getByRole('button', { name: 'Descargar Excel' })).toBeVisible();

  const r = await page.request.post('ajax/reportes.ajax.php', { form: { tipo_reporte: 'planilla_excel', programa_id: String(PROGRAMA_ID) } });
  expect(r.status()).toBe(200);
  expect(r.headers()['content-disposition']).toMatch(/Planilla_Matriculados_.+\.xlsx/);
  const cuerpo = await r.body();
  expect(cuerpo.subarray(0, 2).toString()).toBe('PK');
  const hoja = cuerpo.toString('utf8'); // el ZIP va sin comprimir: el XML se lee directo
  expect(hoja).toContain('PLANILLA DE MATRICULADOS');
  expect(hoja).toContain('<v>1234</v>');
  expect(hoja).toContain(voucher);
  const inscritos = Number(valor(`SELECT COUNT(*) FROM estudianteprograma WHERE ProgramaID = ${PROGRAMA_ID} AND Estado IN ('ACTIVO', 'ABANDONO')`));
  expect((hoja.match(/>N° voucher</g) || []).length).toBe(inscritos); // un bloque de tres filas por estudiante
  expect(hoja).toContain('FEMENINO');
  expect(hoja).toContain('PAGO DE CLÍNICAS');
  expect(hoja).toContain('<v>376</v>');
  expect(hoja).toContain(voucherClinica);
  expect(hoja).toContain('<sheet name="RESUMEN"');
  // "Fecha de defensa" = entrega del informe final (04/03/2019), no la aprobación (06/05/2019)
  expect(hoja).toContain('<v>43528</v>');
  expect(hoja).not.toContain('<v>43591</v>');

  // Un programa sin cuenta ni pagos de clínicas no lleva esas columnas
  const sinClinica = valor(`SELECT p.ProgramaID FROM programa p
    WHERE NOT EXISTS (SELECT 1 FROM programacuenta c WHERE c.ProgramaID = p.ProgramaID AND c.TipoCuenta = 'CLINICA')
      AND NOT EXISTS (SELECT 1 FROM pagoclinica pc JOIN estudianteprograma ep ON ep.idInscripcion = pc.idinscripcion WHERE ep.ProgramaID = p.ProgramaID) LIMIT 1`);
  if (sinClinica) {
    const otra = await page.request.post('ajax/reportes.ajax.php', { form: { tipo_reporte: 'planilla_excel', programa_id: String(sinClinica) } });
    expect((await otra.body()).toString('utf8')).not.toContain('PAGO DE CLÍNICAS');
  }

  // Sin programa no descarga nada; sin permiso, tampoco
  expect((await page.request.post('ajax/reportes.ajax.php', { form: { tipo_reporte: 'planilla_excel' } })).status()).toBe(404);
});

test('la planilla de matriculados se niega a otros roles', async ({ page }) => {
  await ingresar(page, 'aux');
  const r = await page.request.post('ajax/reportes.ajax.php', { form: { tipo_reporte: 'planilla_excel', programa_id: String(PROGRAMA_ID) } });
  expect(r.status()).toBe(403);
});

test('la Secretaría también genera los reportes nuevos', async ({ page }) => {
  await ingresar(page, 'sec');
  await esPdf(page, { tipo_reporte: 'ingresos_mes' });
  await esPdf(page, { tipo_reporte: 'saldos', programa_id: String(PROGRAMA_ID) });
});

test('lista general con filtros y reporte personalizado generan PDF (con abandonos)', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  sql(`UPDATE estudianteprograma SET Estado = 'ABANDONO', MotivoAbandono = 'PRUEBA' WHERE idInscripcion = ${inscrito.idInscripcion}`);
  const gestion = String(valor(`SELECT YEAR(FechaInicio) FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
  const programa = String(PROGRAMA_ID);

  await esPdf(page, { tipo_reporte: 'estudiantes' });
  await esPdf(page, { tipo_reporte: 'estudiantes', programa_id: programa, gestion, situacion: 'ABANDONO', orden: 'programa' });
  await esPdf(page, { tipo_reporte: 'estudiantes', situacion: 'SIN_INSCRIPCION' });
  await esPdf(page, { tipo_reporte: 'estudiantes', gestion: '1990' }); // gestión inexistente: se ignora

  const columnas = ['ci', 'nombre', 'sexo', 'edad', 'correo', 'profesion', 'universidad', 'programa', 'gestion', 'situacion',
    'abandono_modulo', 'abandono_motivo', 'aprobados', 'promedio', 'plan', 'cuotas', 'costo', 'pagado', 'saldo'];
  const r = await page.request.post('ajax/reportes.ajax.php', {
    multipart: { tipo_reporte: 'personalizado', titulo: 'Prueba personalizada', agrupar: 'programa', orden_personalizado: 'saldo',
      marcar_abandonos: '1', ...Object.fromEntries(columnas.map((c, i) => [`columnas[${i}]`, c])) },
  });
  expect((await r.body()).subarray(0, 4).toString()).toBe('%PDF');
  // Columna desconocida y sin columnas válidas: usa las de siempre, no falla
  await esPdf(page, { tipo_reporte: 'personalizado', 'columnas[]': 'no_existe', solo_con_saldo: '1', orientacion: 'P' });
  sql(`UPDATE estudianteprograma SET Estado = 'ACTIVO', MotivoAbandono = NULL WHERE idInscripcion = ${inscrito.idInscripcion}`);
});

// Texto del PDF: se descomprimen sus partes y se leen las letras (los paréntesis y barras van escapados)
const textoPdf = async (page, form) => {
  const r = await page.request.post('ajax/reportes.ajax.php', { form });
  const crudo = (await r.body()).toString('latin1');
  let texto = '';
  for (const m of crudo.matchAll(/stream\r?\n([\s\S]*?)\r?\nendstream/g)) {
    try { texto += zlib.inflateSync(Buffer.from(m[1], 'latin1')).toString('latin1'); } catch { /* imagen u otra cosa */ }
  }
  return texto;
};

test('las clínicas salen aparte en saldos, abandonos, ejecutivo y personalizado', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  const orden = (monto) => ajax(page, 'pagoclinica.ajax.php', {
    accion: 'registrarOrden', estudianteID: String(inscrito.estudianteID), idinscripcion: String(inscrito.idInscripcion),
    programaID: String(PROGRAMA_ID), montoTotal: monto, firma: 'FIRMANTE DE PRUEBA',
  });
  expect((await orden('417')).success).toBe(true);
  const pago = await ajax(page, 'pagoclinica.ajax.php', {
    accion: 'registrarPago', idinscripcion: String(inscrito.idInscripcion), fechaPago: new Date().toISOString().slice(0, 10), numeroVoucher: unico() + '-07',
  }, { fotoVoucher: IMAGEN_VOUCHER });
  expect(pago.success, pago.mensaje).toBe(true);
  expect((await orden('523')).success).toBe(true); // queda por cobrar

  const programa = String(PROGRAMA_ID);
  const saldos = await textoPdf(page, { tipo_reporte: 'saldos', programa_id: programa });
  expect(saldos).toContain('Clínica pagada');
  expect(saldos).toContain('417.00');
  expect(saldos).toContain('523.00');
  const personalizado = await textoPdf(page, { tipo_reporte: 'personalizado', programa_id: programa,
    'columnas[0]': 'nombre', 'columnas[1]': 'pagado', 'columnas[2]': 'clinica', 'columnas[3]': 'clinica_cobrar' });
  expect(personalizado).toContain('417.00');
  expect(personalizado).toContain('523.00');
  const total = Number(valor(`SELECT SUM(pc.Monto) FROM pagoclinica pc JOIN ordenpago op ON op.IdOrdenPago = pc.IdOrdenPago
    WHERE op.ProgramaID = ${PROGRAMA_ID} AND pc.Estado = 'PAGADO'`)).toLocaleString('en-US', { minimumFractionDigits: 2 });
  for (const t of [saldos, personalizado]) expect(t).toContain(total);
  const ejecutivo = await textoPdf(page, { tipo_reporte: 'ejecutivo', programa_id: programa });
  expect(ejecutivo).toContain('Clínicas');
  expect(ejecutivo).toContain(total);

  sql(`UPDATE estudianteprograma SET Estado = 'ABANDONO', MotivoAbandono = 'PRUEBA' WHERE idInscripcion = ${inscrito.idInscripcion}`);
  const ci = String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${inscrito.estudianteID}`));
  const abandonos = await textoPdf(page, { tipo_reporte: 'abandonos', ci });
  expect(abandonos).toContain('Clínica pagada');
  expect(abandonos).toContain('417.00');
  sql(`UPDATE estudianteprograma SET Estado = 'ACTIVO', MotivoAbandono = NULL WHERE idInscripcion = ${inscrito.idInscripcion}`);
});

test('pestaña Personalizado: plantillas y columnas', async ({ page }) => {
  await ingresar(page, 'sec');
  await page.goto('reportes');
  await page.locator('.rp-tab[data-panel="rp-personalizado"]').click();
  await expect(page.locator('#rp-personalizado')).toBeVisible();
  await page.locator('[data-plantilla="cobranza"]').click();
  await expect(page.locator('#rpPersonalizado input[value="saldo"]')).toBeChecked();
  await expect(page.locator('#orden_pz')).toHaveValue('saldo');
  await expect(page.locator('#rpPzContador')).toHaveText('(11 elegidas)');
});

test('personalizado por sexo: columna, filtro (con "Sin registrar") y separar por sexo', async ({ page }) => {
  await ingresar(page, 'adm');
  const { estudianteID } = await estudianteInscrito(page);
  sql(`UPDATE estudiante SET Sexo = 'F' WHERE EstudianteID = ${estudianteID}`);
  const contar = async (sexo) => (await (await page.request.get(`ajax/reportes.ajax.php?tipo_reporte=contar_estudiantes&sexo=${sexo}`)).json()).registros;
  const enBase = (condicion) => Number(valor(`SELECT COUNT(*) FROM estudianteprograma ep JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
    JOIN programa p ON p.ProgramaID = ep.ProgramaID WHERE e.Estado = 1 AND p.Estado = 1 AND ep.Estado IN ('ACTIVO','CONFIRMADO','ABANDONO') AND ${condicion}`));
  expect(await contar('F')).toBe(enBase("e.Sexo = 'F'"));
  expect(await contar('M')).toBe(enBase("e.Sexo = 'M'"));
  expect(await contar('SIN_REGISTRAR')).toBe(enBase('e.Sexo IS NULL'));
  expect(await contar('X')).toBe(enBase('1 = 1')); // valor desconocido: no filtra

  for (const sexo of ['', 'F', 'SIN_REGISTRAR']) {
    await esPdf(page, { tipo_reporte: 'personalizado', 'columnas[0]': 'nombre', 'columnas[1]': 'sexo', agrupar: 'sexo', sexo });
  }

  await page.goto('reportes');
  await page.locator('.rp-tab[data-panel="rp-personalizado"]').click();
  const form = page.locator('#rpPersonalizado');
  await expect(form.locator('input[name="columnas[]"][value="sexo"]')).toHaveCount(1);
  await expect(form.locator('#agrupar_pz option[value="sexo"]')).toHaveText('Sexo');
  await page.locator('#rpPzMas summary').click();
  await page.locator('#sexo_pz').selectOption('F');
  await expect(form.locator('.rp-contador')).toContainText(`Saldrán ${enBase("e.Sexo = 'F'")}`, { timeout: 15_000 });
  await form.locator('.rp-limpiar').click();
  await expect(page.locator('#sexo_pz')).toHaveValue('');
});

test('el pie de página no queda fijo encima del contenido al cambiar de pestaña', async ({ page }) => {
  await ingresar(page, 'adm');
  await page.setViewportSize({ width: 1366, height: 650 });
  await page.goto('reportes');
  await page.evaluate(() => { try { localStorage.setItem('reportes.categoria', 'rp-estudiantes'); } catch (e) {} });
  await page.reload();
  await page.locator('.rp-tab[data-panel="rp-personalizado"]').click(); // la más larga
  await expect.poll(() => page.evaluate(() => document.getElementById('kt_footer').style.position)).toBe('');
  // El pie queda al final del contenido y se puede llegar a él con scroll
  await page.mouse.wheel(0, 5000);
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
});

test('filtros de la lista general: contador, cascada de programas, sin programa y limpiar', async ({ page }) => {
  await ingresar(page, 'adm');
  // El contador usa el mismo filtrado que el PDF
  const total = Number(valor(`SELECT COUNT(*) FROM estudianteprograma ep JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
    JOIN programa p ON p.ProgramaID = ep.ProgramaID WHERE e.Estado = 1 AND p.Estado = 1 AND ep.Estado IN ('ACTIVO','CONFIRMADO','ABANDONO')`));
  const r = await page.request.get('ajax/reportes.ajax.php?tipo_reporte=contar_estudiantes');
  expect((await r.json()).registros).toBe(total);

  await page.goto('reportes');
  const tarjeta = page.locator('form.rp-contable').filter({ has: page.locator('input[value="estudiantes"]') });
  await expect(tarjeta.locator('.rp-contador')).toContainText('Saldrán');

  // Programa acotado por la gestión elegida
  const gestion = String(valor(`SELECT YEAR(FechaInicio) FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
  const enGestion = Number(valor(`SELECT COUNT(*) FROM programa WHERE Estado = 1 AND YEAR(FechaInicio) = ${gestion}`));
  await tarjeta.locator('select[name="gestion"]').selectOption(gestion);
  await expect(tarjeta.locator('select[name="programa_id"] option:not([value=""])')).toHaveCount(enGestion);

  // "Sin ningún programa" apaga los filtros del programa
  await tarjeta.locator('select[name="situacion"]').selectOption('SIN_INSCRIPCION');
  await expect(tarjeta.locator('select[name="gestion"]')).toBeDisabled();
  await expect(tarjeta.locator('.rp-aviso-sin')).toBeVisible();

  // Limpiar deja todo como al inicio
  await tarjeta.locator('.rp-limpiar').click();
  await expect(tarjeta.locator('select[name="situacion"]')).toHaveValue('');
  await expect(tarjeta.locator('select[name="gestion"]')).toBeEnabled();
  await expect(tarjeta.locator('select[name="gestion"]')).toHaveValue('');
  await expect(tarjeta.locator('select[name="programa_id"] option:not([value=""])')).toHaveCount(
    Number(valor(`SELECT COUNT(*) FROM programa WHERE Estado = 1`)));
});
