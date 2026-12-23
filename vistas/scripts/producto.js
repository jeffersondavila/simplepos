var tabla;
let solicitudInventario = null;
let exportandoInventario = false;
const filtroSucursalInventario = $('#filtroSucursalInventario');

// Función que se ejecuta al inicio
function init() {
    mostrarform(false);
    listar();
    filtroSucursalInventario.on('change', cargarSucursalInventario);
    cargarSucursalInventario();
    document.addEventListener('visibilitychange', actualizarInventarioAlVolver);
    window.addEventListener('focus', actualizarInventarioAlVolver);
    window.addEventListener('pageshow', evento => {
        if (evento.persisted) actualizarInventarioAlVolver();
    });

    $("#formulario").on("submit", function (e) {
        guardaryeditar(e);
    });
    $('#cajahabilitada').on('change', mostrarCamposCaja);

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
    $("#stock").val("0");
    $("#stock_actual").val("");
    $("#preciocompra, #preciocompra_actual").val("");
    $("#precioventa, #precioventa_actual").val("");
    $('#cajahabilitada').val('0');
    $('#versioncaja, #camposCaja input').val('');
    mostrarCamposCaja();
    $('#imagen').val('');
    $('#imagenmuestra').addClass('hidden').removeAttr('src');
    $("#imagenactual").val("");
    mostrarQrArticulo('');
    $("#idproducto").val("");
    $('#estadoGuardadoArticulo').empty();
}

function mostrarCamposCaja() {
    const habilitada = $('#cajahabilitada').val() === '1';
    $('#camposCaja').toggleClass('hidden', !habilitada).find('input').prop({
        disabled: !habilitada,
        required: habilitada,
    });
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
    actualizarInventario();
}

function actualizarInventarioAlVolver() {
    if (document.visibilityState === 'visible' && $('#listadoregistros').is(':visible') &&
        !exportandoInventario) {
        actualizarInventario();
    }
}

function mostrarCargaSucursal(cargando) {
    $('#cargandoInventario').toggleClass('hidden', !cargando);
    $('#contenedorTablaInventario').toggleClass('hidden', cargando);
}

function cargarSucursalInventario() {
    mostrarCargaSucursal(true);
    tabla.clear().draw();
    actualizarInventario();
}

function actualizarInventario(alCargar) {
    const idsucursal = filtroSucursalInventario.val();
    const anterior = solicitudInventario;
    const solicitud = $.ajax({
        url: '../ajax/producto.php?op=listar',
        data: { idsucursal },
        dataType: 'json',
        cache: false,
    });
    solicitudInventario = solicitud;
    anterior?.abort();

    return solicitud.then(function (respuesta) {
        if (solicitudInventario !== solicitud || filtroSucursalInventario.val() !== idsucursal) return;
        if (!Array.isArray(respuesta?.aaData)) throw new Error('El inventario no se pudo cargar.');
        tabla.clear().rows.add(respuesta.aaData).draw(false);
        alCargar?.();
    }).fail(function (peticion, estado) {
        if (solicitudInventario === solicitud && estado !== 'abort') operaciones.avisarError(peticion);
    }).always(function () {
        if (solicitudInventario !== solicitud) return;
        solicitudInventario = null;
        mostrarCargaSucursal(false);
    });
}

function exportarInventarioActualizado(formato) {
    return function (...argumentos) {
        if (exportandoInventario) return;
        exportandoInventario = true;
        actualizarInventario(() => {
            $.fn.dataTable.ext.buttons[formato].action.apply(this, argumentos);
        }).always(() => {
            exportandoInventario = false;
        });
    };
}

function etiquetaSucursalInventario() {
    return filtroSucursalInventario.find('option:selected').text().trim();
}

// Función listar
function listar() {
    tabla = $('#tbllistado').dataTable({
        "responsive": true,
        "autoWidth": false,
        "aProcessing": true,
        dom: 'Bfrtip',
        buttons: [{
            extend: 'collection',
            text: 'Reportes',
            autoClose: true,
            buttons: [
                {
                    text: 'Copiar',
                    extend: 'copy',
                    action: exportarInventarioActualizado('copyHtml5'),
                    exportOptions: operaciones.opcionesExportacion
                },
                {
                    text: 'Excel',
                    extend: 'excel',
                    action: exportarInventarioActualizado('excelHtml5'),
                    title: 'Productos del Sistema',
                    messageTop: etiquetaSucursalInventario,
                    messageBottom: () => 'Documento generado el ' + operaciones.fechaGeneracion(true),
                    exportOptions: operaciones.opcionesExportacion
                },
                {
                    text: 'CSV',
                    extend: 'csv',
                    action: exportarInventarioActualizado('csvHtml5'),
                    exportOptions: operaciones.opcionesExportacion
                },
                {
                    extend: 'pdf',
                    text: 'PDF',
                    action: exportarInventarioActualizado('pdfHtml5'),
                    title: 'Productos del Sistema',
                    filename: 'productos_sistema_' + operaciones.fechaArchivo(),
                    pageSize: 'LETTER',
                    orientation: 'landscape',
                    exportOptions: operaciones.opcionesExportacion,
                    customize: function (doc) {
                        // Estilo básico
                        doc.defaultStyle.fontSize = 10;
                        doc.styles.tableHeader.fontSize = 11;
                        doc.styles.tableHeader.fillColor = '#4b545c';
                        doc.styles.tableHeader.color = '#ffffff';

                        // Hacer que la tabla ocupe todo el ancho disponible
                        const tablaPdf = doc.content[doc.content.length - 1].table;
                        tablaPdf.widths = tablaPdf.body[0].map(() => '*');
                        tablaPdf.dontBreakRows = true;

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

                        doc.content.splice(1, 0, {
                            text: etiquetaSucursalInventario(),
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
        "bDestroy": true,
        "pageLength": 10,
        "lengthMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Todos"]],
        "order": [[5, "asc"], [1, "asc"]],
        "columnDefs": [{ targets: [0, 8], orderable: false }],
        "language": {
            "sProcessing": "Procesando...",
            "sLengthMenu": "Mostrar _MENU_ registros",
            "sZeroRecords": "No se encontraron productos con esta búsqueda.",
            "sEmptyTable": "No hay productos para esta selección.",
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
            actualizarInventario();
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
    $('#cajahabilitada').val(datos.cajahabilitada);
    $('#versioncaja').val(datos.versioncaja);
    $('#unidadesporcaja').val(datos.unidadesporcaja);
    $('#preciocompracaja').val(datos.preciocompracaja);
    $('#precioventacaja').val(datos.precioventacaja);
    mostrarCamposCaja();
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
        presentacion: 'Presentación',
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
                actualizarInventario();
            });
        }
    });
}

function activar(idproducto) {
    bootbox.confirm("¿Está seguro de activar este producto?", function (result) {
        if (result) {
            $.post("../ajax/producto.php?op=activar", { idproducto: idproducto }, function (e) {
                bootbox.alert(e);
                actualizarInventario();
            });
        }
    });
}

function mostrarQrArticulo(codigo) {
    const seccion = $('#seccionQrArticulo').addClass('hidden');
    seccion.find('img').remove();
    if (!codigo.trim()) return;

    const qr = operaciones.qrArticulo(codigo);
    $('<img>', { id: 'qrArticulo', class: 'img-responsive', alt: 'Código QR del artículo' })
        .one('load', () => seccion.removeClass('hidden'))
        .attr('src', qr.createDataURL(5))
        .appendTo(seccion);
}

init();
