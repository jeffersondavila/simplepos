<?php

require_once __DIR__ . '/../../config/metodos_pago.php';

function existeColumnaMetodoPago(string $tabla, string $columna): bool
{
    return ejecutarPreparadaFila('SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$tabla, $columna]) !== null;
}

function prepararTablaMetodosPago(): void
{
    guardarCambio('CREATE TABLE IF NOT EXISTS metodos_pago (
        idmetodopago INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');
}

function cargarCatalogoMetodosPago(): void
{
    foreach (NOMBRES_METODOS_PAGO as $nombres) {
        $marcadores = implode(',', array_fill(0, count($nombres), '?'));
        $existe = ejecutarPreparadaFila("SELECT nombre FROM metodos_pago WHERE TRIM(nombre) IN ($marcadores) LIMIT 1", $nombres);
        if (!$existe) {
            guardarCambio('INSERT INTO metodos_pago (nombre) VALUES (?)', [$nombres[0]]);
        }
    }
}
