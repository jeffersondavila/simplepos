<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/operaciones.php';
requerirPermiso('compras');
require_once __DIR__ . '/../modelos/Compra.php';

$compra = new Compra();
$idcompra = filter_var($_POST['idcompra'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

try {
    switch ($_GET['op'] ?? '') {
        case 'guardaryeditar':
            verificarCsrf();
            if ($idcompra) {
                throw new DomainException('Una compra registrada solo puede anularse o reactivarse.');
            }
            $compra->insertar(
                filter_var($_POST['idproveedor'] ?? 0, FILTER_VALIDATE_INT) ?: 0,
                (int) $_SESSION['idusuario'],
                $_POST['idsucursal'] ?? null,
                $_POST['idproducto'] ?? [],
                $_POST['cantidad'] ?? [],
                $_POST['precio_esperado'] ?? $_POST['precio_compra'] ?? null,
                $_POST['presentacion'] ?? null,
                $_POST['equivalencia_esperada'] ?? null
            );
            echo 'Compra registrada correctamente';
            break;

        case 'anular':
            verificarCsrf();
            $compra->anular($idcompra);
            echo 'Compra anulada correctamente';
            break;

        case 'activar':
            verificarCsrf();
            $compra->activar($idcompra);
            echo 'Compra activada correctamente';
            break;

        case 'mostrar':
            echo json_encode($compra->mostrar($idcompra));
            break;

        case 'listarDetalle':
            $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $registro = $compra->mostrar($id);
            if (!$registro) {
                throw new DomainException('La compra no existe.');
            }
            $detalle = $compra->listarDetalle($id);
            echo '<thead style="background-color:#A9D0F5"><tr><th>Opciones</th><th>Producto</th>
                    <th>Presentación</th><th>Cantidad</th><th>Unidades por presentación</th>
                    <th>Costo por presentación</th><th>Subtotal</th></tr></thead><tbody>';
            while ($fila = $detalle->fetch_object()) {
                echo '<tr><td></td><td>' . htmlspecialchars($fila->nombre) . '</td><td>' .
                    htmlspecialchars(Presentacion::etiqueta($fila->presentacion, (int) $fila->equivalencia)) . '</td><td>' . htmlspecialchars($fila->cantidad) .
                    '</td><td>' . (int) $fila->equivalencia . '</td><td>' . htmlspecialchars($fila->preciocompra) .
                    '</td><td>' . htmlspecialchars($fila->subtotal) . '</td></tr>';
            }
            echo '</tbody><tfoot><tr><th colspan="6">TOTAL REGISTRADO</th><th>' .
                htmlspecialchars(PRO_MONEDA . ' ' . $registro['total']) . '</th></tr></tfoot>';
            break;

        case 'listar':
            $data = [];
            $registros = $compra->listar()->fetch_all(MYSQLI_ASSOC);
            $detalles = $compra->detallesParaReporte(array_column($registros, 'idcompra'));

            foreach ($registros as $registro) {
                $fila = (object) $registro;
                $id = (int) $fila->idcompra;
                $activa = $fila->estado === 'Aceptado';
                $data[] = [
                    '<button class="btn btn-warning btn-xs" onclick="mostrar(' . $id . ')"><i class="fa fa-eye"></i></button> ' .
                        ($activa
                            ? '<button class="btn btn-danger btn-xs" onclick="anular(' . $id . ')"><i class="fa fa-close"></i></button>'
                            : '<button class="btn btn-success btn-xs" onclick="activar(' . $id . ')"><i class="fa fa-check"></i></button>'),
                    $fila->fecha, htmlspecialchars($fila->proveedor), htmlspecialchars($fila->usuario), $fila->total,
                    $activa ? '<span class="label bg-green">Aceptado</span>' : '<span class="label bg-red">Anulado</span>',
                    htmlspecialchars($fila->sucursal ?? 'Sin registrar'),
                    $id,
                    ['documento' => $id, 'renglones' => $detalles[$id] ?? []],
                ];
            }
            echo json_encode(['sEcho' => 1, 'iTotalRecords' => count($data), 'iTotalDisplayRecords' => count($data), 'aaData' => $data]);
            break;

        case 'selectProveedor':
            require_once __DIR__ . '/../modelos/Persona.php';
            $registros = (new Persona())->listarp();
            while ($fila = $registros->fetch_object()) {
                echo '<option value="' . (int) $fila->idpersona . '">' .
                    htmlspecialchars(trim($fila->nombre . ' ' . $fila->apellidopaterno)) . '</option>';
            }
            break;

        case 'listarProductos':
            require_once __DIR__ . '/../modelos/Producto.php';
            $sucursal = filter_var($_GET['idsucursal'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $registros = (new Producto())->listarActivos($sucursal);
            $data = [];
            while ($fila = $registros->fetch_object()) {
                $imagen = $fila->imagen ? '../files/productos/' . rawurlencode($fila->imagen) : '../public/img/default-50x50.gif';
                $data[] = [
                    botonesPresentacionArticulo($fila, 'preciocompra', false),
                    htmlspecialchars($fila->nombre), htmlspecialchars($fila->codigo), $fila->stock,
                    '<img src="' . $imagen . '" height="50" width="50" alt="">',
                ];
            }
            echo json_encode(['sEcho' => 1, 'iTotalRecords' => count($data), 'iTotalDisplayRecords' => count($data), 'aaData' => $data]);
            break;

        case 'obtenerPrecioProducto':
            require_once __DIR__ . '/../modelos/Producto.php';
            $id = filter_var($_POST['idproducto'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $producto = (new Producto())->mostrar($id);
            echo json_encode($producto ? ['preciocompra' => $producto['preciocompra']] : null);
            break;
    }
} catch (Throwable $error) {
    responderErrorOperacion($error);
}
