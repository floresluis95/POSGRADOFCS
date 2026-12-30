// @ts-check
import { test, expect } from '@playwright/test';
import {
  valor, unico, ingresar, ajax, registrarEstudiante, preregistrar, ordenPendiente,
  validarVoucherMatricula, generarOrdenCuota, PROGRAMA_ID,
} from './ayudantes-proceso.js';

// Plan de pago en Pre-Registro (2026-12-02): A cuotas y Grupal definen la matrícula, el
// N° de cuotas y el monto de cada cuota (total del programa = N × cuota); todo editable.
// El plan del programa queda definitivo al validar el voucher, también en Grupal.
// Al Contado es aparte: una sola orden por matrícula + programa con el descuento sobre
// la base (ver contado-clinica-firma.spec.js).

const PLANES = /** @type {const} */ ([
  ['REGULAR', 'PLAN A CUOTAS', 'REGULAR'],
  ['GRUPAL', 'PLAN GRUPAL', 'GRUPAL'],
]);

const redondear = (monto) => Math.round(monto * 100) / 100;
/** Cuota como la calcula el servidor (PagoProgramaModelos::CuotaRedondeada). */
const cuotaRedondeada = (total, n) => {
  if (n <= 1) return redondear(total);
  const base = total / n;
  if (Math.abs(base - Math.round(base)) < 0.005) return redondear(base);
  for (const multiplo of [10, 1]) {
    const cuota = Math.ceil(Math.round(base * 1e6) / 1e6 / multiplo) * multiplo;
    if (redondear(total - cuota * (n - 1)) > 0) return cuota;
  }
  return redondear(base);
};
/** N° de cuotas del programa: el de Plan de pagos o uno por módulo. */
const cuotasDelPrograma = () => Number(valor(`SELECT COALESCE(NumeroCuotas, Modulos) FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));

test.describe('Plan de pago: matrícula, N° de cuotas y monto de cuota', () => {
  test.beforeEach(async ({ page }) => {
    await ingresar(page, 'adm');
  });

  test('en la pantalla se elige el plan con tres tarjetas', async ({ page }) => {
    await page.goto('preregistro');
    await expect(page.locator('.plan-tarjeta')).toHaveCount(3);
    for (const id of ['#montoMatricula', '#numeroCuotas', '#montoCuota', '#montoColegiatura', '#porcentajeContado', '#porcentajeGrupal']) {
      await expect(page.locator(id)).toHaveCount(1);
    }
  });

  for (const [codigo, nombre, tipoPlan] of PLANES) {
    test(`${nombre}: los montos escritos se guardan y el plan queda al validar el voucher`, async ({ page }) => {
      const matricula = Number(valor(`SELECT CostoMatricula FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
      const costoPrograma = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
      const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
      // Total del programa con 20 % menos; el N° de cuotas viene de Plan de pagos y la cuota se calcula
      const totalPrograma = redondear(costoPrograma * 0.8);
      const n = cuotasDelPrograma();
      const cuota = cuotaRedondeada(totalPrograma, n);

      await preregistrar(page, estudianteID, {
        tipoPagoCodigo: codigo, montoMatricula: redondear(matricula * 0.9).toFixed(2), montoColegiatura: totalPrograma.toFixed(2),
      });
      const idOrden = ordenPendiente(estudianteID);
      expect(idOrden, 'se debió crear la orden de matrícula').not.toBeNull();
      expect(valor(`SELECT PorcentajeDescuento FROM ordenpago WHERE IdOrdenPago = ${idOrden}`)).toBe('10.00');
      expect(valor(`SELECT MontoFinal FROM ordenpago WHERE IdOrdenPago = ${idOrden}`)).toBe(redondear(matricula * 0.9).toFixed(2));
      expect(valor(`SELECT CONCAT_WS('|', PlanPropuestoNumeroCuotas, PlanPropuestoMontoCuota, PlanPropuestoMontoPrograma) FROM ordenpago WHERE IdOrdenPago = ${idOrden}`))
        .toBe(`${n}|${cuota.toFixed(2)}|${totalPrograma.toFixed(2)}`);

      const validacion = await validarVoucherMatricula(page, idOrden, unico() + '-01');
      expect(validacion.success, validacion.mensaje).toBe(true);
      const idInscripcion = valor(`SELECT idInscripcion FROM estudianteprograma WHERE EstudianteID = ${estudianteID} AND ProgramaID = ${PROGRAMA_ID}`);

      expect(valor(`SELECT TipoPlan FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`)).toBe(tipoPlan);
      expect(valor(`SELECT CONCAT_WS('|', NumeroCuotas, MontoCuota, MontoTotalPagar) FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`))
        .toBe(`${n}|${cuota.toFixed(2)}|${totalPrograma.toFixed(2)}`);
    });

    test(`${nombre}: el programa se puede pagar en varias cuotas`, async ({ page }) => {
      const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
      await preregistrar(page, estudianteID, { tipoPagoCodigo: codigo });
      const validacion = await validarVoucherMatricula(page, ordenPendiente(estudianteID), unico() + '-01');
      expect(validacion.success, validacion.mensaje).toBe(true);
      const idInscripcion = Number(valor(`SELECT idInscripcion FROM estudianteprograma WHERE EstudianteID = ${estudianteID} AND ProgramaID = ${PROGRAMA_ID}`));

      // Una primera cuota por menos del saldo (antes Contado y Grupal exigían el total)
      const saldo = Number(valor(`SELECT MontoTotalPagar FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`));
      const r = await generarOrdenCuota(page, { estudianteID, idInscripcion }, redondear(saldo / 2).toFixed(2));
      expect(r.success, r.mensaje).toBe(true);
    });
  }

  test('la matrícula y el total del programa se pueden subir (universidad privada)', async ({ page }) => {
    const matricula = Number(valor(`SELECT CostoMatricula FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const costoPrograma = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, {
      montoMatricula: redondear(matricula * 1.2).toFixed(2), montoColegiatura: redondear(costoPrograma * 1.1).toFixed(2),
    });
    const idOrden = ordenPendiente(estudianteID);
    expect(valor(`SELECT CONCAT_WS('|', MontoFinal, MontoDescuento) FROM ordenpago WHERE IdOrdenPago = ${idOrden}`))
      .toBe(`${redondear(matricula * 1.2).toFixed(2)}|0.00`);
    expect(Number(valor(`SELECT PlanPropuestoPorcentaje FROM ordenpago WHERE IdOrdenPago = ${idOrden}`))).toBe(-10);
  });

  test('el N° de cuotas viene de Plan de pagos y se puede cambiar: solo cambia la cuota, no el total', async ({ page }) => {
    const costoPrograma = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const vence = (valor(`SELECT LOWER(COALESCE(VencimientoCuota, 'INICIO')) FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`) || 'inicio');
    const antes = valor(`SELECT NumeroCuotas FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`);
    try {
      // Se define en Plan de pagos: 7 cuotas
      const guardado = await ajax(page, 'planpagos.ajax.php', {
        accion: 'guardarCalendario', programaID: String(PROGRAMA_ID), vence, numeroCuotas: '7',
      });
      expect(guardado.success, guardado.mensaje).toBe(true);
      expect(valor(`SELECT NumeroCuotas FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`)).toBe('7');
      const malo = await ajax(page, 'planpagos.ajax.php', {
        accion: 'guardarCalendario', programaID: String(PROGRAMA_ID), vence, numeroCuotas: '61',
      });
      expect(malo.success).toBe(false);

      // Sin N° de cuotas, Pre-Registro usa el de Plan de pagos (un monto de cuota enviado se ignora)
      const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
      await preregistrar(page, estudianteID, { montoCuota: '1' });
      const fila = (id) => valor(`SELECT CONCAT_WS('|', PlanPropuestoNumeroCuotas, PlanPropuestoMontoCuota, PlanPropuestoMontoPrograma) FROM ordenpago WHERE IdOrdenPago = ${id}`);
      expect(fila(ordenPendiente(estudianteID))).toBe(`7|${cuotaRedondeada(costoPrograma, 7).toFixed(2)}|${costoPrograma.toFixed(2)}`);
      // Con otro N° de cuotas: cambia la cuota, el total del programa sigue igual
      const otro = (await registrarEstudiante(page)).respuesta.estudianteID;
      await preregistrar(page, otro, { numeroCuotas: '5' });
      expect(fila(ordenPendiente(otro))).toBe(`5|${cuotaRedondeada(costoPrograma, 5).toFixed(2)}|${costoPrograma.toFixed(2)}`);

      // En pantalla: viene el de Plan de pagos; al cambiarlo cambia la cuota y el total no
      await page.goto('preregistro');
      const grado = valor(`SELECT GradoAcademico FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`);
      await page.evaluate((g) => jQuery('#gradoAcademico').val(g).trigger('change'), grado);
      await expect(page.locator(`#programa option[value="${PROGRAMA_ID}"]`)).toBeAttached();
      await page.evaluate((id) => jQuery('#programa').val(String(id)).trigger('change'), PROGRAMA_ID);
      await expect(page.locator('#cuentaPago option').nth(1)).toBeAttached();
      await page.evaluate(() => jQuery('#modalPasoPago').modal('show')); // el plan de pago se llena en una ventana
      await page.evaluate(() => jQuery('#tipoPagoCodigo').val('REGULAR').trigger('change'));
      await expect(page.locator('#numeroCuotas')).toHaveValue('7');
      await expect(page.locator('#numeroCuotas')).toHaveJSProperty('readOnly', false);
      await expect(page.locator('#montoCuota')).toHaveJSProperty('readOnly', true);
      await expect(page.locator('#ayudaCuotas')).toContainText('Plan de pagos');
      await expect(page.locator('#montoColegiatura')).toHaveValue(costoPrograma.toFixed(2));
      const totalAntes = await page.locator('#totalPlanMonto').textContent();
      await page.locator('#numeroCuotas').fill('5');
      const bs = (m) => m.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      await expect(page.locator('#montoCuota')).toHaveValue(bs(cuotaRedondeada(costoPrograma, 5)));
      await expect(page.locator('#totalPlanMonto')).toHaveText(String(totalAntes));
      await expect(page.locator('#montoColegiatura')).toHaveValue(costoPrograma.toFixed(2));
      await expect(page.locator('#ayudaCuotas')).toContainText('Cambiado');
      await expect(page.locator('#formulaPlan')).toContainText('total del programa');
    } finally {
      valor(`UPDATE programa SET NumeroCuotas = ${antes === null || antes === 'NULL' ? 'NULL' : Number(antes)} WHERE ProgramaID = ${PROGRAMA_ID}`);
    }
  });

  for (const [caso, cambios] of /** @type {[string, Record<string, string>][]} */ ([
    ['sin plan', { tipoPagoCodigo: '' }],
    ['con un plan que no existe', { tipoPagoCodigo: 'OTRO' }],
    ['con la matrícula vacía', { montoMatricula: '' }],
    ['con la matrícula negativa', { montoMatricula: '-100', montoAPagar: '-100.00' }],
    ['con 0 cuotas', { numeroCuotas: '0' }],
    ['con 61 cuotas', { numeroCuotas: '61' }],
    ['con cuotas con decimales', { numeroCuotas: '2.5' }],
    ['con el total del programa vacío', { montoColegiatura: '' }],
    ['con el total del programa en 0', { montoColegiatura: '0' }],
    ['con el total del programa negativo', { montoColegiatura: '-10' }],
    ['con un total del programa de más del doble de su costo', { montoColegiatura: '9999999' }],
    ['si el total de la pantalla no es el del servidor', { montoAPagar: '1.00' }],
  ])) {
    test(`el servidor no guarda el plan ${caso}`, async ({ page }) => {
      const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
      await preregistrar(page, estudianteID, cambios);
      expect(ordenPendiente(estudianteID)).toBeNull();
    });
  }
});

// Inscripción ya no tiene la casilla "Matricular sin pago de matrícula": si se cobra o
// no la matrícula lo define el Pre-Registro y el servidor lo toma de la orden.
test.describe('Validar voucher según lo definido en el Pre-Registro', () => {
  test.beforeEach(async ({ page }) => {
    await ingresar(page, 'adm');
  });

  /** Valida sin N° de voucher ni foto, como haría la pantalla con la matrícula exonerada. */
  const validarSinVoucher = (page, idOrden) => ajax(page, 'ordenpago.ajax.php', {
    accion: 'validarVoucherMatricula', idOrdenPago: String(idOrden), numeroVoucher: '',
    fechaInscripcion: new Date().toISOString().slice(0, 10),
  });

  test('en la pantalla de Inscripción ya no está la casilla', async ({ page }) => {
    await page.goto('inscripcion');
    await expect(page.locator('#sinPagoMatricula')).toHaveCount(0);
  });

  test('matrícula exonerada: se inscribe sin voucher', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, { montoMatricula: '0' });
    const r = await validarSinVoucher(page, ordenPendiente(estudianteID));
    expect(r.success, r.mensaje).toBe(true);
    expect(valor(`SELECT nvauchermatricula FROM estudianteprograma WHERE EstudianteID = ${estudianteID}`)).toBe('SIN MATRÍCULA');
    expect(valor(`SELECT montoPagado FROM estudianteprograma WHERE EstudianteID = ${estudianteID}`)).toBe('0.00');
  });

  test('matrícula cobrada: sin voucher no se inscribe (ya no se puede saltar)', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID);
    const idOrden = ordenPendiente(estudianteID);

    const sinNada = await validarSinVoucher(page, idOrden);
    expect(sinNada.success).toBe(false);
    // Lo que antes enviaba la casilla ya no tiene efecto
    const conCasilla = await ajax(page, 'ordenpago.ajax.php', {
      accion: 'validarVoucherMatricula', idOrdenPago: String(idOrden), numeroVoucher: 'SIN MATRÍCULA', sinMatricula: '1',
      fechaInscripcion: new Date().toISOString().slice(0, 10),
    });
    expect(conCasilla.success).toBe(false);
    expect(valor(`SELECT COUNT(*) FROM estudianteprograma WHERE EstudianteID = ${estudianteID}`)).toBe('0');
    expect(valor(`SELECT Estado FROM ordenpago WHERE IdOrdenPago = ${idOrden}`)).toBe('PENDIENTE');
  });

  test('matrícula cobrada: con voucher y foto se inscribe con el monto pagado', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID);
    const idOrden = ordenPendiente(estudianteID);
    const r = await validarVoucherMatricula(page, idOrden, unico() + '-01');
    expect(r.success, r.mensaje).toBe(true);
    expect(valor(`SELECT montoPagado FROM estudianteprograma WHERE EstudianteID = ${estudianteID}`))
      .toBe(valor(`SELECT MontoFinal FROM ordenpago WHERE IdOrdenPago = ${idOrden}`));
  });
});
