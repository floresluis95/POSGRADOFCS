-- =====================================================================
-- 50) Requisitos que se cobran con orden de pago (2026-12-15)
-- =====================================================================
-- Requiere la 49 (certificado_orden_pago.sql).
-- En Catálogo de requisitos, al crear un requisito se pregunta si se cobra con orden
-- de pago (ej.: Pro Biblioteca). Si se cobra, el requisito queda ligado a un "otro
-- certificado" (certificadosindocumento, GeneraOrden = 1) con el mismo nombre: su
-- precio por grado se pone en Costos de certificados y la orden se genera en
-- Matriculados > Gestión de pagos > Certificados (o con el botón "Generar orden" del
-- checklist de requisitos). Al validar el voucher, el requisito queda entregado solo.
--
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/requisito_orden_pago.sql
-- =====================================================================

SET SESSION sql_mode = '';

ALTER TABLE requisito
    ADD COLUMN IF NOT EXISTS IdCertificadoSD INT(11) NULL DEFAULT NULL AFTER Automatico;

-- Índice y clave foránea solo si aún no existen (para poder repetir el script)
SET @hay = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
            WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'requisito'
              AND CONSTRAINT_NAME = 'fk_requisito_certificadosd');
SET @sql = IF(@hay = 0,
    'ALTER TABLE requisito ADD CONSTRAINT fk_requisito_certificadosd FOREIGN KEY (IdCertificadoSD) REFERENCES certificadosindocumento (IdCertificadoSD) ON DELETE SET NULL',
    'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Comprobación
SHOW COLUMNS FROM requisito LIKE 'IdCertificadoSD';
