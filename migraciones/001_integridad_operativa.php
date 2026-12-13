<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/Conexion.php';

$columnas = [
    ['compra', 'idsucursal', 'ADD COLUMN idsucursal INT NULL,
        ADD CONSTRAINT compra_sucursal_fk FOREIGN KEY (idsucursal) REFERENCES sucursal (idsucursal)'],
    ['venta', 'idsucursal', 'ADD COLUMN idsucursal INT NULL,
        ADD CONSTRAINT venta_sucursal_fk FOREIGN KEY (idsucursal) REFERENCES sucursal (idsucursal)'],
    ['traspaso', 'idsucursal_origen', 'ADD COLUMN idsucursal_origen INT NULL,
        ADD CONSTRAINT traspaso_origen_fk FOREIGN KEY (idsucursal_origen) REFERENCES sucursal (idsucursal)'],
    ['traspaso', 'idsucursal_destino', 'ADD COLUMN idsucursal_destino INT NULL,
        ADD CONSTRAINT traspaso_destino_fk FOREIGN KEY (idsucursal_destino) REFERENCES sucursal (idsucursal)'],
    ['detalletraspaso', 'idproducto_destino', 'ADD COLUMN idproducto_destino INT NULL,
        ADD CONSTRAINT detalletraspaso_destino_fk FOREIGN KEY (idproducto_destino) REFERENCES producto (idproducto)'],
    ['metodos_pago', 'codigo', 'ADD COLUMN codigo VARCHAR(32) NULL, ADD UNIQUE KEY metodos_pago_codigo (codigo)'],
];

$permisos = [
    1 => 'Escritorio', 2 => 'Almacén', 3 => 'Compras', 4 => 'Ventas',
    5 => 'Acceso', 6 => 'Consulta de compras', 7 => 'Consulta de ventas', 8 => 'Configuración',
];
$demoAnterior = [
    1 => 'Empresa', 2 => 'Sucursal', 3 => 'Categoria', 4 => 'Producto', 5 => 'Proveedor', 6 => 'Cliente',
    7 => 'Usuario', 8 => 'Permiso', 9 => 'Compra', 10 => 'Venta', 11 => 'Reporte Compras',
    12 => 'Reporte Ventas', 13 => 'Traspaso', 14 => 'Escritorio',
];
$moduloPorPermisoAnterior = [1 => 8, 2 => 8, 3 => 2, 4 => 2, 5 => 3, 6 => 4, 7 => 5, 8 => 5,
    9 => 3, 10 => 4, 11 => 6, 12 => 7, 13 => 2, 14 => 1];

try {
    foreach ($columnas as [$tabla, $columna, $definicion]) {
        $existe = ejecutarPreparadaFila('SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$tabla, $columna]);
        if (!$existe && !ejecutarConsulta("ALTER TABLE $tabla $definicion")) {
            throw new RuntimeException("No se pudo actualizar la tabla $tabla");
        }
    }
    $indice = ejecutarPreparadaFila("SELECT INDEX_NAME FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto' AND INDEX_NAME = 'producto_sucursal_codigo'");
    if (!$indice && !ejecutarConsulta('ALTER TABLE producto ADD KEY producto_sucursal_codigo (idsucursal, codigo)')) {
        throw new RuntimeException('No se pudo crear el índice de productos por sucursal');
    }
    if (!ejecutarConsulta('CREATE TABLE IF NOT EXISTS ajuste_stock (
            idajuste INT NOT NULL AUTO_INCREMENT PRIMARY KEY, idproducto INT NOT NULL,
            idsucursal INT NOT NULL, idusuario INT NOT NULL, stock_anterior INT NOT NULL, stock_nuevo INT NOT NULL,
            fechacreacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT ajuste_stock_producto_fk FOREIGN KEY (idproducto) REFERENCES producto (idproducto),
            CONSTRAINT ajuste_stock_sucursal_fk FOREIGN KEY (idsucursal) REFERENCES sucursal (idsucursal),
            CONSTRAINT ajuste_stock_usuario_fk FOREIGN KEY (idusuario) REFERENCES usuarios (idusuario)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8')) {
        throw new RuntimeException('No se pudo crear el historial de ajustes de stock');
    }

    ejecutarTransaccion(function () use ($permisos, $demoAnterior, $moduloPorPermisoAnterior) {
        $medios = [
            'EFECTIVO' => ['Efectivo', 'Efectivo'],
            'TARJETA_CREDITO' => ['Tarjeta de crédito', 'Tarjeta de credito', 'Tarjeta'],
            'TARJETA_DEBITO' => ['Tarjeta de débito', 'Tarjeta de debito'],
            'TRANSFERENCIA' => ['Transferencia bancaria', 'Transferencia bancaria', 'Transferencia'],
            'QR' => ['QR', 'QR'],
        ];
        foreach ($medios as $codigo => $nombres) {
            if (ejecutarPreparadaFila('SELECT id_metodo FROM metodos_pago WHERE codigo = ?', [$codigo])) {
                continue;
            }
            $nombreNuevo = array_shift($nombres);
            $marcadores = implode(',', array_fill(0, count($nombres), '?'));
            $anterior = ejecutarPreparadaFila("SELECT id_metodo FROM metodos_pago
                WHERE codigo IS NULL AND TRIM(nombre) IN ($marcadores) ORDER BY estado DESC, id_metodo LIMIT 1", $nombres);
            if ($anterior) {
                guardarCambio('UPDATE metodos_pago SET codigo = ? WHERE id_metodo = ?', [$codigo, $anterior['id_metodo']]);
            } else {
                guardarCambio('INSERT INTO metodos_pago (codigo, nombre) VALUES (?, ?)', [$codigo, $nombreNuevo]);
            }
        }

        $catalogo = ejecutarConsulta('SELECT idpermiso, nombre FROM permiso WHERE idpermiso BETWEEN 1 AND 14 ORDER BY idpermiso');
        $esDemoAnterior = array_column($catalogo->fetch_all(MYSQLI_ASSOC), 'nombre', 'idpermiso') === $demoAnterior;
        if ($esDemoAnterior) {
            $asignaciones = [];
            $anteriores = ejecutarConsulta('SELECT idusuario, idpermiso FROM rol WHERE idpermiso BETWEEN 1 AND 14');
            while ($rol = $anteriores->fetch_assoc()) {
                $asignaciones[$rol['idusuario']][$moduloPorPermisoAnterior[$rol['idpermiso']]] = true;
            }
            guardarCambio('DELETE FROM rol WHERE idpermiso BETWEEN 1 AND 14');
            guardarCambio('DELETE FROM permiso WHERE idpermiso BETWEEN 9 AND 14');
            foreach ($permisos as $id => $nombre) {
                guardarCambio('UPDATE permiso SET nombre = ? WHERE idpermiso = ?', [$nombre, $id]);
            }
            foreach ($asignaciones as $usuario => $modulos) {
                foreach (array_keys($modulos) as $modulo) {
                    guardarCambio('INSERT INTO rol (idpermiso, idusuario) VALUES (?, ?)', [$modulo, $usuario]);
                }
            }
        } else {
            foreach ($permisos as $id => $nombre) {
                if (!ejecutarPreparadaFila('SELECT idpermiso FROM permiso WHERE idpermiso = ?', [$id])) {
                    guardarCambio('INSERT INTO permiso (idpermiso, nombre) VALUES (?, ?)', [$id, $nombre]);
                }
            }
        }
    });
    echo "Migración de integridad operativa aplicada.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo completar la migración: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
