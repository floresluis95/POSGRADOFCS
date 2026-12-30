// @ts-check
import { test, expect } from '@playwright/test';
import { valor, unico, ingresar, ajax, enviarFormulario, registrarEstudiante } from './ayudantes-proceso.js';

// Sexo (M / F) de estudiantes, docentes y personal: se elige al registrar, se corrige al
// editar y cualquier otro valor queda como "sin registrar" (NULL).

test.beforeEach(async ({ page }) => {
  await ingresar(page, 'adm');
});

test('estudiante: se guarda al registrar, se ve en Editar y se cambia', async ({ page }) => {
  const { ci, respuesta } = await registrarEstudiante(page, { Sexo: 'F' });
  expect(respuesta.success, respuesta.mensaje).toBe(true);
  const sexo = () => valor(`SELECT COALESCE(Sexo, '-') FROM estudiante WHERE Ci = '${ci}'`);
  expect(sexo()).toBe('F');

  const editar = (cambios) => ajax(page, 'ordenpago.ajax.php', {
    accion: 'actualizarEstudiante', EstudianteID: String(respuesta.estudianteID), Exp: 'OR', Nombre: 'PRUEBA', Apaterno: 'SEXO',
    FechaNacimiento: '1995-05-10', Edad: '31', Lugarn: 'ORURO', Correo: `sexo${ci}@correo-prueba.com`,
    IdProfesion: 'PENDIENTE', Celular: '70000000', IdUniversidad: 'PENDIENTE', ...cambios,
  });
  expect((await editar({ Sexo: 'M' })).success).toBe(true);
  expect(sexo()).toBe('M');
  expect((await editar({ Sexo: 'X' })).success).toBe(true);
  expect(sexo()).toBe('-');

  const datos = await ajax(page, 'ordenpago.ajax.php', { accion: 'obtenerDatosEstudiante', estudianteID: String(respuesta.estudianteID) });
  expect(datos.estudiante).toHaveProperty('Sexo');
});

test('docente: se guarda al registrar y al editar, y pasa al formulario de estudiante', async ({ page }) => {
  const ci = unico();
  const campos = {
    Ci: ci, Complemento: '', Exp: 'OR', Nombre: 'DOCENTE', Apaterno: 'PRUEBA', Amaterno: 'SEXO', Sexo: 'M', FechaNacimiento: '1980-01-01',
    CedulaProfesional: '', MatriculaNacional: '', Especialidad: 'PRUEBA', Direccion: '', Correo: `ds${ci}@correo-prueba.com`, Tel: '', Cel: '70000002',
  };
  await enviarFormulario(page, 'docentes', campos);
  expect(valor(`SELECT Sexo FROM docente WHERE Ci = '${ci}'`)).toBe('M');

  await page.goto('docentes');
  await page.evaluate((c) => { /* el botón trae el dato guardado */
    window.botonDocente = document.querySelector(`.btnEditarDocente[data-ci="${c}"]`)?.getAttribute('data-sexo');
  }, ci);
  expect(await page.evaluate(() => window.botonDocente)).toBe('M');

  const editado = Object.fromEntries(Object.entries(campos).map(([k, v]) => [`edit${k}`, v]));
  await enviarFormulario(page, 'docentes', { ...editado, editSexo: 'F', editarDocente: '1' });
  expect(valor(`SELECT Sexo FROM docente WHERE Ci = '${ci}'`)).toBe('F');
});

test('personal: se guarda al registrar y al editar', async ({ page }) => {
  const n = unico();
  await enviarFormulario(page, 'usuario', {
    ci: `S${n}`, apaterno: 'PERSONAL', amaterno: 'SEXO', nombres: 'PRUEBA', direccion: '', sexo: 'F', celular: '70000003', telefono: '',
    correo: `ps${n}@correo-prueba.com`, usuario: `usr_sx_${n}`, password: 'Clave1234', password_confirmar: 'Clave1234', UICargo: 'AUX',
  });
  const id = valor(`SELECT IdPersonal FROM personal WHERE CedulaIdentidad = 'S${n}'`);
  expect(valor(`SELECT Sexo FROM personal WHERE IdPersonal = ${id}`)).toBe('F');

  // La tabla está paginada: el botón Editar se revisa en el HTML que envía el servidor
  const html = await (await page.request.get('usuario')).text();
  const boton = html.split('<button').find((b) => b.includes('btnEditarUsuario') && b.includes(`CedulaIdentidad="S${n}"`));
  expect(boton).toContain('Sexo="F"');

  await enviarFormulario(page, 'usuario', {
    editarci: `S${n}`, editaridpersonal: String(id), editarapaterno: 'PERSONAL', editaramaterno: 'SEXO', editarnombres: 'PRUEBA',
    editardireccion: '', editarsexo: 'M', editarcelular: '70000003', editartelefono: '', editarcorreo: '',
  });
  expect(valor(`SELECT Sexo FROM personal WHERE IdPersonal = ${id}`)).toBe('M');
});

test('en las pantallas, el sexo es obligatorio al registrar y opcional al editar', async ({ page }) => {
  const formularios = [['estudiantes', '#Sexo', '#SexoEditar'], ['docentes', '#Sexo', '#editSexo'], ['usuario', '#UISexo', '#UESexo'], ['preregistro', '#Sexo', null]];
  for (const [pagina, alta, edicion] of formularios) {
    await page.goto(/** @type {string} */ (pagina));
    await expect(page.locator(/** @type {string} */ (alta))).toHaveAttribute('required', '');
    await expect(page.locator(`${alta} option`)).toHaveText(['Seleccione...', 'MASCULINO', 'FEMENINO']);
    if (edicion) await expect(page.locator(edicion)).not.toHaveAttribute('required', '');
  }
});
