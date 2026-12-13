<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/Importe.php';

class Compra
{
    public function insertar($idproveedor, $idusuario, $idsucursal, $idproducto, $cantidad, $preciocompra): void
    {
        $lineas = Inventario::leerLineas($idproducto, $cantidad);
        if (!is_array($preciocompra) || array_keys($lineas) !== array_keys($preciocompra)) {
            throw new DomainException('Complete el costo de todos los productos.');
        }

        $total = 0;
        foreach ($lineas as $indice => &$linea) {
            $precio = Importe::centavos($preciocompra[$indice]);
            $linea['precio'] = Importe::decimal($precio);
            $total = Importe::sumarLinea($total, $linea['cantidad'], $precio);
        }
        unset($linea);

        ejecutarTransaccion(function () use ($idproveedor, $idusuario, $idsucursal, $lineas, $total) {
            $proveedor = ejecutarPreparadaFila("SELECT idpersona FROM persona WHERE idpersona = ? AND tipopersona = 'Proveedor' AND estado = 1", [$idproveedor]);
            if (!$proveedor) {
                throw new DomainException('Seleccione un proveedor activo.');
            }

            $movimientos = Inventario::cantidadesPorProducto($lineas);
            $productos = Inventario::bloquearProductos(array_keys($movimientos));
            $sucursal = Inventario::sucursalProductos($productos, $idsucursal);
            Inventario::mover($movimientos);

            $idcompra = insertarYObtenerId(
                'INSERT INTO compra (idproveedor, idusuario, idsucursal, total, fechacreacion, estado)
                 VALUES (?, ?, ?, ?, NOW(), 1)',
                [$idproveedor, $idusuario, $sucursal, Importe::decimal($total)]
            );
            foreach ($lineas as $linea) {
                guardarCambio(
                    'INSERT INTO detallecompra (idcompra, idproducto, cantidad, preciocompra, fechacreacion, estado)
                     VALUES (?, ?, ?, ?, NOW(), 1)',
                    [$idcompra, $linea['idproducto'], $linea['cantidad'], $linea['precio']]
                );
            }
        });
    }

    public function anular(int $idcompra): void
    {
        $this->cambiarEstado($idcompra, 0);
    }

    public function activar(int $idcompra): void
    {
        $this->cambiarEstado($idcompra, 1);
    }

    private function cambiarEstado(int $idcompra, int $destino): void
    {
        ejecutarTransaccion(function () use ($idcompra, $destino) {
            $compra = ejecutarPreparadaFila('SELECT estado FROM compra WHERE idcompra = ? FOR UPDATE', [$idcompra]);
            if (!$compra || (int) $compra['estado'] !== 1 - $destino) {
                throw new DomainException('La compra no existe o su estado ya cambió.');
            }

            $detalle = ejecutarPreparada('SELECT idproducto, cantidad FROM detallecompra WHERE idcompra = ?', [$idcompra]);
            $signo = $destino === 0 ? -1 : 1;
            Inventario::mover(Inventario::cantidadesPorProducto($detalle->fetch_all(MYSQLI_ASSOC), $signo));
            guardarCambio('UPDATE compra SET estado = ? WHERE idcompra = ?', [$destino, $idcompra]);
        });
    }

    private function consultaCabecera(): string
    {
        return "SELECT c.idcompra, DATE(c.fechacreacion) AS fecha, c.idproveedor,
                CONCAT_WS(' ', p.nombre, p.apellidopaterno) AS proveedor,
                u.idusuario, CONCAT_WS(' ', u.nombre, u.apellidopaterno) AS usuario,
                c.total, c.idsucursal, s.nombre AS sucursal,
                CASE c.estado WHEN 1 THEN 'Aceptado' WHEN 0 THEN 'Anulado' END AS estado
              FROM compra c
              JOIN persona p ON p.idpersona = c.idproveedor
              JOIN usuarios u ON u.idusuario = c.idusuario
              LEFT JOIN sucursal s ON s.idsucursal = c.idsucursal";
    }

    public function mostrar(int $idcompra)
    {
        return ejecutarPreparadaFila($this->consultaCabecera() . ' WHERE c.idcompra = ?', [$idcompra]);
    }

    public function listarDetalle(int $idcompra)
    {
        return ejecutarPreparada(
            'SELECT d.idcompra, d.idproducto, p.nombre, d.cantidad, d.preciocompra,
                d.cantidad * d.preciocompra AS subtotal
             FROM detallecompra d JOIN producto p ON p.idproducto = d.idproducto
             WHERE d.idcompra = ? ORDER BY d.iddetallecompra',
            [$idcompra]
        );
    }

    public function listar()
    {
        return ejecutarConsulta($this->consultaCabecera() . ' ORDER BY c.idcompra DESC');
    }
}
