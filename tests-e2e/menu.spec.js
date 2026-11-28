// @ts-check
import { test, expect } from '@playwright/test';
import { ingresar } from './ayudantes.js';

// Recorre TODOS los enlaces del menú lateral de cada rol y abre cada página.
// Así se detecta un enlace del menú que falta en la lista blanca
// (controladores/enlaces.controlador.php) o una página que se rompe con ese rol.
// Requiere los usuarios de prueba: tests-e2e/datos/usuarios-prueba.sql

const PANEL = (page) => page.locator('section.pn-bienvenida');
const PAGINA_404 = (page) => page.getByText('PAGINA NO ENCONTRADA');

// Textos que PHP imprime cuando algo falla (display_errors activo en local)
const ERROR_PHP = /(Fatal error|Parse error|Warning|Notice|Deprecated|Uncaught)\s*:/;

for (const rol of ['adm', 'sec', 'aux', 'doc', 'est']) {
  test(`${rol.toUpperCase()}: todas las páginas de su menú abren sin errores`, async ({ page }) => {
    test.setTimeout(240_000);
    await ingresar(page, rol);
    // El panel puede tardar: se espera a que el menú esté en la página antes de leerlo
    await page.locator('#kt_aside_menu a.kt-menu__link[href]').first().waitFor({ state: 'attached' });

    const enlaces = await page.locator('#kt_aside_menu a.kt-menu__link[href]').evaluateAll(
      (as) => [...new Set(as.map((a) => a.getAttribute('href')))]
        // ajax/ son descargas (respaldo de la base), no páginas
        .filter((h) => h && !h.startsWith('#') && !h.startsWith('javascript') && !h.startsWith('ajax/') && h !== 'panel' && h !== 'salir'),
    );
    expect(enlaces.length).toBeGreaterThan(0);

    const erroresJs = [];
    page.on('pageerror', (e) => erroresJs.push(`${page.url()}: ${e.message}`));

    for (const enlace of enlaces) {
      await test.step(enlace, async () => {
        await page.goto(enlace);
        await expect(PANEL(page), `${enlace} mostró el panel (no está en la lista blanca)`).toHaveCount(0);
        await expect(PAGINA_404(page), `${enlace} mostró la 404`).toHaveCount(0);
        const texto = await page.locator('body').innerText();
        expect(texto, `${enlace} muestra un error de PHP`).not.toMatch(ERROR_PHP);
      });
    }

    expect(erroresJs, 'errores de JavaScript en las páginas').toEqual([]);
  });
}

// Secciones del menú por prioridad de uso: primero Matriculación, PERSONAL y CONFIGURACIÓN al final
// (el menú del personal sale de una sola lista en sidebar.php)
const ORDEN_SECCIONES = {
  adm: ['MATRICULACIÓN', 'PAGOS', 'CALIFICACIONES', 'CERTIFICADOS', 'REPORTES', 'PROGRAMAS DE POSGRADO', 'AGENDA', 'PERSONAL', 'CONFIGURACIÓN'],
  sec: ['MATRICULACIÓN', 'PAGOS', 'CALIFICACIONES', 'REPORTES', 'PROGRAMAS DE POSGRADO', 'AGENDA', 'PERSONAL'],
  aux: ['MATRICULACIÓN', 'PAGOS', 'CALIFICACIONES', 'REPORTES', 'AGENDA', 'PERSONAL'],
};
for (const [rol, orden] of Object.entries(ORDEN_SECCIONES)) {
  test(`${rol.toUpperCase()}: secciones del menú por prioridad, PERSONAL al final`, async ({ page }) => {
    await ingresar(page, rol);
    await page.locator('#kt_aside_menu .kt-menu__section-text').first().waitFor({ state: 'attached' });
    const secciones = await page.locator('#kt_aside_menu .kt-menu__section-text').evaluateAll(
      (hs) => hs.map((h) => (h.textContent || '').trim().replace(/\s+/g, ' ')),
    );
    expect(secciones).toEqual(orden);
  });
}

// Sin opciones repetidas ni páginas quitadas: Mis calificaciones (historialnotaestudiante) es del
// estudiante y al personal no le mostraba nada; Situación académica está en Buscar por estudiante
for (const rol of ['adm', 'sec', 'aux']) {
  test(`${rol.toUpperCase()}: menú sin opciones repetidas ni páginas quitadas`, async ({ page }) => {
    await ingresar(page, rol);
    await page.locator('#kt_aside_menu a.kt-menu__link[href]').first().waitFor({ state: 'attached' });
    const enlaces = await page.locator('#kt_aside_menu a.kt-menu__link[href]').evaluateAll((as) => as.map((a) => a.getAttribute('href')));
    expect(enlaces.length).toBe(new Set(enlaces).size);
    // historialpagos sigue existiendo, pero se abre desde Matriculados (menú del estudiante y ventana Pagos)
    for (const quitada of ['historialnotaestudiante', 'situacionacademica', 'matriculas', 'detalles', 'historialpagos']) {
      expect(enlaces).not.toContain(quitada);
    }
    await expect(page.locator('#kt_aside_menu a[href="inscripcion"]')).toHaveText(/Validar matrícula/);
  });
}
