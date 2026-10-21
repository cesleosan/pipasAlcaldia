-- Módulo independiente y aditivo. No modifica tablas ni recibos del legado.
CREATE TABLE IF NOT EXISTS ps_config (
 id TINYINT PRIMARY KEY,
 tarifa_modo ENUM('pendiente','total','base') NOT NULL DEFAULT 'pendiente',
 iva_puntos INT NOT NULL DEFAULT 1600 CHECK(iva_puntos BETWEEN 0 AND 10000),
 vigencia_dias INT NOT NULL DEFAULT 60 CHECK(vigencia_dias BETWEEN 1 AND 365),
 volumen_m3 INT NOT NULL DEFAULT 8 CHECK(volumen_m3 BETWEEN 1 AND 100),
 operacion_confirmada TINYINT NOT NULL DEFAULT 0,
 cancelacion_confirmada TINYINT NOT NULL DEFAULT 0,
 extras_confirmados TINYINT NOT NULL DEFAULT 0,
 version INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO ps_config(id) VALUES (1);
CREATE TABLE IF NOT EXISTS ps_permiso (
 id_usuario INT PRIMARY KEY, cobrar TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY(id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ps_folio (
 id BIGINT PRIMARY KEY AUTO_INCREMENT, ano INT NOT NULL CHECK(ano BETWEEN 2020 AND 2100),
 serie VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 numero INT NOT NULL CHECK(numero BETWEEN 1 AND 999999),
 id_caja INT NOT NULL, estado ENUM('disponible','utilizado','cancelado') NOT NULL DEFAULT 'disponible',
 creado_por INT NOT NULL, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_ps_folio(ano,serie,numero), INDEX idx_ps_disponible(id_caja,estado,ano,serie,numero),
 FOREIGN KEY(id_caja) REFERENCES caja(id_caja), FOREIGN KEY(creado_por) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ps_saldo_inicial (
 id_padron INT NOT NULL, periodo CHAR(7) NOT NULL,
 viajes INT NOT NULL CHECK(viajes BETWEEN 0 AND 1000),
 motivo VARCHAR(500) NOT NULL, id_usuario INT NOT NULL, actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id_padron,periodo), FOREIGN KEY(id_padron) REFERENCES padron(id_padron),
 FOREIGN KEY(id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ps_cobro (
 id BIGINT PRIMARY KEY AUTO_INCREMENT, id_folio BIGINT NOT NULL UNIQUE, id_padron INT NOT NULL,
 id_dotacion INT NOT NULL, id_extra INT NULL, id_caja INT NOT NULL, id_usuario INT NOT NULL,
 periodo CHAR(7) NOT NULL, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 vence_el DATE NOT NULL, base_centavos BIGINT NOT NULL, iva_centavos BIGINT NOT NULL,
 total_centavos BIGINT NOT NULL, snapshot LONGTEXT NOT NULL CHECK(JSON_VALID(snapshot)),
 token CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 solicitud CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 estado ENUM('vigente','cancelado') NOT NULL DEFAULT 'vigente',
 entregado_en DATETIME NULL, entregado_por INT NULL,
 cancelado_en DATETIME NULL, cancelado_por INT NULL, motivo_cancelacion VARCHAR(500) NULL,
 CHECK(base_centavos>=0 AND iva_centavos>=0 AND total_centavos=base_centavos+iva_centavos),
 INDEX idx_ps_periodo(id_padron,periodo,estado), INDEX idx_ps_reporte(creado_en,id_caja),
 FOREIGN KEY(id_folio) REFERENCES ps_folio(id), FOREIGN KEY(id_padron) REFERENCES padron(id_padron),
 FOREIGN KEY(id_dotacion) REFERENCES dotacion(id_dotacion),
 FOREIGN KEY(id_extra) REFERENCES venta_extraordinaria(id_venta_extraordinaria),
 FOREIGN KEY(id_caja) REFERENCES caja(id_caja), FOREIGN KEY(id_usuario) REFERENCES usuario(id_usuario),
 FOREIGN KEY(cancelado_por) REFERENCES usuario(id_usuario), FOREIGN KEY(entregado_por) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
