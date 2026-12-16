<?php

final class Presentacion
{
    public const UNIDAD = 'Unidad';
    public const CAJA = 'Caja';

    public static function etiqueta(string $presentacion, int $equivalencia): string
    {
        return $presentacion === self::CAJA ? 'Caja de ' . $equivalencia : 'Unidad';
    }

    public static function cantidad(string $presentacion, int $cantidad, int $equivalencia): string
    {
        if ($presentacion === self::CAJA) {
            return $cantidad . ($cantidad === 1 ? ' caja de ' : ' cajas de ') . $equivalencia;
        }
        return $cantidad . ($cantidad === 1 ? ' unidad' : ' unidades');
    }
}
