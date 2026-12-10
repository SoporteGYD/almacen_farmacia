<?php
final class InventariosReconteos {
 public static function compatible(array $r,array $resolution): bool {
  return !empty($r['detalle_id']) && !empty($r['contado_en']) && ($r['fisico']??null)!==null
   && ($r['diferencia']??null)===0 && empty($r['revision']) && empty($r['reserva_activa'])
   && ($r['referencia_captura']??null)!==null && isset($resolution['fisico'],$resolution['sistema'])
   && (int)$resolution['fisico']===(int)$resolution['sistema']
   && (int)$resolution['fisico']===(int)$r['fisico'] && (int)$resolution['sistema']===(int)$r['referencia_captura'];
 }
 public static function vigente(array $r,array $resolution): bool {
  return ($resolution['tipo']??'')==='RECONTEO_LOCAL' && self::compatible($r,$resolution)
   && (int)($resolution['detalle_id']??0)===(int)$r['detalle_id'] && ($resolution['contado_en']??'')===$r['contado_en'];
 }
 public static function candidato(array $r,array $p,array $resolution): bool {
  if(($p['estado']??'')!=='RECONTEO' || !self::compatible($r,$resolution) || (int)$p['detalle_id']!==(int)$r['detalle_id'])return false;
  $original=json_decode((string)($p['original_json']??''),true);
  return is_array($original) && !empty($original['contado_en']) && $r['contado_en']>$original['contado_en'];
 }
 public static function sinVinculos(array $r,array $filas): bool {
  // A separate destination linked to this source must be examined before closing locally.
  foreach($filas as $f)if(!empty($f['localizacion']) && ((int)($f['detalle_id']??0)===(int)$r['detalle_id'] || (int)($f['localizacion']['origen']??0)===(int)$r['detalle_id']))return false;
  return true;
 }
 public static function sello(array $r,array $resolution,array $u): array {
  return array_merge($resolution,['tipo'=>'RECONTEO_LOCAL','detalle_id'=>(int)$r['detalle_id'],'contado_en'=>$r['contado_en'],'fisico'=>(int)$r['fisico'],'sistema'=>(int)$r['referencia_captura'],'usuario'=>$u['nombre']]);
 }
}
