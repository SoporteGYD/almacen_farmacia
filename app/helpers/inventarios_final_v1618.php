<?php
declare(strict_types=1);

/**
 * V15.6.18
 * Ultimo reconteo diferenciado por jornada oficial.
 */

function gyd1618Max(int $j):int{
 return in_array($j,[7,9],true)?4:3;
}

function gyd1618Stages(int $j,int $first=1):array{
 return range($first,gyd1618Max($j));
}

/**
 * Datos de referencia exclusivamente para solicitudes
 * existentes de la ultima etapa.
 */
function gyd1618Hints(
 PDO $db,
 int $j,
 string $type,
 array $rows
):array{

 if(!in_array($j,[7,8,9,10],true))return $rows;

 $stage=gyd1618Max($j);

 $required=[];

 foreach($rows as $r){
  if((int)$r['etapa']===$stage){
   $required[(int)$r['ref_id']]=true;
  }
 }

 if(!$required)return $rows;

 $q=$db->prepare("
  SELECT
   s.ref_id,
   COALESCE(i.referencia,h.referencia_confirmada,b.referencia) referencia
  FROM gyd_v155_solicitudes s

  LEFT JOIN inventarios_suc_detalle d
   ON s.tipo='FARMACIA'
   AND d.jornada_id=s.jornada_id
   AND d.id=s.ref_id

  LEFT JOIN inventarios_suc_importacion_detalle i
   ON i.id=d.referencia_id

  LEFT JOIN inventarios_suc_farmacia_hallazgos h
   ON s.tipo='FARMACIA'
   AND h.jornada_id=s.jornada_id
   AND h.id=s.ref_id

  LEFT JOIN inventarios_suc_bodega_ref b
   ON s.tipo='BODEGA'
   AND b.jornada_id=s.jornada_id
   AND b.id=s.ref_id

  WHERE s.jornada_id=?
   AND s.tipo=?
   AND s.etapa=?
 ");

 $q->execute([$j,$type,$stage]);

 $refs=array_column(
  $q->fetchAll(PDO::FETCH_ASSOC),
  'referencia',
  'ref_id'
 );

 $previous=$stage-1;

 $q=$db->prepare("
  SELECT c.ref_id,e.area,SUM(c.fisico) fisico
  FROM gyd_v155_capturas c
  JOIN gyd_v155_equipos e ON e.id=c.equipo_id
  WHERE e.jornada_id=?
   AND c.etapa=?
   AND (
    (?='BODEGA' AND e.area='BODEGA')
    OR
    (?='FARMACIA' AND (?=10 OR e.area<>'BODEGA'))
   )
  GROUP BY c.ref_id,e.area
 ");

 $q->execute([$j,$previous,$type,$type,$j]);

 $physical=[];

 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
  $physical[(int)$r['ref_id']][$r['area']]=(int)$r['fisico'];
 }

 $q=$db->prepare("
  SELECT ref_id,SUM(neto) neto
  FROM gyd_v155_ajustes
  WHERE jornada_id=? AND tipo=? AND etapa=?
  GROUP BY ref_id
 ");

 $q->execute([$j,$type,$previous]);

 $nets=array_column(
  $q->fetchAll(PDO::FETCH_ASSOC),
  'neto',
  'ref_id'
 );

 $frozen=[];

 if($j===9&&$type==='FARMACIA'){

  $q=$db->prepare("
   SELECT ref_id,fisico
   FROM gyd_v169_bodega
   WHERE jornada_id=? AND etapa=?
   AND enviado_en IS NOT NULL
  ");

  $q->execute([$j,$previous]);

  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
   $physical[(int)$r['ref_id']]['BODEGA']=(int)$r['fisico'];
  }

  $frozen=gyd164bMap($db,$j);
 }

 foreach($rows as &$r){

  $id=(int)$r['ref_id'];

  if((int)$r['etapa']!==$stage||
     !isset($required[$id])||
     !isset($refs[$id]))continue;

  $byArea=$physical[$id]??[];

  $expected=(int)$refs[$id];
  $total=array_sum($byArea);
  $net=(int)($nets[$id]??0);

  $r['final1618']=[
   'referencia'=>$expected,
   'fisico_anterior'=>$total,
   'neto'=>$net,
   'diferencia'=>$total-$net-$expected,
   'areas'=>$byArea,
   'etapa_anterior'=>$previous,
   'hidalgo'=>$j===9
  ];
 }

 unset($r);

 return $rows;
}

function gyd1618Show(array $r):void{

 $h=$r['final1618']??null;

 if(!$h)return;

 $d=(int)$h['diferencia'];

 $color=$d<0?'#991b1b':
  ($d>0?'#1d4ed8':'#166534');

 echo '<div style="background:#eff6ff;border:1px solid #93c5fd;border-radius:10px;padding:13px;margin:12px 0">';

 echo '<b>ULTIMO CONTEO ASISTIDO</b>';

 echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:12px 0">';

 foreach([
  'Existencia de referencia'=>$h['referencia'],
  'Fisico anterior'=>$h['fisico_anterior'],
  'Neto de movimientos'=>$h['neto'],
  'Diferencia anterior'=>$d
 ] as $label=>$value){

  echo '<div style="background:#fff;padding:9px;border-radius:7px">';

  echo '<small style="display:block">'.
   v155e($label).'</small>';

  echo '<strong style="font-size:22px;color:'.
   ($label==='Diferencia anterior'?$color:'#172b3f').
   '">'.number_format($value).'</strong>';

  echo '</div>';
 }

 echo '</div>';

 echo '<b>Desglose del Conteo '.
  (int)$h['etapa_anterior'].'</b>';

 foreach($h['areas'] as $area=>$qty){

  echo '<p style="margin:5px 0">'.
   v155e($area).': <strong>'.
   number_format($qty).' piezas</strong></p>';
 }

 echo '<p style="font-weight:bold">Registra el total fisico realmente encontrado en tu area. No captures solo la diferencia.</p>';

 echo '</div>';
}