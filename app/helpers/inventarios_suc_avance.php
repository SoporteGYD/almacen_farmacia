<?php
/** Indicadores exclusivos de administración. Cobertura de referencia, no porcentaje de recorrido físico. */
function sucFechaAvance(?string $s):?int {if(!$s)return null;try{return (new DateTimeImmutable($s,new DateTimeZone('America/Mexico_City')))->getTimestamp();}catch(Exception $e){return null;}}
function sucAvanceAdmin(array $rows,array $areas,int $now):array {
 $m=['referencia'=>0,'fisico'=>0,'cubiertas'=>0,'productos_ref'=>0,'productos_cubiertos'=>0,'productos_capturados'=>0,'ceros_sin_hallazgo'=>0,'sobrantes'=>0,'piezas_sobrantes'=>0,'brechas'=>0,'piezas_brecha'=>0,'sin_identificar'=>0,'areas'=>[]];
 foreach(['MOSTRADOR','PIQUEO','ALMACEN'] as $a)$m['areas'][$a]=['productos'=>0,'piezas'=>0,'recientes'=>0,'ultima'=>null,'cerrado'=>false];
 foreach($areas as $a)if(isset($m['areas'][$a['area']]))$m['areas'][$a['area']]['cerrado']=!empty($a['cerrado_en']);
 foreach($rows as $r){$ref=$r['referencia']===null?null:(int)$r['referencia'];$f=(int)$r['fisico'];$net=(int)$r['neto'];$cs=$r['capturas']??[];$m['fisico']+=$f;if($cs)$m['productos_capturados']++;
  foreach($m['areas'] as $a=>&$v){if(!isset($cs[$a]))continue;$c=$cs[$a];$v['productos']++;$v['piezas']+=(int)$c['fisico'];$t=sucFechaAvance($c['contado_en']??null);if($t!==null){if($t>=$now-900&&$t<=$now)$v['recientes']++;if($v['ultima']===null||$t>sucFechaAvance($v['ultima']))$v['ultima']=$c['contado_en'];}}unset($v);
  if($ref===null){$m['sin_identificar']++;continue;}
  if($ref>0){$m['referencia']+=$ref;$m['productos_ref']++;$covered=min($ref,max(0,$f-$net));$m['cubiertas']+=$covered;if($covered===$ref)$m['productos_cubiertos']++;}
  if($ref===0&&$f===0&&$net===0&&!$cs)$m['ceros_sin_hallazgo']++;
  $d=$f-$net-$ref;if($d>0){$m['sobrantes']++;$m['piezas_sobrantes']+=$d;}elseif($d<0){$m['brechas']++;$m['piezas_brecha']-= $d;}
 }
 $m['porcentaje']=$m['referencia']?100*$m['cubiertas']/$m['referencia']:null;
 return $m;
}
function sucFiltroAvance(array $r,string $f):bool {
 $ref=$r['referencia'];$d=$r['dif']??$r['dif_preliminar']??null;
 switch($f){case 'pendientes':return ($r['obligatorio']??true)&&($r['pendientes']>0||in_array($r['estado'],['POR VERIFICAR','IDENTIFICAR HALLAZGO'],true));case 'diferencias':return $d!==null&&(int)$d!==0;case 'sobrantes':return $d!==null&&(int)$d>0;case 'faltantes':return $d!==null&&(int)$d<0;case 'sin_captura':return $ref!==null&&(int)$ref>0&&empty($r['capturas']);case 'cuadrados':return $ref!==null&&$d!==null&&(int)$d===0&&((int)$ref>0||!empty($r['capturas']));case 'activos':return $ref===null||(int)$ref!==0||!empty($r['capturas']);default:return true;}
}
