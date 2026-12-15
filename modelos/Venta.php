<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/Importe.php';

class Venta
{
    public const RESUMEN_METODO_PAGO = "COALESCE(NULLIF(v.metodopago, ''),
        (SELECT nombre FROM metodos_pago WHERE id_metodo = v.idmetodo),
        (SELECT GROUP_CONCAT(m.nombre ORDER BY p.id_pago SEPARATOR ' + ')
         FROM pagos_venta p JOIN metodos_pago m ON m.id_metodo = p.idmetodo
         WHERE p.idventa = v.idventa))";

    public function listarMetodosPago()
    {
        return ejecutarConsulta('SELECT id_metodo, codigo, nombre FROM metodos_pago
            WHERE estado = 1 AND codigo IS NOT NULL ORDER BY id_metodo');
    }

    public function insertar($idcliente, $idusuario, $idsucursal, $idproducto, $cantidad, $preciosEsperados, $descuento, $metodo, $pagos)
    {
        $lineas = Inventario::leerLineas($idproducto, $cantidad);
        if (!is_array($descuento) || array_keys($lineas) !== array_keys($descuento)) {
            throw new DomainException('Complete los descuentos de todos los productos.');
        }

        return ejecutarTransaccion(function () use ($idcliente, $idusuario, $idsucursal, $lineas, $preciosEsperados, $descuento, $metodo, $pagos) {
            $cliente = ejecutarPreparadaFila("SELECT idpersona FROM persona WHERE idpersona = ? AND tipopersona = 'Cliente' AND estado = 1", [$idcliente]);
            if (!$cliente) {
                throw new DomainException('Seleccione un cliente activo.');
            }

            $movimientos = Inventario::cantidadesPorProducto($lineas, -1);
            $sucursal = Inventario::bloquearSucursalOperacion($idsucursal, array_key_first($movimientos));
            $productos = Inventario::bloquearProductos(array_keys($movimientos));
            Inventario::validarProductosEnSucursal($productos, $sucursal);
            $precios = Inventario::preciosVigentes($productos, $lineas, 'precioventa', $preciosEsperados);
            $bruto = 0;
            $descuentos = 0;
            $descuentosPorLinea = [];
            foreach ($lineas as $indice => $linea) {
                $precio = $precios[$linea['idproducto']];
                $descuentoUnitario = Importe::centavos($descuento[$indice]);
                if ($descuentoUnitario > $precio) {
                    throw new DomainException('El descuento por unidad no puede superar el precio.');
                }
                $bruto = Importe::sumarLinea($bruto, $linea['cantidad'], $precio);
                $descuentoLinea = $linea['cantidad'] * $descuentoUnitario;
                $descuentos += $descuentoLinea;
                $descuentosPorLinea[$indice] = Importe::decimal($descuentoLinea);
            }
            $total = $bruto - $descuentos;
            if ($total <= 0) {
                throw new DomainException('El total de la venta debe ser mayor a cero.');
            }

            $pagosAplicados = $this->prepararPagos($metodo, $pagos, $total);
            $idmetodo = count($pagosAplicados) === 1 ? $pagosAplicados[0]['idmetodo'] : null;
            Inventario::mover($movimientos);
            $idventa = insertarYObtenerId(
                'INSERT INTO venta (idcliente, idusuario, idsucursal, totalventa, idmetodo, fechacreacion, estado)
                 VALUES (?, ?, ?, ?, ?, NOW(), 1)',
                [$idcliente, $idusuario, $sucursal, Importe::decimal($total), $idmetodo]
            );

            foreach ($lineas as $indice => $linea) {
                guardarCambio(
                    'INSERT INTO detalleventa (idventa, idproducto, cantidad, precioventa, descuento, fechacreacion, estado)
                     VALUES (?, ?, ?, ?, ?, NOW(), 1)',
                    [$idventa, $linea['idproducto'], $linea['cantidad'], Importe::decimal($precios[$linea['idproducto']]), $descuentosPorLinea[$indice]]
                );
            }
            foreach ($pagosAplicados as $pago) {
                guardarCambio(
                    "INSERT INTO pagos_venta (idventa, idmetodo, monto, efectivo_recibido, efectivo_cambio, fecha_pago, estado)
                     VALUES (?, ?, ?, ?, ?, NOW(), 'APLICADO')",
                    [$idventa, $pago['idmetodo'], $pago['monto'], $pago['recibido'], $pago['cambio']]
                );
            }
            return $idventa;
        });
    }

    private function prepararPagos($metodo, $pagos, int $total): array
    {
        if (!is_string($metodo) || !is_array($pagos) || !$pagos) {
            throw new DomainException('Seleccione un método de pago e ingrese el importe.');
        }
        $codigos = array_map('trim', explode('+', strtoupper($metodo)));
        $codigos = array_map(static function ($codigo) {
            return $codigo === 'TARJETA' ? 'TARJETA_CREDITO' : $codigo;
        }, $codigos);
        if (count($codigos) !== count($pagos) || count(array_unique($codigos)) !== count($codigos)) {
            throw new DomainException('Los importes deben corresponder a los métodos de pago seleccionados.');
        }

        $catalogo = array_column($this->listarMetodosPago()->fetch_all(MYSQLI_ASSOC), null, 'codigo');
        $pagos = array_values($pagos);
        $totalNoEfectivo = 0;
        $indiceEfectivo = null;
        $aplicados = [];
        foreach ($codigos as $indice => $codigo) {
            if (!isset($catalogo[$codigo]) || !is_array($pagos[$indice])) {
                throw new DomainException('Uno de los métodos de pago no está disponible.');
            }

            $entrada = $pagos[$indice];
            $monto = $codigo === 'EFECTIVO'
                ? Importe::centavos($entrada['efectivo_recibido'] ?? $entrada['monto'] ?? '')
                : Importe::centavos($entrada['monto'] ?? '');
            if ($monto <= 0) {
                throw new DomainException('Ingrese un importe mayor a cero para cada método de pago.');
            }

            $aplicados[$indice] = [
                'idmetodo' => (int) $catalogo[$codigo]['id_metodo'],
                'monto' => Importe::decimal($monto),
                'recibido' => null,
                'cambio' => null,
            ];
            if ($codigo === 'EFECTIVO') {
                $indiceEfectivo = $indice;
                $efectivoRecibido = $monto;
            } else {
                $totalNoEfectivo += $monto;
            }
        }

        if ($indiceEfectivo === null) {
            if ($totalNoEfectivo !== $total) {
                throw new DomainException('La suma de los pagos debe coincidir con el total de la venta.');
            }
            return $aplicados;
        }

        $efectivoAplicado = $total - $totalNoEfectivo;
        if ($efectivoAplicado <= 0 || $efectivoRecibido < $efectivoAplicado) {
            throw new DomainException('Revise los pagos. El efectivo debe cubrir exactamente el saldo pendiente después del cambio.');
        }
        $aplicados[$indiceEfectivo]['monto'] = Importe::decimal($efectivoAplicado);
        $aplicados[$indiceEfectivo]['recibido'] = Importe::decimal($efectivoRecibido);
        $aplicados[$indiceEfectivo]['cambio'] = Importe::decimal($efectivoRecibido - $efectivoAplicado);
        return $aplicados;
    }

    public function anular(int $idventa): void
    {
        ejecutarTransaccion(function () use ($idventa) {
            $venta = ejecutarPreparadaFila('SELECT estado, idsucursal FROM venta WHERE idventa = ? FOR UPDATE', [$idventa]);
            if (!$venta || (int) $venta['estado'] !== 1) {
                throw new DomainException('La venta no existe o ya fue anulada.');
            }

            $detalle = ejecutarPreparada('SELECT idproducto, cantidad FROM detalleventa WHERE idventa = ?', [$idventa]);
            Inventario::moverDetalleRegistrado($detalle->fetch_all(MYSQLI_ASSOC), $venta['idsucursal'], 1);
            guardarCambio("UPDATE pagos_venta SET estado = 'ANULADO' WHERE idventa = ?", [$idventa]);
            guardarCambio('UPDATE venta SET estado = 0 WHERE idventa = ?', [$idventa]);
        });
    }

    public function mostrar(int $idventa)
    {
        $metodo = self::RESUMEN_METODO_PAGO;
        return ejecutarPreparadaFila(
            "SELECT v.idventa, DATE(v.fechacreacion) AS fecha, v.fechacreacion, v.idcliente,
                CONCAT_WS(' ', p.nombre, p.apellidopaterno, p.apellidomaterno) AS cliente,
                p.tipodocumento, p.numdocumento,
                u.idusuario, CONCAT_WS(' ', u.nombre, u.apellidopaterno, u.apellidomaterno) AS usuario,
                v.totalventa, v.idmetodo, $metodo AS metodopago, v.metodopago AS metodopago_historico,
                v.estado, v.idsucursal, s.nombre AS sucursal,
                e.nombre AS empresa, e.nit, e.direccion, e.telefono
             FROM venta v
             JOIN persona p ON p.idpersona = v.idcliente
             JOIN usuarios u ON u.idusuario = v.idusuario
             LEFT JOIN sucursal s ON s.idsucursal = v.idsucursal
             LEFT JOIN empresa e ON e.idempresa = s.idempresa
             WHERE v.idventa = ?",
            [$idventa]
        );
    }

    public function listarPagosVenta(int $idventa)
    {
        return ejecutarPreparada(
            "SELECT p.id_pago, p.idventa, p.idmetodo, m.nombre AS metodo_nombre, m.codigo,
                CASE WHEN p.efectivo_recibido IS NOT NULL AND p.efectivo_cambio IS NOT NULL
                    THEN p.efectivo_recibido - p.efectivo_cambio ELSE p.monto END AS monto,
                p.efectivo_recibido, p.efectivo_cambio, p.fecha_pago, p.estado
             FROM pagos_venta p
             JOIN metodos_pago m ON m.id_metodo = p.idmetodo
             WHERE p.idventa = ? ORDER BY p.id_pago",
            [$idventa]
        );
    }

    public function listarDetalle(int $idventa)
    {
        return ejecutarPreparada(
            'SELECT d.idventa, d.idproducto, p.nombre, p.codigo, d.cantidad, d.precioventa, d.descuento,
                (d.cantidad * d.precioventa) AS importe_bruto,
                (d.cantidad * d.precioventa - d.descuento) AS subtotal
             FROM detalleventa d JOIN producto p ON p.idproducto = d.idproducto
             WHERE d.idventa = ? ORDER BY d.iddetalleventa',
            [$idventa]
        );
    }

    public function listar()
    {
        $metodo = self::RESUMEN_METODO_PAGO;
        return ejecutarConsulta(
            "SELECT v.idventa, DATE(v.fechacreacion) AS fecha, v.idcliente,
                CONCAT_WS(' ', p.nombre, p.apellidopaterno) AS cliente,
                u.idusuario, CONCAT_WS(' ', u.nombre, u.apellidopaterno, u.apellidomaterno) AS usuario,
                v.totalventa, $metodo AS metodopago, v.estado, s.nombre AS sucursal
             FROM venta v
             JOIN persona p ON p.idpersona = v.idcliente
             JOIN usuarios u ON u.idusuario = v.idusuario
             LEFT JOIN sucursal s ON s.idsucursal = v.idsucursal
             ORDER BY v.idventa DESC"
        );
    }
}
