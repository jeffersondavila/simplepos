<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/soporte/metodos_pago.php';

try {
    prepararTablaMetodosPago();
    $columna = ejecutarPreparadaFila("SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'venta' AND COLUMN_NAME = 'idmetodo'");
    if (!$columna) {
        guardarCambio('ALTER TABLE venta ADD COLUMN idmetodo INT NULL AFTER totalventa');
    }

    $relacion = ejecutarPreparadaFila("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'venta' AND COLUMN_NAME = 'idmetodo'
            AND REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'metodos_pago'
            AND REFERENCED_COLUMN_NAME = 'id_metodo'");
    if (!$relacion) {
        guardarCambio('ALTER TABLE venta ADD CONSTRAINT venta_metodo_pago_fk
            FOREIGN KEY (idmetodo) REFERENCES metodos_pago (id_metodo)');
    }

    ejecutarTransaccion(static function () {
        cargarCatalogoMetodosPago();

        guardarCambio('UPDATE venta v JOIN (
                SELECT idventa, MIN(idmetodo) AS idmetodo
                FROM pagos_venta GROUP BY idventa HAVING COUNT(DISTINCT idmetodo) = 1
            ) p ON p.idventa = v.idventa
            SET v.idmetodo = p.idmetodo
            WHERE v.idmetodo IS NULL');

        foreach (METODOS_PAGO_INICIALES as $codigo => $nombres) {
            $etiquetas = array_merge([$codigo], $nombres);
            $marcadores = implode(',', array_fill(0, count($etiquetas), '?'));
            guardarCambio("UPDATE venta v JOIN metodos_pago m ON m.codigo = ?
                LEFT JOIN pagos_venta p ON p.idventa = v.idventa
                SET v.idmetodo = m.id_metodo
                WHERE v.idmetodo IS NULL AND p.idventa IS NULL AND TRIM(v.metodopago) IN ($marcadores)",
                array_merge([$codigo], $etiquetas));
        }
    });
    echo "Migración del catálogo de métodos de pago aplicada.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo completar la migración de métodos de pago: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
