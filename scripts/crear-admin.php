<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/documento.php';

$tipo = strtoupper(trim($argv[2] ?? 'DPI'));
try {
    $documento = prepararDocumento($tipo, trim($argv[1] ?? ''));
} catch (DomainException $error) {
    fwrite(STDERR, "Uso: php scripts/crear-admin.php DOCUMENTO [DPI|NIT|PASAPORTE]\n" . $error->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDERR, 'Contraseña del administrador (entrada estándar): ');
$clave = rtrim((string) fgets(STDIN), "\r\n");
if ($clave === '') {
    fwrite(STDERR, "La contraseña es obligatoria.\n");
    exit(1);
}

require_once __DIR__ . '/../config/Conexion.php';
require_once __DIR__ . '/../config/permisos.php';
require_once __DIR__ . '/../migraciones/soporte/metodos_pago.php';
try {
    ejecutarTransaccion(function () use ($tipo, $documento, $clave) {
        // El primer permiso serializa los intentos concurrentes de instalación.
        foreach (PERMISOS_DEL_SISTEMA as $id => $nombre) {
            guardarCambio('INSERT INTO permiso (idpermiso, nombre) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE idpermiso = permiso.idpermiso', [$id, $nombre]);
        }
        if (ejecutarPreparadaFila('SELECT idusuario FROM usuarios LIMIT 1 FOR UPDATE')) {
            throw new DomainException('La base ya tiene usuarios. Use el módulo de acceso para administrarlos.');
        }
        cargarCatalogoMetodosPago();

        $id = insertarYObtenerId("INSERT INTO usuarios (nombre, apellidopaterno, tipodocumento, numdocumento, cargo, clave)
            VALUES ('Administrador', '', ?, ?, 'Administrador', ?)", [$tipo, $documento, password_hash($clave, PASSWORD_DEFAULT)]);
        guardarCambio('INSERT INTO rol (idpermiso, idusuario) SELECT idpermiso, ? FROM permiso WHERE idpermiso BETWEEN 1 AND 8', [$id]);
    });
    echo "Administrador creado.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
