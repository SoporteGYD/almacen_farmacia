-- Ejecutar en la base de datos del sistema, después de respaldarla.
-- Conserva los valores ENUM existentes, nulabilidad, default y collation.
SET @tipo := NULL;
SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME, COLUMN_COMMENT
INTO @tipo, @nullable, @def, @charset, @collation, @comentario
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol';
SET @sql := CASE
  WHEN @tipo IS NULL THEN 'SELECT ''ERROR: selecciona la base de datos correcta'' AS resultado'
  WHEN @tipo NOT LIKE 'enum(%' THEN 'SELECT ''Verifica que la columna rol permita INVENTARIOS; no se modificó'' AS resultado'
  WHEN LOCATE('''INVENTARIOS''', @tipo) > 0 THEN 'SELECT ''INVENTARIOS ya existe'' AS resultado'
  ELSE CONCAT('ALTER TABLE usuarios MODIFY COLUMN rol ', LEFT(@tipo, CHAR_LENGTH(@tipo)-1), ',''INVENTARIOS'')',
      ' CHARACTER SET ', @charset, ' COLLATE ', @collation,
      IF(@nullable='YES',' NULL',' NOT NULL'),
      CASE WHEN @def IS NULL THEN IF(@nullable='YES',' DEFAULT NULL','')
           WHEN @def LIKE '''%''' THEN CONCAT(' DEFAULT ',@def)
           ELSE CONCAT(' DEFAULT ',QUOTE(@def)) END,
      ' COMMENT ',QUOTE(@comentario)) END;
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SHOW COLUMNS FROM usuarios LIKE 'rol';
