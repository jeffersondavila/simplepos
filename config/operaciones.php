<?php
require_once __DIR__ . '/PreciosActualizados.php';
require_once __DIR__ . '/Presentacion.php';

function responderErrorOperacion(Throwable $error): void
{
    if ($error instanceof PreciosActualizados) {
        http_response_code(409);
        header('Content-Type: application/json; charset=UTF-8');
        $respuesta = ['mensaje' => $error->getMessage(), 'precios' => $error->precios()];
        if ($error->preciosCaja()) {
            $respuesta['precios_caja'] = $error->preciosCaja();
        }
        echo json_encode($respuesta);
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

function presentacionesArticulo(object $articulo, ?string $campoPrecio): array
{
    $equivalencias = [Presentacion::UNIDAD => 1];
    if ((int) $articulo->cajahabilitada && (int) $articulo->unidadesporcaja > 0) {
        $equivalencias[Presentacion::CAJA] = (int) $articulo->unidadesporcaja;
    }
    $presentaciones = [];
    foreach ($equivalencias as $presentacion => $equivalencia) {
        $datos = ['equivalencia' => $equivalencia];
        if ($campoPrecio !== null) {
            $campo = $presentacion === Presentacion::CAJA ? $campoPrecio . 'caja' : $campoPrecio;
            $datos['precio'] = $articulo->$campo;
        }
        $presentaciones[$presentacion] = $datos;
    }
    return $presentaciones;
}

function botonesPresentacionArticulo(object $articulo, ?string $campoPrecio, bool $limitarStock): string
{
    $presentaciones = presentacionesArticulo($articulo, $campoPrecio);
    $botones = [];
    foreach ($presentaciones as $presentacion => $detalle) {
        $datos = [
            'idproducto' => (int) $articulo->idproducto,
            'nombre' => $articulo->nombre,
            'stock' => (int) $articulo->stock,
            'presentacion' => $presentacion,
        ] + $detalle;
        if ($campoPrecio === 'precioventa') {
            $datos['presentaciones'] = $presentaciones;
        }
        $argumento = htmlspecialchars(json_encode($datos, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8');
        $equivalencia = $detalle['equivalencia'];
        $etiqueta = Presentacion::etiqueta($presentacion, $equivalencia);
        $accesible = count($presentaciones) === 1 ? 'Agregar producto' : 'Agregar ' . $etiqueta;
        $deshabilitado = $limitarStock && $articulo->stock < $equivalencia ? ' disabled' : '';
        $botones[] = '<button type="button" class="btn btn-default btn-sm" aria-label="' . $accesible . '"' .
            $deshabilitado . ' onclick="agregarDetalle(' . $argumento . ')">' . $etiqueta . '</button>';
    }
    return implode(' ', $botones);
}
