-- Ejecutar después de inventarios_ciego.sql e inventarios_ciego_revision.sql.
CREATE TABLE IF NOT EXISTS inventarios_ciego_ciclos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nombre VARCHAR(150) NOT NULL,
 activa TINYINT NULL UNIQUE DEFAULT 1, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 usuario_id INT NOT NULL, usuario_nombre VARCHAR(150) NOT NULL,
 cerrado_en DATETIME NULL, cierre_nombre VARCHAR(150) NULL, cierre_usuario_id INT NULL,
 resumen_json LONGTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_ciego_ciclo_conteos (
 conteo_id INT UNSIGNED PRIMARY KEY, ciclo_id INT UNSIGNED NOT NULL,
 FOREIGN KEY(conteo_id) REFERENCES inventarios_ciego_jornadas(id),
 FOREIGN KEY(ciclo_id) REFERENCES inventarios_ciego_ciclos(id), INDEX(ciclo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Recuperar folios anteriores en una única jornada activa, sin reescribir sus datos.
START TRANSACTION;
INSERT INTO inventarios_ciego_ciclos(nombre,creado_en,usuario_id,usuario_nombre)
SELECT 'Jornada recuperada de inventario ciego',j.creado_en,j.usuario_id,j.usuario_nombre
FROM inventarios_ciego_jornadas j LEFT JOIN inventarios_ciego_ciclo_conteos c ON c.conteo_id=j.id
WHERE c.conteo_id IS NULL AND NOT EXISTS (SELECT 1 FROM inventarios_ciego_ciclos WHERE activa=1)
ORDER BY j.id LIMIT 1;
INSERT INTO inventarios_ciego_ciclo_conteos(conteo_id,ciclo_id)
SELECT j.id,p.id FROM inventarios_ciego_jornadas j CROSS JOIN inventarios_ciego_ciclos p
LEFT JOIN inventarios_ciego_ciclo_conteos c ON c.conteo_id=j.id
WHERE p.activa=1 AND c.conteo_id IS NULL;
COMMIT;
