-- =====================================================================
-- MotorFix · Base de datos
-- Paso a tablas del diagrama EER (docs/diagrama-er.svg)
-- MySQL / MariaDB (XAMPP) · utf8mb4
-- =====================================================================

DROP DATABASE IF EXISTS motorfix;
CREATE DATABASE motorfix CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci;
USE motorfix;

-- ---------------------------------------------------------------------
-- USUARIO (supertipo)
-- Generalización T,D -> el atributo rol indica el único subtipo.
-- ADMINISTRADOR y OFICINA no tienen atributos ni relaciones propias,
-- así que no necesitan tabla: basta con el rol.
-- ---------------------------------------------------------------------
CREATE TABLE usuario (
    id_usuario  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(120) NOT NULL,
    password    VARCHAR(255) NOT NULL,                 -- hash BCrypt
    nombre      VARCHAR(80)  NOT NULL,
    rol         ENUM('admin','oficina','mecanico','cliente') NOT NULL,
    auth_key    VARCHAR(64)  NULL,                     -- solo si se usa token
    CONSTRAINT uk_usuario_email    UNIQUE (email),
    CONSTRAINT uk_usuario_auth_key UNIQUE (auth_key)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CLIENTE (subtipo de USUARIO)
-- direccion es un atributo compuesto -> una columna por componente.
-- ---------------------------------------------------------------------
CREATE TABLE cliente (
    id_usuario  INT UNSIGNED PRIMARY KEY,
    dni         VARCHAR(9)   NOT NULL,
    telefono    VARCHAR(15)  NOT NULL,
    calle       VARCHAR(120) NULL,
    numero      VARCHAR(10)  NULL,
    cp          CHAR(5)      NULL,
    localidad   VARCHAR(80)  NULL,
    CONSTRAINT uk_cliente_dni UNIQUE (dni),
    CONSTRAINT fk_cliente_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuario (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- MECANICO (subtipo de USUARIO)
-- Atributo propio: precio_hora (tarifa que le pone el administrador).
-- También tiene la relación "atiende" con CITA.
-- Tenerlo como tabla garantiza que solo un mecánico puede atender citas.
-- ---------------------------------------------------------------------
CREATE TABLE mecanico (
    id_usuario  INT UNSIGNED PRIMARY KEY,
    precio_hora DECIMAL(8,2) NOT NULL DEFAULT 45.00,
    CONSTRAINT fk_mecanico_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuario (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- VEHICULO
-- tiene: CLIENTE (0-n) — VEHICULO (1-1, E) -> FK NOT NULL en vehiculo.
-- ---------------------------------------------------------------------
CREATE TABLE vehiculo (
    matricula   VARCHAR(10)  PRIMARY KEY,
    id_cliente  INT UNSIGNED NOT NULL,
    marca       VARCHAR(50)  NOT NULL,
    modelo      VARCHAR(50)  NOT NULL,
    anio        SMALLINT UNSIGNED NULL,
    CONSTRAINT fk_vehiculo_cliente FOREIGN KEY (id_cliente)
        REFERENCES cliente (id_usuario)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CITA
-- recibe:  VEHICULO (0-n) — CITA (1-1, E)  -> matricula NOT NULL
-- atiende: MECANICO (0-n) — CITA (0-1)     -> id_mecanico NULL
-- mano_obra es un atributo compuesto -> horas + precio_hora.
-- precio_hora se copia de la tarifa del mecánico al guardar las horas:
-- así, si el admin cambia la tarifa, las reparaciones antiguas no cambian.
-- ---------------------------------------------------------------------
CREATE TABLE cita (
    id_cita        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    matricula      VARCHAR(10)  NOT NULL,
    id_mecanico    INT UNSIGNED NULL,
    fecha_hora     DATETIME     NOT NULL,
    tipo_servicio  VARCHAR(40)  NULL,
    motivo         TEXT         NULL,
    estado         ENUM('pendiente','confirmada','rechazada','en_curso','finalizada')
                   NOT NULL DEFAULT 'pendiente',
    horas          DECIMAL(5,2) NULL,
    precio_hora    DECIMAL(8,2) NULL,
    CONSTRAINT fk_cita_vehiculo FOREIGN KEY (matricula)
        REFERENCES vehiculo (matricula)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_cita_mecanico FOREIGN KEY (id_mecanico)
        REFERENCES mecanico (id_usuario)
        ON DELETE SET NULL ON UPDATE CASCADE
    -- horas >= 0 y precio_hora >= 0 se validan en PHP: Sequel Pro se cierra
    -- al abrir tablas con CHECK.
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CITA_PIEZA
-- piezas es un atributo compuesto y multievaluado (n) de CITA
-- -> tabla propia. Una pieza no se repite dentro de la misma cita:
--    (id_cita, referencia) es UNIQUE. Se usa una clave simple porque
--    Sequel Pro falla con claves primarias compuestas.
-- ---------------------------------------------------------------------
CREATE TABLE cita_pieza (
    id_cita_pieza INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_cita      INT UNSIGNED NOT NULL,
    referencia   VARCHAR(30)  NOT NULL,
    descripcion  VARCHAR(120) NOT NULL,
    unidades     INT UNSIGNED NOT NULL,
    precio       DECIMAL(8,2) NOT NULL,
    CONSTRAINT uk_cita_pieza UNIQUE (id_cita, referencia),
    CONSTRAINT fk_cita_pieza_cita FOREIGN KEY (id_cita)
        REFERENCES cita (id_cita)
        ON DELETE CASCADE ON UPDATE CASCADE
    -- unidades > 0 y precio >= 0 se validan en PHP: Sequel Pro se cierra
    -- al abrir esta tabla si lleva estos CHECK.
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- FACTURA
-- genera: CITA (0-1) — FACTURA (1-1, E) -> id_cita NOT NULL y UNIQUE (1:1)
-- ---------------------------------------------------------------------
CREATE TABLE factura (
    numero          VARCHAR(12)   PRIMARY KEY,
    id_cita         INT UNSIGNED  NOT NULL,
    fecha           DATE          NOT NULL,
    base_imponible  DECIMAL(10,2) NOT NULL,
    iva_pct         DECIMAL(4,2)  NOT NULL DEFAULT 21.00,
    cuota_iva       DECIMAL(10,2) NOT NULL,
    total           DECIMAL(10,2) NOT NULL,
    CONSTRAINT uk_factura_cita UNIQUE (id_cita),
    CONSTRAINT fk_factura_cita FOREIGN KEY (id_cita)
        REFERENCES cita (id_cita)
        ON DELETE RESTRICT ON UPDATE CASCADE
    -- importes >= 0 y total = base_imponible + cuota_iva se validan en PHP:
    -- Sequel Pro se cierra al abrir esta tabla si lleva estos CHECK.
) ENGINE=InnoDB;

-- =====================================================================
-- DATOS DE PRUEBA
-- Todos los usuarios de prueba tienen la contraseña: Motorfix1234
-- (guardada como hash BCrypt, generado con password_hash()).
-- =====================================================================
SET @pass = '$2y$10$jH0T3vhsOO8KioJRvaGef.Ex7JhPo.7pILiVQFKDK9GkaAw5p8kpK';

INSERT INTO usuario (id_usuario, email, password, nombre, rol) VALUES
    (1, 'admin@motorfix.test',    @pass, 'Administrador', 'admin'),
    (2, 'oficina@motorfix.test',  @pass, 'Laura Oficina', 'oficina'),
    (3, 'mecanico@motorfix.test', @pass, 'Pedro Mecánico', 'mecanico'),
    (4, 'ana@motorfix.test',      @pass, 'Ana García',    'cliente'),
    (5, 'luis@motorfix.test',     @pass, 'Luis Pérez',    'cliente');

INSERT INTO mecanico (id_usuario, precio_hora) VALUES (3, 45.00);

INSERT INTO cliente (id_usuario, dni, telefono, calle, numero, cp, localidad) VALUES
    (4, '12345678A', '600111222', 'Calle Mayor', '10', '03201', 'Elche'),
    (5, '87654321B', '600333444', 'Av. Libertad', '25', '03202', 'Elche');

INSERT INTO vehiculo (matricula, id_cliente, marca, modelo, anio) VALUES
    ('1234KLM', 4, 'Seat',    'León',  2019),
    ('5678BCD', 4, 'Renault', 'Clio',  2016),
    ('9012FGH', 5, 'Ford',    'Focus', 2018);

INSERT INTO cita (id_cita, matricula, id_mecanico, fecha_hora, tipo_servicio, motivo, estado, horas, precio_hora) VALUES
    (1, '5678BCD', 3,    '2026-10-22 11:00:00', 'Revisión', 'Cambio de aceite',  'finalizada', 1.00, 45.00),
    (2, '1234KLM', NULL, '2026-10-28 09:30:00', 'Avería',   'Ruido al frenar',   'pendiente',  NULL, NULL),
    (3, '9012FGH', 3,    '2026-10-29 12:00:00', 'Avería',   'Cambio de embrague','confirmada', NULL, NULL);

INSERT INTO cita_pieza (id_cita, referencia, descripcion, unidades, precio) VALUES
    (1, 'ACE-5W30-5L', 'Aceite 5W30 (5 L)', 1, 38.50),
    (1, 'FIL-ACE-01',  'Filtro de aceite',  1,  9.90);

-- Factura de la cita 1: 45,00 (mano de obra) + 48,40 (piezas) = 93,40
INSERT INTO factura (numero, id_cita, fecha, base_imponible, iva_pct, cuota_iva, total) VALUES
    ('2026-0001', 1, '2026-10-22', 93.40, 21.00, 19.61, 113.01);

-- ---------------------------------------------------------------------
-- Más datos de prueba: 2 mecánicos, 10 clientes con coches de alta gama
-- y citas en todos los estados (al menos una por cliente).
-- ---------------------------------------------------------------------
INSERT INTO usuario (id_usuario, email, password, nombre, rol) VALUES
    (6, 'carlos@motorfix.test', @pass, 'Carlos Ruiz', 'mecanico'),
    (7, 'marta@motorfix.test', @pass, 'Marta Sánchez', 'mecanico'),
    (8, 'javier@motorfix.test', @pass, 'Javier Martínez', 'cliente'),
    (9, 'lucia@motorfix.test', @pass, 'Lucía Fernández', 'cliente'),
    (10, 'sergio@motorfix.test', @pass, 'Sergio López', 'cliente'),
    (11, 'elena@motorfix.test', @pass, 'Elena Gómez', 'cliente'),
    (12, 'david@motorfix.test', @pass, 'David Navarro', 'cliente'),
    (13, 'carmen@motorfix.test', @pass, 'Carmen Romero', 'cliente'),
    (14, 'pablo@motorfix.test', @pass, 'Pablo Torres', 'cliente'),
    (15, 'isabel@motorfix.test', @pass, 'Isabel Díaz', 'cliente'),
    (16, 'raul@motorfix.test', @pass, 'Raúl Moreno', 'cliente'),
    (17, 'sara@motorfix.test', @pass, 'Sara Jiménez', 'cliente');

-- cada mecánico con su tarifa por hora
INSERT INTO mecanico (id_usuario, precio_hora) VALUES
    (6, 50.00),
    (7, 55.00);

INSERT INTO cliente (id_usuario, dni, telefono, calle, numero, cp, localidad) VALUES
    (8, '21436587N', '611234567', 'Calle Reina Victoria', '14', '03201', 'Elche'),
    (9, '33219874P', '622345678', 'Av. de la Libertad', '88', '03205', 'Elche'),
    (10, '45872163C', '633456789', 'Calle Almórida', '3', '03203', 'Elche'),
    (11, '52147896L', '644567890', 'Paseo de la Estación', '21', '03202', 'Elche'),
    (12, '48963215X', '655678901', 'Calle Maestro Albéniz', '7', '03204', 'Elche'),
    (13, '29658741B', '666789012', 'Av. Maisonnave', '40', '03003', 'Alicante'),
    (14, '74125896R', '677890123', 'Calle Mayor', '52', '03300', 'Orihuela'),
    (15, '36985214H', '688901234', 'Calle Hospital', '12', '03201', 'Elche'),
    (16, '58741236H', '699012345', 'Av. Novelda', '105', '03205', 'Elche'),
    (17, '47852369H', '600123987', 'Calle Jorge Juan', '9', '03201', 'Elche');

INSERT INTO vehiculo (matricula, id_cliente, marca, modelo, anio) VALUES
    ('4521LTB', 8, 'BMW', 'Serie 5 530d', 2022),
    ('7788LJK', 8, 'Mercedes-Benz', 'GLE 350de', 2021),
    ('3149LNP', 9, 'Audi', 'A6 Avant', 2021),
    ('8062MFC', 10, 'Mercedes-Benz', 'Clase C 220d', 2023),
    ('1937LBR', 11, 'BMW', 'X5 xDrive45e', 2020),
    ('6620MBD', 12, 'Audi', 'Q7 50 TDI', 2022),
    ('2475KWS', 13, 'Mercedes-Benz', 'Clase E 300', 2019),
    ('9310MPG', 14, 'BMW', 'M4 Competition', 2023),
    ('5803MCH', 15, 'Audi', 'RS3 Sportback', 2022),
    ('3356LJT', 16, 'Porsche', 'Cayenne', 2021),
    ('7194LGN', 17, 'Mercedes-Benz', 'AMG GT', 2020);

-- las citas finalizadas guardan las horas y la tarifa del mecánico de ese día
INSERT INTO cita (id_cita, matricula, id_mecanico, fecha_hora, tipo_servicio, motivo, estado, horas, precio_hora) VALUES
    (4, '4521LTB', 6, '2026-11-03 09:00:00', 'Revisión', 'Revisión de los 60.000 km', 'finalizada', 1.50, 50.00),
    (5, '3149LNP', 7, '2026-11-10 10:30:00', 'Avería', 'Vibración al frenar', 'finalizada', 2.00, 55.00),
    (6, '2475KWS', 3, '2026-11-13 12:00:00', 'Pre-ITV', 'Revisión antes de pasar la ITV', 'finalizada', 1.00, 45.00),
    (7, '3356LJT', 7, '2026-11-18 08:30:00', 'Avería', 'Aviso de fallo en la suspensión neumática', 'finalizada', 3.00, 55.00),
    (8, '6620MBD', NULL, '2026-11-20 17:00:00', 'Avería', 'Pintar el paragolpes trasero (no hacemos chapa y pintura)', 'rechazada', NULL, NULL),
    (9, '7194LGN', 7, '2026-11-27 09:30:00', 'Revisión', 'Cambio de aceite y filtros', 'en_curso', NULL, NULL),
    (10, '1937LBR', 6, '2026-11-26 11:00:00', 'Avería', 'Testigo de motor encendido', 'en_curso', 1.00, 50.00),
    (11, '9310MPG', 3, '2026-12-01 11:30:00', 'Neumáticos', 'Cambiar los neumáticos traseros', 'confirmada', NULL, NULL),
    (12, '7788LJK', 7, '2026-12-02 10:00:00', 'Neumáticos', 'Cambio de los 4 neumáticos', 'confirmada', NULL, NULL),
    (13, '8062MFC', NULL, '2026-12-03 09:00:00', 'Pre-ITV', 'Le toca la primera ITV', 'pendiente', NULL, NULL),
    (14, '5803MCH', NULL, '2026-12-04 16:00:00', 'Revisión', 'Revisión anual', 'pendiente', NULL, NULL),
    (15, '7194LGN', NULL, '2026-12-10 12:30:00', 'Neumáticos', 'Presión baja en una rueda', 'pendiente', NULL, NULL);

INSERT INTO cita_pieza (id_cita, referencia, descripcion, unidades, precio) VALUES
    (4, 'ACE-5W30-7L', 'Aceite 5W30 LL-04 (7 L)', 1, 72.90),
    (4, 'FIL-ACE-BMW', 'Filtro de aceite', 1, 18.50),
    (4, 'FIL-AIR-BMW', 'Filtro de aire', 1, 34.90),
    (5, 'DIS-DEL-A6', 'Disco de freno delantero', 2, 89.00),
    (5, 'PAS-DEL-A6', 'Juego de pastillas delanteras', 1, 64.50),
    (6, 'ESC-W213', 'Juego de escobillas', 1, 39.90),
    (6, 'LAM-H7', 'Lámpara H7', 2, 12.50),
    (7, 'COMP-SUSP-CAY', 'Compresor de suspensión neumática', 1, 690.00),
    (10, 'SEN-NOX-X5', 'Sensor NOx', 1, 245.00);

-- facturas de las citas finalizadas (base = horas x precio_hora + piezas; IVA 21%)
INSERT INTO factura (numero, id_cita, fecha, base_imponible, iva_pct, cuota_iva, total) VALUES
    ('2026-0002', 4, '2026-11-03', 201.30, 21.00, 42.27, 243.57),
    ('2026-0003', 5, '2026-11-10', 352.50, 21.00, 74.03, 426.53),
    ('2026-0004', 6, '2026-11-13', 109.90, 21.00, 23.08, 132.98),
    ('2026-0005', 7, '2026-11-18', 855.00, 21.00, 179.55, 1034.55);
