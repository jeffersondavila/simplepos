let tabla;
let tablaProductos;
let guardando = false;
const lectorQr = crearLectorQr('traspaso', '#idsucursal_origen', producto =>
    agregarUnidadProducto(producto.idproducto, producto.nombre, producto.stock));

function init() {
    mostrarform(false);
    listar();

    $('#formulario').on('submit', guardarTraspaso);
    $('#idsucursal_origen, #idsucursal_destino').on('change', actualizarFormulario);
    $('#idsucursal_destino').on('change', lectorQr.cerrar);
    $('#btnAgregarProducto').on('click', function () {
        if (!$('#idsucursal_origen').val()) return;
        $('#myModal').modal('show');
        listarProductos();
    });

    operaciones.sucursales().done(function (opciones) {
        $('#idsucursal_origen, #idsucursal_destino').html(opciones).selectpicker('refresh');
        actualizarFormulario();
    }).fail(peticion => operaciones.avisarError(peticion));
}

function mostrarform(visible) {
    lectorQr.cerrar();
    $('#formulario')[0].reset();
    $('#detalles tbody').empty();
    $('#idsucursal_origen, #idsucursal_destino').val('').selectpicker('refresh');
    $('#listadoregistros, #btnagregar').toggle(!visible);
    $('#formularioregistros').toggle(visible);
    actualizarFormulario();
}

function cancelarform() {
    if (!guardando) mostrarform(false);
}

function actualizarFormulario() {
    const origen = $('#idsucursal_origen').val();
    const destino = $('#idsucursal_destino');
    if (origen && origen === destino.val()) destino.val('');
    destino.find('option').each(function () { this.disabled = this.value && this.value === origen; });
    destino.selectpicker('refresh');

    const hayProductos = $('#detalles tbody tr').length > 0;
    $('#idsucursal_origen').prop('disabled', hayProductos).selectpicker('refresh');
    $('#btnAgregarProducto, #btnEscanearQr').prop('disabled', guardando || !origen || !destino.val());
    $('#btnGuardar').prop('disabled', guardando || !origen || !destino.val() || !hayProductos);
}

function listar() {
    tabla = $('#tbllistado').dataTable({
        "responsive": true,
        "autoWidth": false,
        "aProcessing": true,
        "aServerSide": false,
        dom: 'Bfrtip',
        buttons: [{
            extend: 'collection',
            text: 'Reportes',
            orientation: 'landscape',
            buttons: [
                {
                    text: 'Copiar',
                    extend: 'copy',
                    exportOptions: {
                        columns: [1, 2, 3, 4]
                    }
                },
                {
                    text: 'Excel',
                    extend: 'excel',
                    title: 'Traspasos de Stock',
                    messageTop: 'Registros de traspasos de stock del Sistema',
                    messageBottom: 'Documento generado el ' + operaciones.fechaGeneracion(),
                    exportOptions: {
                        columns: [1, 2, 3, 4]
                    }
                },
                {
                    text: 'CSV',
                    extend: 'csv',
                    exportOptions: {
                        columns: [1, 2, 3, 4]
                    }
                },
                {
                    extend: 'pdf',
                    text: 'PDF',
                    title: 'Traspasos de Stock',
                    filename: 'traspasos_stock_' + operaciones.fechaArchivo(),
                    pageSize: 'LETTER',
                    exportOptions: {
                        columns: [1, 2, 3, 4]
                    },
                    customize: function (doc) {
                        // Estilo básico
                        doc.defaultStyle.fontSize = 10;
                        doc.styles.tableHeader.fontSize = 11;
                        doc.styles.tableHeader.fillColor = '#4b545c';
                        doc.styles.tableHeader.color = '#ffffff';

                        // Hacer que la tabla ocupe todo el ancho disponible
                        doc.content[doc.content.length - 1].table.widths = ['25%', '25%', '25%', '25%'];

                        // Agregar título con fecha
                        doc.content.splice(0, 1, {
                            text: 'TRASPASOS DE STOCK',
                            style: {
                                fontSize: 16,
                                alignment: 'center',
                                bold: true,
                                margin: [0, 10, 0, 10]
                            }
                        });

                        // Agregar titulo
                        let tituloTexto = 'Traspasos registrados';

                        doc.content.splice(1, 0, {
                            text: tituloTexto,
                            style: {
                                fontSize: 11,
                                alignment: 'center',
                                italic: true,
                                margin: [0, 0, 0, 10]
                            }
                        });

                        // Agregar fecha de generación
                        doc.content.splice(2, 0, {
                            text: 'Generado el: ' + operaciones.fechaGeneracion(true),
                            style: {
                                fontSize: 9,
                                alignment: 'right',
                                margin: [0, 0, 0, 10]
                            }
                        });

                        // Pie de página
                        doc.footer = function (currentPage, pageCount) {
                            return {
                                columns: [{
                                    text: 'Sistema de ventas',
                                    alignment: 'left',
                                    fontSize: 8
                                },
                                {
                                    text: 'Página ' + currentPage + ' de ' + pageCount,
                                    alignment: 'center',
                                    fontSize: 8
                                },
                                {
                                    text: 'Confidencial',
                                    alignment: 'right',
                                    fontSize: 8
                                }
                                ],
                                margin: [40, 0]
                            };
                        };
                    }
                },
            ]
        },
        {
            extend: 'colvis',
            text: 'Visualización de columnas'
        }
        ],
        "ajax": {
            url: '../ajax/traspaso.php?op=listar',
            type: "get",
            dataType: "json",
            error: function (e) {
                console.log(e.responseText);
            }
        },
        "bDestroy": true,
        "pageLength": 10,
        "order": [[1, "desc"]],
        "columns": [
            { "data": "opciones" },
            { "data": "fecha_solicitud" },
            { "data": "motivo" },
            { "data": "usuario" },
            { "data": "origen" },
            { "data": "destino" },
            { "data": "estado" }
        ]
    }).DataTable();
}


function guardarTraspaso(evento) {
    evento.preventDefault();
    if (guardando || !$('#detalles tbody tr').length) return;
    lectorQr.cerrar();
    const datos = new FormData(this);
    datos.set('idsucursal_origen', $('#idsucursal_origen').val());
    guardando = true;
    actualizarFormulario();

    $.ajax({
        url: '../ajax/traspaso.php?op=guardaryeditar',
        type: 'POST',
        data: datos,
        contentType: false,
        processData: false,
    }).done(function (mensaje) {
        operaciones.avisar(mensaje);
        mostrarform(false);
        tabla.ajax.reload(null, false);
    }).fail(peticion => operaciones.avisarError(peticion)).always(function () {
        guardando = false;
        actualizarFormulario();
    });
}

function mostrar(idtraspaso) {
    const cabecera = $.post('../ajax/traspaso.php?op=mostrar', {idtraspaso}, null, 'json');
    const detalle = $.post('../ajax/traspaso.php?op=listarDetalle', {idtraspaso}, null, 'json');
    $.when(cabecera, detalle).done(function (cabeceraRespuesta, detalleRespuesta) {
        const movimiento = cabeceraRespuesta[0];
        if (!movimiento) return;
        const info = $('#traspaso_info').empty();
        const valores = [
            ['Solicitante', movimiento.usuario], ['Fecha de solicitud', movimiento.fecha_solicitud],
            ['Origen', movimiento.origen], ['Destino', movimiento.destino], ['Motivo', movimiento.motivo],
            ['Estado', movimiento.estado], ['Observaciones', movimiento.observaciones],
            ['Fecha de finalización', movimiento.fecha_completado],
        ];
        valores.forEach(function ([etiqueta, valor]) {
            $('<div>').addClass('col-sm-6').append($('<strong>').text(etiqueta + ' ')).append(document.createTextNode(valor || '—')).appendTo(info);
        });

        const filas = $('#tbldetalles tbody').empty();
        detalleRespuesta[0].aaData.forEach(function (renglon) {
            const fila = $('<tr>');
            [renglon.producto, renglon.codigo, renglon.stock_actual, renglon.cantidad, renglon.estado]
                .forEach(valor => $('<td>').text(valor).appendTo(fila));
            fila.appendTo(filas);
        });
        $('#modalDetalles').modal('show');
    }).fail(peticion => operaciones.avisarError(peticion));
}

function completar(idtraspaso, tieneDestino) {
    if (tieneDestino) {
        confirmarTraspaso(idtraspaso, 'completar', '¿Está seguro de completar este traspaso?');
        return;
    }

    $.post('../ajax/traspaso.php?op=listarDetalle', {idtraspaso}, null, 'json').done(function (respuesta) {
        const origenes = new Set(respuesta.aaData.map(producto => String(producto.idsucursal)));
        if (origenes.size !== 1) {
            operaciones.avisar('Este traspaso histórico necesita un origen único. Puede cancelarlo y registrar un traspaso por sucursal.');
            return;
        }

        const selector = $('<select class="form-control" required aria-label="Sucursal de destino">')
            .html($('#idsucursal_destino').html());
        selector.find('option').each(function () { this.disabled = origenes.has(this.value); });
        selector.val('');
        bootbox.dialog({
            title: 'Destino del traspaso pendiente',
            message: selector,
            buttons: {
                cancelar: {label: 'Volver'},
                completar: {
                    label: 'Completar traspaso',
                    className: 'btn-primary',
                    callback: function () {
                        if (!selector[0].reportValidity()) return false;
                        enviarTraspaso(idtraspaso, 'completar', selector.val());
                    },
                },
            },
        });
    }).fail(peticion => operaciones.avisarError(peticion));
}

function cancelar(idtraspaso) {
    confirmarTraspaso(idtraspaso, 'cancelar', '¿Está seguro de cancelar este traspaso pendiente?');
}

function confirmarTraspaso(idtraspaso, accion, confirmacion) {
    bootbox.confirm(confirmacion, function (confirmado) {
        if (confirmado) enviarTraspaso(idtraspaso, accion);
    });
}

function enviarTraspaso(idtraspaso, accion, destino) {
    $.post('../ajax/traspaso.php?op=' + accion, {idtraspaso, idsucursal_destino: destino}).done(function (mensaje) {
        operaciones.avisar(mensaje);
        tabla.ajax.reload(null, false);
    }).fail(peticion => operaciones.avisarError(peticion));
}

function listarProductos() {
    if (tablaProductos) {
        tablaProductos.ajax.reload();
        return;
    }
    tablaProductos = $('#tblproductos').DataTable({
        responsive: true,
        autoWidth: false,
        pageLength: 5,
        ajax: {
            url: '../ajax/traspaso.php?op=listarProductos',
            data: consulta => { consulta.idsucursal = $('#idsucursal_origen').val(); },
        },
        columns: [
            {data: 'opciones', orderable: false}, {data: 'codigo'}, {data: 'nombre'},
            {data: 'stock'}, {data: 'imagen', orderable: false},
        ],
    });
}

function agregarDetalle(id, producto, stock) {
    operaciones.agregarDesdeCatalogo(() => agregarUnidadProducto(id, producto, stock));
}

function agregarUnidadProducto(id, producto, stock) {
    const mensajeStock = 'No hay más unidades disponibles de ' + producto + '.';
    const existente = $('#producto-' + id);
    if (existente.length) {
        existente.find('.stock-actual').text(stock);
        return operaciones.incrementarCantidad(existente.find('[name="cantidad[]"]'), mensajeStock, stock);
    }
    if (stock < 1) throw new Error(mensajeStock);

    const fila = $('<tr>').attr('id', 'producto-' + id);
    const quitar = $('<button type="button" class="btn btn-danger btn-xs" aria-label="Quitar producto">×</button>');
    quitar.on('click', function () {
        fila.remove();
        actualizarFormulario();
    });
    $('<td>').append(quitar).appendTo(fila);
    $('<td>').text(producto).append($('<input type="hidden" name="idproducto[]">').val(id)).appendTo(fila);
    $('<td>').addClass('stock-actual').text(stock).appendTo(fila);
    $('<td>').append($('<input name="cantidad[]" type="number" min="1" required>').attr('max', stock).val(1)).appendTo(fila);
    fila.appendTo('#detalles tbody');
    actualizarFormulario();
    return 1;
}

init();
