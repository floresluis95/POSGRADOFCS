/**
 * Texto de un programa en los <select> de todo el sistema (igual que EtiquetaPrograma() en
 * modelos/etiqueta-programa.php):
 *   🟢 NOMBRE DEL PROGRAMA · V-2   (activo)
 *   ⚪ NOMBRE DEL PROGRAMA · V-1   (inactivo)
 * Solo nombre y versión; si en la misma lista hay otro con el mismo nombre y versión
 * (otra sede), se agrega la sede. Devuelve texto plano: usar con .text() o escapar.
 */
(function () {
    function campo(p, nombres) {
        for (var i = 0; i < nombres.length; i++) {
            if (p[nombres[i]] !== undefined && p[nombres[i]] !== null) return String(p[nombres[i]]).trim();
        }
        return '';
    }
    function clave(p) {
        return campo(p, ['NombrePrograma', 'nombrePrograma', 'programa']).toUpperCase() + '|'
            + (campo(p, ['Version', 'version']) || 'V-1').toUpperCase();
    }
    window.etiquetaPrograma = function (p, lista) {
        p = p || {};
        var texto = campo(p, ['NombrePrograma', 'nombrePrograma', 'programa']) + ' · ' + (campo(p, ['Version', 'version']) || 'V-1');
        if (lista && lista.length) {
            var k = clave(p), iguales = 0;
            for (var i = 0; i < lista.length; i++) if (lista[i] && clave(lista[i]) === k) iguales++;
            var sede = campo(p, ['Sede', 'sede']);
            if (iguales > 1 && sede) texto += ' · ' + sede;
        }
        var estado = campo(p, ['EstadoPrograma', 'estadoPrograma', 'Estado', 'estado']);
        if (estado === '') return texto;
        var activo = estado === '1' || estado.toUpperCase() === 'ACTIVO' || estado === 'true';
        return (activo ? '🟢 ' : '⚪ ') + texto;
    };
    // Para títulos, PDF y Excel: el texto del select sin el punto de color
    window.programaSinMarca = function (texto) {
        return String(texto || '').replace(/^\s*(🟢|⚪)\s*/u, '').trim();
    };
})();
