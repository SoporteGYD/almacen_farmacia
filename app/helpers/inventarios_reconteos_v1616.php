<?php
declare(strict_types=1);

/**
 * V15.6.16
 * Monitor de reconteos exclusivamente de lectura.
 */

function gyd1616Stage():int{
 $v=$_GET['monitor1616']??'1';
 return is_string($v)&&in_array($v,['1','2','3','4'],true)
  ?(int)$v:1;
}

function gyd1616Tabs(int $stage):void{
 echo '<section>';
 echo '<h2>Supervision de etapas del inventario</h2>';
 echo '<nav class="nav">';
 foreach([1,2,3,4] as $n){
  echo '<a class="btn '.($stage===$n?'':'secondary').'" href="'.
   v155e(v155url(['monitor1616'=>$n])).'">Conteo '.$n.'</a>';
 }
 echo '</nav></section>';
}

function gyd1616Empty():array{
 return [
  'total'=>0,
  'captured'=>0,
  'answered'=>0,
  'complete'=>0,
  'partial'=>0,
  'unanswered'=>0,
  'unstarted'=>0,
  'progress'=>0,
  'square'=>0,
  'shortage'=>0,
  'surplus'=>0,
  'next'=>0,
  'documented'=>0,
  'areas'=>[]
 ];
}

function gyd1616Area():array{
 return [
  'total'=>0,
  'sent'=>0,
  'draft'=>0,
  'taken'=>0,
  'waiting'=>0
 ];
}

/**
 * Carga agrupada de borradores y tomas.
 * No realiza consultas individuales por producto.
 */
function gyd1616Load(PDO $db,int $j,int $stage):array{
 $drafts=[];
 $takes=[];

 $q=$db->prepare(
  'SELECT d.equipo_id,d.ref_id
   FROM gyd_v164_borradores d
   JOIN gyd_v155_equipos e ON e.id=d.equipo_id
   WHERE e.jornada_id=? AND d.etapa=?'
 );
 $q->execute([$j,$stage]);

 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
  $drafts[(int)$r['ref_id']][(int)$r['equipo_id']]=true;
 }

 $q=$db->prepare(
  'SELECT tipo,ref_id,area,equipo_id
   FROM gyd_v168_tomas
   WHERE jornada_id=? AND etapa=?'
 );
 $q->execute([$j,$stage]);

 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
  $takes[$r['tipo']][(int)$r['ref_id']][$r['area']]=(int)$r['equipo_id'];
 }

 return ['drafts'=>$drafts,'takes'=>$takes];
}

function gyd1616Register(
 array &$m,
 string $area,
 string $status
):void{
 $m['areas'][$area]??=gyd1616Area();
 $m['areas'][$area]['total']++;
 $m['areas'][$area][$status]++;
}

function gyd1616Summary(
 array $s,
 array $extra,
 string $type,
 int $stage
):array{
 $m=gyd1616Empty();
 $teams=$s['teams'];
 $areas=[];

 foreach($teams as $t){
  $areas[$t['area']][]=(int)$t['id'];
 }

 foreach($s['rows'] as $r){

  if($r['referencia']===null||
     !isset($r['solicitudes'][$stage]))continue;

  $ref=(int)$r['ref_id'];
  $request=$r['solicitudes'][$stage];
  $exclusive=!empty($request['por_area168']);

  $caps=$r['capturas'][$stage]??[];
  $drafts=$extra['drafts'][$ref]??[];
  $takes=$extra['takes'][$type][$ref]??[];

  $m['total']++;

  $expected=0;
  $sent=0;
  $saved=0;
  $started=0;
  $inconsistent=false;

  foreach($areas as $area=>$ids){

   if($exclusive){

    $expected++;

    $responses=0;

    foreach($ids as $id){
     if(isset($caps[$id]))$responses++;
    }

    if($responses>1)$inconsistent=true;

    $owner=$takes[$area]??0;

    if($responses===1){
     $status='sent';
    }elseif($responses>1){
     $status='taken';
    }elseif($owner&&isset($drafts[$owner])){
     $status='draft';
    }elseif($owner){
     $status='taken';
    }else{
     $status='waiting';
    }

    gyd1616Register($m,$area,$status);

    if($status==='sent')$sent++;
    if($status==='draft')$saved++;
    if($status!=='waiting')$started++;

   }else{

    // Solicitudes anteriores al modelo exclusivo por area.
    foreach($ids as $id){

     $expected++;

     $status=isset($caps[$id])?'sent':
      (isset($drafts[$id])?'draft':'waiting');

     gyd1616Register($m,$area,$status);

     if($status==='sent')$sent++;
     if($status==='draft')$saved++;
     if($status!=='waiting')$started++;
    }
   }
  }

  // Hidalgo: Bodega independiente CDH09.
  $bodega=$r['bodega_tareas169'][$stage]??null;

  if($bodega!==null){

   $expected++;

   $status=gyd169Sent($bodega)?'sent':
    ($bodega['fisico']!==null?'draft':'waiting');

   gyd1616Register($m,'BODEGA CDH09',$status);

   if($status==='sent')$sent++;
   if($status==='draft')$saved++;
   if($status!=='waiting')$started++;
  }

  if($sent+$saved>0)$m['captured']++;
  if($sent>0)$m['answered']++;
  if($sent===0)$m['unanswered']++;
  if($started===0)$m['unstarted']++;

  $complete=$expected>0&&
   $sent===$expected&&!$inconsistent;

  if(!$complete){

   if($sent>0)$m['partial']++;
   if($started>0)$m['progress']++;

   continue;
  }

  $m['complete']++;

  // El resultado de C2/C3 solo es vigente si esa etapa
  // ya se consolido para el producto.
  if((int)$r['etapa']!==$stage||$r['pendiente']){
   if(isset($r['solicitudes'][$stage+1]))$m['next']++;
   continue;
  }

  if($r['dif']===null)continue;

  if((int)$r['dif']===0){
   $m['square']++;
  }elseif((int)$r['dif']<0){
   $m['shortage']++;
  }else{
   $m['surplus']++;
  }

  if($r['motivo'])$m['documented']++;

  if($r['estado']==='SOLICITAR CONTEO '.($stage+1)){
   $m['next']++;
  }
 }

 return $m;
}

function gyd1616Merge(array &$target,array $source):void{

 foreach($source as $key=>$value){

  if($key==='areas'){

   foreach($value as $area=>$m){

    $target['areas'][$area]??=gyd1616Area();

    foreach($m as $k=>$n){
     $target['areas'][$area][$k]+=(int)$n;
    }
   }

  }else{
   $target[$key]+=(int)$value;
  }
 }
}

function gyd1616Small(string $label,int $n):void{
 echo '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:7px;padding:9px">';
 echo '<small style="display:block;color:#64748b">'.v155e($label).'</small>';
 echo '<strong style="font-size:19px">'.number_format($n).'</strong>';
 echo '</div>';
}

function gyd1616AreaCard(string $area,array $m):void{

 $total=(int)$m['total'];
 $captured=(int)$m['sent']+(int)$m['draft'];

 echo '<div style="padding:12px;border:1px solid #dbe4ed;border-radius:8px;margin-top:10px">';
 echo '<div style="display:flex;justify-content:space-between;gap:8px">';
 echo '<strong>'.v155e($area).'</strong>';
 echo '<b>'.v155e(gyd163pct($captured,$total)).' capturado</b>';
 echo '</div>';

 echo '<div style="display:flex;overflow:hidden;height:13px;border-radius:6px;background:#e2e8f0;margin:10px 0">';

 $colors=[
  'sent'=>'#23845d',
  'draft'=>'#d49b2e',
  'taken'=>'#3984bd',
  'waiting'=>'#cbd5e1'
 ];

 foreach($colors as $key=>$color){
  $pct=$total?100*$m[$key]/$total:0;
  echo '<div style="width:'.$pct.'%;height:100%;background:'.$color.'"></div>';
 }

 echo '</div>';

 echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:12px">';
 echo '<span>Enviadas: <b>'.number_format($m['sent']).'</b></span>';
 echo '<span>Borradores: <b>'.number_format($m['draft']).'</b></span>';
 echo '<span>Tomadas: <b>'.number_format($m['taken']).'</b></span>';
 echo '<span>Sin iniciar: <b>'.number_format($m['waiting']).'</b></span>';
 echo '</div>';

 echo '</div>';
}

function gyd1616Monitor(array $summary,int $stage):void{

 $branches=[];

 foreach($summary as $r){

  $id=(int)$r['j'];

  $branches[$id]??=[
   'j'=>$id,
   'sucursal'=>$r['sucursal'],
   'tipo'=>$r['tipo'],
   'm'=>gyd1616Empty()
  ];

  if($r['tipo']==='FARMACIA'){
   $branches[$id]['tipo']='FARMACIA';
  }

  gyd1616Merge(
   $branches[$id]['m'],
   $r['reconteo1616']??gyd1616Empty()
  );
 }

 $orders=[
  'captured'=>'Avance incluyendo borradores',
  'complete'=>'Referencias completas',
  'answered'=>'Referencias con respuesta enviada'
 ];

 $order=$_GET['orden1616']??'captured';

 if(!is_string($order)||!isset($orders[$order])){
  $order='captured';
 }

 uasort($branches,function($a,$b)use($order){

  $x=$a['m'];
  $y=$b['m'];

  $p=$x['total']?$x[$order]/$x['total']:-1;
  $q=$y['total']?$y[$order]/$y['total']:-1;

  return ($q<=>$p)?:strcmp($a['sucursal'],$b['sucursal']);
 });

 echo '<section>';
 echo '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">';
 echo '<h2>Monitor general de Conteo '.$stage.'</h2>';
 echo '<a class="btn secondary" href="'.v155e(v155url(['monitor1616'=>$stage,'orden1616'=>$order])).'">Actualizar avance</a>';
 echo '</div>';

 echo '<p>Actualizacion manual. Porcentajes sobre referencias solicitadas exclusivamente para esta etapa.</p>';

 echo '<form method="get">';
 echo '<input type="hidden" name="monitor1616" value="'.$stage.'">';
 echo '<label>Ordenar sucursales por<select name="orden1616">';

 foreach($orders as $key=>$label){
  echo '<option value="'.v155e($key).'"'.($key===$order?' selected':'').'>'.v155e($label).'</option>';
 }

 echo '</select></label><button>Ordenar</button></form>';

 echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,390px),1fr));gap:15px">';

 foreach($branches as $r){

  $m=$r['m'];
  $total=$m['total'];

  echo '<article style="border:1px solid #dbe4ed;border-radius:12px;padding:16px;background:white">';
  echo '<h3>'.v155e($r['sucursal']).' - C'.$stage.'</h3>';

  if(!$total){

   echo '<p>Sin solicitudes para esta etapa.</p>';
   echo '</article>';
   continue;
  }

  echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">';

  gyd1616Small('Solicitadas',$total);
  gyd1616Small('Completas',$m['complete']);
  gyd1616Small('Parciales enviadas',$m['partial']);
  gyd1616Small('Sin respuesta enviada',$m['unanswered']);
  gyd1616Small('Sin iniciar',$m['unstarted']);
  gyd1616Small('Pendientes de completar',$total-$m['complete']);

  echo '</div>';

  gyd1613bar(
   'Con captura o borrador',
   $m['captured'],$total,'#2563a6'
  );

  gyd1613bar(
   'Con respuesta enviada',
   $m['answered'],$total,'#b77912'
  );

  gyd1613bar(
   'Referencias completas',
   $m['complete'],$total,'#23845d'
  );

  echo '<h3 style="margin-top:20px">Avance por area</h3>';

  foreach($m['areas'] as $area=>$a){
   gyd1616AreaCard($area,$a);
  }

  echo '<h3 style="margin-top:20px">Resultados vigentes de la etapa</h3>';

  echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">';

  gyd1616Small('Cuadrados',$m['square']);
  gyd1616Small('Faltantes',$m['shortage']);
  gyd1616Small('Sobrantes',$m['surplus']);
  gyd1616Small('Documentados',$m['documented']);

  if($stage<4){
   gyd1616Small('Requieren o pasan a C'.($stage+1),$m['next']);
  }

  echo '</div>';

  echo '<div style="margin-top:14px">';
  echo '<a class="btn secondary" href="'.v155e(v155url(['j'=>$r['j'],'tipo'=>$r['tipo'],'f'=>'esperando'])).'#panelAvance163">Consultar pendientes</a>';
  echo '</div></article>';
 }

 echo '</div>';
 echo '<p class="note">Los borradores no se suman a las existencias ni sustituyen las respuestas enviadas. Cero explicito cuenta como captura. Las referencias completas requieren todas las respuestas de la etapa. Las solicitudes antiguas pueden requerir varias sesiones por area. Los resultados vigentes excluyen productos que ya avanzaron a otra etapa. Bodega CDH09 no necesita tomar productos.</p>';
 echo '</section>';
}