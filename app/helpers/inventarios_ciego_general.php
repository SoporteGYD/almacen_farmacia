<?php
final class InventariosCiegoGeneral {
 public static function latest(array $captures):array {
  $out=[];foreach($captures as $c){$k=InventariosCiegoResultados::key($c);$old=$out[$k]??null;if(!$old||[$c['contado_en'],(int)$c['folio'],(int)($c['orden']??0)]>=[$old['contado_en'],(int)$old['folio'],(int)($old['orden']??0)])$out[$k]=$c;}return $out;
 }
 /** Only evaluated locations are exposed. The reference set stays internal. */
 public static function clasificar(array $res,array $confirmadas=[]):array {
  $groups=[];foreach($res['filas']??[] as $r)$groups[(int)$r['producto_id']][]=$r;
  $out=[];$counts=[];
  foreach($groups as $pid=>$rows){$refs=[];$seen=[];$system=0;$physical=0;$uncertain=false;$dist=false;$wrong=false;
   foreach($rows as $r){foreach($r['ubicaciones_sistema']??[] as $l=>$q)if((int)$q>0)$refs[$l]=(int)$q;$seen[$r['ubicacion']]=true;$system+=(int)$r['sistema'];$physical+=(int)($r['conciliado']??0);$uncertain=$uncertain||!empty($r['revision'])||$r['conciliado']===null;$dist=$dist||((int)($r['conciliado']??0)!==(int)$r['sistema']);$wrong=$wrong||!empty($r['ubicacion_equivocada']);}
   $pending=count(array_diff_key($refs,$seen));$diff=$uncertain?null:$physical-$system;$complete=!$pending&&!$uncertain;
   $status='POR VERIFICAR';$obs='Se requiere comprobar cantidades, ubicaciones o movimientos.';
   if($uncertain){$status='POR VERIFICAR';}
   elseif($pending){if(!$dist&&!$wrong){$status='CUADRADO EN UBICACIÓN · PENDIENTE GENERAL';$obs='Las ubicaciones revisadas coinciden. Existen otras ubicaciones por contar; no se ha evaluado la existencia general.';}else{$status=$wrong?'UBICACIÓN INCORRECTA · POR VERIFICAR':'POR VERIFICAR';$obs='Existe una diferencia en las ubicaciones revisadas. Se requiere comprobar las demás ubicaciones del producto.';}}
   elseif($diff===0){$status=$dist||$wrong?'CUADRADO GENERAL · DIFERENCIA DE DISTRIBUCIÓN':(count($seen)===1&&count($refs)<=1?'CUADRADO EN UBICACIÓN Y GENERAL':'CUADRADO GENERAL');$obs=$dist||$wrong?'Las diferencias entre ubicaciones se compensan; existencia general cuadrada. Informar al encargado para revisar la distribución.':'Todas las ubicaciones con saldo fueron evaluadas y coinciden.';}
   elseif(isset($confirmadas[$pid])&&$confirmadas[$pid]['diferencia']===$diff){$status=$diff<0?'FALTANTE CONFIRMADO':'SOBRANTE CONFIRMADO';$obs='Diferencia persistente después de la reverificación y aclaración registrada.';}
   else{$status=$wrong?'UBICACIÓN INCORRECTA · POR VERIFICAR':'POR VERIFICAR';$obs='Posible '.($diff<0?'faltante':'sobrante').' de '.abs($diff).' piezas. Requiere reverificación y aclaración.';}
   $counts[$status]=($counts[$status]??0)+1;$out[$pid]=['producto_id'=>$pid,'codigo'=>$rows[0]['codigo'],'descripcion'=>$rows[0]['descripcion'],'sistema'=>$system,'fisico'=>$uncertain?null:$physical,'diferencia'=>$complete?$diff:null,'estado'=>$status,'observacion'=>$obs,'pendiente'=>$pending>0,'ubicaciones_contadas'=>count($seen),'completo'=>$complete];
  }return ['productos'=>$out,'indicadores'=>$counts];
 }
}
