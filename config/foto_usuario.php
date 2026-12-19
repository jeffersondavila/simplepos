<?php

function recibirFotoUsuario(?array $archivo): ?string
{
    $error = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($archivo['tmp_name'] ?? null) || !is_uploaded_file($archivo['tmp_name'])) {
        throw new DomainException('No se pudo cargar la foto.');
    }

    $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
    $info = @getimagesize($archivo['tmp_name']);
    if (!$info || !isset($tipos[$info['mime']])) {
        throw new DomainException('Seleccione una imagen JPEG o PNG.');
    }

    $ruta = __DIR__ . '/../files/usuarios/' . bin2hex(random_bytes(12)) . '.' . $tipos[$info['mime']];
    if (!@move_uploaded_file($archivo['tmp_name'], $ruta)) {
        throw new RuntimeException('No se pudo guardar la foto del usuario.');
    }
    return $ruta;
}
