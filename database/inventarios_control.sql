-- MariaDB 10.4. Ejecutar en almacen_farmacia después de respaldar.
CREATE TABLE IF NOT EXISTS inventarios_jornadas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(150) NOT NULL,
 usuario_id INT NOT NULL, usuario_nombre VARCHAR(150) NOT NULL,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, cerrado_en DATETIME NULL,
 resumen_json LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_jornada_alcance (
 jornada_id BIGINT UNSIGNED NOT NULL, producto_id INT NOT NULL,
 codigo VARCHAR(255) NOT NULL, descripcion TEXT NOT NULL,
 rack INT NOT NULL,nivel INT NOT NULL,zona INT NOT NULL, existencia BIGINT NOT NULL,
 PRIMARY KEY(jornada_id,producto_id,rack,nivel,zona),
 FOREIGN KEY(jornada_id) REFERENCES inventarios_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE inventarios_area ADD COLUMN IF NOT EXISTS jornada_id BIGINT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_jornada (jornada_id);
ALTER TABLE inventarios_area_detalle ADD COLUMN IF NOT EXISTS contado_en DATETIME NULL;
ALTER TABLE inventarios_area_detalle ADD COLUMN IF NOT EXISTS existencia_inicial BIGINT NULL DEFAULT NULL AFTER existencia;
