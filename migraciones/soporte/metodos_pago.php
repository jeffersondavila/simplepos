<?php

const METODOS_PAGO_INICIALES = [
    'EFECTIVO' => ['Efectivo'],
    'TARJETA_CREDITO' => ['Tarjeta de crédito', 'Tarjeta de credito', 'Tarjeta'],
    'TARJETA_DEBITO' => ['Tarjeta de débito', 'Tarjeta de debito'],
    'TRANSFERENCIA' => ['Transferencia bancaria', 'Transferencia'],
    'QR' => ['QR'],
];

function prepararTablaMetodosPago(): void
{
    guardarCambio('CREATE TABLE IF NOT EXISTS metodos_pago (
        id_metodo INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        codigo VARCHAR(32) NULL,
        nombre VARCHAR(100) NOT NULL,
        estado TINYINT(1) NOT NULL DEFAULT 1,
        UNIQUE KEY metodos_pago_codigo (codigo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');

    $columna = ejecutarPreparadaFila("SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'metodos_pago' AND COLUMN_NAME = 'codigo'");
    if (!$columna) {
        guardarCambio('ALTER TABLE metodos_pago ADD COLUMN codigo VARCHAR(32) NULL');
    }
    $indice = ejecutarPreparadaFila("SELECT INDEX_NAME FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'metodos_pago' AND INDEX_NAME = 'metodos_pago_codigo'");
    if (!$indice) {
        guardarCambio('ALTER TABLE metodos_pago ADD UNIQUE KEY metodos_pago_codigo (codigo)');
    }
}

function cargarCatalogoMetodosPago(): void
{
    foreach (METODOS_PAGO_INICIALES as $codigo => $nombres) {
        if (ejecutarPreparadaFila('SELECT id_metodo FROM metodos_pago WHERE codigo = ?', [$codigo])) {
            continue;
        }
        $marcadores = implode(',', array_fill(0, count($nombres), '?'));
        $anterior = ejecutarPreparadaFila("SELECT id_metodo FROM metodos_pago
            WHERE codigo IS NULL AND TRIM(nombre) IN ($marcadores) ORDER BY estado DESC, id_metodo LIMIT 1", $nombres);
        if ($anterior) {
            guardarCambio('UPDATE metodos_pago SET codigo = ? WHERE id_metodo = ?', [$codigo, $anterior['id_metodo']]);
        } else {
            guardarCambio('INSERT INTO metodos_pago (codigo, nombre) VALUES (?, ?)', [$codigo, $nombres[0]]);
        }
    }
}
