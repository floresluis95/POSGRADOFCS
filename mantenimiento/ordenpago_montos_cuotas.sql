-- =====================================================================
-- 55) Monto de cada cuota definido en Pre-Registro (2026-12-18)
-- =====================================================================
-- En Pre-Registro > Plan de pago (A cuotas / Grupal), "Definir cada cuota" deja
-- escribir el monto de cada cuota (la última lleva lo que falta). La orden guarda esos
-- montos (JSON: [monto cuota 1, monto cuota 2, ...] sin la última) y, al validar el
-- voucher en Inscripción, pasan a planpagomonto (migración 54) de la inscripción nueva.
--
-- Requiere la migración 54 (planpagomonto).
-- Sin esta migración Pre-Registro funciona como antes (cuotas iguales) y avisa si se
-- intenta definir cada cuota.
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/ordenpago_montos_cuotas.sql
-- =====================================================================

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ordenpago' AND COLUMN_NAME = 'PlanPropuestoMontos');
SET @sql := IF(@existe = 0,
    'ALTER TABLE ordenpago ADD COLUMN PlanPropuestoMontos TEXT NULL DEFAULT NULL',
    'SELECT ''La columna PlanPropuestoMontos ya existe'' AS aviso');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Comprobación
SHOW COLUMNS FROM ordenpago LIKE 'PlanPropuestoMontos';
