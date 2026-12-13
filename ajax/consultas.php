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

switch ($op) {
  case 'comprasfecha':
    requerirPermiso('consultac');
    $idproveedor = filter_input(INPUT_GET, 'idproveedor', FILTER_VALIDATE_INT) ?: 0;
    $rspta = $consulta->comprasfecha($fecha_inicio, $fecha_fin, $idproveedor);
    $data = array();

    while ($reg = $rspta->fetch_object()) {
      $data[] = array(
        "0" => $reg->fecha,
        "1" => htmlspecialchars($reg->usuario),
        "2" => htmlspecialchars($reg->proveedor),
        "3" => $reg->total_compra,
        "4" => ($reg->estado == 1) ? '<span class="label bg-green">Aceptado</span>' :
          '<span class="label bg-red">Anulado</span>',
        "5" => htmlspecialchars($reg->sucursal ?? 'Sin registrar')
      );
    }

    $results = array(
      "sEcho" => 1, // Información para DataTables
      "iTotalRecords" => count($data), // Total de registros
      "iTotalDisplayRecords" => count($data), // Total de registros a visualizar
      "aaData" => $data
    );

    echo json_encode($results);
    break;

  case 'ventasfechacliente':
    requerirPermiso('consultav');
    $idcliente = filter_var($_GET['idcliente'] ?? 0, FILTER_VALIDATE_INT) ?: 0;

    $rspta = $consulta->ventasfechacliente($fecha_inicio, $fecha_fin, $idcliente);
    $data = array();

    while ($reg = $rspta->fetch_object()) {
      $urlTicket = '../reportes/rptventas.php?id=' . $reg->idventa;

      $data[] = array(
        "0" => $reg->fecha,
        "1" => htmlspecialchars($reg->usuario),
        "2" => htmlspecialchars($reg->cliente),
        "3" => $reg->totalventa,
        "4" => ($reg->estado == 1) ? '<span class="label bg-green">Aceptado</span>' :
          '<span class="label bg-red">Anulado</span>',
        "5" => htmlspecialchars($reg->metodopago ?? ''),
        "6" => '<a href="' . $urlTicket . '" target="_blank" rel="noopener" class="btn btn-info btn-xs"><i class="fa fa-print"></i> Ver</a>',
        "7" => htmlspecialchars($reg->sucursal ?? 'Sin registrar'),
        "8" => (int) $reg->estado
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
}
