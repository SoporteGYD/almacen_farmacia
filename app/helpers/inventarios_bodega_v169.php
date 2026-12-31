<?php
declare(strict_types=1);
require_once __DIR__.'/inventarios_final_v1618.php';
// Hidalgo: independent blind warehouse recounts. Original frozen rows are never changed.
function gyd169q(PDO $db,string $sql,array $args=[]):PDOStatement{$s=$db->prepare($sql);$s->execute($args);return $s;}
function gyd169Bound(PDO $db,int $j):?array{
 $r=gyd169q($db,"SELECT c.usuario_id,u.nombre,u.estado,u.rol,u.usuario FROM gyd_v169_bodega_config c JOIN usuarios u ON u.id=c.usuario_id WHERE c.jornada_id=?",[$j])->fetch(PDO::FETCH_ASSOC);return $r?:null;
}
function gyd169Event(PDO $db,int $j,int $uid,string $name,string $action,array $data):void{
 $data+=['area'=>'BODEGA','tipo'=>'FARMACIA','actor_nombre'=>$name,'actor_rol'=>'BODEGA'];
 gyd169q($db,'INSERT INTO gyd_v155_eventos(jornada_id,usuario_id,accion,datos) VALUES(?,?,?,?)',[$j,$uid,$action,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}
function gyd169NewTask(PDO $db,int $j,string $type,int $ref,int $stage):void{
 if($type!=='FARMACIA'||!gyd164bMeta($db,$j))return;
 $u=gyd169Bound($db,$j);if(!$u||(int)$u['estado']!==1||$u['rol']!=='BODEGA'||$u['usuario']!=='CDH09')throw new DomainException('Configura primero la cuenta exclusiva CDH09 para esta jornada de Hidalgo.');
 gyd169q($db,'INSERT INTO gyd_v169_bodega(jornada_id,ref_id,etapa,usuario_id) VALUES(?,?,?,?)',[$j,$ref,$stage,(int)$u['usuario_id']]);
}
function gyd169TaskMap(PDO $db,int $j):array{
 $a=[];foreach(gyd169q($db,'SELECT * FROM gyd_v169_bodega WHERE jornada_id=? ORDER BY etapa',[$j])->fetchAll(PDO::FETCH_ASSOC) as $r)$a[(int)$r['ref_id']][(int)$r['etapa']]=$r;return $a;
}
function gyd169Sent(?array $t):bool{return $t!==null&&$t['enviado_en']!==null&&$t['fisico']!==null;}
function gyd169Overlay(array $r,array $tasks,int $stage):array{
 $r['bodega_original169']=(int)$r['bodega_precargada'];$r['bodega_vigente169']=$r['bodega_original169'];$r['bodega_etapa169']=1;
 foreach([2,3,4] as $n)if($n<=$stage&&gyd169Sent($tasks[$n]??null)){$r['bodega_vigente169']=(int)$tasks[$n]['fisico'];$r['bodega_etapa169']=$n;}
 $r['referencia']=$r['referencia_general']===null?null:(int)$r['referencia_general']-$r['bodega_vigente169'];
 return $r;
}
function gyd169Calculate(array $r,array $ids,array $caps,array $req,array $adjust,bool $closed,array $areas,array $tasks):array{
 $calc=static fn(array $requests)=>EquiposInventarioV155::calculate($ids,$caps,$requests,$adjust,(int)$r['referencia'],$closed,$areas);
 $z=$calc($req);$target=0;foreach([2,3,4] as $n)if(isset($req[$n])&&($n<=$z['etapa']||($z['pendiente']&&$n===$z['etapa']+1)))$target=$n;
 if($closed&&$target&&isset($tasks[$target])){
  $sent=gyd169Sent($tasks[$target]);$z['esperadas']++;if($sent)$z['respuesta']++;
  if(!$sent&&$z['etapa']===$target){$answers=$z['respuesta'];$expected=$z['esperadas'];$z=$calc(array_filter($req,fn($k)=>$k<$target,ARRAY_FILTER_USE_KEY));$z['pendiente']=true;$z['respuesta']=$answers;$z['esperadas']=$expected;}
 }
 // Prior stages with incomplete warehouse responses must never be skipped, even with inconsistent imported data.
 foreach([2,3,4] as $n)if(isset($tasks[$n])&&!gyd169Sent($tasks[$n])&&$n<=$z['etapa']){$z=$calc(array_filter($req,fn($k)=>$k<$n,ARRAY_FILTER_USE_KEY));$z['pendiente']=true;break;}
 $r=gyd169Overlay($r,$tasks,(int)$z['etapa']);
 if($z['fisico']!==null&&$r['referencia']!==null)$z['dif']=$z['fisico']-$z['neto']-$r['referencia'];
 $r['bodega_tareas169']=$tasks;return [$r,$z];
}
// Legacy official report is called inside the publication transaction after the area captures were written.
function gyd169Official(PDO $db,int $j,array $rows):array{
 if(!gyd169q($db,'SELECT 1 FROM inventarios_suc_area_capturas WHERE jornada_id=? LIMIT 1',[$j])->fetchColumn())return $rows;
 $tasks=gyd169TaskMap($db,$j);if(!$tasks)return $rows;
 $nets=[];foreach(gyd169q($db,"SELECT ref_id,etapa,neto,motivo FROM gyd_v155_ajustes WHERE jornada_id=? AND tipo='FARMACIA' AND area='BODEGA'",[$j])->fetchAll(PDO::FETCH_ASSOC) as $a)$nets[(int)$a['ref_id']][(int)$a['etapa']]=$a;
 foreach($rows as &$r){$t=$tasks[(int)$r['ref_id']]??[];if(!$t)continue;$r=gyd169Overlay($r,$t,gyd1618Max($j));$a=$nets[(int)$r['ref_id']][$r['bodega_etapa169']]??null;$r['bodega_neto169']=(int)($a['neto']??0);$r['bodega_motivo169']=(string)($a['motivo']??'');}unset($r);return $rows;
}
// Only the bound CDH09 account may read or write these tasks. Never returns reference quantities.
function gyd169Journey(PDO $db,int $j,int $uid,bool $lock=false):?array{
 $sql="SELECT j.id,j.nombre,m.iniciado,m.primer_conteo_sellado_en FROM inventarios_suc_jornadas j JOIN gyd_v169_bodega_config c ON c.jornada_id=j.id JOIN usuarios u ON u.id=c.usuario_id JOIN gyd_v164b_hidalgo h ON h.jornada_id=j.id JOIN gyd_v155_jornadas m ON m.jornada_id=j.id WHERE j.id=? AND c.usuario_id=? AND u.usuario='CDH09' AND u.rol='BODEGA' AND u.estado=1 AND j.sucursal_id=3 AND j.activa=1 AND j.cancelado_en IS NULL AND j.cerrado_en IS NULL AND m.publicado_en IS NULL";
 $r=gyd169q($db,$sql.($lock?' FOR UPDATE':''),[$j,$uid])->fetch(PDO::FETCH_ASSOC);return $r?:null;
}
function gyd169Journeys(PDO $db,int $uid):array{return gyd169q($db,"SELECT j.id,j.nombre FROM gyd_v169_bodega_config c JOIN inventarios_suc_jornadas j ON j.id=c.jornada_id JOIN gyd_v164b_hidalgo h ON h.jornada_id=j.id JOIN gyd_v155_jornadas m ON m.jornada_id=j.id WHERE c.usuario_id=? AND j.sucursal_id=3 AND j.activa=1 AND j.cancelado_en IS NULL AND j.cerrado_en IS NULL AND m.publicado_en IS NULL ORDER BY j.id DESC",[$uid])->fetchAll(PDO::FETCH_ASSOC);}
function gyd169PublicTasks(PDO $db,int $j,int $uid,int $stage):array{
 if(!in_array($stage,gyd1618Stages($j,2),true)||!($jj=gyd169Journey($db,$j,$uid))||!$jj['iniciado']||!$jj['primer_conteo_sellado_en'])return [];
 $sql="SELECT t.ref_id,t.etapa,t.fisico,t.version,t.enviado_en,t.nota,COALESCE(r.articulo,h.codigo) articulo,COALESCE(r.barras,h.codigo) barras,COALESCE(r.descripcion,h.descripcion) descripcion,COALESCE(b.producto_id,r.producto_id) producto_id FROM gyd_v169_bodega t JOIN gyd_v155_solicitudes s ON s.jornada_id=t.jornada_id AND s.tipo='FARMACIA' AND s.ref_id=t.ref_id AND s.etapa=t.etapa LEFT JOIN inventarios_suc_detalle d ON d.jornada_id=t.jornada_id AND d.id=t.ref_id LEFT JOIN inventarios_suc_importacion_detalle r ON r.id=d.referencia_id LEFT JOIN inventarios_suc_farmacia_hallazgos h ON h.jornada_id=t.jornada_id AND h.id=t.ref_id LEFT JOIN gyd_v164b_saldos b ON b.jornada_id=t.jornada_id AND b.ref_id=t.ref_id WHERE t.jornada_id=? AND t.usuario_id=? AND t.etapa=? ORDER BY descripcion,t.ref_id";
 $rows=gyd169q($db,$sql,[$j,$uid,$stage])->fetchAll(PDO::FETCH_ASSOC);
 // A manually approved alias can have a different catalog ID. Use the recorded source identity, not fuzzy matching.
 $aliases=[];foreach(gyd169q($db,"SELECT datos FROM gyd_v155_eventos WHERE jornada_id=? AND accion='RESOLVER_PRECARGA_BODEGA'",[$j])->fetchAll(PDO::FETCH_COLUMN) as $raw){$d=json_decode($raw,true);if(is_array($d)&&!empty($d['ref'])&&!empty($d['producto_id']))$aliases[(int)$d['ref']]=[(int)$d['producto_id'],(string)($d['codigo']??'')];}
 $locations=[];foreach(gyd169q($db,"SELECT DISTINCT producto_id,COALESCE(NULLIF(TRIM(ubicacion),''),'SIN UBICACION') ubicacion FROM producto_existencias WHERE UPPER(TRIM(sucursal)) IN ('CD HIDALGO','CIUDAD HIDALGO') ORDER BY producto_id,ubicacion")->fetchAll(PDO::FETCH_ASSOC) as $l)$locations[(int)$l['producto_id']][]=$l['ubicacion'];
 foreach($rows as &$r){$alias=$aliases[(int)$r['ref_id']]??null;$pid=$alias?$alias[0]:(int)$r['producto_id'];$r['ubicaciones']=$locations[$pid]??[];$r['codigo_bodega']=$alias?$alias[1]:'';unset($r['producto_id']);}unset($r);return $rows;
}
function gyd169Write(PDO $db,array $u,int $j,int $stage,string $action,int $ref,mixed $quantity,int $version,string $note,bool $confirm):int{
 if(!in_array($stage,gyd1618Stages($j,2),true))throw new DomainException('Etapa inválida.');$uid=(int)$u['id'];
 return gydInvTx($db,function()use($db,$u,$uid,$j,$stage,$action,$ref,$quantity,$version,$note,$confirm){
  // Same jornada lock order as the Farmacia controller; serializes requests, sends and publication.
  if(!gyd169q($db,'SELECT id FROM inventarios_suc_jornadas WHERE id=? FOR UPDATE',[$j])->fetchColumn())throw new DomainException('Jornada no disponible.');
  $jj=gyd169Journey($db,$j,$uid);if(!$jj||!$jj['iniciado']||!$jj['primer_conteo_sellado_en'])throw new DomainException('Espera el sellado del Conteo 1.');
  if($action==='guardar'){
   if(!is_string($quantity)||!preg_match('/^\d{1,9}$/D',$quantity)||strlen($note)>1000)throw new DomainException('Cantidad o nota inválida.');
   $t=gyd169q($db,'SELECT version,enviado_en,fisico FROM gyd_v169_bodega WHERE jornada_id=? AND ref_id=? AND etapa=? AND usuario_id=? FOR UPDATE',[$j,$ref,$stage,$uid])->fetch(PDO::FETCH_ASSOC);
   if(!$t||$t['enviado_en']!==null||(int)$t['version']!==$version)throw new DomainException('Captura no disponible o modificada. Actualiza.');
   gyd169q($db,'UPDATE gyd_v169_bodega SET fisico=?,nota=?,version=version+1,guardado_en=NOW() WHERE jornada_id=? AND ref_id=? AND etapa=? AND usuario_id=?',[(int)$quantity,$note,$j,$ref,$stage,$uid]);
   gyd169Event($db,$j,$uid,$u['nombre'],'BODEGA169_GUARDAR',['ref'=>$ref,'etapa'=>$stage,'antes'=>$t['fisico'],'fisico'=>(int)$quantity,'motivo'=>$note]);return 1;
  }
  if($action!=='enviar'||!$confirm)throw new DomainException('Confirma el envío de la etapa.');
  $pending=gyd169q($db,'SELECT ref_id,fisico,nota FROM gyd_v169_bodega WHERE jornada_id=? AND etapa=? AND usuario_id=? AND enviado_en IS NULL FOR UPDATE',[$j,$stage,$uid])->fetchAll(PDO::FETCH_ASSOC);
  if(!$pending)throw new DomainException('No hay nuevas capturas para enviar.');foreach($pending as $t)if($t['fisico']===null)throw new DomainException('Completa todos los códigos solicitados de esta etapa antes de enviar.');
  gyd169q($db,'UPDATE gyd_v169_bodega SET enviado_en=NOW(),version=version+1 WHERE jornada_id=? AND etapa=? AND usuario_id=? AND enviado_en IS NULL',[$j,$stage,$uid]);
  foreach($pending as $t)gyd169Event($db,$j,$uid,$u['nombre'],'BODEGA169_ENVIAR',['ref'=>(int)$t['ref_id'],'etapa'=>$stage,'fisico'=>(int)$t['fisico'],'motivo'=>$t['nota']]);return count($pending);
 },static function(array $c):void{error_log('Bodega169 retry '.implode(',',$c));},true);
}
