-- =====================================================================
-- 48) Cargo del personal (sale en los reportes junto al nombre)
-- =====================================================================
-- Texto libre que el ADM escribe en Usuarios > Editar: "Coordinador de Posgrado",
-- "Secretaria", "Ing. de Sistemas - Soporte técnico"... Sale debajo del nombre de
-- quien imprime (Reporte final de gestión, recibos y plan de pagos).
-- NULL = sin cargo: se usa el nombre del rol (Administrador, Secretaría, Auxiliar).
--
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/personal_cargo.sql
-- =====================================================================

SET SESSION sql_mode = '';

ALTER TABLE personal
    ADD COLUMN IF NOT EXISTS Cargo VARCHAR(120) NULL DEFAULT NULL AFTER Correo;

-- Comprobación: así quedó la columna
SHOW COLUMNS FROM personal LIKE 'Cargo';
