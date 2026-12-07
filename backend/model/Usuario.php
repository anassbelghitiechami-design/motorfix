<?php

require_once __DIR__ . '/Conexion.php';

class Usuario
{
    private $pdo;

    private $id_usuario;
    private $email;
    private $password;   // siempre se guarda el hash BCrypt, nunca el texto plano
    private $nombre;
    private $rol;
    private $auth_key;

    // Para un usuario nuevo se pasa la contraseña en texto plano y se cifra aquí
    public function __construct($email = null, $passwordPlano = null, $nombre = null, $rol = 'cliente', $id_usuario = null)
    {
        $this->pdo = Conexion::getInstance()->getConexion();
        $this->id_usuario = $id_usuario;
        $this->email = $email;
        $this->nombre = $nombre;
        $this->rol = $rol;

        if ($passwordPlano !== null) {
            $this->password = password_hash($passwordPlano, PASSWORD_BCRYPT);
        }
    }

    function getIdUsuario()
    {
        return $this->id_usuario;
    }

    // Inserta el usuario y guarda en el objeto el id generado
    function insertUsuario()
    {
        $sql = "INSERT INTO usuario (email, password, nombre, rol, auth_key)
                VALUES (:email, :password, :nombre, :rol, :auth_key)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':email', $this->email, PDO::PARAM_STR);
        $stmt->bindParam(':password', $this->password, PDO::PARAM_STR);
        $stmt->bindParam(':nombre', $this->nombre, PDO::PARAM_STR);
        $stmt->bindParam(':rol', $this->rol, PDO::PARAM_STR);
        $stmt->bindParam(':auth_key', $this->auth_key, PDO::PARAM_STR);
        $stmt->execute();

        $this->id_usuario = (int) $this->pdo->lastInsertId();
    }

    // Devuelve los datos del usuario (sin la contraseña ni el token) o false si no existe
    function getUsuario()
    {
        $sql = "SELECT id_usuario, email, nombre, rol FROM usuario WHERE id_usuario = :id_usuario";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':id_usuario', $this->id_usuario, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return $fila;
    }

    // Devuelve los mecánicos (id y nombre) para el desplegable de la oficina
    // Se mira tambien el rol porque si el admin le quita el rol de mecanico su fila en mecanico se queda
    // (para no perder a quien hizo las reparaciones antiguas)
    function getMecanicos()
    {
        $sql = "SELECT u.id_usuario, u.nombre
                FROM usuario u
                JOIN mecanico m ON m.id_usuario = u.id_usuario
                WHERE u.rol = 'mecanico'
                ORDER BY u.nombre";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $filas;
    }

    // Devuelve todos los usuarios (sin la contraseña) para el panel del admin
    // LEFT JOIN para que salgan tambien los que no son mecanicos (a esos precio_hora les sale NULL)
    function getUsuarios()
    {
        $sql = "SELECT u.id_usuario, u.email, u.nombre, u.rol, m.precio_hora
                FROM usuario u
                LEFT JOIN mecanico m ON m.id_usuario = u.id_usuario
                ORDER BY u.rol, u.nombre";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $filas;
    }

    // Filtros (Sprint 7): el WHERE de la tabla de usuarios del admin. Lo usan getUsuariosPagina y contarUsuarios.
    // El buscador mira el nombre O el email con LIKE '%texto%' (vacío = todos). El rol solo si se ha elegido uno
    private function whereUsuarios($rol)
    {
        $where = "WHERE (u.nombre LIKE :nombre OR u.email LIKE :email)";
        if ($rol != "") {
            $where = $where . " AND u.rol = :rol";
        }
        return $where;
    }

    // Paginador (Sprint 7): una página de usuarios para la tabla del admin, con los filtros.
    // LIMIT = cuántas filas como mucho, OFFSET = cuántas se salta desde el principio
    function getUsuariosPagina($rol, $texto, $desde, $porPagina)
    {
        $sql = "SELECT u.id_usuario, u.email, u.nombre, u.rol, m.precio_hora
                FROM usuario u
                LEFT JOIN mecanico m ON m.id_usuario = u.id_usuario
                " . $this->whereUsuarios($rol) . "
                ORDER BY u.rol, u.nombre
                LIMIT :porPagina OFFSET :desde";
        $stmt = $this->pdo->prepare($sql);
        // el mismo texto se busca en el nombre y en el email (dos marcadores, uno para cada uno)
        $textoBuscar = "%" . $texto . "%";
        $stmt->bindParam(':nombre', $textoBuscar, PDO::PARAM_STR);
        $stmt->bindParam(':email', $textoBuscar, PDO::PARAM_STR);
        if ($rol != "") {
            $stmt->bindParam(':rol', $rol, PDO::PARAM_STR);
        }
        // LIMIT y OFFSET tienen que ir como numero (PARAM_INT); si no, PDO los pone entre comillas y da error
        $stmt->bindParam(':porPagina', $porPagina, PDO::PARAM_INT);
        $stmt->bindParam(':desde', $desde, PDO::PARAM_INT);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $filas;
    }

    // Paginador (Sprint 7): cuántos usuarios cumplen los filtros, para saber cuántas páginas salen
    function contarUsuarios($rol, $texto)
    {
        $sql = "SELECT COUNT(*) AS total FROM usuario u " . $this->whereUsuarios($rol);
        $stmt = $this->pdo->prepare($sql);
        $textoBuscar = "%" . $texto . "%";
        $stmt->bindParam(':nombre', $textoBuscar, PDO::PARAM_STR);
        $stmt->bindParam(':email', $textoBuscar, PDO::PARAM_STR);
        if ($rol != "") {
            $stmt->bindParam(':rol', $rol, PDO::PARAM_STR);
        }
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int) $fila["total"];
    }

    // Devuelve true si el usuario del objeto ya esta en la tabla mecanico
    function esMecanico()
    {
        $sql = "SELECT id_usuario FROM mecanico WHERE id_usuario = :id_usuario";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':id_usuario', $this->id_usuario, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fila) {
            return true;
        }
        return false;
    }

    // Da de alta al usuario del objeto en la tabla mecanico (especializacion de usuario)
    // precio_hora no se pone: la BD le da el DEFAULT (45.00) y luego el admin lo puede cambiar
    function insertMecanico()
    {
        $sql = "INSERT INTO mecanico (id_usuario) VALUES (:id_usuario)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':id_usuario', $this->id_usuario, PDO::PARAM_INT);
        $stmt->execute();
    }

    // Devuelve la tarifa por hora del mecanico del objeto (o false si no esta en la tabla mecanico)
    function getPrecioHora()
    {
        $sql = "SELECT precio_hora FROM mecanico WHERE id_usuario = :id_usuario";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':id_usuario', $this->id_usuario, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fila) {
            return $fila["precio_hora"];
        }
        return false;
    }

    // Cambia la tarifa por hora del mecanico del objeto (solo lo hace el admin)
    function updatePrecioHora($precio_hora)
    {
        $sql = "UPDATE mecanico SET precio_hora = :precio_hora WHERE id_usuario = :id_usuario";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':precio_hora', $precio_hora, PDO::PARAM_STR);
        $stmt->bindParam(':id_usuario', $this->id_usuario, PDO::PARAM_INT);
        $stmt->execute();
    }

    // Borra el usuario (si es cliente o mecánico, su fila en cliente/mecanico se borra en cascada)
    function deleteUsuario()
    {
        $sql = "DELETE FROM usuario WHERE id_usuario = :id_usuario";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':id_usuario', $this->id_usuario, PDO::PARAM_INT);
        $stmt->execute();
    }

    // Guarda en la base de datos los datos actuales del objeto (la contraseña no se toca)
    function updateUsuario()
    {
        $sql = "UPDATE usuario SET email = :email, nombre = :nombre, rol = :rol WHERE id_usuario = :id_usuario";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':email', $this->email, PDO::PARAM_STR);
        $stmt->bindParam(':nombre', $this->nombre, PDO::PARAM_STR);
        $stmt->bindParam(':rol', $this->rol, PDO::PARAM_STR);
        $stmt->bindParam(':id_usuario', $this->id_usuario, PDO::PARAM_INT);
        $stmt->execute();
    }

    // Comprueba el email del objeto con la contraseña en texto plano.
    // Devuelve los datos del usuario (sin la contraseña) o false si no coinciden
    //etsa funcion sirve ver si el usuario u contrasña q escriben son correctos
    function loginUsuario($passwordPlano)
    {
        $sql = "SELECT id_usuario, email, password, nombre, rol FROM usuario WHERE email = :email";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindParam(':email', $this->email, PDO::PARAM_STR);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($fila && password_verify($passwordPlano, $fila['password'])) { //Comprueba si la contraseña escrita corresponde al hash guardado. El hash no se descifra: se compara.
            unset($fila['password']);//borra el hash para   que no salga en el navegador
            return $fila;
        }
        return false;
    }
}
