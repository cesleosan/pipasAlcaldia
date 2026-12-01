-- Complementa ROOT/ALTAS sin cambiar sus identificadores ni permisos existentes.
CREATE TABLE IF NOT EXISTS usuario_acceso (
 id_usuario INT PRIMARY KEY,
 plantilla VARCHAR(30) NOT NULL,
 padron_consulta TINYINT NOT NULL DEFAULT 0,
 padron_edicion TINYINT NOT NULL DEFAULT 0,
 FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario),
 CHECK (padron_consulta IN (0,1)),
 CHECK (padron_edicion IN (0,1) AND padron_edicion <= padron_consulta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
