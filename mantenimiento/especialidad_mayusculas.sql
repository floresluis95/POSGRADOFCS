-- =====================================================================
-- 42) Especialidades en MAYÚSCULAS (también las letras con tilde)
-- =====================================================================
-- El catálogo aceptaba especialidades escritas en minúsculas, y el registro de
-- docentes usaba strtoupper, que no convierte las letras con tilde
-- ("CIRUGíA"). Desde ahora todo se guarda en mayúsculas; este script corrige lo
-- ya guardado: el nombre en el catálogo y la especialidad de cada docente.
--
-- Solo pasa a mayúsculas: no borra nada. Se puede ejecutar más de una vez.
-- =====================================================================

UPDATE especialidad SET Nombre = UPPER(Nombre) WHERE BINARY Nombre <> BINARY UPPER(Nombre);
UPDATE docente SET Especialidad = UPPER(Especialidad) WHERE Especialidad IS NOT NULL AND BINARY Especialidad <> BINARY UPPER(Especialidad);

-- Comprobación: las dos cuentas deben salir en 0
SELECT
  (SELECT COUNT(*) FROM especialidad WHERE BINARY Nombre <> BINARY UPPER(Nombre)) AS especialidades_en_minuscula,
  (SELECT COUNT(*) FROM docente WHERE BINARY Especialidad <> BINARY UPPER(Especialidad)) AS docentes_en_minuscula;
