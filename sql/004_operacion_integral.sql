-- Extensión aislada de PIPAS. No modifica bases ni tablas de otros proyectos.
CREATE TABLE IF NOT EXISTS op_control (
 id INT PRIMARY KEY, version INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO op_control(id) VALUES (1);
CREATE TABLE IF NOT EXISTS op_permiso (
 id_usuario INT PRIMARY KEY, consulta TINYINT NOT NULL DEFAULT 0,
 captura TINYINT NOT NULL DEFAULT 0, finanzas TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY(id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_organizacion (
 id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(200) NOT NULL UNIQUE,
 ecos VARCHAR(20) NOT NULL UNIQUE, activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_zona (
 id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(120) NOT NULL UNIQUE,
 activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_garza (
 id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(120) NOT NULL UNIQUE,
 activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_territorio (
 id INT AUTO_INCREMENT PRIMARY KEY, id_colonia INT NOT NULL, id_zona INT NOT NULL, id_garza INT NOT NULL,
 activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1,
 UNIQUE KEY uq_territorio(id_colonia,id_garza),
 FOREIGN KEY(id_colonia) REFERENCES colonia(id_colonia), FOREIGN KEY(id_zona) REFERENCES op_zona(id), FOREIGN KEY(id_garza) REFERENCES op_garza(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_vehiculo (
 id INT AUTO_INCREMENT PRIMARY KEY, placas VARCHAR(20) NOT NULL UNIQUE, economico VARCHAR(30) NOT NULL,
 capacidad_litros INT NOT NULL CHECK(capacidad_litros BETWEEN 1 AND 100000), id_organizacion INT NOT NULL,
 activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1,
 UNIQUE KEY uq_economico(id_organizacion,economico), FOREIGN KEY(id_organizacion) REFERENCES op_organizacion(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_tarifa (
 id INT AUTO_INCREMENT PRIMARY KEY, id_organizacion INT NOT NULL, id_zona INT NOT NULL, id_garza INT NOT NULL,
 desde DATE NOT NULL, hasta DATE NOT NULL, centavos_m3 INT NOT NULL CHECK(centavos_m3>0),
 iva_puntos INT NOT NULL CHECK(iva_puntos BETWEEN 0 AND 10000), soporte VARCHAR(200) NOT NULL,
 activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1,
 CHECK(desde<=hasta), FOREIGN KEY(id_organizacion) REFERENCES op_organizacion(id),
 FOREIGN KEY(id_zona) REFERENCES op_zona(id), FOREIGN KEY(id_garza) REFERENCES op_garza(id),
 INDEX idx_tarifa(id_organizacion,id_zona,id_garza,desde,hasta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_contrato (
 id INT AUTO_INCREMENT PRIMARY KEY, numero VARCHAR(60) NOT NULL UNIQUE, id_organizacion INT NOT NULL,
 desde DATE NOT NULL, hasta DATE NOT NULL, presupuesto_centavos BIGINT NOT NULL CHECK(presupuesto_centavos>0),
 activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1,
 CHECK(desde<=hasta), FOREIGN KEY(id_organizacion) REFERENCES op_organizacion(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_periodo (
 id INT AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(120) NOT NULL UNIQUE, desde DATE NOT NULL, hasta DATE NOT NULL,
 recepcion DATE NOT NULL, activo TINYINT NOT NULL DEFAULT 1, version INT NOT NULL DEFAULT 1,
 CHECK(desde<=hasta AND hasta<=recepcion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_entrega (
 id INT AUTO_INCREMENT PRIMARY KEY, id_cobro BIGINT NOT NULL UNIQUE, id_vehiculo INT NOT NULL,
 id_organizacion INT NOT NULL, id_territorio INT NOT NULL, id_tarifa INT NOT NULL,
 fecha DATE NOT NULL, litros INT NOT NULL CHECK(litros>0), folio_sacmex VARCHAR(80) NOT NULL UNIQUE,
 soporte VARCHAR(200) NOT NULL, base_centavos BIGINT NOT NULL, iva_centavos BIGINT NOT NULL, total_centavos BIGINT NOT NULL,
 snapshot LONGTEXT NOT NULL CHECK(JSON_VALID(snapshot)), estado ENUM('vigente','cancelada') NOT NULL DEFAULT 'vigente',
 creado_por INT NOT NULL, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 cancelado_por INT NULL, cancelado_en DATETIME NULL, motivo VARCHAR(500) NULL,
 CHECK(base_centavos>=0 AND iva_centavos>=0 AND total_centavos=base_centavos+iva_centavos),
 FOREIGN KEY(id_cobro) REFERENCES ps_cobro(id), FOREIGN KEY(id_vehiculo) REFERENCES op_vehiculo(id),
 FOREIGN KEY(id_organizacion) REFERENCES op_organizacion(id), FOREIGN KEY(id_territorio) REFERENCES op_territorio(id),
 FOREIGN KEY(id_tarifa) REFERENCES op_tarifa(id), FOREIGN KEY(creado_por) REFERENCES usuario(id_usuario),
 FOREIGN KEY(cancelado_por) REFERENCES usuario(id_usuario), INDEX idx_entrega_fecha(fecha,estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_factura (
 id INT AUTO_INCREMENT PRIMARY KEY, folio VARCHAR(60) NOT NULL UNIQUE, token CHAR(48) NOT NULL UNIQUE,
 solicitud CHAR(64) NOT NULL UNIQUE, id_contrato INT NOT NULL, id_periodo INT NOT NULL,
 base_centavos BIGINT NOT NULL, iva_centavos BIGINT NOT NULL, total_centavos BIGINT NOT NULL,
 snapshot LONGTEXT NOT NULL CHECK(JSON_VALID(snapshot)), estado ENUM('vigente','cancelada') NOT NULL DEFAULT 'vigente',
 creado_por INT NOT NULL, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 cancelado_por INT NULL, cancelado_en DATETIME NULL, motivo VARCHAR(500) NULL,
 CHECK(base_centavos>=0 AND iva_centavos>=0 AND total_centavos=base_centavos+iva_centavos),
 FOREIGN KEY(id_contrato) REFERENCES op_contrato(id), FOREIGN KEY(id_periodo) REFERENCES op_periodo(id),
 FOREIGN KEY(creado_por) REFERENCES usuario(id_usuario), FOREIGN KEY(cancelado_por) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_factura_entrega (
 id INT AUTO_INCREMENT PRIMARY KEY, id_factura INT NOT NULL, id_entrega INT NOT NULL,
 activo TINYINT NOT NULL DEFAULT 1,
 entrega_vigente INT GENERATED ALWAYS AS (CASE WHEN activo=1 THEN id_entrega ELSE NULL END) STORED,
 UNIQUE KEY uq_factura_entrega(id_factura,id_entrega), UNIQUE KEY uq_entrega_facturada(entrega_vigente),
 FOREIGN KEY(id_factura) REFERENCES op_factura(id), FOREIGN KEY(id_entrega) REFERENCES op_entrega(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS op_horario (
 id_caja INT PRIMARY KEY, dias VARCHAR(13) NOT NULL, apertura TIME NOT NULL, cierre TIME NOT NULL,
 habilitado TINYINT NOT NULL DEFAULT 0, version INT NOT NULL DEFAULT 1,
 CHECK(apertura<cierre), FOREIGN KEY(id_caja) REFERENCES caja(id_caja)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
