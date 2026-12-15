-- =====================================================================
-- 49) Otros certificados: precio por grado y orden de pago (2026-12-15)
-- =====================================================================
-- En Costos de certificados, al crear un certificado "sin documento" se pregunta si
-- se cobra con orden de pago. Su precio ya no es uno solo: pasa al tarifario y se
-- define por grado académico (configuracion, clave COSTO_CERT_SD<id>_<GRADO>, igual
-- que los certificados generados). La columna Monto queda como precio anterior: se
-- muestra en el tarifario mientras el ADM no guarde el precio de cada grado.
--
-- Los certificados con orden de pago se cobran en Matriculados > Gestión de pagos >
-- Certificados, con la misma secuencia que las clínicas: orden PENDIENTE en ordenpago
-- (Observaciones = 'CERTIFICADO', cuenta CERTIFICADOS del programa) -> PDF de la
-- orden -> voucher con foto -> la orden queda CONFIRMADA y el pago se registra en
-- documentoemitido (SIN_DOCUMENTO), así cuenta para la titulación, los recibos y
-- Pagos recibidos.
--
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/certificado_orden_pago.sql
-- =====================================================================

SET SESSION sql_mode = '';

-- 1 = se cobra con orden de pago (pestaña Certificados de Gestión de pagos)
ALTER TABLE certificadosindocumento
    ADD COLUMN IF NOT EXISTS GeneraOrden TINYINT(1) NOT NULL DEFAULT 0 AFTER Monto;

-- Qué certificado cobra cada orden y, al validarla, su voucher (con foto) y el
-- registro que se creó en documentoemitido
CREATE TABLE IF NOT EXISTS ordenpagocertificado (
    IdOrdenPago INT(11) NOT NULL PRIMARY KEY,
    IdCertificadoSD INT(11) NOT NULL,
    NombreCertificado VARCHAR(150) NOT NULL,
    IdDocumento INT(11) NULL DEFAULT NULL,
    FechaPago DATE NULL DEFAULT NULL,
    NumeroVoucher VARCHAR(60) NULL DEFAULT NULL,
    FotoVoucher MEDIUMBLOB NULL DEFAULT NULL,
    ResponsableRegistro VARCHAR(200) NULL DEFAULT NULL,
    FechaRegistro DATETIME NULL DEFAULT NULL,
    KEY idx_opc_certificado (IdCertificadoSD),
    KEY idx_opc_documento (IdDocumento),
    CONSTRAINT fk_opc_orden FOREIGN KEY (IdOrdenPago) REFERENCES ordenpago (IdOrdenPago) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Comprobación
SHOW COLUMNS FROM certificadosindocumento LIKE 'GeneraOrden';
SHOW TABLES LIKE 'ordenpagocertificado';
