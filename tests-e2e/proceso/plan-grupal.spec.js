// @ts-check
import { test, expect } from '@playwright/test';
import {
  valor, unico, ingresar, ajax, registrarEstudiante, preregistrar, ordenPendiente,
  validarVoucherMatricula, PROGRAMA_ID,
} from './ayudantes-proceso.js';

// Plan Grupal (decidido el 2026-10-10): el grupo se arma en Pre-Registro, con estudiantes
// del mismo programa. Cada integrante tiene su propia orden y sus propios descuentos, y
// todas las órdenes del grupo comparten el código, que pasa al plan al validar el voucher.
// Matriculados ya no arma grupos: solo los muestra.

const GRUPAL = { tipoPagoCodigo: 'GRUPAL' };

const codigoDeOrden = (idOrden) => valor(`SELECT PlanPropuestoCodigoGrupo FROM ordenpago WHERE IdOrdenPago = ${idOrden}`);

test.describe('Plan Grupal armado en Pre-Registro', () => {
  test.beforeEach(async ({ page }) => {
    await ingresar(page, 'adm');
  });

  test('el selector de grupo solo aparece con el plan Grupal', async ({ page }) => {
    await page.goto('preregistro');
    const grupo = page.locator('.grupo-plan');
    await page.evaluate(() => jQuery('#tipoPagoCodigo').val('GRUPAL').trigger('change'));
    await expect(page.locator('#codigoGrupo option').first()).toHaveText('NUEVO GRUPO');
    expect(await grupo.evaluate((el) => el.style.display)).not.toBe('none');
    await expect(page.locator('#avisoGrupo')).toContainText('mínimo 4');
    await page.evaluate(() => jQuery('#tipoPagoCodigo').val('REGULAR').trigger('change'));
    expect(await grupo.evaluate((el) => el.style.display)).toBe('none');
  });

  test('pantalla: el % grupal baja el total y se ven los integrantes con su C.I.', async ({ page }) => {
    const primero = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, primero, { ...GRUPAL });
    const codigo = codigoDeOrden(ordenPendiente(primero));
    const ci = valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${primero}`);

    await page.goto('preregistro');
    const grado = valor(`SELECT GradoAcademico FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`);
    await page.evaluate((g) => jQuery('#gradoAcademico').val(g).trigger('change'), grado);
    await expect(page.locator(`#programa option[value="${PROGRAMA_ID}"]`)).toBeAttached();
    await page.evaluate((id) => jQuery('#programa').val(String(id)).trigger('change'), PROGRAMA_ID);
    await expect(page.locator('#cuentaPago option').nth(1)).toBeAttached();
    await page.evaluate(() => jQuery('#tipoPagoCodigo').val('GRUPAL').trigger('change'));
    await expect(page.locator(`#codigoGrupo option[value="${codigo}"]`)).toBeAttached();
    await page.evaluate((c) => jQuery('#codigoGrupo').val(c).trigger('change'), codigo);
    await expect(page.locator('#miembrosGrupo')).toContainText(`C.I. ${ci}`);
    await expect(page.locator('#conteoGrupo')).toContainText('2 con este estudiante');
    await expect(page.locator('#avisoGrupo')).toContainText('faltan 2');

    const costo = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
    await page.evaluate(() => jQuery('#porcentajeGrupal').val('10').trigger('input'));
    await expect(page.locator('#montoColegiatura')).toHaveValue((Math.round(costo * 90) / 100).toFixed(2));
  });

  test('dos estudiantes en el mismo grupo, cada uno con sus descuentos', async ({ page }) => {
    const costoPrograma = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));

    // Primer integrante: grupo nuevo
    const primero = (await registrarEstudiante(page)).respuesta.estudianteID;
    const total10 = (Math.round(costoPrograma * 90) / 100).toFixed(2);
    const total25 = (Math.round(costoPrograma * 75) / 100).toFixed(2);
    await preregistrar(page, primero, { ...GRUPAL, montoColegiatura: total10 });
    const ordenPrimero = ordenPendiente(primero);
    const codigo = codigoDeOrden(ordenPrimero);
    // Grupo nuevo: GR-<n>-<nombre corto del programa>
    expect(codigo).toMatch(/^GR-\d+-[A-Z0-9]+/);

    // El grupo ya aparece para elegirlo
    const lista = await ajax(page, 'ordenpago.ajax.php', { accion: 'listarGruposPrograma', programaID: String(PROGRAMA_ID) });
    expect(lista.grupos.map((g) => g.CodigoGrupo)).toContain(codigo);
    // Con sus integrantes (nombre y C.I.) y el código que tendría el siguiente grupo
    const grupo = lista.grupos.find((g) => g.CodigoGrupo === codigo);
    expect(grupo.Miembros.map((m) => m.Ci)).toContain(valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${primero}`));
    expect(lista.siguienteCodigo).toMatch(/^GR-\d+-/);
    expect(lista.siguienteCodigo).not.toBe(codigo);

    // Segundo integrante: se suma al grupo, con otro % del programa
    const segundo = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, segundo, { ...GRUPAL, codigoGrupo: codigo, montoColegiatura: total25 });
    const ordenSegundo = ordenPendiente(segundo);
    expect(codigoDeOrden(ordenSegundo)).toBe(codigo);

    for (const idOrden of [ordenPrimero, ordenSegundo]) {
      const r = await validarVoucherMatricula(page, idOrden, unico() + '-01');
      expect(r.success, r.mensaje).toBe(true);
    }

    const plan = (estudianteID, campo) => valor(
      `SELECT pp.${campo} FROM pagoprograma pp INNER JOIN estudianteprograma ep ON ep.idInscripcion = pp.idInscripcion
       WHERE ep.EstudianteID = ${estudianteID} AND ep.ProgramaID = ${PROGRAMA_ID}`);
    expect(plan(primero, 'CodigoGrupo')).toBe(codigo);
    expect(plan(segundo, 'CodigoGrupo')).toBe(codigo);
    expect(plan(primero, 'CantidadInscritosGrupo')).toBe('2');
    expect(plan(segundo, 'CantidadInscritosGrupo')).toBe('2');
    expect(plan(primero, 'MontoTotalPagar')).toBe(total10);
    expect(plan(segundo, 'MontoTotalPagar')).toBe(total25);

    // Matriculados muestra el grupo y ya no tiene el botón para armarlo
    await page.goto(`matriculados?buscar=${valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${segundo}`)}`);
    await expect(page.locator('#btnAbrirPlanGrupal')).toHaveCount(0);
    await expect(page.locator('#tablaMatriculados').getByText(codigo).first()).toBeVisible();
  });

  test('un grupo que no existe en el programa no genera la orden', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, { ...GRUPAL, codigoGrupo: 'GRUPO-999999-1' });
    expect(ordenPendiente(estudianteID)).toBeNull();
  });

  test('en otro plan el código de grupo se ignora', async ({ page }) => {
    const estudianteID = (await registrarEstudiante(page)).respuesta.estudianteID;
    await preregistrar(page, estudianteID, { codigoGrupo: 'GRUPO-999999-1' });
    const idOrden = ordenPendiente(estudianteID);
    expect(idOrden).not.toBeNull();
    expect(codigoDeOrden(idOrden)).toBe('NULL');
  });
});
