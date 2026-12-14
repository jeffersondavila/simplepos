let tablaCompras;
let tablaProductos;
let guardando = false;
let totalCompra = 0;
const plantillaCompra = $('#detalles').html();
const lectorQr = crearLectorQr('compra', '#idsucursal', producto =>
    agregarUnidadProducto(producto.idproducto, producto.nombre, producto.precio));

$(document).on('hidden.bs.modal', '.modal', function () {
    // Corregir el problema de desplazamiento
    $('body').css('padding-right', '0');
    $('body').removeClass('modal-open');
    $('.modal-backdrop').remove();

    // Asegurarse de que no haya scroll horizontal
    $('html, body').css({
        'overflow-x': 'hidden',
        'max-width': '100%'
    });
});


function init() {
    mostrarform(false);
    listar();

    $('#formulario').on('submit', guardarCompra);
    $('#idsucursal').on('change', actualizarTotales);
    $('#detalles').on('input', '.filas input', actualizarTotales);
    $('#myModal').on('show.bs.modal', function (evento) {
        if (!$('#idsucursal').val()) {
            evento.preventDefault();
            return;
        }
        listarProductos();
    });

    $.post('../ajax/compra.php?op=selectProveedor').done(function (opciones) {
        $('#idproveedor').html(opciones).prepend(new Option('Seleccione un proveedor', '')).val('').selectpicker('refresh');
    }).fail(peticion => operaciones.avisarError(peticion));
    operaciones.sucursales().done(function (opciones) {
        $('#idsucursal').html(opciones).selectpicker('refresh');
        seleccionarSucursalUnica();
        actualizarTotales();
    }).fail(peticion => operaciones.avisarError(peticion));
}

function seleccionarSucursalUnica() {
    const sucursales = $('#idsucursal option').filter(function () { return this.value !== ''; });
    if (sucursales.length === 1) $('#idsucursal').val(sucursales[0].value).selectpicker('refresh');
}

function mostrarform(visible) {
    lectorQr.cerrar();
    $('#detalles').html(plantillaCompra);
    $('#idcompra').val('');
    $('#idproveedor, #idsucursal').prop('disabled', false).val('').selectpicker('refresh');
    seleccionarSucursalUnica();
    $('#referencia-compra').hide().empty();
    $('#btnAgregarArt, #btnEscanearQr, #btnGuardar').show();
    $('#btnCancelar').prop('disabled', false);
    $('#listadoregistros, #btnagregar').toggle(!visible);
    $('#formularioregistros').toggle(visible);
    actualizarTotales();
}

function cancelarform() {
    mostrarform(false);
}

function listar() {
    tablaCompras = $('#tbllistado').dataTable({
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
                    exportOptions: operaciones.opcionesExportacion
                },
                {
                    text: 'Excel',
                    extend: 'excel',
                    title: 'Compras del Sistema',
                    messageTop: 'Registros de compras del Sistema',
                    messageBottom: 'Documento generado el ' + operaciones.fechaGeneracion(),
                    exportOptions: operaciones.opcionesExportacion
                },
                {
                    text: 'CSV',
                    extend: 'csv',
                    exportOptions: operaciones.opcionesExportacion
                },
                {
                    extend: 'pdf',
                    text: 'PDF',
                    title: 'Compras del Sistema',
                    filename: 'compras_sistema_' + operaciones.fechaArchivo(),
                    pageSize: 'LETTER',
                    exportOptions: operaciones.opcionesExportacion,
                    customize: function (doc) {
                        // Estilo básico
                        doc.defaultStyle.fontSize = 10;
                        doc.styles.tableHeader.fontSize = 11;
                        doc.styles.tableHeader.fillColor = '#4b545c';
                        doc.styles.tableHeader.color = '#ffffff';

                        // Hacer que la tabla ocupe todo el ancho disponible
                        doc.content[doc.content.length - 1].table.widths = Array(doc.content[doc.content.length - 1].table.body[0].length + 1).join('*').split('');

                        // Agregar título con fecha
                        doc.content.splice(0, 1, {
                            text: 'COMPRAS DEL SISTEMA',
                            style: {
                                fontSize: 16,
                                alignment: 'center',
                                bold: true,
                                margin: [0, 10, 0, 10]
                            }
                        });

                        // Agregar titulo
                        let tituloTexto = 'Compras registradas';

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
            url: '../ajax/compra.php?op=listar',
            type: "get",
            dataType: "json",
            error: function (e) {
                console.log(e.responseText);
            }
        },
        "bDestroy": true,
        "pageLength": 10,
        "lengthMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Todos"]],
        "order": [[0, "desc"]],
        "language": {
            "sProcessing": "Procesando...",
            "sLengthMenu": "Mostrar _MENU_ registros",
            "sZeroRecords": "No se encontraron resultados",
            "sEmptyTable": "Ningún dato disponible en esta tabla",
            "sInfo": "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
            "sInfoEmpty": "Mostrando registros del 0 al 0 de un total de 0 registros",
            "sInfoFiltered": "(filtrado de un total de _MAX_ registros)",
            "sSearch": "Buscar:",
            "sUrl": "",
            "sInfoThousands": ",",
            "sLoadingRecords": "Cargando...",
            "oPaginate": {
                "sFirst": "Primero",
                "sLast": "Último",
                "sNext": "Siguiente",
                "sPrevious": "Anterior"
            }
        }
    }).DataTable();
}

function listarProductos() {
    if (tablaProductos) {
        tablaProductos.ajax.reload();
        return;
    }
    tablaProductos = $('#tblproductos').dataTable({
        "responsive": true,
        "autoWidth": false,
        "aProcessing": true,
        "aServerSide": false,
        dom: 'Bfrtip',
        buttons: [
            {
                extend: 'colvis',
                text: 'Visualización de columnas'
            }
        ],
        "ajax": {
            url: '../ajax/compra.php?op=listarProductos',
            data: consulta => { consulta.idsucursal = $('#idsucursal').val(); },
            type: "get",
            dataType: "json",
            error: function (e) {
                console.log(e.responseText);
            }
        },
        "bDestroy": true,
        "iDisplayLength": 5,
        "lengthMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Todos"]],
        "order": [[0, "desc"]],
        "language": {
            "sProcessing": "Procesando...",
            "sLengthMenu": "Mostrar _MENU_ registros",
            "sZeroRecords": "No se encontraron resultados",
            "sEmptyTable": "Ningún dato disponible en esta tabla",
            "sInfo": "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
            "sInfoEmpty": "Mostrando registros del 0 al 0 de un total de 0 registros",
            "sInfoFiltered": "(filtrado de un total de _MAX_ registros)",
            "sSearch": "Buscar:",
            "sUrl": "",
            "sInfoThousands": ",",
            "sLoadingRecords": "Cargando...",
            "oPaginate": {
                "sFirst": "Primero",
                "sLast": "Último",
                "sNext": "Siguiente",
                "sPrevious": "Anterior"
            }
        }
    }).DataTable();
}


function guardarCompra(evento) {
    evento.preventDefault();
    if (guardando || totalCompra === null || !$('#detalles .filas').length) return;

    lectorQr.cerrar();
    const datos = new FormData(this);
    datos.set('idsucursal', $('#idsucursal').val());
    guardando = true;
    $('#btnGuardar, #btnCancelar, #btnEscanearQr').prop('disabled', true);
    $.ajax({
        url: '../ajax/compra.php?op=guardaryeditar',
        type: 'POST',
        contentType: false,
        processData: false,
        data: datos,
    }).done(function (mensaje) {
        operaciones.avisar(mensaje);
        mostrarform(false);
        tablaCompras.ajax.reload(null, false);
    }).fail(peticion => operaciones.avisarError(peticion)).always(function () {
        guardando = false;
        $('#btnCancelar').prop('disabled', false);
        actualizarTotales();
    });
}

function mostrar(idcompra) {
    const cabecera = $.post('../ajax/compra.php?op=mostrar', {idcompra}, null, 'json');
    const detalle = $.post('../ajax/compra.php?op=listarDetalle&id=' + idcompra);
    $.when(cabecera, detalle).done(function (cabeceraRespuesta, detalleRespuesta) {
        const compra = cabeceraRespuesta[0];
        if (!compra) return;
        mostrarform(true);
        $('#idcompra').val(compra.idcompra);
        $('#idproveedor').val(compra.idproveedor).prop('disabled', true).selectpicker('refresh');
        $('#idsucursal').prop('disabled', true).selectpicker('refresh');
        $('#referencia-compra').text([
            'Compra #' + compra.idcompra, compra.fecha, compra.sucursal || 'Sucursal sin registrar', compra.estado,
        ].filter(Boolean).join(' · ')).show();
        $('#detalles').html(detalleRespuesta[0]);
        $('#btnGuardar, #btnAgregarArt, #btnEscanearQr').hide();
    }).fail(peticion => operaciones.avisarError(peticion));
}

function anular(idcompra) {
    cambiarEstado(idcompra, 'anular', '¿Está seguro de anular esta compra?');
}

function activar(idcompra) {
    cambiarEstado(idcompra, 'activar', '¿Está seguro de reactivar esta compra?');
}

function cambiarEstado(idcompra, accion, confirmacion) {
    bootbox.confirm(confirmacion, function (confirmado) {
        if (confirmado) {
            $.post('../ajax/compra.php?op=' + accion, {idcompra}).done(function (mensaje) {
                operaciones.avisar(mensaje);
                tablaCompras.ajax.reload(null, false);
            }).fail(peticion => operaciones.avisarError(peticion));
        }
    });
}

function agregarDetalle(id, producto, precio) {
    operaciones.agregarDesdeCatalogo(() => agregarUnidadProducto(id, producto, precio));
}

function agregarUnidadProducto(id, producto, precio) {
    const existente = $('#producto-' + id);
    if (existente.length) {
        return operaciones.incrementarCantidad(existente.find('[name="cantidad[]"]'), 'Se alcanzó la cantidad máxima de este artículo.');
    }

    const fila = $('<tr>').addClass('filas').attr('id', 'producto-' + id);
    const quitar = $('<button type="button" class="btn btn-danger btn-xs" aria-label="Quitar producto">×</button>');
    quitar.on('click', function () {
        fila.remove();
        actualizarTotales();
    });
    $('<td>').append(quitar).appendTo(fila);
    $('<td>').text(producto).append($('<input type="hidden" name="idproducto[]">').val(id)).appendTo(fila);
    $('<td>').append($('<input type="number" name="cantidad[]" min="1" max="2147483647" required>').val(1)).appendTo(fila);
    $('<td>').append($('<input type="number" name="precio_compra[]" min="0" step="0.01" required>').val(precio)).appendTo(fila);
    $('<td>').addClass('subtotal').appendTo(fila);
    fila.appendTo('#detalles tbody');
    actualizarTotales();
    return 1;
}

function actualizarTotales() {
    const filas = $('#detalles .filas');
    let total = 0;
    let valido = true;
    filas.each(function () {
        const fila = $(this);
        const unidades = Number(fila.find('[name="cantidad[]"]').val());
        const precio = operaciones.centavos(fila.find('[name="precio_compra[]"]').val());
        const subtotal = unidades * precio;
        const lineaValida = Number.isInteger(unidades) && unidades > 0 && unidades <= 2147483647 &&
            Number.isSafeInteger(subtotal) && subtotal <= operaciones.maxCentavos;
        fila.find('.subtotal').text(lineaValida ? operaciones.importe(subtotal) : '—');
        valido = valido && lineaValida;
        total += subtotal;
    });
    totalCompra = valido && total <= operaciones.maxCentavos ? total : null;
    $('#total').text(totalCompra === null ? 'Revise los importes' : operaciones.importe(totalCompra));
    $('#idsucursal').prop('disabled', filas.length > 0).selectpicker('refresh');
    $('#btnAgregarArt').prop('disabled', !$('#idsucursal').val());
    $('#btnEscanearQr').prop('disabled', guardando || !$('#idsucursal').val());
    $('#btnGuardar').prop('disabled', guardando || !filas.length || totalCompra === null);
}

init();
