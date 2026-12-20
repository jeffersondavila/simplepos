let tablaCompras;
let tablaProductos;
let guardando = false;
let totalCompra = 0;
const maximoUnidades = 2147483647;
const plantillaCompra = $('#detalles').html();
const lectorQr = crearLectorQr('compra', '#idsucursal', producto =>
    agregarPresentacion(producto));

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
    $('#detalles').on('input', '.filas [name="cantidad[]"]', actualizarTotales);
    $('#detalles').on('change', 'select[name="presentacion[]"]', cambiarPresentacion);
    operaciones.prepararCatalogo('#idsucursal', listarProductos);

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
        buttons: reportesOperacion.botones('compra', 'Compras del Sistema', 'compras_sistema'),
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
        tablaProductos.clear().draw();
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
    $('#btnGuardar, #btnCancelar').prop('disabled', true);
    $('#detalles select[name="presentacion[]"]').prop('disabled', true);
    operaciones.actualizarAccionesArticulos(datos.get('idsucursal'), guardando);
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
    }).fail(avisarErrorCompra).always(function () {
        guardando = false;
        $('#btnCancelar').prop('disabled', false);
        actualizarTotales();
    });
}

function avisarErrorCompra(peticion) {
    const respuesta = peticion.responseJSON;
    if (peticion.status === 409 && respuesta?.precios) {
        $('#detalles .filas').each(function () {
            const fila = $(this);
            const id = fila.data('producto');
            Object.entries(fila.data('presentaciones')).forEach(([tipo, detalle]) => {
                const precios = tipo === 'Caja' ? respuesta.precios_caja : respuesta.precios;
                if (precios?.[id] !== undefined) detalle.precio = precios[id];
            });
        });
    }
    operaciones.avisarErrorAlGuardar(peticion);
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
        $('<td>').append(operaciones.precioCatalogo(precio, 'Precio de compra de ' + nombre)).appendTo(fila);
        $('<td>').addClass('subtotal').appendTo(fila);
    }, actualizarTotales);
}

function aplicarPresentacion(fila, presentacion, cantidad) {
    const {equivalencia, precio} = fila.data('presentaciones')[presentacion];
    const nombre = fila.data('nombre');
    const nombreCantidad = presentacion === 'Caja' ? 'cajas de ' + nombre : nombre;
    fila.data('presentacion', presentacion).attr('id', operaciones.idRenglonArticulo(fila.data('producto'), presentacion));
    fila.find('[name="presentacion[]"]').val(presentacion);
    fila.find('[name="equivalencia_esperada[]"]').val(equivalencia);
    fila.find('[name="cantidad[]"]').val(cantidad).attr({
        max: Math.floor(maximoUnidades / equivalencia),
        'aria-label': 'Cantidad de ' + nombreCantidad,
    });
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
    if ($('#' + operaciones.idRenglonArticulo(fila.data('producto'), nueva)).length) {
        operaciones.avisar('Ya hay un renglón de ' + operaciones.etiquetaPresentacion(nueva, equivalencia) +
            ' para ' + nombre + '. Ajuste la cantidad en ese renglón.');
        return;
    }

    const maximo = Math.floor(maximoUnidades / equivalencia);
    const cantidad = fila.find('[name="cantidad[]"]')[0].valueAsNumber;
    if (nueva === 'Caja' && cantidad !== 1) {
        const campo = operaciones.cantidadArticulo('cajas de ' + nombre, maximo).removeAttr('name').val('');
        const mensaje = $('<div>').append($('<p>').text('Indique cuántas cajas de ' + equivalencia +
            ' recibió en este renglón.'), campo);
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

function actualizarTotales() {
    const filas = $('#detalles .filas');
    filas.find('select[name="presentacion[]"]').prop('disabled', guardando);
    let total = 0;
    let valido = true;
    filas.each(function () {
        const fila = $(this);
        const cantidad = Number(fila.find('[name="cantidad[]"]').val());
        const precio = operaciones.centavos(fila.find('[name="precio_esperado[]"]').val());
        const subtotal = cantidad * precio;
        const lineaValida = operaciones.unidadesRenglon(fila) <= maximoUnidades &&
            Number.isSafeInteger(subtotal) && subtotal <= operaciones.maxCentavos;
        fila.find('.subtotal').text(lineaValida ? operaciones.importe(subtotal) : '—');
        valido = valido && lineaValida;
        total += subtotal;
    });
    totalCompra = valido && total <= operaciones.maxCentavos ? total : null;
    $('#total').text(totalCompra === null ? 'Revise los importes' : operaciones.importe(totalCompra));
    $('#idsucursal').prop('disabled', filas.length > 0).selectpicker('refresh');
    operaciones.actualizarAccionesArticulos($('#idsucursal').val(), guardando);
    $('#btnGuardar').prop('disabled', guardando || !filas.length || totalCompra === null);
}

init();
