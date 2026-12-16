<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/operaciones.php';
requireAuth();
require_once __DIR__ . '/../modelos/Venta.php';

$venta = new Venta();
$idventa = filter_var($_POST['idventa'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

try {
    switch ($_GET['op'] ?? '') {
        case 'guardaryeditar':
            requerirPermiso('ventas');
            verificarCsrf();
            if ($idventa) {
                throw new DomainException('Una venta registrada solo puede anularse.');
            }

            echo $venta->insertar(
                filter_var($_POST['idcliente'] ?? 0, FILTER_VALIDATE_INT) ?: 0,
                (int) $_SESSION['idusuario'],
                $_POST['idsucursal'] ?? null,
                $_POST['idproducto'] ?? [],
                $_POST['cantidad'] ?? [],
                $_POST['precio_esperado'] ?? $_POST['precioventa'] ?? null,
                $_POST['descuento'] ?? [],
                $_POST['metodopago'] ?? '',
                $_POST['pagos_detalle'] ?? [],
                $_POST['presentacion'] ?? null,
                $_POST['equivalencia_esperada'] ?? null
            );
            break;

        case 'anular':
            requerirPermiso('ventas');
            verificarCsrf();
            $venta->anular($idventa);
            echo 'Venta anulada correctamente';
            break;

        case 'mostrar':
            requerirAlgunPermiso(['ventas', 'consultav']);
            $registro = $venta->mostrar($idventa);
            if ($registro) {
                $registro['pagos'] = $venta->listarPagosVenta($idventa)->fetch_all(MYSQLI_ASSOC);
            }
            echo json_encode($registro);
            break;

        case 'listarDetalle':
            requerirAlgunPermiso(['ventas', 'consultav']);
            $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $registro = $venta->mostrar($id);
            if (!$registro) {
                throw new DomainException('La venta no existe.');
            }
            $detalle = $venta->listarDetalle($id);

            echo '<thead style="background-color:#A9D0F5"><tr>
                    <th>Opciones</th><th>Producto</th><th>Presentación</th><th>Cantidad</th><th>Unidades por presentación</th>
                    <th>Precio por presentación</th><th>Descuento total</th><th>Subtotal</th>
                  </tr></thead><tbody>';
            while ($fila = $detalle->fetch_object()) {
                echo '<tr><td></td><td>' . htmlspecialchars($fila->nombre) . '</td><td>' .
                    htmlspecialchars(Presentacion::etiqueta($fila->presentacion, (int) $fila->equivalencia)) . '</td><td>' .
                    htmlspecialchars($fila->cantidad) . '</td><td>' . (int) $fila->equivalencia . '</td><td>' . htmlspecialchars($fila->precioventa) .
                    '</td><td>' . htmlspecialchars($fila->descuento) . '</td><td>' .
                    htmlspecialchars($fila->subtotal) . '</td></tr>';
            }
            echo '</tbody><tfoot><tr><th colspan="7">TOTAL REGISTRADO</th><th>' .
                htmlspecialchars(PRO_MONEDA . ' ' . $registro['totalventa']) . '</th></tr></tfoot>';
            break;

        case 'listar':
            requerirPermiso('ventas');
            $data = [];
            $registros = $venta->listar()->fetch_all(MYSQLI_ASSOC);
            $detalles = $venta->detallesParaReporte(array_column($registros, 'idventa'));
            foreach ($registros as $registro) {
                $fila = (object) $registro;
                $id = (int) $fila->idventa;
                $activa = (int) $fila->estado === 1;
                $acciones = '<button class="btn btn-warning btn-xs" onclick="mostrar(' . $id . ')"><i class="fa fa-eye"></i></button> ';
                if ($activa) {
                    $acciones .= '<button class="btn btn-danger btn-xs" onclick="anular(' . $id . ')"><i class="fa fa-close"></i></button> ';
                }
                $acciones .= '<a class="btn btn-info btn-xs" target="_blank" rel="noopener" href="../reportes/rptventas.php?id=' . $id . '"><i class="fa fa-file"></i></a>';

                $data[] = [
                    $acciones, $fila->fecha, htmlspecialchars($fila->cliente), htmlspecialchars($fila->usuario),
                    htmlspecialchars($fila->metodopago ?? ''), $fila->totalventa,
                    $activa ? '<span class="label bg-green">Aceptado</span>' : '<span class="label bg-red">Anulado</span>',
                    htmlspecialchars($fila->sucursal ?? 'Sin registrar'),
                    $id,
                    ['documento' => $id, 'renglones' => $detalles[$id] ?? []],
                ];
            }
            echo json_encode(['sEcho' => 1, 'iTotalRecords' => count($data), 'iTotalDisplayRecords' => count($data), 'aaData' => $data]);
            break;

        case 'selectCliente':
            $incluirInactivos = ($_POST['incluirInactivos'] ?? '') === '1';
            requerirAlgunPermiso($incluirInactivos ? ['consultav'] : ['ventas', 'consultav']);
            require_once __DIR__ . '/../modelos/Persona.php';
            $registros = (new Persona())->listarc(!$incluirInactivos);
            while ($fila = $registros->fetch_object()) {
                $nombre = trim($fila->nombre . ' ' . $fila->apellidopaterno . ' ' . $fila->apellidomaterno);
                echo '<option value="' . (int) $fila->idpersona . '">' . htmlspecialchars($nombre) . '</option>';
            }
            break;

        case 'listarProductos':
            requerirPermiso('ventas');
            require_once __DIR__ . '/../modelos/Producto.php';
            $sucursal = filter_var($_GET['idsucursal'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $registros = (new Producto())->listarActivos($sucursal);
            $data = [];

            while ($fila = $registros->fetch_object()) {
                $imagen = $fila->imagen ? '../files/productos/' . rawurlencode($fila->imagen) : '../public/img/default-50x50.gif';
                $data[] = [
                    botonesPresentacionArticulo($fila, 'precioventa', true),
                    htmlspecialchars($fila->nombre), htmlspecialchars($fila->categoria), htmlspecialchars($fila->codigo),
                    $fila->stock, $fila->precioventa, '<img src="' . $imagen . '" height="50" width="50" alt="">',
                ];
            }
            echo json_encode(['sEcho' => 1, 'iTotalRecords' => count($data), 'iTotalDisplayRecords' => count($data), 'aaData' => $data]);
            break;

        case 'listarMetodosPago':
            requerirPermiso('ventas');
            $metodos = $venta->listarMetodosPago();
            while ($metodo = $metodos->fetch_object()) {
                $tipo = tipoMetodoPago($metodo->nombre) ?? '';
                echo '<option value="' . (int) $metodo->idmetodopago . '" data-tipo="' . htmlspecialchars($tipo, ENT_QUOTES) . '">' .
                    htmlspecialchars($metodo->nombre) . '</option>';
            }
            break;
    }
} catch (Throwable $error) {
    responderErrorOperacion($error);
}
