<?php
final class InventariosCiegoRevision {
 public static function pendientes(array $res):array {
  $out=[];foreach($res['filas'] as $r){if($r['estado']!=='CUADRADO')$out[(int)$r['producto_id']]=true;}
  return $out;
 }
 public static function evaluar(array $res,array $live,array $saved,array $moves):array {
  $out=[];foreach(self::pendientes($res) as $pid=>$_){
   $orig=[];$locs=[];$name='';$code='';foreach($res['filas'] as $r){if((int)$r['producto_id']!==$pid)continue;$orig[$r['ubicacion']]=$r;$locs[$r['ubicacion']]=true;foreach($r['ubicaciones_sistema']??[] as $l=>$q)$locs[$l]=true;$name=$r['descripcion'];$code=$r['codigo'];}
   foreach($live as $r)if((int)$r['producto_id']===$pid&&(int)$r['existencia']!==0)$locs[$r['ubicacion']]=true;
   $p=$saved[$pid]??[];foreach($p['capturas']??[] as $l=>$r)$locs[$l]=true;
   $rows=[];$system=0;$physical=0;$complete=true;
   foreach($locs as $loc=>$_l){$l=$live[$pid.':'.$loc]??[];$stock=(int)($l['existencia']??0);$system+=$stock;$c=$p['capturas'][$loc]??null;$o=$orig[$loc]??null;
    if(!$c&&$o&&$o['fisico']!==null&&$o['sistema_captura']!==null)$c=['fisico'=>$o['fisico'],'referencia'=>$o['sistema_captura'],'contado_en'=>$o['contado_en'],'usuario'=>$o['usuario'],'tipo'=>'CONTEO CIEGO','nota'=>$o['nota']??''];
    $a=['revision'=>'Sin captura de reverificación','fisico_conciliado'=>null,'diferencia'=>null,'movimientos'=>[]];
    if($c&&($xyz=InventariosMovimientos::location($loc))!==null){[$rack,$nivel,$zona]=array_map('intval',explode(':',$xyz));$a=InventariosMovimientos::calculate($c+['rack'=>$rack,'nivel'=>$nivel,'zona'=>$zona,'existencia_al_contar'=>$c['referencia'],'existencia'=>$c['referencia']],$stock,$moves[$pid]??[],(string)($l['updated_at']??''));}
    if($a['revision']!==''||$a['fisico_conciliado']===null)$complete=false;else $physical+=(int)$a['fisico_conciliado'];
    $rows[$loc]=['ubicacion'=>$loc,'sistema'=>$stock,'captura'=>$c,'analisis'=>$a,'original'=>$o];
   }
   $diff=$complete?$physical-$system:null;$distribution=false;foreach($rows as $r)if(($r['analisis']['diferencia']??0)!==0)$distribution=true;
   $status=!$complete?'PENDIENTE DE REVERIFICACIÓN':($diff<0?'FALTANTE CONFIRMADO':($diff>0?'SOBRANTE CONFIRMADO':($distribution?'CUADRA GENERAL · DIFERENCIA DE DISTRIBUCIÓN':'CUADRADO TRAS REVERIFICACIÓN')));
   $out[$pid]=['producto_id'=>$pid,'codigo'=>$code,'descripcion'=>$name,'filas'=>$rows,'sistema'=>$system,'fisico'=>$complete?$physical:null,'diferencia'=>$diff,'completo'=>$complete,'estado'=>$status,'aclaracion'=>$p['aclaracion']??null,'localizaciones'=>$p['localizaciones']??[]];
   $out[$pid]['huella']=hash('sha256',json_encode([$rows,$status],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
   if($out[$pid]['aclaracion']&&($out[$pid]['aclaracion']['huella']??'')!==$out[$pid]['huella'])$out[$pid]['aclaracion']=null;
  }return $out;
 }
 public static function observacion(array $p):string {
  $s=[];foreach($p['filas'] as $l=>$r){$o=$r['original'];if($o)$s[]="Conteo ciego en $l: sistema al contar ".$o['sistema_captura'].', físico '.$o['fisico'].', diferencia al cierre '.($o['diferencia']??'por verificar').'.';$c=$r['captura'];$a=$r['analisis'];if($c){$s[]=$c['tipo'].' en '.$l.': '.$c['fisico'].' piezas, sistema de referencia '.$c['referencia'].', por '.$c['usuario'].' el '.$c['contado_en'].'. '.($c['nota']??'').' '.InventariosMovimientos::text($a).' Sistema al corte '.$r['sistema'].'; físico conciliado '.($a['fisico_conciliado']??'pendiente').'.';}else $s[]="Pendiente verificar $l (sistema {$r['sistema']}).";}
  foreach($p['localizaciones'] as $x)$s[]='Se comprobó ausencia en '.$x['origen'].'; mercancía localizada en '.$x['destino'].' ('.$x['fisico'].' piezas). '.$x['usuario'].' · '.$x['fecha'].'.';
  $s[]=$p['estado'].($p['completo']?': sistema '.$p['sistema'].', físico conciliado '.$p['fisico'].', diferencia '.$p['diferencia'].'.':'');
  if($p['completo']&&$p['diferencia']===0&&$p['estado']!=='CUADRADO TRAS REVERIFICACIÓN')$s[]='No existe diferencia general en el producto. Informar al encargado para revisar la distribución.';
  if($p['completo']&&$p['diferencia']!==0)$s[]='Después de verificar las ubicaciones y los movimientos, persiste la diferencia. '.($p['aclaracion']?'Aclaración registrada con '.$p['aclaracion']['persona'].': '.$p['aclaracion']['explicacion'].'; conclusión: '.$p['aclaracion']['conclusion'].' ('.$p['aclaracion']['usuario'].' · '.$p['aclaracion']['fecha'].').':'Pendiente de aclaración con el encargado de bodega.');
  return implode("\n",$s);
 }
}
