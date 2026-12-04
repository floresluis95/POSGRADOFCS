-- =====================================================================
-- 47) Observaciones del estudiante (Matriculados)
-- =====================================================================
-- Notas del personal sobre una inscripción: pagos mal registrados, datos
-- equivocados, documentos u otros aspectos. Cada una queda PENDIENTE hasta
-- marcarla RESUELTA (con lo que se hizo). Salen en el "Informe de
-- observaciones" (Matriculados y Reportes PDF > Por programa).
--
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/observacion_inscripcion.sql
-- =====================================================================

SET SESSION sql_mode = '';

CREATE TABLE IF NOT EXISTS observacioninscripcion (
    IdObservacion INT NOT NULL AUTO_INCREMENT,
    idInscripcion INT NOT NULL,
    Tipo VARCHAR(20) NOT NULL DEFAULT 'OTRO',          -- PAGOS, DATOS, DOCUMENTOS, ACADEMICO, OTRO
    Detalle TEXT NOT NULL,
    Estado VARCHAR(12) NOT NULL DEFAULT 'PENDIENTE',   -- PENDIENTE / RESUELTA
    ResponsableRegistro VARCHAR(200) NULL,
    FechaRegistro DATETIME NOT NULL,
    Solucion VARCHAR(500) NULL,
    ResponsableSolucion VARCHAR(200) NULL,
    FechaSolucion DATETIME NULL,
    PRIMARY KEY (IdObservacion),
    KEY idx_observacion_inscripcion (idInscripcion, Estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Comprobación
SHOW COLUMNS FROM observacioninscripcion;
