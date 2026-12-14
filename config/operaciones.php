<?php
require_once __DIR__ . '/PreciosActualizados.php';

function responderErrorOperacion(Throwable $error): void
{
    if ($error instanceof PreciosActualizados) {
        http_response_code(409);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['mensaje' => $error->getMessage(), 'precios' => $error->precios()]);
        return;
    }

    header('Content-Type: text/plain; charset=UTF-8');
    if ($error instanceof DomainException) {
        http_response_code(422);
        echo $error->getMessage();
        return;
    }

    error_log('Operación fallida: ' . $error->getMessage());
    http_response_code(500);
    echo 'No se pudo completar la operación.';
}
