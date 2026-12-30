// @ts-check
import { test, expect } from '@playwright/test';
import { valor, ingresar, ajax, estudianteInscrito, generarOrdenCuota, PROGRAMA_ID, irAMatriculados } from './ayudantes-proceso.js';

// Eliminar (DELETE real) una orden de cuota o clínica que aún no se validó. Solo ADM:
// botón "Eliminar" en Órdenes de pago y en Matriculados (Gestión de Pagos).

const ultimaCuota = (idInscripcion) =>
  valor(`SELECT MAX(IdOrdenPago) FROM ordenpago WHERE idinscripcion = ${idInscripcion} AND Observaciones = 'CUOTA PROGRAMA'`);
const existe = (idOrden) => valor(`SELECT COUNT(*) FROM ordenpago WHERE IdOrdenPago = ${idOrden}`);

async function ordenClinica(page, inscrito) {
  const orden = await ajax(page, 'pagoclinica.ajax.php', {
    accion: 'registrarOrden', estudianteID: String(inscrito.estudianteID), idinscripcion: String(inscrito.idInscripcion),
    programaID: String(PROGRAMA_ID), montoTotal: '350', firma: 'FIRMANTE DE PRUEBA',
  });
  expect(orden.success, orden.mensaje).toBe(true);
  return valor(`SELECT MAX(IdOrdenPago) FROM ordenpago WHERE idinscripcion = ${inscrito.idInscripcion} AND Estado = 'PENDIENTE' AND Observaciones = 'CLINICA'`);
}

test('Órdenes de pago: el ADM elimina una cuota pendiente y desaparece de la lista', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  expect((await generarOrdenCuota(page, inscrito, '1000')).success).toBe(true);
  const idOrden = ultimaCuota(inscrito.idInscripcion);
  const numero = String(valor(`SELECT NumeroOrden FROM ordenpago WHERE IdOrdenPago = ${idOrden}`));

  await page.goto('ordenespago');
  await page.locator('#op_buscar').fill(numero);
  const fila = page.locator('#op_tabla tbody tr', { hasText: numero });
  await fila.locator('.op-btn-eliminar').click({ timeout: 15_000 });
  await page.locator('.swal2-confirm').click();
  await expect.poll(() => existe(idOrden), { timeout: 15_000 }).toBe('0');
  expect(valor(`SELECT COUNT(*) FROM ordenpagomodulo WHERE IdOrdenPago = ${idOrden}`)).toBe('0');
  await expect(page.locator('#op_tabla tbody tr', { hasText: numero })).toHaveCount(0, { timeout: 15_000 });
});

test('Matriculados: Eliminar en cuotas y en clínicas', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  expect((await generarOrdenCuota(page, inscrito, '1000')).success).toBe(true);
  const idCuota = ultimaCuota(inscrito.idInscripcion);
  const idClinica = await ordenClinica(page, inscrito);

  await irAMatriculados(page, inscrito.idInscripcion);
  await page.evaluate((id) => jQuery(`.btn-gestionar-pagos[data-idinscripcion="${id}"]`).first().trigger('click'), inscrito.idInscripcion);
  const modal = page.locator('#modalInscribirModulo');

  await modal.locator('[data-caja="#cajaEliminarCuota"]').click({ timeout: 15_000 });
  await modal.locator('#cajaEliminarCuota .btn-confirmar-eliminar').click();
  await expect.poll(() => existe(idCuota), { timeout: 15_000 }).toBe('0');

  await modal.locator('#tab-clinica-link').click();
  await modal.locator('[data-caja="#clCajaEliminar"]').click({ timeout: 15_000 });
  await modal.locator('#clCajaEliminar .btn-confirmar-eliminar').click();
  await expect.poll(() => existe(idClinica), { timeout: 15_000 }).toBe('0');
  await expect(modal.locator('#clBtnAnular')).toHaveCount(0, { timeout: 15_000 });
});

test('servidor: SEC no puede eliminar; ni el ADM una orden ya anulada', async ({ page }) => {
  await ingresar(page, 'adm');
  const inscrito = await estudianteInscrito(page);
  expect((await generarOrdenCuota(page, inscrito, '1000')).success).toBe(true);
  const idOrden = ultimaCuota(inscrito.idInscripcion);

  // Anulada: no se borra
  expect((await ajax(page, 'ordenpago.ajax.php', { accion: 'anularPreregistro', idOrdenPago: String(idOrden) })).success).toBe(true);
  const anulada = await ajax(page, 'ordenpago.ajax.php', { accion: 'eliminarOrdenPendiente', idOrdenPago: String(idOrden) });
  expect(anulada.success).toBe(false);
  expect(existe(idOrden)).toBe('1');

  // Secretaría: ni ve el botón ni el servidor la deja
  expect((await generarOrdenCuota(page, inscrito, '1000')).success).toBe(true);
  const idPendiente = ultimaCuota(inscrito.idInscripcion);
  await page.context().clearCookies();
  await ingresar(page, 'sec');
  const sec = await ajax(page, 'ordenpago.ajax.php', { accion: 'eliminarOrdenPendiente', idOrdenPago: String(idPendiente) });
  expect(sec.success).toBe(false);
  expect(existe(idPendiente)).toBe('1');
  await page.goto('ordenespago');
  await page.locator('#op_buscar').fill(String(valor(`SELECT NumeroOrden FROM ordenpago WHERE IdOrdenPago = ${idPendiente}`)));
  await expect(page.locator('#op_tabla tbody tr .op-btn-validar').first()).toBeVisible({ timeout: 15_000 });
  await expect(page.locator('#op_tabla .op-btn-eliminar')).toHaveCount(0);
});
