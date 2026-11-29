// @ts-check
import { test, expect } from '@playwright/test';
import { valor, ingresar, estudianteInscrito, PROGRAMA_ID } from './ayudantes-proceso.js';

// Certificados (2026-11-28): una sola entrada en el menú (Registro de documentos). Se busca al
// estudiante una vez y "Emitir certificado" abre la pantalla de ese tipo con el estudiante ya
// elegido y la ventana "Nuevo certificado" abierta; "Volver a Certificados" regresa con él.

test('Emitir certificado lleva al estudiante elegido y se puede volver con él', async ({ page }) => {
  await ingresar(page, 'adm');
  const { estudianteID } = await estudianteInscrito(page);
  const ci = String(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${estudianteID}`));
  const inscripcion = `${estudianteID}-${PROGRAMA_ID}`;

  // En el menú solo está "Certificados", no cada tipo
  await page.goto('panel');
  await expect(page.locator('#kt_aside_menu a[href="registrodocumentos"]')).toHaveText(/Certificados/);
  await expect(page.locator('#kt_aside_menu a[href^="certificado"]')).toHaveCount(0);

  await page.goto(`registrodocumentos?ci=${encodeURIComponent(ci)}&inscripcion=${inscripcion}`);
  await expect(page.locator('#rd-estudiante')).toBeVisible({ timeout: 15_000 });
  const enlace = page.locator('[data-pagina-certificado="certificadorevision"]');
  await expect(enlace).toHaveAttribute('href', `certificadorevision?ci=${encodeURIComponent(ci)}&inscripcion=${inscripcion}&nuevo=1`);

  await page.locator('.rd-ir-certificado summary').click();
  await enlace.click();
  await expect(page).toHaveURL(/certificadorevision/);
  await expect(page.locator('#cert-elegido')).toContainText(ci, { timeout: 15_000 });
  await expect(page.locator('#select-inscripcion')).toHaveValue(String(estudianteID));
  await expect(page.locator('#cert-ventana-nuevo')).toHaveClass(/abierta/, { timeout: 15_000 });
  // La dirección ya no pide abrir la ventana (al recargar solo vuelve el estudiante)
  expect(page.url()).not.toContain('nuevo=1');
  // El menú marca "Certificados" como la opción actual
  await expect(page.locator('#kt_aside_menu .kt-menu__item--active a[href="registrodocumentos"]')).toHaveCount(1);

  await expect(page.locator('#cert-volver')).toHaveAttribute('href', new RegExp(`registrodocumentos\\?ci=.+&inscripcion=${inscripcion}`));
});
