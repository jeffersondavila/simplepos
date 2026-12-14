function crearLectorQr(operacion, selectorSucursal, agregarProducto) {
    const modal = $('#modalLectorQr');
    const video = modal.find('video')[0];
    const estado = $('#estadoLectorQr');
    const sucursal = $(selectorSucursal);
    const lienzo = document.createElement('canvas');
    const contexto = lienzo.getContext('2d', { willReadFrequently: true });
    let sesion = null;

    function mostrarEstado(mensaje, clase = '') {
        estado.removeClass('text-success text-danger').addClass(clase).text(mensaje);
    }

    function detenerFlujo(flujo) {
        flujo.getTracks().forEach(pista => pista.stop());
    }

    function detener() {
        const anterior = sesion;
        sesion = null;
        if (!anterior) return;

        clearTimeout(anterior.temporizador);
        anterior.peticion?.abort();
        if (video.srcObject) {
            detenerFlujo(video.srcObject);
            video.srcObject = null;
        }
        $(video).addClass('hidden');
    }

    function cerrar() {
        modal.modal('hide');
    }

    function programar(lectura) {
        if (sesion === lectura) {
            lectura.temporizador = setTimeout(() => leerFotograma(lectura), 150);
        }
    }

    function leerFotograma(lectura) {
        if (sesion !== lectura) return;
        if (video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA && video.videoWidth && video.videoHeight) {
            const escala = Math.min(1, 720 / Math.max(video.videoWidth, video.videoHeight));
            const ancho = Math.max(1, Math.round(video.videoWidth * escala));
            const alto = Math.max(1, Math.round(video.videoHeight * escala));
            if (lienzo.width !== ancho || lienzo.height !== alto) {
                lienzo.width = ancho;
                lienzo.height = alto;
            }
            contexto.drawImage(video, 0, 0, ancho, alto);
            const imagen = contexto.getImageData(0, 0, ancho, alto);
            const codigo = window.jsQR(imagen.data, ancho, alto, { inversionAttempts: 'dontInvert' })?.data;

            // Un QR visible se cuenta una sola vez. Tres cuadros sin lectura permiten leerlo de nuevo.
            if (!codigo) {
                if (++lectura.fotogramasSinCodigo >= 3) lectura.ultimoCodigo = null;
            } else {
                lectura.fotogramasSinCodigo = 0;
                if (codigo !== lectura.ultimoCodigo) {
                    lectura.ultimoCodigo = codigo;
                    buscarProducto(lectura, codigo);
                    return;
                }
            }
        }
        programar(lectura);
    }

    function buscarProducto(lectura, codigo) {
        mostrarEstado('Buscando artículo…');
        lectura.peticion = $.ajax({
            url: '../ajax/producto_qr.php',
            type: 'POST',
            dataType: 'json',
            timeout: 8000,
            data: { operacion, idsucursal: lectura.sucursal, codigo },
        }).done(function (producto) {
            if (sesion !== lectura || sucursal.val() !== lectura.sucursal) return;
            try {
                const cantidad = agregarProducto(producto);
                mostrarEstado(`${producto.nombre} · ${cantidad} ${cantidad === 1 ? 'unidad' : 'unidades'}`, 'text-success');
            } catch (error) {
                mostrarEstado(error.message, 'text-danger');
            }
        }).fail(function (peticion) {
            if (sesion !== lectura) return;
            mostrarEstado(peticion.status === 422 ? peticion.responseText : 'No se pudo consultar el artículo. Vuelve a escanearlo.', 'text-danger');
        }).always(function () {
            lectura.peticion = null;
            programar(lectura);
        });
    }

    async function iniciar(lectura) {
        if (!lectura) return;
        if (!window.isSecureContext) {
            mostrarEstado('Abre el sistema por HTTPS para usar la cámara.', 'text-danger');
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia || !contexto || typeof window.jsQR !== 'function') {
            mostrarEstado('La cámara no está disponible en este navegador. Puedes usar el catálogo para agregar artículos.', 'text-danger');
            return;
        }

        try {
            const flujo = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
            if (sesion !== lectura) {
                detenerFlujo(flujo);
                return;
            }
            video.srcObject = flujo;
            flujo.getVideoTracks().forEach(pista => pista.addEventListener('ended', function () {
                if (sesion !== lectura) return;
                detener();
                mostrarEstado('Se desconectó la cámara. Vuelve a abrir el lector.', 'text-danger');
            }, { once: true }));
            $(video).removeClass('hidden');
            await video.play();
            if (sesion !== lectura) return;
            mostrarEstado('Acerca el QR a la cámara.');
            programar(lectura);
        } catch (error) {
            if (sesion !== lectura) return;
            detener();
            const mensajes = {
                NotAllowedError: 'Permite el acceso a la cámara y vuelve a abrir el lector.',
                NotFoundError: 'Conecta una cámara y vuelve a abrir el lector.',
                NotReadableError: 'Revisa si otra aplicación está usando la cámara y vuelve a intentarlo.',
            };
            mostrarEstado(mensajes[error.name] || 'No se pudo iniciar la cámara.', 'text-danger');
        }
    }

    modal.on('show.bs.modal', function (evento) {
        const seleccionada = sucursal.val();
        if (!seleccionada || $('#btnEscanearQr').prop('disabled')) {
            evento.preventDefault();
            return;
        }
        sesion = { sucursal: seleccionada, ultimoCodigo: null, fotogramasSinCodigo: 0 };
        mostrarEstado('Activando cámara…');
    }).on('shown.bs.modal', () => iniciar(sesion)).on('hide.bs.modal', detener);
    sucursal.on('change', cerrar);
    $(window).on('pagehide', cerrar);

    return { cerrar };
}
