<?php
require_once "../config/auth.php";
require_once "../config/global.php";
iniciarSesionSegura();

// Obtener el nombre del archivo actual
$current_file = basename($_SERVER['SCRIPT_NAME'] ?? '');
$seccionesMenu = [
  'almacen' => ['Almacen', 'fa-laptop', [
    'articulo.php' => 'Articulos',
    'etiquetasqr.php' => 'Etiquetas QR',
    'categoria.php' => 'Categorias',
    'traspaso.php' => 'Traspaso',
  ]],
  'compras' => ['Compras', 'fa-th', [
    'ingreso.php' => 'Ingresos',
    'proveedor.php' => 'Proveedores',
  ]],
  'ventas' => ['Ventas', 'fa-shopping-cart', [
    'venta.php' => 'Ventas',
    'cliente.php' => 'Clientes',
  ]],
  'acceso' => ['Acceso', 'fa-folder', [
    'usuario.php' => 'Usuarios',
    'permiso.php' => 'Permisos',
  ]],
  'configuracion' => ['Configuración', 'fa-cogs', [
    'empresa.php' => 'Datos Empresa',
    'sucursal.php' => 'Sucursales',
  ]],
  'consultac' => ['Consulta Compras', 'fa-bar-chart', [
    'comprasfecha.php' => 'Compras por fechas',
  ]],
  'consultav' => ['Consulta Ventas', 'fa-bar-chart', [
    'ventasfechacliente.php' => 'Consulta Ventas',
  ]],
];
$usuarioImagen = !empty($_SESSION['imagen']) ? '../files/usuarios/' . rawurlencode((string) $_SESSION['imagen']) : '../public/img/avatar.png';
$usuarioNombre = htmlspecialchars((string) ($_SESSION['nombre'] ?? ''), ENT_QUOTES, 'UTF-8');
$usuarioApellidoPaterno = htmlspecialchars((string) ($_SESSION['apellidopaterno'] ?? ''), ENT_QUOTES, 'UTF-8');
$usuarioApellidoMaterno = htmlspecialchars((string) ($_SESSION['apellidomaterno'] ?? ''), ENT_QUOTES, 'UTF-8');
$usuarioCargo = htmlspecialchars((string) ($_SESSION['cargo'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es-GT">

<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>Punto de venta</title>
  <!-- Tell the browser to be responsive to screen width -->
  <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">

  <!-- Bootstrap 3.3.7 -->
  <link rel="stylesheet" href="../public/css/bootstrap.min.css">

  <!-- Font Awesome -->
  <link rel="stylesheet" href="../public/css/font-awesome.min.css">

  <!-- AdminLTE -->
  <link rel="stylesheet" href="../public/css/AdminLTE.min.css">
  <link rel="stylesheet" href="../public/css/_all-skins.min.css">

  <!-- CSS específico para escritorio.php -->
  <?php if ($current_file == 'escritorio.php'): ?>
    <link rel="stylesheet" href="../public/css/escritorio.css">
  <?php endif; ?>

  <!-- DATATABLES -->
  <link rel="stylesheet" href="../public/datatables/jquery.dataTables.min.css">
  <link rel="stylesheet" href="../public/datatables/buttons.dataTables.min.css">
  <link rel="stylesheet" href="../public/datatables/responsive.dataTables.min.css">

  <!-- Bootstrap Select -->
  <link rel="stylesheet" href="../public/css/bootstrap-select.min.css">
</head>

<body class="hold-transition skin-blue sidebar-mini">
  <div class="wrapper">
    <header class="main-header">
      <a href="escritorio.php" class="logo" aria-label="Ir al escritorio">
        <span class="logo-mini">
          <i class="fa fa-home" aria-hidden="true"></i>
        </span>
        <span class="logo-lg">Punto de venta</span>
      </a>
      <!-- Header Navbar: style can be found in header.less -->
      <nav class="navbar navbar-static-top">
        <!-- Sidebar toggle button-->
        <a href="#" class="sidebar-toggle" data-toggle="push-menu" role="button">
          <span class="sr-only">NAVEGACIÓN</span>
        </a>

        <div class="navbar-custom-menu">
          <ul class="nav navbar-nav">
            <li class="dropdown user user-menu">
              <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                <img src="<?php echo $usuarioImagen; ?>" class="user-image" alt="User Image">
                <span class="hidden-xs"><?php echo $usuarioNombre; ?></span>
              </a>
              <ul class="dropdown-menu">
                <!-- User image -->
                <li class="user-header">
                  <img src="<?php echo $usuarioImagen; ?>" class="img-circle" alt="User Image">

                  <p>
                    <?php echo trim($usuarioNombre . ' ' . $usuarioApellidoPaterno . ' ' . $usuarioApellidoMaterno); ?>
                    <small><?php echo $usuarioCargo; ?></small>
                  </p>
                </li>
                <!-- Menu Footer-->
                <li class="user-footer">
                  <div class="pull-left">
                    <a href="perfil.php" class="btn btn-default btn-flat">Perfil</a>
                  </div>
                  <div class="pull-right">
                    <a href="../ajax/usuario.php?op=salir" class="btn btn-default btn-flat">Salir</a>
                  </div>
                </li>
              </ul>
            </li>
          </ul>
        </div>
      </nav>
    </header>
    <!-- Left side column. contains the logo and sidebar -->
    <aside class="main-sidebar">
      <!-- sidebar: style can be found in sidebar.less -->
      <section class="sidebar">
        <!-- Sidebar user panel -->

        <!-- /.search form -->
        <!-- sidebar menu: : style can be found in sidebar.less -->
        <ul class="sidebar-menu" data-widget="tree">
          <br>
          <?php if (($_SESSION['escritorio'] ?? 0) == 1): ?>
            <?php $escritorioActivo = $current_file === 'escritorio.php'; ?>
            <li<?= $escritorioActivo ? ' class="active"' : '' ?>>
              <a href="escritorio.php"<?= $escritorioActivo ? ' aria-current="page"' : '' ?>>
                <i class="fa fa-dashboard" aria-hidden="true"></i> <span>Escritorio</span>
              </a>
            </li>
          <?php endif; ?>
          <?php foreach ($seccionesMenu as $permisoMenu => [$tituloMenu, $iconoMenu, $paginasMenu]): ?>
            <?php
            if (($_SESSION[$permisoMenu] ?? 0) != 1) {
              continue;
            }
            ?>
            <li class="treeview<?= isset($paginasMenu[$current_file]) ? ' active' : '' ?>">
              <a href="#">
                <i class="fa <?= $iconoMenu ?>" aria-hidden="true"></i> <span><?= $tituloMenu ?></span>
                <span class="pull-right-container">
                  <i class="fa fa-angle-left pull-right" aria-hidden="true"></i>
                </span>
              </a>
              <ul class="treeview-menu">
                <?php foreach ($paginasMenu as $rutaMenu => $nombreMenu): ?>
                  <?php $paginaActiva = $rutaMenu === $current_file; ?>
                  <li<?= $paginaActiva ? ' class="active"' : '' ?>>
                    <a href="<?= $rutaMenu ?>"<?= $paginaActiva ? ' aria-current="page"' : '' ?>>
                      <i class="fa fa-circle-o" aria-hidden="true"></i> <?= $nombreMenu ?>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            </li>
          <?php endforeach; ?>
          <?php $documentacionActiva = $current_file === 'documentacion.php'; ?>
          <li<?= $documentacionActiva ? ' class="active"' : '' ?>>
            <a href="documentacion.php"<?= $documentacionActiva ? ' aria-current="page"' : '' ?>>
              <i class="fa fa-book" aria-hidden="true"></i> <span>Documentación</span>
            </a>
          </li>
        </ul>
      </section>
      <!-- /.sidebar -->
    </aside>
