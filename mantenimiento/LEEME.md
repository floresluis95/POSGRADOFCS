# Mantenimiento

Scripts de migración y corrección de datos que se ejecutaron **una sola vez** durante el desarrollo.
Están aquí (y no en la raíz) para que no se puedan abrir desde el navegador: el `.htaccess`
de esta carpeta bloquea todo acceso web.

- **No subir esta carpeta al servidor de producción.**
- Los `.sql` se importan en phpMyAdmin o con `mysql` por consola.
- Los `.php` se escribieron para ejecutarse desde la raíz del proyecto (usan rutas como
  `__DIR__ . '/modelos/...'`); si alguna vez hace falta uno, ajustar esa ruta a `/../modelos/...`
  o copiarlo temporalmente a la raíz y borrarlo después.

## Migraciones pendientes para producción

Ejecutar en este orden, **con respaldo previo de la base de datos**:

1. `ampliar_nombremodulo.sql`: `modulos.nombremodulo` pasa a VARCHAR(255).
2. `crear_pagoclinica.sql`: tabla `pagoclinica` (vouchers de las órdenes de clínica).
3. `eliminar_columna_passwordtexto.php`: elimina `usuario.PasswordTexto` (contraseñas en texto plano). Ya ejecutado en la BD local.
4. `crear_recuperacionpassword.sql`: columna `personal.Correo` y tabla `recuperacionpassword` (códigos de recuperación de contraseña por correo).
5. `crear_requisitos.sql`: tablas `requisito` (catálogo, con los 6 requisitos iniciales) y `requisitoinscripcion` (requisitos entregados por cada matriculado).
6. `crear_autoridades.sql`: tabla `autoridad` (Director y Coordinador de Posgrado que firman el Documento Privado de Compromiso; se editan desde la pantalla Autoridades). Por consola importar con `--default-character-set=utf8mb4`, si no los acentos ("García") se guardan mal.
7. `ampliar_requisitos.sql`: columna `requisito.Automatico`, nuevo requisito "Ficha de inscripción" y marca la ficha y el Documento de compromiso como entregados en los matriculados existentes. Importar con `--default-character-set=utf8mb4` si es por consola.
8. `crear_requisitogrado.sql`: tabla `requisitogrado` (a qué grados académicos se pide cada requisito; sin filas = todos los grados).
9. `ampliar_cronogramadefensa.sql`: columna `cronogramadefensa.EstudianteID` (la defensa muestra el título guardado del trabajo de grado), títulos existentes a MAYÚSCULAS y columna `trabajogrado.HoraEntrega` (hora de entrega del informe final).
10. `crear_ordenpagomodulo.sql`: tabla `ordenpagomodulo` (a qué módulo(s) corresponde cada orden de cuota; solo control, no cambia la orden).
11. `crear_configuracion.sql`: tabla `configuracion` (parámetros editables por el ADM; NOTA_APROBACION = 76). Importar con `--default-character-set=utf8mb4` si es por consola.
12. `usuario_unico.sql`: índice único en `usuario.Usuario` (no puede haber dos cuentas con el mismo nombre de usuario). Antes revisa que no haya repetidos.
13. `profesion_unica.sql`: `profesion.NombreProfesion` pasa a VARCHAR(100) (antes los nombres largos se cortaban y quedaban repetidos) e índice único. Antes revisa que no haya repetidos.
14. `mayusculas_estudiante.sql`: datos del estudiante en MAYÚSCULAS también con tildes ("POTOSí" → "POTOSÍ"). Importar con `--default-character-set=utf8` si es por consola.
15. `estudiante_indices_correo.sql`: quita los índices repetidos `EmailPersonal` y `Correo_2` de `estudiante.Correo` (queda `Correo`, el correo sigue siendo único).
16. `documentoemitido_aprobacion.sql`: columnas `documentoemitido.Datos` (datos con que se generó cada documento, para reimprimirlo y corregirlo desde Registro de documentos), `Estado` (PENDIENTE / APROBADO por el decano), `FechaAprobacion` y `UsuarioAprobadorID`. Ya ejecutado en la BD local.
17. `ordenpago_codigo_grupo.sql`: columna `ordenpago.PlanPropuestoCodigoGrupo` (el Plan Grupal se arma en Pre-Registro: las órdenes de un mismo grupo comparten el código, que pasa a `pagoprograma.CodigoGrupo` al validar el voucher). Ya ejecutado en la BD local.
18. `firmante_mayusculas.sql`: nombres de los responsables de la firma (`firmante.Nombre` y `ordenpago.Firma`) en MAYÚSCULAS. Importar con `--default-character-set=utf8mb4` si es por consola. Ya ejecutado en la BD local.
19. `monto_cuota_plan.sql`: columnas `ordenpago.PlanPropuestoMontoCuota` y `pagoprograma.MontoCuota` (monto de cada cuota del programa pactado en Pre-Registro: redondeado hacia arriba a decenas, la última cuota ajusta; se puede cambiar marcando "Modificar cuota") y `ordenpago.PlanPropuestoMontoPrograma` (total del programa escrito a mano en Bs. en vez del % de descuento). Ya ejecutado en la BD local.
20. `ordenpago_voucher_extraviado.sql`: estado `EXTRAVIADO` en `ordenpago.Estado` y columnas `MotivoExtraviado`, `FechaExtraviado` y `ResponsableExtraviado` (orden de cuota o clínica cuyo voucher el estudiante perdió: deja de contar como pendiente para generar la siguiente; el voucher se registra después en esa misma orden). Ya ejecutado en la BD local.
21. `documentoemitido_monto.sql`: columna `documentoemitido.Monto` (monto pagado por cada certificado; historial de pagos de certificados en Registro de documentos). Los precios por tipo y grado académico se guardan en `configuracion` (claves `COSTO_CERT_<TIPO>_<GRADO>`) desde la pantalla Costos de certificados: no hace falta cargarlos por SQL. Ya ejecutado en la BD local.
22. `firma_orden_estudiante.sql`: columna `ordenpago.GeneradaPorEstudiante` (orden de cuota que genera el propio estudiante desde Mis órdenes de pago) y tabla `imagenfirma` (firma del coordinador y sello de Posgrado, en imagen, que se imprimen solo en esas órdenes; se cargan desde Configuración). Ya ejecutado en la BD local.
23. `crear_solicitudprocesada.sql`: tabla `solicitudprocesada` (control de envíos repetidos por corte de internet: si la respuesta no llegó y el usuario vuelve a enviar los mismos datos, se devuelve la respuesta del primer envío en vez de registrar todo otra vez; las filas se borran solas a los 2 días). Mientras no exista, el sistema funciona igual pero sin ese control. Ya ejecutado en la BD local.
24. `crear_calificacionreseteo.sql`: tabla `calificacionreseteo` (copia de las notas de un módulo antes de resetearlas desde Reporte de Notas, con quién lo hizo, cuándo y el motivo). Ya ejecutado en la BD local.
25. `crear_intentoingreso.sql`: tabla `intentoingreso` (límite de intentos de ingreso: con 5 contraseñas incorrectas en 15 minutos ese usuario queda bloqueado 15 minutos). Mientras no exista, el login funciona igual pero sin el límite. Ya ejecutado en la BD local.
26. `crear_certificadosindocumento.sql`: certificados que el sistema no genera (solo se registra el pago). Tabla `certificadosindocumento` (catálogo de nombres con precio sugerido, con PRO BIBLIOTECA; lo mantiene el ADM en Registro de documentos) y columnas `documentoemitido.NombreCertificado` y `documentoemitido.FechaPago` (fecha de pago del voucher). Se registran en `documentoemitido` con `TipoDocumento = 'SIN_DOCUMENTO'`. Importar con `--default-character-set=utf8mb4` si es por consola. Ya ejecutado en la BD local.
27. `crear_certificadotitulacion.sql`: tabla `certificadotitulacion` (qué certificados exige cada grado académico para la titulación; se marca en Costos de certificados) y columna `documentoemitido.IdCertificadoSD` (a qué certificado sin documento del catálogo corresponde cada registro; la migración la completa por nombre en los ya registrados). Ya ejecutado en la BD local.
28. `ordenpago_motivo_anulacion.sql`: columnas `ordenpago.MotivoAnulacion`, `FechaAnulacion` y `ResponsableAnulacion` (al anular una orden de cuota o clínica desde Matriculados se pide el motivo; se ve en Órdenes de pago). Necesaria: sin estas columnas la pantalla Órdenes de pago no carga (anular sí funciona, pero sin guardar el motivo). Ya ejecutado en la BD local.
29. `crear_avisocalificacion.sql`: tabla `avisocalificacion` (avisos del Administrador a los docentes para que registren las calificaciones de módulos ya terminados; se envían desde Registrar Notas y el docente los ve en su panel con "Entendido"). Mientras no exista, la lista de módulos pendientes se ve igual pero no se pueden enviar avisos. Ya ejecutado en la BD local.
30. `estudianteprograma_abandono.sql`: columnas `estudianteprograma.IdModuloAbandono`, `MotivoAbandono`, `FechaAbandono` y `ResponsableAbandono` (al marcar abandono en Matriculados se elige desde qué módulo y el motivo; el estudiante sigue en las planillas de los módulos anteriores). Necesaria: sin estas columnas no cargan la planilla de calificaciones, la lista de asistencia ni la situación académica. NO viene en el respaldo v1 del 2026-10-25. Ya ejecutado en la BD local.
31. `crear_prestamotesis.sql`: tabla `prestamotesis` (préstamo del ejemplar físico de una tesis desde la Biblioteca de tesis: el estudiante o docente lo solicita y el ADM lo reserva, entrega y recibe) y el parámetro `PLAZO_PRESTAMO_TESIS` = 7 días en `configuracion`. Mientras no exista, la biblioteca funciona solo como consulta (sin botón de préstamo). Importar con `--default-character-set=utf8mb4` si es por consola. Ya ejecutado en la BD local.
32. `calificacion_nota_100.sql`: `calificacion.Nota` pasa de DECIMAL(4,2) a DECIMAL(5,2). Antes el máximo era 99.99: una nota de 100 se guardaba como 99.99 (XAMPP) o daba error (MySQL estricto del servidor). Necesaria para registrar notas de 100, también en la Carga masiva. Ya ejecutado en la BD local.
33. `programa_codigo_por_grado.sql`: vuelve a numerar el código de los programas existentes con numeración propia por sede y grado (ORU-ESP-1, ORU-ESP-2…, ORU-MAE-1…, ORU-DIP-1…), en orden de fecha de inicio y con el año de esa fecha. Antes el número era el total de programas y los grados compartían la cuenta. Solo cambia `programa.Codigo`; los documentos ya impresos conservan el código anterior. Los programas nuevos ya salen bien sin el script. Ya ejecutado en la BD local.
34. `modulo_nombre_sin_entidades.sql`: devuelve las comillas (y `&`, `<`, `>`) a los nombres y códigos de módulo que se guardaron como `&quot;`, `&#039;`, `&amp;`… Antes el sistema los guardaba pasados por htmlspecialchars y los PDF (Situación académica, reportes) imprimían `&quot;`. Los módulos nuevos o editados ya se guardan bien sin el script. En la BD local no había ninguno.
35. `matricula_con_centavos.sql`: `estudianteprograma.costomatricula` pasa de INT a DECIMAL(10,2) y devuelve los centavos a las matrículas ya redondeadas (toma `montoPagado`). Antes una matrícula de 297.50 se guardaba como 298: los reportes no cuadraban con Pagos recibidos y la matrícula salía "no pagada". Necesaria para matrículas con descuento que dejan centavos. Ya ejecutado en la BD local.
36. `programa_mayusculas_tildes.sql`: pasa a mayúscula las letras con tilde y la ñ de los programas ya guardados ("MAESTRíA" → "MAESTRÍA"; antes se usaba `strtoupper`). Ya ejecutado en la BD local y en la VM (2026-12-01).
37. `calificacion_99_99_a_100.sql`: asegura `calificacion.Nota` DECIMAL(5,2) (como el paso 32) y pasa a 100 las notas guardadas como 99.99. Termina con una consulta de notas con decimales que debe salir vacía. Ya ejecutado en la BD local y en la VM (2026-12-01).
38. `programa_nombre_version_sede.sql`: cambia el índice único de `programa` de solo `NombrePrograma` a `NombrePrograma + Version + Sede`. Sin esto no se puede crear el mismo programa con otra versión ni en otra sede (la página quedaba en blanco al guardar). Ya ejecutado en la BD local.

39. `programa_calendario_pagos.sql`: calendario de pagos por programa. Columnas `programa.VencimientoCuota` (INICIO/FINAL/PERIODICO), `VencimientoDefinidoPor`, `VencimientoDefinidoEn` y, para el pago periódico, `PagoCadaMeses`, `PagoDia` y `PagoDesde` (cada N meses un día fijo; sábado o domingo pasa al lunes); `modulos.FechaLimitePago` (fecha límite fijada a mano por módulo); tabla `planpagofecha` (plazo ampliado de una cuota de un estudiante: solo fecha posterior al calendario, con `Motivo`); `pagoprograma.CuotasFijas` y tabla `pagoprogramacambio` (cambio del N° de cuotas de un estudiante, con motivo). Las usa la página Plan de pagos (ADM y SEC) y, con el calendario definido, las órdenes de cuota toman de ahí su fecha límite y sus módulos. Mientras no exista, la página avisa y no deja guardar; las órdenes y los reportes funcionan como antes. Ya ejecutado en la BD local.
40. `docente_campos_largos.sql`: agranda en `docente` el correo (25 → 100), la dirección (50 → 100), el nombre (50 → 100) y los apellidos (25 → 50), y permite la fecha de nacimiento vacía. En el servidor (MySQL estricto) el alta de un docente fallaba con "No se registro al Docente" si el correo pasaba de 25 letras o no se ponía la fecha de nacimiento (es opcional en el formulario). Solo agranda columnas: no cambia datos. Ya ejecutado en la BD local.
41. `docente_celular_extranjero.sql`: `docente.Cel` pasa de INT (máximo 10 dígitos) a VARCHAR(20), y `docente.Tel` de 12 a 20. Un celular extranjero con código de país (13 dígitos o más) no se guardaba en el servidor; en XAMPP se recortaba a 2147483647 (pasó con el docente 19, DOUGLAS MAURICIO CHAVEZ: hay que corregir su celular a mano). No cambia datos. Ya ejecutado en la BD local.
42. `especialidad_mayusculas.sql`: pasa a MAYÚSCULAS (también las letras con tilde) los nombres del catálogo `especialidad` y la `docente.Especialidad` de cada docente. Había especialidades escritas en minúsculas y docentes con "CIRUGíA" (strtoupper no convertía las tildes). Desde ahora el sistema ya las guarda en mayúsculas. Solo cambia mayúsculas, no borra nada. Ya ejecutado en la BD local.
43. `contado_sin_matricula_cuenta_cuotas.sql`: las órdenes de Pre-Registro "Al Contado sin matrícula" (`PagoCompleto = 1`) cobran el programa completo y deben ir a la cuenta de CUOTAS, pero se les asignaba la de MATRÍCULA. El sistema ya elige la de CUOTAS; este script corrige las que siguen PENDIENTES (las pagadas no se tocan). No borra nada. Ya ejecutado en la BD local (no había ninguna). Desde el mismo día, **Al Contado es siempre una sola orden**: con "Cobrar matrícula" cobra matrícula + programa con el mismo % del programa (descuento sobre el total), en un solo pago y a la cuenta de CUOTAS; `ordenpago.CostoMatricula` guarda la matrícula que cobra (0 = sin matrícula). No necesita cambios de BD. Los pre-registros Al Contado hechos antes (orden de matrícula aparte) siguen funcionando como antes.
44. `programa_numero_cuotas.sql`: columna `programa.NumeroCuotas` (en cuántas cuotas se paga el programa, se define en **Plan de pagos**). Pre-Registro la toma de ahí: el total del programa es su costo en Programas (editable para un descuento) y la cuota = total ÷ N° de cuotas (la última ajusta); el N° de cuotas ya no se escribe en Pre-Registro. Vacía = una cuota por módulo, como antes. Sin la migración el sistema funciona (una por módulo) y Plan de pagos avisa que no puede guardarlo. Para un estudiante con otro N° de cuotas: Plan de pagos > Por estudiante > Cambiar N° de cuotas. No cambia datos y se puede ejecutar más de una vez. En la VM: `sudo mysql proyecto < mantenimiento/programa_numero_cuotas.sql`. Ya ejecutado en la BD local.

## Configuración del servidor de producción

En el `php.ini` del servidor (Ubuntu: `/etc/php/8.3/apache2/php.ini`), además de la zona horaria:

```ini
display_errors = Off
log_errors = On
date.timezone = America/La_Paz
session.cookie_httponly = 1
session.cookie_samesite = Lax
session.use_strict_mode = 1
; Solo cuando el sitio ya funcione con HTTPS (con http el login deja de funcionar):
session.cookie_secure = 1
```

El `.htaccess` de la raíz ya pone `httponly`, `samesite` y `use_strict_mode` cuando PHP corre como
módulo de Apache, pero `cookie_secure` va solo en el servidor porque en XAMPP local no hay HTTPS.
