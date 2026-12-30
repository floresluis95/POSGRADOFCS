// @ts-check
import { test, expect } from '@playwright/test';
import {
  valor, unico, ingresar, ajax, registrarEstudiante, preregistrar, ordenPendiente, validarVoucherMatricula,
  estudianteInscrito, generarOrdenCuota, IMAGEN_VOUCHER, PROGRAMA_ID, irAMatriculados,
} from './ayudantes-proceso.js';

// Plan al Contado sin matrícula (una sola orden por el programa completo), edición del
// pago de clínicas en Historial de Pagos, aviso si la orden de cuota no tiene firmante y
// botones Excel/PDF junto a las tablas.

test.beforeEach(async ({ page }) => {
  await ingresar(page, 'adm');
});

test.describe('Plan al Contado sin matrícula', () => {
  test('genera una sola orden por el programa completo y al validar queda pagado', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    const costo = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const total = Math.round(costo * 0.9 * 100) / 100;
    await preregistrar(page, estudianteID, { tipoPagoCodigo: 'CONTADO', montoMatricula: '0', porcentajeContado: '10' });
    const idOrden = ordenPendiente(estudianteID);
    expect(idOrden, 'se debió crear la orden').not.toBeNull();
    const [pagoCompleto, montoFinal, cuotas, costoMatricula] = String(valor(
      `SELECT CONCAT_WS('|', PagoCompleto, MontoFinal, PlanPropuestoNumeroCuotas, CostoMatricula) FROM ordenpago WHERE IdOrdenPago = ${idOrden}`,
    )).split('|');
    expect(pagoCompleto).toBe('1');
    expect(Number(montoFinal)).toBe(total);
    expect(cuotas).toBe('1');
    expect(Number(costoMatricula)).toBe(0);
    // Se paga el programa: la orden va a la cuenta de CUOTAS, no a la de matrícula
    expect(valor(`SELECT pc.TipoCuenta FROM ordenpago op JOIN programacuenta pc ON pc.ProgramaCuentaID = op.ProgramaCuentaID WHERE op.IdOrdenPago = ${idOrden}`)).toBe('CUOTAS');
    // y con una cuenta de MATRÍCULA el servidor no la acepta
    const otroEstudiante = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, otroEstudiante, {
      tipoPagoCodigo: 'CONTADO', montoMatricula: '0',
      ProgramaCuentaID: valor(`SELECT ProgramaCuentaID FROM programacuenta WHERE ProgramaID = ${PROGRAMA_ID} AND TipoCuenta = 'MATRICULA' AND Estado = 1 LIMIT 1`),
    });
    expect(ordenPendiente(otroEstudiante), 'con cuenta de matrícula no debe crear la orden').toBeNull();

    // Sin voucher no se inscribe (se paga el programa)
    const sinVoucher = await ajax(page, 'ordenpago.ajax.php', {
      accion: 'validarVoucherMatricula', idOrdenPago: String(idOrden), numeroVoucher: '', fechaInscripcion: new Date().toISOString().slice(0, 10),
    });
    expect(sinVoucher.success).toBe(false);

    const voucher = unico() + '-31';
    const validado = await validarVoucherMatricula(page, idOrden, voucher);
    expect(validado.success, validado.mensaje).toBe(true);
    const idInscripcion = valor(`SELECT idInscripcion FROM estudianteprograma WHERE EstudianteID = ${estudianteID}`);
    expect(valor(`SELECT nvauchermatricula FROM estudianteprograma WHERE idInscripcion = ${idInscripcion}`)).toBe('SIN MATRÍCULA');
    expect(valor(`SELECT CONCAT_WS('|', NumeroCuota, montocuota, nvaucher, Estado) FROM pagomodulo WHERE idinscripcion = ${idInscripcion}`))
      .toBe(`1|${total.toFixed(2)}|${voucher}|PAGADO`);
    expect(valor(`SELECT CONCAT_WS('|', TipoPlan, NumeroCuotas) FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`)).toBe('DESCUENTO|1');

    // Saldo del programa en 0: ya no se puede generar otra cuota
    const otra = await generarOrdenCuota(page, { estudianteID, idInscripcion: Number(idInscripcion) }, '100');
    expect(otra.success).toBe(false);
  });

  test('con matrícula: una sola orden por matrícula + programa con el descuento sobre el total', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    const matricula = Number(valor(`SELECT CostoMatricula FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const costo = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    const r = (m) => Math.round(m * 100) / 100;
    // descuento sobre la base (matrícula + programa); la matrícula cobrada lleva el mismo %
    const base = r(matricula + costo);
    const total = r(base - r(base * 0.1));
    const matriculaPagar = r(matricula * 0.9);
    const programaPagar = r(total - matriculaPagar);
    await preregistrar(page, estudianteID, { tipoPagoCodigo: 'CONTADO', porcentajeContado: '10', numeroCuotas: '3' });
    const idOrden = ordenPendiente(estudianteID);
    expect(idOrden, 'se debió crear la orden').not.toBeNull();
    const [pagoCompleto, montoFinal, cuotas, costoMatricula, montoTotal, cuenta] = String(valor(
      `SELECT CONCAT_WS('|', op.PagoCompleto, op.MontoFinal, op.PlanPropuestoNumeroCuotas, op.CostoMatricula, op.MontoTotal, pc.TipoCuenta)
       FROM ordenpago op JOIN programacuenta pc ON pc.ProgramaCuentaID = op.ProgramaCuentaID WHERE op.IdOrdenPago = ${idOrden}`,
    )).split('|');
    expect(pagoCompleto).toBe('1');
    expect(cuotas).toBe('1');
    expect(Number(costoMatricula)).toBe(matriculaPagar);
    expect(Number(montoFinal)).toBe(r(matriculaPagar + programaPagar));
    expect(Number(montoTotal)).toBe(r(matricula + costo));
    expect(cuenta).toBe('CUOTAS');

    // Al validar: matrícula pagada con su parte y el programa como cuota 1 pagada (saldo 0)
    const voucher = unico() + '-32';
    const validado = await validarVoucherMatricula(page, idOrden, voucher);
    expect(validado.success, validado.mensaje).toBe(true);
    const idInscripcion = valor(`SELECT idInscripcion FROM estudianteprograma WHERE EstudianteID = ${estudianteID}`);
    expect(valor(`SELECT CONCAT_WS('|', nvauchermatricula, montoPagado, pagoCompleto) FROM estudianteprograma WHERE idInscripcion = ${idInscripcion}`))
      .toBe(`${voucher}|${matriculaPagar.toFixed(2)}|1`);
    expect(valor(`SELECT CONCAT_WS('|', NumeroCuota, montocuota, nvaucher, Estado) FROM pagomodulo WHERE idinscripcion = ${idInscripcion}`))
      .toBe(`1|${programaPagar.toFixed(2)}|${voucher}|PAGADO`);
    expect(valor(`SELECT CONCAT_WS('|', TipoPlan, NumeroCuotas, MontoTotalPagar) FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`))
      .toBe(`DESCUENTO|1|${programaPagar.toFixed(2)}`);
    const otra = await generarOrdenCuota(page, { estudianteID, idInscripcion: Number(idInscripcion) }, '100');
    expect(otra.success).toBe(false);
  });

  test('matrícula y colegiatura editadas: base, descuento y total (2000 + 18000 con 10 %)', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, {
      tipoPagoCodigo: 'CONTADO', montoMatricula: '2000', montoColegiatura: '18000', porcentajeContado: '10',
    });
    const idOrden = ordenPendiente(estudianteID);
    expect(idOrden, 'se debió crear la orden').not.toBeNull();
    expect(valor(`SELECT CONCAT_WS('|', MontoTotal, MontoDescuento, PorcentajeDescuento, MontoFinal, CostoMatricula, PlanPropuestoMontoPrograma)
                  FROM ordenpago WHERE IdOrdenPago = ${idOrden}`))
      .toBe('20000.00|2000.00|10.00|18000.00|1800.00|16200.00');
  });

  test('el descuento al contado fuera de 0-100 % no se guarda', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, { tipoPagoCodigo: 'CONTADO', porcentajeContado: '150', montoAPagar: '1.00' });
    expect(ordenPendiente(estudianteID)).toBeNull();
    await preregistrar(page, estudianteID, { tipoPagoCodigo: 'CONTADO', montoColegiatura: '0' });
    expect(ordenPendiente(estudianteID)).toBeNull();
  });

  test('en pantalla: Al contado muestra base, descuento y total, y usa la cuenta de cuotas', async ({ page }) => {
    await page.goto('preregistro');
    // Con un programa elegido, para ver qué cuentas ofrece
    const grado = valor(`SELECT GradoAcademico FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`);
    await page.evaluate((g) => jQuery('#gradoAcademico').val(g).trigger('change'), grado);
    await expect(page.locator(`#programa option[value="${PROGRAMA_ID}"]`)).toBeAttached();
    await page.evaluate((id) => jQuery('#programa').val(String(id)).trigger('change'), PROGRAMA_ID);
    await expect(page.locator('#cuentaPago')).toContainText('2596');
    await page.evaluate(() => jQuery('#modalPasoPago').modal('show')); // el plan de pago se llena en una ventana
    // Al contado: matrícula 2000 + programa 18000 = base 20000; 10 % = − 2000; total 18000
    await page.evaluate(() => {
      jQuery('#tipoPagoCodigo').val('CONTADO').trigger('change');
      jQuery('#montoMatricula').val('2000').trigger('input');
      jQuery('#montoColegiatura').val('18000').trigger('input');
      jQuery('#porcentajeContado').val('10').trigger('input');
    });
    await expect(page.locator('#formulaPlan')).toContainText('Bs. 20.000,00');
    await expect(page.locator('#formulaPlan')).toContainText('− Bs. 2.000,00');
    await expect(page.locator('#descuentoContadoBs')).toHaveText('− Bs. 2.000,00');
    await expect(page.locator('#totalPlanMonto')).toHaveText('Bs. 18.000,00');
    await expect(page.locator('#montoAPagar')).toHaveValue('18000.00');
    await expect(page.locator('#numeroCuotas')).toBeHidden();
    // Se deposita en la cuenta de CUOTAS (2598)
    await expect(page.locator('#tituloDepositoPreregistro')).toContainText('cuenta de cuotas');
    await expect(page.locator('#cuentaPago')).toContainText('2598');
    await expect(page.locator('#cuentaPago')).not.toContainText('2596');
    // Un monto inválido avisa y deja el total en blanco
    await page.evaluate(() => jQuery('#montoColegiatura').val('').trigger('input'));
    await expect(page.locator('#errorPlan')).toContainText('total del programa');
    await expect(page.locator('#totalPlanMonto')).toHaveText('—');
    // A cuotas: matrícula + total del programa (en cuotas calculadas), cuenta de MATRÍCULA
    await page.evaluate(() => {
      jQuery('#tipoPagoCodigo').val('REGULAR').trigger('change');
      jQuery('#montoMatricula').val('2000').trigger('input');
      jQuery('#montoColegiatura').val('18000').trigger('input');
    });
    await expect(page.locator('#totalPlanMonto')).toHaveText('Bs. 20.000,00');
    await expect(page.locator('#montoAPagar')).toHaveValue('2000.00');
    await expect(page.locator('#numeroCuotas')).toBeVisible();
    await expect(page.locator('#porcentajeContado')).toBeHidden();
    await expect(page.locator('#tituloDepositoPreregistro')).toHaveText('Depósito de la matrícula');
    await expect(page.locator('#cuentaPago')).toContainText('2596');
    await expect(page.locator('#cuentaPago')).not.toContainText('2598');
  });
});

test.describe('Historial de Pagos: editar clínicas', () => {
  test('corrige voucher, monto y fecha del pago de clínica (voucher único)', async ({ page }) => {
    const inscrito = await estudianteInscrito(page);
    const orden = await ajax(page, 'pagoclinica.ajax.php', {
      accion: 'registrarOrden', estudianteID: String(inscrito.estudianteID), idinscripcion: String(inscrito.idInscripcion),
      programaID: String(PROGRAMA_ID), montoTotal: '350', firma: 'FIRMANTE DE PRUEBA',
    });
    expect(orden.success, orden.mensaje).toBe(true);
    const voucher = unico() + '-07';
    const pago = await ajax(page, 'pagoclinica.ajax.php', {
      accion: 'registrarPago', idinscripcion: String(inscrito.idInscripcion), fechaPago: new Date().toLocaleDateString('sv-SE'), numeroVoucher: voucher,
    }, { fotoVoucher: IMAGEN_VOUCHER });
    expect(pago.success, pago.mensaje).toBe(true);
    const idPagoClinica = valor(`SELECT IdPagoClinica FROM pagoclinica WHERE NumeroVoucher = '${voucher}'`);

    // Un voucher ya usado en otro pago no se acepta
    const usado = String(valor(`SELECT nvauchermatricula FROM estudianteprograma WHERE idInscripcion = ${inscrito.idInscripcion}`));
    const repetido = await ajax(page, 'historialpagos.ajax.php', {
      accion: 'actualizarClinica', idPagoClinica: String(idPagoClinica), numeroVoucher: usado, fechaPago: '2026-10-01', monto: '400',
    });
    expect(repetido.success).toBe(false);
    expect(repetido.mensaje).toContain('ya fue registrado');

    // En pantalla: botón editar de la fila de clínica
    const nuevo = unico() + '-08';
    await page.goto('historialpagos');
    await page.locator('#valorBusquedaHistorial').fill(String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${inscrito.estudianteID}`)));
    await page.locator('#btnBuscarHistorial').click();
    const fila = page.locator('tr', { hasText: voucher });
    await fila.locator('.btnEditarPagoHistorial').click();
    const modal = page.locator('#modalEditarPagoHistorial');
    await expect(modal).toBeVisible();
    await modal.locator('#editPagoVoucher_largo').fill(nuevo.split('-')[0]);
    await modal.locator('#editPagoVoucher_corto').fill(nuevo.split('-')[1]);
    await modal.locator('#editPagoMonto').fill('400');
    await modal.locator('button[type="submit"]').click();
    await page.locator('.swal2-confirm').click();
    await expect.poll(() => valor(`SELECT CONCAT_WS('|', NumeroVoucher, Monto) FROM pagoclinica WHERE IdPagoClinica = ${idPagoClinica}`), { timeout: 15_000 })
      .toBe(`${nuevo}|400.00`);
    expect(valor(`SELECT MontoTotal FROM ordenpago op JOIN pagoclinica pc ON pc.IdOrdenPago = op.IdOrdenPago WHERE pc.IdPagoClinica = ${idPagoClinica}`)).toBe('400.00');
  });
});

test.describe('Orden de cuota sin responsable de la firma', () => {
  test('avisa y permite elegir el responsable o generar de todas formas', async ({ page }) => {
    const inscrito = await estudianteInscrito(page);
    page.context().on('page', (nueva) => nueva.close().catch(() => {}));
    await irAMatriculados(page, inscrito.idInscripcion);
    await page.evaluate(() => localStorage.removeItem('opUltimaFirma'));
    await page.evaluate((id) => jQuery(`.btn-gestionar-pagos[data-idinscripcion="${id}"]`).first().trigger('click'), inscrito.idInscripcion);
    const modal = page.locator('#modalInscribirModulo');
    await expect(modal.locator('#opMontoCuota')).toBeVisible({ timeout: 15_000 });
    await modal.locator('#opMontoCuota').fill('500');
    await expect(modal.locator('#opFirma option').nth(1)).toBeAttached({ timeout: 15_000 });
    await modal.locator('#opFirma').selectOption('');

    // Sin firmante: aviso con las dos opciones
    await modal.locator('#opBtnGenerarOrden').click();
    const aviso = page.locator('.swal2-popup');
    await expect(aviso).toContainText('Seleccione el responsable de la firma');
    await aviso.locator('.swal2-confirm').click();
    await expect(modal.locator('#opFirma')).toHaveClass(/is-invalid/);
    expect(valor(`SELECT COUNT(*) FROM ordenpago WHERE idinscripcion = ${inscrito.idInscripcion} AND Observaciones = 'CUOTA PROGRAMA'`)).toBe('0');

    // "Generar de todas formas": pasa al resumen (Firma: sin responsable) y se genera
    await modal.locator('#opBtnGenerarOrden').click();
    await page.locator('.swal2-popup .swal2-cancel').click();
    await expect(page.locator('.swal2-popup')).toContainText('Sin responsable de la firma');
    await page.locator('.swal2-popup .swal2-confirm').click();
    await expect.poll(() => valor(`SELECT COUNT(*) FROM ordenpago WHERE idinscripcion = ${inscrito.idInscripcion} AND Observaciones = 'CUOTA PROGRAMA'`), { timeout: 15_000 })
      .toBe('1');
  });
});

test.describe('Exportar tablas', () => {
  test('Matriculados y Órdenes de pago exportan a Excel y PDF', async ({ page }) => {
    await estudianteInscrito(page);
    await page.goto('matriculados');
    const barra = page.locator('.exportar-barra').first();
    await expect(barra.locator('.exportar-excel')).toBeVisible({ timeout: 15_000 });
    const [excel] = await Promise.all([page.waitForEvent('download'), barra.locator('.exportar-excel').click()]);
    expect(excel.suggestedFilename()).toMatch(/^matriculados-\d{8}\.xlsx$/);
    const [pdf] = await Promise.all([page.waitForEvent('download'), barra.locator('.exportar-pdf').click()]);
    expect(pdf.suggestedFilename()).toMatch(/^matriculados-\d{8}\.pdf$/);

    await page.goto('ordenespago');
    await page.locator('#op_btn_buscar').click();
    const [pdfOrdenes] = await Promise.all([page.waitForEvent('download'), page.locator('#op_exportar_pdf').click()]);
    expect(pdfOrdenes.suggestedFilename()).toMatch(/^ordenes-de-pago-\d{8}\.pdf$/);
  });
});
