<?php
require_once __DIR__ . '/comprobante.php';
$comprobante = cargarComprobanteVenta();
$venta = $comprobante['venta'];
$anulada = (int) $venta['estado'] === 0;

function textoTicketHtml($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es-GT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recibo de venta #<?= (int) $venta['idventa'] ?></title>
    <style>
        @page { size: auto; margin: 4mm; }
        body { width: min(72mm, 95%); margin: 10px auto; font: 13px Arial, sans-serif; color: #151515; }
        header, footer { text-align: center; }
        h1 { margin: 0 0 8px; font-size: 16px; }
        h2 { margin: 10px 0 4px; font-size: 13px; }
        p { margin: 4px 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4px 0; text-align: left; vertical-align: top; }
        td:last-child, th:last-child { text-align: right; white-space: nowrap; }
        thead, tfoot { border-block: 1px solid #888; }
        small { color: #444; }
        footer { margin-top: 12px; }
        @media print { button { display: none; } }
    </style>
</head>
<body>
<header>
    <h1>Recibo #<?= (int) $venta['idventa'] ?></h1>
    <p><strong><?= textoTicketHtml($venta['empresa'] ?? PRO_NOMBRE) ?></strong></p>
    <p><?= textoTicketHtml($venta['sucursal'] ?? 'Sucursal sin registrar') ?></p>
    <?php foreach (['NIT' => 'nit', 'Dirección' => 'direccion', 'Tel.' => 'telefono'] as $etiqueta => $campo): ?>
        <?php if ($venta[$campo]): ?><p><?= textoTicketHtml($etiqueta . ' ' . $venta[$campo]) ?></p><?php endif; ?>
    <?php endforeach; ?>
    <?php if ($anulada): ?><p><strong>VENTA ANULADA</strong></p><?php endif; ?>
</header>

<p><?= textoTicketHtml($comprobante['fecha']) ?></p>
<p>Cliente <?= textoTicketHtml($venta['cliente']) ?></p>
<p>Vendedor <?= textoTicketHtml($venta['usuario']) ?></p>
<table>
    <thead><tr><th>Producto</th><th>Importe</th></tr></thead>
    <tbody>
        <?php foreach ($comprobante['detalles'] as $detalle): ?>
            <tr>
                <td><?= textoTicketHtml($detalle['nombre']) ?><br>
                    <small><?= textoTicketHtml(cantidadComprobante($detalle) . ' x ' . importeComprobante($detalle['precioventa'])) ?></small></td>
                <td><?= textoTicketHtml(importeComprobante($detalle['subtotal'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <tr><td>Subtotal bruto</td><td><?= textoTicketHtml(importeComprobante($comprobante['bruto'])) ?></td></tr>
        <?php if ($comprobante['descuento'] != 0): ?>
            <tr><td>Descuentos</td><td><?= textoTicketHtml(importeComprobante(-$comprobante['descuento'])) ?></td></tr>
        <?php endif; ?>
        <?php if ($comprobante['ajuste'] != 0): ?>
            <tr><td>Ajuste histórico</td><td><?= textoTicketHtml(importeComprobante($comprobante['ajuste'])) ?></td></tr>
        <?php endif; ?>
    </tbody>
    <tfoot>
        <tr><th>Total registrado</th><th><?= textoTicketHtml(importeComprobante($venta['totalventa'])) ?></th></tr>
    </tfoot>
</table>

<?php if ($comprobante['pagos']): ?>
    <h2><?= $anulada ? 'Pagos anulados' : 'Pagos aplicados' ?></h2>
    <?php if (!$venta['idsucursal'] && $venta['metodopago_historico']): ?>
        <p>Método declarado en la venta <?= textoTicketHtml($venta['metodopago_historico']) ?></p>
    <?php endif; ?>
    <table>
        <?php foreach ($comprobante['pagos'] as $pago): ?>
            <tr>
                <td><?= textoTicketHtml($pago['metodo_nombre']) ?></td>
                <td><?= textoTicketHtml(importeComprobante($pago['monto'])) ?></td>
            </tr>
            <?php if ($pago['efectivo_recibido'] !== null): ?>
                <tr><td>Efectivo recibido</td><td><?= textoTicketHtml(importeComprobante($pago['efectivo_recibido'])) ?></td></tr>
                <tr><td>Cambio</td><td><?= textoTicketHtml(importeComprobante($pago['efectivo_cambio'] ?? 0)) ?></td></tr>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$anulada): ?>
            <tr><th>Total pagado</th><th><?= textoTicketHtml(importeComprobante($comprobante['pagado'])) ?></th></tr>
            <?php if ($comprobante['diferencia'] != 0): ?>
                <tr><td>Diferencia de cobro</td><td><?= textoTicketHtml(importeComprobante($comprobante['diferencia'])) ?></td></tr>
            <?php endif; ?>
        <?php endif; ?>
    </table>
<?php else: ?>
    <p>Sin desglose de pagos registrado.</p>
    <?php $metodoRegistrado = $venta['metodopago_historico'] ?: $venta['metodopago']; ?>
    <?php if ($metodoRegistrado): ?><p>Método registrado <?= textoTicketHtml($metodoRegistrado) ?></p><?php endif; ?>
<?php endif; ?>

<footer>
    <p>RECIBO SIN VALOR FISCAL</p>
    <button type="button" onclick="window.print()">Imprimir</button>
</footer>
</body>
</html>
