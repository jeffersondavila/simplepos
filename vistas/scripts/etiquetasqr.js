const etiquetasPorFila = 4;
const etiquetasPorPagina = 24;
const maximoEtiquetas = 1000;
const seleccionEtiquetas = new Map();
const cantidadEtiqueta = $('#cantidadEtiquetaQr').attr('max', maximoEtiquetas);
const selectorEtiqueta = $('#articuloEtiquetaQr');
const botonEtiquetas = $('#descargarEtiquetasQr');
const cuerpoEtiquetas = $('#loteEtiquetasQr tbody');
const estadoEtiquetas = $('#resumenEtiquetasQr');
let preparandoEtiquetas = false;

$('#agregarEtiquetaQr').on('submit', function (evento) {
    evento.preventDefault();
    const opcion = selectorEtiqueta.find('option:selected')[0];
    const cantidad = cantidadEtiqueta[0].valueAsNumber;
    const existente = seleccionEtiquetas.get(opcion.value);

    if (existente) {
        if (!existente.campo[0].reportValidity()) return;
        existente.campo.val(existente.campo[0].valueAsNumber + cantidad);
    } else {
        const { nombre, codigo, sucursal } = opcion.dataset;
        const fila = $('<tr>').appendTo(cuerpoEtiquetas);
        const campo = operaciones.cantidadArticulo(nombre, maximoEtiquetas).val(cantidad);
        const quitar = $('<button type="button" class="btn btn-default btn-xs">Quitar</button>')
            .attr('aria-label', 'Quitar ' + nombre);
        $('<td>').text(nombre).append($('<div class="text-muted small">').text(sucursal)).appendTo(fila);
        $('<td>').text(codigo).appendTo(fila);
        $('<td>').append(campo).appendTo(fila);
        $('<td>').append(quitar).appendTo(fila);
        quitar.on('click', function () {
            seleccionEtiquetas.delete(opcion.value);
            fila.remove();
            actualizarResumenEtiquetas();
        });
        seleccionEtiquetas.set(opcion.value, { nombre, codigo, campo });
    }

    cantidadEtiqueta.val(1);
    selectorEtiqueta.val('').selectpicker('refresh');
    actualizarResumenEtiquetas();
});
cuerpoEtiquetas.on('input', 'input[type="number"]', actualizarResumenEtiquetas);
botonEtiquetas.on('click', descargarEtiquetas);

function leerLoteEtiquetas() {
    const articulos = Array.from(seleccionEtiquetas.values(), ({ nombre, codigo, campo }) => ({
        nombre, codigo, cantidad: campo[0].valueAsNumber,
    }));
    const valido = articulos.every(articulo => Number.isInteger(articulo.cantidad) && articulo.cantidad > 0);
    return { articulos, valido, total: articulos.reduce((total, articulo) => total + articulo.cantidad, 0) };
}

function actualizarResumenEtiquetas() {
    const { total, valido } = leerLoteEtiquetas();
    botonEtiquetas.prop('disabled', preparandoEtiquetas || !valido || total === 0 || total > maximoEtiquetas);
    if (preparandoEtiquetas) {
        estadoEtiquetas.text('Preparando el PDF…');
    } else if (!valido) {
        estadoEtiquetas.text('Ingresa cantidades enteras mayores que cero.');
    } else if (total > maximoEtiquetas) {
        estadoEtiquetas.text('Puedes generar hasta ' + maximoEtiquetas + ' etiquetas por PDF. Ajusta las cantidades de este lote.');
    } else if (!total) {
        estadoEtiquetas.text('Agrega los artículos y elige cuántas etiquetas quieres de cada uno.');
    } else {
        const paginas = Math.ceil(total / etiquetasPorPagina);
        estadoEtiquetas.text(total + (total === 1 ? ' etiqueta' : ' etiquetas') + ' en ' +
            paginas + (paginas === 1 ? ' página' : ' páginas') + ' tamaño carta.');
    }
}

function descargarEtiquetas() {
    const { articulos, valido, total } = leerLoteEtiquetas();
    if (preparandoEtiquetas || !valido || total === 0 || total > maximoEtiquetas) return;

    preparandoEtiquetas = true;
    actualizarResumenEtiquetas();
    try {
        pdfMake.createPdf(documentoEtiquetas(articulos)).download('etiquetas-qr.pdf', () => {
            preparandoEtiquetas = false;
            actualizarResumenEtiquetas();
        });
    } catch (error) {
        preparandoEtiquetas = false;
        actualizarResumenEtiquetas();
        estadoEtiquetas.text('No se pudo generar el PDF. Vuelve a intentarlo.');
    }
}

function imagenEtiquetaQr(codigo, lienzo, contexto) {
    const qr = operaciones.qrArticulo(codigo);
    const modulos = qr.getModuleCount();
    const escala = 8;
    const margen = 4;
    lienzo.width = lienzo.height = (modulos + 2 * margen) * escala;
    contexto.fillStyle = '#fff';
    contexto.fillRect(0, 0, lienzo.width, lienzo.height);
    contexto.fillStyle = '#000';
    for (let fila = 0; fila < modulos; fila++) {
        for (let columna = 0; columna < modulos; columna++) {
            if (qr.isDark(fila, columna)) {
                contexto.fillRect((columna + margen) * escala, (fila + margen) * escala, escala, escala);
            }
        }
    }
    return lienzo.toDataURL('image/png');
}

function textoEtiqueta(texto, contexto, fuente, maximoLineas = Infinity) {
    // Mantiene un margen respecto al ancho de la celda para la tipografía del PDF.
    const anchoDisponible = 110;
    contexto.font = fuente;
    const lineas = [];
    let linea = '';
    for (const caracter of texto.trim().replace(/\s+/g, ' ')) {
        if (contexto.measureText(linea + caracter).width > anchoDisponible) {
            const espacio = linea.lastIndexOf(' ');
            lineas.push(espacio > 0 ? linea.slice(0, espacio) : linea);
            linea = espacio > 0 ? linea.slice(espacio + 1) : '';
        }
        if (linea || caracter !== ' ') linea += caracter;
    }
    if (linea) lineas.push(linea.trim());
    if (lineas.length > maximoLineas) {
        lineas.length = maximoLineas;
        lineas[maximoLineas - 1] = lineas[maximoLineas - 1].replace(/.$/u, '…');
    }
    return lineas.join('\n');
}

function documentoEtiquetas(articulos) {
    const lienzo = document.createElement('canvas');
    const contexto = lienzo.getContext('2d');
    const imagenes = {};
    const clavesQr = new Map();
    const etiquetas = [];

    articulos.forEach(({ nombre, codigo, cantidad }) => {
        if (!clavesQr.has(codigo)) {
            const clave = 'qr' + clavesQr.size;
            imagenes[clave] = imagenEtiquetaQr(codigo, lienzo, contexto);
            clavesQr.set(codigo, clave);
        }
        const rotulo = textoEtiqueta(nombre, contexto, 'bold 9px Arial', 2);
        const codigoImpreso = textoEtiqueta(codigo, contexto, '7px Arial');
        const fuenteCodigo = Math.min(7, 18 / codigoImpreso.split('\n').length);
        for (let copia = 0; copia < cantidad; copia++) {
            etiquetas.push({
                stack: [
                    { image: clavesQr.get(codigo), width: 68, alignment: 'center' },
                    { text: rotulo, bold: true, fontSize: 9, alignment: 'center', lineHeight: 1 },
                    { text: codigoImpreso, fontSize: fuenteCodigo, alignment: 'center', lineHeight: 1 },
                ],
            });
        }
    });

    const contenido = [];
    const layout = {
        hLineColor: () => '#999999', vLineColor: () => '#999999',
        hLineWidth: () => 0.5, vLineWidth: () => 0.5,
        paddingTop: () => 8, paddingBottom: () => 2,
        paddingLeft: () => 5, paddingRight: () => 5,
    };
    for (let inicio = 0; inicio < etiquetas.length; inicio += etiquetasPorPagina) {
        const pagina = etiquetas.slice(inicio, inicio + etiquetasPorPagina);
        const filas = [];
        for (let indice = 0; indice < pagina.length; indice += etiquetasPorFila) {
            const fila = pagina.slice(indice, indice + etiquetasPorFila);
            while (fila.length < etiquetasPorFila) fila.push({ text: '', border: [false, false, false, false] });
            filas.push(fila);
        }
        contenido.push({
            pageBreak: inicio ? 'before' : undefined,
            table: { widths: Array(etiquetasPorFila).fill('*'), heights: 112, body: filas, dontBreakRows: true },
            layout,
        });
    }

    return {
        info: { title: 'Etiquetas QR' },
        pageSize: 'LETTER',
        pageMargins: [24, 24, 24, 24],
        images: imagenes,
        content: contenido,
    };
}

actualizarResumenEtiquetas();
