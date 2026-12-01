// @ts-check
import { test, expect } from '@playwright/test';
import { valor, ingresar } from './ayudantes-proceso.js';

// Programas: el filtro "Programa" se llena con los nombres del grado y la sede
// elegidos; al elegir uno se ven solo ese programa y sus versiones.

test('el filtro Programa sigue al grado y la sede y filtra la lista', async ({ page }) => {
  const fila = String(valor(`SELECT CONCAT(NombrePrograma, '|', GradoAcademico, '|', Sede) FROM programa WHERE Estado = 1 ORDER BY ProgramaID LIMIT 1`)).split('|');
  const [nombre, grado, sede] = fila;
  const otroGrado = String(valor(`SELECT IFNULL(MAX(g), '') FROM (SELECT 'DIPLOMADO' g UNION SELECT 'ESPECIALIDAD' UNION SELECT 'MAESTRIA' UNION SELECT 'DOCTORADO') t WHERE g <> '${grado}' AND g NOT IN (SELECT GradoAcademico FROM programa WHERE Estado = 1 AND NombrePrograma = '${nombre.replace(/'/g, "''")}')`));

  await ingresar(page, 'adm');
  await page.goto('programas');
  const opciones = page.locator('#filtroPrograma option');

  // Grado y sede del programa: aparece en la lista
  await page.evaluate(([g, s]) => { jQuery('#filtroGrado').val(g).trigger('change'); jQuery('#filtroSede').val(s).trigger('change'); }, [grado, sede]);
  await expect(opciones.filter({ hasText: nombre })).toHaveCount(1);

  // Otro grado: ya no aparece
  if (otroGrado) {
    await page.evaluate((g) => jQuery('#filtroGrado').val(g).trigger('change'), otroGrado);
    await expect(opciones.filter({ hasText: nombre })).toHaveCount(0);
    await page.evaluate((g) => jQuery('#filtroGrado').val(g).trigger('change'), grado);
  }

  // Elegirlo filtra la lista (se recarga con ?programa=) y queda seleccionado
  await page.evaluate((n) => jQuery('#filtroPrograma').val(n).trigger('change'), nombre);
  await page.locator('#btnBuscar').click();
  await expect(page).toHaveURL(/programa=/);
  await expect(page.locator('#filtroPrograma')).toHaveValue(nombre);
  const filas = page.locator('#tablaProgramasBody tr');
  const total = Number(valor(`SELECT COUNT(*) FROM programa WHERE Estado = 1 AND NombrePrograma = '${nombre.replace(/'/g, "''")}' AND GradoAcademico = '${grado}' AND Sede = '${sede}'`));
  await expect(filas).toHaveCount(total);
  for (let i = 0; i < total; i++) await expect(filas.nth(i)).toContainText(nombre);
});
