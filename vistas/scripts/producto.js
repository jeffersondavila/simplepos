var tabla;

// Función que se ejecuta al inicio
function init() {
    qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
    mostrarform(false);
    listar();

    $("#formulario").on("submit", function (e) {
        guardaryeditar(e);
    });

    // Cargamos los items a los selects
    $.post("../ajax/producto.php?op=selectCategoria", function (r) {
        $("#idcategoria").html(r);
        $("#idcategoria").selectpicker('refresh');
    });

    $.post("../ajax/producto.php?op=selectSucursal", function (r) {
        $("#idsucursal").html(r);
        $("#idsucursal").selectpicker('refresh');
    });
}

// Función limpiar
function limpiar() {
    $("#codigo").val("");
    $("#nombre").val("");
    $("#descripcion").val("");
    $("#stock").val("");
    $("#stock_actual").val("");
    $("#preciocompra, #preciocompra_actual").val("");
    $("#precioventa, #precioventa_actual").val("");
    $('#imagen').val('');
    $('#imagenmuestra').addClass('hidden').removeAttr('src');
    $("#imagenactual").val("");
    mostrarQrArticulo('');
    $("#idproducto").val("");
    $('#estadoGuardadoArticulo').empty();
}

// Función mostrar formulario
function mostrarform(flag) {
    limpiar();
    if (flag) {
        $("#listadoregistros").hide();
        $("#formularioregistros").show();
        $("#btnGuardar").prop("disabled", false);
        $("#btnagregar").hide();
    } else {
        $("#listadoregistros").show();
        $("#formularioregistros").hide();
        $("#btnagregar").show();
    }
}

// Cancelar form
function cancelarform() {
    mostrarform(false);
}

// Función listar
function listar() {
    tabla = $('#tbllistado').dataTable({
        "responsive": true,
        "autoWidth": false,
        "aProcessing": true,
        "aServerSide": true,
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
                    title: 'Productos del Sistema',
                    messageTop: 'Registros de productos del Sistema',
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
                    title: 'Productos del Sistema',
                    filename: 'productos_sistema_' + operaciones.fechaArchivo(),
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
                            text: 'PRODUCTOS DEL SISTEMA',
                            style: {
                                fontSize: 16,
                                alignment: 'center',
                                bold: true,
                                margin: [0, 10, 0, 10]
                            }
                        });

                        // Agregar titulo
                        let tituloTexto = 'Productos registrados';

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
            url: '../ajax/producto.php?op=listar',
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
            "sInfoPostFix": "",
            "sSearch": "Buscar:",
            "sUrl": "",
            "sInfoThousands": ",",
            "sLoadingRecords": "Cargando...",
            "oPaginate": {
                "sFirst": "Primero",
                "sLast": "Último",
                "sNext": "Siguiente",
                "sPrevious": "Anterior"
            },
            "oAria": {
                "sSortAscending": ": Activar para ordenar la columna de manera ascendente",
                "sSortDescending": ": Activar para ordenar la columna de manera descendente"
            }
        }
    }).DataTable();
}

// Función para guardar o editar
function guardaryeditar(e) {
    e.preventDefault();
    if ($('#btnGuardar').prop('disabled')) return;

    $('#btnGuardar, #btnCancelar').prop('disabled', true);
    $('#estadoGuardadoArticulo').empty();
    const formData = new FormData($("#formulario")[0]);

    $.ajax({
        url: "../ajax/producto.php?op=guardaryeditar",
        type: "POST",
        data: formData,
        dataType: 'json',
        contentType: false,
        processData: false,
        error: peticion => operaciones.avisarError(peticion),
        success: function (datos) {
            cargarFichaProducto(datos);
            $('#estadoGuardadoArticulo').text(datos.mensaje);
            tabla.ajax.reload();
        },
        complete: function () {
            $('#btnGuardar, #btnCancelar').prop('disabled', false);
        }
    });
}

function mostrar(idproducto) {
    $.post('../ajax/producto.php?op=mostrar', { idproducto }, function (datos) {
        mostrarform(true);
        cargarFichaProducto(datos);
    }, 'json');
}

function cargarFichaProducto(datos) {
    $('#idproducto').val(datos.idproducto);
    $('#idcategoria').val(datos.idcategoria).selectpicker('refresh');
    $('#idsucursal').val(datos.idsucursal).selectpicker('refresh');
    $('#codigo').val(datos.codigo);
    $('#nombre').val(datos.nombre);
    $('#stock, #stock_actual').val(datos.stock);
    $('#preciocompra, #preciocompra_actual').val(datos.preciocompra);
    $('#precioventa, #precioventa_actual').val(datos.precioventa);
    $('#descripcion').val(datos.descripcion);
    $('#imagen').val('');
    $('#imagenactual').val(datos.imagen);
    const imagen = datos.imagen ? '../files/productos/' + encodeURIComponent(datos.imagen) : '../public/img/default-50x50.gif';
    $('#imagenmuestra').attr('src', imagen).removeClass('hidden');
    mostrarQrArticulo(datos.codigo);
}

function mostrarAjustes(idproducto) {
    mostrarHistorialProducto(idproducto, 'listarAjustes', 'Ajustes de stock', {
        stock_anterior: 'Anterior',
        stock_nuevo: 'Nuevo',
    }, 'Este artículo aún no tiene ajustes manuales registrados.');
}

function mostrarCambiosDePrecio(idproducto) {
    mostrarHistorialProducto(idproducto, 'listarCambiosDePrecio', 'Historial de precios', {
        preciocompra_anterior: 'Compra anterior',
        preciocompra_nuevo: 'Compra nueva',
        precioventa_anterior: 'Venta anterior',
        precioventa_nuevo: 'Venta nueva',
    }, 'Este artículo aún no tiene cambios de precio registrados.');
}

function mostrarHistorialProducto(idproducto, accion, titulo, campos, mensajeVacio) {
    $.post('../ajax/producto.php?op=' + accion, {idproducto}, null, 'json').done(function (registros) {
        if (!registros.length) {
            operaciones.avisar(mensajeVacio);
            return;
        }
        const columnas = Object.entries({fechacreacion: 'Fecha', sucursal: 'Sucursal', usuario: 'Usuario', ...campos});
        const tablaHistorial = $('<table class="table table-condensed">');
        const cabecera = $('<tr>').appendTo($('<thead>').appendTo(tablaHistorial));
        columnas.forEach(([, etiqueta]) => $('<th scope="col">').text(etiqueta).appendTo(cabecera));
        const cuerpo = $('<tbody>').appendTo(tablaHistorial);
        registros.forEach(function (registro) {
            const fila = $('<tr>').appendTo(cuerpo);
            columnas.forEach(([campo]) => $('<td>').text(registro[campo]).appendTo(fila));
        });
        bootbox.dialog({title: titulo, message: $('<div class="table-responsive">').append(tablaHistorial), size: 'large'});
    }).fail(peticion => operaciones.avisarError(peticion));
}

function desactivar(idproducto) {
    bootbox.confirm("¿Está seguro de desactivar este producto?", function (result) {
        if (result) {
            $.post("../ajax/producto.php?op=desactivar", { idproducto: idproducto }, function (e) {
                bootbox.alert(e);
                tabla.ajax.reload();
            });
        }
    });
}

function activar(idproducto) {
    bootbox.confirm("¿Está seguro de activar este producto?", function (result) {
        if (result) {
            $.post("../ajax/producto.php?op=activar", { idproducto: idproducto }, function (e) {
                bootbox.alert(e);
                tabla.ajax.reload();
            });
        }
    });
}

function mostrarQrArticulo(codigo) {
    const seccion = $('#seccionQrArticulo').addClass('hidden');
    seccion.find('img').remove();
    if (!codigo.trim()) return;

    const qr = qrcode(0, 'M');
    qr.addData(codigo);
    qr.make();
    $('<img>', { id: 'qrArticulo', class: 'img-responsive', alt: 'Código QR del artículo' })
        .one('load', () => seccion.removeClass('hidden'))
        .attr('src', qr.createDataURL(5))
        .appendTo(seccion);
}

init();
