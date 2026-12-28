-- GYD V15.3: cancelación lógica de importaciones y jornadas.
-- Ejecutar primero SOLO en almacen_farmacia_desarrollo. No contiene USE ni DML sobre existencias.
-- MySQL 8.4 y MariaDB 10.4: revisar resultado antes de desplegar el código.
-- Las sentencias DDL son independientes (no asumir rollback total).
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_importaciones' AND COLUMN_NAME='cancelado_en'),'SELECT 1','ALTER TABLE inventarios_suc_importaciones ADD COLUMN cancelado_en DATETIME NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_importaciones' AND COLUMN_NAME='cancelado_por'),'SELECT 1','ALTER TABLE inventarios_suc_importaciones ADD COLUMN cancelado_por VARCHAR(150) NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_importaciones' AND COLUMN_NAME='motivo_cancelacion'),'SELECT 1','ALTER TABLE inventarios_suc_importaciones ADD COLUMN motivo_cancelacion VARCHAR(2000) NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_jornadas' AND COLUMN_NAME='cancelado_en'),'SELECT 1','ALTER TABLE inventarios_suc_jornadas ADD COLUMN cancelado_en DATETIME NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_jornadas' AND COLUMN_NAME='cancelado_por'),'SELECT 1','ALTER TABLE inventarios_suc_jornadas ADD COLUMN cancelado_por VARCHAR(150) NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_jornadas' AND COLUMN_NAME='motivo_cancelacion'),'SELECT 1','ALTER TABLE inventarios_suc_jornadas ADD COLUMN motivo_cancelacion VARCHAR(2000) NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_ciclos' AND COLUMN_NAME='cancelado_en'),'SELECT 1','ALTER TABLE inventarios_suc_ciclos ADD COLUMN cancelado_en DATETIME NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_ciclos' AND COLUMN_NAME='cancelado_por'),'SELECT 1','ALTER TABLE inventarios_suc_ciclos ADD COLUMN cancelado_por VARCHAR(150) NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_ciclos' AND COLUMN_NAME='motivo_cancelacion'),'SELECT 1','ALTER TABLE inventarios_suc_ciclos ADD COLUMN motivo_cancelacion VARCHAR(2000) NULL');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;

-- Permite reimportar el mismo archivo tras cancelar, pero impide dos importaciones vigentes iguales.
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_importaciones' AND COLUMN_NAME='sha256_vigente'),'SELECT 1','ALTER TABLE inventarios_suc_importaciones ADD COLUMN sha256_vigente CHAR(64) GENERATED ALWAYS AS (CASE WHEN estado=''CANCELADA'' THEN NULL ELSE sha256 END) STORED');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_importaciones' AND INDEX_NAME='uq_archivo_vigente'),'SELECT 1','ALTER TABLE inventarios_suc_importaciones ADD UNIQUE KEY uq_archivo_vigente(sucursal_id,sha256_vigente)');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventarios_suc_importaciones' AND INDEX_NAME='uq_archivo'),'ALTER TABLE inventarios_suc_importaciones DROP INDEX uq_archivo','SELECT 1');
PREPARE gyd_v153 FROM @ddl; EXECUTE gyd_v153; DEALLOCATE PREPARE gyd_v153;

-- Se conserva la relación histórica entre el ciclo y la sucursal cancelada.
CREATE TABLE IF NOT EXISTS inventarios_suc_ciclo_jornadas_canceladas (
 ciclo_id BIGINT UNSIGNED NOT NULL,
 jornada_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 sucursal_id TINYINT UNSIGNED NOT NULL,
 archivado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_ciclo_cancelado(ciclo_id,sucursal_id),
 FOREIGN KEY(ciclo_id) REFERENCES inventarios_suc_ciclos(id),
 FOREIGN KEY(jornada_id) REFERENCES inventarios_suc_jornadas(id),
 FOREIGN KEY(sucursal_id) REFERENCES inventarios_sucursales(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
