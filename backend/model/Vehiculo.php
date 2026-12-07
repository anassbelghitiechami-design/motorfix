<?php

require_once __DIR__ . '/Conexion.php';

class Vehiculo
{
    private $pdo;

    private $matricula;
    private $id_cliente;
    private $marca;
    private $modelo;
    private $anio;

    public function __construct($matricula = null, $id_cliente = null, $marca = null, $modelo = null, $anio = null)
    {
        $this->pdo = Conexion::getInstance()->getConexion();
        $this->matricula = $matricula;
        $this->id_cliente = $id_cliente;
        $this->marca = $marca;
        $this->modelo = $modelo;
        $this->anio = $anio;
    }

    function insertVehiculo()
    {
        $sql = "INSERT INTO vehiculo (matricula, id_cliente, marca, modelo, anio)
                VALUES (:matricula, :id_cliente, :marca, :modelo, :anio)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':matricula', $this->matricula, PDO::PARAM_STR);
        $stmt->bindParam(':id_cliente', $this->id_cliente, PDO::PARAM_INT);
        $stmt->bindParam(':marca', $this->marca, PDO::PARAM_STR);
        $stmt->bindParam(':modelo', $this->modelo, PDO::PARAM_STR);
        $stmt->bindParam(':anio', $this->anio, PDO::PARAM_INT);
        $stmt->execute();
    }

    // Devuelve los datos del vehículo o false si no existe
    function getVehiculo()
    {
        $sql = "SELECT matricula, id_cliente, marca, modelo, anio FROM vehiculo WHERE matricula = :matricula";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':matricula', $this->matricula, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila;
    }

    // Devuelve todos los vehículos del cliente del objeto (array vacío si no tiene)
    function getVehiculosCliente()
    {
        $sql = "SELECT matricula, id_cliente, marca, modelo, anio FROM vehiculo WHERE id_cliente = :id_cliente ORDER BY matricula";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':id_cliente', $this->id_cliente, PDO::PARAM_INT);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $filas;
    }

    // Devuelve todos los vehículos del taller con el nombre de su dueño (para la oficina)
    function getVehiculos()
    {
        $sql = "SELECT v.matricula, v.id_cliente, v.marca, v.modelo, v.anio, u.nombre AS cliente
                FROM vehiculo v
                JOIN usuario u ON u.id_usuario = v.id_cliente
                ORDER BY u.nombre, v.matricula";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $filas;
    }

    // Paginador y filtros (Sprint 7): una página de vehículos para la tabla de la oficina,
    // buscando por matrícula y por DNI del dueño con LIKE '%texto%' (vacío = todos).
    // LIMIT = cuántas filas como mucho, OFFSET = cuántas se salta desde el principio
    function getVehiculosPagina($dni, $matricula, $desde, $porPagina)
    {
        $sql = "SELECT v.matricula, v.id_cliente, v.marca, v.modelo, v.anio, u.nombre AS cliente, cl.dni
                FROM vehiculo v
                JOIN usuario u ON u.id_usuario = v.id_cliente
                JOIN cliente cl ON cl.id_usuario = v.id_cliente
                WHERE cl.dni LIKE :dni AND v.matricula LIKE :matricula
                ORDER BY u.nombre, v.matricula
                LIMIT :porPagina OFFSET :desde";
        $stmt = $this->pdo->prepare($sql);
        $textoDni = "%" . $dni . "%";
        $textoMatricula = "%" . $matricula . "%";
        $stmt->bindParam(':dni', $textoDni, PDO::PARAM_STR);
        $stmt->bindParam(':matricula', $textoMatricula, PDO::PARAM_STR);
        // LIMIT y OFFSET tienen que ir como numero (PARAM_INT); si no, PDO los pone entre comillas y da error
        $stmt->bindParam(':porPagina', $porPagina, PDO::PARAM_INT);
        $stmt->bindParam(':desde', $desde, PDO::PARAM_INT);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $filas;
    }

    // Paginador (Sprint 7): cuántos vehículos cumplen los filtros, para saber cuántas páginas salen
    function contarVehiculos($dni, $matricula)
    {
        $sql = "SELECT COUNT(*) AS total
                FROM vehiculo v
                JOIN cliente cl ON cl.id_usuario = v.id_cliente
                WHERE cl.dni LIKE :dni AND v.matricula LIKE :matricula";
        $stmt = $this->pdo->prepare($sql);
        $textoDni = "%" . $dni . "%";
        $textoMatricula = "%" . $matricula . "%";
        $stmt->bindParam(':dni', $textoDni, PDO::PARAM_STR);
        $stmt->bindParam(':matricula', $textoMatricula, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int) $fila["total"];
    }

    function updateVehiculo()
    {
        $sql = "UPDATE vehiculo SET id_cliente = :id_cliente, marca = :marca, modelo = :modelo, anio = :anio
                WHERE matricula = :matricula";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':id_cliente', $this->id_cliente, PDO::PARAM_INT);
        $stmt->bindParam(':marca', $this->marca, PDO::PARAM_STR);
        $stmt->bindParam(':modelo', $this->modelo, PDO::PARAM_STR);
        $stmt->bindParam(':anio', $this->anio, PDO::PARAM_INT);
        $stmt->bindParam(':matricula', $this->matricula, PDO::PARAM_STR);
        $stmt->execute();
    }

    function deleteVehiculo()
    {
        $sql = "DELETE FROM vehiculo WHERE matricula = :matricula";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':matricula', $this->matricula, PDO::PARAM_STR);
        $stmt->execute();
    }
}
