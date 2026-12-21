-- Ejecutar después de las migraciones anteriores. No altera capturas ni existencias.
CREATE TABLE IF NOT EXISTS inventarios_ciego_autorizacion (
 conteo_id INT UNSIGNED PRIMARY KEY,
 solicitado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 solicitado_id INT NOT NULL, solicitado_por VARCHAR(150) NOT NULL,
 impresion_confirmada_en DATETIME NOT NULL,
 autorizado_en DATETIME NULL, autorizado_id INT NULL, autorizado_por VARCHAR(150) NULL,
 FOREIGN KEY(conteo_id) REFERENCES inventarios_ciego_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SET @ddl := IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_ciego_auditoria' AND COLUMN_NAME='usuario_rol'), 'SELECT 1', 'ALTER TABLE inventarios_ciego_auditoria ADD COLUMN usuario_rol VARCHAR(40) NULL');
PREPARE inv_stmt FROM @ddl;
EXECUTE inv_stmt;
DEALLOCATE PREPARE inv_stmt;
