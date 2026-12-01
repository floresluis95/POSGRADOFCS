/**
 * Selects con texto largo (nombres de programa, cuentas...). Estilos en
 * tema-institucional.css ("SELECTS CON TEXTO LARGO").
 *
 * - Select2: si el texto elegido no cabe en la caja, se le pone la clase
 *   .s2-largo y la caja crece para mostrarlo en dos o más líneas. Si cabe,
 *   la caja queda con el alto que le da cada pantalla.
 * - Select nativo: el navegador no deja partir el texto en líneas; se corta con
 *   "..." y el texto completo de la opción elegida queda como "title" (aparece
 *   al pasar el mouse).
 *
 * Funciona también con los selects que se crean o se llenan después (ajax).
 */
(function () {
    // ---- Select nativo: texto completo al pasar el mouse ----
    function ponerTitulo(select) {
        var opcion = select.options[select.selectedIndex];
        var texto = opcion ? opcion.text.trim() : '';
        if (texto) {
            select.setAttribute('title', texto);
        } else {
            select.removeAttribute('title');
        }
    }
    document.addEventListener('change', function (e) {
        if (e.target && e.target.tagName === 'SELECT') ponerTitulo(e.target);
    }, true);
    ['mouseover', 'focusin'].forEach(function (evento) {
        document.addEventListener(evento, function (e) {
            if (e.target && e.target.tagName === 'SELECT') ponerTitulo(e.target);
        }, true);
    });

    // ---- Select2: la caja crece si el texto no cabe ----
    function revisarSelect2(rendered) {
        var contenedor = rendered.closest('.select2-container');
        if (!contenedor || !rendered.closest('.select2-selection--single')) return;
        // Se mide sin la clase (en una línea, como lo dibuja la pantalla)
        contenedor.classList.remove('s2-largo');
        if (rendered.clientWidth > 0 && rendered.scrollWidth > rendered.clientWidth + 1) {
            contenedor.classList.add('s2-largo');
        }
    }
    function revisarTodos() {
        document.querySelectorAll('.select2-selection--single .select2-selection__rendered').forEach(revisarSelect2);
    }

    var pendiente = false;
    function revisarLuego() {
        if (pendiente) return;
        pendiente = true;
        (window.requestAnimationFrame || setTimeout)(function () {
            pendiente = false;
            revisarTodos();
        });
    }

    function iniciar() {
        revisarTodos();
        // Cambia el texto de un select2 (elegir, llenar por ajax, limpiar) o se crea uno nuevo
        new MutationObserver(function (cambios) {
            for (var i = 0; i < cambios.length; i++) {
                var nodo = cambios[i].target;
                var el = nodo.nodeType === 1 ? nodo : nodo.parentElement;
                if (el && (el.closest('.select2-selection__rendered') || (el.querySelector && el.querySelector('.select2-selection__rendered')))) {
                    revisarLuego();
                    return;
                }
            }
        }).observe(document.body, { childList: true, subtree: true, characterData: true });
        window.addEventListener('resize', revisarLuego);
        // Un select2 dentro de una ventana (modal) oculta mide 0 hasta que se abre
        if (window.jQuery) {
            jQuery(document).on('shown.bs.modal shown.bs.tab', revisarLuego);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
