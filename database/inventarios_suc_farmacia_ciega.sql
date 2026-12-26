-- Migración ADITIVA; ejecutar exclusivamente sobre la base de desarrollo.
-- Rango reservado para hallazgos fuera de la referencia congelada; los IDs
-- normales de inventarios_suc_detalle se mantienen intactos.
CREATE TABLE IF NOT EXISTS inventarios_suc_farmacia_hallazgos (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 jornada_id BIGINT UNSIGNED NOT NULL,
 codigo VARCHAR(150) COLLATE utf8mb4_bin NOT NULL,
 descripcion VARCHAR(255) NOT NULL,
 estado ENUM('PENDIENTE','CONFIRMADO','VINCULADO','ANULADO') NOT NULL DEFAULT 'PENDIENTE',
 ref_destino BIGINT UNSIGNED NULL,
 referencia_confirmada INT NULL,
 motivo TEXT NULL,
 creado_por VARCHAR(150) NOT NULL,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 resuelto_por VARCHAR(150) NULL,
 resuelto_en DATETIME NULL,
 UNIQUE KEY uq_jornada_codigo(jornada_id,codigo),
 FOREIGN KEY(jornada_id) REFERENCES inventarios_suc_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1000000000000;
