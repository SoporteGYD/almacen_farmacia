CREATE TABLE IF NOT EXISTS inventarios_pendientes_localizacion (
 detalle_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 inventario_id BIGINT UNSIGNED NOT NULL,
 producto_id INT NOT NULL,
 estado VARCHAR(24) NOT NULL DEFAULT 'PENDIENTE',
 original_json LONGTEXT NOT NULL,
 motivo VARCHAR(1000) NOT NULL,
 usuario_id INT NOT NULL,
 usuario_nombre VARCHAR(150) NOT NULL,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 resuelto_en DATETIME NULL,
 resolucion_json LONGTEXT NULL,
 INDEX idx_pend_conteo (inventario_id), INDEX idx_pend_producto (producto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
