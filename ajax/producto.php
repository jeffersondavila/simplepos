<?php
require_once "../config/auth.php";
require_once "../config/operaciones.php";
requerirPermiso('almacen');
require_once "../modelos/Producto.php";

$producto = new Producto();

$idproducto = filter_var($_POST['idproducto'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

switch ($_GET["op"]) {
    case 'guardaryeditar':
        verificarCsrf();
        $archivoNuevo = null;
        try {
            $imagen = basename($_POST['imagenactual'] ?? '');
            $archivoTemporal = $_FILES['imagen']['tmp_name'] ?? '';
            if (is_uploaded_file($archivoTemporal)) {
                $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
                $info = getimagesize($archivoTemporal);
                if (!$info || !isset($tipos[$info['mime']])) {
                    throw new DomainException('Seleccione una imagen JPEG o PNG.');
                }
                $imagen = bin2hex(random_bytes(12)) . '.' . $tipos[$info['mime']];
                $archivoNuevo = __DIR__ . '/../files/productos/' . $imagen;
                if (!move_uploaded_file($archivoTemporal, $archivoNuevo)) {
                    throw new RuntimeException('No se pudo guardar la imagen del producto');
                }
            }
            $datos = [
                (int) ($_POST['idcategoria'] ?? 0), trim($_POST['nombre'] ?? ''),
                $_POST['stock'] ?? '', trim($_POST['descripcion'] ?? ''), $imagen,
                $_POST['preciocompra'] ?? '', $_POST['precioventa'] ?? '', (int) ($_POST['idsucursal'] ?? 0),
                (int) $_SESSION['idusuario'],
            ];
            $caja = isset($_POST['cajahabilitada']) ? [
                'cajahabilitada' => $_POST['cajahabilitada'],
                'unidadesporcaja' => $_POST['unidadesporcaja'] ?? '',
                'preciocompracaja' => $_POST['preciocompracaja'] ?? '',
                'precioventacaja' => $_POST['precioventacaja'] ?? '',
            ] : null;
            if ($idproducto) {
                $stockEsperado = filter_var($_POST['stock_actual'] ?? '', FILTER_VALIDATE_INT);
                $datos[] = $stockEsperado === false ? null : $stockEsperado;
                $datos[] = ['compra' => $_POST['preciocompra_actual'] ?? null, 'venta' => $_POST['precioventa_actual'] ?? null];
                $datos[] = $caja;
                $datos[] = filter_input(INPUT_POST, 'versioncaja') ?: null;
                $ficha = $producto->editar($idproducto, ...$datos);
                $mensaje = 'Datos actualizados correctamente';
            } else {
                $datos[] = $caja;
                $ficha = $producto->insertar(...$datos);
                $mensaje = 'Datos registrados correctamente';
            }
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['mensaje' => $mensaje] + $ficha);
        } catch (Throwable $error) {
            if ($archivoNuevo && is_file($archivoNuevo)) {
                unlink($archivoNuevo);
            }
            responderErrorOperacion($error);
        }
        break;

    case 'desactivar':
        requerirPermiso('almacen');
        verificarCsrf();
        $rspta = $producto->desactivar((int) $idproducto);
        echo $rspta ? "Producto desactivado correctamente" : "No se pudo desactivar el producto";
        break;

    case 'activar':
        requerirPermiso('almacen');
        verificarCsrf();
        $rspta = $producto->activar((int) $idproducto);
        echo $rspta ? "Producto activado correctamente" : "No se pudo activar el producto";
        break;

    case 'mostrar':
        requerirPermiso('almacen');
        $rspta = $producto->mostrar((int) $idproducto);
        echo json_encode($rspta);
        break;

    case 'listarAjustes':
        echo json_encode($producto->listarAjustes($idproducto)->fetch_all(MYSQLI_ASSOC));
        break;

    case 'listarCambiosDePrecio':
        try {
            $historial = $producto->listarCambiosDePrecio($idproducto);
            if (!$historial) {
                throw new RuntimeException('No se pudo consultar el historial de precios.');
            }
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode($historial->fetch_all(MYSQLI_ASSOC));
        } catch (Throwable $error) {
            responderErrorOperacion($error);
        }
        break;

    case 'listar':
        requerirPermiso('almacen');
        try {
            $rspta = $producto->listar($_GET['idsucursal'] ?? null);
            if (!$rspta) {
                throw new RuntimeException('No se pudo consultar el inventario.');
            }
        } catch (Throwable $error) {
            responderErrorOperacion($error);
            break;
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        $data = array();

        while ($reg = $rspta->fetch_object()) {
            $data[] = array(
                "0" => (($reg->estado) ?
                    '<button class="btn btn-warning btn-xs" onclick="mostrar('.$reg->idproducto.')"><i class="fa fa-pencil"></i></button> ' .
                    '<button class="btn btn-danger btn-xs" onclick="desactivar('.$reg->idproducto.')"><i class="fa fa-close"></i></button>' : 
                    '<button class="btn btn-warning btn-xs" onclick="mostrar('.$reg->idproducto.')"><i class="fa fa-pencil"></i></button> ' .
                    '<button class="btn btn-primary btn-xs" onclick="activar('.$reg->idproducto.')"><i class="fa fa-check"></i></button>') .
                    ' <button class="btn btn-default btn-xs" title="Ajustes de stock" aria-label="Ajustes de stock" onclick="mostrarAjustes(' . (int) $reg->idproducto . ')"><i class="fa fa-history"></i></button>' .
                    ' <button type="button" class="btn btn-default btn-xs" title="Historial de precios" aria-label="Historial de precios" onclick="mostrarCambiosDePrecio(' . (int) $reg->idproducto . ')"><i class="fa fa-tags" aria-hidden="true"></i></button>',
                "1" => htmlspecialchars($reg->nombre),
                "2" => htmlspecialchars($reg->categoria),
                "3" => htmlspecialchars($reg->codigo),
                "4" => $reg->stock,
                "5" => htmlspecialchars($reg->ubicacion),
                "6" => htmlspecialchars(PRO_MONEDA . ' ' . $reg->preciocompra),
                "7" => htmlspecialchars(PRO_MONEDA . ' ' . $reg->precioventa),
                "8" => "<img src='".(!empty($reg->imagen) ? '../files/productos/'.htmlspecialchars($reg->imagen) : '../public/img/default-50x50.gif')."' height='50px' width='50px'>",
                "9" => htmlspecialchars($reg->descripcion ?? ''),
                "10" => ($reg->estado) ? '<span class="label bg-green">Activado</span>' : '<span class="label bg-red">Desactivado</span>'
            );
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );
        echo json_encode($results);
        break;

    case 'selectCategoria':
        require_once "../modelos/Categoria.php";
        $categoria = new Categoria();
        $rspta = $categoria->select();
        while ($reg = $rspta->fetch_object()) {
            echo '<option value="' . $reg->idcategoria . '">' . htmlspecialchars($reg->nombre) . '</option>';
        }
        break;

    
        case 'selectSucursal':
            require_once "../modelos/Sucursal.php";
            $sucursal = new Sucursal();
            $rspta = $sucursal->select();
            while ($reg = $rspta->fetch_object()) {
                echo '<option value="' . $reg->idsucursal . '">' . htmlspecialchars($reg->nombre) . '</option>';
            }
            break;


}
?>
