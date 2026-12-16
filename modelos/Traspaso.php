<?php
require_once __DIR__ . '/Inventario.php';
require_once __DIR__ . '/../config/detalle_reporte.php';

class Traspaso
{
    public function insertar($idusuario, string $motivo, string $observaciones, $origen, $destino, $idproducto, $cantidad,
        $presentaciones = null, $equivalenciasEsperadas = null): void
    {
        if ($motivo === '' || mb_strlen($motivo) > 200) {
            throw new DomainException('Ingrese un motivo de hasta 200 caracteres para el traspaso.');
        }
        $origen = filter_var($origen, FILTER_VALIDATE_INT);
        $destino = filter_var($destino, FILTER_VALIDATE_INT);
        $this->validarSucursales($origen, $destino);
        $lineas = Inventario::leerLineas($idproducto, $cantidad, $presentaciones);

        ejecutarTransaccion(function () use ($idusuario, $motivo, $observaciones, $origen, $destino, $lineas, $equivalenciasEsperadas) {
            Inventario::bloquearSucursales([$origen, $destino]);
            $productos = Inventario::bloquearProductos(array_column($lineas, 'idproducto'));
            Inventario::validarProductosEnSucursal($productos, $origen);
            $lineas = Inventario::resolverPresentaciones($productos, $lineas, $equivalenciasEsperadas);
            $salidas = Inventario::cantidadesPorProducto($lineas, -1);
            Inventario::saldos($productos, $salidas);

            $idtraspaso = insertarYObtenerId(
                'INSERT INTO traspaso (idusuario, motivo, observaciones, idsucursal_origen, idsucursal_destino)
                 VALUES (?, ?, ?, ?, ?)',
                [$idusuario, $motivo, $observaciones, $origen, $destino]
            );
            $renglones = [];
            foreach ($lineas as $linea) {
                $clave = $linea['idproducto'] . ':' . $linea['presentacion'];
                if (isset($renglones[$clave])) {
                    $renglones[$clave]['cantidad'] += $linea['cantidad'];
                } else {
                    $renglones[$clave] = $linea;
                }
            }
            foreach ($renglones as $linea) {
                guardarCambio('INSERT INTO detalletraspaso (idtraspaso, idproducto, cantidad, presentacion, equivalencia) VALUES (?, ?, ?, ?, ?)',
                    [$idtraspaso, $linea['idproducto'], $linea['cantidad'], $linea['presentacion'], $linea['equivalencia']]);
            }
        });
    }

    public function completar(int $idtraspaso, $destinoHistorico = null): void
    {
        ejecutarTransaccion(function () use ($idtraspaso, $destinoHistorico) {
            $traspaso = $this->bloquearPendiente($idtraspaso);
            $detalle = ejecutarPreparada(
                'SELECT d.iddetalletraspaso, d.idproducto, d.cantidad, d.equivalencia, d.estado, p.idsucursal
                 FROM detalletraspaso d JOIN producto p ON p.idproducto = d.idproducto
                 WHERE d.idtraspaso = ? ORDER BY d.iddetalletraspaso',
                [$idtraspaso]
            )->fetch_all(MYSQLI_ASSOC);
            if (!$detalle) {
                throw new DomainException('El traspaso no tiene productos.');
            }
            foreach ($detalle as $linea) {
                if ($linea['estado'] !== 'Pendiente' || (int) $linea['cantidad'] <= 0) {
                    throw new DomainException('El traspaso contiene renglones históricos inválidos.');
                }
            }

            $origen = (int) ($traspaso['idsucursal_origen'] ?? $detalle[0]['idsucursal']);
            $destino = filter_var($traspaso['idsucursal_destino'] ?? $destinoHistorico, FILTER_VALIDATE_INT);
            $this->validarSucursales($origen, $destino);
            Inventario::bloquearSucursales([$origen, $destino]);

            $movimientos = Inventario::cantidadesPorProducto($detalle, -1);
            $productos = Inventario::bloquearProductos(array_keys($movimientos));
            Inventario::validarProductosEnSucursal($productos, $origen);
            Inventario::saldos($productos, $movimientos);

            $idsDestino = [];
            foreach ($productos as $id => $producto) {
                if (trim($producto['codigo']) === '') {
                    throw new DomainException('Todos los productos necesitan un código para identificar su ficha en destino.');
                }
                Inventario::productoPorCodigo($origen, $producto['codigo']);
                $fichaDestino = Inventario::productoPorCodigo($destino, $producto['codigo']);
                if ($fichaDestino && !(int) $fichaDestino['estado']) {
                    throw new DomainException('Una de las fichas de destino está inactiva.');
                }

                $idDestino = $fichaDestino
                    ? (int) $fichaDestino['idproducto']
                    : Inventario::crearFichaEnSucursal($producto, $destino);
                $idsDestino[$id] = $idDestino;
                $movimientos[$idDestino] = ($movimientos[$idDestino] ?? 0) - $movimientos[$id];
            }
            Inventario::mover($movimientos);

            foreach ($detalle as $linea) {
                guardarCambio("UPDATE detalletraspaso SET idproducto_destino = ?, estado = 'Completado'
                    WHERE iddetalletraspaso = ?", [$idsDestino[$linea['idproducto']], $linea['iddetalletraspaso']]);
            }
            guardarCambio("UPDATE traspaso SET idsucursal_origen = ?, idsucursal_destino = ?,
                estado = 'Completado', fecha_completado = NOW() WHERE idtraspaso = ?", [$origen, $destino, $idtraspaso]);
        });
    }

    private function validarSucursales($origen, $destino): void
    {
        if (!$origen || !$destino || $origen < 1 || $destino < 1 || $origen === $destino) {
            throw new DomainException('Seleccione dos sucursales distintas para el origen y el destino.');
        }
    }

    private function bloquearPendiente(int $idtraspaso): array
    {
        $traspaso = ejecutarPreparadaFila(
            'SELECT estado, idsucursal_origen, idsucursal_destino FROM traspaso WHERE idtraspaso = ? FOR UPDATE',
            [$idtraspaso]
        );
        if (!$traspaso || $traspaso['estado'] !== 'Pendiente') {
            throw new DomainException('El traspaso no existe o ya dejó de estar pendiente.');
        }
        return $traspaso;
    }

    public function cancelar(int $idtraspaso): void
    {
        ejecutarTransaccion(function () use ($idtraspaso) {
            $this->bloquearPendiente($idtraspaso);
            $procesado = ejecutarPreparadaFila("SELECT iddetalletraspaso FROM detalletraspaso
                WHERE idtraspaso = ? AND estado <> 'Pendiente' LIMIT 1", [$idtraspaso]);
            if ($procesado) {
                throw new DomainException('El traspaso contiene renglones procesados y requiere revisión de inventario.');
            }
            guardarCambio("UPDATE detalletraspaso SET estado = 'Cancelado' WHERE idtraspaso = ?", [$idtraspaso]);
            guardarCambio("UPDATE traspaso SET estado = 'Cancelado' WHERE idtraspaso = ?", [$idtraspaso]);
        });
    }

    private function consultaCabecera(): string
    {
        return "SELECT t.idtraspaso, t.idusuario, t.fecha_solicitud, t.fecha_completado, t.motivo, t.observaciones, t.estado,
                t.idsucursal_origen, t.idsucursal_destino, origen.nombre AS origen, destino.nombre AS destino,
                CONCAT_WS(' ', u.nombre, u.apellidopaterno) AS usuario
                FROM traspaso t JOIN usuarios u ON u.idusuario = t.idusuario
                LEFT JOIN sucursal origen ON origen.idsucursal = t.idsucursal_origen
                LEFT JOIN sucursal destino ON destino.idsucursal = t.idsucursal_destino";
    }

    public function listar()
    {
        return ejecutarConsulta($this->consultaCabecera() . ' ORDER BY t.idtraspaso DESC');
    }

    public function mostrar(int $idtraspaso)
    {
        return ejecutarPreparadaFila($this->consultaCabecera() . ' WHERE t.idtraspaso = ?', [$idtraspaso]);
    }

    private function consultaDetalle(): string
    {
        return 'SELECT d.iddetalletraspaso, d.idtraspaso, d.idproducto, d.idproducto_destino,
                p.nombre AS producto, p.codigo, p.stock, p.imagen, p.idsucursal,
                d.cantidad, d.presentacion, d.equivalencia, d.estado
             FROM detalletraspaso d JOIN producto p ON p.idproducto = d.idproducto';
    }

    public function listarDetalle(int $idtraspaso)
    {
        return ejecutarPreparada($this->consultaDetalle() . ' WHERE d.idtraspaso = ? ORDER BY d.iddetalletraspaso', [$idtraspaso]);
    }

    public function detallesParaReporte(array $ids): array
    {
        return detallesHistoricosParaReporte($this->consultaDetalle(), 'idtraspaso', 'iddetalletraspaso', $ids);
    }

    public function contarTraspasosPorEstado()
    {
        return ejecutarConsulta('SELECT estado, COUNT(*) AS total FROM traspaso GROUP BY estado');
    }
}
