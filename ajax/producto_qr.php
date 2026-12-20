<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/operaciones.php';
requireAuth();

$operacion = $_POST['operacion'] ?? '';
$permisos = ['venta' => 'ventas', 'compra' => 'compras', 'traspaso' => 'almacen'];

try {
    if (!is_string($operacion) || !isset($permisos[$operacion])) {
        throw new DomainException('Seleccione una operación válida para leer el QR.');
    }
    requerirPermiso($permisos[$operacion]);

    $sucursal = filter_var($_POST['idsucursal'] ?? 0, FILTER_VALIDATE_INT);
    if ($sucursal < 1) {
        throw new DomainException('Seleccione la sucursal de la operación.');
    }
    $codigo = $_POST['codigo'] ?? '';
    if (!is_string($codigo) || trim($codigo) === '' || !mb_check_encoding($codigo, 'UTF-8') || mb_strlen($codigo, 'UTF-8') > 50) {
        throw new DomainException('El QR no contiene un código de artículo válido.');
    }

    require_once __DIR__ . '/../modelos/Producto.php';
    $producto = (new Producto())->buscarPorQr($sucursal, $codigo);
    $datos = [
        'idproducto' => (int) $producto['idproducto'],
        'nombre' => $producto['nombre'],
        'stock' => (int) $producto['stock'],
    ];
    if ($operacion === 'venta') {
        $datos['precio'] = $producto['precioventa'];
        $datos['presentaciones'] = presentacionesArticulo((object) $producto, 'precioventa');
    } elseif ($operacion === 'compra') {
        $datos['precio'] = $producto['preciocompra'];
        $datos['presentaciones'] = presentacionesArticulo((object) $producto, 'preciocompra');
    }

    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($datos, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    responderErrorOperacion($error);
}
