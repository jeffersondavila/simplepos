<?php
require_once "../config/auth.php";
requireAuth();
require_once "../modelos/Consultas.php";

$consulta = new Consultas();

// Determinar qué operación se está solicitando
$op = isset($_GET["op"]) ? $_GET["op"] : "";
$opcionesFecha = ['options' => ['regexp' => '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/']];
$fecha_inicio = filter_input(INPUT_GET, 'fecha_inicio', FILTER_VALIDATE_REGEXP, $opcionesFecha) ?: null;
$fecha_fin = filter_input(INPUT_GET, 'fecha_fin', FILTER_VALIDATE_REGEXP, $opcionesFecha) ?: null;
$filtrosFecha = ['fecha_inicio' => $fecha_inicio ?? '', 'fecha_fin' => $fecha_fin ?? ''];
$botonDetalle = '<button type="button" class="btn btn-default btn-xs ver-renglones" aria-expanded="false">Detalle</button>';

switch ($op) {
  case 'comprasfecha':
    requerirPermiso('consultac');
    require_once __DIR__ . '/../modelos/Compra.php';
    $idproveedor = filter_input(INPUT_GET, 'idproveedor', FILTER_VALIDATE_INT) ?: 0;
    $registros = $consulta->comprasfecha($fecha_inicio, $fecha_fin, $idproveedor)->fetch_all(MYSQLI_ASSOC);
    $detalles = (new Compra())->detallesParaReporte(array_column($registros, 'idcompra'));
    $data = array();

    foreach ($registros as $registro) {
      $reg = (object) $registro;
      $id = (int) $reg->idcompra;
      $data[] = array(
        "0" => $reg->fecha,
        "1" => htmlspecialchars($reg->usuario),
        "2" => htmlspecialchars($reg->proveedor),
        "3" => $reg->total_compra,
        "4" => ($reg->estado == 1) ? '<span class="label bg-green">Aceptado</span>' :
          '<span class="label bg-red">Anulado</span>',
        "5" => htmlspecialchars($reg->sucursal ?? 'Sin registrar'),
        "6" => $id,
        "7" => $botonDetalle,
        "8" => ['documento' => $id, 'renglones' => $detalles[$id] ?? []]
      );
    }

    $results = array(
      "sEcho" => 1, // Información para DataTables
      "iTotalRecords" => count($data), // Total de registros
      "iTotalDisplayRecords" => count($data), // Total de registros a visualizar
      "aaData" => $data,
      "filtros" => $filtrosFecha + ['idproveedor' => $idproveedor > 0 ? (string) $idproveedor : '']
    );

    echo json_encode($results);
    break;

  case 'ventasfechacliente':
    requerirPermiso('consultav');
    $idcliente = filter_var($_GET['idcliente'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

    $registros = $consulta->ventasfechacliente($fecha_inicio, $fecha_fin, $idcliente)->fetch_all(MYSQLI_ASSOC);
    $detalles = (new Venta())->detallesParaReporte(array_column($registros, 'idventa'));
    $data = array();

    foreach ($registros as $registro) {
      $reg = (object) $registro;
      $id = (int) $reg->idventa;
      $urlTicket = '../reportes/rptventas.php?id=' . $id;

      $data[] = array(
        "0" => $reg->fecha,
        "1" => htmlspecialchars($reg->usuario),
        "2" => htmlspecialchars($reg->cliente),
        "3" => $reg->totalventa,
        "4" => ($reg->estado == 1) ? '<span class="label bg-green">Aceptado</span>' :
          '<span class="label bg-red">Anulado</span>',
        "5" => htmlspecialchars($reg->metodopago ?? ''),
        "6" => $botonDetalle . ' <a href="' . $urlTicket . '" target="_blank" rel="noopener" class="btn btn-info btn-xs"><i class="fa fa-print"></i> Ver recibo</a>',
        "7" => htmlspecialchars($reg->sucursal ?? 'Sin registrar'),
        "8" => (int) $reg->estado,
        "9" => $id,
        "10" => ['documento' => $id, 'renglones' => $detalles[$id] ?? []]
      );
    }

    $results = array(
      "sEcho" => 1,
      "iTotalRecords" => count($data),
      "iTotalDisplayRecords" => count($data),
      "aaData" => $data,
      "filtros" => $filtrosFecha + ['idcliente' => $idcliente > 0 ? (string) $idcliente : '']
    );

    echo json_encode($results);
    break;
}
