<?php
//incluir la conexión de base de datos
require_once __DIR__ . '/../config/Conexion.php';

class Usuario
{

    //implementamos nuestro constructor
    public function __construct() {}

    //método para insertar registro
    public function insertar($nombre, $apellidopaterno, $apellidomaterno, $tipodocumento, $numdocumento, $direccion, $telefono, $correo, $cargo, $clave, $imagen, $permisos)
    {
        $datos = [$nombre, $apellidopaterno, $apellidomaterno, $tipodocumento, $numdocumento,
            $direccion, $telefono, $correo, $cargo, $clave, $imagen ?? ''];
        return ejecutarTransaccion(function () use ($datos, $permisos) {
            $idusuario = insertarYObtenerId('INSERT INTO usuarios (nombre, apellidopaterno, apellidomaterno, tipodocumento,
                numdocumento, direccion, telefono, correo, cargo, clave, imagen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', $datos);
            $this->asignarPermisos($idusuario, $permisos);
            return true;
        });
    }

    //método para editar registro
    public function editar($idusuario, $nombre, $apellidopaterno, $apellidomaterno, $tipodocumento, $numdocumento, $direccion, $telefono, $correo, $cargo, $clave, $imagen, $permisos)
    {
        $datos = [$nombre, $apellidopaterno, $apellidomaterno, $tipodocumento, $numdocumento,
            $direccion, $telefono, $correo, $cargo, $clave, $imagen, $idusuario];
        return ejecutarTransaccion(function () use ($idusuario, $datos, $permisos) {
            guardarCambio('UPDATE usuarios SET nombre = ?, apellidopaterno = ?, apellidomaterno = ?, tipodocumento = ?,
                numdocumento = ?, direccion = ?, telefono = ?, correo = ?, cargo = ?, clave = COALESCE(?, clave),
                imagen = COALESCE(?, imagen) WHERE idusuario = ?', $datos);
            guardarCambio('DELETE FROM rol WHERE idusuario = ?', [$idusuario]);
            $this->asignarPermisos($idusuario, $permisos);
            return true;
        });
    }

    private function asignarPermisos(int $idusuario, array $permisos): void
    {
        $asignados = [];
        foreach ($permisos as $valor) {
            $idpermiso = filter_var($valor, FILTER_VALIDATE_INT);
            if (!$idpermiso || !ejecutarPreparadaFila('SELECT idpermiso FROM permiso WHERE idpermiso = ? AND estado = 1', [$idpermiso])) {
                throw new DomainException('Seleccione únicamente permisos disponibles.');
            }
            $asignados[$idpermiso] = true;
        }
        foreach (array_keys($asignados) as $idpermiso) {
            guardarCambio('INSERT INTO rol (idpermiso, idusuario) VALUES (?, ?)', [$idpermiso, $idusuario]);
        }
    }

    //método para desactivar usuario
    public function desactivar($idusuario)
    {
        $idusuario = (int) $idusuario;
        $sql = "UPDATE usuarios SET estado = '0' WHERE idusuario = '$idusuario'";
        return ejecutarConsulta($sql);
    }

    //método para activar usuario
    public function activar($idusuario)
    {
        $idusuario = (int) $idusuario;
        $sql = "UPDATE usuarios SET estado = '1' WHERE idusuario = '$idusuario'";
        return ejecutarConsulta($sql);
    }

    //método para mostrar datos de un usuario específico
    public function mostrar($idusuario)
    {
        $idusuario = (int) $idusuario;
        $sql = "SELECT * FROM usuarios WHERE idusuario = '$idusuario'";
        return ejecutarConsultaSimpleFila($sql);
    }

    //método para listar todos los usuarios
    public function listar()
    {
        $sql = "SELECT * FROM usuarios";
        return ejecutarConsulta($sql);
    }

    //método para listar los permisos marcados de un usuario
    public function listarmarcados($idusuario)
    {
        $idusuario = (int) $idusuario;
        $sql = "SELECT p.idpermiso, p.nombre as permiso 
              FROM rol r 
              INNER JOIN permiso p ON r.idpermiso = p.idpermiso 
              WHERE r.idusuario = '$idusuario' AND p.estado = 1";
        return ejecutarConsulta($sql);
    }

    //función para verificar el acceso al sistema
    //Devuelve la fila (incluyendo clave) para que el controlador verifique con password_verify.
    public function verificar($numdocumento, bool $soloDpi = false)
    {
        $sql = "SELECT idusuario, nombre, apellidopaterno, apellidomaterno, tipodocumento, numdocumento, telefono, correo, cargo, imagen, estado, clave
              FROM usuarios 
              WHERE numdocumento = ?";
        if ($soloDpi) {
            $sql .= " AND tipodocumento = 'DPI'";
        }
        return ejecutarPreparada($sql, [$numdocumento]);
    }

    public static function documentoEnUso(string $numero, int $idusuario): bool
    {
        return ejecutarPreparadaFila('SELECT idusuario FROM usuarios WHERE numdocumento = ? AND idusuario <> ? LIMIT 1', [$numero, $idusuario]) !== null;
    }

    //actualiza únicamente el hash de la contraseña (para migración legacy -> password_hash)
    public function actualizarClaveHash($idusuario, $clavehash)
    {
        $idusuario = (int) $idusuario;
        $sql = "UPDATE usuarios SET clave = '$clavehash' WHERE idusuario = '$idusuario'";
        return ejecutarConsulta($sql);
    }
}
