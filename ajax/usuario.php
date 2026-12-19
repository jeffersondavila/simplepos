<?php
require_once "../config/auth.php";
iniciarSesionSegura();
require_once "../config/operaciones.php";
require_once "../modelos/Usuario.php";

const PERMISO_ESCRITORIO = 1;
const PERMISO_ALMACEN = 2;
const PERMISO_COMPRAS = 3;
const PERMISO_VENTAS = 4;
const PERMISO_ACCESO = 5;
const PERMISO_CONSULTAC = 6;
const PERMISO_CONSULTAV = 7;
const PERMISO_CONFIGURACION = 8;

$usuario = new Usuario();

$idusuario = filter_input(INPUT_POST, 'idusuario', FILTER_VALIDATE_INT) ?: 0;

switch ($_GET["op"]) {
    case 'guardaryeditar':
        requireAuth();
        requerirPermiso('acceso');
        verificarCsrf();
        require_once "../config/documento.php";
        require_once "../config/foto_usuario.php";
        $archivoNuevo = null;
        try {
            $actual = $idusuario ? $usuario->mostrar($idusuario) : null;
            if ($idusuario && !$actual) {
                throw new DomainException('El usuario no existe.');
            }
            $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
            if (!$idusuario && $clave === '') {
                throw new DomainException('Ingrese una contraseña para el nuevo usuario.');
            }
            $permisos = $_POST['permiso'] ?? [];
            if (!is_array($permisos)) {
                throw new DomainException('Seleccione únicamente permisos disponibles.');
            }
            $tipo = trim((string) filter_input(INPUT_POST, 'tipodocumento'));
            $numero = trim((string) filter_input(INPUT_POST, 'numdocumento'));
            $numero = prepararDocumento($tipo, $numero, $actual);
            if ($numero !== ($actual['numdocumento'] ?? null) && Usuario::documentoEnUso($numero, $idusuario)) {
                throw new DomainException('El número de documento ya está registrado para otro usuario.');
            }
            $clavehash = $clave === '' ? null : hashPassword($clave);
            $archivoNuevo = recibirFotoUsuario($_FILES['imagen'] ?? null);
            $datos = [
                trim((string) filter_input(INPUT_POST, 'nombre')),
                trim((string) filter_input(INPUT_POST, 'apellidopaterno')),
                trim((string) filter_input(INPUT_POST, 'apellidomaterno')),
                $tipo, $numero,
                trim((string) filter_input(INPUT_POST, 'direccion')),
                trim((string) filter_input(INPUT_POST, 'telefono')),
                trim((string) filter_input(INPUT_POST, 'correo')),
                trim((string) filter_input(INPUT_POST, 'cargo')),
                $clavehash, $archivoNuevo === null ? null : basename($archivoNuevo), $permisos,
            ];
            if ($idusuario) {
                $usuario->editar($idusuario, ...$datos);
                echo "Usuario actualizado correctamente";
            } else {
                $usuario->insertar(...$datos);
                echo "Usuario registrado correctamente";
            }
        } catch (Throwable $error) {
            if ($archivoNuevo && is_file($archivoNuevo)) {
                unlink($archivoNuevo);
            }
            responderErrorOperacion($error);
        }
        break;

    case 'desactivar':
        requireAuth();
        requerirPermiso('acceso');
        verificarCsrf();
        $rspta = $usuario->desactivar((int) $idusuario);
        echo $rspta ? "Usuario desactivado correctamente" : "No se pudo desactivar el usuario";
        break;

    case 'activar':
        requireAuth();
        requerirPermiso('acceso');
        verificarCsrf();
        $rspta = $usuario->activar((int) $idusuario);
        echo $rspta ? "Usuario activado correctamente" : "No se pudo activar el usuario";
        break;

    case 'mostrar':
        requireAuth();
        requerirPermiso('acceso');
        $rspta = $usuario->mostrar((int) $idusuario);
        // Nunca exponer el hash de contraseña al cliente
        if (is_array($rspta)) unset($rspta['clave']);
        echo json_encode($rspta);
        break;

    case 'listar':
        requireAuth();
        requerirPermiso('acceso');
        $rspta = $usuario->listar();
        $data = array();

        while ($reg = $rspta->fetch_object()) {
            $data[] = array(
                "0" => ($reg->estado) ? '<button class="btn btn-warning btn-xs" onclick="mostrar(' . $reg->idusuario . ')"><i class="fa fa-pencil"></i></button>' . ' ' . '<button class="btn btn-danger btn-xs" onclick="desactivar(' . $reg->idusuario . ')"><i class="fa fa-close"></i></button>' : '<button class="btn btn-warning btn-xs" onclick="mostrar(' . $reg->idusuario . ')"><i class="fa fa-pencil"></i></button>' . ' ' . '<button class="btn btn-primary btn-xs" onclick="activar(' . $reg->idusuario . ')"><i class="fa fa-check"></i></button>',
                "1" => htmlspecialchars($reg->nombre . ' ' . $reg->apellidopaterno . ' ' . $reg->apellidomaterno),
                "2" => htmlspecialchars($reg->tipodocumento),
                "3" => htmlspecialchars($reg->numdocumento),
                "4" => htmlspecialchars($reg->telefono ?? ''),
                "5" => htmlspecialchars($reg->correo ?? ''),
                "6" => htmlspecialchars($reg->cargo ?? ''),
                "7" => "<img src='".(!empty($reg->imagen) ? '../files/usuarios/'.htmlspecialchars($reg->imagen) : '../public/img/avatar.png')."' height='50px' width='50px'>",
                "8" => ($reg->estado) ? '<span class="label bg-green">Activado</span>' : '<span class="label bg-red">Desactivado</span>'
            );
        }

        $results = array(
            "sEcho" => 1, //info para datatables
            "iTotalRecords" => count($data), //enviamos el total de registros al datatable
            "iTotalDisplayRecords" => count($data), //enviamos el total de registros a visualizar
            "aaData" => $data
        );
        echo json_encode($results);
        break;

    case 'permisos':
        requireAuth();
        requerirPermiso('acceso');
        require_once "../modelos/Permiso.php";
        $permiso = new Permiso();
        $rspta = $permiso->listar();

        $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
        $marcados = $usuario->listarmarcados($id);
        $valores = array();

        while ($per = $marcados->fetch_object()) {
            array_push($valores, $per->idpermiso);
        }

        while ($reg = $rspta->fetch_object()) {
            if ((int) $reg->estado !== 1) {
                continue;
            }
            $sw = in_array($reg->idpermiso, $valores) ? 'checked' : '';
            echo '<li><input type="checkbox" ' . $sw . ' name="permiso[]" value="' . $reg->idpermiso . '">' . htmlspecialchars($reg->nombre) . '</li>';
        }
        break;

    case 'verificar':
        require_once "../config/documento.php";
        $numdocumentoa = is_string($_POST['numdocumentoa'] ?? null) ? trim($_POST['numdocumentoa']) : '';
        $clavea = $_POST['clavea'] ?? '';

        $rspta = $usuario->verificar($numdocumentoa);
        $fetch = $rspta->fetch_object();
        $cui = cuiSinEspacios($numdocumentoa);
        if (!$fetch && $cui !== null && $cui !== $numdocumentoa) {
            $fetch = $usuario->verificar($cui, true)->fetch_object();
        }

        if (!$fetch || !is_string($clavea) || !verifyPassword($clavea, $fetch->clave)) {
            echo 'null';
            break;
        }
        if ((int) $fetch->estado !== 1) {
            echo json_encode(['estado' => '0']);
            break;
        }

        // Migración: si el hash aún es SHA256 legacy, re-hasheamos con password_hash
        if (passwordRequiereRehash($fetch->clave)) {
            $usuario->actualizarClaveHash((int) $fetch->idusuario, hashPassword($clavea));
        }

        // Mitiga fijación de sesión: nuevo ID antes de crear la sesión autenticada
        regenerarSesion();

        $_SESSION['idusuario'] = $fetch->idusuario;
        $_SESSION['nombre'] = $fetch->nombre;
        $_SESSION['apellidopaterno'] = $fetch->apellidopaterno;
        $_SESSION['apellidomaterno'] = $fetch->apellidomaterno;
        $_SESSION['imagen'] = $fetch->imagen;
        $_SESSION['numdocumento'] = $fetch->numdocumento;
        $_SESSION['cargo'] = $fetch->cargo;
        $_SESSION['estado'] = $fetch->estado;

        // Generamos el token CSRF de esta sesión autenticada
        csrfToken();

        // Obtenemos los permisos
        $marcados = $usuario->listarmarcados($fetch->idusuario);
        $valores = array();

        while ($per = $marcados->fetch_object()) {
            array_push($valores, $per->idpermiso);
        }

        // Determinamos los accesos
        $_SESSION['escritorio'] = in_array(PERMISO_ESCRITORIO, $valores) ? 1 : 0;
        $_SESSION['almacen'] = in_array(PERMISO_ALMACEN, $valores) ? 1 : 0;
        $_SESSION['compras'] = in_array(PERMISO_COMPRAS, $valores) ? 1 : 0;
        $_SESSION['ventas'] = in_array(PERMISO_VENTAS, $valores) ? 1 : 0;
        $_SESSION['acceso'] = in_array(PERMISO_ACCESO, $valores) ? 1 : 0;
        $_SESSION['consultac'] = in_array(PERMISO_CONSULTAC, $valores) ? 1 : 0;
        $_SESSION['consultav'] = in_array(PERMISO_CONSULTAV, $valores) ? 1 : 0;
        $_SESSION['configuracion'] = in_array(PERMISO_CONFIGURACION, $valores) ? 1 : 0;
        // Nunca exponer el hash de contraseña en la respuesta del login
        unset($fetch->clave);
        echo json_encode($fetch);
        break;


    case 'salir':
        session_unset();
        session_destroy();
        header("Location: ../index.php");
        break;
}
