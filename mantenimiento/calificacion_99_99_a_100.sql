-- Cuando calificacion.Nota era DECIMAL(4,2) un 100 se guardaba como 99.99 (ver
-- calificacion_nota_100.sql). Las notas son enteras, así que 99.99 siempre fue un 100.
-- Se puede ejecutar más de una vez.

-- Primero, que quepa el 100 (lo mismo que calificacion_nota_100.sql, por si no se ejecutó)
ALTER TABLE calificacion MODIFY Nota DECIMAL(5,2) NULL DEFAULT NULL;

UPDATE calificacion SET Nota = 100 WHERE Nota = 99.99;

-- Revisión: otras notas con decimales (no se cambian solas; deberían ser 0 filas)
SELECT CalificacionID, EstudianteID, ProgramaId, Idmodulo, Nota
FROM calificacion
WHERE Nota IS NOT NULL AND Nota <> FLOOR(Nota);
