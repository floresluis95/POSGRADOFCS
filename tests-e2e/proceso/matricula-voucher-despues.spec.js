// @ts-check
import { test, expect } from '@playwright/test';
import {
  valor, unico, ingresar, ajax, registrarEstudiante, preregistrar, ordenPendiente,
  generarOrdenCuota, IMAGEN_VOUCHER, PROGRAMA_ID,
} from './ayudantes-proceso.js';

// Inscripción > "No trajo el voucher: inscribir y registrarlo después" (2026-12-18):
// el estudiante queda inscrito (con su plan) para generar sus órdenes de cuota; la
// matrícula queda "POR VALIDAR" (montoPagado 0, orden EXTRAVIADO) y el voucher se registra
// después buscándolo en Inscripción.

const inscribirSinVoucher = (page, idOrden) => ajax(page, 'ordenpago.ajax.php', {
  accion: 'validarVoucherMatricula', idOrdenPago: String(idOrden), matriculaDespues: '1',
  fechaInscripcion: new Date().toLocaleDateString('sv-SE'),
});

test.describe('Matrícula: inscribir y registrar el voucher después', () => {
  test.beforeEach(async ({ page }) => {
    await ingresar(page, 'adm');
  });

  test('queda inscrito sin voucher, se le genera la cuota y después se registra el voucher', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID);
    const idOrden = ordenPendiente(estudianteID);
    expect(idOrden).not.toBeNull();
    const matricula = valor(`SELECT MontoFinal FROM ordenpago WHERE IdOrdenPago = ${idOrden}`);

    const r = await inscribirSinVoucher(page, idOrden);
    expect(r.success, r.mensaje).toBe(true);
    const idInscripcion = valor(`SELECT idInscripcion FROM estudianteprograma WHERE EstudianteID = ${estudianteID} AND ProgramaID = ${PROGRAMA_ID}`);
    expect(valor(`SELECT CONCAT_WS('|', nvauchermatricula, montoPagado) FROM estudianteprograma WHERE idInscripcion = ${idInscripcion}`)).toBe('POR VALIDAR|0.00');
    expect(valor(`SELECT CONCAT_WS('|', Estado, idInscripcion) FROM ordenpago WHERE IdOrdenPago = ${idOrden}`)).toBe(`EXTRAVIADO|${idInscripcion}`);
    expect(valor(`SELECT COUNT(*) FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`)).toBe('1');

    // Ya se le puede generar la orden de la primera cuota
    const cuota = await generarOrdenCuota(page, { estudianteID, idInscripcion }, valor(`SELECT MontoCuota FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`));
    expect(cuota.success, cuota.mensaje).toBe(true);

    // En Inscripción aparece como "por validar"
    const ci = valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${estudianteID}`);
    const busqueda = await ajax(page, 'ordenpago.ajax.php', { accion: 'buscarPreregistrosPendientes', termino: ci });
    const fila = (busqueda.resultados || []).find((x) => String(x.IdOrdenPago) === String(idOrden));
    expect(fila, 'debe salir en la búsqueda de Inscripción').toBeTruthy();
    expect(String(fila.PorValidar)).toBe('1');

    // Sin foto no se registra
    const sinFoto = await ajax(page, 'ordenpago.ajax.php', { accion: 'registrarVoucherMatriculaPendiente', idOrdenPago: String(idOrden), numeroVoucher: unico() + '-01' });
    expect(sinFoto.success).toBe(false);

    const voucher = unico() + '-01';
    const reg = await ajax(page, 'ordenpago.ajax.php', {
      accion: 'registrarVoucherMatriculaPendiente', idOrdenPago: String(idOrden), numeroVoucher: voucher,
    }, { fotoVoucher: IMAGEN_VOUCHER });
    expect(reg.success, reg.mensaje).toBe(true);
    expect(valor(`SELECT CONCAT_WS('|', nvauchermatricula, montoPagado, foto IS NOT NULL) FROM estudianteprograma WHERE idInscripcion = ${idInscripcion}`))
      .toBe(`${voucher}|${matricula}|1`);
    expect(valor(`SELECT Estado FROM ordenpago WHERE IdOrdenPago = ${idOrden}`)).toBe('CONFIRMADO');

    // Ya no sale en Inscripción y no se puede registrar dos veces
    const otra = await ajax(page, 'ordenpago.ajax.php', { accion: 'registrarVoucherMatriculaPendiente', idOrdenPago: String(idOrden), numeroVoucher: unico() + '-02' }, { fotoVoucher: IMAGEN_VOUCHER });
    expect(otra.success).toBe(false);
  });

  test('al contado no se puede dejar el voucher para después', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, { tipoPagoCodigo: 'CONTADO' });
    const r = await inscribirSinVoucher(page, ordenPendiente(estudianteID));
    expect(r.success).toBe(false);
    expect(r.mensaje).toContain('Al contado');
  });

  test('en pantalla: la casilla oculta el voucher y cambia el botón', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID);
    const idOrden = ordenPendiente(estudianteID);
    await page.goto(`inscripcion?orden=${idOrden}`);
    await expect(page.locator('#modalValidarVoucher')).toBeVisible();
    await expect(page.locator('#grupoMatriculaDespues')).toBeVisible();
    await page.locator('label[for="chkMatriculaDespues"]').click();
    await expect(page.locator('#grupoVoucherNumero')).toBeHidden();
    await expect(page.locator('#grupoVoucherFoto')).toBeHidden();
    await expect(page.locator('#avisoMatriculaDespues')).toBeVisible();
    await expect(page.locator('#btnInscribir')).toHaveText('Inscribir sin voucher');
    await page.screenshot({ path: 'test-results/matricula-voucher-despues.png' });
    await page.locator('#btnInscribir').click();
    await page.locator('.swal-button--confirm').click();
    await expect(page).toHaveURL(/matriculados/, { timeout: 15000 });
    expect(valor(`SELECT nvauchermatricula FROM estudianteprograma WHERE EstudianteID = ${estudianteID} AND ProgramaID = ${PROGRAMA_ID}`)).toBe('POR VALIDAR');

    // Después: en Inscripción se abre como "Registrar voucher de matrícula"
    await page.goto('inscripcion');
    await page.locator('#buscarTermino').fill(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${estudianteID}`));
    await page.locator('#btnBuscarPreregistro').click();
    await expect(page.locator('.in-chip-por-validar').first()).toBeVisible();
    await page.locator('.btn-seleccionar-preregistro[data-porvalidar="1"]').first().click();
    await expect(page.locator('#tituloValidarVoucher')).toHaveText('Registrar voucher de matrícula');
    await expect(page.locator('#grupoMatriculaDespues')).toBeHidden();
    await expect(page.locator('#grupoVoucherNumero')).toBeVisible();
    await expect(page.locator('#btnInscribir')).toHaveText('Registrar voucher');
    await page.waitForTimeout(700); // termina de abrirse la ventana
    await page.screenshot({ path: 'test-results/matricula-registrar-despues.png' });
  });
});
