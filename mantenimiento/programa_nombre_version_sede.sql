-- La tabla programa tenía un índice ÚNICO sobre NombrePrograma: no dejaba crear el mismo
-- programa con otra versión (V-2) ni en otra sede (La Paz empieza en V-1), aunque el
-- sistema ya lo permite. Ahora lo único es la combinación nombre + versión + sede.
-- Se puede ejecutar más de una vez (MariaDB 10.0.2+ / 10.5+ para IF [NOT] EXISTS).

-- Los programas antiguos sin versión cuentan como V-1
UPDATE programa SET Version = 'V-1' WHERE Version IS NULL OR TRIM(Version) = '';

ALTER TABLE programa DROP INDEX IF EXISTS NombrePrograma;
ALTER TABLE programa ADD UNIQUE INDEX IF NOT EXISTS programa_nombre_version_sede (NombrePrograma, Version, Sede);
