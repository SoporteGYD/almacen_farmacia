CREATE TABLE IF NOT EXISTS inventarios_ciego_jornadas (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(150) NOT NULL,
 activa TINYINT NULL DEFAULT 1 UNIQUE, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 usuario_id INT NOT NULL, usuario_nombre VARCHAR(150) NOT NULL,
 cerrado_en DATETIME NULL, cierre_usuario_id INT NULL, cierre_nombre VARCHAR(150) NULL,
 resumen_json LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_ciego_alcance (
 jornada_id INT UNSIGNED NOT NULL, producto_id INT NOT NULL, ubicacion VARCHAR(40) NOT NULL,
 codigo VARCHAR(100) NOT NULL, descripcion VARCHAR(255) NOT NULL, existencia BIGINT NOT NULL,
 PRIMARY KEY(jornada_id,producto_id,ubicacion), FOREIGN KEY(jornada_id) REFERENCES inventarios_ciego_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_ciego_detalle (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, jornada_id INT UNSIGNED NOT NULL, producto_id INT NOT NULL,
 ubicacion VARCHAR(40) NOT NULL, codigo VARCHAR(100) NOT NULL, descripcion VARCHAR(255) NOT NULL,
 fisico INT UNSIGNED NOT NULL, referencia BIGINT NOT NULL, contado_en DATETIME NOT NULL,
 usuario_id INT NOT NULL, usuario_nombre VARCHAR(150) NOT NULL, nota VARCHAR(500) NOT NULL DEFAULT '',
 version INT UNSIGNED NOT NULL DEFAULT 1, UNIQUE(jornada_id,producto_id,ubicacion),
 FOREIGN KEY(jornada_id) REFERENCES inventarios_ciego_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_ciego_auditoria (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, jornada_id INT UNSIGNED NOT NULL,
 usuario_id INT NOT NULL, usuario_nombre VARCHAR(150) NOT NULL, accion VARCHAR(30) NOT NULL,
 fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, datos LONGTEXT NOT NULL,
 FOREIGN KEY(jornada_id) REFERENCES inventarios_ciego_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
