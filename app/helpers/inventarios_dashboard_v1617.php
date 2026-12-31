<?php
declare(strict_types=1);

/**
 * V15.6.17 - Actividad de reconteos.
 * Consultas exclusivamente de lectura.
 */

function gyd1617Activity(
 PDO $db,
 int $j,
 string $branch
):array{

 $out=[];

 $sql="
 SELECT
  e.id,
  e.nombre,
  e.area,
  s.tipo,
  s.etapa,
  COUNT(*) plan,

  SUM(CASE
   WHEN c.equipo_id IS NOT NULL THEN 1
   ELSE 0 END) enviados,

  SUM(CASE
   WHEN c.equipo_id IS NULL
   AND d.equipo_id IS NOT NULL THEN 1
   ELSE 0 END) borradores,

  SUM(COALESCE(c.fisico,d.fisico,0)) piezas,

  MAX(c.actualizado) ultima_enviada,
  MAX(d.actualizado) ultimo_borrador

 FROM gyd_v155_equipos e

 JOIN gyd_v155_solicitudes s
 ON s.jornada_id=e.jornada_id
 AND s.tipo=CASE
  WHEN e.area='BODEGA'
  AND NOT EXISTS(
   SELECT 1
   FROM gyd_v164b_tuxtla tg
   WHERE tg.jornada_id=e.jornada_id
  )
  THEN 'BODEGA'
  ELSE 'FARMACIA'
 END

 LEFT JOIN gyd_v155_capturas c
 ON c.equipo_id=e.id
 AND c.ref_id=s.ref_id
 AND c.etapa=s.etapa

 LEFT JOIN gyd_v164_borradores d
 ON d.equipo_id=e.id
 AND d.ref_id=s.ref_id
 AND d.etapa=s.etapa

 WHERE e.jornada_id=?
 AND s.etapa IN (2,3,4)

 AND (
  s.por_area168=0
  OR EXISTS(
   SELECT 1 FROM gyd_v168_tomas k
   WHERE k.jornada_id=s.jornada_id
   AND k.tipo=s.tipo
   AND k.ref_id=s.ref_id
   AND k.etapa=s.etapa
   AND k.area=e.area
   AND k.equipo_id=e.id
  )
 )

 GROUP BY e.id,e.nombre,e.area,s.tipo,s.etapa
 ORDER BY s.etapa,e.area,e.nombre
 ";

 $q=$db->prepare($sql);
 $q->execute([$j]);

 $rows=$q->fetchAll(PDO::FETCH_ASSOC);

 // Operaciones reales de captura y correccion.
 $ev=$db->prepare("
  SELECT accion,datos,fecha
  FROM gyd_v155_eventos
  WHERE jornada_id=?
  AND accion IN(
   'GUARDAR_BORRADOR',
   'CORREGIR_BORRADOR',
   'BODEGA169_GUARDAR'
  )
  ORDER BY id
 ");

 $ev->execute([$j]);
 $acts=[];

 foreach($ev->fetchAll(PDO::FETCH_ASSOC) as $x){

  $d=json_decode($x['datos'],true);

  if(!is_array($d))continue;

  $stage=(int)($d['etapa']??0);

  if(!in_array($stage,[2,3,4],true))continue;

  $key=$x['accion']==='BODEGA169_GUARDAR'
   ?'BODEGA:'.$stage
   :(int)($d['equipo']??0).':'.$stage;

  $acts[$key]??=[
   'ops'=>0,
   'first'=>$x['fecha'],
   'last'=>$x['fecha']
  ];

  $acts[$key]['ops']++;
  $acts[$key]['last']=$x['fecha'];
 }

 foreach($rows as $r){

  $stage=(int)$r['etapa'];
  $sent=(int)$r['enviados'];
  $draft=(int)$r['borradores'];
  $plan=(int)$r['plan'];

  $a=$acts[(int)$r['id'].':'.$stage]??[];

  $last=max(
   $r['ultima_enviada']??'',
   $r['ultimo_borrador']??'',
   $a['last']??''
  );

  $closed=$plan>0&&$sent===$plan;

  $status=$closed?'ENVIADO':
   ($sent+$draft>0?'CAPTURANDO':'PENDIENTE');

  $out[]=[
   'j'=>$j,
   'branch'=>$branch,
   'type'=>$r['tipo'],
   'area'=>$r['area'].' - '.$r['nombre'].' - C'.$stage,
   'members'=>1,
   'names'=>[
    $r['nombre'],
    'Conteo '.$stage,
    'Borradores: '.$draft,
    'Enviados: '.$sent,
    'Sin capturar: '.max(0,$plan-$sent-$draft)
   ],
   'processed'=>$sent+$draft,
   'pieces'=>(int)$r['piezas'],
   'ops'=>(int)($a['ops']??0),
   'first'=>$a['first']??null,
   'last'=>$last?:null,
   'closed'=>$closed,
   'plan'=>$plan,
   'errors'=>null,
   'recovered'=>null,
   'source'=>'ERP',
   'stage1617'=>$stage,
   'draft1617'=>$draft,
   'sent1617'=>$sent,
   'status1617'=>$status,
   'capture1617'=>$a['last']??null
  ];
 }

 // Bodega independiente de Ciudad Hidalgo.
 $q=$db->prepare("
  SELECT
   t.etapa,
   u.nombre,
   COUNT(*) plan,
   SUM(CASE
    WHEN t.enviado_en IS NOT NULL
    AND t.fisico IS NOT NULL THEN 1
    ELSE 0 END) enviados,
   SUM(CASE
    WHEN t.enviado_en IS NULL
    AND t.fisico IS NOT NULL THEN 1
    ELSE 0 END) borradores,
   SUM(COALESCE(t.fisico,0)) piezas,
   MAX(t.guardado_en) ultima_captura,
   MAX(t.enviado_en) ultimo_envio
  FROM gyd_v169_bodega t
  JOIN usuarios u ON u.id=t.usuario_id
  WHERE t.jornada_id=?
  AND t.etapa IN(2,3,4)
  GROUP BY t.etapa,u.nombre
 ");

 $q->execute([$j]);

 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){

  $stage=(int)$r['etapa'];
  $sent=(int)$r['enviados'];
  $draft=(int)$r['borradores'];
  $plan=(int)$r['plan'];

  $a=$acts['BODEGA:'.$stage]??[];

  $closed=$plan>0&&$sent===$plan;

  $status=$closed?'ENVIADO':
   ($sent+$draft>0?'CAPTURANDO':'PENDIENTE');

  $out[]=[
   'j'=>$j,
   'branch'=>$branch,
   'type'=>'BODEGA',
   'area'=>'BODEGA CDH09 - '.$r['nombre'].' - C'.$stage,
   'members'=>1,
   'names'=>[
    $r['nombre'],
    'Conteo '.$stage,
    'Borradores: '.$draft,
    'Enviados: '.$sent,
    'Sin capturar: '.max(0,$plan-$sent-$draft)
   ],
   'processed'=>$sent+$draft,
   'pieces'=>(int)$r['piezas'],
   'ops'=>(int)($a['ops']??0),
   'first'=>$a['first']??null,
   'last'=>max(
    $r['ultima_captura']??'',
    $r['ultimo_envio']??''
   )?:null,
   'closed'=>$closed,
   'plan'=>$plan,
   'errors'=>null,
   'recovered'=>null,
   'source'=>'ERP',
   'stage1617'=>$stage,
   'draft1617'=>$draft,
   'sent1617'=>$sent,
   'status1617'=>$status,
   'capture1617'=>$r['ultima_captura']
  ];
 }

 return $out;
}