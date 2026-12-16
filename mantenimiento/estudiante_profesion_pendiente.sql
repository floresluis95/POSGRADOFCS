-- =====================================================================
-- 52) Profesión "Registrar después" (2026-12-16)
-- =====================================================================
-- En Pre-Registro y en Estudiantes, los selects de Profesión y Universidad tienen la
-- opción "REGISTRAR DESPUÉS" para el estudiante que aún no trae su título. La
-- universidad y la fecha de egreso ya aceptaban NULL; la profesión no. Este script
-- permite NULL en estudiante.IdProfesion (NULL = profesión por registrar).
--
-- Sin esta migración, elegir "Registrar después" en la profesión da error al guardar.
-- No cambia datos y se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/estudiante_profesion_pendiente.sql
-- =====================================================================

ALTER TABLE estudiante MODIFY IdProfesion INT(11) NULL DEFAULT NULL;

-- Comprobación: debe decir YES en Null
SHOW COLUMNS FROM estudiante LIKE 'IdProfesion';
