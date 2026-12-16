<?php
require_once __DIR__ . '/../config/auth.php';
requerirAlgunPermiso(['ventas', 'consultav']);
require_once __DIR__ . '/../modelos/Venta.php';

function cargarComprobanteVenta(): array
{
    $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    $comprobante = ejecutarTransaccion(function () use ($id) {
        // La cabecera comparte el bloqueo con una posible anulación mientras se leen los pagos.
        $existe = ejecutarPreparadaFila('SELECT idventa FROM venta WHERE idventa = ? LOCK IN SHARE MODE', [$id]);
        if (!$existe) {
            return null;
        }
        $modelo = new Venta();
        $venta = $modelo->mostrar($id);

        $detalles = $modelo->listarDetalle($id)->fetch_all(MYSQLI_ASSOC);
        $pagos = $modelo->listarPagosVenta($id)->fetch_all(MYSQLI_ASSOC);
        $bruto = array_sum(array_column($detalles, 'importe_bruto'));
        $descuento = array_sum(array_column($detalles, 'descuento'));
        $pagado = 0;
        foreach ($pagos as $pago) {
            if ($pago['estado'] === 'APLICADO') {
                $pagado += $pago['monto'];
            }
        }

        $fecha = $venta['fechacreacion'] ? strtotime($venta['fechacreacion']) : false;
        return [
            'venta' => $venta,
            'fecha' => $fecha !== false ? date('d/m/Y H:i', $fecha) : 'Fecha sin registrar',
            'detalles' => $detalles,
            'pagos' => $pagos,
            'bruto' => $bruto,
            'descuento' => $descuento,
            'ajuste' => round($venta['totalventa'] - ($bruto - $descuento), 2),
            'pagado' => round($pagado, 2),
            'diferencia' => round($venta['totalventa'] - $pagado, 2),
        ];
    });
    if (!$comprobante) {
        http_response_code(404);
        exit('Venta no encontrada');
    }
    return $comprobante;
}

function importeComprobante($valor): string
{
    return PRO_MONEDA . ' ' . number_format((float) $valor, 2, '.', ',');
}

function cantidadComprobante(array $detalle): string
{
    return Presentacion::cantidad($detalle['presentacion'], (int) $detalle['cantidad'], (int) $detalle['equivalencia']);
}
