<?php
declare(strict_types=1);
// Ejecutar exclusivamente por CLI, con respaldo previo y sin tráfico de inventario.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
try{
 $root=rtrim((string)($argv[1]??''),"/\\");$action=(string)($argv[2]??'check');
 if(!in_array($action,['check','apply','check-production','apply-production'],true))throw new RuntimeException('Acción inválida.');
 $prod=str_ends_with($action,'-production');$apply=str_starts_with($action,'apply');
 if($prod){if(PHP_OS_FAMILY!=='Linux')throw new RuntimeException('Producción requiere Linux.');$expected='almacen_farmacia';$port=3306;}
 else{if(PHP_OS_FAMILY!=='Windows')throw new RuntimeException('Desarrollo requiere Windows.');$expected='almacen_farmacia_desarrollo';$port=3307;$file=$root.'/app/config/database.local.php';if(!is_file($file))throw new RuntimeException('Falta database.local.php.');$cfg=require $file;if(!is_array($cfg)||($cfg['host']??null)!=='127.0.0.1'||(string)($cfg['port']??'')!=='3307'||($cfg['dbname']??null)!==$expected)throw new RuntimeException('No corresponde a desarrollo local.');}
 require $root.'/app/config/database.php';$db=(new Database())->connect();$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 if($db->query('SELECT DATABASE()')->fetchColumn()!==$expected||(int)$db->query('SELECT @@port')->fetchColumn()!==$port)throw new RuntimeException('Base o puerto inesperado.');
 $tables=['gyd_v155_equipos','gyd_v155_jornadas','gyd_v155_capturas','gyd_v155_solicitudes','gyd_v155_ajustes','gyd_v155_resueltos','gyd_v155_eventos','inventarios_suc_areas','inventarios_suc_jornadas'];
 $st=$db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');foreach($tables as $t){$st->execute([$t]);if($st->fetchColumn()!=='InnoDB')throw new RuntimeException('Tabla faltante o no InnoDB: '.$t);}
 $columns=fn(string $t)=>array_column($db->query('SHOW COLUMNS FROM '.$t)->fetchAll(PDO::FETCH_ASSOC),null,'Field');
 $indexes=function()use($db){$idx=[];foreach($db->query('SHOW INDEX FROM gyd_v155_equipos')->fetchAll(PDO::FETCH_ASSOC) as $r)$idx[$r['Key_name']][(int)$r['Seq_in_index']]=[$r['Column_name'],(int)$r['Non_unique']];foreach($idx as &$v)ksort($v);unset($v);return $idx;};
 $ec=$columns('gyd_v155_equipos');$jc=$columns('gyd_v155_jornadas');$idx=$indexes();$old=[1=>['jornada_id',0],2=>['usuario_id',0]];$new=[1=>['jornada_id',0],2=>['usuario_id',0],3=>['sesion_extra',0]];
 if(isset($idx['uq_usuario'])&&$idx['uq_usuario']!==$old)throw new RuntimeException('Índice original inesperado.');
 if(isset($idx['uq_usuario_sesion'])&&$idx['uq_usuario_sesion']!==$new)throw new RuntimeException('Índice V16 inesperado.');
 if(!isset($idx['uq_usuario'])&&!isset($idx['uq_usuario_sesion']))throw new RuntimeException('No se reconoce el índice de sesiones.');
 if(!$apply){echo "Prevalidación V15.6 correcta ($expected:$port).\n";exit;}
 // El marcador permite reintentar si falló el DDL antes de instalar el código.
 $db->exec('CREATE TABLE IF NOT EXISTS gyd_v16_migracion (id TINYINT NOT NULL PRIMARY KEY,aplicado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
 $done=(bool)$db->query('SELECT 1 FROM gyd_v16_migracion WHERE id=1')->fetchColumn();
 if($done){if(!isset($ec['sesion_extra'],$ec['abierto_en'],$jc['primer_conteo_sellado_en'],$idx['uq_usuario_sesion'])||isset($idx['uq_usuario']))throw new RuntimeException('Marcador V16 incompatible con esquema.');echo "Migración V15.6 ya aplicada.\n";exit;}
 $parts=[];if(!isset($ec['sesion_extra']))$parts[]='ADD COLUMN sesion_extra INT UNSIGNED NOT NULL DEFAULT 0';if(!isset($ec['abierto_en']))$parts[]='ADD COLUMN abierto_en DATETIME NULL';if(isset($idx['uq_usuario']))$parts[]='DROP INDEX uq_usuario';if(!isset($idx['uq_usuario_sesion']))$parts[]='ADD UNIQUE KEY uq_usuario_sesion(jornada_id,usuario_id,sesion_extra)';if($parts)$db->exec('ALTER TABLE gyd_v155_equipos '.implode(', ',$parts));
 if(!isset($jc['primer_conteo_sellado_en']))$db->exec('ALTER TABLE gyd_v155_jornadas ADD COLUMN primer_conteo_sellado_en DATETIME NULL');
 $db->beginTransaction();
 // Las sesiones iniciadas antes de V16 se conservan como abiertas o cerradas según su estado previo.
 $db->exec('UPDATE gyd_v155_equipos e JOIN gyd_v155_jornadas m ON m.jornada_id=e.jornada_id SET e.abierto_en=COALESCE(e.cerrado_en,m.creado_en) WHERE m.iniciado=1 AND e.abierto_en IS NULL');
 // No permitir nuevos apoyos si ya se iniciaron reconteos/conciliaciones del esquema anterior.
 $db->exec('UPDATE gyd_v155_jornadas m SET m.primer_conteo_sellado_en=COALESCE(m.publicado_en,NOW()) WHERE m.primer_conteo_sellado_en IS NULL AND (m.publicado_en IS NOT NULL OR EXISTS(SELECT 1 FROM gyd_v155_solicitudes s WHERE s.jornada_id=m.jornada_id) OR EXISTS(SELECT 1 FROM gyd_v155_ajustes a WHERE a.jornada_id=m.jornada_id) OR EXISTS(SELECT 1 FROM gyd_v155_resueltos r WHERE r.jornada_id=m.jornada_id))');
 $db->exec('INSERT INTO gyd_v16_migracion(id) VALUES(1)');$db->commit();
 echo "Migración V15.6 aplicada. No se borraron capturas ni jornadas.\n";
}catch(Throwable $e){if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
