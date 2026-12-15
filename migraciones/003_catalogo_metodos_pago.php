<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/soporte/metodos_pago.php';

try {
    prepararTablaMetodosPago();
    if (existeColumnaMetodoPago('metodos_pago', 'id_metodo')) {
        guardarCambio('ALTER TABLE metodos_pago CHANGE COLUMN id_metodo idmetodopago INT NOT NULL AUTO_INCREMENT');
    }
    if (existeColumnaMetodoPago('metodos_pago', 'estado')) {
        guardarCambio('ALTER TABLE metodos_pago CHANGE COLUMN estado activo TINYINT(1) NOT NULL DEFAULT 1');
    }
    if (!existeColumnaMetodoPago('venta', 'idmetodo')) {
        guardarCambio('ALTER TABLE venta ADD COLUMN idmetodo INT NULL AFTER totalventa');
    }

    foreach (['venta' => 'venta_metodo_pago_fk', 'pagos_venta' => 'pagos_venta_ibfk_2'] as $tabla => $llave) {
        $relacion = ejecutarPreparadaFila("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'idmetodo'
                AND REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'metodos_pago'
                AND REFERENCED_COLUMN_NAME = 'idmetodopago'", [$tabla]);
        if (!$relacion) {
            guardarCambio("ALTER TABLE $tabla ADD CONSTRAINT $llave
                FOREIGN KEY (idmetodo) REFERENCES metodos_pago (idmetodopago)");
        }
    }

    ejecutarTransaccion(static function () {
        cargarCatalogoMetodosPago();

        guardarCambio('UPDATE venta v JOIN (
                SELECT idventa, MIN(idmetodo) AS idmetodo
                FROM pagos_venta GROUP BY idventa HAVING COUNT(DISTINCT idmetodo) = 1
            ) p ON p.idventa = v.idventa
            SET v.idmetodo = p.idmetodo
            WHERE v.idmetodo IS NULL');

        foreach (NOMBRES_METODOS_PAGO as $tipo => $nombres) {
            $porNombre = implode(',', array_fill(0, count($nombres), '?'));
            $metodo = ejecutarPreparadaFila("SELECT idmetodopago FROM metodos_pago
                WHERE TRIM(nombre) IN ($porNombre) ORDER BY activo DESC, idmetodopago LIMIT 1", $nombres);
            $etiquetas = array_merge([$tipo], $nombres);
            $marcadores = implode(',', array_fill(0, count($etiquetas), '?'));
            guardarCambio("UPDATE venta v LEFT JOIN pagos_venta p ON p.idventa = v.idventa
                SET v.idmetodo = ?
                WHERE v.idmetodo IS NULL AND p.idventa IS NULL AND TRIM(v.metodopago) IN ($marcadores)",
                array_merge([$metodo['idmetodopago']], $etiquetas));
        }
    });
    if (existeColumnaMetodoPago('metodos_pago', 'codigo')) {
        guardarCambio('ALTER TABLE metodos_pago DROP COLUMN codigo');
    }
    echo "Migración del catálogo de métodos de pago aplicada.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo completar la migración de métodos de pago: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
