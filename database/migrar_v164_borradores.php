<?php
 declare(strict_types=1);
 if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
 try{
 $root=rtrim((string)($argv[1]??''),"/\\");$action=(string)($argv[2]??'check');
 if(!in_array($action,['check','apply','check-production','apply-production'],true))throw new RuntimeException('Acción inválida.');
 $prod=str_ends_with($action,'-production');$apply=str_starts_with($action,'apply');
 if($prod){if(PHP_OS_FAMILY!=='Linux')throw new RuntimeException('Producción requiere Linux.');$expected='almacen_farmacia';$port=3306;}
 else{if(PHP_OS_FAMILY!=='Windows')throw new RuntimeException('Desarrollo requiere Windows.');$expected='almacen_farmacia_desarrollo';$port=3307;}
 require $root.'/app/config/database.php';$db=(new Database())->connect();$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 if($db->query('SELECT DATABASE()')->fetchColumn()!==$expected||(int)$db->query('SELECT @@port')->fetchColumn()!==$port)throw new RuntimeException('Base o puerto inesperado.');
 if((int)$db->query('SELECT COUNT(*) FROM gyd_v16_migracion WHERE id=1')->fetchColumn()!==1)throw new RuntimeException('Falta V15.6.');
 if($apply)$db->exec('CREATE TABLE IF NOT EXISTS gyd_v164_borradores (equipo_id BIGINT NOT NULL,ref_id BIGINT NOT NULL,etapa TINYINT NOT NULL,fisico BIGINT NOT NULL,usuario_id INT NOT NULL,observacion TEXT NOT NULL,version INT NOT NULL,actualizado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(equipo_id,ref_id,etapa)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
 $exists=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='gyd_v164_borradores'")->fetchColumn();
 if($exists){$cols=array_column($db->query('SHOW COLUMNS FROM gyd_v164_borradores')->fetchAll(PDO::FETCH_ASSOC),'Field');if($exists!=='InnoDB'||$cols!==['equipo_id','ref_id','etapa','fisico','usuario_id','observacion','version','actualizado'])throw new RuntimeException('Tabla de borradores incompatible.');$pk=array_column($db->query("SHOW INDEX FROM gyd_v164_borradores WHERE Key_name='PRIMARY'")->fetchAll(PDO::FETCH_ASSOC),'Column_name');if($pk!==['equipo_id','ref_id','etapa'])throw new RuntimeException('Clave primaria incompatible.');}
 if($apply&&!$exists)throw new RuntimeException('No se creó la tabla.');echo ($apply?'Migración de borradores aplicada':'Prevalidación correcta')." ($expected:$port).\n";
 }catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
