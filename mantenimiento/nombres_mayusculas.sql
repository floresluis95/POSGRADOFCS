-- =====================================================================
-- 57) Nombres de personas en MAYÚSCULAS (2026-12-22)
-- =====================================================================
-- En los certificados, los nombres de estudiantes, docentes, tribunal, coordinador,
-- director y destinatario van siempre en MAYÚSCULAS. El sistema ya los guarda así;
-- este script pasa a MAYÚSCULAS los que quedaron guardados antes en minúsculas:
--   - Autoridades (Director y Coordinador de Posgrado): solo el nombre; el título
--     ("MSc. Ing.") va en su propia columna y no se toca.
--   - Nombre del estudiante en el Registro de documentos.
--   - Nombres de estudiantes y docentes (por si alguno antiguo no quedó en mayúsculas).
-- El tribunal y los datos de cada certificado guardado se corrigen solos al volver a
-- imprimirlos o corregirlos (sin quitarles la aprobación del decano).
-- UPPER respeta las tildes y la Ñ (GARCÍA, NÚÑEZ).
--
-- Se puede ejecutar más de una vez.
-- En la VM: sudo mysql --default-character-set=utf8mb4 proyecto < mantenimiento/nombres_mayusculas.sql
-- =====================================================================

SET NAMES utf8mb4;

UPDATE autoridad SET Nombre = UPPER(TRIM(Nombre))
WHERE BINARY Nombre <> BINARY UPPER(TRIM(Nombre));

UPDATE documentoemitido SET NombreEstudiante = UPPER(TRIM(NombreEstudiante))
WHERE NombreEstudiante IS NOT NULL AND BINARY NombreEstudiante <> BINARY UPPER(TRIM(NombreEstudiante));

UPDATE estudiante SET Nombre = UPPER(TRIM(Nombre)), Apaterno = UPPER(TRIM(Apaterno)), Amaterno = UPPER(TRIM(Amaterno))
WHERE BINARY CONCAT_WS('|', Nombre, Apaterno, Amaterno) <> BINARY CONCAT_WS('|', UPPER(TRIM(Nombre)), UPPER(TRIM(Apaterno)), UPPER(TRIM(Amaterno)));

UPDATE docente SET Nombre = UPPER(TRIM(Nombre)), Apaterno = UPPER(TRIM(Apaterno)), Amaterno = UPPER(TRIM(Amaterno))
WHERE BINARY CONCAT_WS('|', Nombre, Apaterno, Amaterno) <> BINARY CONCAT_WS('|', UPPER(TRIM(Nombre)), UPPER(TRIM(Apaterno)), UPPER(TRIM(Amaterno)));

-- Comprobación
SELECT Cargo, Titulo, Nombre FROM autoridad;
