var tabla;

// Función que se ejecuta al inicio
function init() {
    operaciones.observarExportacionConsulta('idproveedor');
    reportesOperacion.activarDetalle('compra');
    listar();
    $('#fecha_inicio, #fecha_fin, #idproveedor').on('change', listar);
}

// Función para listar las compras según los filtros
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
        "processing": true,
        dom: 'Bfrtip',
        buttons: reportesOperacion.botones('compra', 'Compras por Fecha y Proveedor', 'compras_sistema', 'idproveedor'),
        columnDefs: [{targets: 'columna-acciones', orderable: false, searchable: false}],
        "ajax": {
            url: '../ajax/consultas.php?op=comprasfecha',
            data: function (filtros) {
                filtros.fecha_inicio = $('#fecha_inicio').val();
                filtros.fecha_fin = $('#fecha_fin').val();
                filtros.idproveedor = $('#idproveedor').val();
            },
            type: "get",
            dataType: "json",
            error: function (e) {
                console.log(e.responseText);
            }
        },
        "pageLength": 10,
        "lenghtMenu": [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Todos"]],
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

init();
