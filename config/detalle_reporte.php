<?php

function detallesHistoricosParaReporte(string $consulta, string $documento, string $renglon, array $ids, ?string $precio = null): array
{
    $detalles = [];
    foreach (array_chunk($ids, 500) as $lote) {
        $parametros = implode(',', array_fill(0, count($lote), '?'));
        $registros = ejecutarPreparada("$consulta WHERE d.$documento IN ($parametros) ORDER BY d.$renglon", $lote);
        while ($fila = $registros->fetch_assoc()) {
            $detalle = [
                'articulo' => $fila['nombre'] ?? $fila['producto'],
                'codigo' => $fila['codigo'],
                'presentacion' => $fila['presentacion'],
                'cantidad' => (int) $fila['cantidad'],
                'equivalencia' => (int) $fila['equivalencia'],
            ];
            if ($precio !== null) {
                $detalle['precio'] = $fila[$precio];
                $detalle['subtotal'] = $fila['subtotal'];
                if (isset($fila['descuento'])) {
                    $detalle['descuento'] = $fila['descuento'];
                }
            }
            $detalles[$fila[$documento]][] = $detalle;
        }
    }
    return $detalles;
}
