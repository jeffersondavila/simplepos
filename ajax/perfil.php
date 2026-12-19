<?php
require_once "../config/auth.php";
iniciarSesionSegura();
require_once "../config/operaciones.php";
require_once "../modelos/Perfil.php";

// Verificar si el usuario está logueado
requiereAutenticacion();

$perfil = new Perfil();
$idusuario = $_SESSION['idusuario'];

switch ($_GET["op"]) {
    case 'obtener':
        $rspta = $perfil->obtenerPerfil($idusuario);
        echo json_encode($rspta);
        break;

    case 'actualizar':
        verificarCsrf();
        require_once "../config/documento.php";
        require_once "../config/foto_usuario.php";
        require_once "../modelos/Usuario.php";
        $tipodocumento = trim((string) filter_input(INPUT_POST, 'tipodocumento'));
        $numdocumento = trim((string) filter_input(INPUT_POST, 'numdocumento'));
        $archivoNuevo = null;
        try {
            $actual = $perfil->obtenerPerfil($idusuario);
            if (!$actual) {
                throw new DomainException('El usuario no existe.');
            }
            $numdocumento = prepararDocumento($tipodocumento, $numdocumento, $actual);
            if ($numdocumento !== ($actual['numdocumento'] ?? null) && Usuario::documentoEnUso($numdocumento, (int) $idusuario)) {
                throw new DomainException('El número de documento ya está registrado para otro usuario.');
            }
            $nombre = trim((string) filter_input(INPUT_POST, 'nombre'));
            $apellidopaterno = trim((string) filter_input(INPUT_POST, 'apellidopaterno'));
            $apellidomaterno = trim((string) filter_input(INPUT_POST, 'apellidomaterno'));
            $archivoNuevo = recibirFotoUsuario($_FILES['imagen'] ?? null);
            $imagen = $archivoNuevo === null ? null : basename($archivoNuevo);
            $guardado = $perfil->actualizarPerfil(
                $idusuario,
                $nombre,
                $apellidopaterno,
                $apellidomaterno,
                $tipodocumento,
                $numdocumento,
                trim((string) filter_input(INPUT_POST, 'direccion')),
                trim((string) filter_input(INPUT_POST, 'telefono')),
                trim((string) filter_input(INPUT_POST, 'correo')),
                $imagen
            );
            if (!$guardado) {
                throw new RuntimeException('No se pudo actualizar el perfil.');
            }
            $_SESSION['nombre'] = $nombre;
            $_SESSION['apellidopaterno'] = $apellidopaterno;
            $_SESSION['apellidomaterno'] = $apellidomaterno;
            $_SESSION['imagen'] = $imagen ?? $actual['imagen'];
            $_SESSION['numdocumento'] = $numdocumento;
            echo "Perfil actualizado correctamente";
        } catch (Throwable $error) {
            if ($archivoNuevo && is_file($archivoNuevo)) {
                unlink($archivoNuevo);
            }
            responderErrorOperacion($error);
        }
        break;

    case 'cambiarClave':
        verificarCsrf();
        $claveActual = is_string($_POST['claveActual'] ?? null) ? $_POST['claveActual'] : '';
        $claveNueva = is_string($_POST['claveNueva'] ?? null) ? $_POST['claveNueva'] : '';
        $rspta = $perfil->cambiarClave($idusuario, $claveActual, $claveNueva);
        echo $rspta ? "Contraseña actualizada correctamente" : "La contraseña actual es incorrecta";
        break;
}
