<?php
require_once __DIR__ . '/comprobante.php';
$comprobante = cargarComprobanteVenta();
require_once __DIR__ . '/../fpdf181/fpdf.php';
require_once __DIR__ . '/Letras.php';

class TicketVentaPdf extends FPDF
{
    public function __construct()
    {
        parent::__construct('P', 'mm', [80, 220]);
        $this->SetMargins(5, 6, 5);
        $this->SetAutoPageBreak(true, 12);
        $this->AliasNbPages();
    }

    public function Footer()
    {
        $this->SetY(-9);
        $this->SetFont('Arial', '', 7);
        $this->Cell(0, 4, $this->codificar('Página ' . $this->PageNo() . '/{nb}'), 0, 0, 'C');
    }

    public function texto(string $texto, string $alineacion = 'L'): void
    {
        $this->MultiCell(0, 4, $this->codificar($texto), 0, $alineacion);
    }

    public function separar(): void
    {
        $this->Ln(2);
        $this->SetDrawColor(170);
        $this->Line(5, $this->GetY(), 75, $this->GetY());
        $this->Ln(2);
    }

    public function importe(string $etiqueta, $importe): void
    {
        $texto = $this->codificar($etiqueta);
        if ($this->GetStringWidth($texto) > 36) {
            $this->texto($etiqueta);
            $texto = '';
        }
        $this->Cell(38, 4, $texto);
        $this->Cell(32, 4, $this->codificar(importeComprobante($importe)), 0, 1, 'R');
    }

    private function codificar(string $texto): string
    {
        return mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
    }
}

$venta = $comprobante['venta'];
$anulada = (int) $venta['estado'] === 0;
$pdf = new TicketVentaPdf();
$pdf->SetTitle('Recibo de venta #' . $venta['idventa'], true);
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 11);
$pdf->texto('RECIBO #' . $venta['idventa'], 'C');
$pdf->texto($venta['empresa'] ?? PRO_NOMBRE, 'C');
$pdf->SetFont('Arial', '', 8);
$pdf->texto($venta['sucursal'] ?? 'Sucursal sin registrar', 'C');
foreach (['NIT' => 'nit', 'Dirección' => 'direccion', 'Tel.' => 'telefono'] as $etiqueta => $campo) {
    if ($venta[$campo]) {
        $pdf->texto($etiqueta . ' ' . $venta[$campo], 'C');
    }
}
if ($anulada) {
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->texto('VENTA ANULADA', 'C');
    $pdf->SetFont('Arial', '', 8);
}

$pdf->separar();
$pdf->texto($comprobante['fecha']);
$pdf->texto('Cliente ' . $venta['cliente']);
$pdf->texto('Vendedor ' . $venta['usuario']);
$pdf->separar();

$pdf->SetFont('Arial', 'B', 8);
$pdf->texto('PRODUCTOS');
$pdf->SetFont('Arial', '', 8);
foreach ($comprobante['detalles'] as $detalle) {
    if ($pdf->GetY() > 193) {
        $pdf->AddPage();
        $pdf->texto('Recibo #' . $venta['idventa'] . ' - continuación');
    }
    $pdf->texto($detalle['nombre']);
    $pdf->importe(cantidadComprobante($detalle) . ' x ' . importeComprobante($detalle['precioventa']), $detalle['subtotal']);
}
$pdf->separar();

$pdf->importe('Subtotal bruto', $comprobante['bruto']);
if ($comprobante['descuento'] != 0) {
    $pdf->importe('Descuentos', -$comprobante['descuento']);
}
if ($comprobante['ajuste'] != 0) {
    $pdf->importe('Ajuste histórico', $comprobante['ajuste']);
}
$pdf->SetFont('Arial', 'B', 9);
$pdf->importe('TOTAL REGISTRADO', $venta['totalventa']);
$pdf->SetFont('Arial', '', 8);

$letras = new EnLetras();
$esQuetzal = in_array(PRO_MONEDA, ['Q', 'GTQ'], true);
$pdf->texto($letras->ValorEnLetras(
    $venta['totalventa'],
    $esQuetzal ? 'quetzal' : PRO_MONEDA,
    $esQuetzal ? 'quetzales' : PRO_MONEDA,
    'centavo',
    'centavos'
), 'C');
$pdf->separar();

if (!$comprobante['pagos']) {
    $pdf->texto('Sin desglose de pagos registrado.');
    $metodoRegistrado = $venta['metodopago_historico'] ?: $venta['metodopago'];
    if ($metodoRegistrado) {
        $pdf->texto('Método registrado ' . $metodoRegistrado);
    }
} else {
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->texto($anulada ? 'PAGOS ANULADOS' : 'PAGOS APLICADOS');
    $pdf->SetFont('Arial', '', 8);
    if (!$venta['idsucursal'] && $venta['metodopago_historico']) {
        $pdf->texto('Método declarado en la venta ' . $venta['metodopago_historico']);
    }
    foreach ($comprobante['pagos'] as $pago) {
        $pdf->importe($pago['metodo_nombre'], $pago['monto']);
        if ($pago['efectivo_recibido'] !== null) {
            $pdf->importe('Efectivo recibido', $pago['efectivo_recibido']);
            $pdf->importe('Cambio', $pago['efectivo_cambio'] ?? 0);
        }
    }
    if (!$anulada) {
        $pdf->importe('Total pagado', $comprobante['pagado']);
        if ($comprobante['diferencia'] != 0) {
            $pdf->importe('Diferencia de cobro', $comprobante['diferencia']);
        }
    }
}
$pdf->Ln(3);
$pdf->SetFont('Arial', 'B', 7);
$pdf->texto('RECIBO SIN VALOR FISCAL', 'C');

$enMovil = preg_match('/Android|iPhone|iPad|Mobile/i', $_SERVER['HTTP_USER_AGENT'] ?? '');
$pdf->Output($enMovil ? 'D' : 'I', 'Ticket-' . $venta['idventa'] . '.pdf');
