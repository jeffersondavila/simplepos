<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/Importe.php';

class Producto
{
    public function insertar($idcategoria, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario,
        ?array $caja = null): array
    {
        [$stock, $preciocompra, $precioventa] = $this->validarFicha($stock, $preciocompra, $precioventa);
        $configuracionCaja = $this->configurarCaja($caja);
        return $this->guardarConNumeracion(function () use ($idcategoria, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario, $configuracionCaja) {
            Inventario::bloquearSucursales([$idsucursal]);
            $codigo = $this->generarCodigo();

            $idproducto = insertarYObtenerId(
                'INSERT INTO producto (idcategoria, codigo, nombre, stock, descripcion, imagen, preciocompra, precioventa,
                    idsucursal, cajahabilitada, unidadesporcaja, preciocompracaja, precioventacaja)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen ?? '', $preciocompra, $precioventa, $idsucursal, ...$configuracionCaja]
            );
            $this->registrarAjuste($idproducto, $idsucursal, $idusuario, 0, $stock);
            return $this->mostrar($idproducto) ?? throw new RuntimeException('No se pudo consultar la ficha guardada.');
        });
    }

    public function editar($idproducto, $idcategoria, $nombre, $stock, $descripcion, ?string $imagenNueva, $preciocompra, $precioventa, $idsucursal, $idusuario,
        $stockEsperado = null, array $preciosEsperados = [], ?array $caja = null, ?string $versionCajaEsperada = null): array
    {
        [$stock, $preciocompra, $precioventa] = $this->validarFicha($stock, $preciocompra, $precioventa);
        [$ficha, $imagenAnterior] = $this->guardarConNumeracion(function () use (
            $idproducto, $idcategoria, $nombre, $stock, $descripcion, $imagenNueva, $preciocompra, $precioventa, $idsucursal,
            $idusuario, $stockEsperado, $preciosEsperados, $caja, $versionCajaEsperada
        ) {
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
            $configuracionCaja = $this->configurarCaja($caja, $actual, $versionCajaEsperada);
            $imagen = $imagenNueva ?? $actual['imagen'];

            guardarCambio(
                'UPDATE producto SET idcategoria = ?, codigo = ?, nombre = ?, stock = ?, descripcion = ?, imagen = ?,
                    preciocompra = ?, precioventa = ?, idsucursal = ?, cajahabilitada = ?, unidadesporcaja = ?,
                    preciocompracaja = ?, precioventacaja = ? WHERE idproducto = ?',
                [$idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal,
                    ...$configuracionCaja, $idproducto]
            );
            $this->registrarAjuste($idproducto, $idsucursal, $idusuario, $stockActual, $stock);
            $this->registrarPrecios($idproducto, $idsucursal, $idusuario, Presentacion::UNIDAD,
                [$compraAnterior, $ventaAnterior], [$preciocompra, $precioventa]);
            if ($actual['preciocompracaja'] !== null && $actual['precioventacaja'] !== null) {
                $this->registrarPrecios($idproducto, $idsucursal, $idusuario, Presentacion::CAJA,
                    [$actual['preciocompracaja'], $actual['precioventacaja']], array_slice($configuracionCaja, 2));
            }
            $ficha = $this->mostrar($idproducto) ?? throw new RuntimeException('No se pudo consultar la ficha guardada.');
            return [$ficha, $actual['imagen']];
        });

        if ($imagenNueva !== null && $imagenNueva !== $imagenAnterior) {
            $this->eliminarFotoSinReferencias($imagenAnterior);
        }
        return $ficha;
    }

    private function eliminarFotoSinReferencias(?string $imagen): void
    {
        if ($imagen === null || $imagen === '' || strpbrk($imagen, "/\\:") !== false) {
            return;
        }

        try {
            // Un traspaso solo puede copiar la foto de una ficha que mantiene bloqueada hasta confirmar.
            $referencia = ejecutarPreparadaFila('SELECT EXISTS(SELECT 1 FROM producto WHERE imagen = ?) AS en_uso', [$imagen]);
            if ($referencia === null) {
                throw new RuntimeException('No se pudieron comprobar las referencias de la foto.');
            }
            $ruta = __DIR__ . '/../files/productos/' . $imagen;
            if (!(int) $referencia['en_uso'] && is_file($ruta) && !@unlink($ruta)) {
                throw new RuntimeException('No se pudo borrar el archivo.');
            }
        } catch (Throwable $error) {
            error_log('No se pudo limpiar la foto anterior del producto (' . $imagen . '): ' . $error->getMessage());
        }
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

    private function registrarPrecios(int $idproducto, int $idsucursal, int $idusuario, string $presentacion,
        array $anteriores, array $nuevos): void
    {
        if ($anteriores !== $nuevos) {
            guardarCambio(
                'INSERT INTO historial_precio_producto (idproducto, idsucursal, idusuario, presentacion,
                    preciocompra_anterior, preciocompra_nuevo, precioventa_anterior, precioventa_nuevo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$idproducto, $idsucursal, $idusuario, $presentacion, $anteriores[0], $nuevos[0], $anteriores[1], $nuevos[1]]
            );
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
            h.presentacion, h.preciocompra_anterior, h.preciocompra_nuevo, h.precioventa_anterior, h.precioventa_nuevo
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

    private function configurarCaja(?array $caja, array $ficha = [], ?string $versionEsperada = null): array
    {
        $vigente = [
            (int) ($ficha['cajahabilitada'] ?? 0),
            isset($ficha['unidadesporcaja']) ? (int) $ficha['unidadesporcaja'] : null,
            $ficha['preciocompracaja'] ?? null,
            $ficha['precioventacaja'] ?? null,
        ];
        if ($caja === null) {
            return $vigente;
        }

        $habilitada = filter_var($caja['cajahabilitada'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1]]);
        if ($habilitada === false) {
            throw new DomainException('Seleccione si el artículo se puede operar por caja.');
        }
        $nueva = $vigente;
        $nueva[0] = $habilitada;
        if ($habilitada) {
            $equivalencia = filter_var($caja['unidadesporcaja'], FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
            if ($equivalencia === false) {
                throw new DomainException('Ingrese una cantidad entera de unidades por caja mayor a cero.');
            }
            $nueva = [$habilitada, $equivalencia, Importe::decimal(Importe::centavos($caja['preciocompracaja'])),
                Importe::decimal(Importe::centavos($caja['precioventacaja']))];
        }

        if ($versionEsperada !== null && $nueva !== $vigente) {
            if ($versionEsperada === $this->versionCaja($nueva)) {
                return $vigente;
            }
            if ($versionEsperada !== $this->versionCaja($vigente)) {
                throw new DomainException('La presentación Caja cambió mientras editaba el artículo. Vuelva a abrir la ficha.');
            }
        }
        return $nueva;
    }

    private function versionCaja(array $caja): string
    {
        return hash('sha256', json_encode($caja[0] ? $caja : [0]));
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
        $ficha = ejecutarPreparadaFila('SELECT * FROM producto WHERE idproducto = ?', [$idproducto]);
        if ($ficha) {
            $ficha['versioncaja'] = $this->versionCaja($this->configurarCaja(null, $ficha));
        }
        return $ficha;
    }

    private function consultaCatalogo(): string
    {
        return "SELECT p.idproducto, p.idcategoria, p.idsucursal, c.nombre AS categoria, p.codigo, p.nombre,
                p.stock, p.descripcion, p.imagen, p.preciocompra, p.precioventa, s.nombre AS sucursal,
                p.cajahabilitada, p.unidadesporcaja, p.preciocompracaja, p.precioventacaja,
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
