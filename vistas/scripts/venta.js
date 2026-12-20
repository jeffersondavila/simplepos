let tablaVentas;
let tablaProductos;
let guardando = false;
let totalVenta = 0;
let clienteGenericoId = '';
let idEfectivo = '';
const nombresMetodo = {};
const plantillaVenta = $('#detalles').html();
const lectorQr = crearLectorQr('venta', '#idsucursal', producto =>
    agregarPresentacion(producto));

function init() {
    mostrarform(false);
    listar();

    $('#formulario').on('submit', guardarVenta);
    $('#idsucursal').on('change', actualizarTotales);
    $('#metodopago').on('change', mostrarCamposPago);
    $('#campos-pago').on('input', 'input', calcularPago);
    $('#detalles').on('input', '.filas input', actualizarTotales);
    $('#detalles').on('change', 'select[name="presentacion[]"]', cambiarPresentacion);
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
        const disponibles = stockDisponible(fila);
        const equivalencia = Number(fila.find('[name="equivalencia_esperada[]"]').val());
        const maximo = Math.floor(disponibles / equivalencia);
        const campoCantidad = fila.find('[name="cantidad[]"]').attr('max', maximo);
        const cantidad = campoCantidad[0].valueAsNumber;
        const selector = fila.find('select[name="presentacion[]"]').prop('disabled', guardando);
        const caja = fila.data('presentaciones').Caja;
        if (caja) {
            const insuficiente = disponibles < caja.equivalencia;
            const etiqueta = operaciones.etiquetaPresentacion('Caja', caja.equivalencia);
            selector.find('[value="Caja"]').prop('disabled', insuficiente)
                .text(etiqueta + (insuficiente ? ' (Stock insuficiente)' : ''));
        }
        const precioCapturado = fila.find('[name="precio_esperado[]"]').val();
        const precio = operaciones.centavos(precioCapturado);
        const campoDescuento = fila.find('[name="descuento[]"]').attr('max', precioCapturado);
        const descuento = operaciones.centavos(campoDescuento.val());
        const importeBruto = cantidad * precio;
        const importeNeto = cantidad * (precio - descuento);
        const lineaValida = Number.isInteger(cantidad) && cantidad > 0 && cantidad <= maximo &&
            Number.isSafeInteger(importeBruto) && importeBruto <= operaciones.maxCentavos &&
            Number.isInteger(descuento) && descuento <= precio;
        fila.find('.subtotal').text(lineaValida ? operaciones.importe(importeNeto) : '—');
        valido = valido && lineaValida;
        bruto += importeBruto;
        neto += importeNeto;
    });
    totalVenta = valido && bruto <= operaciones.maxCentavos && operaciones.existenciasSuficientes(filas) ? neto : null;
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
        mensaje = 'Revise las existencias, cantidades, precios y descuentos.';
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
        buttons: reportesOperacion.botones('venta', 'Ventas del Sistema', 'ventas_sistema'),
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
    $('#detalles select[name="presentacion[]"]').prop('disabled', true);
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
    }).fail(avisarErrorVenta).always(function () {
        guardando = false;
        $('#btnCancelar').prop('disabled', false);
        actualizarTotales();
    });
}

function avisarErrorVenta(peticion) {
    const respuesta = peticion.responseJSON;
    if (peticion.status === 409 && respuesta?.precios) {
        $('#detalles .filas').each(function () {
            const fila = $(this);
            const id = fila.data('producto');
            const presentaciones = fila.data('presentaciones');
            const precioUnidad = respuesta.precios[id];
            const precioCaja = respuesta.precios_caja?.[id];
            if (precioUnidad !== undefined) presentaciones.Unidad.precio = precioUnidad;
            if (precioCaja !== undefined && presentaciones.Caja) presentaciones.Caja.precio = precioCaja;
        });
    }
    operaciones.avisarErrorAlGuardar(peticion);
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

function agregarDetalle(producto) {
    operaciones.agregarDesdeCatalogo(() => agregarPresentacion(producto));
}

function agregarPresentacion(producto) {
    return operaciones.agregarRenglonArticulo(producto, (fila, nombre, precio) => {
        const {presentaciones, presentacion = 'Unidad'} = producto;
        fila.data({nombre, presentaciones, presentacion});
        const celda = fila.find('[name="presentacion[]"]').parent();
        const equivalencia = celda.find('[name="equivalencia_esperada[]"]').detach();
        const selector = $('<select name="presentacion[]" class="form-control input-sm" required>')
            .attr('aria-label', 'Presentación de ' + nombre);
        Object.entries(presentaciones).forEach(([tipo, detalle]) => {
            selector.append(new Option(operaciones.etiquetaPresentacion(tipo, detalle.equivalencia), tipo));
        });
        celda.empty().append(selector.val(presentacion), equivalencia);
        $('<td>').append(operaciones.precioCatalogo(precio, 'Precio de venta de ' + nombre)).appendTo(fila);
        $('<td>').append($('<input type="number" name="descuento[]" min="0" step="0.01" required>').val(0)).appendTo(fila);
        $('<td>').addClass('subtotal').appendTo(fila);
    }, actualizarTotales, true);
}

function stockDisponible(fila) {
    const otraPresentacion = fila.data('presentacion') === 'Caja' ? 'Unidad' : 'Caja';
    const otraFila = $('#' + operaciones.idRenglonArticulo(fila.data('producto'), otraPresentacion));
    const usadas = otraFila.length ? operaciones.unidadesRenglon(otraFila) : 0;
    const saldo = fila.data('stock') - usadas;
    return saldo > 0 ? saldo : 0;
}

function aplicarPresentacion(fila, presentacion, cantidad) {
    const {equivalencia, precio} = fila.data('presentaciones')[presentacion];
    fila.data('presentacion', presentacion).attr('id', operaciones.idRenglonArticulo(fila.data('producto'), presentacion));
    fila.find('select[name="presentacion[]"]').val(presentacion);
    fila.find('[name="equivalencia_esperada[]"]').val(equivalencia);
    fila.find('[name="cantidad[]"]').val(cantidad).attr('aria-label',
        'Cantidad de ' + (presentacion === 'Caja' ? 'cajas de ' : '') + fila.data('nombre'));
    fila.find('[name="precio_esperado[]"]').val(precio);
    actualizarTotales();
}

function cambiarPresentacion() {
    const selector = $(this);
    const fila = selector.closest('tr');
    const anterior = fila.data('presentacion');
    const nueva = this.value;
    selector.val(anterior);
    const datos = fila.data('presentaciones')[nueva];
    if (guardando || nueva === anterior || !datos) return;

    const {equivalencia} = datos;
    const nombre = fila.data('nombre');
    const maximo = Math.floor(stockDisponible(fila) / equivalencia);
    if (maximo < 1) {
        operaciones.avisar('Stock insuficiente de ' + nombre + '.');
        return;
    }
    if ($('#' + operaciones.idRenglonArticulo(fila.data('producto'), nueva)).length) {
        operaciones.avisar('Ya hay un renglón de ' + operaciones.etiquetaPresentacion(nueva, equivalencia) +
            ' para ' + nombre + '. Ajuste la cantidad en ese renglón.');
        return;
    }

    const cantidad = fila.find('[name="cantidad[]"]')[0].valueAsNumber;
    if (nueva === 'Caja' && cantidad !== 1) {
        const campo = operaciones.cantidadArticulo('cajas de ' + nombre, maximo).removeAttr('name').val('');
        const mensaje = $('<div>').append($('<p>').text('Indique cuántas cajas de ' + equivalencia +
            ' quiere vender en este renglón. Máximo ' + maximo + '.'), campo);
        const dialogo = bootbox.dialog({
            title: 'Cantidad de cajas',
            message: mensaje,
            buttons: {
                cancelar: {label: 'Cancelar', className: 'btn-default'},
                aplicar: {
                    label: 'Aplicar',
                    className: 'btn-primary',
                    callback: function () {
                        if (!campo[0].reportValidity()) return false;
                        aplicarPresentacion(fila, nueva, campo[0].valueAsNumber);
                    },
                },
            },
        });
        dialogo.on('shown.bs.modal', () => campo.trigger('focus'));
        return;
    }
    if (!Number.isInteger(cantidad) || cantidad < 1 || cantidad > maximo) {
        operaciones.avisar('Indique una cantidad válida para cambiar la presentación de ' + nombre + '.');
        return;
    }
    aplicarPresentacion(fila, nueva, cantidad);
}

init();
