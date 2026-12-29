<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
try{
 $root=rtrim((string)($argv[1]??''),"/\\");$action=(string)($argv[2]??'check');
 if(!in_array($action,['check','apply','check-production','apply-production'],true))throw new RuntimeException('Acción inválida.');
 $prod=str_ends_with($action,'-production');$apply=str_starts_with($action,'apply');
 if($prod){if(PHP_OS_FAMILY!=='Linux')throw new RuntimeException('Producción requiere Linux.');$expected='almacen_farmacia';$port=3306;}else{if(PHP_OS_FAMILY!=='Windows')throw new RuntimeException('Desarrollo requiere Windows.');$expected='almacen_farmacia_desarrollo';$port=3307;}
 require $root.'/app/config/database.php';$db=(new Database())->connect();$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 if($db->query('SELECT DATABASE()')->fetchColumn()!==$expected||(int)$db->query('SELECT @@port')->fetchColumn()!==$port)throw new RuntimeException('Base o puerto inesperado.');
 if((int)$db->query('SELECT COUNT(*) FROM gyd_v16_migracion WHERE id=1')->fetchColumn()!==1)throw new RuntimeException('Falta V15.6.');
 $db->query('SELECT equipo_id,ref_id,etapa,fisico,usuario_id,observacion,version,actualizado FROM gyd_v164_borradores LIMIT 0');
 $db->query('SELECT e.producto_id,e.existencia,e.sucursal,p.id,p.codigo,p.codigo_barras,p.descripcion FROM producto_existencias e LEFT JOIN productos p ON p.id=e.producto_id LIMIT 0');
 $db->query('SELECT d.id,d.jornada_id,r.producto_id,r.referencia,r.articulo,r.barras,r.descripcion FROM inventarios_suc_detalle d JOIN inventarios_suc_importacion_detalle r ON r.id=d.referencia_id LIMIT 0');
 $tables=[
 'gyd_v164b_hidalgo'=>['ddl'=>"CREATE TABLE IF NOT EXISTS gyd_v164b_hidalgo (jornada_id BIGINT NOT NULL,corte_wincaja DATETIME NOT NULL,corte_bodega DATETIME NOT NULL,usuario_id INT NOT NULL,origen TEXT NOT NULL,filas BIGINT NOT NULL,piezas BIGINT NOT NULL,PRIMARY KEY(jornada_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",'cols'=>['jornada_id','corte_wincaja','corte_bodega','usuario_id','origen','filas','piezas'],'pk'=>['jornada_id']],
 'gyd_v164b_saldos'=>['ddl'=>"CREATE TABLE IF NOT EXISTS gyd_v164b_saldos (jornada_id BIGINT NOT NULL,ref_id BIGINT NOT NULL,producto_id BIGINT NULL,wincaja BIGINT NOT NULL,bodega BIGINT NOT NULL,codigo TEXT NOT NULL,barras TEXT NOT NULL,descripcion TEXT NOT NULL,PRIMARY KEY(jornada_id,ref_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",'cols'=>['jornada_id','ref_id','producto_id','wincaja','bodega','codigo','barras','descripcion'],'pk'=>['jornada_id','ref_id']],
 'gyd_v164b_tuxtla'=>['ddl'=>"CREATE TABLE IF NOT EXISTS gyd_v164b_tuxtla (jornada_id BIGINT NOT NULL,usuario_id INT NOT NULL,creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(jornada_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",'cols'=>['jornada_id','usuario_id','creado_en'],'pk'=>['jornada_id']]];
 foreach($tables as $name=>$t){if($apply)$db->exec($t['ddl']);$q=$db->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$name]);$engine=$q->fetchColumn();if(!$engine){if($apply)throw new RuntimeException('No se creó '.$name);continue;}$cols=array_column($db->query('SHOW COLUMNS FROM '.$name)->fetchAll(PDO::FETCH_ASSOC),'Field');$idx=$db->prepare("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX");$idx->execute([$name]);$pk=$idx->fetchAll(PDO::FETCH_COLUMN);if($engine!=='InnoDB'||$cols!==$t['cols']||$pk!==$t['pk'])throw new RuntimeException('Estructura incompatible: '.$name);}
 echo ($apply?'Migración V15.6.4B aplicada':'Prevalidación V15.6.4B correcta')." ($expected:$port). No se alteraron existencias ni jornadas.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
