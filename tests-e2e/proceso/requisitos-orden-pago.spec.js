// @ts-check
import { test, expect } from '@playwright/test';
import { sql, valor, unico, ingresar, ajax, estudianteInscrito, IMAGEN_VOUCHER, PROGRAMA_ID } from './ayudantes-proceso.js';

// Requisitos que se cobran con orden de pago (migración 50): al crear un requisito se
// pregunta si se cobra; si sí, queda ligado a un "otro certificado" de Costos de
// certificados (precio por grado) y se cobra en Gestión de pagos > Certificados. Al
// validar el voucher, el requisito queda entregado solo. Se puede eliminar un requisito
// que ningún estudiante entregó ni pagó.

test('crear con la pregunta del cobro, ir a sus precios y eliminarlo', async ({ page, browser }) => {
  await ingresar(page, 'adm');
  const nombre = 'Req con cobro ' + unico();
  await page.goto('requisitos');
  await page.locator('#btnNuevoRequisito').click();
  await page.locator('#reqNombre').fill(nombre);
  await expect(page.locator('#reqCobroGrupo')).toBeHidden(); // al crear se pregunta al guardar
  await page.locator('#btnGuardarRequisito').click();
  const pregunta = page.locator('.swal2-popup');
  await expect(pregunta).toContainText('¿Se generará orden de pago?');
  await pregunta.locator('.swal2-confirm').click();
  const listo = page.locator('.swal2-popup');
  await expect(listo).toContainText('precio para cada grado');

  const idReq = valor(`SELECT IdRequisito FROM requisito WHERE Nombre = '${nombre}'`);
  const idCert = valor(`SELECT IdCertificadoSD FROM requisito WHERE IdRequisito = ${idReq}`);
  expect(valor(`SELECT CONCAT(Nombre, '|', GeneraOrden, '|', Activo) FROM certificadosindocumento WHERE IdCertificadoSD = ${idCert}`))
    .toBe(nombre.toUpperCase() + '|1|1');

  // "Ir a poner precios": Costos de certificados con la edición activa y su fila a la vista
  await listo.locator('.swal2-confirm').click();
  await expect(page).toHaveURL(new RegExp('costoscertificados\\?sd=' + idCert));
  const fila = page.locator(`#cuerpoCostos tr[data-fila="SD${idCert}"]`);
  await expect(fila).toBeVisible({ timeout: 15_000 });
  await expect(fila.locator('.costo-certificado').first()).toBeEnabled();
  await expect(fila).toContainText('Requisito de matrícula');
  // En la lista de otros certificados se edita desde Requisitos; Eliminar sí (nadie lo tiene)
  const enLista = page.locator('#tabla-sd-catalogo tr', { hasText: nombre.toUpperCase() });
  await expect(enLista.locator('a[href="requisitos"]')).toBeAttached();
  await expect(enLista.locator('[data-editar-sd]')).toHaveCount(0);
  await expect(enLista.locator('[data-eliminar-sd]')).toBeVisible();
  await expect(fila.locator('.cc-eliminar-fila')).toBeVisible();

  // En el catálogo: cobro con enlace a precios y botón Eliminar (nadie lo tiene)
  await page.goto('requisitos');
  await page.locator('#buscadorRequisitos').fill(nombre);
  const filaReq = page.locator('#tablaCatalogoRequisitos tr', { hasText: nombre });
  await expect(filaReq).toContainText('Orden de pago');
  await expect(filaReq.locator(`a[href="costoscertificados?sd=${idCert}"]`)).toBeVisible();

  // Editar: el selector de cobro aparece y "Automático" queda bloqueado con cobro
  await filaReq.locator('.btn-editar-req').click();
  await expect(page.locator('#reqCobro')).toHaveValue('1');
  await expect(page.locator('#reqAutomatico')).toBeDisabled();
  await page.locator('#reqCobro').selectOption('0');
  await expect(page.locator('#reqAutomatico')).toBeEnabled();
  await page.locator('#modalRequisito [data-dismiss="modal"]').first().click();

  // La Secretaría no puede borrar del catálogo
  const sec = await browser.newPage();
  await ingresar(sec, 'sec');
  expect((await ajax(sec, 'requisito.ajax.php', { accion: 'eliminarCatalogo', idRequisito: String(idReq) })).success).toBe(false);
  await sec.close();

  await filaReq.locator('.btn-eliminar-req').click();
  await expect(page.locator('.swal2-popup')).toContainText('Costos de certificados');
  await page.locator('.swal2-confirm').click();
  await expect(filaReq).toHaveCount(0, { timeout: 15_000 });
  expect(valor(`SELECT COUNT(*) FROM requisito WHERE IdRequisito = ${idReq}`)).toBe('0');
  expect(valor(`SELECT COUNT(*) FROM certificadosindocumento WHERE IdCertificadoSD = ${idCert}`)).toBe('0');
});

test('"No, solo se entrega" crea el requisito sin cobro', async ({ page }) => {
  await ingresar(page, 'adm');
  const nombre = 'Req sin cobro ' + unico();
  await page.goto('requisitos');
  await page.locator('#btnNuevoRequisito').click();
  await page.locator('#reqNombre').fill(nombre);
  await page.locator('#btnGuardarRequisito').click();
  await page.locator('.swal2-popup .swal2-cancel').click();
  await expect.poll(() => valor(`SELECT COUNT(*) FROM requisito WHERE Nombre = '${nombre}' AND IdCertificadoSD IS NULL`), { timeout: 10_000 }).toBe('1');
  sql(`DELETE FROM requisito WHERE Nombre = '${nombre}'`);
});

test('desde el checklist: generar la orden, pagarla y el requisito queda entregado', async ({ page }) => {
  await ingresar(page, 'adm');
  const nombre = 'Req pagado ' + unico();
  const alta = await ajax(page, 'requisito.ajax.php', { accion: 'guardarCatalogo', idRequisito: '0', nombre, obligatorio: '1', automatico: '0', orden: '', conOrden: '1' });
  expect(alta.success, alta.mensaje).toBe(true);
  const idCert = String(alta.idCertificadoSD);
  const sd = 'SD' + idCert;
  await ajax(page, 'autoridad.ajax.php', {
    accion: 'guardarCostosCertificados',
    [`costos[${sd}][DIPLOMADO]`]: '120', [`costos[${sd}][ESPECIALIDAD]`]: '120', [`costos[${sd}][MAESTRIA]`]: '120', [`costos[${sd}][DOCTORADO]`]: '120',
  });
  sql(`INSERT INTO programacuenta (ProgramaID, TipoCuenta, NumeroCuenta, Banco, Principal, Estado)
       VALUES (${PROGRAMA_ID}, 'CERTIFICADOS', '778${String(Date.now()).slice(-6)}', 'PRUEBA', 1, 1)`);
  const idCuenta = valor(`SELECT MAX(ProgramaCuentaID) FROM programacuenta WHERE ProgramaID = ${PROGRAMA_ID} AND TipoCuenta = 'CERTIFICADOS'`);
  await ajax(page, 'ordenpago.ajax.php', { accion: 'registrarFirmante', nombre: 'FIRMANTE REQUISITO PRUEBA' });

  const inscrito = await estudianteInscrito(page);
  page.context().on('page', (nueva) => nueva.close().catch(() => {}));
  await page.goto('matriculados');
  const ci = String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${inscrito.estudianteID}`));
  await page.locator('input[type="search"]').first().fill(ci);
  const botonReq = page.locator(`.btn-requisitos[data-idinscripcion="${inscrito.idInscripcion}"]`).first();
  await expect(botonReq).toBeVisible({ timeout: 15_000 });
  await botonReq.click();

  const item = page.locator('#rqLista .rq-item', { hasText: nombre });
  await expect(item.locator('.rq-orden')).toContainText('Generar orden de pago', { timeout: 15_000 });
  await item.locator('.rq-orden').click();

  // Se abre Gestión de pagos en la pestaña Certificados, con el certificado ya elegido
  const modal = page.locator('#modalInscribirModulo');
  await expect(modal.locator('#ceCertificado')).toBeVisible({ timeout: 15_000 });
  await expect(modal.locator('#ceCertificado')).toHaveValue(idCert);
  await expect(modal.locator('#ceMonto')).toHaveValue('120.00');
  await expect(modal.locator('#ceCuentaPago')).toHaveValue(idCuenta, { timeout: 10_000 });
  await expect(modal.locator('#ceFirma option')).not.toHaveCount(1, { timeout: 10_000 });
  await modal.locator('#ceFirma').selectOption({ index: 1 });
  await modal.locator('#ceBtnGenerarOrden').click();
  await page.locator('.swal2-popup.vc-confirmar .swal2-confirm').click();

  await expect(page.locator('.swal2-popup')).toHaveCount(0, { timeout: 10_000 });
  await expect(modal.locator('#ceBtnGuardarPago')).toBeVisible({ timeout: 15_000 });
  const voucher = unico() + '-09';
  await modal.locator('#ceNumeroVoucher_largo').fill(voucher);
  await modal.locator('#ceFotoVoucher').setInputFiles(IMAGEN_VOUCHER);
  await page.locator('#capturaRecorteSinCambios').click();
  await expect(page.locator('#modalCapturaRecorte')).toBeHidden();
  await modal.locator('#ceBtnGuardarPago').click();
  await page.locator('.swal2-popup.vc-confirmar .swal2-confirm').click();

  // El requisito queda entregado con la fecha del pago y el voucher
  await expect.poll(() => valor(`SELECT CONCAT(ri.Entregado, '|', ri.Observacion) FROM requisitoinscripcion ri
      INNER JOIN requisito r ON r.IdRequisito = ri.IdRequisito
      WHERE ri.idInscripcion = ${inscrito.idInscripcion} AND r.IdCertificadoSD = ${idCert}`), { timeout: 15_000 })
    .toBe('1|Pagado con orden de pago, voucher N° ' + voucher);

  // Ya no se puede eliminar del catálogo
  const borrar = await ajax(page, 'requisito.ajax.php', { accion: 'eliminarCatalogo', idRequisito: String(alta.id) });
  expect(borrar.success).toBe(false);

  // Limpieza: deja de pedirse (no se borra: ya tiene un pago)
  await ajax(page, 'requisito.ajax.php', { accion: 'estadoCatalogo', idRequisito: String(alta.id), estado: '0' });
  expect(valor(`SELECT Activo FROM certificadosindocumento WHERE IdCertificadoSD = ${idCert}`)).toBe('0');
  sql(`DELETE FROM programacuenta WHERE ProgramaCuentaID = ${idCuenta}`);
});

test('Costos de certificados: papelera en el tarifario, nombres en MAYÚSCULAS y borrar el de un requisito', async ({ page }) => {
  await ingresar(page, 'adm');
  const nombre = 'Req desde costos ' + unico();
  const alta = await ajax(page, 'requisito.ajax.php', { accion: 'guardarCatalogo', idRequisito: '0', nombre, obligatorio: '1', automatico: '0', orden: '', conOrden: '1' });
  const idCert = String(alta.idCertificadoSD);

  await page.goto('costoscertificados');
  // Tipos fijos en MAYÚSCULAS como los demás
  await expect(page.locator('#cuerpoCostos tr[data-fila="CALIFICACIONES"] td.cc-tipo strong')).toHaveText('CERTIFICADO DE CALIFICACIONES', { timeout: 15_000 });
  const fila = page.locator(`#cuerpoCostos tr[data-fila="SD${idCert}"]`);
  // Con la edición bloqueada la papelera no se ve
  await expect(fila.locator('.cc-eliminar-fila')).toBeHidden();
  await expect(page.locator('#textoModo')).toContainText('eliminar');
  await page.locator('#btnModoEdicion').click();
  await fila.locator('.cc-eliminar-fila').click();
  await expect(page.locator('.swal2-popup')).toContainText('requisito de matrícula');
  await page.locator('.swal2-confirm').click();
  await expect(fila).toHaveCount(0, { timeout: 15_000 });
  expect(valor(`SELECT COUNT(*) FROM requisito WHERE IdRequisito = ${alta.id}`)).toBe('0');
  expect(valor(`SELECT COUNT(*) FROM certificadosindocumento WHERE IdCertificadoSD = ${idCert}`)).toBe('0');

  // Si el requisito ya lo entregó alguien, no se borra (aunque se envíe a mano)
  const otro = await ajax(page, 'requisito.ajax.php', { accion: 'guardarCatalogo', idRequisito: '0', nombre: nombre + ' B', obligatorio: '1', automatico: '0', orden: '', conOrden: '1' });
  const idIns = valor(`SELECT MIN(idInscripcion) FROM estudianteprograma`);
  sql(`INSERT INTO requisitoinscripcion (idInscripcion, IdRequisito, Entregado, FechaEntrega) VALUES (${idIns}, ${otro.id}, 1, '2026-12-01')`);
  const forzado = await ajax(page, 'certificado.ajax.php', { accion: 'eliminarSinDocumento', id: String(otro.idCertificadoSD) });
  expect(forzado.success).toBe(false);
  expect(forzado.mensaje).toContain('entregó');
  sql(`DELETE FROM requisitoinscripcion WHERE IdRequisito = ${otro.id}`);
  await ajax(page, 'requisito.ajax.php', { accion: 'eliminarCatalogo', idRequisito: String(otro.id) });
});