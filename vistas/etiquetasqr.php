<?php
require_once __DIR__ . '/../config/auth.php';
iniciarSesionSegura();
if (!isset($_SESSION['nombre'])) {
    header('Location: login.html');
    exit;
}

require 'header.php';
if (empty($_SESSION['almacen'])) {
    require 'noacceso.php';
    require 'footer.php';
    return;
}

require_once __DIR__ . '/../modelos/Producto.php';
$registros = (new Producto())->listarActivos();
$articulos = $registros ? array_filter($registros->fetch_all(MYSQLI_ASSOC), fn($articulo) => trim($articulo['codigo']) !== '') : [];
usort($articulos, fn($a, $b) => strnatcasecmp($a['nombre'], $b['nombre']) ?: strnatcasecmp($a['sucursal'], $b['sucursal']));
?>

<div class="content-wrapper">
  <section class="content-header">
    <h1>Etiquetas QR</h1>
  </section>
  <section class="content">
    <div class="box box-primary">
      <div class="box-body">
        <?php if (!$articulos): ?>
          <p><?= $registros ? 'Guarda un artículo activo con código para imprimir sus etiquetas.' : 'No se pudo cargar el catálogo de artículos.' ?></p>
        <?php else: ?>
          <form id="agregarEtiquetaQr" class="row">
            <div class="form-group col-sm-7">
              <label for="articuloEtiquetaQr">Artículo</label>
              <select class="form-control selectpicker" id="articuloEtiquetaQr" data-live-search="true" data-live-search-normalize="true" data-size="7" required>
                <option value="">Buscar por nombre o código</option>
                <?php foreach ($articulos as $articulo): ?>
                  <option value="<?= (int) $articulo['idproducto'] ?>"
                    data-nombre="<?= htmlspecialchars($articulo['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                    data-codigo="<?= htmlspecialchars($articulo['codigo'], ENT_QUOTES, 'UTF-8') ?>"
                    data-sucursal="<?= htmlspecialchars($articulo['sucursal'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($articulo['nombre'] . ' · ' . $articulo['codigo'] . ' · ' . $articulo['sucursal'], ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group col-sm-5">
              <label for="cantidadEtiquetaQr">Cantidad de etiquetas</label>
              <div class="input-group">
                <input class="form-control" id="cantidadEtiquetaQr" type="number" inputmode="numeric" min="1" step="1" value="1" required>
                <span class="input-group-btn">
                  <button type="submit" class="btn btn-default"><i class="fa fa-plus" aria-hidden="true"></i> Agregar</button>
                </span>
              </div>
            </div>
          </form>
          <div class="table-responsive">
            <table id="loteEtiquetasQr" class="table table-striped" aria-label="Artículos seleccionados">
              <thead>
                <tr>
                  <th scope="col">Artículo</th>
                  <th scope="col">Código</th>
                  <th scope="col">Cantidad</th>
                  <th scope="col">Opciones</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          <p id="resumenEtiquetasQr" class="help-block" role="status"></p>
          <button type="button" id="descargarEtiquetasQr" class="btn btn-primary" disabled>
            <i class="fa fa-file-pdf-o" aria-hidden="true"></i> Descargar PDF
          </button>
        <?php endif; ?>
      </div>
    </div>
  </section>
</div>

<?php require 'footer.php'; ?>
<?php if ($articulos): ?>
  <script src="../public/js/qrcode-generator-2.0.4.js"></script>
  <script src="scripts/etiquetasqr.js"></script>
<?php endif; ?>
