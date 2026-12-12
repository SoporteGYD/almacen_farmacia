-- Importar una vez en almacen_farmacia antes de instalar PHP.
CREATE TABLE IF NOT EXISTS inventarios_validacion_cierre (
 jornada_id BIGINT UNSIGNED NOT NULL,
 clave VARCHAR(100) NOT NULL,
 huella CHAR(64) NOT NULL,
 fisico_corte BIGINT UNSIGNED NOT NULL,
 sistema_corte BIGINT NOT NULL,
 motivo TEXT NOT NULL,
 usuario_id INT NOT NULL,
 usuario_nombre VARCHAR(150) NOT NULL,
 evidencia_json JSON NOT NULL,
 validado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(jornada_id,clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
