<?php
// Activamos almacenamiento en el buffer
ob_start();
require_once "../config/auth.php";
iniciarSesionSegura();
if (!isset($_SESSION['nombre'])) {
    header("Location: login.html");
} else {
    require 'header.php';
    if ($_SESSION['almacen'] == 1) {
        require_once __DIR__ . '/../modelos/Sucursal.php';
        $registrosSucursales = (new Sucursal())->select(false);
        $sucursalesInventario = [];
        while ($sucursal = $registrosSucursales->fetch_assoc()) {
            $sucursalesInventario[(int) $sucursal['idsucursal']] = $sucursal['empresa'] . ' / ' . $sucursal['nombre'];
        }
        $nombresSucursales = array_count_values($sucursalesInventario);
?>
        <div class="content-wrapper">
            <!-- Main content -->
            <section class="content">
                <!-- Default box -->
                <div class="row">
                    <div class="col-md-12">
                        <div class="box box-primary">
                            <div class="box-header with-border">
                                <h1 class="box-title">Lista de Productos</h1>
                                <div class="box-tools pull-right">
                                    <button class="btn btn-primary btn-sm" onclick="mostrarform(true)" id="btnagregar"><i class="fa fa-plus-circle"></i> Agregar</button>
                                    <button type="button" class="btn btn-box-tool" data-widget="collapse">
                                        <i class="fa fa-minus"></i>
                                    </button>
                                </div>
                            </div>
                            <!-- /.box-header -->
                            <div class="box-body">
                                <div class="panel-body" id="listadoregistros">
                                    <div class="row">
                                        <div class="form-group col-sm-6 col-md-5">
                                            <label for="filtroSucursalInventario">Sucursal</label>
                                            <select id="filtroSucursalInventario" class="form-control selectpicker" data-live-search="true" data-width="100%">
                                                <option value="0">Todas las sucursales</option>
                                                <?php foreach ($sucursalesInventario as $id => $nombre): ?>
                                                    <?php $etiqueta = $nombresSucursales[$nombre] > 1 ? $nombre . ' (#' . $id . ')' : $nombre; ?>
                                                    <option value="<?= $id ?>"><?= htmlspecialchars($etiqueta) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <p id="cargandoInventario" class="text-muted hidden" role="status">Cargando productos…</p>
                                    <div id="contenedorTablaInventario" class="table-responsive">
                                        <table id="tbllistado" class="table table-striped table-bordered table-condensed table-hover">
                                            <thead>
                                                <th class="columna-acciones">Opciones</th>
                                                <th>Nombre</th>
                                                <th>Categoría</th>
                                                <th>Código</th>
                                                <th>Stock (unidades)</th>
                                                <th>Sucursal</th>
                                                <th>P. Compra</th>
                                                <th>P. Venta</th>
                                                <th class="columna-imagen">Imagen</th>
                                                <th>Descripción</th>
                                                <th>Estado</th>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="panel-body" id="formularioregistros">
                                    <form action="" name="formulario" id="formulario" method="POST" enctype="multipart/form-data">
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="nombre">Nombre <span class="text-danger">(*)</span></label>
                                            <input class="form-control" type="hidden" name="idproducto" id="idproducto">
                                            <input class="form-control" type="text" name="nombre" id="nombre" maxlength="100" placeholder="Nombre" required>
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="idcategoria">Categoría <span class="text-danger">(*)</span></label>
                                            <select name="idcategoria" id="idcategoria" class="form-control selectpicker" data-live-search="true" required></select>
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="idsucursal">Sucursal <span class="text-danger">(*)</span></label>
                                            <select name="idsucursal" id="idsucursal" class="form-control selectpicker" data-live-search="true" required></select>
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="stock">Stock (unidades) <span class="text-danger">(*)</span></label>
                                            <input class="form-control" type="number" name="stock" id="stock" min="0" max="2147483647" required>
                                            <input type="hidden" name="stock_actual" id="stock_actual">
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="preciocompra">Costo de compra por unidad (<?= htmlspecialchars(PRO_MONEDA) ?>) <span class="text-danger">(*)</span></label>
                                            <input class="form-control" type="number" min="0" max="99999999.99" step="0.01" name="preciocompra" id="preciocompra" required>
                                            <input type="hidden" name="preciocompra_actual" id="preciocompra_actual">
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="precioventa">Precio de venta por unidad (<?= htmlspecialchars(PRO_MONEDA) ?>) <span class="text-danger">(*)</span></label>
                                            <input class="form-control" type="number" min="0" max="99999999.99" step="0.01" name="precioventa" id="precioventa" required>
                                            <input type="hidden" name="precioventa_actual" id="precioventa_actual">
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="cajahabilitada">Presentación Caja</label>
                                            <select class="form-control" name="cajahabilitada" id="cajahabilitada">
                                                <option value="0">Deshabilitada</option>
                                                <option value="1">Habilitada</option>
                                            </select>
                                            <input type="hidden" name="versioncaja" id="versioncaja">
                                        </div>
                                        <div class="col-xs-12 hidden" id="camposCaja">
                                            <div class="row">
                                                <div class="form-group col-sm-4">
                                                    <label for="unidadesporcaja">Unidades por caja</label>
                                                    <input class="form-control" type="number" name="unidadesporcaja" id="unidadesporcaja" min="1" max="2147483647" step="1" disabled>
                                                </div>
                                                <div class="form-group col-sm-4">
                                                    <label for="preciocompracaja">Costo de compra por caja (<?= htmlspecialchars(PRO_MONEDA) ?>)</label>
                                                    <input class="form-control" type="number" name="preciocompracaja" id="preciocompracaja" min="0" max="99999999.99" step="0.01" disabled>
                                                </div>
                                                <div class="form-group col-sm-4">
                                                    <label for="precioventacaja">Precio de venta por caja (<?= htmlspecialchars(PRO_MONEDA) ?>)</label>
                                                    <input class="form-control" type="number" name="precioventacaja" id="precioventacaja" min="0" max="99999999.99" step="0.01" disabled>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="descripcion">Descripción</label>
                                            <input class="form-control" type="text" name="descripcion" id="descripcion" maxlength="256" placeholder="Descripción">
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="imagen">Imagen</label>
                                            <input class="form-control" type="file" name="imagen" id="imagen">
                                            <input type="hidden" name="imagenactual" id="imagenactual">
                                            <img class="hidden" alt="" width="150" height="120" id="imagenmuestra">
                                        </div>
                                        <div class="form-group col-lg-6 col-md-6 col-xs-12">
                                            <label for="codigo">Código del artículo</label>
                                            <input class="form-control" type="text" id="codigo" placeholder="Se genera al guardar" readonly>
                                        </div>

                                        <div class="form-group col-lg-6 col-md-6 col-xs-12 hidden" id="seccionQrArticulo">
                                            <strong>Código QR</strong>
                                        </div>

                                        <div class="form-group col-lg-12 col-md-12 col-sm-12 col-xs-12">
                                            <hr>
                                            <div id="estadoGuardadoArticulo" class="text-success" role="status"></div>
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
    <?php
    } else {
        require 'noacceso.php';
    }
    require 'footer.php';
    if ($_SESSION['almacen'] == 1) {
?>
        <script src="../public/js/qrcode-generator-2.0.4.js"></script>
        <script src="scripts/producto.js?v=<?= hash_file('sha256', __DIR__ . '/scripts/producto.js') ?>"></script>
<?php
    }
}
ob_end_flush();
?>
