-- =====================================================================
-- 40) Docentes: campos que el formulario deja escribir más largos que la tabla
-- =====================================================================
-- En el servidor (MySQL estricto) el alta o la edición de un docente fallaba con
-- "No se registro al Docente" (o "El campo el correo es demasiado largo") cuando:
--   - el correo tenía más de 25 letras (el formulario deja 100);
--   - la fecha de nacimiento quedaba vacía (es opcional en el formulario, pero la
--     columna no aceptaba NULL);
--   - la dirección, el nombre o los apellidos eran largos.
-- En XAMPP (no estricto) MySQL recortaba el texto sin avisar.
--
-- Solo AGRANDA columnas y permite fecha vacía: no borra ni cambia ningún dato.
-- Se puede ejecutar más de una vez.
--
-- Cada columna va en su propia sentencia: si una fallara, las demás igual se
-- aplican (antes iban juntas y un error dejaba el correo en 25 letras).
-- El modo estricto se apaga SOLO para esta conexión: en modo estricto el ALTER
-- falla si algún docente tiene guardada una fecha 0000-00-00.
-- =====================================================================

SET SESSION sql_mode = '';

ALTER TABLE docente MODIFY COLUMN Correo VARCHAR(100) NOT NULL;
ALTER TABLE docente MODIFY COLUMN Direccion VARCHAR(100) NOT NULL;
ALTER TABLE docente MODIFY COLUMN Nombre VARCHAR(100) NOT NULL;
ALTER TABLE docente MODIFY COLUMN Apaterno VARCHAR(50) NOT NULL;
ALTER TABLE docente MODIFY COLUMN Amaterno VARCHAR(50) NOT NULL;
ALTER TABLE docente MODIFY COLUMN FechaNacimiento DATE NULL DEFAULT NULL;

-- Comprobación: Correo debe salir varchar(100) y FechaNacimiento con Null = YES
SHOW COLUMNS FROM docente WHERE Field IN ('Nombre', 'Apaterno', 'Amaterno', 'FechaNacimiento', 'Direccion', 'Correo');
