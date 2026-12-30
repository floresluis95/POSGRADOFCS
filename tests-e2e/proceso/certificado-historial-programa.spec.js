// @ts-check
import { test, expect } from '@playwright/test';
import { sql, valor, ingresar, estudianteInscrito, PROGRAMA_ID, abrirNuevoCertificado } from './ayudantes-proceso.js';

// Historial Académico: el programa va sin el grado ("ESPECIALIDAD DE ..."), que sale en Nivel.
test('el programa sale sin el grado y el PDF se genera', async ({ page }) => {
  await ingresar(page, 'adm');
  const { estudianteID } = await estudianteInscrito(page);
  sql(`INSERT INTO calificacion (EstudianteID, ProgramaId, Idmodulo, Nota, estado, FechaRegistro)
       SELECT ${estudianteID}, ${PROGRAMA_ID}, Idmodulo, 85, 'APROBADO', CURDATE()
       FROM modulos WHERE ProgramaId = ${PROGRAMA_ID} ORDER BY Idmodulo LIMIT 4`);
  const programa = String(valor(`SELECT NombrePrograma FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
  const sinGrado = programa.replace(/^(ESPECIALIDAD|MAESTR[IÍ]A) (DE|EN) /, '');

  await page.goto('certificadohistorialacademico');
  await page.locator('#cert-termino').fill(String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${estudianteID}`)));
  await abrirNuevoCertificado(page, '#dato-programa');
  await expect(page.locator('#dato-programa')).toHaveText(sinGrado);

  // Reimpresión de uno anterior: llega con el nombre completo y el PDF le quita el grado
  const pdf = await page.request.post('tcpdf/pdf/certificado-historial-academico-pdf.php', { form: {
    estudianteID: String(estudianteID), programaID: String(PROGRAMA_ID), nombre: 'PRUEBA HISTORIAL', programa,
    nivel: 'ESPECIALIDAD', vaucher: '', fecha: '2026-12-30', completo: '1' } });
  expect(pdf.headers()['content-type']).toContain('application/pdf');
  await test.info().attach('historial', { body: await pdf.body(), contentType: 'application/pdf' });
});
