// @ts-check
import { test, expect } from '@playwright/test';
import { sql, valor, unico, ingresar, ajax, estudianteInscrito, IMAGEN_VOUCHER, PROGRAMA_ID } from './ayudantes-proceso.js';

// Otros certificados "Con orden de pago" (Costos de certificados, migración 49): se cobran
// en Matriculados > Gestión de pagos > Certificados con la misma secuencia que las
// clínicas: orden PENDIENTE (monto = precio del grado) -> PDF -> voucher con foto -> la
// orden queda CONFIRMADA y el pago se registra en documentoemitido (SIN_DOCUMENTO).

const NOMBRE = 'CERTIFICADO CON ORDEN ' + Date.now();
let idCertificado = '';
let idCuenta = '';

test.beforeAll(() => {
  // Cuenta CERTIFICADOS del programa de prueba (se borra al final)
  sql(`INSERT INTO programacuenta (ProgramaID, TipoCuenta, NumeroCuenta, Banco, Principal, Estado)
       VALUES (${PROGRAMA_ID}, 'CERTIFICADOS', '777${String(Date.now()).slice(-6)}', 'PRUEBA', 1, 1)`);
  idCuenta = valor(`SELECT MAX(ProgramaCuentaID) FROM programacuenta WHERE ProgramaID = ${PROGRAMA_ID} AND TipoCuenta = 'CERTIFICADOS'`);
});

test.afterAll(() => {
  if (idCertificado) sql(`UPDATE certificadosindocumento SET Activo = 0 WHERE IdCertificadoSD = ${idCertificado}`);
  if (idCuenta) sql(`DELETE FROM programacuenta WHERE ProgramaCuentaID = ${idCuenta}`);
});

test('orden, voucher y registro del certificado desde Gestión de pagos', async ({ page }) => {
  await ingresar(page, 'adm');
  const alta = await ajax(page, 'certificado.ajax.php', { accion: 'guardarSinDocumento', nombre: NOMBRE, generaOrden: '1', activo: '1' });
  expect(alta.success, alta.mensaje).toBe(true);
  idCertificado = String(alta.id);
  const sd = 'SD' + idCertificado;
  const precios = await ajax(page, 'autoridad.ajax.php', {
    accion: 'guardarCostosCertificados',
    [`costos[${sd}][DIPLOMADO]`]: '150', [`costos[${sd}][ESPECIALIDAD]`]: '150', [`costos[${sd}][MAESTRIA]`]: '150', [`costos[${sd}][DOCTORADO]`]: '150',
  });
  expect(precios.success, precios.mensaje).toBe(true);
  await ajax(page, 'ordenpago.ajax.php', { accion: 'registrarFirmante', nombre: 'FIRMANTE CERTIFICADO PRUEBA' });

  const inscrito = await estudianteInscrito(page);

  // En Registro de documentos no se registra: va con orden de pago
  const directo = await ajax(page, 'certificado.ajax.php', {
    accion: 'registrarSinDocumento', estudianteID: String(inscrito.estudianteID), programaID: String(PROGRAMA_ID),
    idCertificadoSD: idCertificado, vaucher: '1701' + String(unico()).slice(-4), monto: '150', fechaPago: '2026-10-05',
  });
  expect(directo.success).toBe(false);
  expect(directo.mensaje).toContain('orden de pago');

  // La orden se imprime en una pestaña nueva: no hace falta revisarla aquí
  page.context().on('page', (nueva) => nueva.close().catch(() => {}));
  await page.goto('matriculados');
  // Con muchos matriculados la fila puede quedar en otra página de la tabla: se busca por C.I.
  const ci = String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${inscrito.estudianteID}`));
  await page.locator('input[type="search"]').first().fill(ci);
  await expect(page.locator(`.btn-gestionar-pagos[data-idinscripcion="${inscrito.idInscripcion}"]`).first()).toBeAttached({ timeout: 15_000 });
  await page.evaluate((id) => jQuery(`.btn-gestionar-pagos[data-idinscripcion="${id}"]`).first().trigger('click'), inscrito.idInscripcion);
  const modal = page.locator('#modalInscribirModulo');
  await modal.locator('#tab-certificado-link').click();
  await expect(modal.locator('#ceCertificado')).toBeVisible({ timeout: 15_000 });

  // El monto llega con el precio del grado
  await modal.locator('#ceCertificado').selectOption(idCertificado);
  await expect(modal.locator('#ceMonto')).toHaveValue('150.00');
  await expect(modal.locator('#ceCuentaPago')).toHaveValue(idCuenta, { timeout: 10_000 });
  await expect(modal.locator('#ceFirma option')).not.toHaveCount(1, { timeout: 10_000 });
  await modal.locator('#ceFirma').selectOption({ index: 1 });
  await modal.locator('#ceBtnGenerarOrden').click();
  const resumen = page.locator('.swal2-popup.vc-confirmar');
  await expect(resumen).toContainText(NOMBRE);
  await expect(resumen).toContainText('Bs. 150.00');
  await resumen.locator('.swal2-confirm').click();
  await expect.poll(() => valor(`SELECT COUNT(*) FROM ordenpago op JOIN ordenpagocertificado opc ON opc.IdOrdenPago = op.IdOrdenPago
      WHERE op.idinscripcion = ${inscrito.idInscripcion} AND op.Observaciones = 'CERTIFICADO' AND op.Estado = 'PENDIENTE' AND opc.IdCertificadoSD = ${idCertificado}`), { timeout: 15_000 })
    .toBe('1');
  const idOrden = valor(`SELECT IdOrdenPago FROM ordenpago WHERE idinscripcion = ${inscrito.idInscripcion} AND Observaciones = 'CERTIFICADO' AND Estado = 'PENDIENTE'`);

  // PDF oficial de la orden
  const pdf = await page.request.get(`vistas/componentes/orden-pago-pdf.php?idordenpago=${idOrden}`);
  expect(pdf.headers()['content-type']).toContain('pdf');

  // Voucher: valida la orden y registra el certificado
  await expect(page.locator('.swal2-popup')).toHaveCount(0, { timeout: 10_000 });
  await expect(modal.locator('#ceBtnGuardarPago')).toBeVisible({ timeout: 15_000 });
  const voucher = unico() + '-08';
  await modal.locator('#ceNumeroVoucher_largo').fill(voucher);
  await modal.locator('#ceFotoVoucher').setInputFiles(IMAGEN_VOUCHER);
  await page.locator('#capturaRecorteSinCambios').click();
  await expect(page.locator('#modalCapturaRecorte')).toBeHidden();
  await modal.locator('#ceBtnGuardarPago').click();
  const confirmar = page.locator('.swal2-popup.vc-confirmar');
  await expect(confirmar).toContainText(voucher);
  await confirmar.locator('.swal2-confirm').click();
  await expect.poll(() => valor(`SELECT Estado FROM ordenpago WHERE IdOrdenPago = ${idOrden}`), { timeout: 15_000 }).toBe('CONFIRMADO');
  expect(valor(`SELECT CONCAT(TipoDocumento, '|', IdCertificadoSD, '|', ProgramaID, '|', Monto) FROM documentoemitido WHERE NumeroVaucher = '${voucher}'`))
    .toBe(`SIN_DOCUMENTO|${idCertificado}|${PROGRAMA_ID}|150.00`);

  // Historial de la pestaña con el voucher y su foto
  const historial = modal.locator('#tablaCertificadosBody');
  await expect(historial).toContainText(voucher, { timeout: 15_000 });
  await expect(historial.locator('.ce-ver-foto')).toHaveCount(1);

  // El voucher queda usado en todo el sistema
  const otraVez = await ajax(page, 'pagoclinica.ajax.php', {
    accion: 'registrarPago', idinscripcion: String(inscrito.idInscripcion), fechaPago: '2026-10-05', numeroVoucher: voucher,
  }, { fotoVoucher: IMAGEN_VOUCHER });
  expect(otraVez.success).toBe(false);
});

test('cada certificado usa su propia cuenta del programa; si no hay, la de CERTIFICADOS', async ({ page }) => {
  await ingresar(page, 'adm');
  const u = unico();
  const propio = (await ajax(page, 'certificado.ajax.php', { accion: 'guardarSinDocumento', nombre: 'CUENTA PROPIA ' + u, generaOrden: '1', activo: '1' })).id;
  const sinCuenta = (await ajax(page, 'certificado.ajax.php', { accion: 'guardarSinDocumento', nombre: 'SIN CUENTA ' + u, generaOrden: '1', activo: '1' })).id;
  // Cuenta registrada a mano en Programas, escrita sin espacios (como PROBIBLIOTECA)
  const numeroPropio = '81' + String(u).slice(-6);
  sql(`INSERT INTO programacuenta (ProgramaID, TipoCuenta, NumeroCuenta, Banco, Principal, Estado)
       VALUES (${PROGRAMA_ID}, 'CUENTAPROPIA${u}', '${numeroPropio}', 'PRUEBA', 1, 1)`);
  const idPropia = valor(`SELECT ProgramaCuentaID FROM programacuenta WHERE NumeroCuenta = '${numeroPropio}'`);
  sql(`INSERT INTO programacuenta (ProgramaID, TipoCuenta, NumeroCuenta, Banco, Principal, Estado)
       VALUES (${PROGRAMA_ID}, 'CERTIFICADOS', '82${String(u).slice(-6)}', 'PRUEBA', 1, 1)`);
  const idGeneral = valor(`SELECT MAX(ProgramaCuentaID) FROM programacuenta WHERE ProgramaID = ${PROGRAMA_ID} AND TipoCuenta = 'CERTIFICADOS'`);

  // En Programas > Cuentas, los certificados con orden se sugieren como tipo de cuenta
  const tipos = await page.request.post('ajax/programacuenta.ajax.php', { form: { accion: 'listarTiposHtml' } });
  expect(await tipos.text()).toContain('SIN CUENTA ' + u);

  const inscrito = await estudianteInscrito(page);
  await page.goto('matriculados');
  const ci = String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${inscrito.estudianteID}`));
  await page.locator('input[type="search"]').first().fill(ci);
  await expect(page.locator(`.btn-gestionar-pagos[data-idinscripcion="${inscrito.idInscripcion}"]`).first()).toBeAttached({ timeout: 15_000 });
  await page.evaluate((id) => jQuery(`.btn-gestionar-pagos[data-idinscripcion="${id}"]`).first().trigger('click'), inscrito.idInscripcion);
  const modal = page.locator('#modalInscribirModulo');
  await modal.locator('#tab-certificado-link').click();
  await expect(modal.locator('#ceCertificado')).toBeVisible({ timeout: 15_000 });

  await modal.locator('#ceCertificado').selectOption(String(propio));
  await expect(modal.locator('#ceCuentaPago')).toHaveValue(idPropia, { timeout: 10_000 });
  await expect(modal.locator('#ceAyudaCuenta')).toContainText('de este programa');
  await modal.locator('#ceCertificado').selectOption(String(sinCuenta));
  await expect(modal.locator('#ceCuentaPago')).toHaveValue(idGeneral, { timeout: 10_000 });
  await expect(modal.locator('#ceAyudaCuenta')).toContainText('se usa la de CERTIFICADOS');

  // El servidor no acepta la cuenta propia de otro certificado
  const base = { accion: 'registrarOrden', estudianteID: String(inscrito.estudianteID), idinscripcion: String(inscrito.idInscripcion),
    programaID: String(PROGRAMA_ID), montoTotal: '10', firma: 'PRUEBA', nombreFactura: 'PRUEBA', nitCiFactura: '1' };
  const mal = await ajax(page, 'pagocertificado.ajax.php', { ...base, idCertificadoSD: String(sinCuenta), programaCuentaID: idPropia });
  expect(mal.success).toBe(false);
  expect(mal.mensaje).toContain('no es válida');

  sql(`DELETE FROM programacuenta WHERE ProgramaCuentaID IN (${idPropia}, ${idGeneral})`);
  sql(`UPDATE certificadosindocumento SET Activo = 0 WHERE IdCertificadoSD IN (${propio}, ${sinCuenta})`);
});
