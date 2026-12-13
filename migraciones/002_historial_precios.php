<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/Conexion.php';

try {
    guardarCambio('CREATE TABLE IF NOT EXISTS historial_precio_producto (
        idcambio INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        idproducto INT NOT NULL,
        idsucursal INT NOT NULL,
        idusuario INT NOT NULL,
        preciocompra_anterior DECIMAL(10,2) NOT NULL,
        preciocompra_nuevo DECIMAL(10,2) NOT NULL,
        precioventa_anterior DECIMAL(10,2) NOT NULL,
        precioventa_nuevo DECIMAL(10,2) NOT NULL,
        fechacreacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY historial_precio_producto_orden (idproducto, idcambio),
        CONSTRAINT historial_precio_producto_fk FOREIGN KEY (idproducto) REFERENCES producto (idproducto),
        CONSTRAINT historial_precio_sucursal_fk FOREIGN KEY (idsucursal) REFERENCES sucursal (idsucursal),
        CONSTRAINT historial_precio_usuario_fk FOREIGN KEY (idusuario) REFERENCES usuarios (idusuario)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');
    echo "Migración de historial de precios aplicada.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo completar la migración de precios: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
