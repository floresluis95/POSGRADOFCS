<?php
/**
 * Texto de un programa en los <select> de todo el sistema (2026-12-02):
 *   🟢 NOMBRE DEL PROGRAMA · V-2   (activo)
 *   ⚪ NOMBRE DEL PROGRAMA · V-1   (inactivo)
 * Solo nombre y versión. Si en la misma lista hay otro programa con el mismo nombre y
 * versión (en otra sede), se agrega la sede para distinguirlos.
 * El mismo formato en JS: vistas/recursos/assets/js/scripts/etiqueta-programa.js
 */
if (!function_exists('EtiquetaPrograma')) {
    /** Clave nombre+versión para saber si hay que mostrar la sede. */
    function ClaveEtiquetaPrograma(array $p)
    {
        $nombre = $p['NombrePrograma'] ?? $p['nombrePrograma'] ?? $p['programa'] ?? '';
        $version = $p['Version'] ?? $p['version'] ?? '';
        return mb_strtoupper(trim($nombre), 'UTF-8') . '|' . mb_strtoupper(trim($version ?: 'V-1'), 'UTF-8');
    }

    /**
     * @param array $p     fila del programa (NombrePrograma, Version, Estado y, si hace falta, Sede)
     * @param array|null $lista todas las filas del mismo select (para detectar nombre+versión repetidos)
     * @return string texto plano (escapar con htmlspecialchars al imprimir)
     */
    function EtiquetaPrograma(array $p, $lista = null)
    {
        $nombre = trim($p['NombrePrograma'] ?? $p['nombrePrograma'] ?? $p['programa'] ?? '');
        $version = trim($p['Version'] ?? $p['version'] ?? '') ?: 'V-1';
        $estado = $p['EstadoPrograma'] ?? $p['estadoPrograma'] ?? $p['Estado'] ?? $p['estado'] ?? null;
        $activo = $estado === null ? null : ((string)$estado === '1' || strtoupper((string)$estado) === 'ACTIVO');
        $texto = $nombre . ' · ' . $version;

        if (is_array($lista)) {
            $clave = ClaveEtiquetaPrograma($p);
            $iguales = 0;
            foreach ($lista as $otro) {
                if (is_array($otro) && ClaveEtiquetaPrograma($otro) === $clave) $iguales++;
            }
            $sede = trim($p['Sede'] ?? $p['sede'] ?? '');
            if ($iguales > 1 && $sede !== '') $texto .= ' · ' . $sede;
        }
        if ($activo === null) return $texto;
        return ($activo ? '🟢 ' : '⚪ ') . $texto;
    }
}
