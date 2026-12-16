<?php
require_once __DIR__ . '/../config/auth.php';
requerirPermiso('almacen');
require_once __DIR__ . '/../config/operaciones.php';
require_once __DIR__ . '/../modelos/Producto.php';
require_once __DIR__ . '/PDF_MC_Table.php';

class InventarioPdf extends PDF_MC_Table
{
    public function Header()
    {
        $columnas = ['Producto' => 33, 'Categoría' => 21, 'Código' => 23, 'Sucursal' => 39, 'Stock (unidades)' => 27,
            'Precio compra' => 24, 'Precio venta' => 23];

        $this->SetFont('Arial', 'B', 12);
        $this->Cell(0, 8, 'INVENTARIO DE PRODUCTOS - PRECIOS VIGENTES', 0, 1, 'C');
        $this->Ln(2);
        $this->SetFont('Arial', 'B', 9);
        $this->SetFillColor(232, 232, 232);
        foreach ($columnas as $nombre => $ancho) {
            $this->Cell($ancho, 6, mb_convert_encoding($nombre, 'Windows-1252', 'UTF-8'), 1, 0, 'C', true);
        }
        $this->Ln();
        $this->SetWidths(array_values($columnas));
        $this->SetAligns(['L', 'L', 'L', 'L', 'R', 'R', 'R']);
        $this->SetFont('Arial', '', 9);
    }

    public function Footer()
    {
        $this->SetY(-12);
        $this->SetFont('Arial', '', 8);
        $this->Cell(95, 5, date('d/m/Y'));
        $this->Cell(95, 5, mb_convert_encoding('Página ' . $this->PageNo() . '/{nb}', 'Windows-1252', 'UTF-8'), 0, 0, 'R');
    }
}

try {
    $registros = (new Producto())->listar($_GET['idsucursal'] ?? null);
    if (!$registros) {
        throw new RuntimeException('No se pudo consultar el inventario.');
    }
} catch (Throwable $error) {
    responderErrorOperacion($error);
    exit;
}

$pdf = new InventarioPdf();
$pdf->SetTitle('Inventario de productos', true);
$pdf->AliasNbPages();
$pdf->AddPage();

while ($reg = $registros->fetch_object()) {
    $valores = [
        $reg->nombre, $reg->categoria, $reg->codigo, $reg->ubicacion, (string) $reg->stock,
        PRO_MONEDA . ' ' . number_format($reg->preciocompra, 2),
        PRO_MONEDA . ' ' . number_format($reg->precioventa, 2),
    ];
    $pdf->Row(array_map(static function ($valor) {
        return mb_convert_encoding($valor, 'Windows-1252', 'UTF-8');
    }, $valores));
}
$pdf->Output('I', 'Inventario.pdf');
