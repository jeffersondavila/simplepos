<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/Importe.php';

class Producto
{
    public function insertar($idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario): void
    {
        $stock = $this->validarFicha($codigo, $stock, $preciocompra, $precioventa);
        ejecutarTransaccion(function () use ($idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario) {
            Inventario::bloquearSucursales([$idsucursal]);
            if (Inventario::productoPorCodigo($idsucursal, $codigo)) {
                throw new DomainException('El código ya existe en esta sucursal.');
            }

            $idproducto = insertarYObtenerId(
                'INSERT INTO producto (idcategoria, codigo, nombre, stock, descripcion, imagen, preciocompra, precioventa, idsucursal)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal]
            );
            $this->registrarAjuste($idproducto, $idsucursal, $idusuario, 0, $stock);
        });
    }

    public function editar($idproducto, $idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario, $stockEsperado = null): void
    {
        $stock = $this->validarFicha($codigo, $stock, $preciocompra, $precioventa);
        ejecutarTransaccion(function () use ($idproducto, $idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idusuario, $stockEsperado) {
            Inventario::bloquearSucursales([$idsucursal]);
            $actual = Inventario::bloquearProductos([$idproducto])[$idproducto];
            $stockActual = (int) $actual['stock'];
            $cambiaSucursal = (int) $actual['idsucursal'] !== $idsucursal;
            if ($cambiaSucursal && $stockActual !== 0) {
                throw new DomainException('Use un traspaso para mover un artículo con existencias a otra sucursal.');
            }
            if ($cambiaSucursal || $actual['codigo'] !== $codigo) {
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

            guardarCambio(
                'UPDATE producto SET idcategoria = ?, codigo = ?, nombre = ?, stock = ?, descripcion = ?, imagen = ?,
                    preciocompra = ?, precioventa = ?, idsucursal = ? WHERE idproducto = ?',
                [$idcategoria, $codigo, $nombre, $stock, $descripcion, $imagen, $preciocompra, $precioventa, $idsucursal, $idproducto]
            );
            $this->registrarAjuste($idproducto, $idsucursal, $idusuario, $stockActual, $stock);
        });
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

    private function validarFicha(string $codigo, $stock, $preciocompra, $precioventa): int
    {
        $unidades = filter_var($stock, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        if ($codigo === '' || $unidades === false) {
            throw new DomainException('Ingrese un código y un stock entero mayor o igual a cero.');
        }
        Importe::centavos($preciocompra);
        Importe::centavos($precioventa);
        return $unidades;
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
        return 'SELECT p.idproducto, p.idcategoria, p.idsucursal, c.nombre AS categoria, p.codigo, p.nombre,
                p.stock, p.descripcion, p.imagen, p.preciocompra, p.precioventa, s.nombre AS sucursal, p.estado
                FROM producto p
                JOIN categoria c ON c.idcategoria = p.idcategoria
                JOIN sucursal s ON s.idsucursal = p.idsucursal
                JOIN empresa e ON e.idempresa = s.idempresa';
    }

    public function listar()
    {
        return ejecutarConsulta($this->consultaCatalogo());
    }

    public function listarActivos(int $sucursal = 0)
    {
        $sql = $this->consultaCatalogo() . ' WHERE p.estado = 1 AND s.estado = 1 AND e.estado = 1';
        if ($sucursal > 0) {
            return ejecutarPreparada($sql . ' AND p.idsucursal = ?', [$sucursal]);
        }
        return ejecutarConsulta($sql);
    }
}
