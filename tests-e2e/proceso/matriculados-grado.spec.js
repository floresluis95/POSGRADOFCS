// @ts-check
import { test, expect } from '@playwright/test';
import { valor, ingresar, estudianteInscrito, PROGRAMA_ID } from './ayudantes-proceso.js';

// Matriculados: filtro por grado académico (acota la tabla y la lista de programas).

test('el filtro de grado académico acota la tabla y los programas', async ({ page }) => {
  await ingresar(page, 'adm');
  await estudianteInscrito(page);
  const grado = valor(`SELECT GradoAcademico FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`);
  const activosDelGrado = Number(valor(`SELECT COUNT(*) FROM estudianteprograma ep INNER JOIN programa p ON p.ProgramaID = ep.ProgramaID
                                        WHERE ep.Estado = 'ACTIVO' AND p.GradoAcademico = '${grado}'`));

  await page.goto('matriculados');
  await expect(page.locator('#selectGradoFiltro option', { hasText: String(grado) })).toHaveCount(1);

  // Al elegir el grado: la tabla tiene solo sus matriculados activos
  const respuesta = page.waitForResponse((r) => r.url().includes('inscripcionmodulo.ajax.php') && (r.request().postData() || '').includes('gradoFiltro'));
  await page.evaluate((g) => window.jQuery('#selectGradoFiltro').val(g).trigger('change'), grado);
  await respuesta;
  await expect(page.locator('#tablaMatriculados_info')).toContainText(`de ${activosDelGrado} estudiantes`, { timeout: 15_000 });

  // La lista de programas muestra solo los de ese grado (más "Todos")
  const programasDelGrado = Number(valor(`SELECT COUNT(*) FROM programa WHERE Estado = 1 AND GradoAcademico = '${grado}'`));
  const opciones = await page.locator('#selectProgramaFiltro option').count();
  expect(opciones - 1).toBeLessThanOrEqual(programasDelGrado);
  expect(await page.locator('#selectProgramaFiltro option[data-grado]').evaluateAll((os, g) => os.every((o) => o.getAttribute('data-grado') === g), grado)).toBe(true);

  // Limpiar filtros vuelve a todos los grados y programas
  await page.locator('#btnLimpiarFiltro').click();
  await expect(page.locator('#selectGradoFiltro')).toHaveValue('');
  expect(await page.locator('#selectProgramaFiltro option').count()).toBeGreaterThanOrEqual(opciones);
});

// Filtros a la vista: Sede, Grado, Programa y Estado (sede y grado a la vista desde el
// 2026-12-01). Requisitos y Titulación van en "Más filtros" (plegado); el número del
// botón avisa cuántos están en uso (2026-11-28).
test('Más filtros: pliega los poco usados y cuenta los que están en uso', async ({ page }) => {
  await ingresar(page, 'adm');
  await page.goto('matriculados');
  for (const filtro of ['sede', 'grado', 'programa', 'estado']) {
    await expect(page.locator(`.mt-filtro-${filtro}`)).toBeVisible();
  }
  await expect(page.locator('.mt-filtro-requisitos')).toBeHidden();
  await expect(page.locator('#mtFiltrosActivos')).toBeHidden();

  await page.locator('#btnMasFiltros').click();
  await expect(page.locator('#btnMasFiltros')).toHaveAttribute('aria-expanded', 'true');
  for (const filtro of ['requisitos', 'titulacion']) {
    await expect(page.locator(`.mt-filtro-${filtro}`)).toBeVisible();
  }

  await page.evaluate(() => window.jQuery('#selectRequisitosFiltro').val('INCOMPLETOS').trigger('change'));
  await expect(page.locator('#mtFiltrosActivos')).toHaveText('1');
  // Plegado, el número sigue a la vista
  await page.locator('#btnMasFiltros').click();
  await expect(page.locator('.mt-filtro-requisitos')).toBeHidden();
  await expect(page.locator('#mtFiltrosActivos')).toHaveText('1');

  await page.locator('#btnLimpiarFiltro').click();
  await expect(page.locator('#mtFiltrosActivos')).toBeHidden();
});

test('el filtro de sede acota la lista de programas', async ({ page }) => {
  await ingresar(page, 'adm');
  const sede = String(valor(`SELECT Sede FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
  await page.goto('matriculados');
  const total = await page.locator('#selectProgramaFiltro option').count();

  await page.evaluate((s) => window.jQuery('#selectSedeFiltro').val(s).trigger('change'), sede);
  const deLaSede = Number(valor(`SELECT COUNT(*) FROM programa WHERE Estado = 1 AND Sede = '${sede}'`));
  await expect(page.locator('#selectProgramaFiltro option')).toHaveCount(deLaSede + 1);
  expect(await page.locator('#selectProgramaFiltro option[data-sede]').evaluateAll((os, s) => os.every((o) => o.getAttribute('data-sede') === s), sede)).toBe(true);

  await page.locator('#btnLimpiarFiltro').click();
  await expect(page.locator('#selectSedeFiltro')).toHaveValue('');
  await expect(page.locator('#selectProgramaFiltro option')).toHaveCount(total);
});
