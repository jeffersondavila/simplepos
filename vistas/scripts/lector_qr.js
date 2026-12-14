function crearLectorQr(operacion, selectorSucursal, agregarProducto) {
    const modal = $('#modalLectorQr');
    const video = modal.find('video')[0];
    const estado = $('#estadoLectorQr');
    const sucursal = $(selectorSucursal);
    const selectorCamara = $('#camaraQr');
    const controlCamara = $('#selectorCamaraQr');
    const lienzo = document.createElement('canvas');
    const contexto = lienzo.getContext('2d', { willReadFrequently: true });
    let sesion = null;
    let audio = null;

    function mostrarEstado(mensaje, clase = '') {
        estado.removeClass('text-success text-danger').addClass(clase).text(mensaje);
    }

    function prepararSonido() {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext) return;
        try {
            audio ??= new AudioContext();
            if (audio.state !== 'running') audio.resume().catch(() => {});
        } catch {
            audio = null;
        }
    }

    function sonarLectura() {
        if (audio?.state !== 'running') return;
        try {
            const inicio = audio.currentTime;
            const fin = inicio + 0.11;
            const tono = audio.createOscillator();
            const volumen = audio.createGain();
            tono.frequency.value = 1000;
            volumen.gain.setValueAtTime(0, inicio);
            volumen.gain.linearRampToValueAtTime(0.18, inicio + 0.008);
            volumen.gain.linearRampToValueAtTime(0, fin);
            tono.connect(volumen);
            volumen.connect(audio.destination);
            tono.addEventListener('ended', function () {
                tono.disconnect();
                volumen.disconnect();
            }, { once: true });
            tono.start(inicio);
            tono.stop(fin);
        } catch {
            // El aviso visual de la lectura sigue disponible.
        }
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
                sonarLectura();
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

    async function mostrarCamaras(lectura, actual) {
        const dispositivos = await navigator.mediaDevices.enumerateDevices?.().catch(() => null);
        if (sesion !== lectura || !dispositivos) return;

        const camaras = dispositivos.filter(dispositivo => dispositivo.kind === 'videoinput' && dispositivo.deviceId);
        selectorCamara.empty();
        controlCamara.toggleClass('hidden', camaras.length < 2);
        if (camaras.length < 2) return;

        const seleccionada = camaras.some(camara => camara.deviceId === actual) ? actual : '';
        if (!seleccionada) {
            selectorCamara.append(new Option('Cámara actual', ''));
        }
        camaras.forEach((camara, indice) => {
            selectorCamara.append(new Option(camara.label || 'Cámara ' + (indice + 1), camara.deviceId));
        });
        selectorCamara.val(seleccionada).prop('disabled', false);
    }

    async function iniciar(lectura, dispositivo = '') {
        if (!lectura) return;
        if (!window.isSecureContext) {
            mostrarEstado('Abre el sistema por HTTPS para usar la cámara. Puedes agregar los artículos manualmente.', 'text-danger');
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia || !contexto || typeof window.jsQR !== 'function') {
            mostrarEstado('La cámara no está disponible en este navegador. Puedes usar el catálogo para agregar artículos.', 'text-danger');
            return;
        }

        selectorCamara.prop('disabled', true);
        try {
            const opciones = dispositivo ? { deviceId: { exact: dispositivo } } : { facingMode: { ideal: 'environment' } };
            const flujo = await navigator.mediaDevices.getUserMedia({ video: opciones, audio: false });
            if (sesion !== lectura) {
                detenerFlujo(flujo);
                return;
            }
            video.srcObject = flujo;
            flujo.getVideoTracks().forEach(pista => pista.addEventListener('ended', function () {
                if (sesion !== lectura) return;
                detener();
                selectorCamara.prop('disabled', false);
                mostrarEstado('Se desconectó la cámara. Elige otra cámara o vuelve a abrir el lector.', 'text-danger');
            }, { once: true }));
            $(video).removeClass('hidden');
            await video.play();
            if (sesion !== lectura) return;
            mostrarEstado('Acerca el QR a la cámara.');
            programar(lectura);
            selectorCamara.prop('disabled', false);
            mostrarCamaras(lectura, flujo.getVideoTracks()[0]?.getSettings().deviceId || dispositivo);
        } catch (error) {
            if (sesion !== lectura) return;
            detener();
            selectorCamara.prop('disabled', false);
            const mensajes = {
                NotAllowedError: 'Permite el acceso a la cámara y vuelve a abrir el lector.',
                NotFoundError: 'Conecta una cámara y vuelve a abrir el lector.',
                NotReadableError: 'Revisa si otra aplicación está usando la cámara y vuelve a intentarlo.',
                OverconstrainedError: 'La cámara elegida ya no está disponible. Elige otra cámara o vuelve a abrir el lector.',
            };
            mostrarEstado(mensajes[error.name] || 'No se pudo iniciar la cámara.', 'text-danger');
        }
    }

    modal.on('show.bs.modal', function (evento) {
        const seleccionada = operaciones.sucursalParaArticulos(selectorSucursal);
        if (!seleccionada) {
            evento.preventDefault();
            return;
        }
        controlCamara.addClass('hidden');
        selectorCamara.empty();
        sesion = { sucursal: seleccionada, ultimoCodigo: null, fotogramasSinCodigo: 0 };
        prepararSonido();
        mostrarEstado('Activando cámara…');
    }).on('shown.bs.modal', () => iniciar(sesion)).on('hide.bs.modal', function () {
        detener();
        audio?.close?.().catch(() => {});
        audio = null;
    });
    selectorCamara.on('change', function () {
        if (!this.value) return;
        const ultimoCodigo = sesion?.peticion ? null : sesion?.ultimoCodigo;
        detener();
        sesion = { sucursal: sucursal.val(), ultimoCodigo, fotogramasSinCodigo: 0 };
        mostrarEstado('Cambiando de cámara…');
        iniciar(sesion, this.value);
    });
    $('#agregarManualQr').on('click', function () {
        modal.one('hidden.bs.modal', () => setTimeout(() => {
            document.querySelector('#btnAgregarArt, #btnAgregarProducto').click();
        }, 0));
        cerrar();
    });
    sucursal.on('change', cerrar);
    $(window).on('pagehide', cerrar);

    return { cerrar };
}
