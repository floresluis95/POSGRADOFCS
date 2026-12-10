/**
 * Foto del voucher: tomar con cámara y recortar antes de subir.
 *
 * Se activa en cualquier <input type="file" data-captura-foto>, también en los que se
 * crean después por JavaScript (p. ej. la pestaña Clínicas). Agrega un botón "Cámara"
 * junto al campo y, cada vez que se elige o se toma una imagen, abre una ventana para
 * recortarla y girarla. El resultado (JPEG) reemplaza el archivo del propio input y se
 * dispara su evento "change", así cada pantalla sigue con su vista previa y su envío
 * de siempre. Los PDF se dejan tal cual.
 *
 * La cámara del navegador (getUserMedia) solo está permitida en HTTPS o en localhost.
 * Sin eso, en un celular se abre la cámara del teléfono (input con capture) y en una
 * PC se avisa que hay que usar HTTPS o elegir un archivo.
 */
(function ($) {
    'use strict';

    const SELECTOR = 'input[type="file"][data-captura-foto]';
    // Lado mayor de la imagen final: suficiente para leer un voucher y liviana (< 5 MB)
    const LADO_MAXIMO = 2000;
    const CALIDAD_JPEG = 0.9;

    let cropper = null;
    let inputDestino = null;
    let nombreOriginal = 'voucher';
    let streamCamara = null;
    let animacionVista = null;
    // Cada apertura de cámara tiene su número: así una revisión de imagen verde que
    // llega tarde (de una cámara ya cerrada) no hace nada.
    let intentoCamara = 0;
    let revisionVerde = null;
    // Giro de la vista de la cámara (0, 90, 180 o 270); se recuerda en este navegador
    let giroVista = (function () {
        try { return (parseInt(localStorage.getItem('capturaFotoGiro'), 10) || 0) % 360; } catch (e) { return 0; }
    })();

    const esCelular = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
    const camaraDisponible = !!(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);

    // ------------------------------------------------------------------
    // Ventanas (se crean una sola vez para toda la página)
    // ------------------------------------------------------------------
    function crearModales() {
        if ($('#modalCapturaRecorte').length) return;

        $('body').append(
            '<div class="modal fade captura-foto-modal" id="modalCapturaCamara" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">' +
              '<div class="modal-dialog modal-lg modal-dialog-centered" role="document">' +
                '<div class="modal-content">' +
                  '<div class="modal-header"><h5 class="modal-title"><i class="fa fa-camera"></i> Tomar foto del voucher</h5>' +
                    '<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>' +
                  '<div class="modal-body">' +
                    '<div class="form-group mb-2" id="capturaCamaraElegir">' +
                      '<label for="capturaCamaraLista" class="mb-1 small font-weight-bold">Cámara</label>' +
                      '<div class="input-group input-group-sm">' +
                        '<select class="form-control" id="capturaCamaraLista"><option value="">Buscando cámaras...</option></select>' +
                        '<div class="input-group-append">' +
                          '<button type="button" class="btn btn-outline-secondary" id="capturaCamaraBuscar" title="Volver a buscar cámaras (p. ej. después de conectar una por USB)">' +
                            '<i class="fa fa-sync-alt"></i> Buscar</button>' +
                        '</div>' +
                      '</div>' +
                      '<small class="text-muted" id="capturaCamaraCantidad"></small>' +
                    '</div>' +
                    // El video queda oculto: se muestra en el lienzo, ya girado y con la
                    // forma de la cámara (horizontal o vertical)
                    '<div class="captura-foto-video"><video id="capturaCamaraVideo" autoplay playsinline muted></video><canvas id="capturaCamaraVista"></canvas></div>' +
                    '<div class="alert alert-warning small mt-2 mb-0" id="capturaCamaraAviso" style="display:none;"></div>' +
                    '<div class="captura-foto-barra">' +
                      '<button type="button" class="btn btn-outline-secondary" id="capturaCamaraGirar" title="Girar la vista 90° (si la cámara está de costado o el voucher está vertical)">' +
                        '<i class="fa fa-redo"></i> Girar vista</button>' +
                      '<small class="text-muted">Voucher sobre una superficie lisa y con buena luz. Después podrá recortarlo.</small>' +
                    '</div>' +
                  '</div>' +
                  '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>' +
                    '<button type="button" class="btn btn-primary" id="capturaCamaraTomar"><i class="fa fa-camera"></i> Tomar foto</button>' +
                  '</div>' +
                '</div>' +
              '</div>' +
            '</div>' +

            '<div class="modal fade captura-foto-modal" id="modalCapturaRecorte" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">' +
              '<div class="modal-dialog modal-lg modal-dialog-centered" role="document">' +
                '<div class="modal-content">' +
                  '<div class="modal-header"><h5 class="modal-title"><i class="fa fa-crop"></i> Recortar imagen</h5>' +
                    '<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>' +
                  '<div class="modal-body">' +
                    '<div class="captura-foto-lienzo"><img id="capturaRecorteImagen" alt="Imagen a recortar"></div>' +
                    '<div class="captura-foto-barra">' +
                      '<button type="button" class="btn btn-outline-secondary" data-captura-accion="girar-izq" title="Girar a la izquierda"><i class="fa fa-undo"></i> Izquierda</button>' +
                      '<button type="button" class="btn btn-outline-secondary" data-captura-accion="girar-der" title="Girar a la derecha"><i class="fa fa-redo"></i> Derecha</button>' +
                      '<button type="button" class="btn btn-outline-secondary" data-captura-accion="todo" title="Seleccionar toda la imagen"><i class="fa fa-expand"></i> Toda la imagen</button>' +
                      '<small class="text-muted">Arrastre las esquinas del recuadro para dejar solo el voucher.</small>' +
                    '</div>' +
                  '</div>' +
                  '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-outline-secondary mr-auto" id="capturaRecorteSinCambios">Usar sin recortar</button>' +
                    '<button type="button" class="btn btn-primary" id="capturaRecorteUsar"><i class="fa fa-check"></i> Recortar y usar</button>' +
                  '</div>' +
                '</div>' +
              '</div>' +
            '</div>'
        );

        // Varias ventanas abiertas a la vez (esta sobre la del formulario): al cerrar la
        // de arriba, el body debe seguir con "modal-open" para que la de abajo haga scroll.
        $('.captura-foto-modal').on('hidden.bs.modal', function () {
            if ($('.modal.show').length) $('body').addClass('modal-open');
        });
        $('.captura-foto-modal').on('shown.bs.modal', function () {
            $('.modal-backdrop').last().addClass('captura-foto-backdrop');
        });

        $('#modalCapturaCamara').on('hidden.bs.modal', detenerCamara);
        $('#capturaCamaraLista').on('change', function () {
            if (!this.value) return;
            guardarCamaraElegida(this.value);
            iniciarCamara(this.value);
        });
        $('#capturaCamaraBuscar').on('click', function () {
            iniciarCamara($('#capturaCamaraLista').val() || null);
        });
        // Cámara conectada o desconectada con la ventana abierta: se actualiza la lista
        if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) {
            navigator.mediaDevices.addEventListener('devicechange', function () {
                if (streamCamara) listarCamaras();
            });
        }
        $('#capturaCamaraGirar').on('click', function () {
            giroVista = (giroVista + 90) % 360;
            try { localStorage.setItem('capturaFotoGiro', String(giroVista)); } catch (e) { /* sin almacenamiento */ }
        });
        $('#capturaCamaraTomar').on('click', tomarFoto);

        $('#modalCapturaRecorte').on('shown.bs.modal', iniciarRecorte);
        $('#modalCapturaRecorte').on('hidden.bs.modal', function () {
            if (cropper) { cropper.destroy(); cropper = null; }
        });
        $('[data-captura-accion]').on('click', function () {
            if (!cropper) return;
            const accion = $(this).data('captura-accion');
            if (accion === 'girar-izq') girarImagen(-90);
            if (accion === 'girar-der') girarImagen(90);
            if (accion === 'todo') cropper.setCropBoxData(cropper.getCanvasData());
        });
        $('#capturaRecorteUsar').on('click', function () { guardarResultado(true); });
        $('#capturaRecorteSinCambios').on('click', function () { guardarResultado(false); });
    }

    // ------------------------------------------------------------------
    // Botón "Cámara" junto a cada campo
    // ------------------------------------------------------------------
    function prepararInput(input) {
        if (input.dataset.capturaListo) return;
        input.dataset.capturaListo = '1';

        const $boton = $('<button type="button" class="btn btn-sm btn-outline-primary captura-foto-boton mt-1">' +
            '<i class="fa fa-camera"></i> Cámara</button>').attr('title', 'Tomar foto con la cámara');
        // En un "custom-file" de Bootstrap el botón va debajo del recuadro, no dentro
        const $ancla = $(input).closest('.custom-file').length ? $(input).closest('.custom-file') : $(input);
        $ancla.after($boton);
        $boton.on('click', function () { abrirCamara(input); });
    }

    function prepararTodos(contexto) {
        $(contexto || document).find(SELECTOR).addBack(SELECTOR).each(function () { prepararInput(this); });
    }

    // ------------------------------------------------------------------
    // Cámara
    // ------------------------------------------------------------------
    function abrirCamara(input) {
        inputDestino = input;

        if (!camaraDisponible) {
            if (esCelular) {
                // Cámara del teléfono: funciona también sin HTTPS
                const $tmp = $('<input type="file" accept="image/*" capture="environment" style="display:none;">').appendTo('body');
                $tmp.on('change', function () {
                    if (this.files[0]) abrirRecorte(input, this.files[0]);
                    $tmp.remove();
                });
                $tmp.trigger('click');
                return;
            }
            avisar('Cámara no disponible',
                'El navegador solo permite usar la cámara si el sistema se abre con HTTPS (o en el mismo equipo del servidor). ' +
                'Mientras tanto, tome la foto o escanee el voucher y elíjalo con el botón de archivo.');
            return;
        }

        $('#modalCapturaCamara').modal('show');
        // Se abre con la última cámara elegida en este navegador (si sigue conectada)
        iniciarCamara(camaraGuardada());
    }

    function camaraGuardada() {
        try { return localStorage.getItem('capturaFotoCamara') || null; } catch (e) { return null; }
    }

    function guardarCamaraElegida(idDispositivo) {
        try { localStorage.setItem('capturaFotoCamara', idDispositivo); } catch (e) { /* sin almacenamiento */ }
    }

    // Cámaras que solo dan imagen en 640x480 (p. ej. DroidCam gratis): se recuerdan en
    // este navegador para abrirlas directo en esa resolución la próxima vez.
    function esCamaraBasica(idDispositivo) {
        try { return !!idDispositivo && localStorage.getItem('capturaFotoBasica_' + idDispositivo) === '1'; } catch (e) { return false; }
    }
    function marcarCamaraBasica(idDispositivo) {
        try { if (idDispositivo) localStorage.setItem('capturaFotoBasica_' + idDispositivo, '1'); } catch (e) { /* sin almacenamiento */ }
    }

    function avisoCamara(html) {
        const $aviso = $('#capturaCamaraAviso');
        if (html) $aviso.html(html).show(); else $aviso.hide().empty();
    }

    function iniciarCamara(idDispositivo, esReintento, basica) {
        detenerCamara();
        if (!basica) avisoCamara('');
        basica = !!basica || esCamaraBasica(idDispositivo);
        // Alta resolución para leer bien el voucher; algunas cámaras virtuales (DroidCam)
        // con 1920x1080 mandan solo imagen verde, por eso existe el modo 640x480.
        const tamano = basica
            ? { width: { ideal: 640 }, height: { ideal: 480 } }
            : { width: { ideal: 1920 }, height: { ideal: 1080 } };
        const video = idDispositivo
            ? $.extend({ deviceId: { exact: idDispositivo } }, tamano)
            : $.extend({ facingMode: 'environment' }, tamano);
        const intento = ++intentoCamara;

        navigator.mediaDevices.getUserMedia({ video: video, audio: false })
            .then(function (stream) {
                streamCamara = stream;
                document.getElementById('capturaCamaraVideo').srcObject = stream;
                dibujarVista();
                revisarImagenVerde(intento, idDispositivo, basica);
                return listarCamaras();
            })
            .catch(function (error) {
                const nombre = error && error.name;
                // La cámara guardada ya no está (desconectada): se prueba con la predeterminada
                if (idDispositivo && !esReintento && (nombre === 'OverconstrainedError' || nombre === 'NotFoundError')) {
                    iniciarCamara(null, true);
                    return;
                }
                $('#modalCapturaCamara').modal('hide');
                let texto = 'No se encontró una cámara conectada a este equipo.';
                if (nombre === 'NotAllowedError' || nombre === 'SecurityError') {
                    texto = 'El navegador no dio permiso para usar la cámara. Revise el ícono de la cámara junto a la dirección y permítalo.';
                } else if (nombre === 'NotReadableError' || nombre === 'AbortError') {
                    texto = 'La cámara está siendo usada por otro programa (Zoom, Teams, WhatsApp, etc.). Ciérrelo e intente de nuevo.';
                }
                avisar('No se pudo abrir la cámara', texto);
            });
    }

    // Llena el selector con todas las cámaras del equipo y marca la que está en uso
    function listarCamaras() {
        return navigator.mediaDevices.enumerateDevices().then(function (dispositivos) {
            const camaras = dispositivos.filter(function (d) { return d.kind === 'videoinput'; });
            const actual = streamCamara ? streamCamara.getVideoTracks()[0].getSettings().deviceId : '';
            $('#capturaCamaraLista').html(camaras.map(function (c, i) {
                return '<option value="' + c.deviceId + '"' + (c.deviceId === actual ? ' selected' : '') + '>' +
                    $('<div>').text(c.label || ('Cámara ' + (i + 1))).html() + '</option>';
            }).join(''));
            $('#capturaCamaraCantidad').text(camaras.length === 1
                ? 'Se encontró 1 cámara.'
                : 'Se encontraron ' + camaras.length + ' cámaras. Elija la que quiera usar.');
        });
    }

    // Dibuja el cuadro actual del video en un lienzo, girado según giroVista. El lienzo
    // toma la forma del resultado: una cámara vertical (o girada) se ve vertical.
    function dibujarCuadro(lienzo, video) {
        const ancho = video.videoWidth;
        const alto = video.videoHeight;
        const deCostado = giroVista % 180 !== 0;
        const anchoLienzo = deCostado ? alto : ancho;
        const altoLienzo = deCostado ? ancho : alto;
        if (lienzo.width !== anchoLienzo) lienzo.width = anchoLienzo;
        if (lienzo.height !== altoLienzo) lienzo.height = altoLienzo;
        const ctx = lienzo.getContext('2d');
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.translate(anchoLienzo / 2, altoLienzo / 2);
        ctx.rotate(giroVista * Math.PI / 180);
        ctx.drawImage(video, -ancho / 2, -alto / 2);
    }

    function dibujarVista() {
        cancelAnimationFrame(animacionVista);
        const video = document.getElementById('capturaCamaraVideo');
        const lienzo = document.getElementById('capturaCamaraVista');
        (function cuadro() {
            if (!streamCamara) return;
            if (video.videoWidth) dibujarCuadro(lienzo, video);
            animacionVista = requestAnimationFrame(cuadro);
        })();
    }

    // ¿El cuadro es casi todo verde liso? Es lo que manda DroidCam cuando no está
    // conectado al celular o no acepta la resolución pedida.
    function cuadroVerde(video) {
        if (!video.videoWidth) return false;
        const muestra = document.createElement('canvas');
        muestra.width = 32;
        muestra.height = 24;
        const ctx = muestra.getContext('2d');
        ctx.drawImage(video, 0, 0, 32, 24);
        const px = ctx.getImageData(0, 0, 32, 24).data;
        let verdes = 0;
        for (let i = 0; i < px.length; i += 4) {
            const r = px[i], g = px[i + 1], b = px[i + 2];
            if (g > 60 && g > r * 2 && g > b * 2) verdes++;
        }
        return verdes / (px.length / 4) >= 0.9;
    }

    // Revisa la imagen a los 1,5 y 3 segundos (la cámara tarda en dar su primer cuadro).
    // Si sale verde: primero se reintenta en 640x480; si sigue verde, se avisa qué revisar.
    function revisarImagenVerde(intento, idDispositivo, basica) {
        clearTimeout(revisionVerde);
        let revisiones = 0;
        (function revisar() {
            revisionVerde = setTimeout(function () {
                if (intento !== intentoCamara || !streamCamara) return;
                const video = document.getElementById('capturaCamaraVideo');
                revisiones++;
                if (!cuadroVerde(video)) {
                    if (revisiones < 2) revisar();
                    else if (basica) {
                        // En 640x480 sí da imagen: se recuerda para esta cámara
                        marcarCamaraBasica((streamCamara.getVideoTracks()[0].getSettings() || {}).deviceId || idDispositivo);
                        avisoCamara('');
                    }
                    return;
                }
                const idReal = (streamCamara.getVideoTracks()[0].getSettings() || {}).deviceId || idDispositivo;
                if (!basica) {
                    avisoCamara('<i class="fa fa-sync-alt fa-spin"></i> La cámara da imagen verde: probando en resolución 640×480...');
                    iniciarCamara(idReal || null, true, true);
                    return;
                }
                avisoCamara('<strong>La cámara está enviando solo imagen verde.</strong> Si es DroidCam: abra el programa ' +
                    '<strong>DroidCam Client</strong> en esta PC, conéctelo al celular (<em>Start</em>) hasta que vea la imagen ahí, ' +
                    'y deje la misma resolución (640×480) en el celular y en la PC. Luego pulse <strong>Buscar</strong>. ' +
                    'También puede elegir otra cámara en la lista o cerrar y usar <em>Elegir archivo</em>.');
            }, 1500);
        })();
    }

    function detenerCamara() {
        clearTimeout(revisionVerde);
        cancelAnimationFrame(animacionVista);
        if (streamCamara) {
            streamCamara.getTracks().forEach(function (t) { t.stop(); });
            streamCamara = null;
        }
    }

    function tomarFoto() {
        const video = document.getElementById('capturaCamaraVideo');
        if (!video.videoWidth) return;
        // La foto sale tal como se ve (con el giro de la vista)
        const lienzo = document.createElement('canvas');
        dibujarCuadro(lienzo, video);
        lienzo.toBlob(function (blob) {
            $('#modalCapturaCamara').one('hidden.bs.modal', function () {
                abrirRecorte(inputDestino, new File([blob], 'voucher-camara.jpg', { type: 'image/jpeg' }));
            }).modal('hide');
        }, 'image/jpeg', CALIDAD_JPEG);
    }

    // ------------------------------------------------------------------
    // Recorte
    // ------------------------------------------------------------------
    function abrirRecorte(input, archivo) {
        inputDestino = input;
        nombreOriginal = (archivo.name || 'voucher').replace(/\.[^.]+$/, '');
        const lector = new FileReader();
        lector.onload = function (e) {
            $('#capturaRecorteImagen').attr('src', e.target.result);
            $('#modalCapturaRecorte').modal('show');
        };
        lector.readAsDataURL(archivo);
    }

    function iniciarRecorte() {
        if (cropper) cropper.destroy();
        cropper = new Cropper(document.getElementById('capturaRecorteImagen'), {
            viewMode: 1,
            autoCropArea: 0.92,
            background: false,
            responsive: true,
        });
    }

    // Gira la imagen misma (no el lienzo de Cropper, que la dejaba deformada y con el
    // recuadro fuera de lugar) y vuelve a abrir el recorte con la imagen girada.
    function girarImagen(grados) {
        const fuente = new Image();
        fuente.onload = function () {
            // Hasta 3000 px de lado para que girar sea rápido (la foto final es de 2000)
            const escala = Math.min(1, 3000 / Math.max(fuente.naturalWidth, fuente.naturalHeight));
            const ancho = Math.round(fuente.naturalWidth * escala);
            const alto = Math.round(fuente.naturalHeight * escala);
            const lienzo = document.createElement('canvas');
            lienzo.width = alto;
            lienzo.height = ancho;
            const ctx = lienzo.getContext('2d');
            ctx.translate(alto / 2, ancho / 2);
            ctx.rotate(grados * Math.PI / 180);
            ctx.drawImage(fuente, -ancho / 2, -alto / 2, ancho, alto);
            if (cropper) cropper.replace(lienzo.toDataURL('image/jpeg', CALIDAD_JPEG));
        };
        fuente.src = document.getElementById('capturaRecorteImagen').src;
    }

    function guardarResultado(recortar) {
        if (!cropper || !inputDestino) return;
        const opciones = { maxWidth: LADO_MAXIMO, maxHeight: LADO_MAXIMO, imageSmoothingQuality: 'high', fillColor: '#fff' };
        if (!recortar) {
            // Sin recortar: toda la imagen, pero con el giro aplicado
            cropper.setCropBoxData(cropper.getCanvasData());
        }
        const lienzo = cropper.getCroppedCanvas(opciones);
        if (!lienzo) return;

        lienzo.toBlob(function (blob) {
            const archivo = new File([blob], nombreOriginal + '.jpg', { type: 'image/jpeg' });
            const transferencia = new DataTransfer();
            transferencia.items.add(archivo);
            inputDestino.files = transferencia.files;
            // La pantalla actualiza su vista previa con su propio "change"; esta marca evita
            // volver a abrir el recorte por ese mismo evento.
            inputDestino.dataset.capturaProcesado = '1';
            inputDestino.dispatchEvent(new Event('change', { bubbles: true }));
            $('#modalCapturaRecorte').modal('hide');
        }, 'image/jpeg', CALIDAD_JPEG);
    }

    function avisar(titulo, texto) {
        if (window.Swal && Swal.fire) {
            Swal.fire({ type: 'info', icon: 'info', title: titulo, text: texto });
        } else if (window.swal) {
            swal(titulo, texto, 'info');
        } else {
            alert(titulo + '\n\n' + texto);
        }
    }

    // ------------------------------------------------------------------
    // Arranque
    // ------------------------------------------------------------------
    $(function () {
        if (typeof window.Cropper === 'undefined') return;
        crearModales();
        prepararTodos(document);

        // Al elegir un archivo de imagen, se ofrece recortarlo (los PDF pasan tal cual)
        $(document).on('change', SELECTOR, function () {
            if (this.dataset.capturaProcesado) {
                delete this.dataset.capturaProcesado;
                return;
            }
            const archivo = this.files && this.files[0];
            if (archivo && /^image\//.test(archivo.type)) {
                abrirRecorte(this, archivo);
            }
        });

        // Campos que se crean después (contenido armado por JavaScript)
        new MutationObserver(function (cambios) {
            cambios.forEach(function (cambio) {
                cambio.addedNodes.forEach(function (nodo) {
                    if (nodo.nodeType === 1) prepararTodos(nodo);
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    });
})(jQuery);
