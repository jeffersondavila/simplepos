let tabla;
let tablaProductos;
let guardando = false;
const lectorQr = crearLectorQr('traspaso', '#idsucursal_origen', producto =>
    agregarPresentacion(producto));

function init() {
    mostrarform(false);
    listar();

    $('#formulario').on('submit', guardarTraspaso);
    $('#detalles').on('input', '[name="cantidad[]"]', actualizarFormulario);
    $('#detalles').on('change', 'select[name="presentacion[]"]', evento =>
        operaciones.cambiarPresentacion(evento.currentTarget, {actualizar: actualizarFormulario, guardando}));
    $('#idsucursal_origen, #idsucursal_destino').on('change', actualizarFormulario);
    $('#idsucursal_destino').on('change', lectorQr.cerrar);
    operaciones.prepararCatalogo('#idsucursal_origen', listarProductos);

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

    const filas = $('#detalles tbody tr');
    filas.find('select[name="presentacion[]"]').prop('disabled', guardando);
    let cantidadesValidas = true;
    filas.each(function () {
        const fila = $(this);
        operaciones.actualizarLimitePorStock(fila);
        const unidades = operaciones.unidadesRenglon(fila);
        const cantidadValida = Number.isInteger(unidades);
        fila.find('.unidades-traspaso').text(cantidadValida ? unidades : '—');
        cantidadesValidas = cantidadesValidas && cantidadValida;
    });
    const hayProductos = filas.length > 0;
    const stockSuficiente = operaciones.existenciasSuficientes(filas);
    let mensaje = '';
    if (!cantidadesValidas) mensaje = 'Revise las cantidades del traspaso.';
    else if (!stockSuficiente) mensaje = 'Stock insuficiente en la sucursal de origen. Ajuste las cantidades del traspaso.';
    $('#estado-cantidades-traspaso').text(mensaje);
    $('#idsucursal_origen').prop('disabled', hayProductos).selectpicker('refresh');
    operaciones.actualizarAccionesArticulos(origen, guardando);
    $('#btnGuardar').prop('disabled', guardando || !origen || !destino.val() || !hayProductos || !stockSuficiente);
}

function listar() {
    tabla = $('#tbllistado').dataTable({
        "responsive": true,
        "autoWidth": false,
        "aProcessing": true,
        "aServerSide": false,
        dom: 'Bfrtip',
        buttons: reportesOperacion.botones('traspaso', 'Traspasos de Stock', 'traspasos_stock'),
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
            { "data": "estado" },
            { "data": "idtraspaso" }
        ]
    }).DataTable();
}


function guardarTraspaso(evento) {
    evento.preventDefault();
    if (guardando || $('#btnGuardar').prop('disabled')) return;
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
            const presentacion = operaciones.etiquetaPresentacion(renglon.presentacion, renglon.equivalencia);
            [renglon.producto, renglon.codigo, presentacion, renglon.cantidad, renglon.equivalencia, renglon.stock_actual, renglon.estado]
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
        tablaProductos.clear().draw();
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

function agregarDetalle(producto) {
    operaciones.agregarDesdeCatalogo(() => agregarPresentacion(producto));
}

function agregarPresentacion(producto) {
    return operaciones.agregarRenglonArticulo(producto, fila => {
        $('<td>').addClass('unidades-traspaso').appendTo(fila);
        $('<td>').addClass('stock-actual').text(producto.stock).appendTo(fila);
    }, actualizarFormulario, true);
}

init();
