<?php
// Incluimos verificación de sesión y permisos
require 'header.php';

if ($_SESSION['consultac'] == 1) {
  require_once __DIR__ . '/../modelos/Persona.php';
  $proveedores = (new Persona())->listarp(false);
?>
  <div class="content-wrapper">
    <!-- Main content -->
    <section class="content">
      <!-- Default box -->
      <div class="row">
        <div class="col-md-12">
          <div class="box box-primary">
            <div class="box-header with-border">
              <h1 class="box-title"><i class="fas fa-search-dollar"></i> Consulta de Compras por Fecha y Proveedor</h1>
              <div class="box-tools pull-right">
                <button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-minus"></i></button>
              </div>
            </div>
            <!--box-header-->
            <!--centro-->
            <div class="box-body">
              <div class="row">
                <div class="col-sm-4 col-xs-12">
                  <div class="form-group">
                    <label for="fecha_inicio">Fecha de inicio</label>
                    <input type="date" class="form-control" name="fecha_inicio" id="fecha_inicio" value="<?= (new DateTimeImmutable('today -7 days'))->format('Y-m-d') ?>">
                  </div>
                </div>
                <div class="col-sm-4 col-xs-12">
                  <div class="form-group">
                    <label for="fecha_fin">Fecha de fin</label>
                    <input type="date" class="form-control" name="fecha_fin" id="fecha_fin" value="<?php echo date("Y-m-d"); ?>">
                  </div>
                </div>
                <div class="col-sm-4 col-xs-12">
                  <div class="form-group">
                    <label for="idproveedor">Proveedor</label>
                    <select name="idproveedor" id="idproveedor" class="form-control selectpicker" data-live-search="true">
                      <option value="">Todos los proveedores</option>
                      <?php while ($proveedor = $proveedores->fetch_object()): ?>
                        <?php $nombre = trim($proveedor->nombre . ' ' . $proveedor->apellidopaterno . ' ' . $proveedor->apellidomaterno); ?>
                        <option value="<?= (int) $proveedor->idpersona ?>"><?= htmlspecialchars($nombre) ?></option>
                      <?php endwhile; ?>
                    </select>
                  </div>
                </div>
              </div>
              <div class="row">
                <div class="col-md-12">
                  <div class="panel-body table-responsive">
                    <table id="tbllistado" class="table table-striped table-bordered table-condensed table-hover">
                      <thead>
                        <th>Fecha</th>
                        <th>Usuario</th>
                        <th>Proveedor</th>
                        <th>Total (<?= htmlspecialchars(PRO_MONEDA) ?>)</th>
                        <th>Estado</th>
                        <th>Sucursal</th>
                        <th class="columna-documento">No.</th>
                        <th class="columna-acciones">Opciones</th>
                      </thead>
                      <tbody></tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
            <!--fin centro-->
          </div>
        </div>
      </div>
      <!-- /.box -->
    </section>
    <!-- /.content -->
  </div>
<?php
} else {
  require 'noacceso.php';
}
require 'footer.php';
?>
<script src="scripts/reportes_operacion.js?v=<?= hash_file('sha256', __DIR__ . '/scripts/reportes_operacion.js') ?>"></script>
<script src="scripts/comprasfecha.js?v=<?= hash_file('sha256', __DIR__ . '/scripts/comprasfecha.js') ?>"></script>
