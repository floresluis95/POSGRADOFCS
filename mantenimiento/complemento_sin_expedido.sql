-- =====================================================================
-- 56) Complemento del C.I. sin el expedido (2026-12-18)
-- =====================================================================
-- A algunos estudiantes se les escribió el expedido (OR, LP...) también en el campo
-- Complemento, y el carnet salía doble en las órdenes de pago: "7410123-OR OR".
-- Esto deja el Complemento vacío cuando es un código de departamento y corrige el
-- NIT / C.I. de factura de sus órdenes que quedó como "7410123-OR".
-- Desde ahora el sistema ya no guarda un expedido como complemento.
--
-- Solo cambia esos datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/complemento_sin_expedido.sql
-- =====================================================================

-- Antes: cuántos hay
SELECT COUNT(*) AS estudiantes_con_expedido_en_complemento
FROM estudiante
WHERE UPPER(TRIM(Complemento)) IN ('LP', 'CB', 'SC', 'OR', 'PT', 'CH', 'TJ', 'BN', 'BE', 'PD');

-- NIT / C.I. de factura de sus órdenes: "7410123-OR" -> "7410123"
UPDATE ordenpago op
INNER JOIN estudiante e ON e.EstudianteID = op.EstudianteID
SET op.NitCiFactura = CAST(e.Ci AS CHAR)
WHERE UPPER(TRIM(e.Complemento)) IN ('LP', 'CB', 'SC', 'OR', 'PT', 'CH', 'TJ', 'BN', 'BE', 'PD')
  AND op.NitCiFactura COLLATE utf8mb4_general_ci = CONVERT(CONCAT(e.Ci, '-', e.Complemento) USING utf8mb4) COLLATE utf8mb4_general_ci;

-- El complemento queda vacío
UPDATE estudiante
SET Complemento = ''
WHERE UPPER(TRIM(Complemento)) IN ('LP', 'CB', 'SC', 'OR', 'PT', 'CH', 'TJ', 'BN', 'BE', 'PD');

-- Comprobación (debe dar 0)
SELECT COUNT(*) AS quedan
FROM estudiante
WHERE UPPER(TRIM(Complemento)) IN ('LP', 'CB', 'SC', 'OR', 'PT', 'CH', 'TJ', 'BN', 'BE', 'PD');
