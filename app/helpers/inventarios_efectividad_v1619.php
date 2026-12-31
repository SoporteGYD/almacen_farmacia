<?php
declare(strict_types=1);

/**
 * V15.6.19
 * Reportes ejecutivos.
 * Exclusivamente lectura y presentacion.
 */

function gyd1619Number($v):?int{
 $s=str_replace(',','',trim((string)$v));
 return preg_match('/^[+-]?[0-9]+$/D',$s)?(int)$s:null;
}

function gyd1619Sort(array $rows,array $s):array{

 $difference=function(array $r)use($s):int{
  $d=gyd1619Number($r[7]??null);

  if($d!==null&&$d!==0)return $d;

  if(!empty($s['has_bodega'])&&
     empty($s['precarga_hidalgo'])&&
     empty($s['tuxtla_fisico_general'])){
   return gyd1619Number($r[10]??null)??0;
  }

  return 0;
 };

 usort($rows,function($a,$b)use($difference){

  $da=$difference($a);
  $db=$difference($b);

  $ga=$da<0?0:($da>0?1:2);
  $gb=$db<0?0:($db>0?1:2);

  return ($ga<=>$gb)
   ?:
   (abs($db)<=>abs($da))
   ?:
   strcasecmp($a[1],$b[1])
   ?:
   strcmp($a[0],$b[0]);
 });

 return $rows;
}

function gyd1619Grid(array $heads,array $rows,array $s):array{

 $n=count($heads);
 $order=range(0,$n-1);

 if(!empty($s['has_bodega'])){

  if(!empty($s['precarga_hidalgo'])||
     !empty($s['tuxtla_fisico_general'])){

   $order=[0,1,2,3,4,5,6,7,9,10,11,8,12];

  }else{

   $order=[0,1,2,3,4,5,6,7,9,10,8,11,12];
  }
 }

 $reorder=static function(array $a)use($order):array{
  return array_map(static fn($i)=>$a[$i],$order);
 };

 return [
  $reorder($heads),
  array_map($reorder,$rows),
  $order
 ];
}

function gyd1619CleanNotes(string $notes):string{

 $parts=preg_split('/\s*\|\s*/u',$notes)?:[];
 $out=[];

 foreach($parts as $p){

  $p=trim($p);

  $p=preg_replace(
   '/^Farmacia:\s*/iu','',$p
  );

  if($p==='')continue;

  if(preg_match(
   '/^(MOSTRADOR|PIQUEO|ALMACEN):\s*CONSOLIDADO POR EQUIPOS\s*·\s*CONTEO [1-4]$/iu',
   $p
  ))continue;

  if(preg_match(
   '/^CONSOLIDADO POR EQUIPOS\s*·\s*CONTEO [1-4]$/iu',
   $p
  ))continue;

  if(preg_match(
   '/^(FALTANTE|SOBRANTE) DEFINITIVO C([1-4]):.*$/iu',
   $p,$m
  )){
   $p=ucfirst(strtolower($m[1])).
    ' definitivo C'.$m[2].'.';
  }

  if(preg_match(
   '/^Bodega física C([1-4]) por CDH09; precarga original:\s*([0-9,]+) piezas\.$/u',
   $p,$m
  )){
   $p='Bodega verificada C'.$m[1].'.';

   // La precarga se conserva en la base de datos.
  }

  if($p==='Bodega contada físicamente; referencia general WinCaja, sin precarga.')continue;

  $out[]=$p;
 }

 return implode(' | ',array_unique($out));
}

function gyd1619Metrics(array $s,PDO $db):array{

 $j=(int)$s['j']['id'];

 $m=array_fill_keys([
  'referencia_total',
  'referencia_sin_ceros',
  'referencia_con_ceros',
  'referencia_sin_dato',
  'total_contados',
  'sin_ceros',
  'con_ceros',
  'hallazgos_contados',
  'contados_sin_dato',
  'sin_ceros_cuadrados',
  'sin_ceros_evaluados',
  'faltantes_sin_ceros',
  'sobrantes_sin_ceros',
  'pendientes_sin_ceros',
  'sobrantes_con_ceros',
  'sin_captura',
  'cuadrados',
  'faltantes',
  'sobrantes',
  'piezas_faltantes',
  'piezas_sobrantes',
  'pendientes'
 ],0);

 // Referencia aprobada de WinCaja para esta jornada.
 // No utilizar existencia actual ni la referencia residual de Hidalgo.

 $q=$db->prepare("
 SELECT d.id AS ref_id,r.referencia
 FROM inventarios_suc_detalle d
 JOIN inventarios_suc_importacion_detalle r
 ON r.id=d.referencia_id
 WHERE d.jornada_id=?
 ");

 $q->execute([$j]);

 $referencias=array_column(
  $q->fetchAll(PDO::FETCH_ASSOC),
  'referencia',
  'ref_id'
 );

 // Capturas oficiales de cualquier etapa.
 // DISTINCT evita duplicar productos por equipos o reconteos.
 // Los borradores no se contabilizan.

 $q=$db->prepare("
 SELECT DISTINCT c.ref_id
 FROM gyd_v155_capturas c
 JOIN gyd_v155_equipos e
 ON e.id=c.equipo_id
 WHERE e.jornada_id=?
 AND (?=1 OR e.area<>'BODEGA')
 ");

 $q->execute([
  $j,
  !empty($s['tuxtla_fisico_general'])?1:0
 ]);

 $capturados=array_fill_keys(
  $q->fetchAll(PDO::FETCH_COLUMN),true
 );

 // En Hidalgo incluir las verificaciones fisicas
 // enviadas por CDH09, pero nunca la precarga automatica.

 if(!empty($s['precarga_hidalgo'])){

  $q=$db->prepare("
  SELECT DISTINCT ref_id
  FROM gyd_v169_bodega
  WHERE jornada_id=?
  AND enviado_en IS NOT NULL
  AND fisico IS NOT NULL
  ");

  $q->execute([$j]);

  foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){
   $capturados[$id]=true;
  }
 }

 foreach($s['farmacia'] as $cor1620)if((!empty($cor1620['correccion_admin1621'])||!empty($cor1620['correccion_almacen1620'])))$capturados[(int)$cor1620['ref_id']]=true;
 $resultados=array_column(
  $s['farmacia'],null,'ref_id'
 );

 // Universo original de referencias WinCaja.

 foreach($referencias as $id=>$ref){

  $m['referencia_total']++;

  $contado=isset($capturados[$id]);

  if($ref===null){

   $m['referencia_sin_dato']++;

   if($contado)$m['contados_sin_dato']++;

   continue;
  }

  $r=$resultados[$id]??[];

  $dif=$r['dif']??null;

  $estado=$r['estado']??'';

  if((int)$ref!==0){

   $m['referencia_sin_ceros']++;

   if($contado){
    $m['sin_ceros']++;
   }else{
    $m['sin_captura']++;
   }

   if($dif===null||in_array($estado,[
    'PENDIENTE',
    'IDENTIFICAR HALLAZGO',
    'CERO SIN HALLAZGO',
    'CERO NO OBLIGATORIO'
   ],true)){

    $m['pendientes_sin_ceros']++;

   }else{

    if((int)$dif===0&&$estado==='CUADRADO'){

     $m['sin_ceros_cuadrados']++;
     $m['sin_ceros_evaluados']++;

    }elseif((int)$dif<0){

     $m['faltantes_sin_ceros']++;
     $m['sin_ceros_evaluados']++;

    }elseif((int)$dif>0){

     $m['sobrantes_sin_ceros']++;
     $m['sin_ceros_evaluados']++;

    }else{

     $m['pendientes_sin_ceros']++;
    }
   }

  }else{

   $m['referencia_con_ceros']++;

   if($contado)$m['con_ceros']++;

   if($dif!==null&&(int)$dif>0){
    $m['sobrantes_con_ceros']++;
   }
  }
 }

 // Resultados oficiales generales, incluidos hallazgos.

 foreach($resultados as $id=>$r){

  $dif=$r['dif']??null;
  $estado=$r['estado']??'';

  if(!array_key_exists($id,$referencias)&&
     isset($capturados[$id])){

   $m['hallazgos_contados']++;
  }

  if($dif===null){

   if(!in_array($estado,[
    'CERO SIN HALLAZGO',
    'CERO NO OBLIGATORIO'
   ],true))$m['pendientes']++;

  }elseif((int)$dif<0){

   $m['faltantes']++;
   $m['piezas_faltantes']+=abs((int)$dif);

  }elseif((int)$dif>0){

   $m['sobrantes']++;
   $m['piezas_sobrantes']+=(int)$dif;

  }elseif($estado==='CUADRADO'){

   $m['cuadrados']++;
  }
 }

 $m['total_contados']=
  $m['sin_ceros']+
  $m['con_ceros']+
  $m['hallazgos_contados']+
  $m['contados_sin_dato'];

 // Efectividad independiente por tipo de diferencia.
 // Los pendientes nunca se consideran aciertos.

 $m['efectivos_faltantes']=
  $m['sin_ceros_evaluados']-
  $m['faltantes_sin_ceros'];

 $m['efectivos_sobrantes']=
  $m['sin_ceros_evaluados']-
  $m['sobrantes_sin_ceros'];

 return $m;
}
function gyd1619Pct(int $n,int $d):string{
 return $d>0?number_format(100*$n/$d,2).'%':'N/A';
}

function gyd1619Dashboard(array $s,bool $sim):void{

 $db=(new Database())->connect();

 $m=gyd1619Metrics($s,$db);

 $j=$s['j'];

 $e=static fn($v)=>htmlspecialchars(
  (string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'
 );

 $n=static fn($v)=>number_format((int)$v);

  $cards=[
  ['Total de codigos referencia WinCaja',
   $n($m['referencia_total'])],

  ['Referencia WinCaja sin ceros',
   $n($m['referencia_sin_ceros'])],

  ['Referencia WinCaja con ceros',
   $n($m['referencia_con_ceros'])],

  ['Total de codigos contados',
   $n($m['total_contados'])],

  ['Codigos sin ceros contados',
   $n($m['sin_ceros'])],

  ['Codigos con cero contados',
   $n($m['con_ceros'])]
 ];

 $rates=[
  [
   'Cobertura de conteo sin ceros',
   $m['sin_ceros'],
   $m['referencia_sin_ceros'],
   '#174675',
   'Codigos con captura fisica'
  ],
  [
   'Efectividad general sin ceros',
   $m['sin_ceros_cuadrados'],
   $m['referencia_sin_ceros'],
   '#18774d',
   'Codigos cuadrados'
  ],
  [
   'Efectividad frente a faltantes',
   $m['efectivos_faltantes'],
   $m['referencia_sin_ceros'],
   '#a52630',
   'Codigos evaluados sin faltante'
  ],
  [
   'Efectividad frente a sobrantes',
   $m['efectivos_sobrantes'],
   $m['referencia_sin_ceros'],
   '#245ca3',
   'Codigos evaluados sin sobrante'
  ]
 ];
?>
 <!doctype html>
 <html lang="es">
 <head>
 <meta charset="utf-8">
 <meta name="viewport" content="width=device-width,initial-scale=1">
 <title>Efectividad de inventario G&D</title>
 <style>
 *{box-sizing:border-box}
 body{
  font:12px Arial,sans-serif;
  background:#eaf0f6;
  color:#172b3f;
  margin:0;
 }
 .sheet{
  max-width:190mm;
  margin:15px auto;
  background:white;
  padding:10mm;
 }
 header{
  position:relative;
  text-align:center;
  border-bottom:2px solid #174675;
  padding-bottom:12px;
 }
 header img{
  position:absolute;
  left:0;
  top:0;
  width:58px;
  max-height:65px;
  object-fit:contain;
 }
 h1{font-size:18px;margin:4px}
 h2{font-size:15px;margin:5px}
 h3{font-size:13px;color:#174675;margin:12px 0 8px}
 p{margin:6px 0;line-height:1.4}
 .grid{
  display:grid;
  grid-template-columns:repeat(3,1fr);
  gap:9px;
  margin-top:14px;
 }
 .card{
  border:1px solid #d3dfec;
  border-radius:7px;
  padding:5px;
 }
 .card strong{
  display:block;
  color:#174675;
  font-size:22px;
  margin-top:7px;
 }
 .rate{
  margin:7px 0;
  break-inside:avoid;
 }
 .ratehead{
  display:flex;
  justify-content:space-between;
  align-items:center;
  font-weight:bold;
 }
 .ratehead strong{font-size:20px}
 .track{
  height:10px;
  margin:5px 0;
  border:1px solid #c9d4df;
  background:#e7edf3;
  border-radius:4px;
  overflow:hidden;
 }
 .fill{height:100%}
 table{
  width:100%;
  border-collapse:collapse;
  margin:10px 0;
 }
 td,th{
  padding:5px;
  border:1px solid #b9c7d6;
  text-align:right;
 }
 td:first-child,th:first-child{text-align:left}
 th{background:#e1eaf4;color:#174675}
 .signs{grid-template-columns:1fr 1fr!important;
  display:grid;
  grid-template-columns:repeat(3,1fr);
  gap:25px;
  margin-top:22px;
  text-align:center;
  font-size:10px;
 }
 .sign{
  border-top:1px solid #263544;
  padding-top:6px;
 }
 .note{font-size:10px;color:#44576b}
 .toolbar{text-align:center;margin:15px}
 button{
  border:0;
  background:#174675;
  color:white;
  padding:12px 22px;
  border-radius:7px;
  cursor:pointer;
 }
 .warning{
  padding:9px;
  background:#fff4dc;
  border:1px solid #dfba62;
 }
 @page{size:A4 portrait;margin:10mm}
 @media print{
  body{background:white}
  .toolbar{display:none}
  .sheet{margin:0;padding:0;max-width:none}
  *{
   print-color-adjust:exact;
   -webkit-print-color-adjust:exact;
  }
  header,.grid,table,.signs{grid-template-columns:1fr 1fr!important;break-inside:avoid}
 }
 </style>
 </head>
 <body>
 <div class="toolbar">
 <button onclick="window.print()">Imprimir / Guardar PDF</button>
 </div>
 <main class="sheet">
 <header>
 <img src="assets/img/principal2.png" alt="G&D">
 <h1>DISTRIBUCIÓN G&D S.A. DE C.V.</h1>
 <h2>EFECTIVIDAD DEL INVENTARIO</h2>
 <h3><?= $e(strtoupper($j['sucursal'])) ?></h3>
 <p>Jornada #<?= (int)$j['id'] ?> |
 <?= !empty($j['cerrado_en'])?'FINALIZADO':'PROVISIONAL' ?></p>
 <p>Fecha de corte: <?= $e($j['corte']??'') ?></p>
 <p>Fecha de emisión: <?= date('d/m/Y') ?></p>
 <?php if($sim):?><p>SIMULACIÓN - SIN VALIDEZ OPERATIVA</p><?php endif;?>
 </header>

 <?php if(empty($j['cerrado_en'])):?>
 <p class="warning">Inventario en proceso. Resultados provisionales.</p>
 <?php endif;?>

 <div class="grid">
 <?php foreach($cards as [$label,$value]):?>
 <div class="card">
 <?= $e($label) ?>
 <strong><?= $e($value) ?></strong>
 </div>
 <?php endforeach;?>
 </div>

 <h3>INDICADORES DE EFECTIVIDAD</h3>

 <?php foreach($rates as [$label,$ok,$total,$color,$detalle]):
 $pct=$total>0?100*$ok/$total:0;
 ?>
 <div class="rate">
 <div class="ratehead">
 <span><?= $e($label) ?></span>
 <strong style="color:<?=$color?>">
 <?= gyd1619Pct($ok,$total) ?>
 </strong>
 </div>
 <div class="track">
 <div class="fill" style="width:<?=$pct?>%;background:<?=$color?>"></div>
 </div>
 <small><?= $n($ok) ?> de <?= $n($total) ?> <?= $e($detalle) ?></small>
 </div>
 <?php endforeach;?>

  <h3>RESULTADOS RESPECTO A WINCAJA SIN CEROS</h3>

 <table>
 <tr>
 <th>Indicador</th>
 <th>Codigos</th>
 <th>Porcentaje</th>
 </tr>

 <?php foreach([
  ['Cuadrados','sin_ceros_cuadrados','#18774d'],
  ['Faltantes','faltantes_sin_ceros','#a52630'],
  ['Sobrantes','sobrantes_sin_ceros','#245ca3'],
  ['Pendientes de evaluar','pendientes_sin_ceros','#825b17'],
  ['Sin captura fisica','sin_captura','#825b17']
 ] as [$label,$key,$color]):?>

 <tr style="color:<?=$color?>">
 <td><?= $e($label) ?></td>
 <td><?= $n($m[$key]) ?></td>
 <td><?= gyd1619Pct(
  $m[$key],$m['referencia_sin_ceros']
 ) ?></td>
 </tr>

 <?php endforeach;?>
 </table>

 <h3>DIFERENCIAS GENERALES DEL INVENTARIO</h3>

 <table>
 <tr>
 <th>Concepto</th><th>Codigos</th><th>Piezas</th>
 </tr>
 <tr style="color:#a52630">
 <td>Faltantes</td>
 <td><?= $n($m['faltantes']) ?></td>
 <td><?= $n($m['piezas_faltantes']) ?></td>
 </tr>
 <tr style="color:#245ca3">
 <td>Sobrantes</td>
 <td><?= $n($m['sobrantes']) ?></td>
 <td><?= $n($m['piezas_sobrantes']) ?></td>
 </tr>
 <tr>
 <td>Sobrantes de referencia cero</td>
 <td><?= $n($m['sobrantes_con_ceros']) ?></td>
 <td>—</td>
 </tr>
 <tr>
 <td>Hallazgos contados fuera de referencia</td>
 <td><?= $n($m['hallazgos_contados']) ?></td>
 <td>—</td>
 </tr>
 <tr>
 <td>Referencias sin cantidad definida</td>
 <td><?= $n($m['referencia_sin_dato']) ?></td>
 <td>—</td>
 </tr>
 </table>

 <p class="note">
 Base de todos los porcentajes: codigos de la referencia
 aprobada WinCaja con existencia distinta de cero.
 Se excluyen los codigos descartados de la importacion.
 Cada referencia se contabiliza una sola vez.
 Los pendientes no se consideran aciertos.
 Las capturas fisicas excluyen borradores y precargas.
 En Hidalgo el resultado general incluye la Bodega vigente.
 N/A indica que no existe base para calcular el porcentaje.
 </p>
<div class="signs">
 <div class="sign">GERENTE DE SUCURSAL</div>
 <div class="sign">GERENCIA ADMINISTRATIVA</div>
 <div class="sign">ADMINISTRATIVO</div>
 <div class="sign">ADMINISTRATIVO</div>
 </div>

 </main>
 </body>
 </html>
 <?php
}