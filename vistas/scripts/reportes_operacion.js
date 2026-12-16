const reportesOperacion = {
    columnas(tipo) {
        const columnas = [
            ['codigo', 'Código', 65],
            ['articulo', 'Artículo', '*'],
            ['presentacion', 'Presentación', 60],
            ['cantidad', 'Cantidad', 42],
            ['equivalencia', 'Unidades por presentación', 66],
            ['unidades', 'Unidades totales', 48],
        ];
        if (tipo === 'traspaso') return columnas;
        const moneda = window.POS_MONEDA;
        columnas.push(['precio', (tipo === 'compra' ? 'Costo' : 'Precio') + ' por presentación (' + moneda + ')', 62]);
        if (tipo === 'venta') columnas.push(['descuento', 'Descuento total (' + moneda + ')', 55]);
        columnas.push(['subtotal', 'Subtotal (' + moneda + ')', 56]);
        return columnas;
    },

    detalle(fila) {
        return Array.isArray(fila) ? fila.at(-1) : fila.detalle_reporte;
    },

    celdas(columnas, renglon) {
        return columnas.map(([campo]) => campo === 'unidades' ? renglon.cantidad * renglon.equivalencia : renglon[campo]);
    },

    renglonesExportados(tabla, columnas) {
        return tabla.rows({search: 'applied', order: 'applied'}).data().toArray().flatMap(fila => {
            const {documento, renglones} = this.detalle(fila);
            return renglones.length
                ? renglones.map(renglon => [documento, ...this.celdas(columnas, renglon)])
                : [[documento, '', 'Sin renglones registrados', ...Array(columnas.length - 2).fill('')]];
        });
    },

    filtros(tabla, campoEntidad) {
        const partes = [];
        const filtros = tabla.ajax.json()?.filtros;
        if (campoEntidad && filtros) {
            const {fecha_inicio, fecha_fin} = filtros;
            const entidad = campoEntidad === 'idcliente' ? 'Cliente' : 'Proveedor';
            partes.push('Fechas ' + fecha_inicio + ' a ' + fecha_fin, entidad + ' ' + $('#' + campoEntidad + ' option:selected').text());
        }
        if (tabla.search()) partes.push('Búsqueda ' + tabla.search());
        return partes.join(' · ');
    },

    botones(tipo, titulo, archivo, campoEntidad = null) {
        const columnas = this.columnas(tipo);
        const encabezados = ['No.', ...columnas.map(([, titulo]) => titulo)];
        const tituloDetalle = 'Detalle por artículo';
        const exportOptions = {...operaciones.opcionesExportacion, modifier: {search: 'applied', order: 'applied'}};
        const archivoActual = () => archivo + '_' + operaciones.fechaArchivo();
        const mensajeFiltros = () => this.filtros($('#tbllistado').DataTable(), campoEntidad);
        const generado = () => 'Generado el ' + operaciones.fechaGeneracion(true);

        return [{
            extend: 'collection',
            text: 'Reportes',
            enabled: campoEntidad === null,
            buttons: [
                {extend: 'copy', text: 'Copiar', exportOptions},
                {extend: 'csv', text: 'CSV', exportOptions},
                {
                    extend: 'excel',
                    text: 'Excel',
                    title: titulo,
                    filename: archivoActual,
                    messageTop: mensajeFiltros,
                    messageBottom: generado,
                    exportOptions,
                    customizeData: datos => {
                        const filas = this.renglonesExportados($('#tbllistado').DataTable(), columnas);
                        if (filas.length) {
                            datos.body.push([], [tituloDetalle], encabezados);
                            filas.forEach(fila => datos.body.push(fila));
                        }
                    },
                    customize: libro => {
                        const hoja = libro.xl.worksheets['sheet1.xml'];
                        const tituloFila = [...hoja.querySelectorAll('sheetData row')].find(fila =>
                            fila.firstElementChild?.textContent === tituloDetalle);
                        if (!tituloFila) return;
                        [...tituloFila.children, ...tituloFila.nextElementSibling.children].forEach(celda => celda.setAttribute('s', '2'));
                        const anchos = hoja.querySelector('cols');
                        encabezados.forEach((encabezado, indice) => {
                            let columna = anchos.children[indice];
                            if (!columna) {
                                columna = hoja.createElementNS(hoja.documentElement.namespaceURI, 'col');
                                columna.setAttribute('min', indice + 1);
                                columna.setAttribute('max', indice + 1);
                                columna.setAttribute('customWidth', 1);
                                anchos.appendChild(columna);
                            }
                            const ancho = Math.max(Number(columna.getAttribute('width')), encabezado.length + 4, 10);
                            columna.setAttribute('width', ancho);
                        });
                    },
                },
                {
                    extend: 'pdf',
                    text: 'PDF',
                    title: titulo,
                    filename: archivoActual,
                    pageSize: 'LETTER',
                    orientation: 'landscape',
                    messageTop: mensajeFiltros,
                    exportOptions,
                    customize: (doc, _configuracion, tabla) => {
                        doc.defaultStyle.fontSize = 9;
                        Object.assign(doc.styles.tableHeader, {fontSize: 9, fillColor: '#4b545c'});
                        doc.styles.title.bold = true;
                        const resumen = doc.content.find(elemento => elemento.table);
                        resumen.table.widths = resumen.table.body[0].map(() => '*');
                        doc.content.splice(doc.content.indexOf(resumen), 0, {text: generado(), alignment: 'right', margin: [0, 0, 0, 8]});
                        const filas = this.renglonesExportados(tabla, columnas);
                        if (filas.length) {
                            doc.content.push({
                                table: {
                                    headerRows: 2,
                                    keepWithHeaderRows: 1,
                                    widths: [35, ...columnas.map(([, , ancho]) => ancho)],
                                    body: [
                                        [{text: tituloDetalle, colSpan: encabezados.length, bold: true, margin: [0, 5, 0, 3]},
                                            ...Array(encabezados.length - 1).fill('')],
                                        encabezados.map(text => ({text, style: 'tableHeader'})),
                                        ...filas.map(fila => fila.map((valor, indice) => ({
                                            text: String(valor), alignment: indice >= 4 ? 'right' : 'left',
                                        }))),
                                    ],
                                },
                                layout: 'lightHorizontalLines',
                                margin: [0, 12, 0, 0],
                            });
                        }
                        doc.footer = (pagina, total) => ({
                            columns: [
                                {text: 'Sistema de ventas', alignment: 'left'},
                                {text: 'Página ' + pagina + ' de ' + total, alignment: 'center'},
                                {text: 'Confidencial', alignment: 'right'},
                            ],
                            fontSize: 8,
                            margin: [40, 0],
                        });
                    },
                },
            ],
        }, {extend: 'colvis', text: 'Visualización de columnas', columns: ':not(.columna-documento)'}];
    },

    activarDetalle(tipo) {
        const columnas = this.columnas(tipo);
        $('#tbllistado').on('click', '.ver-renglones', evento => {
            const boton = $(evento.currentTarget);
            const fila = $('#tbllistado').DataTable().row(boton.closest('tr'));
            if (fila.child.isShown()) {
                fila.child.hide();
                boton.attr('aria-expanded', 'false');
                return;
            }
            const {documento, renglones} = this.detalle(fila.data());
            if (!renglones.length) {
                fila.child($('<p>').text('Este documento no tiene renglones registrados.')).show();
            } else {
                const tabla = $('<table class="table table-condensed table-striped detalle-reporte">');
                $('<caption>').text('Detalle del documento ' + documento).appendTo(tabla);
                const encabezado = $('<tr>').appendTo($('<thead>').appendTo(tabla));
                columnas.forEach(([, etiqueta]) => $('<th scope="col">').text(etiqueta).appendTo(encabezado));
                const cuerpo = $('<tbody>').appendTo(tabla);
                renglones.forEach(renglon => {
                    const tr = $('<tr>').appendTo(cuerpo);
                    this.celdas(columnas, renglon).forEach(valor => $('<td>').text(valor).appendTo(tr));
                });
                fila.child($('<div class="table-responsive">').append(tabla)).show();
            }
            boton.attr('aria-expanded', 'true');
        });
    },
};
