<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/Importe.php';
require_once __DIR__ . '/../config/metodos_pago.php';
require_once __DIR__ . '/../config/detalle_reporte.php';

class Venta
{
    public const RESUMEN_METODO_PAGO = "COALESCE(mp.nombre,
        (SELECT GROUP_CONCAT(m.nombre ORDER BY p.id_pago SEPARATOR ' + ')
         FROM pagos_venta p JOIN metodos_pago m ON m.idmetodopago = p.idmetodo
         WHERE p.idventa = v.idventa), NULLIF(v.metodopago, ''))";

    public function listarMetodosPago()
    {
        return ejecutarConsulta('SELECT idmetodopago, nombre FROM metodos_pago
            WHERE activo = 1 ORDER BY idmetodopago');
    }

    public function insertar($idcliente, $idusuario, $idsucursal, $idproducto, $cantidad, $preciosEsperados, $descuento, $metodo, $pagos,
        $presentaciones = null, $equivalenciasEsperadas = null)
    {
        $lineas = Inventario::leerLineas($idproducto, $cantidad, $presentaciones);
        if (!is_array($descuento) || array_keys($lineas) !== array_keys($descuento)) {
            throw new DomainException('Complete los descuentos de todos los productos.');
        }

        return ejecutarTransaccion(function () use ($idcliente, $idusuario, $idsucursal, $lineas, $preciosEsperados, $descuento, $metodo, $pagos, $equivalenciasEsperadas) {
            $cliente = ejecutarPreparadaFila("SELECT idpersona FROM persona WHERE idpersona = ? AND tipopersona = 'Cliente' AND estado = 1", [$idcliente]);
            if (!$cliente) {
                throw new DomainException('Seleccione un cliente activo.');
            }

            $ids = array_column($lineas, 'idproducto');
            $sucursal = Inventario::bloquearSucursalOperacion($idsucursal, $ids[0]);
            $productos = Inventario::bloquearProductos($ids);
            Inventario::validarProductosEnSucursal($productos, $sucursal);
            $lineas = Inventario::resolverPresentaciones($productos, $lineas, $equivalenciasEsperadas);
            $movimientos = Inventario::cantidadesPorProducto($lineas, -1);
            $precios = Inventario::preciosVigentes($productos, $lineas, 'precioventa', $preciosEsperados);
            $bruto = 0;
            $descuentos = 0;
            $descuentosPorLinea = [];
            foreach ($lineas as $indice => $linea) {
                $precio = $precios[$indice];
                $descuentoPorPresentacion = Importe::centavos($descuento[$indice]);
                if ($descuentoPorPresentacion > $precio) {
                    throw new DomainException('El descuento por presentación no puede superar su precio.');
                }
                $bruto = Importe::sumarLinea($bruto, $linea['cantidad'], $precio);
                $descuentoLinea = $linea['cantidad'] * $descuentoPorPresentacion;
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
                    'INSERT INTO detalleventa (idventa, idproducto, cantidad, presentacion, equivalencia, precioventa, descuento, fechacreacion, estado)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 1)',
                    [$idventa, $linea['idproducto'], $linea['cantidad'], $linea['presentacion'], $linea['equivalencia'],
                        Importe::decimal($precios[$indice]), $descuentosPorLinea[$indice]]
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
        $tiposPorId = [];
        $idsPorTipo = [];
        foreach ($this->listarMetodosPago()->fetch_all(MYSQLI_ASSOC) as $fila) {
            $id = (int) $fila['idmetodopago'];
            $tipo = tipoMetodoPago($fila['nombre']);
            $tiposPorId[$id] = $tipo ?? '';
            if ($tipo !== null) {
                $idsPorTipo[$tipo] ??= $id;
            }
        }
        $seleccion = array_map('trim', explode('+', strtoupper($metodo)));
        $ids = array_map(static function ($valor) use ($idsPorTipo) {
            $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
            return $id ?: ($idsPorTipo[$valor === 'TARJETA' ? 'TARJETA_CREDITO' : $valor] ?? 0);
        }, $seleccion);
        if (count($ids) !== count($pagos) || count(array_unique($ids)) !== count($ids)) {
            throw new DomainException('Los importes deben corresponder a los métodos de pago seleccionados.');
        }

        $pagos = array_values($pagos);
        $totalNoEfectivo = 0;
        $indiceEfectivo = null;
        $aplicados = [];
        foreach ($ids as $indice => $id) {
            if (!isset($tiposPorId[$id]) || !is_array($pagos[$indice])) {
                throw new DomainException('Uno de los métodos de pago no está disponible.');
            }

            $entrada = $pagos[$indice];
            $esEfectivo = $tiposPorId[$id] === 'EFECTIVO';
            $monto = $esEfectivo
                ? Importe::centavos($entrada['efectivo_recibido'] ?? $entrada['monto'] ?? '')
                : Importe::centavos($entrada['monto'] ?? '');
            if ($monto <= 0) {
                throw new DomainException('Ingrese un importe mayor a cero para cada método de pago.');
            }

            $aplicados[$indice] = [
                'idmetodo' => $id,
                'monto' => Importe::decimal($monto),
                'recibido' => null,
                'cambio' => null,
            ];
            if ($esEfectivo) {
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

            $detalle = ejecutarPreparada('SELECT idproducto, cantidad, equivalencia FROM detalleventa WHERE idventa = ?', [$idventa]);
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
             LEFT JOIN metodos_pago mp ON mp.idmetodopago = v.idmetodo
             LEFT JOIN sucursal s ON s.idsucursal = v.idsucursal
             LEFT JOIN empresa e ON e.idempresa = s.idempresa
             WHERE v.idventa = ?",
            [$idventa]
        );
    }

    public function listarPagosVenta(int $idventa)
    {
        return ejecutarPreparada(
            "SELECT p.id_pago, p.idventa, p.idmetodo, m.nombre AS metodo_nombre,
                CASE WHEN p.efectivo_recibido IS NOT NULL AND p.efectivo_cambio IS NOT NULL
                    THEN p.efectivo_recibido - p.efectivo_cambio ELSE p.monto END AS monto,
                p.efectivo_recibido, p.efectivo_cambio, p.fecha_pago, p.estado
             FROM pagos_venta p
             JOIN metodos_pago m ON m.idmetodopago = p.idmetodo
             WHERE p.idventa = ? ORDER BY p.id_pago",
            [$idventa]
        );
    }

    private function consultaDetalle(): string
    {
        return 'SELECT d.idventa, d.idproducto, p.nombre, p.codigo, d.cantidad, d.presentacion, d.equivalencia, d.precioventa, d.descuento,
                (d.cantidad * d.precioventa) AS importe_bruto,
                (d.cantidad * d.precioventa - d.descuento) AS subtotal
             FROM detalleventa d JOIN producto p ON p.idproducto = d.idproducto';
    }

    public function listarDetalle(int $idventa)
    {
        return ejecutarPreparada($this->consultaDetalle() . ' WHERE d.idventa = ? ORDER BY d.iddetalleventa', [$idventa]);
    }

    public function detallesParaReporte(array $ids): array
    {
        return detallesHistoricosParaReporte($this->consultaDetalle(), 'idventa', 'iddetalleventa', $ids, 'precioventa');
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
             LEFT JOIN metodos_pago mp ON mp.idmetodopago = v.idmetodo
             LEFT JOIN sucursal s ON s.idsucursal = v.idsucursal
             ORDER BY v.idventa DESC"
        );
    }
}
