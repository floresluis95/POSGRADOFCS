// @ts-check
import { test, expect } from '@playwright/test';
import { valor, ingresar } from './ayudantes-proceso.js';

// Programas: el filtro "Programa" se llena con los nombres del grado y la sede
// elegidos, una opción por versión; al elegir una se ve solo esa versión.

test('el filtro Programa sigue al grado y la sede y filtra la lista', async ({ page }) => {
  const fila = String(valor(`SELECT CONCAT(NombrePrograma, '|', GradoAcademico, '|', Sede, '|', ProgramaID) FROM programa WHERE Estado = 1 ORDER BY ProgramaID LIMIT 1`)).split('|');
  const [nombre, grado, sede, id] = fila;
  const otroGrado = String(valor(`SELECT IFNULL(MAX(g), '') FROM (SELECT 'DIPLOMADO' g UNION SELECT 'ESPECIALIDAD' UNION SELECT 'MAESTRIA' UNION SELECT 'DOCTORADO') t WHERE g <> '${grado}' AND g NOT IN (SELECT GradoAcademico FROM programa WHERE Estado = 1 AND NombrePrograma = '${nombre.replace(/'/g, "''")}')`));

  await ingresar(page, 'adm');
  await page.goto('programas');
  const opcion = page.locator(`#filtroPrograma option[value="${id}"]`);

  // Grado y sede del programa: aparece en la lista
  await page.evaluate(([g, s]) => { jQuery('#filtroGrado').val(g).trigger('change'); jQuery('#filtroSede').val(s).trigger('change'); }, [grado, sede]);
  await expect(opcion).toHaveCount(1);
  await expect(opcion).toContainText(nombre);

  // Otro grado: ya no aparece
  if (otroGrado) {
    await page.evaluate((g) => jQuery('#filtroGrado').val(g).trigger('change'), otroGrado);
    await expect(opcion).toHaveCount(0);
    await page.evaluate((g) => jQuery('#filtroGrado').val(g).trigger('change'), grado);
  }

  // Elegirlo filtra la lista (se recarga con ?programaId=) y queda seleccionado
  await page.evaluate((i) => jQuery('#filtroPrograma').val(i).trigger('change'), id);
  await page.locator('#btnBuscar').click();
  await expect(page).toHaveURL(new RegExp(`programaId=${id}(&|$)`));
  await expect(page.locator('#filtroPrograma')).toHaveValue(id);
  const filas = page.locator('#tablaProgramasBody tr');
  await expect(filas).toHaveCount(1);
  await expect(filas.first()).toContainText(nombre);
});
