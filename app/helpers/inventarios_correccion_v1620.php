<?php
declare(strict_types=1);
// V15.6.21: corrección administrativa del resultado cerrado, sin modificar C1-C4.
function gyd1620Token(array $r):string{return hash('sha256',InventariosSucExcel::json($r));}
function gyd1620Qty($v):int{
 if(!is_string($v)||!preg_match('/^\d{1,9}$/D',$v))throw new DomainException('Escribe una cantidad entera entre 0 y 999999999.');
 return (int)$v;
}
function gyd1620Validate(array $r,array $cs):void{
 if(!isset($r['ref_id'])||!is_numeric($r['referencia']??null)||!is_numeric($r['dif']??null)||!in_array($r['estado']??'',['CUADRADO','FALTANTE ACLARADO','SOBRANTE ACLARADO'],true))throw new DomainException('El producto no tiene resultado definitivo válido.');
 $snap=$r['capturas']??[];
 foreach(array_unique(array_merge(array_keys($snap),array_keys($cs))) as $a){
  if(!isset($snap[$a],$cs[$a]))throw new DomainException('Las capturas oficiales no coinciden con el cierre. No se modificó nada.');
  foreach(['fisico','neto','version'] as $k)if((int)($snap[$a][$k]??0)!==(int)($cs[$a][$k]??0))throw new DomainException('La captura oficial cambió. No se modificó nada.');
 }
 $f=array_sum(array_column($cs,'fisico'));
 $net=array_sum(array_column($cs,'neto'))+(int)($r['bodega_neto169']??0);
 if($f!==(int)$r['fisico']||$net!==(int)$r['neto']||$f-$net-(int)$r['referencia']!==(int)$r['dif'])throw new DomainException('El total del cierre no coincide con sus áreas y movimientos.');
}
function gyd1620Query(PDO $db,string $sql,array $args=[]):PDOStatement{$q=$db->prepare($sql);$q->execute($args);return $q;}
function gyd1620Closed(PDO $db,int $j,bool $lock=false):array{
 $r=gyd1620Query($db,'SELECT j.*,b.nombre sucursal FROM inventarios_suc_jornadas j JOIN inventarios_sucursales b ON b.id=j.sucursal_id WHERE j.id=?'.($lock?' FOR UPDATE':''),[$j])->fetch(PDO::FETCH_ASSOC);
 if(!$r||$r['cancelado_en']||!$r['cerrado_en']||!empty($r['activa']))throw new DomainException('Solo jornadas finalizadas y no canceladas.');
 $m=gyd1620Query($db,'SELECT publicado_en FROM gyd_v155_jornadas WHERE jornada_id=?'.($lock?' FOR UPDATE':''),[$j])->fetchColumn();
 if(!$m)throw new DomainException('Jornada sin publicación por equipos.');
 // Limitar a las modalidades generales actuales: sin ambigüedad de referencias de Bodega.
 if((int)$r['sucursal_id']===3&&!gyd164bMeta($db,$j))throw new DomainException('Modalidad histórica de Hidalgo no compatible.');
 if((int)$r['sucursal_id']===4&&!gyd164bTuxtla($db,$j))throw new DomainException('Modalidad histórica de Tuxtla no compatible.');
 return $r;
}
function gyd1620Find(array $snap,int $ref):array{
 foreach($snap['FARMACIA']??[] as $k=>$r)if((int)$r['ref_id']===$ref)return [$k,$r];
 throw new DomainException('Producto ajeno a esta jornada.');
}
function gyd1621Areas(array $r):array{
 return (!empty($r['precarga_hidalgo'])||!empty($r['tuxtla_fisico_general']))?['MOSTRADOR','PIQUEO','ALMACEN','BODEGA']:['MOSTRADOR','PIQUEO','ALMACEN'];
}
function gyd1621Values(array $r):array{
 $v=[];foreach(gyd1621Areas($r) as $a)$v[$a]=$a==='BODEGA'&&!empty($r['precarga_hidalgo'])?(int)($r['bodega_vigente169']??$r['bodega_precargada']??0):(int)($r['capturas'][$a]['fisico']??0);return $v;
}
function gyd1621Changes(array $r,array $input):array{
 $before=gyd1621Values($r);if(count($input)!==count($before)||array_diff_key($input,$before)||array_diff_key($before,$input))throw new DomainException('Áreas inválidas. Actualiza el formulario.');
 $changes=[];foreach($before as $a=>$old){$new=gyd1620Qty($input[$a]);if($new===$old)continue;$net=$a==='BODEGA'&&!empty($r['precarga_hidalgo'])?(int)($r['bodega_neto169']??0):(int)($r['capturas'][$a]['neto']??0);if($new-$net<0)throw new DomainException('Físico normalizado negativo en '.$a.'. Revisa la conciliación original.');$changes[$a]=['antes'=>$old,'despues'=>$new];}
 if(!$changes)throw new DomainException('No se modificó ninguna cantidad.');return $changes;
}
function gyd1621Corrected(array $r,array $cs,array $cierres,array $changes,array $meta):array{
 $areas=!empty($r['tuxtla_fisico_general'])?['MOSTRADOR','PIQUEO','ALMACEN','BODEGA']:['MOSTRADOR','PIQUEO','ALMACEN'];
 $ordered=[];foreach($areas as $a)if(isset($cs[$a]))$ordered[$a]=$cs[$a];
 if(!empty($r['precarga_hidalgo'])&&isset($changes['BODEGA'])){
  if(!is_numeric($r['referencia_general']??null))throw new DomainException('Referencia general de Hidalgo no disponible.');
  $r['bodega_vigente169']=$changes['BODEGA']['despues'];$r['referencia']=(int)$r['referencia_general']-$r['bodega_vigente169'];
  $r['bodega_corregida1621']=true;
 }
 $r['capturas']=$ordered;$r['fisico']=array_sum(array_column($ordered,'fisico'));
 $r['neto']=array_sum(array_column($ordered,'neto'))+(int)($r['bodega_neto169']??0);
 $r['dif']=$r['fisico']-$r['neto']-(int)$r['referencia'];$r['dif_preliminar']=$r['dif'];
 $r['pendientes']=0;$r['revisiones']=array_sum(array_column($ordered,'revisiones'));
 $r['obligatorio']=(int)$r['referencia']!==0||$r['fisico']!==0||$r['neto']!==0;
 $r['estado']=$r['dif']<0?'FALTANTE ACLARADO':($r['dif']>0?'SOBRANTE ACLARADO':'CUADRADO');
 $r['motivo']=($r['dif']<0?'FALTANTE':($r['dif']>0?'SOBRANTE':'CUADRADO')).' TRAS CORRECCIÓN ADMINISTRATIVA';
 $r['huella']=hash('sha256',InventariosSucExcel::json([$ordered,array_intersect_key($cierres,array_flip($areas)),$r['hallazgo_estado']??null]));
 $r['correccion_admin1621']=$meta;return $r;
}
function gyd1620Overlay(array $s,array $jj,string $type):array{
 if($type!=='FARMACIA'||empty($jj['cerrado_en'])||empty($jj['resumen_json']))return $s;
 $snap=json_decode($jj['resumen_json'],true,512,JSON_THROW_ON_ERROR);
 foreach($snap['FARMACIA']??[] as $official){
  if(empty($official['correccion_admin1621'])&&empty($official['correccion_almacen1620']))continue;$id=(int)$official['ref_id'];if(!isset($s['rows'][$id]))continue;$r=&$s['rows'][$id];
  foreach(['fisico','neto','dif','motivo','referencia','bodega_vigente169','bodega_corregida1621','correccion_admin1621','correccion_almacen1620'] as $k)if(array_key_exists($k,$official))$r[$k]=$official[$k];
  $r['pendiente']=false;$r['estado']=(int)$official['dif']===0?'CUADRADO':'DIFERENCIA DOCUMENTADA';$r['areas_oficial1621']=gyd1621Values($official);unset($r);
 }return $s;
}
function gyd1621Apply(PDO $db,array $u,int $j,int $ref,array $input,string $reason,string $token):array{
 if(($u['rol']??'')!=='ADMINISTRADOR')throw new DomainException('Solo ADMINISTRADOR.');$reason=trim($reason);if(strlen($reason)<8||strlen($reason)>500)throw new DomainException('Explica el error de captura (8 a 500 bytes).');
 return gydInvTx($db,function()use($db,$u,$j,$ref,$input,$reason,$token){
  $jj=gyd1620Closed($db,$j,true);$snap=json_decode($jj['resumen_json'],true,512,JSON_THROW_ON_ERROR);[$key,$r]=gyd1620Find($snap,$ref);
  if(!hash_equals(gyd1620Token($r),$token))throw new DomainException('El producto cambió. Abre de nuevo la corrección.');
  $oldCs=array_column(gyd1620Query($db,'SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND ref_id=? FOR UPDATE',[$j,$ref])->fetchAll(PDO::FETCH_ASSOC),null,'area');
  gyd1620Validate($r,$oldCs);$changes=gyd1621Changes($r,$input);
  $oldResult=gyd1620Query($db,"SELECT * FROM inventarios_suc_resultados WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id=? FOR UPDATE",[$j,$ref])->fetch(PDO::FETCH_ASSOC)?:null;
  $cierres=array_column(gyd1620Query($db,'SELECT area,cerrado_en FROM inventarios_suc_areas WHERE jornada_id=? ORDER BY area',[$j])->fetchAll(PDO::FETCH_ASSOC),'cerrado_en','area');
  foreach(gyd1621Areas($r) as $a)if(!($a==='BODEGA'&&!empty($r['precarga_hidalgo']))&&empty($cierres[$a]))throw new DomainException('Cierre de área incompleto.');
  $meta=['cambios'=>$changes,'motivo'=>$reason,'usuario_id'=>(int)$u['id'],'usuario'=>$u['nombre'],'fecha'=>gyd1620Query($db,'SELECT NOW()')->fetchColumn(),'etapa_original'=>(int)($r['conteo_etapa']??1)];
  foreach($changes as $a=>$ch){
   // Hidalgo Bodega: corrección oficial separada, nunca sobrescribir precarga ni respuestas históricas CDH09.
   if($a==='BODEGA'&&!empty($r['precarga_hidalgo']))continue;
   if(isset($oldCs[$a]))gyd1620Query($db,'UPDATE inventarios_suc_area_capturas SET fisico=?,usuario_nombre=?,contado_en=NOW(),version=version+1,revisiones=revisiones+1 WHERE jornada_id=? AND ref_id=? AND area=?',[$ch['despues'],$u['nombre'],$j,$ref,$a]);
   else gyd1620Query($db,'INSERT INTO inventarios_suc_area_capturas(jornada_id,area,ref_id,fisico,neto,ubicacion,nota,usuario_nombre,contado_en,revisiones) VALUES(?,?,?,?,0,?,?,?,NOW(),?)',[$j,$a,$ref,$ch['despues'],(string)($r['ubicacion']??''),'',$u['nombre'],max(1,(int)($r['conteo_etapa']??1))]);
  }
  $cs=array_column(gyd1620Query($db,'SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND ref_id=?',[$j,$ref])->fetchAll(PDO::FETCH_ASSOC),null,'area');
  foreach($oldCs as $a=>$v)if(!isset($changes[$a])&&($cs[$a]??null)!==$v)throw new RuntimeException('Otra área cambió.');
  foreach($changes as $a=>$ch)if(!($a==='BODEGA'&&!empty($r['precarga_hidalgo']))&&((int)($cs[$a]['fisico']??-1)!==$ch['despues']||(int)($cs[$a]['neto']??0)!==(int)($oldCs[$a]['neto']??0)))throw new RuntimeException('Verificación de área fallida.');
  $after=gyd1621Corrected($r,$cs,$cierres,$changes,$meta);$delta=0;foreach($changes as $ch)$delta+=$ch['despues']-$ch['antes'];
  if($after['dif']!==(int)$r['dif']+$delta||$after['neto']!==(int)$r['neto'])throw new RuntimeException('La diferencia recalculada no coincide.');
  if($after['dif']===0)gyd1620Query($db,"DELETE FROM inventarios_suc_resultados WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id=?",[$j,$ref]);
  else gyd1620Query($db,"INSERT INTO inventarios_suc_resultados(jornada_id,tipo,ref_id,motivo,huella) VALUES(?,'FARMACIA',?,?,?) ON DUPLICATE KEY UPDATE motivo=VALUES(motivo),huella=VALUES(huella)",[$j,$ref,$after['motivo'],$after['huella']]);
  $snap['FARMACIA'][$key]=$after;gyd1620Query($db,'UPDATE inventarios_suc_jornadas SET resumen_json=? WHERE id=?',[InventariosSucExcel::json($snap),$j]);
  $audit=$meta+['ref'=>$ref,'tipo'=>'FARMACIA','codigo'=>$r['barras']?:$r['articulo'],'descripcion'=>$r['descripcion'],'antes_oficial'=>$r,'despues_oficial'=>$after,'resultado_anterior'=>$oldResult];
  gyd1620Query($db,'INSERT INTO inventarios_suc_auditoria(importacion_id,jornada_id,accion,usuario_id,usuario_nombre,rol,datos) VALUES(?,?,?,?,?,?,?)',[$jj['importacion_id'],$j,'CORREGIR_DATO1621',$u['id'],$u['nombre'],$u['rol'],InventariosSucExcel::json($audit)]);
  gyd1620Query($db,'INSERT INTO gyd_v155_eventos(jornada_id,usuario_id,accion,datos) VALUES(?,?,?,?)',[$j,$u['id'],'CORREGIR_DATO1621',InventariosSucExcel::json($meta+['ref'=>$ref,'tipo'=>'FARMACIA','codigo'=>$audit['codigo'],'descripcion'=>$r['descripcion'],'dif_antes'=>$r['dif'],'dif_despues'=>$after['dif'],'actor_nombre'=>$u['nombre'],'actor_rol'=>$u['rol']])]);return $after;
 },static function(array $codes):void{error_log('GYD1621 retry '.implode(',',$codes));},true);
}