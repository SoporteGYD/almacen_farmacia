<?php
declare(strict_types=1);
// Read-only progress. A missing row is not zero until its C1 session is closed.
function gyd163pct(int $done,int $total):string{return $total?number_format($done<$total?min(99.9,100*$done/$total):100,1,'.','').'%':'—';}
function gyd163bar(int $done,int $total):void{$pct=$total?min(100,100*$done/$total):0;echo '<b>'.v155e(gyd163pct($done,$total)).'</b><div class="barra163" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.(int)$pct.'"><i class="'.($total&&$done===$total?'completo':'').'" style="width:'.$pct.'%"></i></div>';}
function gyd163progress(array $s):array{
 $teams=$s['teams'];$n=count($teams);$areas=[];$products=[];$stages=[1=>['done'=>0,'total'=>0],2=>['done'=>0,'total'=>0],3=>['done'=>0,'total'=>0]];$notify=0;$unknown=0;$reconciled=0;
 foreach($teams as $t){
  $area=$t['area'];
  $areas[$area]??=['done'=>0,'total'=>0,'captured'=>0,'sessions'=>0,'closed'=>0];
  $areas[$area]['sessions']++;
  if(!empty($t['cerrado_en']))$areas[$area]['closed']++;
 }
 foreach($s['rows'] as $r){$stage=1;foreach([2,3] as $k)if(isset($r['solicitudes'][$k]))$stage=$k;
  $byStage=[];foreach([1,2,3] as $k){
   if($k!==1&&!isset($r['solicitudes'][$k]))continue;
   $exclusive=$k>1&&!empty($r['solicitudes'][$k]['por_area168']);$a=[];$done=0;$pieces=0;$expected=0;
   foreach($teams as $t){$area=$t['area'];$a[$area]??=['done'=>0,'total'=>0,'pieces'=>0,'captured'=>false];
    if(!$exclusive||!$a[$area]['total']){$a[$area]['total']++;$expected++;}
    $cap=$r['capturas'][$k][$t['id']]??null;$resolved=$cap!==null||($k===1&&!empty($t['cerrado_en']));if($cap!==null)$a[$area]['captured']=true;
    if($resolved){$a[$area]['done']++;$done++;}$q=(int)($cap['fisico']??0);$a[$area]['pieces']+=$q;$pieces+=$q;
   }
   // Multiple responses in one exclusive area indicate inconsistent data, not completion.
   if($exclusive){$done=0;foreach($a as &$m){if($m['done']!==1)$m['done']=0;$done+=$m['done'];}unset($m);}
   if(isset($r['bodega_tareas169'][$k])){$expected++;if(gyd169Sent($r['bodega_tareas169'][$k]))$done++;}
   $byStage[$k]=['done'=>$done,'total'=>$expected,'pieces'=>$pieces,'areas'=>$a,'exclusive'=>$exclusive];
  }
  $valid=$r['referencia']!==null;$complete=$n>0&&$byStage[1]['done']===$n;
  if($valid){foreach($byStage as $k=>$m){$stages[$k]['total']++;if($m['total']&&$m['done']===$m['total'])$stages[$k]['done']++;}foreach($byStage[1]['areas'] as $a=>$m){$areas[$a]['total']++;if(!empty($m['captured']))$areas[$a]['captured']++;if($m['total']&&$m['done']===$m['total'])$areas[$a]['done']++;}if($s['closed']&&!$r['pendiente']&&($r['dif']===0||$r['motivo']))$reconciled++;}else $unknown++;
  $eligible=$s['closed']&&str_starts_with($r['estado'],'SOLICITAR CONTEO ');if($eligible)$notify++;
  $products[$r['ref_id']]=$byStage[$stage]+['stage'=>$stage,'c1'=>$byStage[1],'c1complete'=>$complete,'notify'=>$eligible];
 }
 return ['products'=>$products,'areas'=>$areas,'stages'=>$stages,'notify'=>$notify,'unknown'=>$unknown,'reconciled'=>$reconciled];
}
function gyd163filters():array{return ['todos'=>'Todos los productos','notificar'=>'Pendientes de enviar notificación','sin_contar'=>'Sin contar (C1)','parcial'=>'Conteo parcial (etapa actual)','completo'=>'Conteo completado (etapa actual)','esperando'=>'Esperando reconteo','faltantes'=>'Faltantes vigentes','sobrantes'=>'Sobrantes vigentes','cuadrados'=>'Cuadrados','ceros'=>'Referencia cero','definitivas'=>'Diferencias definitivas','identificar'=>'Hallazgos sin identificar'];}
function gyd163match(array $r,array $p,string $f):bool{return match($f){'notificar'=>$p['notify'],'sin_contar'=>$p['c1']['done']===0,'parcial'=>$p['done']>0&&$p['done']<$p['total'],'completo'=>$p['total']>0&&$p['done']===$p['total'],'esperando'=>$r['estado']==='ESPERANDO RESPUESTAS','faltantes'=>$r['dif']!==null&&$r['dif']<0,'sobrantes'=>$r['dif']!==null&&$r['dif']>0,'cuadrados'=>$r['estado']==='CUADRADO','ceros'=>$r['referencia']!==null&&(int)$r['referencia']===0,'definitivas'=>$r['estado']==='DIFERENCIA DOCUMENTADA','identificar'=>$r['referencia']===null,default=>true};}
function gyd163metric(string $title,int $done,int $total):void{echo '<div class="metrica163"><small>'.v155e($title).'</small>';gyd163bar($done,$total);echo '<small>'.number_format($done).' / '.number_format($total).' referencias completas'.($total?'':' · Sin registros').'</small></div>';}
/** V15.6.10: cobertura de referencias distintas, independiente del sellado. */
function gyd1610area(string $title,array $m):void{
 $captured=(int)($m['captured']??0);
 $total=(int)$m['total'];
 $done=(int)$m['done'];
 $sessions=(int)($m['sessions']??0);
 $closed=(int)($m['closed']??0);
 echo '<div class="metrica163"><small>'.v155e($title).' · Cobertura de captura</small>';
 gyd163bar($captured,$total);
 echo '<small>'.number_format($captured).' / '.number_format($total).' referencias con captura</small>';
 echo '<small>Referencias completas: '.number_format($done).'</small>';
 echo '<small>Sesiones finalizadas: '.$closed.' / '.$sessions.'</small>';
 echo '</div>';
}
function gyd163metrics(array $p,?array $other,string $type):void{
 $one=$p['stages'][1];$other1=$other['stages'][1]??['done'=>0,'total'=>0];echo '<div class="grid">';gyd163metric('Avance general de sucursal · C1',$one['done']+$other1['done'],$one['total']+$other1['total']);gyd163metric('Avance '.$type.' · C1',$one['done'],$one['total']);gyd163metric('Productos conciliados · '.$type,$p['reconciled'],$one['total']);echo '<div class="metrica163"><small>Pendientes de notificar · '.v155e($type).'</small><strong>'.number_format($p['notify']).'</strong><small>Pendientes C1: '.number_format($one['total']-$one['done']).' · Hallazgos sin identificar: '.number_format($p['unknown']).'</small></div></div><h3>Avance por área · Conteo 1</h3><div class="grid">';foreach($p['areas'] as $a=>$m)gyd1610area($a,$m);if($other)foreach($other['areas'] as $a=>$m)gyd1610area($a,$m);echo '</div><h3>Avance de reconteos solicitados · '.v155e($type).'</h3><div class="grid">';foreach([2,3] as $k)gyd163metric('Conteo '.$k,$p['stages'][$k]['done'],$p['stages'][$k]['total']);echo '</div><p class="note">La cobertura por area cuenta referencias distintas con captura, sin duplicarlas entre usuarios. No equivale al porcentaje del recorrido fisico. Las referencias completas conservan el criterio original y el cierre exige finalizar todas las sesiones. Se incluyen referencias con existencia cero. Los hallazgos sin identificar se informan aparte hasta confirmar su referencia. En Bodega se cuenta cada referencia de la jornada (puede incluir una ubicación por código). El avance general combina Farmacia y Bodega sin sumar cantidades físicas.</p>';
}
