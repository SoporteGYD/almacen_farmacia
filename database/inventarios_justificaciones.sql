-- Ejecutar una vez en almacen_farmacia (MariaDB 10.4 / MySQL 8).
CREATE TABLE IF NOT EXISTS inventarios_justificaciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 jornada_id BIGINT UNSIGNED NOT NULL,
 producto_id INT NOT NULL,
 huella CHAR(64) NOT NULL,
 evidencia_json LONGTEXT NOT NULL,
 motivo VARCHAR(100) NOT NULL,
 explicacion TEXT NOT NULL,
 accion_propuesta VARCHAR(100) NOT NULL,
 estado ENUM('PENDIENTE','AUTORIZADA','RECHAZADA') NOT NULL DEFAULT 'PENDIENTE',
 usuario_id INT NOT NULL, usuario_nombre VARCHAR(150) NOT NULL,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 revisor_id INT NULL, revisor_nombre VARCHAR(150) NULL,
 revision_nota TEXT NULL, revisado_en DATETIME NULL,
 INDEX idx_just_producto (jornada_id,producto_id,id),
 FOREIGN KEY (jornada_id) REFERENCES inventarios_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
