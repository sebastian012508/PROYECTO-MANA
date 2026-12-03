CREATE DATABASE IF NOT EXISTS sistema_somnolencia
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sistema_somnolencia;

CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    correo VARCHAR(120) UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('ADMIN','CONDUCTOR') NOT NULL DEFAULT 'CONDUCTOR',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sesiones (
    id_sesion INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    fecha_inicio DATETIME NOT NULL,
    fecha_fin DATETIME NULL,
    duracion_segundos INT NULL,
    cantidad_alertas INT NOT NULL DEFAULT 0,
    estado ENUM('EN_CURSO','FINALIZADA','ERROR') NOT NULL DEFAULT 'EN_CURSO',
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario)
      ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX idx_sesiones_usuario_fecha (id_usuario, fecha_inicio)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alertas (
    id_alerta INT AUTO_INCREMENT PRIMARY KEY,
    id_sesion INT NOT NULL,
    fecha_hora DATETIME NOT NULL,
    ear DECIMAL(6,4) NOT NULL,
    duracion_cierre_segundos DECIMAL(6,2) NOT NULL DEFAULT 0,
    FOREIGN KEY (id_sesion) REFERENCES sesiones(id_sesion)
      ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX idx_alertas_sesion_fecha (id_sesion, fecha_hora)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS configuracion (
    id_configuracion INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(60) NOT NULL UNIQUE,
    valor VARCHAR(120) NOT NULL,
    descripcion VARCHAR(255) NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO configuracion (clave, valor, descripcion) VALUES
('umbral_ear', '0.20', 'Umbral de apertura ocular para detectar cierre'),
('tiempo_somnolencia_segundos', '2.0', 'Tiempo mínimo de cierre para generar alerta'),
('frecuencia_alarma', '3500', 'Frecuencia del pitido en Hz'),
('duracion_pitido_ms', '215', 'Duración del pitido en milisegundos');

CREATE TABLE IF NOT EXISTS vehiculos (
    id_vehiculo INT AUTO_INCREMENT PRIMARY KEY,
    codigo_vehiculo VARCHAR(30) NOT NULL UNIQUE,
    placa VARCHAR(15) NOT NULL UNIQUE,
    tamano VARCHAR(50) NOT NULL,
    modelo VARCHAR(100) NOT NULL,
    capacidad VARCHAR(50) NOT NULL,
    disponibilidad ENUM('Disponible','En uso','Mantenimiento') NOT NULL DEFAULT 'Disponible',
    categoria VARCHAR(60) NOT NULL,
    id_cliente_seleccion INT NULL,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_cliente_seleccion) REFERENCES usuarios(id_usuario)
      ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reportes_vehiculo (
    id_reporte INT AUTO_INCREMENT PRIMARY KEY,
    id_vehiculo INT NOT NULL,
    id_conductor INT NOT NULL,
    tipo_problema VARCHAR(60) NOT NULL,
    descripcion TEXT NOT NULL,
    fecha_reporte TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_vehiculo) REFERENCES vehiculos(id_vehiculo)
      ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_conductor) REFERENCES usuarios(id_usuario)
      ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX idx_reportes_fecha (fecha_reporte)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sesiones
    ADD COLUMN IF NOT EXISTS id_vehiculo INT NULL AFTER id_usuario,
    ADD FOREIGN KEY IF NOT EXISTS sesiones_vehiculo_fk (id_vehiculo)
      REFERENCES vehiculos(id_vehiculo) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS tipo_licencia VARCHAR(80) NULL AFTER correo;

ALTER TABLE vehiculos
    ADD COLUMN IF NOT EXISTS color VARCHAR(40) NULL AFTER modelo,
    ADD COLUMN IF NOT EXISTS imagen VARCHAR(255) NULL AFTER color;

CREATE TABLE IF NOT EXISTS departamentos (
    id_departamento INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(40) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO departamentos (nombre) VALUES
('La Paz'), ('Cochabamba'), ('Santa Cruz'), ('Oruro'), ('Potosí'),
('Chuquisaca'), ('Tarija'), ('Beni'), ('Pando');

ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS nombres VARCHAR(80) NULL AFTER id_usuario,
    ADD COLUMN IF NOT EXISTS apellido_paterno VARCHAR(60) NULL AFTER nombres,
    ADD COLUMN IF NOT EXISTS apellido_materno VARCHAR(60) NULL AFTER apellido_paterno,
    ADD COLUMN IF NOT EXISTS celular CHAR(8) NULL AFTER correo,
    ADD COLUMN IF NOT EXISTS id_departamento INT NULL AFTER celular,
    ADD COLUMN IF NOT EXISTS direccion VARCHAR(200) NULL AFTER id_departamento,
    ADD UNIQUE INDEX IF NOT EXISTS usuarios_celular_unico (celular),
    ADD FOREIGN KEY IF NOT EXISTS usuarios_departamento_fk (id_departamento)
      REFERENCES departamentos(id_departamento) ON DELETE SET NULL ON UPDATE CASCADE;

UPDATE usuarios
SET nombres = SUBSTRING_INDEX(TRIM(nombre), ' ', 1),
    apellido_paterno = NULLIF(SUBSTRING_INDEX(SUBSTRING(TRIM(nombre), LENGTH(SUBSTRING_INDEX(TRIM(nombre), ' ', 1)) + 2), ' ', 1), ''),
    apellido_materno = NULLIF(TRIM(SUBSTRING(TRIM(nombre), LENGTH(SUBSTRING_INDEX(TRIM(nombre), ' ', 2)) + 2)), '')
WHERE nombres IS NULL;

ALTER TABLE usuarios
    MODIFY COLUMN nombres VARCHAR(80) NOT NULL,
    MODIFY COLUMN nombre VARCHAR(202)
      AS (CONCAT_WS(' ', nombres, apellido_paterno, apellido_materno)) STORED;

CREATE TABLE IF NOT EXISTS ubicaciones (
    id_ubicacion INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    latitud DECIMAL(10,7) NOT NULL,
    longitud DECIMAL(10,7) NOT NULL,
    precision_m DECIMAL(8,2) NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ubicaciones_usuario_fecha (id_usuario, fecha_hora),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reportes_transito (
    id_reporte INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario_conductor INT NOT NULL,
    id_admin_emisor INT NULL,
    id_ubicacion INT NULL,
    total_alertas INT NOT NULL DEFAULT 0,
    observaciones VARCHAR(500) NULL,
    fecha_reporte DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT reportes_transito_conductor_fk FOREIGN KEY (id_usuario_conductor)
        REFERENCES usuarios(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT reportes_transito_admin_fk FOREIGN KEY (id_admin_emisor)
        REFERENCES usuarios(id_usuario) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT reportes_transito_ubicacion_fk FOREIGN KEY (id_ubicacion)
        REFERENCES ubicaciones(id_ubicacion) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT IGNORE INTO vehiculos (codigo_vehiculo, placa, tamano, modelo, color, imagen, capacidad, disponibilidad, categoria) VALUES
('VEH-001', '6043-EHX', 'Mediano', 'Toyota BZ5', 'Plata', 'public/img/vehiculos/veh_toyota_bz5.jpg', '6 pasajeros', 'En uso', 'Vehículo Liviano'),
('VEH-002', '5897-OLK', 'Mediano', 'Mazda EZ60', 'Azul oscuro', 'public/img/vehiculos/veh_mazda_ez60.jpg', '5 pasajeros', 'En uso', 'Vehículo Liviano'),
('VEH-003', '1376-NHY', 'Pequeño', 'Toyota RAV 4 - 2014', 'Plata', 'public/img/vehiculos/veh_toyota_rav4.jpg', '5 pasajeros', 'Mantenimiento', 'Vehículo Liviano'),
('VEH-004', '4321-HYG', 'Mediano', 'TOYOTA 2026', 'Negro', 'public/img/vehiculos/veh_toyota_hilux.jpg', '6 pasajeros', 'En uso', 'Vehículo Liviano'),
('VEH-005', '5218-KTR', 'Grande', 'Ford Ranger Wildtrak 2023', 'Naranja', 'public/img/vehiculos/veh_ford_ranger.jpg', '5 pasajeros', 'Disponible', 'Vehículo Liviano'),
('VEH-006', '4790-PLB', 'Mediano', 'Hyundai Tucson 2022', 'Plata', 'public/img/vehiculos/veh_hyundai_tucson.jpg', '5 pasajeros', 'Disponible', 'Vehículo Liviano'),
('VEH-007', '6135-GZD', 'Mediano', 'Kia Sportage 2023', 'Blanco', 'public/img/vehiculos/veh_kia_sportage.jpg', '5 pasajeros', 'Disponible', 'Vehículo Liviano'),
('VEH-008', '3982-HNM', 'Grande', 'Nissan Frontier 2022', 'Rojo', 'public/img/vehiculos/veh_nissan_frontier.jpg', '5 pasajeros', 'Mantenimiento', 'Vehículo Liviano'),
('VEH-009', '2467-SWC', 'Grande', 'Mercedes-Benz Sprinter 2019', 'Blanco', 'public/img/vehiculos/veh_mercedes_sprinter.jpg', '15 pasajeros', 'Disponible', 'Minibús / Van');

CREATE TABLE IF NOT EXISTS rutas_conductor (
    id_ruta INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    origen_lat DECIMAL(10, 7) NOT NULL,
    origen_lng DECIMAL(10, 7) NOT NULL,
    destino_lat DECIMAL(10, 7) NOT NULL,
    destino_lng DECIMAL(10, 7) NOT NULL,
    distancia_km DECIMAL(8, 2) DEFAULT NULL,
    duracion_min DECIMAL(8, 2) DEFAULT NULL,
    estado ENUM('EN_CURSO', 'FINALIZADA') NOT NULL DEFAULT 'EN_CURSO',
    fecha_inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_fin DATETIME DEFAULT NULL,
    INDEX idx_ruta_usuario_estado (id_usuario, estado),
    CONSTRAINT fk_ruta_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
