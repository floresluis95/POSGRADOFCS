-- =====================================================================
-- 51) Nombres de requisitos en MAYÚSCULAS (2026-12-15)
-- =====================================================================
-- El Catálogo de requisitos ahora guarda los nombres en MAYÚSCULAS (como los
-- certificados de Costos de certificados). Este script pasa a MAYÚSCULAS los que ya
-- existen, para que todo el catálogo, el checklist de Matriculados y Mis requisitos se
-- vean uniformes. UPPER respeta las tildes (TRÁMITE, FOTOGRAFÍA).
--
-- Se puede ejecutar más de una vez.
-- En la VM: sudo mysql --default-character-set=utf8mb4 proyecto < mantenimiento/requisitos_mayusculas.sql
-- =====================================================================

SET NAMES utf8mb4;

UPDATE requisito SET Nombre = UPPER(TRIM(Nombre)) WHERE BINARY Nombre <> BINARY UPPER(TRIM(Nombre));

-- Comprobación
SELECT IdRequisito, Nombre FROM requisito ORDER BY Orden, IdRequisito;
