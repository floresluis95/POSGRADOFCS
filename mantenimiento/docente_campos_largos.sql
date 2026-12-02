-- =====================================================================
-- 40) Docentes: campos que el formulario deja escribir más largos que la tabla
-- =====================================================================
-- En el servidor (MySQL estricto) el alta o la edición de un docente fallaba con
-- "No se registro al Docente" cuando:
--   - el correo tenía más de 25 letras (el formulario deja 100);
--   - la fecha de nacimiento quedaba vacía (es opcional en el formulario, pero la
--     columna no aceptaba NULL);
--   - la dirección, el nombre o los apellidos eran largos.
-- En XAMPP (no estricto) MySQL recortaba el texto sin avisar.
--
-- Solo AGRANDA columnas y permite fecha vacía: no borra ni cambia ningún dato.
-- Se puede ejecutar más de una vez.
-- =====================================================================

ALTER TABLE docente
    MODIFY COLUMN Nombre VARCHAR(100) NOT NULL,
    MODIFY COLUMN Apaterno VARCHAR(50) NOT NULL,
    MODIFY COLUMN Amaterno VARCHAR(50) NOT NULL,
    MODIFY COLUMN FechaNacimiento DATE NULL DEFAULT NULL,
    MODIFY COLUMN Direccion VARCHAR(100) NOT NULL,
    MODIFY COLUMN Correo VARCHAR(100) NOT NULL;

-- Comprobación: debe mostrar Correo varchar(100) y FechaNacimiento con Null = YES
SHOW COLUMNS FROM docente WHERE Field IN ('Nombre', 'Apaterno', 'Amaterno', 'FechaNacimiento', 'Direccion', 'Correo');
