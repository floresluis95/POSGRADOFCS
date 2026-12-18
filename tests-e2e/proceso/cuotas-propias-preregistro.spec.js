// @ts-check
import { test, expect } from '@playwright/test';
import {
  valor, unico, ingresar, registrarEstudiante, preregistrar, ordenPendiente,
  validarVoucherMatricula, PROGRAMA_ID,
} from './ayudantes-proceso.js';

// Pre-Registro > Plan de pago (2026-12-18): "A cuotas" también tiene Descuento % sobre el
// total del programa, y "Definir cada cuota" deja escribir el monto de cada cuota (la
// última lleva lo que falta). Esos montos se guardan en la orden (PlanPropuestoMontos,
// migración 55) y al validar el voucher pasan a planpagomonto (migración 54).

const r2 = (m) => Math.round(m * 100) / 100;

test.describe('Pre-Registro: descuento en A cuotas y monto de cada cuota', () => {
  test.beforeEach(async ({ page }) => {
    await ingresar(page, 'adm');
  });

  test('en pantalla: el % baja el total y la última cuota lleva lo que falta', async ({ page }) => {
    await page.goto('preregistro');
    // Paso 3 directo, con un programa de 30.000 en 4 cuotas
    await page.evaluate(() => {
      $('#costoTotalPrograma').val('30000');
      $('#costoMatriculaPrograma').val('2000');
      $('#seccionPago').show();
      $('#modalPasoPago').modal('show');
    });
    await page.locator('.plan-tarjeta[data-plan="REGULAR"]').click();
    await page.locator('#numeroCuotas').fill('4');
    await page.locator('#numeroCuotas').dispatchEvent('input');

    await expect(page.locator('#etiquetaDescuentoPlan')).toHaveText('Descuento');
    await page.locator('#porcentajeGrupal').fill('10');
    await page.locator('#porcentajeGrupal').dispatchEvent('input');
    await expect(page.locator('#montoColegiatura')).toHaveValue('27000.00');
    await expect(page.locator('#montoCuota')).toHaveValue('6.750,00');

    await page.locator('#btnDefinirCuotas').click();
    await expect(page.locator('#listaCuotas .cuota-monto')).toHaveCount(3);
    await page.locator('#listaCuotas .cuota-monto').nth(0).fill('1000');
    await page.locator('#listaCuotas .cuota-monto').nth(1).fill('1500');
    // 27.000 − 1.000 − 1.500 − 6.750 = 17.750 para la última
    await expect(page.locator('#cuotaUltima')).toHaveText('Bs. 17.750,00');
    await expect(page.locator('#montosCuotas')).toHaveValue('[1000,1500,6750]');
    await expect(page.locator('#montoCuota')).toHaveValue('Varía');
    await page.screenshot({ path: 'test-results/cuotas-propias-preregistro.png' });

    // Si no deja nada para la última, avisa
    await page.locator('#listaCuotas .cuota-monto').nth(0).fill('20000');
    await expect(page.locator('#errorPlan')).toContainText('no dejan nada para la última');

    await page.locator('#btnIgualarCuotas').click();
    await expect(page.locator('#montosCuotas')).toHaveValue('');
    await expect(page.locator('#listaCuotas .cuota-monto').nth(0)).toHaveValue('6750.00');
  });

  test('los montos de cada cuota quedan en el plan al validar el voucher', async ({ page }) => {
    const costo = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const total = r2(costo * 0.9);
    const n = 4;
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, {
      montoColegiatura: total.toFixed(2), numeroCuotas: String(n), montosCuotas: JSON.stringify([r2(total * 0.1), r2(total * 0.2), r2(total * 0.3)]),
    });
    const idOrden = ordenPendiente(estudianteID);
    expect(idOrden, 'se debió crear la orden de matrícula').not.toBeNull();

    const validacion = await validarVoucherMatricula(page, idOrden, unico() + '-01');
    expect(validacion.success, validacion.mensaje).toBe(true);
    const idInscripcion = valor(`SELECT idInscripcion FROM estudianteprograma WHERE EstudianteID = ${estudianteID} AND ProgramaID = ${PROGRAMA_ID}`);
    expect(valor(`SELECT MontoTotalPagar FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`)).toBe(total.toFixed(2));
    expect(valor(`SELECT GROUP_CONCAT(CONCAT(NumeroCuota, ':', Monto) ORDER BY NumeroCuota) FROM planpagomonto WHERE idInscripcion = ${idInscripcion}`))
      .toBe([1, 2, 3].map((i) => `${i}:${r2(total * i / 10).toFixed(2)}`).join(','));
  });

  test('si la suma no deja nada para la última, no se guarda', async ({ page }) => {
    const costo = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, {
      numeroCuotas: '3', montosCuotas: JSON.stringify([costo, 100]),
    });
    expect(ordenPendiente(estudianteID)).toBeNull();
  });
});
