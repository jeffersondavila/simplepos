var tabla;

// Función que se ejecuta al inicio
function init() {
    operaciones.observarExportacionConsulta('idcliente');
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
        buttons: [{
            extend: 'collection',
            text: 'Reportes',
            enabled: false,
            orientation: 'landscape',
            buttons: [
                {
                    text: 'Copiar',
                    extend: 'copy',
                    exportOptions: {
                        columns: ':visible'
                    }
                },
                {
                    text: 'Excel',
                    extend: 'excel',
                    title: 'Ventas por Cliente',
                    messageTop: 'Registros de ventas por cliente',
                    messageBottom: 'Documento generado el ' + operaciones.fechaGeneracion(),
                    exportOptions: {
                        columns: ':visible'
                    }
                },
                {
                    text: 'CSV',
                    extend: 'csv',
                    exportOptions: {
                        columns: ':visible'
                    }
                },
                {
                    extend: 'pdf',
                    text: 'PDF',
                    title: 'Ventas por Cliente',
                    filename: 'ventas_cliente_' + operaciones.fechaArchivo(),
                    pageSize: 'LETTER',
                    exportOptions: {
                        columns: ':visible'
                    },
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
                            text: 'VENTAS POR CLIENTE - SIMPLEPOS',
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
                                    text: 'SimplePOS - Sistema de Ventas',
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
