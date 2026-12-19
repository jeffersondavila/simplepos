<?php
require_once "../config/Conexion.php";
require_once "../config/auth.php";

class Perfil
{
    // Constructor
    public function __construct() {}

    // Método para obtener el perfil del usuario
    public function obtenerPerfil($idusuario)
    {
        $idusuario = (int) $idusuario;
        $sql = "SELECT u.idusuario, u.nombre, u.apellidopaterno, u.apellidomaterno, 
                u.tipodocumento, u.numdocumento, u.direccion, u.telefono, u.correo, 
                u.cargo, u.imagen, u.estado 
                FROM usuarios u 
                WHERE u.idusuario = '$idusuario'";
        return ejecutarConsultaSimpleFila($sql);
    }

    // Método para actualizar el perfil
    public function actualizarPerfil(
        $idusuario,
        $nombre,
        $apellidopaterno,
        $apellidomaterno,
        $tipodocumento,
        $numdocumento,
        $direccion,
        $telefono,
        $correo,
        $imagen
    ) {
        return ejecutarPreparada('UPDATE usuarios SET nombre = ?, apellidopaterno = ?, apellidomaterno = ?, tipodocumento = ?,
            numdocumento = ?, direccion = ?, telefono = ?, correo = ?, imagen = COALESCE(?, imagen) WHERE idusuario = ?',
            [$nombre, $apellidopaterno, $apellidomaterno, $tipodocumento, $numdocumento, $direccion, $telefono, $correo, $imagen, (int) $idusuario]);
    }

    // Método para cambiar la contraseña
    public function cambiarClave($idusuario, $claveActual, $claveNueva)
    {
        if (empty($claveActual) || empty($claveNueva)) return false;
        $idusuario = (int) $idusuario;

        // Primero verificamos que la clave actual sea correcta
        $sql = "SELECT clave FROM usuarios WHERE idusuario = '$idusuario'";
        $claveDB = ejecutarConsultaSimpleFila($sql);

        if ($claveDB && verifyPassword($claveActual, $claveDB['clave'])) {
            $claveNuevaHash = hashPassword($claveNueva);
            $sql = "UPDATE usuarios SET clave = '$claveNuevaHash' WHERE idusuario = '$idusuario'";
            return ejecutarConsulta($sql);
        } else {
            return false;
        }
    }
}
