<?php
/**
 * Feriados de Bolivia (nacionales) y de Oruro (departamental), calculados por año:
 * no usa la base de datos. Lo usa el registro de calificaciones, que no admite
 * domingos ni feriados como fecha de registro.
 *
 * Los móviles (Carnaval, Viernes Santo, Corpus Christi) salen de la fecha de Pascua.
 * Según el D.S. 1210, si 1 de enero, 1 de mayo, 2 de noviembre o 25 de diciembre
 * caen en domingo, el feriado pasa al lunes.
 */
class Feriados
{
    /**
     * Feriados de un año: ['AAAA-MM-DD' => 'Nombre'].
     */
    public static function DelAnio($anio)
    {
        $anio = (int) $anio;
        $lista = [];
        $agregar = function ($fecha, $nombre) use (&$lista) {
            $lista[$fecha] = isset($lista[$fecha]) ? $lista[$fecha] . ' / ' . $nombre : $nombre;
        };

        // Fijos; los del D.S. 1210 se corren al lunes si caen en domingo
        $fijos = [
            ['01-01', 'Año Nuevo', true],
            ['01-22', 'Día del Estado Plurinacional', false],
            ['02-10', 'Aniversario de Oruro', false],
            ['05-01', 'Día del Trabajo', true],
            ['06-21', 'Año Nuevo Andino Amazónico', false],
            ['08-06', 'Día de la Independencia', false],
            ['11-02', 'Día de Todos los Difuntos', true],
            ['12-25', 'Navidad', true],
        ];
        foreach ($fijos as $f) {
            $fecha = new DateTime("$anio-{$f[0]}");
            $agregar($fecha->format('Y-m-d'), $f[1]);
            if ($f[2] && $fecha->format('w') === '0') {
                $fecha->modify('+1 day');
                $agregar($fecha->format('Y-m-d'), $f[1] . ' (traslado)');
            }
        }

        // Móviles, a partir del domingo de Pascua
        $pascua = self::Pascua($anio);
        $moviles = [
            [-48, 'Lunes de Carnaval'],
            [-47, 'Martes de Carnaval'],
            [-2, 'Viernes Santo'],
            [60, 'Corpus Christi'],
        ];
        foreach ($moviles as $m) {
            $fecha = clone $pascua;
            $fecha->modify(($m[0] >= 0 ? '+' : '') . $m[0] . ' days');
            $agregar($fecha->format('Y-m-d'), $m[1]);
        }

        ksort($lista);
        return $lista;
    }

    /**
     * Feriados de varios años seguidos (para mandarlos a la pantalla).
     */
    public static function Rango($desde, $hasta)
    {
        $lista = [];
        for ($a = (int) $desde; $a <= (int) $hasta; $a++) {
            $lista += self::DelAnio($a);
        }
        return $lista;
    }

    /**
     * Regla común de la fecha de las notas de un módulo (registro y aprobación):
     * fecha válida, no posterior a hoy, posterior a la fecha final del módulo, ni
     * domingo ni feriado.
     * @param string $fecha 'AAAA-MM-DD'
     * @param string|null $fechaFinal fecha final del módulo ('AAAA-MM-DD') o null
     * @param string $nombre cómo se llama la fecha en el mensaje ("La fecha de registro")
     * @return string|null mensaje de error, o null si la fecha sirve
     */
    public static function ProblemaFechaNotas($fecha, $fechaFinal, $nombre = 'La fecha')
    {
        $fecha = trim((string) $fecha);
        $d = DateTime::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) {
            return $nombre . ' no es válida';
        }
        if ($fecha > date('Y-m-d')) {
            return $nombre . ' no puede ser posterior a hoy';
        }
        if ($fechaFinal && $fecha <= substr($fechaFinal, 0, 10)) {
            return $nombre . ' debe ser posterior a la fecha final del módulo (' . date('d/m/Y', strtotime($fechaFinal)) . ')';
        }
        if ($d->format('w') === '0') {
            return $nombre . ' no puede ser domingo';
        }
        $feriado = self::Nombre($fecha);
        if ($feriado !== null) {
            return $nombre . ' no puede ser feriado (' . $feriado . ')';
        }
        return null;
    }

    /**
     * Nombre del feriado de esa fecha ('AAAA-MM-DD') o null si no es feriado.
     */
    public static function Nombre($fecha)
    {
        $lista = self::DelAnio(substr($fecha, 0, 4));
        return $lista[$fecha] ?? null;
    }

    /**
     * Domingo de Pascua (calendario gregoriano, algoritmo de Meeus/Jones/Butcher):
     * no depende de la extensión calendar de PHP.
     */
    private static function Pascua($anio)
    {
        $a = $anio % 19;
        $b = intdiv($anio, 100);
        $c = $anio % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
        return new DateTime(sprintf('%04d-%02d-%02d', $anio, $mes, $dia));
    }
}
