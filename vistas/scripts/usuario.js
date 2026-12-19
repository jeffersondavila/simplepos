var tabla;

// Función que se ejecuta al inicio
function init() {
    mostrarform(false);
    listar();

    $("#formulario").on("submit", function (e) {
        guardaryeditar(e);
    });

    // Mostramos los permisos
    $.post("../ajax/usuario.php?op=permisos&id=", function (r) {
        if (!$("#idusuario").val()) $("#permisos").html(r);
    });
}

// Función limpiar
function limpiar() {
    $("#nombre").val("");
    $("#apellidopaterno").val("");
    $("#apellidomaterno").val("");
    operaciones.cargarDocumento();
    $("#direccion").val("");
    $("#telefono").val("");
    $("#correo").val("");
    $("#cargo").val("");
    $("#clave").val("").prop("required", true);
    $("#clave-requerida").show();
    $("#imagen").val("");
    $("#imagenmuestra").hide().removeAttr("src");
    $("#permisos input:checkbox").prop("checked", false);
    $("#idusuario").val("");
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
                    title: 'Usuarios del Sistema',
                    messageTop: 'Registros de usuarios del Sistema',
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
                    title: 'Usuarios del Sistema',
                    filename: 'usuarios_sistema_' + operaciones.fechaArchivo(),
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
                            text: 'USUARIOS DEL SISTEMA',
                            style: {
                                fontSize: 16,
                                alignment: 'center',
                                bold: true,
                                margin: [0, 10, 0, 10]
                            }
                        });

                        // Agregar titulo
                        let tituloTexto = 'Usuarios registrados';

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
            url: '../ajax/usuario.php?op=listar',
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
            "sInfo": "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ usuarios",
            "sInfoEmpty": "Mostrando registros del 0 al 0 de un total de 0 usuarios",
            "sInfoFiltered": "(filtrado de un total de _MAX_ usuarios)",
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
    $("#btnGuardar, #btnCancelar").prop("disabled", true);
    var formData = new FormData($("#formulario")[0]);

    $.ajax({
        url: "../ajax/usuario.php?op=guardaryeditar",
        type: "POST",
        data: formData,
        contentType: false,
        processData: false,
        success: function (datos) {
            bootbox.alert(datos);
            mostrarform(false);
            tabla.ajax.reload();
        },
        error: peticion => operaciones.avisarError(peticion),
        complete: function () {
            $("#btnGuardar, #btnCancelar").prop("disabled", false);
        }
    });
}

// Función para mostrar datos del usuario
function mostrar(idusuario) {
    $.when(
        $.post("../ajax/usuario.php?op=mostrar", { idusuario }, null, "json"),
        $.post("../ajax/usuario.php?op=permisos&id=" + idusuario)
    ).done(function (respuestaUsuario, respuestaPermisos) {
        const data = respuestaUsuario[0];
        mostrarform(true);

        $("#nombre").val(data.nombre);
        $("#apellidopaterno").val(data.apellidopaterno);
        $("#apellidomaterno").val(data.apellidomaterno);
        operaciones.cargarDocumento(data.tipodocumento, data.numdocumento);
        $("#direccion").val(data.direccion);
        $("#telefono").val(data.telefono);
        $("#correo").val(data.correo);
        $("#cargo").val(data.cargo);
        $("#clave").prop("required", false);
        $("#clave-requerida").hide();
        $("#imagenmuestra").attr("src", data.imagen ? "../files/usuarios/" + encodeURIComponent(data.imagen) : "../public/img/avatar.png").show();
        $("#idusuario").val(data.idusuario);
        $("#permisos").html(respuestaPermisos[0]);
    }).fail(peticion => operaciones.avisarError(peticion));
}

// Función para desactivar
function desactivar(idusuario) {
    bootbox.confirm("¿Está seguro de desactivar este usuario?", function (result) {
        if (result) {
            $.post("../ajax/usuario.php?op=desactivar", { idusuario: idusuario }, function (e) {
                bootbox.alert(e);
                tabla.ajax.reload();
            });
        }
    });
}

// Función para activar
function activar(idusuario) {
    bootbox.confirm("¿Está seguro de activar este usuario?", function (result) {
        if (result) {
            $.post("../ajax/usuario.php?op=activar", { idusuario: idusuario }, function (e) {
                bootbox.alert(e);
                tabla.ajax.reload();
            });
        }
    });
}

init();
