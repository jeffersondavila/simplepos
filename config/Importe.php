<?php

final class Importe
{
    private const MAX_CENTAVOS = 9999999999;

    public static function centavos($valor): int
    {
        if ((!is_string($valor) && !is_int($valor)) ||
            !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', (string) $valor)) {
            throw new DomainException('Ingrese importes entre 0 y 99999999.99 con hasta dos decimales.');
        }

        $partes = explode('.', (string) $valor, 2);
        return (int) $partes[0] * 100 + (int) str_pad($partes[1] ?? '', 2, '0');
    }

    public static function decimal(int $centavos): string
    {
        $magnitud = abs($centavos);
        $signo = $centavos < 0 ? '-' : '';
        return $signo . intdiv($magnitud, 100) . '.' . str_pad((string) ($magnitud % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function sumarLinea(int $total, int $cantidad, int $precio): int
    {
        if ($precio > intdiv(self::MAX_CENTAVOS - $total, $cantidad)) {
            throw new DomainException('El total supera el importe máximo permitido.');
        }
        return $total + $cantidad * $precio;
    }
}
