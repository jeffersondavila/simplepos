<?php
require_once "../config/auth.php";
requireAuth();
require_once "../modelos/Persona.php";
require_once "../config/Conexion.php";
require_once "../config/documento.php";

$persona = new Persona();

$idpersona = isset($_POST["idpersona"]) ? limpiarCadena($_POST["idpersona"]) : "";
$tipopersona = isset($_POST["tipopersona"]) ? limpiarCadena($_POST["tipopersona"]) : "";
$nombre = isset($_POST["nombre"]) ? limpiarCadena($_POST["nombre"]) : "";
$apellidopaterno = isset($_POST["apellidopaterno"]) ? limpiarCadena($_POST["apellidopaterno"]) : "";
$apellidomaterno = isset($_POST["apellidomaterno"]) ? limpiarCadena($_POST["apellidomaterno"]) : null;
$direccion = isset($_POST["direccion"]) ? limpiarCadena($_POST["direccion"]) : "";
$telefono = isset($_POST["telefono"]) ? limpiarCadena($_POST["telefono"]) : "";
$email = isset($_POST["email"]) ? limpiarCadena($_POST["email"]) : "";

switch ($_GET["op"]) {
    case 'guardaryeditar':
        requerirAlgunPermiso(['ventas', 'compras']);
        verificarCsrf();
        $tipo = trim((string) filter_input(INPUT_POST, 'tipodocumento'));
        $numero = trim((string) filter_input(INPUT_POST, 'numdocumento'));
        $actual = $idpersona ? $persona->mostrar((int) $idpersona) : null;
        $esCliente = $tipopersona === 'Cliente';
        try {
            $numdocumento = limpiarCadena(prepararDocumento(
                $tipo,
                $numero,
                $actual,
                admiteConsumidorFinal: $esCliente,
                documentoOpcional: $tipopersona === 'Proveedor'
            ));
        } catch (DomainException $error) {
            http_response_code(422);
            echo $error->getMessage();
            break;
        }
        $tipodocumento = limpiarCadena($tipo);
        $esConsumidorFinal = $esCliente && $tipo === 'CF';
        if ($numdocumento !== '' && !$esConsumidorFinal && $persona->verificarDocumento($numdocumento, $idpersona)->num_rows > 0) {
            echo "El número de documento ya está registrado";
        } else {
            // Verificar si el correo ya existe (solo si no está vacío)
            if (!empty($email)) {
                $email_existe = $persona->verificarEmail($email, $idpersona);
                if ($email_existe && $email_existe->num_rows > 0) {
                    echo "El correo electrónico ya está registrado";
                    exit;
                }
            }

            if (empty($idpersona)) {
                $rspta = $persona->insertar($tipopersona, $nombre, $apellidopaterno, $apellidomaterno, $tipodocumento, $numdocumento, $direccion, $telefono, $email);
                echo $rspta ? "Datos registrados correctamente" : "No se pudo registrar los datos";
            } else {
                $rspta = $persona->editar($idpersona, $tipopersona, $nombre, $apellidopaterno, $apellidomaterno, $tipodocumento, $numdocumento, $direccion, $telefono, $email);
                echo $rspta ? "Datos actualizados correctamente" : "No se pudo actualizar los datos";
            }
        }
        break;

    case 'desactivar':
        requerirAlgunPermiso(['ventas', 'compras']);
        verificarCsrf();
        $rspta = $persona->desactivar((int) $idpersona);
        echo $rspta ? "Persona desactivada correctamente" : "No se pudo desactivar a la persona";
        break;

    case 'activar':
        requerirAlgunPermiso(['ventas', 'compras']);
        verificarCsrf();
        $rspta = $persona->activar((int) $idpersona);
        echo $rspta ? "Persona activada correctamente" : "No se pudo activar a la persona";
        break;

    case 'mostrar':
        requerirAlgunPermiso(['ventas', 'compras']);
        $rspta = $persona->mostrar((int) $idpersona);
        echo json_encode($rspta);
        break;

    case 'listarp':
        requerirAlgunPermiso(['ventas', 'compras']);
        $rspta = $persona->listarp(false);
        $data = array();

        while ($reg = $rspta->fetch_object()) {
            $data[] = array(
                "0" => '<button class="btn btn-warning btn-xs" onclick="mostrar(' . $reg->idpersona . ')"><i class="fa fa-pencil"></i></button> ' .
                    ($reg->estado == 1 ?
                        '<button class="btn btn-danger btn-xs" onclick="desactivar(' . $reg->idpersona . ')"><i class="fa fa-close"></i></button>' :
                        '<button class="btn btn-primary btn-xs" onclick="activar(' . $reg->idpersona . ')"><i class="fa fa-check"></i></button>'),
                "1" => htmlspecialchars($reg->nombre . ' ' . $reg->apellidopaterno . ' ' . $reg->apellidomaterno),
                "2" => htmlspecialchars($reg->tipodocumento),
                "3" => htmlspecialchars($reg->numdocumento),
                "4" => htmlspecialchars($reg->telefono ?? ''),
                "5" => htmlspecialchars($reg->email ?? ''),
                "6" => ($reg->estado == 1) ? '<span class="label bg-green">Activado</span>' : '<span class="label bg-red">Desactivado</span>'
            );
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );
        echo json_encode($results);
        break;

    case 'listarc':
        requerirAlgunPermiso(['ventas', 'compras']);
        $rspta = $persona->listarc(false);
        $data = array();

        while ($reg = $rspta->fetch_object()) {
            $data[] = array(
                "0" => '<button class="btn btn-warning btn-xs" onclick="mostrar(' . $reg->idpersona . ')"><i class="fa fa-pencil"></i></button> ' .
                    ($reg->estado == 1 ?
                        '<button class="btn btn-danger btn-xs" onclick="desactivar(' . $reg->idpersona . ')"><i class="fa fa-close"></i></button>' :
                        '<button class="btn btn-primary btn-xs" onclick="activar(' . $reg->idpersona . ')"><i class="fa fa-check"></i></button>'),
                "1" => htmlspecialchars($reg->nombre . ' ' . $reg->apellidopaterno . ' ' . $reg->apellidomaterno),
                "2" => htmlspecialchars($reg->tipodocumento),
                "3" => htmlspecialchars($reg->numdocumento),
                "4" => htmlspecialchars($reg->telefono ?? ''),
                "5" => htmlspecialchars($reg->email ?? ''),
                "6" => ($reg->estado == 1) ? '<span class="label bg-green">Activado</span>' : '<span class="label bg-red">Desactivado</span>'
            );
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );
        echo json_encode($results);
        break;
}
