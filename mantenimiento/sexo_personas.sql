-- =====================================================================
-- 58) Sexo de estudiantes, docentes y personal
-- =====================================================================
-- M = Masculino, F = Femenino, NULL = sin registrar (los registros anteriores
-- quedan así y se completan en Editar). Sale en la Planilla de matriculados (Excel).
--
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/sexo_personas.sql
-- =====================================================================

SET SESSION sql_mode = '';

ALTER TABLE estudiante ADD COLUMN IF NOT EXISTS Sexo CHAR(1) NULL DEFAULT NULL AFTER Amaterno;
ALTER TABLE docente    ADD COLUMN IF NOT EXISTS Sexo CHAR(1) NULL DEFAULT NULL AFTER Amaterno;
ALTER TABLE personal   ADD COLUMN IF NOT EXISTS Sexo CHAR(1) NULL DEFAULT NULL AFTER Nombres;

-- Comprobación: debe salir una fila por tabla
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'Sexo';
