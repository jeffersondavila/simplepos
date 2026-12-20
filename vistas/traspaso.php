<?php
//Activar el almacenamiento en el buffer
ob_start();
require_once "../config/auth.php";
iniciarSesionSegura();

if (!isset($_SESSION["nombre"])) {
    header("Location: login.html");
} else {
    require 'header.php';

    if ($_SESSION['almacen'] == 1) {
?>
        <div class="content-wrapper">
            <section class="content-header">
                <h1>Traspasos de Stock</h1>
            </section>

            <section class="content">
                <div class="row">
                    <div class="col-md-12">
                        <div class="box">
                            <div class="box-header with-border">
                                <h1 class="box-title">Traspasos</h1>
                                <div class="box-tools pull-right">
                                    <button class="btn btn-primary btn-sm" id="btnagregar" onclick="mostrarform(true)"><i class="fa fa-plus-circle"></i> Nuevo</button>
                                    <button type="button" class="btn btn-box-tool" data-widget="collapse">
                                        <i class="fa fa-minus"></i>
                                    </button>
                                </div>
                            </div>
                            <!-- /.box-header -->
                            <!-- centro -->
                            <div class="panel-body table-responsive" id="listadoregistros">
                                <table id="tbllistado" class="table table-striped table-bordered table-condensed table-hover">
                                    <thead>
                                        <th class="columna-acciones">Opciones</th>
                                        <th>Fecha</th>
                                        <th>Motivo</th>
                                        <th>Usuario</th>
                                        <th>Origen</th>
                                        <th>Destino</th>
                                        <th>Estado</th>
                                        <th class="columna-documento">No.</th>
                                    </thead>
                                    <tbody>
                                    </tbody>
                                </table>
                            </div>

                            <div class="panel-body" id="formularioregistros">
                                <form name="formulario" id="formulario" method="POST">
                                    <div class="form-group col-md-6 col-xs-12">
                                        <label for="idsucursal_origen">Sucursal de origen</label>
                                        <select id="idsucursal_origen" name="idsucursal_origen" class="form-control selectpicker" data-live-search="true" required>
                                            <option value="">Seleccione una sucursal</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-md-6 col-xs-12">
                                        <label for="idsucursal_destino">Sucursal de destino</label>
                                        <select id="idsucursal_destino" name="idsucursal_destino" class="form-control selectpicker" data-live-search="true" required>
                                            <option value="">Seleccione una sucursal</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-lg-6 col-md-6 col-sm-6 col-xs-12">
                                        <label>Motivo:</label>
                                        <input type="hidden" name="idtraspaso" id="idtraspaso">
                                        <input type="text" class="form-control" name="motivo" id="motivo" maxlength="100" placeholder="Motivo del traspaso" required>
                                    </div>
                                    <div class="form-group col-lg-6 col-md-6 col-sm-6 col-xs-12">
                                        <label>Observaciones:</label>
                                        <textarea class="form-control" name="observaciones" id="observaciones" rows="3" placeholder="Observaciones adicionales"></textarea>
                                    </div>

                                    <div class="col-lg-12 col-sm-12 col-md-12 col-xs-12 table-responsive">
                                        <table id="detalles" class="table table-striped table-bordered table-condensed table-hover">
                                            <thead style="background-color:#A9D0F5">
                                                <th>Opciones</th>
                                                <th>Producto</th>
                                                <th>Presentación</th>
                                                <th>Cantidad a Traspasar</th>
                                                <th>Unidades a trasladar</th>
                                                <th>Stock actual (unidades)</th>
                                            </thead>
                                            <tbody>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="form-group col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                        <button class="btn btn-primary" type="button" id="btnAgregarProducto" data-toggle="modal" data-target="#myModal"><i class="fa fa-plus"></i> Agregar Productos</button>
                                        <button class="btn btn-default" id="btnEscanearQr" type="button" data-toggle="modal" data-target="#modalLectorQr" aria-haspopup="dialog">
                                            <i class="fa fa-camera" aria-hidden="true"></i> Escanear QR
                                        </button>
                                        <p id="ayudaSucursalArticulos" class="help-block">Selecciona la sucursal de origen para agregar artículos.</p>
                                        <p id="estado-cantidades-traspaso" class="text-danger" role="status"></p>
                                    </div>

                                    <div class="form-group col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                        <hr>
                                        <div class="text-right">
                                            <button class="btn btn-primary btn-lg" type="submit" id="btnGuardar"><i class="fa fa-save"></i> Guardar</button>
                                            <button class="btn btn-danger btn-lg" onclick="cancelarform()" type="button"><i class="fa fa-arrow-circle-left"></i> Cancelar</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                            <!-- Modal -->
                            <div class="modal fade" id="myModal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel">
                                <div class="modal-dialog modal-lg">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                                            <h4 class="modal-title" id="myModalLabel">Seleccione un producto</h4>
                                        </div>
                                        <div class="modal-body table-responsive">
                                            <table id="tblproductos" class="table table-striped table-bordered table-condensed table-hover">
                                                <thead>
                                                    <th>Opciones</th>
                                                    <th>Código</th>
                                                    <th>Nombre</th>
                                                    <th>Stock (unidades)</th>
                                                    <th>Imagen</th>
                                                </thead>
                                                <tbody>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Fin modal -->

                            <!-- Modal Detalles -->
                            <div class="modal fade" id="modalDetalles" tabindex="-1" role="dialog" aria-labelledby="detalleTraspasoLabel">
                                <div class="modal-dialog" style="width: 70% !important;">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                                            <h4 class="modal-title" id="detalleTraspasoLabel">Detalles del traspaso</h4>
                                        </div>
                                        <div class="modal-body">
                                            <div id="traspaso_info">
                                                <!-- Aquí se cargarán los datos del traspaso -->
                                            </div>
                                            <table id="tbldetalles" class="table table-striped table-bordered table-condensed table-hover">
                                                <thead>
                                                    <th>Producto</th>
                                                    <th>Código</th>
                                                    <th>Presentación</th>
                                                    <th>Cantidad</th>
                                                    <th>Unidades por presentación</th>
                                                    <th>Stock actual (unidades)</th>
                                                    <th>Estado</th>
                                                </thead>
                                                <tbody>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Fin modal detalles -->
                        </div>
                    </div>
                </div>
            </section>
        </div>

    <?php
        require 'lector_qr.php';
    } else {
        require 'noacceso.php';
    }
    require 'footer.php';
    if ($_SESSION['almacen'] == 1) {
    ?>
        <script src="../public/js/jsQR-1.4.0.js"></script>
        <script src="scripts/lector_qr.js"></script>
        <script src="scripts/reportes_operacion.js?v=<?= hash_file('sha256', __DIR__ . '/scripts/reportes_operacion.js') ?>"></script>
        <script src="scripts/traspaso.js?v=<?= hash_file('sha256', __DIR__ . '/scripts/traspaso.js') ?>"></script>
<?php
    }
}
ob_end_flush();
?>
