-- =====================================================================
-- 54) Monto propio por cuota y respaldo de inscripciones eliminadas (2026-12-17)
-- =====================================================================
-- planpagomonto: en Plan de pagos > Por estudiante > "Cambiar N° o monto de cuotas",
--   el saldo se reparte primero en partes iguales y después se puede cambiar el monto
--   de cada cuota nueva (la última se calcula sola). Aquí se guardan solo las cuotas
--   con un monto distinto al del plan; las demás siguen saliendo del plan.
-- inscripcioneliminada: Matriculados > Eliminar inscripción (solo ADM) guarda aquí una
--   copia (JSON) de la inscripción, su plan, pagos y órdenes antes de borrarlos.
--
-- Sin esta migración el sistema funciona como antes: las cuotas salen todas iguales
-- y el botón Eliminar inscripción avisa que falta.
-- No cambia datos. Se puede ejecutar más de una vez.
-- En la VM: sudo mysql proyecto < mantenimiento/plan_montos_inscripcion_eliminada.sql
-- =====================================================================

CREATE TABLE IF NOT EXISTS planpagomonto (
    idInscripcion INT NOT NULL,
    NumeroCuota INT NOT NULL,
    Monto DECIMAL(10,2) NOT NULL,
    RegistradoPor VARCHAR(200) NULL DEFAULT NULL,
    RegistradoEn DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (idInscripcion, NumeroCuota)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS inscripcioneliminada (
    IdEliminada INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    idInscripcion INT NOT NULL,
    EstudianteID INT NOT NULL,
    ProgramaID INT NOT NULL,
    Estudiante VARCHAR(200) NULL DEFAULT NULL,
    Programa VARCHAR(300) NULL DEFAULT NULL,
    Datos LONGTEXT NOT NULL,
    Motivo VARCHAR(255) NOT NULL,
    EliminadoPor VARCHAR(200) NULL DEFAULT NULL,
    EliminadoEn DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_inscripcioneliminada_estudiante (EstudianteID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Comprobación
SHOW TABLES LIKE 'planpagomonto';
SHOW TABLES LIKE 'inscripcioneliminada';
