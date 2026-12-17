<?php
/**
 * Texto del programa en la orden de pago de matrícula (o del programa completo):
 * "ESPECIALIDAD EN ARMONIZACIÓN OROFACIAL MATRÍCULA", "DIPLOMADO EN CIRUGÍAS ESTÉTICAS ... MATRÍCULA"
 * (empieza con el nombre del programa, sin "PROGRAMA DE POSGRADO EN...", 2026-12-17).
 * El nombre del programa a veces ya empieza con el grado ("ESPECIALIDAD DE ...",
 * "DIPLOMADO CIRUGÍAS ...", con o sin "DE"/"EN" y con o sin tilde): se quita para no
 * repetirlo.
 * El grado va con tilde (la BD guarda MAESTRIA).
 * La palabra final (MATRÍCULA / PROGRAMA COMPLETO) la usa la orden impresa para
 * llenar "Tipo de pago" (ver orden-pago-pdf-render.php).
 * Lo usan orden-pago-pdf.php y ajax/ordenpago.ajax.php (obtenerPreregistro).
 */
function textoProgramaOrdenPago($grado, $nombrePrograma, $version, $programaCompleto, $conMatricula = false)
{
    $grado = preg_replace('/\s+/u', ' ', mb_strtoupper(trim((string)$grado), 'UTF-8'));
    $grado = strtr($grado, ['MAESTRIA' => 'MAESTRÍA']);
    $nombre = preg_replace('/\s+/u', ' ', mb_strtoupper(trim((string)$nombrePrograma), 'UTF-8'));

    // Grados que pueden venir al inicio del nombre: los conocidos y el del propio programa
    $grados = ['POSDOCTORADO', 'DOCTORADO', 'MAESTRIA', 'ESPECIALIDAD', 'DIPLOMADO', 'CURSO'];
    $sinTildeGrado = strtr($grado, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    if ($sinTildeGrado !== '' && !in_array($sinTildeGrado, $grados, true)) {
        array_unshift($grados, $sinTildeGrado);
    }
    // Cada vocal acepta su versión con tilde (MAESTRIA / MAESTRÍA)
    $patrones = array_map(function ($g) {
        return strtr(preg_quote($g, '/'), ['A' => '[AÁ]', 'E' => '[EÉ]', 'I' => '[IÍ]', 'O' => '[OÓ]', 'U' => '[UÚ]']);
    }, $grados);
    // Se quita el grado y su DE/EN; el artículo que traiga (LA, EL, LAS, LOS) se respeta:
    // 'ESPECIALIDAD DE ARMONIZACIÓN' → 'ARMONIZACIÓN'; 'DIPLOMADO EN LA ATENCIÓN' → 'LA ATENCIÓN'
    $nombre = preg_replace(
        '/^(?:' . implode('|', $patrones) . ')(?:\s+(?:EN|DE))?\s+/u',
        '',
        $nombre
    );

    // No se imprime la versión "V-1": es la base y no aporta nada al nombre
    $mostrarVersion = !empty($version) && mb_strtoupper($version, 'UTF-8') !== 'V-1';

    return $grado . ' EN ' . $nombre .
        ($mostrarVersion ? ' "' . mb_strtoupper($version, 'UTF-8') . '"' : '') .
        ' ' . ($programaCompleto ? ($conMatricula ? 'MATRÍCULA Y PROGRAMA COMPLETO' : 'PROGRAMA COMPLETO') : 'MATRÍCULA');
}
