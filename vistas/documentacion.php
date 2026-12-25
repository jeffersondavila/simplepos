<?php
require_once __DIR__ . '/../config/auth.php';
iniciarSesionSegura();
if (!isset($_SESSION['idusuario'])) {
    header('Location: login.html');
    exit;
}

$temas = [
    'inicio' => ['General', 'Inicio', 'escritorio', 'inicio.md'],
    'perfil' => ['General', 'Mi Perfil', null, 'perfil.md'],
    'articulos' => ['Almacén', 'Artículos', 'almacen', 'articulos.md'],
    'etiquetas-qr' => ['Almacén', 'Etiquetas QR', 'almacen', 'etiquetas-qr.md'],
    'categorias' => ['Almacén', 'Categorías', 'almacen', 'categorias.md'],
    'traspasos' => ['Almacén', 'Traspasos', 'almacen', 'traspasos.md'],
    'ingresos' => ['Compras', 'Ingresos', 'compras', 'ingresos.md'],
    'proveedores' => ['Compras', 'Proveedores', 'compras', 'proveedores.md'],
    'ventas' => ['Ventas', 'Ventas', 'ventas', 'ventas.md'],
    'clientes' => ['Ventas', 'Clientes', 'ventas', 'clientes.md'],
    'usuarios' => ['Acceso', 'Usuarios', 'acceso', 'usuarios.md'],
    'permisos' => ['Acceso', 'Permisos', 'acceso', 'permisos.md'],
    'empresa' => ['Configuración', 'Empresa', 'configuracion', 'empresa.md'],
    'sucursales' => ['Configuración', 'Sucursales', 'configuracion', 'sucursales.md'],
    'consulta-compras' => ['Consultas', 'Consulta de compras', 'consultac', 'consulta-compras.md'],
    'consulta-ventas' => ['Consultas', 'Consulta de ventas', 'consultav', 'consulta-ventas.md'],
];

$indice = [];
$archivosPermitidos = [];
foreach ($temas as $clave => [$grupo, $titulo, $permiso, $archivo]) {
    if ($permiso !== null && ($_SESSION[$permiso] ?? 0) != 1) {
        continue;
    }
    $indice[$grupo][$clave] = $titulo;
    $archivosPermitidos[$clave] = $archivo;
}

$tema = $_GET['tema'] ?? array_key_first($archivosPermitidos);
$archivo = is_string($tema) ? ($archivosPermitidos[$tema] ?? null) : null;
$carpeta = __DIR__ . '/../config/documentacion/';
$contenido = null;
if ($archivo === null) {
    http_response_code(403);
} else {
    $contenido = @file_get_contents($carpeta . $archivo);
    if ($contenido === false) {
        error_log('No se pudo leer la guía de documentación: ' . $archivo);
        http_response_code(500);
    } else {
        require_once $carpeta . 'renderizador/Parsedown.php';
        $renderizador = (new Parsedown())->setMarkupEscaped(true)->setSafeMode(true);
    }
}

require __DIR__ . '/header.php';
?>
<div class="content-wrapper">
  <section class="content-header">
    <h1>Documentación</h1>
  </section>
  <section class="content">
    <div class="row">
      <div class="col-sm-4 col-md-3">
        <div class="box box-solid">
          <div class="box-header with-border">
            <h2 class="box-title" id="tituloGuias">Guías</h2>
          </div>
          <nav class="box-body" id="indiceDocumentacion" aria-labelledby="tituloGuias">
            <?php foreach ($indice as $grupo => $guias): ?>
              <h3 class="text-muted small"><?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?></h3>
              <ul class="nav nav-pills nav-stacked">
                <?php foreach ($guias as $clave => $titulo): ?>
                  <?php $seleccionada = $clave === $tema; ?>
                  <li<?= $seleccionada ? ' class="active"' : '' ?>>
                    <a href="documentacion.php?tema=<?= rawurlencode($clave) ?>#guia"<?= $seleccionada ? ' aria-current="page"' : '' ?>>
                      <?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endforeach; ?>
          </nav>
        </div>
      </div>
      <div class="col-sm-8 col-md-9">
        <div class="box box-primary">
          <article class="box-body" id="guia">
            <?php if ($archivo === null): ?>
              <h2>Sin acceso</h2>
              <p>Selecciona una de tus guías disponibles.</p>
            <?php elseif ($contenido === false): ?>
              <h2>Guía no disponible</h2>
              <p>No se pudo cargar esta guía.</p>
            <?php else: ?>
              <?= $renderizador->text($contenido) ?>
            <?php endif; ?>
          </article>
        </div>
      </div>
    </div>
  </section>
</div>
<?php require __DIR__ . '/footer.php'; ?>
