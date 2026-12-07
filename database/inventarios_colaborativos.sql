-- MariaDB 10.4. Aplicar tras respaldo y sin sesiones capturando.
ALTER TABLE inventarios_area_detalle
 ADD COLUMN IF NOT EXISTS revision_fila INT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN IF NOT EXISTS reserva_token CHAR(32) NULL,
 ADD COLUMN IF NOT EXISTS reserva_usuario_id INT NULL,
 ADD COLUMN IF NOT EXISTS reserva_usuario VARCHAR(150) NULL,
 ADD COLUMN IF NOT EXISTS reserva_hasta DATETIME NULL,
 ADD COLUMN IF NOT EXISTS capturado_por VARCHAR(150) NULL,
 ADD COLUMN IF NOT EXISTS capturado_usuario_id INT NULL;
ALTER TABLE inventarios_jornadas ADD COLUMN IF NOT EXISTS fusionada_en_id BIGINT UNSIGNED NULL;
ALTER TABLE inventarios_area ADD INDEX IF NOT EXISTS idx_area_jornada_ubicacion (jornada_id,rack,nivel,zona,conteo,estado);
