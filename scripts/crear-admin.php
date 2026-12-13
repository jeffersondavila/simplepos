<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$documento = trim($argv[1] ?? '');
if ($documento === '' || strlen($documento) > 20) {
    fwrite(STDERR, "Uso: php scripts/crear-admin.php DOCUMENTO\n");
    exit(1);
}

fwrite(STDERR, 'Contraseña del administrador (entrada estándar): ');
$clave = rtrim((string) fgets(STDIN), "\r\n");
if ($clave === '') {
    fwrite(STDERR, "La contraseña es obligatoria.\n");
    exit(1);
}

require_once __DIR__ . '/../config/Conexion.php';
try {
    ejecutarTransaccion(function () use ($documento, $clave) {
        ejecutarPreparadaFila('SELECT idpermiso FROM permiso WHERE idpermiso = 1 FOR UPDATE');
        if (ejecutarPreparadaFila('SELECT idusuario FROM usuarios LIMIT 1')) {
            throw new DomainException('La base ya tiene usuarios. Use el módulo de acceso para administrarlos.');
        }
        $catalogo = ejecutarPreparadaFila('SELECT COUNT(*) AS total FROM permiso WHERE idpermiso BETWEEN 1 AND 8');
        if ((int) $catalogo['total'] !== 8) {
            throw new DomainException('Importe el esquema o ejecute la migración antes de crear el usuario.');
        }

        $id = insertarYObtenerId("INSERT INTO usuarios (nombre, apellidopaterno, tipodocumento, numdocumento, cargo, clave)
            VALUES ('Administrador', 'SimplePOS', 'DNI', ?, 'Administrador', ?)", [$documento, password_hash($clave, PASSWORD_DEFAULT)]);
        guardarCambio('INSERT INTO rol (idpermiso, idusuario) SELECT idpermiso, ? FROM permiso WHERE idpermiso BETWEEN 1 AND 8', [$id]);
    });
    echo "Administrador creado.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
