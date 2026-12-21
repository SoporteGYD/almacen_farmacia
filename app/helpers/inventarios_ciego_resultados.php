<?php
require_once __DIR__.'/inventarios_movimientos.php';
final class InventariosCiegoResultados {
 public static function ubicacion(string $s): string {
  $loc=InventariosMovimientos::location($s);
  if($loc===null)return 'SIN UBICACION';
  [$r,$n,$z]=array_map('intval',explode(':',$loc));
  if(min($r,$n,$z)<1||max($r,$n,$z)>999)return 'SIN UBICACION';
  return sprintf('R%dN%dZ%02d',$r,$n,$z);
 }
 public static function key(array $r): string {return $r['producto_id'].':'.$r['ubicacion'];}
 public static function construir(array $inicio,array $actual,array $capturas,array $movimientos,string $desde): array {
  $all=$capturas;
  $referencias=[];
  foreach($actual as $r){if((int)$r['existencia']>0)$referencias[(int)$r['producto_id']][$r['ubicacion']]=(int)$r['existencia'];}
  $rows=[];$products=[];
  foreach($all as $k=>$r){
   $c=$capturas[$k]??null;$stock=(int)($actual[$k]['existencia']??0);$initial=(int)($inicio[$k]['existencia']??0);
   if(!$c&&!$stock&&!$initial)continue;
   $loc=$r['ubicacion'];$m=$movimientos[(int)$r['producto_id']]??[];
   $phys=$c?(int)$c['fisico']:null;$rev='';$net=0;$adj=null;$diff=null;$evidence=[];
   if($c){
    [$rack,$nivel,$zona]=array_map('intval',explode(':',InventariosMovimientos::location($loc)??'0:0:0'));
    $a=InventariosMovimientos::calculate(['fisico'=>$phys,'contado_en'=>$c['contado_en'],'rack'=>$rack,'nivel'=>$nivel,'zona'=>$zona,'existencia_al_contar'=>(int)$c['referencia'],'existencia'=>(int)$c['referencia']],$stock,$m,(string)($actual[$k]['updated_at']??''));
    $rev=$a['revision'];$net=$a['neto'];$adj=$a['fisico_conciliado'];$diff=$a['diferencia'];$evidence=$a['movimientos'];
    if($loc==='SIN UBICACION'){$rev='Ubicación del sistema no identificada';$adj=$diff=null;}
   }
   $row=['producto_id'=>(int)$r['producto_id'],'codigo'=>$r['codigo'],'descripcion'=>$r['descripcion'],'ubicacion'=>$loc,'sistema_inicio'=>$initial,'sistema_captura'=>$c?(int)$c['referencia']:null,'sistema'=>$stock,'fisico'=>$phys,'conciliado'=>$adj,'diferencia'=>$diff,'revision'=>$rev,'movimientos'=>$evidence,'neto'=>$net,'usuario'=>$c['usuario_nombre']??'','contado_en'=>$c['contado_en']??null,'nota'=>$c['nota']??'','estado'=>$rev?'POR VERIFICAR':(!$c?'NO CAPTURADO':($diff===0?'CUADRADO':($diff<0?'FALTANTE':'SOBRANTE')))];
   $row['ubicaciones_sistema']=$referencias[$row['producto_id']]??[];
   $otras=array_diff_key($row['ubicaciones_sistema'],[$loc=>true,'SIN UBICACION'=>true]);
   $row['ubicacion_equivocada']=$phys>0 && (int)$c['referencia']===0 && $stock===0 && (!array_key_exists($k,$actual)||!empty($otras));
   // Zero balance with positive stock in another location is a location discrepancy, not a confirmed surplus.
   $rows[]=$row;
  }
  return self::resumir($rows);
 }
 /** Project legacy snapshots without consulting or changing live inventory. */
 public static function historico(array $res): array {
  if(($res['alcance']??'')==='SELECTIVO')return $res;
  $refs=[];$rows=[];
  foreach($res['filas']??[] as $r){if((int)$r['sistema']>0)$refs[(int)$r['producto_id']][$r['ubicacion']]=(int)$r['sistema'];}
  foreach($res['filas']??[] as $r){
   if($r['fisico']===null)continue;
   $r['ubicaciones_sistema']=$refs[(int)$r['producto_id']]??[];
   // Older snapshots do not preserve whether a zero-stock location existed.
   $otras=array_diff_key($r['ubicaciones_sistema'],[$r['ubicacion']=>true,'SIN UBICACION'=>true]);
   $r['ubicacion_equivocada']=(int)$r['fisico']>0 && (int)$r['sistema']===0 && (int)$r['sistema_captura']===0 && !empty($otras);
   if(!$r['ubicacion_equivocada'] && (int)$r['fisico']>0 && (int)$r['sistema']===0 && (int)$r['sistema_captura']===0){
    $r['revision']=trim($r['revision'].' Ubicación histórica sin saldo; verificar si estaba registrada.');
   }
   $rows[]=$r;
  }
  $out=self::resumir($rows);$out['historico_adaptado']=true;return $out;
 }
 private static function resumir(array $rows):array {
  $products=[];
  foreach($rows as &$r){
   $wrong=!empty($r['ubicacion_equivocada']);$rev=$r['revision']!=='';$diff=$r['diferencia'];
   $r['estado']=$wrong?('UBICACIÓN EQUIVOCADA'.($rev?' · POR VERIFICAR':'')):($rev?'POR VERIFICAR':($diff===0?'CUADRADO':($diff<0?'POSIBLE FALTANTE':'POSIBLE SOBRANTE')));
   if($wrong){$r['revision_ubicacion']='Producto encontrado en una ubicación sin saldo en sistema al contar ni al cierre. Revisar las ubicaciones registradas; no es sobrante confirmado.';$r['diferencia_local']=$diff;$r['diferencia']=null;}
   $pid=(int)$r['producto_id'];
   if(!isset($products[$pid]))$products[$pid]=['codigo'=>$r['codigo'],'descripcion'=>$r['descripcion'],'sistema'=>0,'fisico'=>0,'revision'=>false,'ubicaciones'=>false,'diferencias'=>false,'faltante'=>false,'sobrante'=>false,'ubicaciones_sistema'=>$r['ubicaciones_sistema']];
   $p=&$products[$pid];$p['sistema']+=(int)$r['sistema'];$p['fisico']+=(int)($r['conciliado']??0);$p['revision']=$p['revision']||$rev;$p['ubicaciones']=$p['ubicaciones']||$wrong;$p['faltante']=$p['faltante']||(!$wrong&&!$rev&&$diff<0);$p['sobrante']=$p['sobrante']||(!$wrong&&!$rev&&$diff>0);unset($p);
  }unset($r);
  $tot=['cuadrados'=>0,'faltantes'=>0,'sobrantes'=>0,'revision'=>0,'ubicaciones'=>0];
  foreach($products as &$p){
   $p['diferencia']=($p['revision']||$p['ubicaciones']||($p['faltante']&&$p['sobrante']))?null:$p['fisico']-$p['sistema'];
   if($p['ubicaciones']){$key='ubicaciones';$p['estado']='UBICACIÓN EQUIVOCADA'.($p['revision']?' · POR VERIFICAR':'');}
   elseif($p['revision']||($p['faltante']&&$p['sobrante'])){$key='revision';$p['estado']=$p['revision']?'POR VERIFICAR':'DIFERENCIAS POR UBICACIÓN · REVISAR';}
   elseif($p['faltante']){$key='faltantes';$p['estado']='POSIBLE FALTANTE';}
   elseif($p['sobrante']){$key='sobrantes';$p['estado']='POSIBLE SOBRANTE';}
   else{$key='cuadrados';$p['estado']='CUADRADO';}$tot[$key]++;
  }unset($p);
  usort($rows,fn($a,$b)=>[$a['descripcion'],$a['ubicacion']]<=>[$b['descripcion'],$b['ubicacion']]);return ['alcance'=>'SELECTIVO','filas'=>$rows,'productos'=>array_values($products),'totales'=>$tot];
 }
}
