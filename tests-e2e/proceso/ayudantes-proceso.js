// @ts-check
import { expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';

// Ayudantes de las pruebas que crean datos. Todo va contra la copia "proyecto_pruebas"
// (servidor de pruebas en el puerto 8099), nunca contra la base real.

const MYSQL = 'C:/xampp/mysql/bin/mysql.exe';

/** Consulta directa a proyecto_pruebas. Devuelve las filas como arreglos de texto. */
export function sql(consulta) {
  const salida = execFileSync(MYSQL, ['-u', 'root', '--default-character-set=utf8', '-N', '-B', 'proyecto_pruebas'], { input: consulta }).toString().trim();
  return salida === '' ? [] : salida.split(/\r?\n/).map((fila) => fila.split('\t'));
}

/** Primer valor de la primera fila (p. ej. un COUNT). */
export function valor(consulta) {
  const filas = sql(consulta);
  return filas.length ? filas[0][0] : null;
}

let contador = 0;
/** Número distinto en cada llamada (para C.I., vouchers, nombres de prueba). */
export function unico() {
  contador += 1;
  // Nunca empieza con 0: estudiante.Ci es INT y "0123..." se guardaría como "123..."
  return String(Date.now()).slice(-6).replace(/^0/, '9') + String(contador).padStart(2, '0');
}

/** Inicia sesión con un usuario de prueba (prueba_adm, prueba_sec...). */
export async function ingresar(page, rol = 'adm') {
  await page.goto('ingreso');
  await page.getByLabel('Usuario').fill(`prueba_${rol}`);
  await page.getByLabel('Contraseña', { exact: true }).fill('Prueba123');
  await page.locator('#btnLogin').click();
  await expect(page).toHaveURL(/panel$/);
}

/** POST a un archivo ajax con la sesión del navegador; devuelve el JSON. */
export async function ajax(page, archivo, campos, archivos = {}) {
  const multipart = { ...campos };
  for (const [nombre, contenido] of Object.entries(archivos)) {
    multipart[nombre] = contenido;
  }
  const respuesta = await page.request.post(`ajax/${archivo}`, { multipart });
  const texto = await respuesta.text();
  try {
    return JSON.parse(texto);
  } catch {
    throw new Error(`ajax/${archivo} no devolvió JSON (${respuesta.status()}): ${texto.slice(0, 300)}`);
  }
}

/**
 * POST de un formulario clásico a una página (los que responden con swal y recargan). Devuelve el HTML.
 * Un campo con valor undefined no se envía (como una casilla sin marcar).
 */
export async function enviarFormulario(page, pagina, campos) {
  const form = Object.fromEntries(Object.entries(campos).filter(([, v]) => v !== undefined));
  const respuesta = await page.request.post(pagina, { form });
  return respuesta.text();
}

/** Imagen PNG mínima para los vouchers. */
export const IMAGEN_VOUCHER = {
  name: 'voucher.png',
  mimeType: 'image/png',
  buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'),
};

/** Programa de la base de pruebas que tiene cuentas MATRICULA, CUOTAS y CLINICA. */
export const PROGRAMA_ID = 1;

/** Registra un estudiante nuevo por el registro rápido (el mismo del Pre-Registro). */
export async function registrarEstudiante(page, cambios = {}) {
  const ci = cambios.Ci ?? unico();
  const datos = {
    accion: 'registrarEstudianteRapido',
    Ci: ci,
    Complemento: '',
    Exp: 'OR',
    Nombre: 'PRUEBA',
    Apaterno: 'PROCESO',
    Amaterno: 'E2E',
    FechaNacimiento: '1995-05-10',
    Edad: '31',
    Lugarn: 'ORURO',
    Correo: `prueba${ci}@correo-prueba.com`,
    IdProfesion: valor('SELECT MIN(IdProfesion) FROM profesion'),
    Celular: '70000000',
    IdUniversidad: valor("SELECT MIN(IdUniversidad) FROM universidad WHERE TipoUniversidad = 'PUBLICA'") ?? '',
    FechaEgreso: '2018-12-15',
    ...cambios,
  };
  return { ci, respuesta: await ajax(page, 'ordenpago.ajax.php', datos) };
}

/**
 * Pre-registro (orden de pago de matrícula) tal como lo envía el formulario de la
 * página Pre-Registro. Devuelve el HTML de respuesta.
 */
/** Total de la orden como lo calcula el Paso 3 (y el servidor, CalcularPlanPreregistro). */
export function montoOrdenPreregistro(datos) {
  const r2 = (m) => Math.round(m * 100) / 100;
  const matricula = Number(datos.montoMatricula);
  if (datos.tipoPagoCodigo !== 'CONTADO') return r2(matricula);
  const base = r2(matricula + Number(datos.montoColegiatura));
  return r2(base - r2(base * Number(datos.porcentajeContado || 0) / 100));
}

/**
 * Pre-Registro por el formulario, con los campos del Paso 3 (plan de pago, 2026-12-02):
 * matrícula y total del programa (los tres planes) y % (Al contado). El N° de cuotas
 * sale de Plan de pagos y la cuota la calcula el servidor. Por defecto, los montos
 * del programa: su matrícula y su costo.
 * montoAPagar se calcula como en la pantalla, salvo que la prueba lo fije.
 */
export async function preregistrar(page, estudianteID, cambios = {}) {
  const matricula = Number(valor(`SELECT CostoMatricula FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
  const costo = Number(valor(`SELECT Costo FROM programa WHERE ProgramaID = ${PROGRAMA_ID}`));
  // Al Contado la orden única cobra el programa (y la matrícula): cuenta de CUOTAS
  const tipoCuenta = cambios.tipoPagoCodigo === 'CONTADO' ? 'CUOTAS' : 'MATRICULA';
  const datos = {
    registrarOrdenPago: '1',
    paginaRedirect: 'preregistro',
    idcliente: String(estudianteID),
    programa: String(PROGRAMA_ID),
    ProgramaCuentaID: valor(`SELECT ProgramaCuentaID FROM programacuenta WHERE ProgramaID = ${PROGRAMA_ID} AND TipoCuenta = '${tipoCuenta}' AND Estado = 1 ORDER BY Principal DESC LIMIT 1`),
    // Fecha local (no UTC): desde las 20:00 de Bolivia la UTC ya es "mañana" y el
    // servidor no acepta órdenes con fecha futura
    fechaInscripcion: new Date().toLocaleDateString('sv-SE'),
    tipoPagoCodigo: 'REGULAR',
    montoMatricula: matricula.toFixed(2),
    montoColegiatura: costo.toFixed(2),
    porcentajeContado: '0',
    ...cambios,
  };
  if (!('montoAPagar' in cambios)) datos.montoAPagar = montoOrdenPreregistro(datos).toFixed(2);
  return enviarFormulario(page, 'preregistro', datos);
}

/** Orden de matrícula PENDIENTE más reciente del estudiante. */
export function ordenPendiente(estudianteID) {
  return valor(`SELECT IdOrdenPago FROM ordenpago WHERE EstudianteID = ${estudianteID} AND Estado = 'PENDIENTE' ORDER BY IdOrdenPago DESC LIMIT 1`);
}

/** Valida el voucher de matrícula (pantalla Inscripción) => el estudiante queda inscrito. */
export async function validarVoucherMatricula(page, idOrdenPago, numeroVoucher) {
  return ajax(page, 'ordenpago.ajax.php', {
    accion: 'validarVoucherMatricula',
    idOrdenPago: String(idOrdenPago),
    numeroVoucher,
    fechaInscripcion: new Date().toISOString().slice(0, 10),
  }, { fotoVoucher: IMAGEN_VOUCHER });
}

/** Orden de pago de cuota (Matriculados > Gestión de Pagos > Orden de pago). */
export async function generarOrdenCuota(page, { estudianteID, idInscripcion }, montoTotal = '3000') {
  return ajax(page, 'ordenpago.ajax.php', {
    accion: 'registrarOrdenPagoCuotaPrograma', estudianteID: String(estudianteID), idinscripcion: String(idInscripcion),
    programaID: String(PROGRAMA_ID), montoTotal: String(montoTotal), fechaVencimiento: '2027-12-31',
  });
}

/** Registra el voucher de la cuota pendiente (Gestión de Pagos > Cuotas del programa). */
export async function pagarCuota(page, idInscripcion, montoCuota, numeroVaucher) {
  return ajax(page, 'pagomodulo.ajax.php', {
    accion: 'registrarPagoModulo', idinscripcion: String(idInscripcion), programaID: String(PROGRAMA_ID),
    fechaPago: new Date().toISOString().slice(0, 10), montoCuota: String(montoCuota), numeroVaucher,
  }, { fmodulo: IMAGEN_VOUCHER });
}

/**
 * Abre Matriculados con el buscador puesto en ese estudiante. La tabla muestra 25 por página
 * (por apellido): sin buscarlo, su fila puede quedar en otra página y no estar en el documento.
 */
export async function irAMatriculados(page, idInscripcion) {
  const ci = valor(`SELECT e.Ci FROM estudianteprograma ep JOIN estudiante e ON e.EstudianteID = ep.EstudianteID WHERE ep.idInscripcion = ${idInscripcion}`);
  await page.goto(`matriculados?buscar=${ci}`);
  await expect(page.locator(`.btn-gestionar-pagos[data-idinscripcion="${idInscripcion}"]`).first()).toBeAttached({ timeout: 15_000 });
}

/** Con el estudiante ya elegido, abre el formulario del certificado ("Nuevo certificado"). */
export async function abrirNuevoCertificado(page, tarjeta) {
  await page.locator('#cert-historial .cert-nuevo').click({ timeout: 15_000 });
  await expect(page.locator(tarjeta)).toBeVisible({ timeout: 15_000 });
}

/**
 * "Usar sin recortar" en la ventana de recorte de la foto. Se espera a que termine de abrirse:
 * mientras dura la animación, Bootstrap no atiende el cierre y la ventana se queda abierta.
 */
export async function usarFotoSinRecortar(page) {
  await expect(page.locator('#modalCapturaRecorte')).toBeVisible({ timeout: 15_000 });
  await expect.poll(() => page.evaluate(() => jQuery('#modalCapturaRecorte').data('bs.modal')?._isTransitioning)).toBe(false);
  await page.locator('#capturaRecorteSinCambios').click();
}

/** N° de cuotas del plan de una inscripción (viene de Plan de pagos o de los módulos del programa). */
export function cuotasDelPlan(idInscripcion) {
  return Number(valor(`SELECT NumeroCuotas FROM pagoprograma WHERE idInscripcion = ${idInscripcion}`));
}

/** Estudiante nuevo ya inscrito en el programa de prueba (Plan Regular). Devuelve sus ids. */
export async function estudianteInscrito(page) {
  const { respuesta } = await registrarEstudiante(page);
  expect(respuesta.success, respuesta.mensaje).toBe(true);
  const estudianteID = respuesta.estudianteID;
  await preregistrar(page, estudianteID);
  const idOrden = ordenPendiente(estudianteID);
  expect(idOrden, 'se debió crear la orden de matrícula').not.toBeNull();
  const validacion = await validarVoucherMatricula(page, idOrden, unico() + '-01');
  expect(validacion.success, validacion.mensaje).toBe(true);
  const idInscripcion = valor(`SELECT idInscripcion FROM estudianteprograma WHERE EstudianteID = ${estudianteID} AND ProgramaID = ${PROGRAMA_ID}`);
  return { estudianteID, idInscripcion: Number(idInscripcion) };
}
