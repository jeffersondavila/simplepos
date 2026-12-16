var tabla;

// Función que se ejecuta al inicio
function init() {
    operaciones.observarExportacionConsulta('idcliente');
    reportesOperacion.activarDetalle('venta');
    listar();
    // Cargamos los clientes en el select
    $.post("../ajax/venta.php?op=selectCliente", { incluirInactivos: 1 }, function (r) {
        $("#idcliente").html(r).prepend(new Option('Todos los clientes', '')).val('');
        $('#idcliente').selectpicker('refresh');
    });

    $('#fecha_inicio, #fecha_fin, #idcliente').on('change', listar);
}

// Función para listar las ventas según los filtros
function listar() {
    const inicio = $('#fecha_inicio').val();
    const fin = $('#fecha_fin').val();

    if (tabla) operaciones.habilitarExportacionConsulta(tabla, false);
    if (!inicio || !fin) return;
    if (inicio > fin) {
        alert("La fecha de inicio no puede ser mayor a la fecha fin");
        return;
    }

    if (tabla) {
        tabla.ajax.reload();
        return;
    }

    tabla = $('#tbllistado').dataTable({
        "responsive": true,
        "autoWidth": false,
        dom: 'Bfrtip',
        buttons: reportesOperacion.botones('venta', 'Ventas por Cliente', 'ventas_cliente', 'idcliente'),
        columns: [0, 1, 2, 3, 4, 5, 6, 7, 9].map(data => ({data})),
        columnDefs: [{targets: 'columna-acciones', orderable: false, searchable: false}],
        "ajax": {
            url: '../ajax/consultas.php?op=ventasfechacliente',
            data: function (filtros) {
                filtros.fecha_inicio = $('#fecha_inicio').val();
                filtros.fecha_fin = $('#fecha_fin').val();
                filtros.idcliente = $('#idcliente').val();
            },
            type: "get",
            dataType: "json",
            error: function (e) {
                console.log(e.responseText);
            }
        },
        "pageLength": 10,
        "lengthMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Todos"]],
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
        },
        "footerCallback": function () {
            const api = this.api();
            const sumarAceptadas = filas => filas.toArray().reduce((total, fila) => {
                return Number(fila[8]) === 1 ? total + Math.round(Number(fila[3]) * 100) : total;
            }, 0);
            const pagina = sumarAceptadas(api.rows({page: 'current'}).data());
            const total = sumarAceptadas(api.rows({search: 'applied'}).data());
            $(api.column(3).footer()).text(operaciones.importe(pagina) + ' (' + operaciones.importe(total) + ' aceptadas)');
        }
    }).DataTable();
}

// Función para ver detalles de una venta
function verDetalle(idventa) {
    window.open('../reportes/rptventas.php?id=' + idventa, '_blank');
}

init();
