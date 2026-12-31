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
  'sin_ceros',
  'con_ceros',
  'sin_ceros_cuadrados',
  'ceros_cuadrados',
  'cuadrados',
  'faltantes',
  'sobrantes',
  'piezas_faltantes',
  'piezas_sobrantes',
  'faltantes_iniciales',
  'sobrantes_iniciales',
  'faltantes_recuperados',
  'sobrantes_corregidos',
  'pendientes',
  'sin_captura'
 ],0);

 $q=$db->prepare("
 SELECT DISTINCT c.ref_id
 FROM gyd_v155_capturas c
 JOIN gyd_v155_equipos e ON e.id=c.equipo_id
 WHERE e.jornada_id=?
 AND c.etapa=1
 AND (?=10 OR e.area<>'BODEGA')
 ");

 $q->execute([$j,$j]);

 $capturados=array_fill_keys(
  $q->fetchAll(PDO::FETCH_COLUMN),true
 );

 $q=$db->prepare("
 SELECT ref_id,sentido
 FROM gyd_v155_solicitudes
 WHERE jornada_id=?
 AND tipo='FARMACIA'
 AND etapa=2
 ");

 $q->execute([$j]);

 $iniciales=array_column(
  $q->fetchAll(PDO::FETCH_ASSOC),
  'sentido',
  'ref_id'
 );

 foreach($s['farmacia'] as $r){

  $id=(int)$r['ref_id'];

  $ref=!empty($s['precarga_hidalgo'])
   ?($r['referencia_general']??null)
   :($r['referencia']??null);

  $dif=$r['dif']??null;

  $contado=isset($capturados[$id]);

  $cuadrado=$dif!==null&&
   (int)$dif===0&&
   ($r['estado']??'')==='CUADRADO';

  if($contado&&$ref!==null){

   if((int)$ref!==0){

    $m['sin_ceros']++;

    if($cuadrado)$m['sin_ceros_cuadrados']++;

   }else{

    $m['con_ceros']++;

    if($cuadrado)$m['ceros_cuadrados']++;
   }

   if($cuadrado)$m['cuadrados']++;

  }elseif($ref!==null&&(int)$ref!==0){

   $m['sin_captura']++;
  }

  if($dif===null){

   if(!in_array(
    $r['estado']??'',
    ['CERO SIN HALLAZGO','CERO NO OBLIGATORIO'],
    true
   ))$m['pendientes']++;

  }elseif((int)$dif<0){

   $m['faltantes']++;
   $m['piezas_faltantes']+=abs((int)$dif);

  }elseif((int)$dif>0){

   $m['sobrantes']++;
   $m['piezas_sobrantes']+=(int)$dif;
  }

  $sentido=$iniciales[$id]??'';

  if($sentido==='FALTANTE'){

   $m['faltantes_iniciales']++;

   if($cuadrado)$m['faltantes_recuperados']++;

  }elseif($sentido==='SOBRANTE'){

   $m['sobrantes_iniciales']++;

   if($cuadrado)$m['sobrantes_corregidos']++;
  }
 }

 $m['total_contados']=$m['sin_ceros']+$m['con_ceros'];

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
  ['Codigos contados sin ceros',$n($m['sin_ceros'])],
  ['Codigos con cero contados',$n($m['con_ceros'])],
  ['Total de codigos contados',$n($m['total_contados'])],
  ['Codigos sin cero cuadrados',$n($m['sin_ceros_cuadrados'])]
 ];

 $rates=[
  [
   'Efectividad de codigos sin ceros',
   $m['sin_ceros_cuadrados'],
   $m['sin_ceros'],
   '#18774d'
  ],
  [
   'Efectividad en faltantes iniciales',
   $m['faltantes_recuperados'],
   $m['faltantes_iniciales'],
   '#a52630'
  ],
  [
   'Efectividad en sobrantes iniciales',
   $m['sobrantes_corregidos'],
   $m['sobrantes_iniciales'],
   '#245ca3'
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
  grid-template-columns:1fr 1fr;
  gap:9px;
  margin-top:14px;
 }
 .card{
  border:1px solid #d3dfec;
  border-radius:7px;
  padding:10px;
 }
 .card strong{
  display:block;
  color:#174675;
  font-size:25px;
  margin-top:7px;
 }
 .rate{
  margin:12px 0;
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
  padding:7px;
  border:1px solid #b9c7d6;
  text-align:right;
 }
 td:first-child,th:first-child{text-align:left}
 th{background:#e1eaf4;color:#174675}
 .signs{
  display:grid;
  grid-template-columns:1fr 1fr;
  gap:25px;
  margin-top:32px;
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
  header,.grid,table,.signs{break-inside:avoid}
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

 <?php foreach($rates as [$label,$ok,$total,$color]):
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
 <small><?= $n($ok) ?> de <?= $n($total) ?> códigos cuadrados</small>
 </div>
 <?php endforeach;?>

 <h3>RESULTADOS DEL INVENTARIO</h3>

 <table>
 <tr><th>Indicador</th><th>Códigos</th><th>Piezas</th></tr>

 <tr>
 <td>Cuadrados contados</td>
 <td><?= $n($m['cuadrados']) ?></td><td>—</td>
 </tr>

 <tr>
 <td>Faltantes iniciales solicitados</td>
 <td><?= $n($m['faltantes_iniciales']) ?></td><td>—</td>
 </tr>

 <tr>
 <td>Sobrantes iniciales solicitados</td>
 <td><?= $n($m['sobrantes_iniciales']) ?></td><td>—</td>
 </tr>

 <tr style="color:#a52630">
 <td>Faltantes vigentes</td>
 <td><?= $n($m['faltantes']) ?></td>
 <td><?= $n($m['piezas_faltantes']) ?></td>
 </tr>

 <tr style="color:#245ca3">
 <td>Sobrantes vigentes</td>
 <td><?= $n($m['sobrantes']) ?></td>
 <td><?= $n($m['piezas_sobrantes']) ?></td>
 </tr>

 <tr>
 <td>Referencias pendientes</td>
 <td><?= $n($m['pendientes']) ?></td><td>—</td>
 </tr>

 <tr>
 <td>Referencias sin cero sin captura C1</td>
 <td><?= $n($m['sin_captura']) ?></td><td>—</td>
 </tr>
 </table>

 <p class="note">
 Los códigos contados requieren una captura explícita en C1.
 Los faltantes y sobrantes iniciales se identifican mediante
 las solicitudes de C2. Se consideran corregidos cuando
 terminan cuadrados, no cuando únicamente se confirman.
 N/A significa que no existe una base para calcular el porcentaje.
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