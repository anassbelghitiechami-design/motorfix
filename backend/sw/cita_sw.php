<?php
require_once __DIR__ . '/../model/Cita.php';
require_once __DIR__ . '/../model/Vehiculo.php';
require_once __DIR__ . '/control_acceso.php';


comprobarAcceso(["cliente"]);

//Indicar que es una respuesta JSON, es decir, para que la web reconozca el archivo como un JSON
header("Content-Type: application/json; charset=UTF-8");

// Obtener el contenido del cuerpo de la petición
$contenidoJSON = file_get_contents('php://input');

// Decodificar el JSON a un array asociativo (true)
$request = json_decode($contenidoJSON, true);

//todo lo de arriba para recoger valores

$success = true;
$msg = "";
$data = [];

//el cliente siempre es el que ha hecho login
$id_cliente = $_SESSION["id_usuario"];

switch ($request["action"]){
    case "listar":
        $cita = new Cita();
        $data = $cita->getCitasCliente($id_cliente);
        $msg = "Citas obtenidas correctamente";
        break;

    case "solicitar":
        $nueva["matricula"]= $request["data"]["matricula"];
        $nueva["fecha"]= $request["data"]["fecha"];
        $nueva["hora"]= $request["data"]["hora"];
        $nueva["tipo_servicio"]= $request["data"]["tipo_servicio"];
        $nueva["motivo"]= trim($request["data"]["motivo"]);

        if ($nueva["matricula"] == "" || $nueva["fecha"] == "" || $nueva["hora"] == "") {
            $success = false;
            $msg = "Elige el vehiculo, la fecha y la hora";
            break;
        }

        //la fecha y la hora se juntan en un DATETIME: 2026-11-20 09:30:00
        $nueva["fecha_hora"] = $nueva["fecha"] . " " . $nueva["hora"] . ":00";

        //strtotime pasa la fecha a segundos para poder compararla con la hora actual (time())
        if (strtotime($nueva["fecha_hora"]) < time()) {
            $success = false;
            $msg = "La cita tiene que ser para una fecha y hora futuras";
            break;
        }

        //Correccion de errores (Sprint 6): antes se podia pedir cita para el año 2099.
        //Como mucho se puede pedir con 3 meses de antelacion (strtotime("+3 months") es la fecha de dentro de 3 meses)
        if (strtotime($nueva["fecha_hora"]) > strtotime("+3 months")) {
            $success = false;
            $msg = "Solo se puede pedir cita para los proximos 3 meses";
            break;
        }

        //Esto lo añadi en la correccion de errores (Sprint 6): antes se podia pedir cita un domingo a las 3 de la mañana,
        //solo se miraba que la fecha fuera futura. El taller abre de lunes a viernes de 8:00 a 18:00
        //date("N") devuelve el dia de la semana: 1 = lunes ... 6 = sabado, 7 = domingo
        $diaSemana = date("N", strtotime($nueva["fecha_hora"]));
        if ($diaSemana >= 6) {
            $success = false;
            $msg = "El taller solo abre de lunes a viernes";
            break;
        }

        //Tambien de la correccion de errores (Sprint 6): los festivos nacionales de fecha fija no se puede pedir cita.
        //Van como "mes-dia" para que valgan para cualquier año. Semana Santa y los festivos locales cambian cada año
        //y no estan (para eso haria falta una tabla de festivos que rellenara el admin)
        $festivos = ["01-01", "01-06", "05-01", "08-15", "10-12", "11-01", "12-06", "12-08", "12-25"];
        if (in_array(date("m-d", strtotime($nueva["fecha_hora"])), $festivos)) {
            $success = false;
            $msg = "Ese dia es festivo y el taller esta cerrado";
            break;
        }

        //la hora viene como "09:30", y al tener siempre 2 cifras se puede comparar como texto
        if ($nueva["hora"] < "08:00" || $nueva["hora"] >= "18:00") {
            $success = false;
            $msg = "El horario del taller es de 8:00 a 18:00";
            break;
        }

        //el tipo de servicio tiene que ser uno de los del formulario (in_array busca un valor dentro de un array)
        $servicios = ["Revisión", "Avería", "Neumáticos", "Pre-ITV"];
        if (!in_array($nueva["tipo_servicio"], $servicios)) {
            $success = false;
            $msg = "Ese tipo de servicio no existe";
            break;
        }

        //comprobamos que el vehiculo es del cliente que pide la cita
        $vehiculo = new Vehiculo($nueva["matricula"]);
        $obtenido = $vehiculo->getVehiculo();

        if (!$obtenido || $obtenido["id_cliente"] != $id_cliente) {
            $success = false;
            $msg = "Ese vehiculo no existe o no es tuyo";
            break;
        }

        //Correccion de errores (Sprint 6): antes un mismo coche podia tener varias citas abiertas a la vez.
        //Si ya tiene una pendiente, confirmada o en el taller, no se puede pedir otra
        $cita = new Cita();
        $tieneAbierta = false;
        foreach ($cita->getCitasCliente($id_cliente) as $fila) {
            if ($fila["matricula"] == $nueva["matricula"] &&
                ($fila["estado"] == "pendiente" || $fila["estado"] == "confirmada" || $fila["estado"] == "en_curso")) {
                $tieneAbierta = true;
            }
        }

        if ($tieneAbierta) {
            $success = false;
            $msg = "Este vehiculo ya tiene una cita abierta. Espera a que termine o cancelala";
            break;
        }

        //la cita empieza en estado pendiente hasta que la oficina la valide
        $cita = new Cita(null, $nueva["matricula"], $nueva["fecha_hora"], $nueva["tipo_servicio"], $nueva["motivo"]);

        try {
            $cita->insertCita();
            $nueva["id_cita"] = $cita->getIdCita();
            $nueva["estado"] = "pendiente";
            $data = $nueva;
            $msg = "Cita solicitada correctamente. La oficina la revisará pronto";
        } catch (PDOException $e) {
            error_log("Error al solicitar cita: " . $e->getMessage());
            $success = false;
            $msg = "Error al solicitar la cita";
        }
        break;

    case "cancelar":
        //Correccion de errores (Sprint 6): el cliente no podia anular una cita, solo la oficina rechazarla.
        //Solo se pueden cancelar las pendientes: una confirmada ya tiene mecanico asignado y hay que llamar al taller
        $cita = new Cita($request["data"]["id_cita"]);
        $obtenido = $cita->getCita();

        //comprobamos que la cita es de un coche de este cliente
        $esSuya = false;
        if ($obtenido) {
            $vehiculo = new Vehiculo($obtenido["matricula"]);
            $coche = $vehiculo->getVehiculo();
            if ($coche && $coche["id_cliente"] == $id_cliente) {
                $esSuya = true;
            }
        }

        if (!$esSuya) {
            $success = false;
            $msg = "Esa cita no existe o no es tuya";
            break;
        }

        if ($obtenido["estado"] != "pendiente") {
            $success = false;
            $msg = "Solo se pueden cancelar las citas pendientes. Si ya esta confirmada llama al taller";
            break;
        }

        //una cita pendiente no tiene piezas ni factura, asi que se puede borrar
        $cita->deleteCita();
        $msg = "Cita cancelada";
        break;

    default:
        $success = false;
        $msg = "Accion no soportada";
}

$arrSalida = [
    "success" => $success,
    "data" => $data,
    "msg" => $msg
];

echo json_encode($arrSalida); //json_encode convierte un array a JSON, y al poner echo escribimos el array por completo en JSON.
