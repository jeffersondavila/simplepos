<?php
require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../config/Importe.php';
require_once __DIR__ . '/../config/PreciosActualizados.php';

final class Inventario
{
    private const MAX_UNIDADES = 2147483647;

    public static function leerLineas($productos, $cantidades): array
    {
        if (!is_array($productos) || !$productos || !is_array($cantidades) ||
            array_keys($productos) !== array_keys($cantidades)) {
            throw new DomainException('Agregue al menos un producto con su cantidad.');
        }

        $lineas = [];
        $rango = ['options' => ['min_range' => 1, 'max_range' => self::MAX_UNIDADES]];
        foreach ($productos as $indice => $producto) {
            $id = filter_var($producto, FILTER_VALIDATE_INT, $rango);
            $cantidad = filter_var($cantidades[$indice], FILTER_VALIDATE_INT, $rango);
            if ($id === false || $cantidad === false) {
                throw new DomainException('Los productos deben tener cantidades enteras mayores a cero.');
            }
            $lineas[$indice] = ['idproducto' => $id, 'cantidad' => $cantidad];
        }
        return $lineas;
    }

    public static function cantidadesPorProducto(array $lineas, int $signo = 1): array
    {
        $cantidades = [];
        foreach ($lineas as $linea) {
            $id = (int) $linea['idproducto'];
            $cantidades[$id] = ($cantidades[$id] ?? 0) + $signo * (int) $linea['cantidad'];
        }
        return $cantidades;
    }

    public static function bloquearProductos(array $ids): array
    {
        $marcadores = implode(',', array_fill(0, count($ids), '?'));
        $resultado = ejecutarPreparada("SELECT * FROM producto WHERE idproducto IN ($marcadores) ORDER BY idproducto FOR UPDATE", $ids);
        if ($resultado === false) {
            throw new RuntimeException('No se pudieron consultar los productos.');
        }

        $productos = [];
        while ($producto = $resultado->fetch_assoc()) {
            $productos[(int) $producto['idproducto']] = $producto;
        }
        if (count($productos) !== count($ids)) {
            throw new DomainException('Uno de los productos ya no existe.');
        }
        return $productos;
    }

    public static function sucursalProductos(array $productos, $seleccionada = null): int
    {
        $primero = reset($productos);
        $sucursal = $seleccionada === null || $seleccionada === ''
            ? (int) $primero['idsucursal']
            : filter_var($seleccionada, FILTER_VALIDATE_INT);
        foreach ($productos as $producto) {
            if ((int) $producto['idsucursal'] !== $sucursal) {
                throw new DomainException('Todos los productos deben pertenecer a la misma sucursal de la operación.');
            }
            if (!(int) $producto['estado']) {
                throw new DomainException('La operación contiene un producto inactivo.');
            }
        }
        $activa = ejecutarPreparadaFila('SELECT s.idsucursal FROM sucursal s JOIN empresa e ON e.idempresa = s.idempresa
            WHERE s.idsucursal = ? AND s.estado = 1 AND e.estado = 1', [$sucursal]);
        if (!$activa) {
            throw new DomainException('Seleccione una sucursal activa de una empresa activa.');
        }
        return $sucursal;
    }

    public static function bloquearSucursales(array $ids): void
    {
        $ids = array_unique($ids);
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $id) {
            $activa = ejecutarPreparadaFila('SELECT s.estado, e.estado AS empresa_activa
                FROM sucursal s JOIN empresa e ON e.idempresa = s.idempresa WHERE s.idsucursal = ? FOR UPDATE', [$id]);
            if (!$activa || !(int) $activa['estado'] || !(int) $activa['empresa_activa']) {
                throw new DomainException('Seleccione una sucursal activa de una empresa activa.');
            }
        }
    }

    public static function preciosVigentes(array $productos, array $lineas, string $campo, $esperados): array
    {
        $precios = array_map(static fn(array $producto) => Importe::centavos($producto[$campo]), $productos);
        if ($esperados === null) {
            return $precios;
        }
        if (!is_array($esperados) || array_keys($esperados) !== array_keys($lineas)) {
            throw new DomainException('Vuelva a cargar los artículos para consultar sus precios vigentes.');
        }

        $actualizados = [];
        foreach ($lineas as $indice => $linea) {
            $id = $linea['idproducto'];
            if ($precios[$id] !== Importe::centavos($esperados[$indice])) {
                $actualizados[$id] = Importe::decimal($precios[$id]);
            }
        }
        if ($actualizados) {
            throw new PreciosActualizados($actualizados);
        }
        return $precios;
    }

    public static function saldos(array $productos, array $movimientos): array
    {
        $saldos = [];
        foreach ($productos as $id => $producto) {
            $saldo = (int) $producto['stock'] + $movimientos[$id];
            if ($saldo < 0) {
                throw new DomainException('Stock insuficiente para el producto #' . $id . '. La operación no se aplicó.');
            }
            if ($saldo > self::MAX_UNIDADES) {
                throw new DomainException('El stock del producto #' . $id . ' supera el máximo permitido.');
            }
            $saldos[$id] = $saldo;
        }
        return $saldos;
    }

    public static function mover(array $movimientos): void
    {
        if (!$movimientos) {
            return;
        }
        $productos = self::bloquearProductos(array_keys($movimientos));
        foreach (self::saldos($productos, $movimientos) as $id => $saldo) {
            guardarCambio('UPDATE producto SET stock = ? WHERE idproducto = ?', [$saldo, $id]);
        }
    }

    public static function productoPorCodigo(int $sucursal, string $codigo): ?array
    {
        $resultado = ejecutarPreparada('SELECT * FROM producto WHERE idsucursal = ? AND codigo = ? ORDER BY idproducto FOR UPDATE',
            [$sucursal, $codigo]);
        if ($resultado === false) {
            throw new RuntimeException('No se pudo consultar el código del producto.');
        }
        if ($resultado->num_rows > 1) {
            throw new DomainException('Hay un código de producto duplicado en una de las sucursales. Corrija el catálogo antes de continuar.');
        }
        return $resultado->fetch_assoc();
    }
}
