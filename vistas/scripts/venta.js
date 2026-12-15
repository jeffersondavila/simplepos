let tablaVentas;
let tablaProductos;
let guardando = false;
let totalVenta = 0;
let clienteGenericoId = '';
let idEfectivo = '';
const nombresMetodo = {};
const plantillaVenta = $('#detalles').html();
const lectorQr = crearLectorQr('venta', '#idsucursal', producto =>
    agregarUnidadProducto(producto.idproducto, producto.nombre, producto.precio, producto.stock));

function init() {
    mostrarform(false);
    listar();

    $('#formulario').on('submit', guardarVenta);
    $('#idsucursal').on('change', actualizarTotales);
    $('#metodopago').on('change', mostrarCamposPago);
    $('#campos-pago').on('input', 'input', calcularPago);
    $('#detalles').on('input', '.filas input', actualizarTotales);
    operaciones.prepararCatalogo('#idsucursal', listarProductos);

    $.post('../ajax/venta.php?op=selectCliente').done(function (opciones) {
        const clientes = $('#idcliente').html(opciones);
        clientes.find('option').each(function () {
            const nombre = $(this).text().trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            if (nombre.startsWith('publico general')) clienteGenericoId = this.value;
        });
        clientes.val(clienteGenericoId).selectpicker('refresh');
    }).fail(peticion => operaciones.avisarError(peticion));

    operaciones.sucursales().done(function (opciones) {
        $('#idsucursal').html(opciones).selectpicker('refresh');
        seleccionarSucursalUnica();
        actualizarTotales();
    }).fail(peticion => operaciones.avisarError(peticion));

    $.get('../ajax/venta.php?op=listarMetodosPago').done(function (opciones) {
        const selector = $('#metodopago').html(opciones);
        const idsPorTipo = {};
        selector.find('option').each(function () {
            nombresMetodo[this.value] = this.text;
            const tipo = this.dataset.tipo;
            if (tipo && !idsPorTipo[tipo]) idsPorTipo[tipo] = this.value;
        });
        const grupos = [
            ['EFECTIVO', 'QR'], ['EFECTIVO', 'TRANSFERENCIA'],
            ['EFECTIVO', 'TARJETA_CREDITO'], ['EFECTIVO', 'TARJETA_DEBITO'],
            ['QR', 'TARJETA_CREDITO'], ['QR', 'TARJETA_DEBITO'],
        ];
        grupos.map(grupo => grupo.map(tipo => idsPorTipo[tipo])).filter(ids => ids.every(Boolean)).forEach(function (ids) {
            selector.append(new Option(ids.map(id => nombresMetodo[id]).join(' + '), ids.join('+')));
        });
        idEfectivo = idsPorTipo.EFECTIVO || '';
        if (idEfectivo) selector.val(idEfectivo);
        if (!selector.children().length) selector.append(new Option('Sin métodos de pago activos', ''));
        selector.selectpicker('refresh');
        mostrarCamposPago();
    }).fail(peticion => operaciones.avisarError(peticion));
}

function seleccionarSucursalUnica() {
    const sucursales = $('#idsucursal option').filter(function () { return this.value !== ''; });
    if (sucursales.length === 1) $('#idsucursal').val(sucursales[0].value).selectpicker('refresh');
}

function mostrarform(visible) {
    lectorQr.cerrar();
    $('#detalles').html(plantillaVenta);
    $('#idventa').val('');
    $('#idcliente').prop('disabled', false).val(clienteGenericoId).selectpicker('refresh');
    $('#idsucursal').prop('disabled', false).val('').selectpicker('refresh');
    seleccionarSucursalUnica();
    $('#grupoMetodoPago').show();
    $('#metodopago').prop('disabled', false).selectpicker('refresh');
    $('#referencia-venta').hide().empty();
    $('#btnAgregarArt, #btnEscanearQr, #btnGuardar').show();
    $('#btnCancelar').prop('disabled', false);
    $('#listadoregistros, #btnagregar').toggle(!visible);
    $('#formularioregistros').toggle(visible);
    mostrarCamposPago();
    actualizarTotales();
}

function cancelarform() {
    mostrarform(false);
}

function metodosSeleccionados() {
    const valor = $('#metodopago').val();
    return valor ? valor.split('+') : [];
}

function mostrarCamposPago() {
    const metodos = metodosSeleccionados();
    const campos = $('#campos-pago').empty();
    metodos.forEach(function (idMetodo) {
        const id = 'monto_' + idMetodo;
        const esEfectivo = idMetodo === idEfectivo;
        const campo = $('<div>').addClass('form-group col-sm-4');
        const etiqueta = esEfectivo ? 'Efectivo recibido' : nombresMetodo[idMetodo];
        $('<label>').attr('for', id).text(`${etiqueta} (${window.POS_MONEDA})`).appendTo(campo);
        $('<input>').addClass('form-control').attr({ id, type: 'number', min: '0.01', step: '0.01', max: '99999999.99' })
            .prop({ required: true, readOnly: metodos.length === 1 && !esEfectivo })
            .appendTo(campo);
        campo.appendTo(campos);
    });
    calcularPago();
}

function actualizarTotales() {
    const filas = $('#detalles .filas');
    let bruto = 0;
    let neto = 0;
    let valido = true;
    filas.each(function () {
        const fila = $(this);
        const unidades = Number(fila.find('[name="cantidad[]"]').val());
        const maximo = Number(fila.find('[name="cantidad[]"]').attr('max'));
        const precio = operaciones.centavos(fila.find('[name="precio_esperado[]"]').val());
        const descuento = operaciones.centavos(fila.find('[name="descuento[]"]').val());
        const importeBruto = unidades * precio;
        const importeNeto = unidades * (precio - descuento);
        const lineaValida = Number.isInteger(unidades) && unidades > 0 && unidades <= maximo &&
            Number.isSafeInteger(importeBruto) && importeBruto <= operaciones.maxCentavos &&
            Number.isInteger(descuento) && descuento <= precio;
        fila.find('.subtotal').text(lineaValida ? operaciones.importe(importeNeto) : '—');
        valido = valido && lineaValida;
        bruto += importeBruto;
        neto += importeNeto;
    });
    totalVenta = valido && bruto <= operaciones.maxCentavos ? neto : null;
    $('#total').text(totalVenta === null ? '—' : operaciones.importe(totalVenta));
    $('#idsucursal').prop('disabled', filas.length > 0).selectpicker('refresh');
    operaciones.actualizarAccionesArticulos($('#idsucursal').val(), guardando);
    calcularPago();
}

function calcularPago() {
    const metodos = metodosSeleccionados();
    const esSoloPagoElectronico = metodos.length === 1 && metodos[0] !== idEfectivo;
    if (esSoloPagoElectronico) {
        $('#monto_' + metodos[0]).val(totalVenta > 0 ? operaciones.decimal(totalVenta) : '');
    }

    let totalElectronico = 0;
    let efectivo = null;
    let importesValidos = true;
    metodos.forEach(function (idMetodo) {
        const monto = operaciones.centavos($('#monto_' + idMetodo).val());
        importesValidos = importesValidos && monto > 0;
        if (idMetodo === idEfectivo) efectivo = monto;
        else totalElectronico += monto;
    });

    let mensaje = '';
    let valido = false;
    if (totalVenta === null) {
        mensaje = 'Revise las cantidades, precios y descuentos.';
    } else if (totalVenta > 0 && metodos.length > 0) {
        const pendiente = totalVenta - totalElectronico;
        if (!importesValidos) {
            mensaje = 'Ingrese un importe para cada método de pago.';
        } else if (efectivo === null && pendiente === 0) {
            mensaje = 'Total aplicado ' + operaciones.importe(totalVenta);
            valido = true;
        } else if (efectivo !== null && pendiente > 0 && efectivo >= pendiente) {
            mensaje = 'Total aplicado ' + operaciones.importe(totalVenta) + ' · Cambio ' + operaciones.importe(efectivo - pendiente);
            valido = true;
        } else {
            mensaje = 'Los pagos deben cubrir el total de la venta.';
        }
    }

    $('#resumen-pago').text(mensaje);
    $('#btnGuardar').prop('disabled', guardando || !valido);
    return valido;
}

function listar() {
    tablaVentas = $('#tbllistado').dataTable({
        "aProcessing": true,
        "aServerSide": false,
        "responsive": true,
        "autoWidth": false,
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
                    title: 'Ventas del Sistema',
                    messageTop: 'Registros de ventas del Sistema',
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
                    title: 'Ventas del Sistema',
                    filename: 'ventas_sistema_' + operaciones.fechaArchivo(),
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
                            text: 'VENTAS DEL SISTEMA',
                            style: {
                                fontSize: 16,
                                alignment: 'center',
                                bold: true,
                                margin: [0, 10, 0, 10]
                            }
                        });

                        // Agregar titulo
                        let tituloTexto = 'Ventas registradas';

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
            url: '../ajax/venta.php?op=listar',
            type: "get",
            dataType: "json",
            error: function (e) {
                console.log(e.responseText);
            }
        },
        "bDestroy": true,
        "pageLength": 10,
        "lengthMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Todos"]],
        "order": [[1, "desc"]],
        "columnDefs": [{ "orderable": false, "targets": 0 }],
        "language": {
            "sProcessing": "Procesando...",
            "sLengthMenu": "Mostrar _MENU_ registros",
            "sZeroRecords": "No se encontraron resultados",
            "sEmptyTable": "Ningún dato disponible en esta tabla",
            "sInfo": "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ ventas",
            "sInfoEmpty": "Mostrando registros del 0 al 0 de un total de 0 ventas",
            "sInfoFiltered": "(filtrado de un total de _MAX_ ventas)",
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

function listarProductos() {
    if (tablaProductos) {
        tablaProductos.clear().draw();
        tablaProductos.ajax.reload();
        return;
    }
    tablaProductos = $('#tblproductos').dataTable({
        "aProcessing": true,
        "aServerSide": false,
        "responsive": true,
        "autoWidth": false,
        dom: 'Bfrtip',
        buttons: [{
            extend: 'colvis',
            text: 'Visualización de columnas'
        }],
        "ajax": {
            url: '../ajax/venta.php?op=listarProductos',
            data: consulta => { consulta.idsucursal = $('#idsucursal').val(); },
            type: "get",
            dataType: "json",
            error: function (e) {
                console.log(e.responseText);
            }
        },
        "bDestroy": true,
        "pageLength": 5,
        "lengthMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Todos"]],
        "order": [[1, "asc"]],
        "language": {
            "sProcessing": "Procesando...",
            "sLengthMenu": "Mostrar _MENU_ registros",
            "sZeroRecords": "No se encontraron resultados",
            "sEmptyTable": "Ningún producto disponible",
            "sInfo": "Mostrando productos del _START_ al _END_ de un total de _TOTAL_ productos",
            "sInfoEmpty": "Mostrando productos del 0 al 0 de un total de 0 productos",
            "sInfoFiltered": "(filtrado de un total de _MAX_ productos)",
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


function guardarVenta(evento) {
    evento.preventDefault();
    if (guardando || !calcularPago()) return;

    lectorQr.cerrar();
    const datos = new FormData(this);
    datos.set('idsucursal', $('#idsucursal').val());
    metodosSeleccionados().forEach(function (idMetodo, indice) {
        const importe = $('#monto_' + idMetodo).val();
        const campo = idMetodo === idEfectivo ? 'efectivo_recibido' : 'monto';
        datos.append('pagos_detalle[' + indice + '][' + campo + ']', importe);
    });

    guardando = true;
    $('#btnGuardar, #btnCancelar').prop('disabled', true);
    operaciones.actualizarAccionesArticulos(datos.get('idsucursal'), guardando);
    $.ajax({
        url: '../ajax/venta.php?op=guardaryeditar',
        type: 'POST',
        contentType: false,
        processData: false,
        data: datos,
    }).done(function (respuesta) {
        const id = String(respuesta).trim();
        if (!/^[1-9][0-9]*$/.test(id)) {
            operaciones.avisar('No se pudo registrar la venta.');
            return;
        }
        mostrarform(false);
        tablaVentas.ajax.reload(null, false);
        bootbox.confirm('Venta registrada. ¿Desea imprimir el ticket?', function (imprimir) {
            if (imprimir) window.open('../reportes/rptventas.php?id=' + id, '_blank', 'noopener');
        });
    }).fail(peticion => operaciones.avisarErrorAlGuardar(peticion)).always(function () {
        guardando = false;
        $('#btnCancelar').prop('disabled', false);
        actualizarTotales();
    });
}

function mostrar(idventa) {
    const cabecera = $.post('../ajax/venta.php?op=mostrar', {idventa}, null, 'json');
    const detalle = $.post('../ajax/venta.php?op=listarDetalle&id=' + idventa);
    $.when(cabecera, detalle).done(function (cabeceraRespuesta, detalleRespuesta) {
        const venta = cabeceraRespuesta[0];
        if (!venta) return;
        mostrarform(true);
        $('#idventa').val(venta.idventa);
        $('#idcliente').val(venta.idcliente).prop('disabled', true).selectpicker('refresh');
        $('#idsucursal, #metodopago').prop('disabled', true).selectpicker('refresh');
        $('#grupoMetodoPago').hide();
        $('#referencia-venta').text([
            'Venta #' + venta.idventa, venta.fecha, venta.sucursal || 'Sucursal sin registrar',
            Number(venta.estado) === 0 ? 'Anulada' : 'Aceptada',
        ].filter(Boolean).join(' · ')).show();
        $('#detalles').html(detalleRespuesta[0]);
        $('#btnGuardar, #btnAgregarArt, #btnEscanearQr').hide();
        const pagos = $('#campos-pago').empty();
        const moneda = window.POS_MONEDA;
        venta.pagos.forEach(function (pago) {
            const efectivo = pago.efectivo_recibido === null ? '' :
                ` · Recibido ${moneda} ${pago.efectivo_recibido} · Cambio ${moneda} ${pago.efectivo_cambio ?? '0.00'}`;
            $('<p>').text(pago.metodo_nombre + ' · ' + moneda + ' ' + pago.monto + efectivo +
                (pago.estado === 'ANULADO' ? ' · Anulado' : '')).appendTo(pagos);
        });
        if (!venta.pagos.length) {
            const metodo = venta.metodopago ? 'Método registrado ' + venta.metodopago : 'Sin método de pago registrado.';
            $('<p>').text(metodo).appendTo(pagos);
        }
        $('#resumen-pago').empty();
    }).fail(peticion => operaciones.avisarError(peticion));
}

function anular(idventa) {
    bootbox.confirm('¿Está seguro de anular esta venta?', function (confirmado) {
        if (confirmado) {
            $.post('../ajax/venta.php?op=anular', {idventa}).done(function (mensaje) {
                operaciones.avisar(mensaje);
                tablaVentas.ajax.reload(null, false);
            }).fail(peticion => operaciones.avisarError(peticion));
        }
    });
}

function agregarDetalle(id, producto, precio, stock) {
    operaciones.agregarDesdeCatalogo(() => agregarUnidadProducto(id, producto, precio, stock));
}

function agregarUnidadProducto(id, producto, precio, stock) {
    const mensajeStock = 'No hay más unidades disponibles de ' + producto + '.';
    const existente = $('#producto-' + id);
    if (existente.length) {
        return operaciones.incrementarCantidad(existente.find('[name="cantidad[]"]'), mensajeStock, stock);
    }
    if (stock < 1) throw new Error(mensajeStock);

    const fila = $('<tr>').addClass('filas').attr('id', 'producto-' + id);
    const quitar = $('<button type="button" class="btn btn-danger btn-xs" aria-label="Quitar producto">×</button>');
    quitar.on('click', function () {
        fila.remove();
        actualizarTotales();
    });
    $('<td>').append(quitar).appendTo(fila);
    $('<td>').text(producto).append($('<input type="hidden" name="idproducto[]">').val(id)).appendTo(fila);
    $('<td>').append(operaciones.cantidadArticulo(producto, stock)).appendTo(fila);
    $('<td>').append(operaciones.precioCatalogo(precio, 'Precio de venta de ' + producto)).appendTo(fila);
    $('<td>').append($('<input type="number" name="descuento[]" min="0" step="0.01" required>').val(0)).appendTo(fila);
    $('<td>').addClass('subtotal').appendTo(fila);
    fila.appendTo('#detalles tbody');
    actualizarTotales();
    return 1;
}

init();
