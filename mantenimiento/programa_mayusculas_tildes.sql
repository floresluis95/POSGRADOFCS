-- Los programas se guardaban con strtoupper() de PHP, que no pasa a mayúscula las letras
-- con tilde ni la ñ: "Maestría" quedaba "MAESTRíA". Desde ahora se usa mb_strtoupper().
-- Este script corrige los programas ya guardados (UPPER de MySQL sí convierte í→Í, ñ→Ñ).
-- Solo toca las filas que tienen alguna minúscula; se puede ejecutar más de una vez.
UPDATE programa
SET NombrePrograma = UPPER(NombrePrograma),
    Sede           = UPPER(Sede),
    Detalle        = UPPER(Detalle),
    Sigla          = UPPER(Sigla)
WHERE BINARY NombrePrograma <> BINARY UPPER(NombrePrograma)
   OR BINARY Sede           <> BINARY UPPER(Sede)
   OR BINARY Detalle        <> BINARY UPPER(Detalle)
   OR BINARY Sigla          <> BINARY UPPER(Sigla);
