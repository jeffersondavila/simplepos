<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/Importe.php';

class Producto
{
    public function insertar($idcategoria, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario): array
    {
        [$stock, $preciocompra, $precioventa] = $this->validarFicha($stock, $preciocompra, $precioventa);
        return $this->guardarConNumeracion(function () use ($idcategoria, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario) {
            Inventario::bloquearSucursales([$idsucursal]);
            $codigo = $this->generarCodigo();

            $idproducto = insertarYObtenerId(
                'INSERT INTO producto (idcategoria, codigo, nombre, stock, descripcion, imagen, preciocompra, precioventa, idsucursal)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal]
            );
            $this->registrarAjuste($idproducto, $idsucursal, $idusuario, 0, $stock);
            return $this->mostrar($idproducto) ?? throw new RuntimeException('No se pudo consultar la ficha guardada.');
        });
    }

    public function editar($idproducto, $idcategoria, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario, $stockEsperado = null, array $preciosEsperados = []): array
    {
        [$stock, $preciocompra, $precioventa] = $this->validarFicha($stock, $preciocompra, $precioventa);
        return $this->guardarConNumeracion(function () use ($idproducto, $idcategoria, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario, $stockEsperado, $preciosEsperados) {
            Inventario::bloquearSucursales([$idsucursal]);
            $actual = Inventario::bloquearProductos([$idproducto])[$idproducto];
            $stockActual = (int) $actual['stock'];
            $cambiaSucursal = (int) $actual['idsucursal'] !== $idsucursal;
            if ($cambiaSucursal && $stockActual !== 0) {
                throw new DomainException('Use un traspaso para mover un artículo con existencias a otra sucursal.');
            }
            $codigo = trim($actual['codigo']) === '' ? $this->generarCodigo() : $actual['codigo'];
            if ($cambiaSucursal) {
                if ($this->tieneMovimientosSinSucursal($idproducto)) {
                    throw new DomainException('La ficha tiene operaciones históricas sin sucursal registrada. Conserve esta ficha en su sucursal y use un traspaso para mover existencias.');
                }
                $coincidencia = Inventario::productoPorCodigo($idsucursal, $codigo);
                if ($coincidencia && (int) $coincidencia['idproducto'] !== $idproducto) {
                    throw new DomainException('El código ya existe en esta sucursal.');
                }
            }

            if ($stockEsperado === $stock) {
                $stock = $stockActual;
            } elseif ($stockEsperado !== null && $stockEsperado !== $stockActual) {
                throw new DomainException('El stock cambió mientras editaba el artículo. Vuelva a abrir la ficha.');
            }

            $compraAnterior = $actual['preciocompra'];
            $ventaAnterior = $actual['precioventa'];
            $preciocompra = $this->resolverPrecioEditado($compraAnterior, $preciocompra, $preciosEsperados['compra'] ?? null);
            $precioventa = $this->resolverPrecioEditado($ventaAnterior, $precioventa, $preciosEsperados['venta'] ?? null);

            guardarCambio(
                'UPDATE producto SET idcategoria = ?, codigo = ?, nombre = ?, stock = ?, descripcion = ?, imagen = ?,
                    preciocompra = ?, precioventa = ?, idsucursal = ? WHERE idproducto = ?',
                [$idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idproducto]
            );
            $this->registrarAjuste($idproducto, $idsucursal, $idusuario, $stockActual, $stock);
            if ($compraAnterior !== $preciocompra || $ventaAnterior !== $precioventa) {
                guardarCambio(
                    'INSERT INTO historial_precio_producto (idproducto, idsucursal, idusuario,
                        preciocompra_anterior, preciocompra_nuevo, precioventa_anterior, precioventa_nuevo)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$idproducto, $idsucursal, $idusuario, $compraAnterior, $preciocompra, $ventaAnterior, $precioventa]
                );
            }
            return $this->mostrar($idproducto) ?? throw new RuntimeException('No se pudo consultar la ficha guardada.');
        });
    }

    private function tieneMovimientosSinSucursal(int $idproducto): bool
    {
        $fila = ejecutarPreparadaFila("SELECT (
            EXISTS(SELECT 1 FROM detallecompra d JOIN compra c USING (idcompra)
                WHERE d.idproducto = ? AND c.idsucursal IS NULL)
            OR EXISTS(SELECT 1 FROM detalleventa d JOIN venta v USING (idventa)
                WHERE d.idproducto = ? AND v.idsucursal IS NULL AND v.estado = 1)
            OR EXISTS(SELECT 1 FROM detalletraspaso d JOIN traspaso t USING (idtraspaso)
                WHERE d.idproducto = ? AND t.idsucursal_origen IS NULL AND t.estado = 'Pendiente')
        ) AS sin_sucursal", [$idproducto, $idproducto, $idproducto]);
        if (!$fila) {
            throw new RuntimeException('No se pudo consultar el historial de inventario.');
        }
        return (bool) $fila['sin_sucursal'];
    }

    private function guardarConNumeracion(callable $operacion): array
    {
        $nombre = 'pos-articulos:' . sha1(strtolower(DB_NAME));
        $bloqueo = ejecutarPreparadaFila('SELECT GET_LOCK(?, 10) AS obtenido', [$nombre]);
        if ((int) ($bloqueo['obtenido'] ?? 0) !== 1) {
            throw new DomainException('No se pudo reservar el consecutivo de artículos. Intente de nuevo.');
        }

        try {
            return ejecutarTransaccion($operacion);
        } finally {
            try {
                ejecutarPreparadaFila('SELECT RELEASE_LOCK(?)', [$nombre]);
            } catch (Throwable $error) {
                error_log('No se pudo liberar la numeración de artículos: ' . $error->getMessage());
            }
        }
    }

    private function generarCodigo(): string
    {
        // Los códigos anteriores con sufijo cuentan por su número principal.
        $siguiente = ejecutarPreparadaFila("SELECT COALESCE(MAX(CAST(
            SUBSTRING_INDEX(SUBSTRING(TRIM(codigo), 5), '-', 1) AS DECIMAL(46, 0)
        )), 0) + 1 AS numero
            FROM producto WHERE UPPER(TRIM(codigo)) REGEXP '^ART-[0-9]+(-[0-9]+)?$'");
        if (!$siguiente) {
            throw new RuntimeException('No se pudo consultar el consecutivo de artículos.');
        }

        $codigo = 'ART-' . str_pad((string) $siguiente['numero'], 6, '0', STR_PAD_LEFT);
        if (strlen($codigo) > 50) {
            throw new DomainException('El consecutivo de artículos alcanzó el límite de longitud.');
        }
        return $codigo;
    }

    private function resolverPrecioEditado(string $actual, string $nuevo, $esperado): string
    {
        if ($esperado === null || $esperado === '') {
            return $nuevo;
        }
        // El valor leído puede ser negativo en un catálogo anterior a la validación de precios.
        if (!is_string($esperado) || !preg_match('/\A-?[0-9]{1,8}\.[0-9]{2}\z/', $esperado)) {
            throw new DomainException('Vuelva a abrir la ficha para consultar los precios vigentes.');
        }
        if ($nuevo === $esperado) {
            return $actual;
        }
        if ($actual !== $esperado && $actual !== $nuevo) {
            throw new DomainException('El precio cambió mientras editaba el artículo. Vuelva a abrir la ficha.');
        }
        return $nuevo;
    }

    private function registrarAjuste(int $idproducto, int $idsucursal, int $idusuario, int $anterior, int $nuevo): void
    {
        if ($anterior !== $nuevo) {
            guardarCambio('INSERT INTO ajuste_stock (idproducto, idsucursal, idusuario, stock_anterior, stock_nuevo)
                VALUES (?, ?, ?, ?, ?)', [$idproducto, $idsucursal, $idusuario, $anterior, $nuevo]);
        }
    }

    public function listarAjustes(int $idproducto)
    {
        return ejecutarPreparada("SELECT a.fechacreacion, a.stock_anterior, a.stock_nuevo, s.nombre AS sucursal,
            CONCAT_WS(' ', u.nombre, u.apellidopaterno) AS usuario
            FROM ajuste_stock a JOIN sucursal s ON s.idsucursal = a.idsucursal
            JOIN usuarios u ON u.idusuario = a.idusuario
            WHERE a.idproducto = ? ORDER BY a.idajuste DESC", [$idproducto]);
    }

    public function listarCambiosDePrecio(int $idproducto)
    {
        return ejecutarPreparada("SELECT h.fechacreacion, s.nombre AS sucursal,
            CONCAT_WS(' ', u.nombre, u.apellidopaterno) AS usuario,
            h.preciocompra_anterior, h.preciocompra_nuevo, h.precioventa_anterior, h.precioventa_nuevo
            FROM historial_precio_producto h JOIN sucursal s ON s.idsucursal = h.idsucursal
            JOIN usuarios u ON u.idusuario = h.idusuario
            WHERE h.idproducto = ? ORDER BY h.idcambio DESC", [$idproducto]);
    }

    private function validarFicha($stock, $preciocompra, $precioventa): array
    {
        $unidades = filter_var($stock, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        if ($unidades === false) {
            throw new DomainException('Ingrese un stock entero mayor o igual a cero.');
        }
        return [$unidades, Importe::decimal(Importe::centavos($preciocompra)), Importe::decimal(Importe::centavos($precioventa))];
    }

    public function desactivar(int $idproducto)
    {
        return ejecutarPreparada('UPDATE producto SET estado = 0 WHERE idproducto = ?', [$idproducto]);
    }

    public function activar(int $idproducto)
    {
        return ejecutarPreparada('UPDATE producto SET estado = 1 WHERE idproducto = ?', [$idproducto]);
    }

    public function mostrar(int $idproducto)
    {
        return ejecutarPreparadaFila('SELECT * FROM producto WHERE idproducto = ?', [$idproducto]);
    }

    private function consultaCatalogo(): string
    {
        return "SELECT p.idproducto, p.idcategoria, p.idsucursal, c.nombre AS categoria, p.codigo, p.nombre,
                p.stock, p.descripcion, p.imagen, p.preciocompra, p.precioventa, s.nombre AS sucursal,
                CONCAT(e.nombre, ' / ', s.nombre) AS ubicacion, p.estado
                FROM producto p
                JOIN categoria c ON c.idcategoria = p.idcategoria
                JOIN sucursal s ON s.idsucursal = p.idsucursal
                JOIN empresa e ON e.idempresa = s.idempresa";
    }

    public function listar($sucursal = null)
    {
        $idSucursal = $sucursal === null || $sucursal === '' ? 0 : filter_var($sucursal, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        if ($idSucursal === false) {
            throw new DomainException('Seleccione una sucursal válida.');
        }

        $consulta = $this->consultaCatalogo();
        $orden = ' ORDER BY e.nombre, s.nombre, s.idsucursal, p.nombre, p.idproducto';
        if ($idSucursal > 0) {
            return ejecutarPreparada($consulta . ' WHERE p.idsucursal = ?' . $orden, [$idSucursal]);
        }
        return ejecutarConsulta($consulta . $orden);
    }

    public function listarActivos(int $sucursal = 0)
    {
        $sql = $this->consultaCatalogo() . ' WHERE p.estado = 1 AND s.estado = 1 AND e.estado = 1';
        if ($sucursal > 0) {
            return ejecutarPreparada($sql . ' AND p.idsucursal = ?', [$sucursal]);
        }
        return ejecutarConsulta($sql);
    }

    public function buscarPorQr(int $sucursal, string $codigo): array
    {
        $registros = ejecutarPreparada($this->consultaCatalogo() .
            ' WHERE p.idsucursal = ? AND p.codigo = ? AND s.estado = 1 AND e.estado = 1 LIMIT 2',
            [$sucursal, $codigo]);
        if ($registros === false) {
            throw new RuntimeException('No se pudo consultar el artículo del QR.');
        }
        if ($registros->num_rows > 1) {
            throw new DomainException('El código del QR está duplicado en esta sucursal.');
        }

        $producto = $registros->fetch_assoc();
        if (!$producto || !(int) $producto['estado']) {
            throw new DomainException('El artículo del QR no está disponible en la sucursal seleccionada.');
        }
        return $producto;
    }
}
