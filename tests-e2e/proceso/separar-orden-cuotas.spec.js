// @ts-check
import { test, expect } from '@playwright/test';
import { sql, valor, ingresar, ajax, estudianteInscrito, pagarCuota, unico, PROGRAMA_ID, irAMatriculados } from './ayudantes-proceso.js';

// "Separar en cuotas": una orden pendiente de 6 cuotas a la que Tesoro dio 6 vouchers pasa a
// ser 6 órdenes de una cuota (mismo total, mismos módulos, la primera conserva su N°).

const CUOTAS = 6;

async function ordenDeVariasCuotas(page) {
  const inscrito = await estudianteInscrito(page);
  // Plan de 12 cuotas de 500 para que los montos sean conocidos
  sql(`UPDATE pagoprograma SET NumeroCuotas = 12, MontoCuota = 500, MontoTotalPagar = 6000 WHERE idInscripcion = ${inscrito.idInscripcion}`);
  const modulos = sql(`SELECT Idmodulo FROM modulos WHERE ProgramaId = ${PROGRAMA_ID} AND estadomodulo = 'ACTIVO' ORDER BY Idmodulo LIMIT 3`).map((f) => f[0]);
  const campos = {
    accion: 'registrarOrdenPagoCuotaPrograma', estudianteID: String(inscrito.estudianteID), idinscripcion: String(inscrito.idInscripcion),
    programaID: String(PROGRAMA_ID), montoTotal: '3000', cuotasCubiertas: String(CUOTAS), fechaVencimiento: '2027-12-31',
    nombreFactura: 'FACTURA DE PRUEBA', nitCiFactura: '123456',
  };
  modulos.forEach((m, i) => { campos[`modulos[${i}]`] = m; });
  const r = await ajax(page, 'ordenpago.ajax.php', campos);
  expect(r.success, r.mensaje).toBe(true);
  return { ...inscrito, idOrden: r.idOrdenPago, numero: r.numeroOrden, modulos };
}

const separar = (page, idOrden, montos) => ajax(page, 'ordenpago.ajax.php', {
  accion: 'separarOrdenCuotas', idOrdenPago: String(idOrden), ...Object.fromEntries(montos.map((m, i) => [`montos[${i}]`, String(m)])),
});
const ordenes = (idInscripcion) => sql(`SELECT NumeroOrden, MontoTotal, CuotasCubiertas, Estado, NombreFactura FROM ordenpago
  WHERE idinscripcion = ${idInscripcion} AND Observaciones = 'CUOTA PROGRAMA' ORDER BY IdOrdenPago`);

test('Matriculados: separa la orden de 6 cuotas y registra los 6 vouchers', async ({ page }) => {
  test.setTimeout(90_000);
  await ingresar(page, 'adm');
  const o = await ordenDeVariasCuotas(page);

  await irAMatriculados(page, o.idInscripcion);
  await page.evaluate((id) => jQuery(`.btn-gestionar-pagos[data-idinscripcion="${id}"]`).first().trigger('click'), o.idInscripcion);
  const modal = page.locator('#modalInscribirModulo');
  await modal.locator('.btn-abrir-separar').click({ timeout: 15_000 });
  const caja = modal.locator('#cajaSepararCuota');
  await expect(caja.locator('.sep-monto')).toHaveCount(CUOTAS);
  await expect(caja.locator('#sepMonto0')).toHaveValue('500.00');

  // Si no suma el total, avisa y no separa
  await caja.locator('#sepMonto0').fill('600');
  await expect(caja.locator('.vx-aviso')).toBeVisible();
  await caja.locator('.btn-confirmar-separar').click();
  expect(ordenes(o.idInscripcion)).toHaveLength(1);
  await caja.locator('#sepMonto5').fill('400');
  await expect(caja.locator('.vx-aviso')).toBeHidden();
  await page.screenshot({ path: 'test-results/separar-caja.png' });
  await caja.locator('.btn-confirmar-separar').click();

  await expect.poll(() => ordenes(o.idInscripcion).length, { timeout: 15_000 }).toBe(CUOTAS);
  const filas = ordenes(o.idInscripcion);
  expect(filas.map((f) => f[0])).toEqual([o.numero, ...[2, 3, 4, 5, 6].map((n) => `${o.numero}-${n}`)]);
  expect(filas.map((f) => Number(f[1]))).toEqual([600, 500, 500, 500, 500, 400]);
  for (const f of filas) expect(f.slice(2)).toEqual(['1', 'PENDIENTE', 'FACTURA DE PRUEBA']);
  // Ningún módulo se pierde ni se repite
  expect(sql(`SELECT opm.IdModulo FROM ordenpagomodulo opm JOIN ordenpago op ON op.IdOrdenPago = opm.IdOrdenPago
    WHERE op.idinscripcion = ${o.idInscripcion} ORDER BY opm.IdModulo`).map((f) => f[0])).toEqual(o.modulos);

  // La pantalla pasa a la cuota 1 y anuncia las siguientes
  await expect(modal.locator('.vc-orden-titulo')).toHaveText('Cuota 1 de 12', { timeout: 15_000 });
  await expect(modal.locator('.vc-orden-despues')).toContainText('Cuota 6');
  await page.waitForTimeout(500);
  await page.screenshot({ path: 'test-results/separar-despues.png' });

  // Un voucher por cuota, en orden
  for (const monto of [600, 500, 500, 500, 500, 400]) {
    const r = await pagarCuota(page, o.idInscripcion, monto, unico() + '-01');
    expect(r.estado, r.mensaje).toBe('exitoso');
  }
  expect(sql(`SELECT NumeroCuota FROM pagomodulo WHERE idinscripcion = ${o.idInscripcion} ORDER BY Idpagomodulo`).map((f) => f[0]))
    .toEqual(['1', '2', '3', '4', '5', '6']);
  expect(ordenes(o.idInscripcion).every((f) => f[3] === 'CONFIRMADO')).toBe(true);
  expect(Number(valor(`SELECT SUM(montocuota) FROM pagomodulo WHERE idinscripcion = ${o.idInscripcion}`))).toBe(3000);
});

test('servidor: rechaza montos que no cuadran, una orden de 1 cuota y una ya pagada', async ({ page }) => {
  test.setTimeout(60_000);
  await ingresar(page, 'adm');
  const o = await ordenDeVariasCuotas(page);
  for (const montos of [[500, 500], [500, 500, 500, 500, 500, 499], [3000, 0, 0, 0, 0, 0], [600, 600, 600, 600, 700, -100]]) {
    expect((await separar(page, o.idOrden, montos)).success, montos.join()).toBe(false);
  }
  expect(ordenes(o.idInscripcion)).toHaveLength(1);
  expect(ordenes(o.idInscripcion)[0][2]).toBe('6');

  // Pagada con un solo voucher: ya no se separa
  expect((await pagarCuota(page, o.idInscripcion, 3000, unico() + '-01')).estado).toBe('exitoso');
  expect((await separar(page, o.idOrden, [500, 500, 500, 500, 500, 500])).success).toBe(false);

  // De una sola cuota: no se separa, ni sale el botón
  const una = await ajax(page, 'ordenpago.ajax.php', {
    accion: 'registrarOrdenPagoCuotaPrograma', estudianteID: String(o.estudianteID), idinscripcion: String(o.idInscripcion),
    programaID: String(PROGRAMA_ID), montoTotal: '500',
  });
  expect(una.success, una.mensaje).toBe(true);
  expect((await separar(page, una.idOrdenPago, [500])).success).toBe(false);
  await irAMatriculados(page, o.idInscripcion);
  await page.evaluate((id) => jQuery(`.btn-gestionar-pagos[data-idinscripcion="${id}"]`).first().trigger('click'), o.idInscripcion);
  await expect(page.locator('#btnAnularOrdenCuota')).toBeVisible({ timeout: 15_000 });
  await expect(page.locator('.btn-abrir-separar')).toHaveCount(0);
});
