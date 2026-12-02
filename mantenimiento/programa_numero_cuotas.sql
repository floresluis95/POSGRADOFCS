-- =====================================================================
-- 44) N° de cuotas del programa (página "Plan de pagos")
-- =====================================================================
-- En Plan de pagos se define en cuántas cuotas se paga cada programa. Pre-Registro
-- lo toma de aquí (ya no se escribe a mano por estudiante): la cuota sale del total
-- del programa ÷ N° de cuotas. NULL = no definido: se usa una cuota por módulo,
-- como hasta ahora. Para un estudiante con otro N° de cuotas se sigue usando
-- Plan de pagos > Por estudiante > Cambiar N° de cuotas (con motivo).
--
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/programa_numero_cuotas.sql
-- =====================================================================

SET SESSION sql_mode = '';

ALTER TABLE programa
    ADD COLUMN IF NOT EXISTS NumeroCuotas TINYINT UNSIGNED NULL DEFAULT NULL;

-- Comprobación: así quedó la columna
SHOW COLUMNS FROM programa LIKE 'NumeroCuotas';
