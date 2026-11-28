// @ts-check
import { test, expect } from '@playwright/test';
import { valor, ingresar, PROGRAMA_ID } from './ayudantes-proceso.js';

// Buscar por Estudiante: cada estudiante y programa tiene el botón "Situación académica",
// que abre un PDF en hoja carta con todos los módulos del programa.

const conNotas = () => valor(`SELECT c.EstudianteID FROM calificacion c WHERE c.ProgramaId = ${PROGRAMA_ID} AND c.Nota IS NOT NULL LIMIT 1`);

test('el botón abre el PDF de situación académica (hoja carta)', async ({ page }) => {
  const estudianteID = conNotas();
  const ci = String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${estudianteID}`));
  await ingresar(page, 'sec');
  await page.goto('bnotaestudiante');
  await page.locator('#input_filtro_valor').fill(ci);
  await page.locator('#btn_buscar_calificaciones').click();

  const boton = page.locator(`.btn-situacion-academica[href*="estudianteID=${estudianteID}&"]`).first();
  await expect(boton).toBeVisible({ timeout: 15_000 });
  const r = await page.request.get(String(await boton.getAttribute('href')));
  expect(r.status()).toBe(200);
  const pdf = await r.body();
  expect(pdf.subarray(0, 4).toString()).toBe('%PDF');
  // Hoja carta: 612 × 792 puntos
  expect(pdf.toString('latin1')).toMatch(/\/MediaBox \[0\.000+ 0\.000+ 612\.000+ 792\.000+\]/);
});

test('sin inscripción responde 404 y el docente no tiene acceso', async ({ page }) => {
  await ingresar(page, 'adm');
  const r = await page.request.get(`vistas/componentes/situacion-academica-pdf.php?estudianteID=0&programaID=${PROGRAMA_ID}`);
  expect(r.status()).toBe(404);

  await page.context().clearCookies();
  await ingresar(page, 'doc');
  const negado = await page.request.get(`vistas/componentes/situacion-academica-pdf.php?estudianteID=${conNotas()}&programaID=${PROGRAMA_ID}`);
  expect(negado.status()).toBe(403);
});

// La pantalla aparte de Certificados se quitó (2026-11-28): repetía el botón de Buscar por estudiante
test('ya no hay página aparte de Situación académica: está en Buscar por estudiante', async ({ page }) => {
  await ingresar(page, 'adm');
  await page.goto('situacionacademica');
  await expect(page.getByText('PAGINA NO ENCONTRADA')).toBeVisible();
  await expect(page.locator('.kt-menu__nav a[href="situacionacademica"]')).toHaveCount(0);
  // Las pantallas de cada certificado no tienen el botón
  await page.goto('certificadocalificaciones');
  await expect(page.locator('#btn-abrir-situacion, .cert-situacion')).toHaveCount(0);
});
