<?php
//activamos almacenamiento en el buffer
ob_start();
require_once "../config/auth.php";
iniciarSesionSegura();
if (!isset($_SESSION['nombre'])) {
  header("Location: login.html");
} else {
  require 'header.php';

  if ($_SESSION['compras'] == 1) {
?>
    <style>
      html,
      body {
        overflow-x: hidden;
        max-width: 100%;
        position: relative;
      }

      /* Asegurarse de que los modales no afecten el scroll */
      .modal-open {
        padding-right: 0 !important;
        overflow: auto !important;
      }

      /* Evitar que el backdrop cause desplazamiento */
      .modal-backdrop {
        width: 100% !important;
        height: 100% !important;
      }
    </style>

    <div class="content-wrapper">
      <!-- Main content -->
      <section class="content">
        <!-- Default box -->
        <div class="row">
          <div class="col-md-12">
            <div class="box box-primary">
              <div class="box-header with-border">
                <h1 class="box-title">Compras</h1>
                <div class="box-tools pull-right">
                  <button class="btn btn-primary btn-sm" onclick="mostrarform(true)" id="btnagregar"><i class="fa fa-plus-circle"></i> Agregar</button>
                  <button type="button" class="btn btn-box-tool" data-widget="collapse">
                    <i class="fa fa-minus"></i>
                  </button>
                </div>
              </div>
              <!-- /.box-header -->
              <div class="box-body">
                <!-- Listado de ingresos -->
                <div class="panel-body table-responsive" id="listadoregistros">
                  <table id="tbllistado" class="table table-striped table-bordered table-condensed table-hover">
                    <thead>
                      <th class="columna-acciones">Opciones</th>
                      <th>Fecha</th>
                      <th>Proveedor</th>
                      <th>Usuario</th>
                      <th>Total de compra (<?= htmlspecialchars(PRO_MONEDA) ?>)</th>
                      <th>Estado</th>
                      <th>Sucursal</th>
                      <th class="columna-documento">No.</th>
                    </thead>
                    <tbody></tbody>
                  </table>
                </div>

                <!-- Formulario de registro -->
                <div class="panel-body" id="formularioregistros">
                  <form action="" name="formulario" id="formulario" method="POST">
                    <div class="form-group col-md-6 col-xs-12">
                      <label for="idproveedor">Proveedor(*):</label>
                      <input type="hidden" name="idcompra" id="idcompra">
                      <select name="idproveedor" id="idproveedor" class="form-control selectpicker" data-live-search="true" required></select>
                    </div>
                    <div class="form-group col-md-6 col-xs-12">
                      <label for="idsucursal">Sucursal</label>
                      <select name="idsucursal" id="idsucursal" class="form-control selectpicker" data-live-search="true" required>
                        <option value="">Seleccione una sucursal</option>
                      </select>
                    </div>

                    <p id="referencia-compra" class="col-xs-12" style="display:none"></p>

                    <div class="form-group col-lg-12 col-md-12 col-sm-12 col-xs-12">
                      <div class="panel panel-primary">
                        <div class="panel-heading">
                          <div class="panel-title">
                            <button class="btn btn-info" id="btnAgregarArt" type="button" data-toggle="modal" data-target="#myModal">
                              <i class="fa fa-plus"></i> Agregar Productos
                            </button>
                            <button class="btn btn-default" id="btnEscanearQr" type="button" data-toggle="modal" data-target="#modalLectorQr" aria-haspopup="dialog">
                              <i class="fa fa-camera" aria-hidden="true"></i> Escanear QR
                            </button>
                          </div>
                          <p id="ayudaSucursalArticulos" style="margin: 8px 0 0;">Selecciona la sucursal de la compra para agregar artículos.</p>
                        </div>
                        <div class="panel-body table-responsive">
                          <table id="detalles" class="table table-striped table-bordered table-condensed table-hover">
                            <thead style="background-color:#A9D0F5">
                              <th>Opciones</th>
                              <th>Producto</th>
                              <th>Presentación</th>
                              <th>Cantidad</th>
                              <th>Costo por presentación (<?= htmlspecialchars(PRO_MONEDA) ?>)</th>
                              <th>Subtotal</th>
                            </thead>
                            <tbody></tbody>
                            <tfoot>
                              <tr>
                                <th colspan="5">TOTAL</th>
                                <th>
                                  <h4 id="total"><?php echo htmlspecialchars(PRO_MONEDA); ?> 0.00</h4>
                                </th>
                              </tr>
                            </tfoot>
                          </table>
                        </div>
                      </div>
                    </div>

                    <div class="form-group col-lg-12 col-md-12 col-sm-12 col-xs-12">
                      <hr>
                      <div class="text-right">
                        <button class="btn btn-primary btn-lg" type="submit" id="btnGuardar">
                          <i class="fa fa-save"></i> Guardar
                        </button>
                        <button class="btn btn-danger btn-lg" onclick="cancelarform()" type="button" id="btnCancelar">
                          <i class="fa fa-arrow-circle-left"></i> Cancelar
                        </button>
                      </div>
                    </div>
                  </form>
                </div>
              </div>
              <!-- /.box-body -->
            </div>
            <!-- /.box -->
          </div>
          <!-- /.col -->
        </div>
        <!-- /.row -->
      </section>
      <!-- /.content -->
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
                <th>Nombre</th>
                <th>Código</th>
                <th>Stock (unidades)</th>
                <th>Imagen</th>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <div class="modal-footer">
            <button class="btn btn-default" type="button" data-dismiss="modal">Cerrar</button>
          </div>
        </div>
      </div>
    </div>
    <!-- Fin Modal -->
  <?php
    require 'lector_qr.php';
  } else {
    require 'noacceso.php';
  }
  require 'footer.php';
  if ($_SESSION['compras'] == 1) {
  ?>
    <script src="../public/js/jsQR-1.4.0.js"></script>
    <script src="scripts/lector_qr.js"></script>
    <script src="scripts/reportes_operacion.js?v=<?= hash_file('sha256', __DIR__ . '/scripts/reportes_operacion.js') ?>"></script>
    <script src="scripts/compra.js?v=<?= hash_file('sha256', __DIR__ . '/scripts/compra.js') ?>"></script>
<?php
  }
}
ob_end_flush();
?>
