-- =====================================================================
-- 41) Docentes extranjeros: celular con más de 10 dígitos
-- =====================================================================
-- docente.Cel era INT (máximo 2147483647, 10 dígitos). Un celular extranjero con
-- código de país (ej. 5491123456789, 13 dígitos) no entraba y en el servidor (MySQL
-- estricto) el docente no se guardaba. El formulario de extranjero acepta hasta 15.
-- Pasa a texto de hasta 20 caracteres; los números ya guardados quedan igual.
-- También el teléfono fijo (Tel) pasa de 12 a 20.
--
-- No borra ni cambia datos. Se puede ejecutar más de una vez.
-- =====================================================================

SET SESSION sql_mode = '';

ALTER TABLE docente MODIFY COLUMN Cel VARCHAR(20) NOT NULL;
ALTER TABLE docente MODIFY COLUMN Tel VARCHAR(20) NOT NULL;

-- Comprobación: Cel y Tel deben salir varchar(20)
SHOW COLUMNS FROM docente WHERE Field IN ('Cel', 'Tel');
