<?php
require_once "../config/auth.php";
iniciarSesionSegura();
require_once "../modelos/Perfil.php";

// Verificar si el usuario está logueado
requiereAutenticacion();

$perfil = new Perfil();
$idusuario = $_SESSION['idusuario'];

$nombre = isset($_POST["nombre"]) ? limpiarCadena($_POST["nombre"]) : "";
$apellidopaterno = isset($_POST["apellidopaterno"]) ? limpiarCadena($_POST["apellidopaterno"]) : "";
$apellidomaterno = isset($_POST["apellidomaterno"]) ? limpiarCadena($_POST["apellidomaterno"]) : "";
$direccion = isset($_POST["direccion"]) ? limpiarCadena($_POST["direccion"]) : "";
$telefono = isset($_POST["telefono"]) ? limpiarCadena($_POST["telefono"]) : "";
$correo = isset($_POST["correo"]) ? limpiarCadena($_POST["correo"]) : "";
$claveActual = is_string($_POST['claveActual'] ?? null) ? $_POST['claveActual'] : '';
$claveNueva = is_string($_POST['claveNueva'] ?? null) ? $_POST['claveNueva'] : '';
$imagen = isset($_POST["imagen"]) ? limpiarCadena($_POST["imagen"]) : "";

switch ($_GET["op"]) {
    case 'obtener':
        $rspta = $perfil->obtenerPerfil($idusuario);
        echo json_encode($rspta);
        break;

    case 'actualizar':
        verificarCsrf();
        require_once "../config/documento.php";
        require_once "../modelos/Usuario.php";
        $tipodocumento = trim((string) filter_input(INPUT_POST, 'tipodocumento'));
        $numdocumento = trim((string) filter_input(INPUT_POST, 'numdocumento'));
        $actual = $perfil->obtenerPerfil($idusuario);
        try {
            $numdocumento = prepararDocumento($tipodocumento, $numdocumento, $actual);
            if ($numdocumento !== ($actual['numdocumento'] ?? null) && Usuario::documentoEnUso($numdocumento, (int) $idusuario)) {
                throw new DomainException('El número de documento ya está registrado para otro usuario.');
            }
        } catch (DomainException $error) {
            http_response_code(422);
            echo $error->getMessage();
            break;
        }
        if (!file_exists($_FILES['imagen']['tmp_name']) || !is_uploaded_file($_FILES['imagen']['tmp_name'])) {
            $imagen = limpiarCadena($_POST["imagenactual"]);
        } else {
            $tipos_permitidos = ["image/jpeg" => "jpg", "image/png" => "png"];
            $info = getimagesize($_FILES["imagen"]["tmp_name"]);
            if ($info !== false && isset($tipos_permitidos[$info['mime']])) {
                $imagen = round(microtime(true)) . '.' . $tipos_permitidos[$info['mime']];
                move_uploaded_file($_FILES["imagen"]["tmp_name"], "../files/usuarios/" . $imagen);
            }
        }

        $rspta = $perfil->actualizarPerfil(
            $idusuario,
            $nombre,
            $apellidopaterno,
            $apellidomaterno,
            limpiarCadena($tipodocumento),
            limpiarCadena($numdocumento),
            $direccion,
            $telefono,
            $correo,
            $imagen
        );

        // Actualizar datos de sesión
        if ($rspta) {
            $_SESSION['nombre'] = $nombre;
            $_SESSION['apellidopaterno'] = $apellidopaterno;
            $_SESSION['apellidomaterno'] = $apellidomaterno;
            $_SESSION['imagen'] = $imagen;
            $_SESSION['numdocumento'] = $numdocumento;
        }

        echo $rspta ? "Perfil actualizado correctamente" : "No se pudo actualizar el perfil";
        break;

    case 'cambiarClave':
        verificarCsrf();
        $rspta = $perfil->cambiarClave($idusuario, $claveActual, $claveNueva);
        echo $rspta ? "Contraseña actualizada correctamente" : "La contraseña actual es incorrecta";
        break;
}
