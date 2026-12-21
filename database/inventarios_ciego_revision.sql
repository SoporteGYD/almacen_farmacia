CREATE TABLE IF NOT EXISTS inventarios_ciego_revision (
 jornada_id INT UNSIGNED PRIMARY KEY,
 datos LONGTEXT NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 finalizado_en DATETIME NULL,
 finalizado_por VARCHAR(150) NULL,
 FOREIGN KEY(jornada_id) REFERENCES inventarios_ciego_jornadas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
