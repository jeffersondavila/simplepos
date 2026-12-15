<?php

const NOMBRES_METODOS_PAGO = [
    'EFECTIVO' => ['Efectivo'],
    'TARJETA_CREDITO' => ['Tarjeta de crédito', 'Tarjeta de credito', 'Tarjeta'],
    'TARJETA_DEBITO' => ['Tarjeta de débito', 'Tarjeta de debito'],
    'TRANSFERENCIA' => ['Transferencia bancaria', 'Transferencia'],
    'QR' => ['QR'],
];

function tipoMetodoPago(string $nombre): ?string
{
    $nombre = mb_strtolower(trim($nombre), 'UTF-8');
    foreach (NOMBRES_METODOS_PAGO as $tipo => $nombres) {
        foreach ($nombres as $alternativa) {
            if ($nombre === mb_strtolower($alternativa, 'UTF-8')) {
                return $tipo;
            }
        }
    }
    return null;
}
