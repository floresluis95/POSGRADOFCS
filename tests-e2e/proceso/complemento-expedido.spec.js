// @ts-check
import { test, expect } from '@playwright/test';
import { valor, ingresar, registrarEstudiante, preregistrar, ordenPendiente } from './ayudantes-proceso.js';

// 2026-12-18: el expedido (OR, LP...) escrito en Complemento hacía salir el carnet doble
// en las órdenes ("7410123-OR OR"). Ya no se guarda como complemento; uno real sí.

test.describe('Complemento del C.I. sin el expedido', () => {
  test.beforeEach(async ({ page }) => {
    await ingresar(page, 'adm');
  });

  test('un expedido escrito en el complemento no se guarda y la orden no lo repite', async ({ page }) => {
    const { respuesta } = await registrarEstudiante(page, { Complemento: 'or' });
    expect(respuesta.success, respuesta.mensaje).toBe(true);
    const id = respuesta.estudianteID;
    expect(valor(`SELECT CONCAT('[', Complemento, ']') FROM estudiante WHERE EstudianteID = ${id}`)).toBe('[]');

    await preregistrar(page, id);
    const idOrden = ordenPendiente(id);
    const ci = valor(`SELECT Ci FROM estudiante WHERE EstudianteID = ${id}`);
    expect(valor(`SELECT NitCiFactura FROM ordenpago WHERE IdOrdenPago = ${idOrden}`)).toBe(ci);
  });

  test('un complemento real se guarda', async ({ page }) => {
    const { respuesta } = await registrarEstudiante(page, { Complemento: '1A' });
    expect(respuesta.success, respuesta.mensaje).toBe(true);
    expect(valor(`SELECT Complemento FROM estudiante WHERE EstudianteID = ${respuesta.estudianteID}`)).toBe('1A');
  });
});
