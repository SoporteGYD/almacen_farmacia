<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
try{
 $root=rtrim($argv[1]??'',"/\\");$action=$argv[2]??'';
 if(!in_array($action,['check','apply','check-production','apply-production'],true))throw new RuntimeException('Accion invalida.');
 $prod=str_ends_with($action,'-production');$apply=str_starts_with($action,'apply');
 if(($prod&&PHP_OS_FAMILY!=='Linux')||(!$prod&&PHP_OS_FAMILY!=='Windows'))throw new RuntimeException('Entorno incorrecto.');
 require $root.'/app/config/database.php';$db=(new Database())->connect();$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $expected=$prod?'almacen_farmacia':'almacen_farmacia_desarrollo';$port=$prod?3306:3307;
 if($db->query('SELECT DATABASE()')->fetchColumn()!==$expected||(int)$db->query('SELECT @@port')->fetchColumn()!==$port)throw new RuntimeException('Base o puerto incorrecto.');
 $db->query('SELECT jornada_id,tipo,ref_id,etapa,sentido FROM gyd_v155_solicitudes LIMIT 0');$db->query('SELECT equipo_id,ref_id,etapa FROM gyd_v164_borradores LIMIT 0');
 $has=$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='gyd_v155_solicitudes' AND COLUMN_NAME='por_area168'")->fetchColumn();
 if(!$has&&$apply)$db->exec('ALTER TABLE gyd_v155_solicitudes ADD COLUMN por_area168 TINYINT NOT NULL DEFAULT 0');
 if($apply)$db->exec("CREATE TABLE IF NOT EXISTS gyd_v168_tomas(jornada_id BIGINT NOT NULL,tipo VARCHAR(16) NOT NULL,ref_id BIGINT NOT NULL,etapa TINYINT NOT NULL,area VARCHAR(20) NOT NULL,equipo_id BIGINT NOT NULL,usuario_id BIGINT NOT NULL,usuario_nombre VARCHAR(255) NOT NULL,observacion VARCHAR(2000) NOT NULL,tomado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(jornada_id,tipo,ref_id,etapa,area),KEY idx_equipo(equipo_id,etapa,ref_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 if($apply){$db->query('SELECT por_area168 FROM gyd_v155_solicitudes LIMIT 0');$db->query('SELECT jornada_id,tipo,ref_id,etapa,area,equipo_id,usuario_id,usuario_nombre,observacion,tomado_en FROM gyd_v168_tomas LIMIT 0');$pk=$db->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='gyd_v168_tomas' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);if($pk!==['jornada_id','tipo','ref_id','etapa','area'])throw new RuntimeException('Clave exclusiva incorrecta.');}
 echo ($apply?'Migracion aplicada':'Prevalidacion correcta')." V15.6.8 ($expected:$port). No se modificaron capturas ni existencias.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
