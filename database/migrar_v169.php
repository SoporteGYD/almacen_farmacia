<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
try{
 $root=rtrim($argv[1]??'',"/\\");$action=$argv[2]??'';
 if(!in_array($action,['check','apply','list','bind','check-production','apply-production','list-production','bind-production'],true))throw new RuntimeException('Accion invalida.');
 $prod=str_ends_with($action,'-production');$op=str_replace('-production','',$action);
 if(($prod&&PHP_OS_FAMILY!=='Linux')||(!$prod&&PHP_OS_FAMILY!=='Windows'))throw new RuntimeException('Entorno incorrecto.');
 require $root.'/app/config/database.php';$db=(new Database())->connect();if(!$db)throw new RuntimeException('No hay conexion.');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $expected=$prod?'almacen_farmacia':'almacen_farmacia_desarrollo';$port=$prod?3306:3307;
 if($db->query('SELECT DATABASE()')->fetchColumn()!==$expected||(int)$db->query('SELECT @@port')->fetchColumn()!==$port)throw new RuntimeException('Base o puerto incorrecto.');
 foreach(['gyd_v168_tomas'=>'jornada_id,ref_id,etapa,area','gyd_v155_solicitudes'=>'jornada_id,tipo,ref_id,etapa,por_area168','gyd_v164b_saldos'=>'jornada_id,ref_id,producto_id,bodega','gyd_v164b_hidalgo'=>'jornada_id','gyd_v155_jornadas'=>'jornada_id,primer_conteo_sellado_en','producto_existencias'=>'producto_id,ubicacion,sucursal','usuarios'=>'id,usuario,nombre,correo,password,rol,estado,almacen_id'] as $table=>$cols)$db->query("SELECT $cols FROM $table LIMIT 0");
 if($op==='check'){echo "Prevalidacion correcta V15.6.9 ($expected:$port).\n";exit;}
 if($op==='apply'){
  $db->exec('CREATE TABLE IF NOT EXISTS gyd_v169_bodega_config(jornada_id BIGINT NOT NULL PRIMARY KEY,usuario_id BIGINT NOT NULL,creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_usuario(usuario_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  $db->exec('CREATE TABLE IF NOT EXISTS gyd_v169_bodega(jornada_id BIGINT NOT NULL,ref_id BIGINT NOT NULL,etapa TINYINT NOT NULL,usuario_id BIGINT NOT NULL,fisico BIGINT NULL,nota VARCHAR(1000) NOT NULL DEFAULT \'\',version INT NOT NULL DEFAULT 0,solicitado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,guardado_en DATETIME NULL,enviado_en DATETIME NULL,PRIMARY KEY(jornada_id,ref_id,etapa),KEY idx_pendientes(usuario_id,jornada_id,etapa,enviado_en)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  $pk=$db->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='gyd_v169_bodega' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);if($pk!==['jornada_id','ref_id','etapa'])throw new RuntimeException('Clave de verificacion incorrecta.');
  $db->query('SELECT jornada_id,ref_id,etapa,usuario_id,fisico,nota,version,solicitado_en,guardado_en,enviado_en FROM gyd_v169_bodega LIMIT 0');$db->query('SELECT jornada_id,usuario_id FROM gyd_v169_bodega_config LIMIT 0');
  echo "Migracion aplicada V15.6.9 ($expected:$port). Sin cambios a inventario ni usuarios existentes.\n";exit;
 }
 require $root.'/app/helpers/inventarios_bodega_v164b.php';
 if($op==='list'){
  $rows=$db->query("SELECT j.id,j.nombre,m.iniciado,m.primer_conteo_sellado_en,c.usuario_id FROM inventarios_suc_jornadas j JOIN gyd_v164b_hidalgo h ON h.jornada_id=j.id JOIN gyd_v155_jornadas m ON m.jornada_id=j.id LEFT JOIN gyd_v169_bodega_config c ON c.jornada_id=j.id WHERE j.sucursal_id=3 AND j.activa=1 AND j.cancelado_en IS NULL AND j.cerrado_en IS NULL AND m.publicado_en IS NULL ORDER BY j.id")->fetchAll(PDO::FETCH_ASSOC);
  foreach($rows as $r)echo '#'.$r['id'].' | '.$r['nombre'].' | iniciado: '.$r['iniciado'].' | cuenta: '.($r['usuario_id']??'sin asignar').PHP_EOL;if(!$rows)echo "No hay jornadas activas con precarga Hidalgo.\n";exit;
 }
 $id=$argv[3]??'';if(!preg_match('/^[1-9][0-9]*$/D',$id))throw new RuntimeException('Indica ID exacto de jornada.');$j=(int)$id;
 $db->beginTransaction();
 $r=gyd169q($db,"SELECT j.id,j.nombre FROM inventarios_suc_jornadas j JOIN gyd_v164b_hidalgo h ON h.jornada_id=j.id JOIN gyd_v155_jornadas m ON m.jornada_id=j.id WHERE j.id=? AND j.sucursal_id=3 AND j.activa=1 AND j.cancelado_en IS NULL AND j.cerrado_en IS NULL AND m.publicado_en IS NULL FOR UPDATE",[$j])->fetch(PDO::FETCH_ASSOC);if(!$r)throw new RuntimeException('Jornada no es Hidalgo activa con precarga.');
 $u=gyd169q($db,"SELECT id,usuario,nombre,rol,estado,almacen_id FROM usuarios WHERE usuario='CDH09' FOR UPDATE")->fetch(PDO::FETCH_ASSOC);
 if(!$u){$pass=getenv('GYD_BODEGA_PASSWORD');if(!is_string($pass)||strlen($pass)<6)throw new RuntimeException('Define GYD_BODEGA_PASSWORD temporalmente.');$hash=password_hash($pass,PASSWORD_DEFAULT);gyd169q($db,'INSERT INTO usuarios(usuario,nombre,correo,password,rol,estado,almacen_id) VALUES(?,?,?,?,?,1,NULL)',['CDH09','BODEGA CIUDAD HIDALGO - LEONEL','cdh09@inventario.invalid',$hash,'BODEGA']);$uid=(int)$db->lastInsertId();}else{if($u['usuario']!=='CDH09'||$u['nombre']!=='BODEGA CIUDAD HIDALGO - LEONEL'||$u['rol']!=='BODEGA'||(int)$u['estado']!==1||$u['almacen_id']!==null)throw new RuntimeException('CDH09 existe con datos incompatibles; no se altera.');$uid=(int)$u['id'];}
 if(gyd169q($db,'SELECT 1 FROM gyd_v155_equipos WHERE usuario_id=? LIMIT 1',[$uid])->fetchColumn())throw new RuntimeException('CDH09 ya tiene una sesion normal. No se reutiliza.');
 $other=gyd169q($db,'SELECT c.jornada_id FROM gyd_v169_bodega_config c JOIN inventarios_suc_jornadas j ON j.id=c.jornada_id WHERE c.usuario_id=? AND c.jornada_id<>? AND j.activa=1 AND j.cancelado_en IS NULL AND j.cerrado_en IS NULL LIMIT 1',[$uid,$j])->fetchColumn();if($other!==false)throw new RuntimeException('CDH09 tiene otra jornada activa #'.$other.'.');
 $old=gyd169Bound($db,$j);if($old&&(int)$old['usuario_id']!==$uid)throw new RuntimeException('Jornada ya asignada a otra cuenta.');if(!$old)gyd169q($db,'INSERT INTO gyd_v169_bodega_config(jornada_id,usuario_id) VALUES(?,?)',[$j,$uid]);
 $n=(int)gyd169q($db,"SELECT COUNT(*) FROM gyd_v155_solicitudes s LEFT JOIN gyd_v169_bodega b ON b.jornada_id=s.jornada_id AND b.ref_id=s.ref_id AND b.etapa=s.etapa WHERE s.jornada_id=? AND s.tipo='FARMACIA' AND b.ref_id IS NULL",[$j])->fetchColumn();
 $db->commit();echo "CDH09 autorizado para jornada #$j | {$r['nombre']} | ID usuario: $uid\n";if($n)echo "AVISO: $n solicitudes anteriores conservan su modalidad; solo las nuevas incluyen Bodega.\n";
}catch(Throwable $e){if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
