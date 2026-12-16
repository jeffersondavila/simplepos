<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/Conexion.php';

try {
    $columnasDetalle = [
        'presentacion' => "ENUM('Unidad', 'Caja') NOT NULL DEFAULT 'Unidad'",
        'equivalencia' => 'INT NOT NULL DEFAULT 1',
    ];
    $tablas = [
        'producto' => [
            'cajahabilitada' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'unidadesporcaja' => 'INT DEFAULT NULL',
            'preciocompracaja' => 'DECIMAL(10,2) DEFAULT NULL',
            'precioventacaja' => 'DECIMAL(10,2) DEFAULT NULL',
        ],
        'detallecompra' => $columnasDetalle,
        'detalleventa' => $columnasDetalle,
        'detalletraspaso' => $columnasDetalle,
        'historial_precio_producto' => ['presentacion' => $columnasDetalle['presentacion']],
    ];
    foreach ($tablas as $tabla => $columnas) {
        $agregar = [];
        foreach ($columnas as $columna => $definicion) {
            $existe = ejecutarPreparadaFila('SELECT COLUMN_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$tabla, $columna]);
            if (!$existe) {
                $agregar[] = "ADD COLUMN $columna $definicion";
            }
        }
        if ($agregar) {
            guardarCambio("ALTER TABLE $tabla " . implode(', ', $agregar));
        }
    }
    echo "Migración de presentaciones aplicada.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'No se pudo completar la migración de presentaciones: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
