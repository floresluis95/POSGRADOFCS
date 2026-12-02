-- =====================================================================
-- 43) Al Contado sin matrícula: la orden va a la cuenta de CUOTAS
-- =====================================================================
-- Una orden de Pre-Registro "Al Contado sin matrícula" (PagoCompleto = 1) cobra el
-- programa completo, pero se le asignaba una cuenta de MATRÍCULA. Desde ahora el
-- sistema le pone la cuenta de CUOTAS del programa. Este script corrige las órdenes
-- de ese tipo que siguen PENDIENTES (aún sin pagar): les pone la cuenta principal de
-- CUOTAS de su programa. Las ya pagadas NO se tocan (el estudiante depositó en la
-- cuenta que decía su orden).
--
-- No borra nada. Se puede ejecutar más de una vez.
-- =====================================================================

-- Antes: órdenes pendientes que se van a corregir
SELECT op.IdOrdenPago, op.NumeroOrden, op.ProgramaID, pc.NumeroCuenta AS CuentaActual
FROM ordenpago op
INNER JOIN programacuenta pc ON pc.ProgramaCuentaID = op.ProgramaCuentaID
WHERE op.PagoCompleto = 1 AND op.Estado = 'PENDIENTE' AND pc.TipoCuenta = 'MATRICULA';

UPDATE ordenpago op
INNER JOIN programacuenta actual ON actual.ProgramaCuentaID = op.ProgramaCuentaID
INNER JOIN programacuenta cuotas ON cuotas.ProgramaID = op.ProgramaID
       AND cuotas.TipoCuenta = 'CUOTAS' AND cuotas.Principal = 1 AND cuotas.Estado = 1
SET op.ProgramaCuentaID = cuotas.ProgramaCuentaID
WHERE op.PagoCompleto = 1 AND op.Estado = 'PENDIENTE' AND actual.TipoCuenta = 'MATRICULA';

-- Comprobación: debe salir 0 (si sale más, ese programa no tiene cuenta principal de CUOTAS)
SELECT COUNT(*) AS pendientes_con_cuenta_de_matricula
FROM ordenpago op
INNER JOIN programacuenta pc ON pc.ProgramaCuentaID = op.ProgramaCuentaID
WHERE op.PagoCompleto = 1 AND op.Estado = 'PENDIENTE' AND pc.TipoCuenta = 'MATRICULA';
