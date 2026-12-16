<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/Importe.php';
require_once __DIR__ . '/../config/detalle_reporte.php';

class Compra
{
    public function insertar($idproveedor, $idusuario, $idsucursal, $idproducto, $cantidad, $preciosEsperados,
        $presentaciones = null, $equivalenciasEsperadas = null): void
    {
        $lineas = Inventario::leerLineas($idproducto, $cantidad, $presentaciones);
        ejecutarTransaccion(function () use ($idproveedor, $idusuario, $idsucursal, $lineas, $preciosEsperados, $equivalenciasEsperadas) {
            $proveedor = ejecutarPreparadaFila("SELECT idpersona FROM persona WHERE idpersona = ? AND tipopersona = 'Proveedor' AND estado = 1", [$idproveedor]);
            if (!$proveedor) {
                throw new DomainException('Seleccione un proveedor activo.');
            }

            $ids = array_column($lineas, 'idproducto');
            $sucursal = Inventario::bloquearSucursalOperacion($idsucursal, $ids[0]);
            $productos = Inventario::bloquearProductos($ids);
            Inventario::validarProductosEnSucursal($productos, $sucursal);
            $lineas = Inventario::resolverPresentaciones($productos, $lineas, $equivalenciasEsperadas);
            $movimientos = Inventario::cantidadesPorProducto($lineas);
            $precios = Inventario::preciosVigentes($productos, $lineas, 'preciocompra', $preciosEsperados);
            $total = 0;
            foreach ($lineas as $indice => $linea) {
                $total = Importe::sumarLinea($total, $linea['cantidad'], $precios[$indice]);
            }

            Inventario::mover($movimientos);
            $idcompra = insertarYObtenerId(
                'INSERT INTO compra (idproveedor, idusuario, idsucursal, total, fechacreacion, estado)
                 VALUES (?, ?, ?, ?, NOW(), 1)',
                [$idproveedor, $idusuario, $sucursal, Importe::decimal($total)]
            );
            foreach ($lineas as $indice => $linea) {
                guardarCambio(
                    'INSERT INTO detallecompra (idcompra, idproducto, cantidad, presentacion, equivalencia, preciocompra, fechacreacion, estado)
                     VALUES (?, ?, ?, ?, ?, ?, NOW(), 1)',
                    [$idcompra, $linea['idproducto'], $linea['cantidad'], $linea['presentacion'], $linea['equivalencia'],
                        Importe::decimal($precios[$indice])]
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
            $compra = ejecutarPreparadaFila('SELECT estado, idsucursal FROM compra WHERE idcompra = ? FOR UPDATE', [$idcompra]);
            if (!$compra || (int) $compra['estado'] !== 1 - $destino) {
                throw new DomainException('La compra no existe o su estado ya cambió.');
            }

            $detalle = ejecutarPreparada('SELECT idproducto, cantidad, equivalencia FROM detallecompra WHERE idcompra = ?', [$idcompra]);
            $signo = $destino === 0 ? -1 : 1;
            Inventario::moverDetalleRegistrado($detalle->fetch_all(MYSQLI_ASSOC), $compra['idsucursal'], $signo);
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

    private function consultaDetalle(): string
    {
        return 'SELECT d.idcompra, d.idproducto, p.nombre, p.codigo, d.cantidad, d.presentacion, d.equivalencia, d.preciocompra,
                d.cantidad * d.preciocompra AS subtotal
             FROM detallecompra d JOIN producto p ON p.idproducto = d.idproducto';
    }

    public function listarDetalle(int $idcompra)
    {
        return ejecutarPreparada($this->consultaDetalle() . ' WHERE d.idcompra = ? ORDER BY d.iddetallecompra', [$idcompra]);
    }

    public function detallesParaReporte(array $ids): array
    {
        return detallesHistoricosParaReporte($this->consultaDetalle(), 'idcompra', 'iddetallecompra', $ids, 'preciocompra');
    }

    public function listar()
    {
        return ejecutarConsulta($this->consultaCabecera() . ' ORDER BY c.idcompra DESC');
    }
}
