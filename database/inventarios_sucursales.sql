-- Migración aditiva. No modifica productos ni producto_existencias.
CREATE TABLE IF NOT EXISTS inventarios_sucursales (
 id TINYINT UNSIGNED PRIMARY KEY, nombre VARCHAR(100) NOT NULL,
 wincaja_codigo VARCHAR(30) NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO inventarios_sucursales(id,nombre) VALUES (1,'Tapachula'),(2,'Plaza Toscana');
CREATE TABLE IF NOT EXISTS inventarios_suc_importaciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, sucursal_id TINYINT UNSIGNED NOT NULL,
 archivo VARCHAR(255) NOT NULL, archivo_original LONGBLOB NOT NULL, sha256 CHAR(64) NOT NULL,
 codigo_origen VARCHAR(30) NOT NULL, corte DATETIME NOT NULL, estado ENUM('BORRADOR','APROBADA','CANCELADA') NOT NULL DEFAULT 'BORRADOR',
 resumen LONGTEXT NOT NULL, huella_datos CHAR(64) NOT NULL, creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 usuario_id INT NOT NULL, usuario_nombre VARCHAR(150) NOT NULL, aprobado_en DATETIME NULL, aprobado_por VARCHAR(150) NULL,
 UNIQUE KEY uq_archivo(sucursal_id,sha256), FOREIGN KEY(sucursal_id) REFERENCES inventarios_sucursales(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_suc_importacion_detalle (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, importacion_id BIGINT UNSIGNED NOT NULL, fila INT NOT NULL,
 articulo VARCHAR(150) COLLATE utf8mb4_bin NOT NULL, barras VARCHAR(150) COLLATE utf8mb4_bin NOT NULL,
 descripcion VARCHAR(255) NOT NULL, categoria VARCHAR(255) NOT NULL, datos_originales LONGTEXT NOT NULL,
 existencia_original INT NULL, referencia INT NULL, producto_id INT NULL, candidatos LONGTEXT NOT NULL,
 identidad ENUM('COINCIDE','REVISAR','VINCULADO','EXCLUSIVO','EXCLUIDO') NOT NULL,
 incidencia VARCHAR(255) NOT NULL DEFAULT '', motivo TEXT NULL,
 UNIQUE KEY uq_fila(importacion_id,fila), KEY ix_art(importacion_id,articulo), KEY ix_ident(importacion_id,identidad),
 FOREIGN KEY(importacion_id) REFERENCES inventarios_suc_importaciones(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_suc_jornadas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sucursal_id TINYINT UNSIGNED NOT NULL,importacion_id BIGINT UNSIGNED NOT NULL UNIQUE,
 nombre VARCHAR(150) NOT NULL, activa TINYINT NULL DEFAULT 1, alcance ENUM('TODOS','POSITIVOS') NOT NULL,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,usuario_id INT NOT NULL,usuario_nombre VARCHAR(150) NOT NULL,
 cerrado_en DATETIME NULL,cierre_nombre VARCHAR(150) NULL,resumen_json LONGTEXT NULL,
 UNIQUE KEY uq_activa(sucursal_id,activa), FOREIGN KEY(sucursal_id) REFERENCES inventarios_sucursales(id), FOREIGN KEY(importacion_id) REFERENCES inventarios_suc_importaciones(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_suc_detalle (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,jornada_id BIGINT UNSIGNED NOT NULL,referencia_id BIGINT UNSIGNED NOT NULL,
 fisico INT NULL,ubicacion VARCHAR(255) NOT NULL DEFAULT '', nota TEXT NULL,
 fisico_original INT NULL, original_en DATETIME NULL, original_por VARCHAR(150) NULL,
 ajuste INT NOT NULL DEFAULT 0,evidencia TEXT NULL, aclaracion TEXT NULL,
 usuario_id INT NULL,usuario_nombre VARCHAR(150) NULL,contado_en DATETIME NULL,version INT NOT NULL DEFAULT 0,reverificaciones INT NOT NULL DEFAULT 0,
 UNIQUE KEY uq_ref(jornada_id,referencia_id), FOREIGN KEY(jornada_id) REFERENCES inventarios_suc_jornadas(id), FOREIGN KEY(referencia_id) REFERENCES inventarios_suc_importacion_detalle(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inventarios_suc_auditoria (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,importacion_id BIGINT UNSIGNED NULL,jornada_id BIGINT UNSIGNED NULL,
 accion VARCHAR(50) NOT NULL,usuario_id INT NOT NULL,usuario_nombre VARCHAR(150) NOT NULL,rol VARCHAR(50) NOT NULL,
 datos LONGTEXT NOT NULL,creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY ix_imp(importacion_id,id),KEY ix_j(jornada_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
