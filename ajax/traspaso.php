<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/operaciones.php';
requerirPermiso('almacen');
require_once __DIR__ . '/../modelos/Traspaso.php';

$traspaso = new Traspaso();
$idtraspaso = filter_var($_POST['idtraspaso'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

try {
    switch ($_GET['op'] ?? '') {
        case 'guardaryeditar':
            verificarCsrf();
            if ($idtraspaso) {
                throw new DomainException('Un traspaso registrado solo puede completarse o cancelarse.');
            }
            $traspaso->insertar(
                (int) $_SESSION['idusuario'],
                trim($_POST['motivo'] ?? ''),
                trim($_POST['observaciones'] ?? ''),
                $_POST['idsucursal_origen'] ?? null,
                $_POST['idsucursal_destino'] ?? null,
                $_POST['idproducto'] ?? [],
                $_POST['cantidad'] ?? [],
                $_POST['presentacion'] ?? null,
                $_POST['equivalencia_esperada'] ?? null
            );
            echo 'Traspaso registrado correctamente';
            break;

        case 'completar':
            verificarCsrf();
            $traspaso->completar($idtraspaso, $_POST['idsucursal_destino'] ?? null);
            echo 'Traspaso completado correctamente';
            break;

        case 'cancelar':
            verificarCsrf();
            $traspaso->cancelar($idtraspaso);
            echo 'Traspaso cancelado correctamente';
            break;

        case 'mostrar':
            echo json_encode($traspaso->mostrar($idtraspaso));
            break;

        case 'listarDetalle':
            $registros = $traspaso->listarDetalle($idtraspaso);
            $data = [];
            while ($fila = $registros->fetch_object()) {
                $data[] = [
                    'iddetalletraspaso' => $fila->iddetalletraspaso,
                    'idproducto' => $fila->idproducto,
                    'idproducto_destino' => $fila->idproducto_destino,
                    'idsucursal' => $fila->idsucursal,
                    'producto' => $fila->producto,
                    'codigo' => $fila->codigo,
                    'stock_actual' => $fila->stock,
                    'presentacion' => $fila->presentacion,
                    'equivalencia' => $fila->equivalencia,
                    'cantidad' => $fila->cantidad,
                    'estado' => $fila->estado,
                ];
            }
            echo json_encode(['sEcho' => 1, 'iTotalRecords' => count($data), 'iTotalDisplayRecords' => count($data), 'aaData' => $data]);
            break;

        case 'listar':
            $registros = $traspaso->listar()->fetch_all(MYSQLI_ASSOC);
            $detalles = $traspaso->detallesParaReporte(array_column($registros, 'idtraspaso'));
            $data = [];
            foreach ($registros as $registro) {
                $fila = (object) $registro;
                $id = (int) $fila->idtraspaso;
                $clase = ['Pendiente' => 'warning', 'Completado' => 'success', 'Cancelado' => 'danger'][$fila->estado] ?? 'default';
                $acciones = '<div class="btn-group"><button class="btn btn-info btn-sm" onclick="mostrar(' .
                    $id . ')"><i class="fa fa-eye"></i></button>';
                if ($fila->estado === 'Pendiente') {
                    $tieneDestino = $fila->idsucursal_destino ? 'true' : 'false';
                    $acciones .= '<button class="btn btn-success btn-sm" onclick="completar(' . $id . ',' . $tieneDestino .
                        ')"><i class="fa fa-check"></i></button>' .
                        '<button class="btn btn-danger btn-sm" onclick="cancelar(' . $id . ')"><i class="fa fa-close"></i></button>';
                }
                $data[] = [
                    'idtraspaso' => $id,
                    'fecha_solicitud' => $fila->fecha_solicitud,
                    'motivo' => htmlspecialchars($fila->motivo ?? ''),
                    'usuario' => htmlspecialchars($fila->usuario),
                    'origen' => htmlspecialchars($fila->origen ?? 'Sin registrar'),
                    'destino' => htmlspecialchars($fila->destino ?? 'Sin registrar'),
                    'estado' => '<span class="label label-' . $clase . '">' . htmlspecialchars($fila->estado) . '</span>',
                    'opciones' => $acciones . '</div>',
                    'detalle_reporte' => ['documento' => $id, 'renglones' => $detalles[$id] ?? []],
                ];
            }
            echo json_encode(['sEcho' => 1, 'iTotalRecords' => count($data), 'iTotalDisplayRecords' => count($data), 'aaData' => $data]);
            break;

        case 'listarProductos':
            require_once __DIR__ . '/../modelos/Producto.php';
            $origen = filter_var($_GET['idsucursal'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $data = [];
            if ($origen > 0) {
                $registros = (new Producto())->listarActivos($origen);
                while ($fila = $registros->fetch_object()) {
                    $imagen = $fila->imagen ? '../files/productos/' . rawurlencode($fila->imagen) : '../public/img/default-50x50.gif';
                    $data[] = [
                        'opciones' => botonesPresentacionArticulo($fila, null, true),
                        'codigo' => htmlspecialchars($fila->codigo),
                        'nombre' => htmlspecialchars($fila->nombre),
                        'stock' => $fila->stock,
                        'imagen' => '<img src="' . $imagen . '" alt="" height="50" width="50" class="img-thumbnail">',
                    ];
                }
            }
            echo json_encode(['sEcho' => 1, 'iTotalRecords' => count($data), 'iTotalDisplayRecords' => count($data), 'aaData' => $data]);
            break;

        case 'dashboard':
            $datos = [];
            $registros = $traspaso->contarTraspasosPorEstado();
            while ($fila = $registros->fetch_object()) {
                $datos[$fila->estado] = $fila->total;
            }
            echo json_encode($datos);
            break;
    }
} catch (Throwable $error) {
    responderErrorOperacion($error);
}
