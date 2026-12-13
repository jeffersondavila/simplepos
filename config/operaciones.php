<?php

function responderErrorOperacion(Throwable $error): void
{
    header('Content-Type: text/plain; charset=UTF-8');
    if ($error instanceof DomainException) {
        http_response_code(422);
        echo $error->getMessage();
        return;
    }

    error_log('SimplePOS: operación fallida: ' . $error->getMessage());
    http_response_code(500);
    echo 'No se pudo completar la operación.';
}
