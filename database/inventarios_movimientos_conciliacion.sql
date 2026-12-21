-- Seleccionar almacen_farmacia. No modifica cantidades ni conteos existentes.
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_area_detalle' AND COLUMN_NAME='existencia_al_contar'), 'SELECT 1', 'ALTER TABLE inventarios_area_detalle ADD COLUMN existencia_al_contar BIGINT NULL DEFAULT NULL');
PREPARE inv_mov_stmt FROM @ddl; EXECUTE inv_mov_stmt; DEALLOCATE PREPARE inv_mov_stmt;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_area_detalle' AND COLUMN_NAME='movimientos_conciliados_json'), 'SELECT 1', 'ALTER TABLE inventarios_area_detalle ADD COLUMN movimientos_conciliados_json LONGTEXT NULL');
PREPARE inv_mov_stmt FROM @ddl; EXECUTE inv_mov_stmt; DEALLOCATE PREPARE inv_mov_stmt;
