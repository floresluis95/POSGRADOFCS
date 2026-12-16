-- =====================================================================
-- 53) Varias cuotas en una sola orden de pago (2026-12-16)
-- =====================================================================
-- En Matriculados > Orden de pago se puede elegir "Cuotas a pagar" (1, 2, 3...): una
-- sola orden por el total de esas cuotas (un solo depósito). La orden guarda cuántas
-- cuotas del plan cubre, y la numeración las suma: la orden sale como "Tercera y cuarta
-- cuota del programa (3-4/12)" y la siguiente es la 5.
--
-- Las órdenes que ya existen quedan con 1 (no cambia nada de lo anterior).
-- Sin esta migración el sistema funciona como antes (una cuota por orden).
-- Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/ordenpago_cuotas_cubiertas.sql
-- =====================================================================

SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ordenpago' AND COLUMN_NAME = 'CuotasCubiertas');
SET @sql := IF(@existe = 0,
    'ALTER TABLE ordenpago ADD COLUMN CuotasCubiertas TINYINT UNSIGNED NOT NULL DEFAULT 1',
    'SELECT ''La columna CuotasCubiertas ya existe'' AS aviso');
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Comprobación
SHOW COLUMNS FROM ordenpago LIKE 'CuotasCubiertas';
