-- Migración 39: calendario de pagos del programa (página "Plan de pagos", ADM y SEC).
-- Se puede ejecutar más de una vez (MariaDB 10.0.2+ para IF NOT EXISTS).

-- 1) Por programa: las cuotas vencen al INICIO o al FINAL de cada módulo; quién y cuándo
--    lo definió. NULL = el programa todavía no tiene calendario (las órdenes de cuota
--    siguen como antes: fecha límite a 5 días y el siguiente módulo libre).
--    PERIODICO = cada PagoCadaMeses meses, el día PagoDia, desde el mes de PagoDesde
--    (si cae sábado o domingo, el lunes siguiente).
ALTER TABLE programa
    ADD COLUMN IF NOT EXISTS VencimientoCuota ENUM('INICIO', 'FINAL', 'PERIODICO') NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS VencimientoDefinidoPor VARCHAR(200) NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS VencimientoDefinidoEn DATETIME NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS PagoCadaMeses TINYINT NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS PagoDia TINYINT NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS PagoDesde DATE NULL DEFAULT NULL;
-- (si la columna ya existía solo con INICIO/FINAL)
ALTER TABLE programa MODIFY COLUMN VencimientoCuota ENUM('INICIO', 'FINAL', 'PERIODICO') NULL DEFAULT NULL;

-- 2) Por módulo: fecha límite de pago fijada a mano (NULL = la del inicio o final del módulo,
--    y sigue a la fecha del módulo si este se reprograma).
ALTER TABLE modulos
    ADD COLUMN IF NOT EXISTS FechaLimitePago DATE NULL DEFAULT NULL;

-- 3) Excepción por estudiante: plazo ampliado de una cuota (fecha posterior a la del calendario, con motivo).
CREATE TABLE IF NOT EXISTS planpagofecha (
    IdPlanPagoFecha INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    idInscripcion INT NOT NULL,
    NumeroCuota INT NOT NULL,
    FechaVence DATE NOT NULL,
    RegistradoPor VARCHAR(200) NULL DEFAULT NULL,
    RegistradoEn DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_planpagofecha_cuota (idInscripcion, NumeroCuota)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
-- Solo sirve para AMPLIAR el plazo (fecha posterior a la del calendario), con su motivo
ALTER TABLE planpagofecha
    ADD COLUMN IF NOT EXISTS Motivo VARCHAR(255) NULL DEFAULT NULL;

-- 4) Excepción por estudiante: cambio del N° de cuotas. Las cuotas ya generadas (pagadas)
--    quedan fijas (CuotasFijas, con el monto de sus órdenes); lo que falta se reparte en
--    las cuotas nuevas con el MontoCuota nuevo. Cada cambio queda en pagoprogramacambio.
ALTER TABLE pagoprograma
    ADD COLUMN IF NOT EXISTS CuotasFijas INT NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS pagoprogramacambio (
    IdCambio INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    IdPagoPrograma INT NOT NULL,
    idInscripcion INT NOT NULL,
    NumeroCuotasAnterior INT NULL,
    MontoCuotaAnterior DECIMAL(10,2) NULL,
    NumeroCuotasNuevo INT NOT NULL,
    MontoCuotaNuevo DECIMAL(10,2) NOT NULL,
    CuotasGeneradas INT NOT NULL DEFAULT 0,
    MontoPagado DECIMAL(10,2) NOT NULL DEFAULT 0,
    Motivo VARCHAR(255) NOT NULL,
    RegistradoPor VARCHAR(200) NULL DEFAULT NULL,
    RegistradoEn DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_pagoprogramacambio_inscripcion (idInscripcion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
