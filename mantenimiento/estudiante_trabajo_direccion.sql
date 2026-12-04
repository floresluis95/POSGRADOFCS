-- =====================================================================
-- 46) Trabajo y Dirección del estudiante más largos
-- =====================================================================
-- Los formularios (Pre-Registro y Estudiantes) aceptan hasta 100 letras en
-- "Trabajo actual" y "Dirección", pero la tabla solo guardaba 25 y 50. En la VM
-- (MySQL estricto) un texto más largo hacía fallar el registro del estudiante
-- ("Error al registrar el estudiante") y el Pre-Registro no se guardaba.
--
-- No borra datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/estudiante_trabajo_direccion.sql
-- =====================================================================

SET SESSION sql_mode = '';

-- Una sentencia por columna: si una falla, la otra igual se aplica
ALTER TABLE estudiante MODIFY COLUMN Trabajo VARCHAR(100) NOT NULL DEFAULT '';
ALTER TABLE estudiante MODIFY COLUMN Direccion VARCHAR(100) NOT NULL DEFAULT '';

-- Comprobación: así quedaron las columnas
SHOW COLUMNS FROM estudiante WHERE Field IN ('Trabajo', 'Direccion');
