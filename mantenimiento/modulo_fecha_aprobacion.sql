-- =====================================================================
-- 45) Fecha de aprobación de las notas de cada módulo (Reporte de Notas)
-- =====================================================================
-- En Reporte de Notas > Ver módulos, el ADM puede cambiar la fecha en que se
-- aprobaron (subieron) las calificaciones de un módulo. Esa fecha es la que sale
-- en "Fecha de Aprob." del Historial Académico para todos los estudiantes del
-- módulo. NULL = no se cambió: se usa la fecha en que se registró cada nota
-- (calificacion.FechaRegistro), como hasta ahora. La fecha real de registro no
-- se toca (la auditoría sigue igual).
--
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/modulo_fecha_aprobacion.sql
-- =====================================================================

SET SESSION sql_mode = '';

ALTER TABLE modulos
    ADD COLUMN IF NOT EXISTS FechaAprobacionNotas DATE NULL DEFAULT NULL;

-- Comprobación: así quedó la columna
SHOW COLUMNS FROM modulos LIKE 'FechaAprobacionNotas';
