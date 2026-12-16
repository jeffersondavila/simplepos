<?php
require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../config/Importe.php';
require_once __DIR__ . '/../config/PreciosActualizados.php';
require_once __DIR__ . '/../config/Presentacion.php';

final class Inventario
{
    private const MAX_UNIDADES = 2147483647;

    public static function leerLineas($productos, $cantidades, $presentaciones = null): array
    {
        if (!is_array($productos) || !$productos || !is_array($cantidades) ||
            array_keys($productos) !== array_keys($cantidades)) {
            throw new DomainException('Agregue al menos un producto con su cantidad.');
        }
        if ($presentaciones !== null &&
            (!is_array($presentaciones) || array_keys($productos) !== array_keys($presentaciones))) {
            throw new DomainException('Seleccione la presentación de cada renglón.');
        }

        $lineas = [];
        $rango = ['options' => ['min_range' => 1, 'max_range' => self::MAX_UNIDADES]];
        foreach ($productos as $indice => $producto) {
            $id = filter_var($producto, FILTER_VALIDATE_INT, $rango);
            $cantidad = filter_var($cantidades[$indice], FILTER_VALIDATE_INT, $rango);
            if ($id === false || $cantidad === false) {
                throw new DomainException('Los productos deben tener cantidades enteras mayores a cero.');
            }
            $presentacion = $presentaciones === null ? Presentacion::UNIDAD : $presentaciones[$indice];
            if (!in_array($presentacion, [Presentacion::UNIDAD, Presentacion::CAJA], true)) {
                throw new DomainException('Seleccione Unidad o Caja en cada renglón.');
            }
            $lineas[$indice] = ['idproducto' => $id, 'cantidad' => $cantidad, 'presentacion' => $presentacion];
        }
        return $lineas;
    }

    public static function resolverPresentaciones(array $productos, array $lineas, $esperadas): array
    {
        if ($esperadas !== null && (!is_array($esperadas) || array_keys($lineas) !== array_keys($esperadas))) {
            throw new DomainException('Vuelva a agregar los artículos para consultar sus presentaciones vigentes.');
        }
        foreach ($lineas as $indice => $linea) {
            $producto = $productos[$linea['idproducto']];
            $equivalencia = 1;
            if ($linea['presentacion'] === Presentacion::CAJA) {
                $equivalencia = (int) $producto['unidadesporcaja'];
                if (!(int) $producto['cajahabilitada'] || $equivalencia < 1) {
                    throw new DomainException('La presentación Caja de ' . $producto['nombre'] . ' no está habilitada.');
                }
            }
            if ($esperadas !== null && filter_var($esperadas[$indice], FILTER_VALIDATE_INT) !== $equivalencia) {
                throw new DomainException('Cambió la equivalencia de ' . $producto['nombre'] . '. Quite ese renglón y vuelva a agregarlo.');
            }
            $lineas[$indice]['equivalencia'] = $equivalencia;
        }
        return $lineas;
    }

    public static function cantidadesPorProducto(array $lineas, int $signo = 1): array
    {
        $cantidades = [];
        foreach ($lineas as $linea) {
            $id = (int) $linea['idproducto'];
            $cantidad = (int) $linea['cantidad'];
            $equivalencia = (int) $linea['equivalencia'];
            if ($cantidad < 1 || $equivalencia < 1) {
                throw new DomainException('La operación contiene cantidades o equivalencias inválidas.');
            }
            if ($cantidad > intdiv(self::MAX_UNIDADES, $equivalencia)) {
                throw new DomainException('La cantidad del artículo supera el máximo de unidades permitido.');
            }
            $unidades = ($cantidades[$id] ?? 0) + $signo * $cantidad * $equivalencia;
            if (abs($unidades) > self::MAX_UNIDADES) {
                throw new DomainException('La cantidad del artículo supera el máximo de unidades permitido.');
            }
            $cantidades[$id] = $unidades;
        }
        return $cantidades;
    }

    public static function bloquearProductos(array $ids): array
    {
        $ids = array_values(array_unique($ids));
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

    public static function bloquearSucursalOperacion($seleccionada, int $primerProducto): int
    {
        if ($seleccionada === null || $seleccionada === '') {
            $producto = ejecutarPreparadaFila('SELECT idsucursal FROM producto WHERE idproducto = ?', [$primerProducto]);
            if (!$producto) {
                throw new DomainException('Uno de los productos ya no existe.');
            }
            $seleccionada = $producto['idsucursal'];
        }
        $sucursal = filter_var($seleccionada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($sucursal === false) {
            throw new DomainException('Seleccione una sucursal activa de una empresa activa.');
        }

        // Las claves foráneas también bloquean la sucursal al guardar. Tómela antes que los productos.
        self::bloquearSucursal($sucursal, true, true);
        return $sucursal;
    }

    public static function validarProductosEnSucursal(array $productos, int $sucursal): void
    {
        foreach ($productos as $producto) {
            if ((int) $producto['idsucursal'] !== $sucursal) {
                throw new DomainException('Todos los productos deben pertenecer a la misma sucursal de la operación.');
            }
            if (!(int) $producto['estado']) {
                throw new DomainException('La operación contiene un producto inactivo.');
            }
        }
    }

    public static function bloquearSucursales(array $ids, bool $requerirActivas = true): void
    {
        $ids = array_unique($ids);
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $id) {
            self::bloquearSucursal($id, $requerirActivas);
        }
    }

    private static function bloquearSucursal(int $id, bool $requerirActiva, bool $compartido = false): void
    {
        $bloqueo = $compartido ? 'LOCK IN SHARE MODE' : 'FOR UPDATE';
        $sucursal = ejecutarPreparadaFila('SELECT s.estado, e.estado AS empresa_activa
            FROM sucursal s JOIN empresa e ON e.idempresa = s.idempresa WHERE s.idsucursal = ? ' . $bloqueo, [$id]);
        if (!$sucursal || ($requerirActiva && (!(int) $sucursal['estado'] || !(int) $sucursal['empresa_activa']))) {
            throw new DomainException($requerirActiva
                ? 'Seleccione una sucursal activa de una empresa activa.'
                : 'La sucursal de la operación ya no existe.');
        }
    }

    public static function preciosVigentes(array $productos, array $lineas, string $campo, $esperados): array
    {
        if ($esperados !== null && (!is_array($esperados) || array_keys($esperados) !== array_keys($lineas))) {
            throw new DomainException('Vuelva a cargar los artículos para consultar sus precios vigentes.');
        }

        $precios = [];
        $actualizados = [];
        $actualizadosCaja = [];
        foreach ($lineas as $indice => $linea) {
            $id = $linea['idproducto'];
            $esCaja = $linea['presentacion'] === Presentacion::CAJA;
            $precio = Importe::centavos($productos[$id][$esCaja ? $campo . 'caja' : $campo]);
            $precios[$indice] = $precio;
            if ($esperados !== null && $precio !== Importe::centavos($esperados[$indice])) {
                if ($esCaja) {
                    $actualizadosCaja[$id] = Importe::decimal($precio);
                } else {
                    $actualizados[$id] = Importe::decimal($precio);
                }
            }
        }
        if ($actualizados || $actualizadosCaja) {
            throw new PreciosActualizados($actualizados, $actualizadosCaja);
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

    public static function moverDetalleRegistrado(array $lineas, ?int $sucursal, int $signo): void
    {
        if (!$lineas) {
            throw new DomainException('La operación no tiene renglones de inventario.');
        }
        foreach ($lineas as $linea) {
            if ((int) $linea['cantidad'] <= 0) {
                throw new DomainException('La operación contiene cantidades históricas inválidas.');
            }
        }

        $movimientos = self::cantidadesPorProducto($lineas, $signo);
        if ($sucursal === null) {
            self::mover($movimientos);
            return;
        }

        self::bloquearSucursales([$sucursal], false);
        $productos = self::bloquearProductos(array_keys($movimientos));
        $movimientosEnSucursal = [];
        foreach ($movimientos as $id => $unidades) {
            $producto = $productos[$id];
            $idEnSucursal = (int) $producto['idsucursal'] === $sucursal
                ? $id
                : self::identificarFichaEnSucursal($producto, $sucursal, $unidades);
            $movimientosEnSucursal[$idEnSucursal] = ($movimientosEnSucursal[$idEnSucursal] ?? 0) + $unidades;
        }
        self::mover($movimientosEnSucursal);
    }

    private static function identificarFichaEnSucursal(array $producto, int $sucursal, int $unidades): int
    {
        $codigo = $producto['codigo'];
        if (trim($codigo) === '') {
            throw new DomainException('El artículo necesita un código para identificarlo en la sucursal de la operación.');
        }

        $ficha = self::productoPorCodigo($sucursal, $codigo);
        if ($ficha) {
            return (int) $ficha['idproducto'];
        }
        if ($unidades < 0) {
            throw new DomainException('El artículo ' . $codigo . ' no tiene existencias en la sucursal de la operación.');
        }
        return self::crearFichaEnSucursal($producto, $sucursal);
    }

    public static function crearFichaEnSucursal(array $producto, int $sucursal): int
    {
        return insertarYObtenerId(
            'INSERT INTO producto (idcategoria, idsucursal, codigo, nombre, stock, descripcion, imagen, preciocompra, precioventa,
                estado, cajahabilitada, unidadesporcaja, preciocompracaja, precioventacaja)
             VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$producto['idcategoria'], $sucursal, $producto['codigo'], $producto['nombre'], $producto['descripcion'],
                $producto['imagen'], $producto['preciocompra'], $producto['precioventa'], $producto['estado'],
                $producto['cajahabilitada'], $producto['unidadesporcaja'], $producto['preciocompracaja'], $producto['precioventacaja']]
        );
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
