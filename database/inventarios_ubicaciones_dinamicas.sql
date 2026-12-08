-- Ejecutar en almacen_farmacia antes de publicar el código. No altera stock ni capturas.
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_area_detalle' AND COLUMN_NAME='reverificar'), 'SELECT 1', 'ALTER TABLE inventarios_area_detalle ADD COLUMN reverificar TINYINT UNSIGNED NOT NULL DEFAULT 0');
PREPARE inv_stmt FROM @ddl; EXECUTE inv_stmt; DEALLOCATE PREPARE inv_stmt;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_area_detalle' AND COLUMN_NAME='encontrado_fisico'), 'SELECT 1', 'ALTER TABLE inventarios_area_detalle ADD COLUMN encontrado_fisico TINYINT UNSIGNED NOT NULL DEFAULT 0');
PREPARE inv_stmt FROM @ddl; EXECUTE inv_stmt; DEALLOCATE PREPARE inv_stmt;
