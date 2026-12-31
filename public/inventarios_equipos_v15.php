<?php
declare(strict_types=1);
require_once __DIR__.'/../app/helpers/auth.php';
requireLogin();
require_once __DIR__.'/../app/controllers/EquiposInventarioV155.php';
header('Cache-Control: no-store, private');
require_once __DIR__.'/../app/helpers/inventarios_traza_v162.php';
require_once __DIR__.'/../app/helpers/inventarios_avance_v163.php';
require_once __DIR__.'/../app/helpers/inventarios_reconteos_v1616.php';
function v155e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function v155url(array $p=[]):string{return 'inventarios_equipos_v15.php'.($p?'?'.http_build_query($p):'');}
function v155hidden(string $action,array $data=[]):void{foreach(['csrf'=>$_SESSION['v155_csrf'],'accion'=>$action]+$data as $k=>$v)echo '<input type="hidden" name="'.v155e($k).'" value="'.v155e($v).'">';}
function v155text(string $name,string $placeholder='Motivo / evidencia'):void{echo '<label>'.v155e($placeholder).'<textarea name="'.v155e($name).'" required minlength="8" maxlength="2000"></textarea></label>';}
function v155csv($out,array $row):void{foreach($row as &$v)if(is_string($v)&&preg_match('/^[=+\-@\t\r]/',$v))$v="'".$v;unset($v);fputcsv($out,$row,';','"','');}
/** V15.6.13: monitor general de lectura, sin consultas SQL adicionales. */
function gyd1613coverage(array $s):array{
 $total=0;
 $captured=0;
 $complete=0;
 $positiveTotal=0;
 $positiveCaptured=0;
 $positiveComplete=0;
 $teams=$s['teams'];
 foreach($s['rows'] as $r){
  if($r['referencia']===null)continue;
  $total++;
  $has=false;
  $done=count($teams)>0;
  foreach($teams as $t){
   $cap=$r['capturas'][1][$t['id']]??null;
   if($cap!==null)$has=true;
   if($cap===null&&empty($t['cerrado_en']))$done=false;
  }
  if($has)$captured++;
  if($done)$complete++;

  // V15.6.14: existencia positiva esperada en el alcance fisico de C1.
  if((int)$r['referencia']>0){
   $positiveTotal++;
   if($has)$positiveCaptured++;
   if($done)$positiveComplete++;
  }
 }
 return [
  'c1_total1613'=>$total,
  'c1_captured1613'=>$captured,
  'c1_complete1613'=>$complete,
  'c1_positive_total1614'=>$positiveTotal,
  'c1_positive_captured1614'=>$positiveCaptured,
  'c1_positive_complete1615'=>$positiveComplete
 ];
}

function gyd1613bar(string $label,int $done,int $total,string $color):void{
 $pct=$total>0?min(100,max(0,100*$done/$total)):0;
 echo '<div style="margin-top:14px">';
 echo '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:7px">';
 echo '<span style="font-size:13px;font-weight:600">'.v155e($label).'</span>';
 echo '<strong style="font-size:20px;color:'.$color.'">'.v155e(gyd163pct($done,$total)).'</strong>';
 echo '</div>';
 echo '<div role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.round($pct,1).'" style="height:14px;background:#e2e8f0;border-radius:8px;overflow:hidden">';
 echo '<div style="height:100%;width:'.$pct.'%;background:'.$color.';border-radius:8px"></div>';
 echo '</div>';
 echo '<div style="font-size:12px;color:#475569;margin-top:6px">'.number_format($done).' / '.number_format($total).' referencias</div>';
 echo '</div>';
}

function gyd1613monitor(array $summary):void{
 $branches=[];
 foreach($summary as $r){
  $id=(int)$r['j'];
  if(!isset($branches[$id])){
   $branches[$id]=[
    'j'=>$id,
    'sucursal'=>$r['sucursal'],
    'total'=>0,
    'captured'=>0,
    'complete'=>0,
    'positive_total'=>0,
    'positive_captured'=>0,
    'positive_complete'=>0,
    'teams'=>0,
    'closed'=>0,
    'tipo'=>$r['tipo']
   ];
  }
  $branches[$id]['total']+=(int)($r['c1_total1613']??0);
  $branches[$id]['captured']+=(int)($r['c1_captured1613']??0);
  $branches[$id]['complete']+=(int)($r['c1_complete1613']??0);
  $branches[$id]['positive_total']+=(int)($r['c1_positive_total1614']??0);
  $branches[$id]['positive_captured']+=(int)($r['c1_positive_captured1614']??0);
  $branches[$id]['positive_complete']+=(int)($r['c1_positive_complete1615']??0);
  $branches[$id]['teams']+=(int)$r['equipos'];
  $branches[$id]['closed']+=(int)$r['cerrados'];
  if($r['tipo']==='FARMACIA')$branches[$id]['tipo']='FARMACIA';
 }

 $orders=[
  'positive'=>'Productos con existencia (sin ceros)',
  'captured'=>'Referencias con captura',
  'complete'=>'Referencias completas',
  'positive_complete'=>'Referencias completas (sin ceros)'
 ];
 $order=$_GET['orden1614']??'positive';
 if(!is_string($order)||!isset($orders[$order]))$order='positive';

 uasort($branches,function($a,$b)use($order){
  $num=$order==='positive'?'positive_captured':$order;
  $den=in_array($order,['positive','positive_complete'],true)?'positive_total':'total';
  $pa=$a[$den]?$a[$num]/$a[$den]:-1;
  $pb=$b[$den]?$b[$num]/$b[$den]:-1;
  return ($pb<=>$pa)?:strcmp($a['sucursal'],$b['sucursal']);
 });

 echo '<section style="margin-bottom:20px">';
 echo '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">';
 echo '<h2 style="margin:0">Monitor general de avance por sucursal</h2>';
 echo '<a class="btn secondary" href="'.v155e(v155url(['orden1614'=>$order])).'">Actualizar avance</a>';
 echo '</div>';
 echo '<p style="color:#64748b">Conteo 1 - Actualizacion manual.</p>';
 echo '<form method="get" action="'.v155e(v155url()).'" style="display:flex;align-items:end;flex-wrap:wrap;gap:12px;margin:16px 0">';
 echo '<label style="flex:1;min-width:220px">Ordenar sucursales por<select name="orden1614">';
 foreach($orders as $key=>$label){
  echo '<option value="'.v155e($key).'"'.($key===$order?' selected':'').'>'.v155e($label).'</option>';
 }
 echo '</select></label>';
 echo '<button type="submit">Ordenar</button></form>';

 if(!$branches){
  echo '<p>No existen jornadas activas de conteo.</p></section>';
  return;
 }

 echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,330px),1fr));gap:16px">';

 $position=0;

 foreach($branches as $r){
  $position++;
  echo '<article style="border:1px solid #dbe4ed;border-radius:12px;background:#fff;padding:18px;box-sizing:border-box">';
  echo '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">';
  echo '<div><div style="font-size:11px;color:#64748b;font-weight:600">POSICION '.$position.'</div>';
  echo '<h3 style="font-size:19px;margin:5px 0">'.v155e($r['sucursal']).'</h3>';
  echo '<div style="font-size:12px;color:#475569">Jornada #'.$r['j'].' - '.number_format($r['total']).' referencias</div></div>';
  echo '<span class="tag">C1</span></div>';

  gyd1613bar('Referencias con captura',$r['captured'],$r['total'],'#2563a6');
  gyd1613bar('Referencias completas',$r['complete'],$r['total'],'#23845d');

  echo '<div style="margin-top:16px;padding:12px;background:#fffbeb;border:1px solid #f1dfb5;border-radius:8px">';
  gyd1613bar('Con existencia - Sin ceros',$r['positive_captured'],$r['positive_total'],'#b77912');
  echo '<small style="display:block;color:#785b27;margin-top:8px">Solo referencias con existencia esperada mayor a cero.</small>';
  echo '</div>';

  echo '<div style="margin-top:12px;padding:12px;background:#f7f3ff;border:1px solid #d9c8ee;border-radius:8px">';
  gyd1613bar('Referencias completas - Sin ceros',$r['positive_complete'],$r['positive_total'],'#8055b5');
  echo '<small style="display:block;color:#63468a;margin-top:8px">Existencia positiva y todas las sesiones respondidas o finalizadas.</small>';
  echo '</div>';

  echo '<div style="display:flex;justify-content:space-between;gap:10px;margin:16px 0;padding:10px;background:#f1f5f9;border-radius:8px">';
  echo '<span>Sesiones finalizadas</span><b>'.$r['closed'].' / '.$r['teams'].'</b>';
  echo '</div>';

  echo '<a class="btn secondary" href="'.v155e(v155url(['j'=>$r['j'],'tipo'=>$r['tipo']])).'">Consultar jornada</a>';
  echo '</article>';
 }

 echo '</div>';
 echo '<p class="note" style="margin-top:16px">La cobertura cuenta cada referencia capturada una sola vez dentro de su tipo de inventario. Las referencias completas conservan el criterio de todas las sesiones. El porcentaje no equivale al recorrido fisico ni garantiza que el producto este cuadrado. La Bodega precargada de Hidalgo no se considera captura fisica de C1. El indicador sin ceros utiliza las referencias positivas del alcance fisico: en Hidalgo, Farmacia esperada descontando Bodega precargada; en Tuxtla, el inventario general. Los productos con referencia cero se conservan en los indicadores generales y en la conciliacion. Las referencias completas sin ceros aplican el mismo criterio de finalizacion de sesiones, exclusivamente sobre las referencias positivas.</p>';
 echo '</section>';
}

function v155summary(EquiposInventarioV155 $ctl,bool $avance1613=false,?PDO $db1616=null,int $stage1616=1):array{$out=[];foreach($ctl->journeys() as $j){if(!$j['activa']||!$j['iniciado']||$j['publicado_en']||$j['cancelado_en'])continue;foreach(['FARMACIA','BODEGA'] as $type){$s=$ctl->report((int)$j['id'],$type);if(!$s['teams'])continue;$avance=[];if($avance1613){if($stage1616===1){$avance=gyd1613coverage($s);}elseif($db1616){$extra1616=gyd1616Load($db1616,(int)$j['id'],$stage1616);$avance=['reconteo1616'=>gyd1616Summary($s,$extra1616,$type,$stage1616)];}}$count=['faltantes'=>0,'sobrantes'=>0,'esperando'=>0,'identificar'=>0,'confirmar'=>0];foreach($s['rows'] as $r){if($r['estado']==='IDENTIFICAR')$count['identificar']++;elseif($r['pendiente']&&$s['closed'])$count['esperando']++;elseif(str_starts_with($r['estado'],'SOLICITAR CONTEO '))$count[$r['dif']<0?'faltantes':'sobrantes']++;elseif($r['estado']==='CONFIRMAR DIFERENCIA')$count['confirmar']++;}if($type==='BODEGA')$count['identificar']+=count(array_filter($ctl->bodegaFindings((int)$j['id']),fn($h)=>$h['vinculado_ref']===null));$out[]=['j'=>(int)$j['id'],'sucursal'=>$j['sucursal'],'tipo'=>$type,'equipos'=>count($s['teams']),'cerrados'=>count(array_filter($s['teams'],fn($t)=>$t['cerrado_en']))]+$count+$avance;}}return $out;}
$_SESSION['v155_csrf']??=bin2hex(random_bytes(32));$team=max(0,(int)($_GET['equipo']??0));$j=max(0,(int)($_GET['j']??0));$type=(string)($_GET['tipo']??'FARMACIA');if(!in_array($type,['FARMACIA','BODEGA'],true))$type='FARMACIA';$err='';$msg=(string)($_SESSION['v155_msg']??'');unset($_SESSION['v155_msg']);
try{
 $db=(new Database())->connect();$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$session=currentUser();$st=$db->prepare('SELECT id,nombre,rol,estado,usuario FROM usuarios WHERE id=?');$st->execute([$session['id']]);$u=$st->fetch(PDO::FETCH_ASSOC);if(!$u||!(int)$u['estado']||$u['rol']!==$session['rol']||!in_array($u['rol'],array_merge(EquiposInventarioV155::ROLES,EquiposInventarioV155::EXISTENTES),true)){http_response_code(403);exit('Cuenta no autorizada. Cierra sesión y consulta al administrador.');}if($u['usuario']==='CDH09'){try{require __DIR__.'/../app/views/inventarios/bodega_hidalgo_v169.php';}catch(Throwable $e){error_log('Bodega169: '.$e->getMessage());http_response_code(503);echo 'No se pudo consultar Bodega. Contacta al administrador.';}exit;}
 $ctl=new EquiposInventarioV155($db,$u);$admin=$ctl->admin();$supervisor=$ctl->supervisor();$viewReports=$ctl->canViewReports();$preHidalgo=$viewReports&&$j?$ctl->hidalgoMode($j):null;$tuxtlaGeneral=$viewReports&&$j?$ctl->tuxtlaMode($j):null;if(($preHidalgo||$tuxtlaGeneral)&&$type==='BODEGA')$type='FARMACIA';
 if(isset($_GET['bodega169_admin'])){
  if(!$viewReports||!$preHidalgo||!$j)throw new DomainException('Consulta no autorizada.');
  $rows=gyd169q($db,"SELECT t.ref_id,t.etapa,COALESCE(r.articulo,h.codigo) articulo,COALESCE(r.barras,h.codigo) barras,COALESCE(r.descripcion,h.descripcion) descripcion,b.bodega precarga,t.fisico,t.nota,u.nombre,t.solicitado_en,t.guardado_en,t.enviado_en FROM gyd_v169_bodega t JOIN usuarios u ON u.id=t.usuario_id LEFT JOIN inventarios_suc_detalle d ON d.jornada_id=t.jornada_id AND d.id=t.ref_id LEFT JOIN inventarios_suc_importacion_detalle r ON r.id=d.referencia_id LEFT JOIN inventarios_suc_farmacia_hallazgos h ON h.jornada_id=t.jornada_id AND h.id=t.ref_id LEFT JOIN gyd_v164b_saldos b ON b.jornada_id=t.jornada_id AND b.ref_id=t.ref_id WHERE t.jornada_id=? ORDER BY t.etapa,descripcion",[$j])->fetchAll(PDO::FETCH_ASSOC);
  header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="GYD_Bodega_Hidalgo_'.$j.'.csv"');$f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");v155csv($f,['Referencia','Etapa','Articulo','Barras','Descripcion','Precarga original','Fisico capturado','Nota','Responsable','Solicitado','Guardado','Enviado']);foreach($rows as $r)v155csv($f,array_values($r));fclose($f);exit;
 }
 if(isset($_GET['precarga164b'])){
  if(!$viewReports||!$j||!$preHidalgo||$_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(403);exit('Precarga no autorizada.');}
  $rows=array_values(gyd164bMap($db,$j));$q=substr(trim((string)($_GET['q']??'')),0,150);$f=(string)($_GET['f']??'todos');if(!in_array($f,['todos','con_bodega','negativos'],true))$f='todos';$rows=array_values(array_filter($rows,fn($r)=>($q===''||stripos($r['codigo'].' '.$r['barras'].' '.$r['descripcion'],$q)!==false)&&($f==='todos'||($f==='con_bodega'&&(int)$r['bodega']>0)||($f==='negativos'&&(int)$r['bodega']>(int)$r['wincaja']))));
  if(isset($_GET['exportar'])){header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="Precarga_Bodega_Hidalgo_J'.$j.'.csv"');$o=fopen('php://output','w');fwrite($o,"\xEF\xBB\xBF");v155csv($o,['Jornada','Origen','Corte WinCaja','Corte Bodega','Código','Barras','Descripción','WinCaja general','Bodega sistema NO verificada','Farmacia esperada']);foreach($rows as $r)v155csv($o,[$j,$preHidalgo['origen'],$preHidalgo['corte_wincaja'],$preHidalgo['corte_bodega'],$r['codigo'],$r['barras'],$r['descripcion'],$r['wincaja'],$r['bodega'],(int)$r['wincaja']-(int)$r['bodega']]);fclose($o);exit;}
  $pages=max(1,(int)ceil(count($rows)/50));$pg=min($pages,max(1,(int)($_GET['p']??1)));$base=['j'=>$j,'precarga164b'=>1,'q'=>$q,'f'=>$f];?>
  <!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>G&amp;D · Bodega precargada</title><style>body{margin:0;font:15px system-ui;background:#eef3f8;color:#173553}main{max-width:1200px;margin:auto;padding:16px}section{background:white;padding:16px;border-radius:10px;margin:12px 0}.btn,button{display:inline-block;background:#19598e;color:white;padding:9px 13px;border:0;border-radius:7px;text-decoration:none;cursor:pointer}input,select{padding:9px;max-width:90%}table{width:100%;border-collapse:collapse}th,td{padding:9px;border-bottom:1px solid #d6e0e9;text-align:left}th{background:#e8eff6}.scroll{overflow:auto}.warning{color:#a12835}</style><main><section><a class="btn" href="<?=v155e(v155url(['j'=>$j]))?>">Regresar a control de inventario</a><h1>Bodega precargada · Ciudad Hidalgo</h1><p><b>Jornada #<?=$j?></b> · Existencia registrada en sistema, NO verificada físicamente.</p><p>Origen: <?=v155e($preHidalgo['origen'])?> · WinCaja: <?=v155e($preHidalgo['corte_wincaja'])?> · Bodega: <?=v155e($preHidalgo['corte_bodega'])?> · Usuario #<?=v155e($preHidalgo['usuario_id'])?></p><p><b><?=number_format((int)$preHidalgo['piezas'])?></b> piezas congeladas · <?=number_format((int)$preHidalgo['filas'])?> filas de origen. No se modifica el inventario real.</p></section><section><form method="get"><input type="hidden" name="j" value="<?=$j?>"><input type="hidden" name="precarga164b" value="1"><input name="q" value="<?=v155e($q)?>" placeholder="Código / descripción"><select name="f"><option value="todos" <?=$f==='todos'?'selected':''?>>Todos</option><option value="con_bodega" <?=$f==='con_bodega'?'selected':''?>>Con Bodega</option><option value="negativos" <?=$f==='negativos'?'selected':''?>>Bodega supera WinCaja</option></select> <button>Filtrar</button> <a class="btn" href="<?=v155e(v155url($base+['exportar'=>1]))?>">Descargar CSV</a></form><p><?=count($rows)?> productos · Página <?=$pg?> de <?=$pages?></p><div class="scroll"><table><thead><tr><th>Código / descripción</th><th>WinCaja general</th><th>Bodega precargada</th><th>Farmacia esperada</th></tr></thead><tbody><?php foreach(array_slice($rows,($pg-1)*50,50) as $r):$rest=(int)$r['wincaja']-(int)$r['bodega'];?><tr><td><b><?=v155e($r['descripcion'])?></b><br><small><?=v155e($r['barras']?:$r['codigo'])?></small></td><td><?=number_format((int)$r['wincaja'])?></td><td><?=number_format((int)$r['bodega'])?></td><td class="<?=$rest<0?'warning':''?>"><?=number_format($rest)?><?=$rest<0?' · Revisar':''?></td></tr><?php endforeach;?></tbody></table></div><?php if($pg>1):?><a class="btn" href="<?=v155e(v155url($base+['p'=>$pg-1]))?>">Anterior</a><?php endif;if($pg<$pages):?><a class="btn" href="<?=v155e(v155url($base+['p'=>$pg+1]))?>">Siguiente</a><?php endif;?></section></main></html><?php exit;
 }
 if(isset($_GET['carpeta_equipo'])){
  if(!$viewReports||$_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(403);exit('Consulta de conteos no autorizada.');}
  $folderTeam=(int)$_GET['carpeta_equipo'];$stage=(int)($_GET['etapa']??1);$cycleOrigin=max(0,(int)($_GET['ciclo_origen']??0));
  if(!$j||!$folderTeam||!in_array($stage,[1,2,3,4],true)){http_response_code(400);exit('Jornada, equipo o etapa inválida.');}
  $jj=$ctl->journey($j);$st=$db->prepare('SELECT * FROM gyd_v155_equipos WHERE id=? AND jornada_id=?');$st->execute([$folderTeam,$j]);$ft=$st->fetch(PDO::FETCH_ASSOC);if(!$ft){http_response_code(404);exit('Equipo ajeno a esta jornada.');}
  $kind=$ft['area']==='BODEGA'&&!$tuxtlaGeneral?'BODEGA':'FARMACIA';$snap=$ctl->report($j,$kind);
  $st=$db->prepare('SELECT ref_id,fisico,actualizado,usuario_id FROM gyd_v155_capturas WHERE equipo_id=? AND etapa=?');$st->execute([$folderTeam,$stage]);$capt=array_column($st->fetchAll(PDO::FETCH_ASSOC),null,'ref_id');
  $st=$db->prepare('SELECT s.ref_id FROM gyd_v155_solicitudes s WHERE s.jornada_id=? AND s.tipo=? AND s.etapa=? AND (s.por_area168=0 OR EXISTS (SELECT 1 FROM gyd_v168_tomas k WHERE k.jornada_id=s.jornada_id AND k.tipo=s.tipo AND k.ref_id=s.ref_id AND k.etapa=s.etapa AND k.equipo_id=?))');$st->execute([$j,$kind,$stage,$folderTeam]);$requested=$stage===1?[]:$st->fetchAll(PDO::FETCH_COLUMN);
  $ids=array_unique(array_merge(array_keys($capt),$requested));$items=[];$historical=[];if($kind==='FARMACIA'){$st=$db->prepare("SELECT id,codigo,descripcion FROM inventarios_suc_farmacia_hallazgos WHERE jornada_id=? AND estado='VINCULADO'");$st->execute([$j]);$historical=array_column($st->fetchAll(PDO::FETCH_ASSOC),null,'id');}
  foreach($ids as $id){$r=$snap['rows'][$id]??[];$c=$capt[$id]??null;$h=$historical[$id]??null;$items[]=['ref'=>$id,'historico'=>$h!==null,'codigo'=>$r['articulo']??($h['codigo']??''),'barras'=>$r['barras']??'','descripcion'=>$r['descripcion']??($h['descripcion']??('Referencia histórica #'.$id)),'ubicacion'=>$r['ubicacion']??'','fisico'=>$c['fisico']??null,'fecha'=>$c['actualizado']??''];}
  usort($items,fn($a,$b)=>strcasecmp($a['descripcion'],$b['descripcion'])?:($a['ref']<=>$b['ref']));
  $q=substr(trim((string)($_GET['q']??'')),0,150);$all=count($items);$operativeCapt=array_diff_key($capt,$historical);$pieces=array_sum(array_column($operativeCapt,'fisico'));$pending=count(array_diff($requested,array_keys($capt)));if($q!=='')$items=array_values(array_filter($items,fn($r)=>stripos($r['codigo'].' '.$r['barras'].' '.$r['descripcion'].' '.$r['ubicacion'],$q)!==false));
  $pages=max(1,(int)ceil(count($items)/50));$pg=min($pages,max(1,(int)($_GET['p']??1)));$linkBase=['j'=>$j,'carpeta_equipo'=>$folderTeam,'etapa'=>$stage,'ciclo_origen'=>$cycleOrigin];
  ?> <!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>G&amp;D · Historial por equipo</title><style>body{margin:0;background:#eef3f8;color:#172b3f;font:16px system-ui,sans-serif}header{background:#143b63;color:white;padding:18px}main{max-width:1100px;margin:auto;padding:16px}section{background:white;border:1px solid #d6e0e9;border-radius:12px;padding:16px;margin-bottom:12px}a,button{display:inline-block;background:#19598e;color:white;padding:10px 13px;border:0;border-radius:7px;text-decoration:none;margin:3px;cursor:pointer}input{font:inherit;padding:9px;border:1px solid #a7b9cc;border-radius:7px;max-width:90%}table{width:100%;border-collapse:collapse;font-size:.9rem}td,th{padding:10px;text-align:left;border-bottom:1px solid #dae3ed}th{background:#e8eff6}small{color:#53677c}.scroll{overflow:auto}.warn{background:#fff0d7;padding:10px;border-radius:6px}.stats{display:flex;gap:25px;flex-wrap:wrap}.stats b{display:block;font-size:1.4rem}h1{margin:6px 0}</style></head><body><header><strong>FARMACIAS G&amp;D · HISTORIAL DE CONTEOS</strong></header><main><section><?php if($admin):?><a href="inventarios_sucursales.php#gydCarpetas">Regresar a carpetas</a><?php endif;?><a href="<?=v155url(['j'=>$j,'tipo'=>$kind])?>">Control de sucursal</a><p><small><?=v155e($jj['nombre'].' / '.$jj['sucursal'].' / '.$ft['area'])?></small></p><h1><?=v155e($ft['nombre'])?> · Conteo <?=$stage?></h1><?php if($jj['cancelado_en']):?><p class="warn">Jornada cancelada: consulta histórica, no válida para inventario operativo.</p><?php endif;?><p>Consulta de solo lectura. Las cantidades corresponden exclusivamente a esta etapa y equipo.</p><nav><?php foreach([1,2,3,4] as $n):?><a href="<?=v155url(array_replace($linkBase,['etapa'=>$n]))?>" <?=$n===$stage?'aria-current="page"':''?>>Conteo <?=$n?></a><?php endforeach;?></nav><div class="stats"><div>Capturas vigentes<b><?=count($operativeCapt)?></b></div><div>Piezas registradas<b><?=number_format($pieces)?></b></div><?php if($stage>1):?><div>Solicitudes<b><?=count($requested)?></b></div><div>Respuestas pendientes<b><?=$pending?></b></div><?php endif;?></div><?php if($stage===1):?><p><small><?= $ft['cerrado_en']?'Recorrido finalizado: lo no encontrado equivale a cero en esta zona.':'Recorrido todavía abierto: lo no capturado no se interpreta como cero.'?> Solo se listan capturas explícitas.</small></p><?php endif;?></section><section><form method="get"><?php foreach($linkBase as $k=>$val):?><input type="hidden" name="<?=v155e($k)?>" value="<?=v155e($val)?>"><?php endforeach;?><input name="q" value="<?=v155e($q)?>" placeholder="Código o descripción"><button>Filtrar</button></form><p><?=count($items)?> registros · Página <?=$pg?> de <?=$pages?></p><div class="scroll"><table><thead><tr><th>Producto / código</th><th>Ubicación</th><th>Cantidad física</th><th>Fecha de captura</th><th>Estado</th></tr></thead><tbody><?php foreach(array_slice($items,($pg-1)*50,50) as $r):?><tr><td><b><?=v155e($r['descripcion'])?></b><br><small><?=v155e($r['codigo'].' '.$r['barras'])?></small></td><td><?=v155e($r['ubicacion'])?></td><td><?= $r['fisico']===null?'—':number_format((int)$r['fisico'])?></td><td><?=v155e($r['fecha'])?></td><td><?=$r['historico']?'Histórico vinculado (no sumar)':($r['fisico']===null?'Pendiente':'Registrado')?></td></tr><?php endforeach;?></tbody></table></div><?php if(!$items):?><p>No hay registros para esta etapa o filtro.</p><?php endif;if($pg>1):?><a href="<?=v155url($linkBase+['q'=>$q,'p'=>$pg-1])?>">Anterior</a><?php endif;if($pg<$pages):?><a href="<?=v155url($linkBase+['q'=>$q,'p'=>$pg+1])?>">Siguiente</a><?php endif;?></section><?php if($stage===1&&$kind==='BODEGA'):$findings=array_filter($ctl->bodegaFindings($j),fn($h)=>(int)$h['equipo_id']===$folderTeam);if($findings):?><section><h2>Hallazgos de bodega</h2><p>No sumar otra vez los hallazgos ya vinculados a una captura.</p><div class="scroll"><table><thead><tr><th>Código</th><th>Descripción</th><th>Cantidad</th><th>Estado</th></tr></thead><tbody><?php foreach($findings as $h):?><tr><td><?=v155e($h['codigo'])?></td><td><?=v155e($h['descripcion'])?></td><td><?=v155e($h['fisico'])?></td><td><?=$h['vinculado_ref']===null?'Sin identificar':'Vinculado'?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;endif;?></main></body></html><?php exit;
 }
 if(isset($_GET['traza_v162'])){
  if(!$viewReports||!$j||$_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(403);exit('Consulta de trazabilidad no autorizada.');}
  $trace=gyd162data($db,$ctl,$j,$_GET);$export=(string)($_GET['exportar']??'');
  if($export==='xlsx')gyd162xlsx($trace,$j);
  $printing=$export==='imprimir';
  if(isset($_GET['fragmento'])){gyd162tables($trace,$j);exit;}
  ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>G&amp;D · Trazabilidad</title><style>body{margin:0;background:#eef3f8;color:#172b3f;font:15px system-ui,sans-serif}main{max-width:1500px;margin:auto;padding:16px}section{background:white;border:1px solid #d6e0e9;border-radius:12px;padding:16px}header{padding:16px;background:#143b63;color:white}.btn,button{display:inline-block;background:#19598e;color:white;border:0;border-radius:7px;padding:9px 13px;text-decoration:none;cursor:pointer;margin:4px}.secondary{background:#e5edf5;color:#153b63}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px}label{display:block}input,select{box-sizing:border-box;width:100%;font:inherit;padding:8px;border:1px solid #a7b9cc;border-radius:6px}table{width:100%;border-collapse:collapse;font-size:.88rem}th,td{padding:8px;border-bottom:1px solid #dae3ed;text-align:left;vertical-align:top;overflow-wrap:anywhere}th{background:#e8eff6}.scroll{overflow:auto}.note,small{color:#4e6276}@media print{body{background:white;font-size:10px}main{padding:0}section{border:0;padding:0}.no-print,nav,form{display:none}.scroll{overflow:visible}table{font-size:9px}th,td{padding:4px}thead{display:table-header-group}tr{break-inside:avoid}@page{size:A4 landscape;margin:10mm}}</style></head><body><header><b>FARMACIAS G&amp;D · TRAZABILIDAD DE INVENTARIO</b></header><main><section><div class="no-print"><a class="btn" href="<?=v155url(['j'=>$j])?>#actividadV16">Regresar a supervisión</a><?php if($printing):?><button onclick="window.print()">Imprimir / guardar PDF</button><?php endif;?></div><h1><?=v155e($trace['journey']['sucursal'].' · '.$trace['journey']['nombre'])?></h1><p>Jornada #<?=$j?> · Conteo <?=$trace['stage']?> · Consulta de solo lectura.</p><?php if($trace['journey']['cancelado_en']):?><p><b>Jornada cancelada: historial no operativo.</b></p><?php endif;?><?php gyd162tables($trace,$j,$printing);?></section><?php if(!$printing):?><section id="actividadV16" data-url="<?=v155e(v155url(['j'=>$j,'actividad_v16'=>1]))?>"><h2>Actividad de inventario</h2><p class="note">Aperturas, cierres, capturas, correcciones y otros movimientos. Se actualiza cada 5 segundos.</p><p id="actividadEstadoV16" role="status">Cargando movimientos…</p><div class="scroll"><table><thead><tr><th>Fecha / usuario</th><th>Sesión / área</th><th>Movimiento</th><th>Producto / detalle</th><th>Acumulado del área (etapa)</th></tr></thead><tbody id="actividadFilasV16"></tbody></table></div><button type="button" class="secondary" id="actividadActualV16">Volver a movimientos recientes</button> <button type="button" class="secondary" id="actividadAnteriorV16">Movimientos anteriores</button></section>
<?php endif;?></main><?php if(!$printing):?><script>(function(){
 const box=document.getElementById('actividadV16');if(!box)return;
 const tbody=document.getElementById('actividadFilasV16'),status=document.getElementById('actividadEstadoV16'),older=document.getElementById('actividadAnteriorV16');let before=0,last=0,busy=false,seq=0;
 async function load(){if(busy)return;busy=true;const ticket=++seq;try{const url=new URL(box.dataset.url,location.href);if(before)url.searchParams.set('antes',String(before));const response=await fetch(url,{cache:'no-store',credentials:'same-origin'});if(!response.ok)throw Error('No autorizado');const data=await response.json();if(ticket!==seq)return;const rows=data.movimientos;tbody.replaceChildren();last=0;for(const r of rows){const d=r.detalle||{},tr=document.createElement('tr');last=Number(r.id);const old=typeof d.antes==='object'&&d.antes?d.antes.fisico:d.antes;const details=[d.codigo,d.descripcion||(!d.codigo&&d.ref?'Ref. '+d.ref:''),d.etapa?'C'+d.etapa:'',old!=null?'Antes: '+old:'',d.fisico!=null?'Cantidad: '+d.fisico:'',d.modo||'',d.motivo||''].filter(Boolean).join(' · ');for(const val of [r.fecha+' · '+(r.usuario||'Usuario histórico')+' (#'+r.usuario_id+')',[d.equipo_nombre||'',d.equipo?'Sesión #'+d.equipo:'',d.area||''].filter(Boolean).join(' · '),({ABRIR_SESION:'Apertura de sesión',CERRAR_EQUIPO:'Cierre de sesión',SELLAR_CONTEO_1:'Cierre de recepción C1',CAPTURA:d.modo==='reemplazar'?'Corrección de captura':(d.modo==='sumar'?'Suma de piezas':'Captura'),ELIMINAR_CAPTURA:'Eliminación de captura',SOLICITAR_RECONTEO:'Solicitud de reconteo',REVERIFICACION_VOLUNTARIA:'Reverificación voluntaria'}[r.accion]||r.accion.replaceAll('_',' ')),r.explicacion||details||([d.motivo,d.equipo_origen?'Origen: sesión '+d.equipo_origen:'',Array.isArray(d.equipos)?'Sesiones: '+d.equipos.length:''].filter(Boolean).join(' · ')||'—'),d.total_area!=null?String(d.total_area)+' piezas · C'+d.etapa:'—']){const td=document.createElement('td');td.textContent=val;tr.appendChild(td);}tbody.appendChild(tr);}older.disabled=rows.length<50;status.textContent=rows.length?(before?'Historial anterior · ':'Últimos movimientos · ')+rows.length:'No hay más movimientos.';}catch(e){status.textContent='No se pudo actualizar la actividad. Intenta nuevamente.';}finally{busy=false;}}
 older.addEventListener('click',()=>{if(!busy&&last){before=last;load();}});document.getElementById('actividadActualV16').addEventListener('click',()=>{if(!busy){before=0;load();}});load();setInterval(()=>{if(!before&&!document.hidden)load();},5000);
})();
</script><?php endif;?></body></html><?php exit;
 }
 if(isset($_GET['actividad_v16'])){header('Content-Type: application/json; charset=utf-8');if(!$j||!$viewReports||$_SERVER['REQUEST_METHOD']!=='GET')throw new DomainException('Actividad no autorizada.');echo json_encode(['movimientos'=>gyd162activity($ctl->activity($j,max(0,(int)($_GET['antes']??0))),$ctl->teams($j))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit;}
 if(isset($_GET['buscar_productos'])){header('Content-Type: application/json; charset=utf-8');if($_SERVER['REQUEST_METHOD']!=='GET'||!$team)throw new DomainException('Búsqueda no autorizada.');echo json_encode(['productos'=>$ctl->search($team,(string)($_GET['codigo']??''))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit;}
 if(isset($_GET['alertas'])){header('Content-Type: application/json; charset=utf-8');if($team){$rows=$ctl->pending($team);echo json_encode(['pendientes'=>count($rows)],JSON_THROW_ON_ERROR);}elseif($viewReports){$a=v155summary($ctl);$n=0;foreach($a as $r)$n+=$r['faltantes']+$r['sobrantes']+$r['identificar']+$r['confirmar']+$r['esperando'];echo json_encode(['pendientes'=>$n,'sucursales'=>$a],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}else{echo json_encode(['pendientes'=>array_sum(array_map(fn($t)=>count($ctl->pending((int)$t['id'])),$ctl->myTeams()))],JSON_THROW_ON_ERROR);}exit;}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['v155_csrf'],$_POST['csrf']))throw new DomainException('Formulario vencido. Actualiza la pantalla.');$j=(int)($_POST['j']??0);$team=(int)($_POST['equipo']??0);$type=(string)($_POST['tipo']??'FARMACIA');if(!in_array($type,['FARMACIA','BODEGA'],true))throw new DomainException('Tipo inválido.');$ref=(int)($_POST['ref']??0);$action=(string)($_POST['accion']??'');$mot=(string)($_POST['motivo']??'');$msg='Operación guardada.';
  switch($action){
   case 'habilitar':$ctl->enable($j,($_POST['confirmar_precarga']??'')==='1'||($_POST['confirmar_tuxtla']??'')==='1',(string)($_POST['huella_precarga']??''),(array)($_POST['decisiones167']??[]));break;
   case 'asignar':$ctl->assign($j,(int)$_POST['usuario'],(string)$_POST['area']);break;
   case 'quitar':$ctl->unassign($j,(int)$_POST['id_equipo']);break;
   case 'reemplazar_lider':$ctl->replaceLeader($j,(int)$_POST['id_equipo'],(int)$_POST['usuario']);break;
   case 'iniciar':if(($_POST['confirmar']??'')!=='1')throw new DomainException('Confirma la distribución completa.');$ctl->start($j);break;
   case 'tomar168':$ctl->take168($team,$ref,(int)($_POST['etapa']??0));$msg='Producto tomado por tu dispositivo.';break;
   case 'liberar168':$ctl->release168($team,$ref,(int)($_POST['etapa']??0));$msg='Producto liberado para otro dispositivo.';break;
   case 'guardar_borrador164':$ctl->saveDraft164($team,$ref,(int)($_POST['etapa']??0),$_POST['fisico']??null,(int)($_POST['version']??-1));$msg='Captura provisional guardada.';break;
   case 'eliminar_borrador164':$ctl->deleteDraft164($team,$ref,(int)($_POST['etapa']??0),(int)($_POST['version']??-1));$msg='Borrador eliminado. Producto pendiente otra vez.';break;
   case 'enviar_borradores164':if(($_POST['confirmar']??'')!=='1')throw new DomainException('Confirma la revisión de todos los productos.');$n=$ctl->sendDrafts164($team,(int)($_POST['etapa']??0));$msg="$n productos enviados definitivamente.";break;
   case 'capturar':$ctl->capture($team,$ref,(int)$_POST['etapa'],$_POST['fisico']??null,(string)($_POST['modo']??''),(int)($_POST['version']??-1));$msg='Cantidad registrada.';break;
   case 'eliminar_captura':$ctl->deleteCapture($team,$ref,(int)($_POST['version']??-1));$msg='Captura eliminada. No se modificó el catálogo.';break;
   case 'corregir_hallazgo_bodega':case 'eliminar_hallazgo_bodega':$ctl->editBodegaFinding($team,(int)($_POST['hallazgo']??0),$_POST['anterior']??null,$_POST['fisico']??null,$action==='eliminar_hallazgo_bodega');$msg='Hallazgo actualizado.';break;
   case 'hallazgo':if(($_POST['codigo_completo']??'')!=='1')throw new DomainException('Confirma que escribiste el código completo del producto.');if(!is_string($_POST['nonce']??null)||!hash_equals((string)($_SESSION['v155_hallazgo_nonce']??''),$_POST['nonce'])||$_POST['nonce']==='')throw new DomainException('Formulario de hallazgo vencido. Busca nuevamente el código.');$ctl->discovery($team,(string)$_POST['codigo'],(string)$_POST['descripcion'],$_POST['fisico']??null);unset($_SESSION['v155_hallazgo_nonce']);$msg='Hallazgo registrado para el administrador.';break;
   case 'abrir_sesion':$team=$ctl->openSession($team,(string)($_POST['area']??''));$msg='Sesión abierta. Captura únicamente la mercancía que te corresponde.';break;
   case 'sellar_c1':if(($_POST['confirmar']??'')!=='1')throw new DomainException('Confirma que terminó todo el apoyo.');$ctl->sealFirstRound($j);$msg='Primer conteo sellado. Ya se pueden solicitar reconteos.';break;
   case 'cerrar':if(($_POST['confirmar']??'')!=='1')throw new DomainException('Confirma el recorrido físico completo.');$ctl->closeTeam($team);$msg='Primer conteo finalizado.';break;
   case 'reverificar':$n=$ctl->takeReview168($team,$ref,(int)($_POST['etapa']??0),$mot,(string)($_POST['observacion_otro']??''));$msg="Producto tomado para Conteo $n. Captura el total de tu área en Mis productos tomados.";break;
   case 'solicitar_seleccion':if(!is_array($_POST['seleccion_v163']??null)||!$_POST['seleccion_v163'])throw new DomainException('Selecciona productos pendientes de notificar.');$n=$ctl->request($j,$type,0,false,$_POST['seleccion_v163']);$msg="$n solicitud(es) enviadas.";break;
   case 'solicitar':$n=$ctl->request($j,$type,$ref,($_POST['todos']??'')==='1');$msg="$n solicitud(es) enviadas a todos los equipos del tipo seleccionado.";break;
   case 'ajustar':$ctl->adjust($j,$type,$ref,(string)$_POST['area'],(string)$_POST['neto'],$mot);break;
   case 'confirmar_final166':
    if(($_POST['confirmar']??'')!=='1')throw new DomainException('Confirma los resultados definitivos.');
    $n=$ctl->confirmFinal166($j,$type,$ref);
    $msg="$n productos confirmados definitivamente.";
    break;
   case 'resolver':$ctl->resolve($j,$type,$ref,$mot);break;
   case 'identificar':$ctl->identify($j,$ref,((int)($_POST['destino']??0))?:null,$_POST['referencia']??'0',$mot);break;
   case 'vincular_bodega':$ctl->linkBodega($j,(int)$_POST['hallazgo'],(int)$_POST['destino'],$mot);break;
   case 'publicar':if(($_POST['confirmar']??'')!=='1')throw new DomainException('Confirma conciliación de movimientos y cierre definitivo.');$ctl->publish($j);$msg='Jornada consolidada y cerrada. Reportes oficiales disponibles.';break;
   default:throw new DomainException('Operación no permitida.');
  }
  $_SESSION['v155_msg']=$msg;$backToHistory=in_array($action,['eliminar_captura','corregir_hallazgo_bodega','eliminar_hallazgo_bodega'],true)||($action==='capturar'&&($_POST['desde_tabla']??'')==='1');header('Location: '.v155url($team?(['equipo'=>$team]+($action==='reverificar'?['reconteo_ref'=>$ref]:[])):($j?['j'=>$j,'tipo'=>$type,'f'=>(string)($_GET['f']??'todos'),'q'=>substr((string)($_GET['q']??''),0,150),'p'=>max(1,(int)($_GET['p']??1))]:[])).($backToHistory?'#misCapturasV154':''),true,303);exit;
 }
 if(isset($_GET['oficial'])){if(!$viewReports||!$j||$_SERVER['REQUEST_METHOD']!=='GET')throw new DomainException('Reporte no autorizado.');$jj=$ctl->journey($j);$mode=$ctl->mode($j);if($jj['cancelado_en']||!$mode||!$mode['publicado_en']||!$jj['cerrado_en'])throw new DomainException('Reporte oficial disponible solo tras consolidar la jornada.');require_once __DIR__.'/../app/controllers/InventariosSucursalesController.php';require_once __DIR__.'/../app/helpers/inventarios_suc_centro.php';$reader=new class(new InventariosSucursalesController($u,$db)){public function __construct(private InventariosSucursalesController $c){}public function jornada(int $id):array{return $this->c->jornada($id);}public function areas(int $id):array{return $this->c->areas($id);}public function concentrado(int $id,string $type):array{return $this->c->concentradoSupervision($id,$type);}};gydCentroServe($reader,$j,false,v155url(['j'=>$j,'oficial'=>1]));exit;}
 if(isset($_GET['csv'])){if(!$viewReports||!$j)throw new DomainException('Reporte no autorizado.');$s=$ctl->report($j,$type);$jj=$ctl->journey($j);if($jj['cancelado_en'])throw new DomainException('Jornada cancelada. Solo consulta histórica.');header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="GYD_equipos_'.$j.'_'.$type.'.csv"');$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");v155csv($out,['Sucursal','Jornada','Tipo','Ref ID','Código','Descripción','Ubicación','Referencia','Equipo','Área','Conteo 1','Conteo 2','Conteo 3','Conteo 4','Etapa vigente',($preHidalgo?'Físico vigente Farmacia':'Total físico general'),'Físico parcial C1','Neto','Diferencia','Estado','Motivo',...($preHidalgo?['WinCaja general','Bodega precargada original','Bodega vigente','Etapa Bodega vigente','Referencia residual Farmacia','General vigente (suma)','Corte Bodega']:[])]);foreach($s['rows'] as $r){foreach($s['teams'] as $t){$vals=[];foreach([1,2,3,4] as $n)$vals[]=isset($r['capturas'][$n][$t['id']])?(int)$r['capturas'][$n][$t['id']]['fisico']:($n===1&&$t['cerrado_en']?0:'');v155csv($out,[$jj['sucursal'],$j,$type,(int)$r['ref_id'],$r['articulo'],$r['descripcion'],$r['ubicacion'],$r['referencia']===null?'':(int)$r['referencia'],$t['nombre'],$t['area'],...$vals,(int)$r['etapa'],$r['fisico'],array_sum(array_column($r['capturas'][1]??[],'fisico')),$r['neto'],$r['dif'],$r['estado'],$r['motivo'],...($preHidalgo?[$r['referencia_general'],$r['bodega_precargada'],$r['bodega_vigente169']??$r['bodega_precargada'],$r['bodega_etapa169']??1,$r['referencia'],$r['fisico']===null?'':(int)$r['fisico']+(int)($r['bodega_vigente169']??$r['bodega_precargada']),$preHidalgo['corte_bodega']]:[])]);}}fclose($out);exit;}
}catch(DomainException $e){$msg='';$err=$e->getMessage();if(isset($_GET['alertas'])||isset($_GET['csv'])||isset($_GET['buscar_productos'])||isset($_GET['actividad_v16'])||isset($_GET['traza_v162'])||isset($_GET['precarga164b'])){http_response_code(403);exit(json_encode(['error'=>$err]));}}catch(Throwable $e){$msg='';error_log('V15.5 equipos: '.$e->getMessage());$err='No fue posible completar la operación. Revisa la migración y el registro PHP.';if(isset($_GET['alertas'])||isset($_GET['csv'])||isset($_GET['buscar_productos'])||isset($_GET['actividad_v16'])||isset($_GET['traza_v162'])||isset($_GET['precarga164b'])){http_response_code(503);exit(json_encode(['error'=>$err]));}}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>G&D | Conteos por equipo</title><style>.tabla163{min-width:1080px}.tabla163 td,.tabla163 th{padding:7px;font-size:.81rem}.tabla163 td:nth-child(2){min-width:190px}.tabla163 td:last-child{min-width:170px}.tabla163 details[open]{min-width:260px}.barra163{height:9px;background:#e0e7ee;border-radius:6px;overflow:hidden;margin:5px 0;min-width:60px}.barra163 i{display:block;height:100%;background:#28669c}.barra163 i.completo{background:#27855d}.metrica163{border:1px solid #d6e0e9;border-radius:9px;padding:10px}.metrica163 strong{font-size:1.4rem;display:block}button:disabled{opacity:.5;cursor:not-allowed}
:root{color-scheme:light;font-family:system-ui,sans-serif;background:#eef3f8;color:#172b3f}*{box-sizing:border-box}body{margin:0}header{padding:16px 22px;background:#143b63;color:white;display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap}header a{color:white}main{max-width:1300px;margin:auto;padding:12px}section,article,details.card{background:white;border:1px solid #d6e0e9;border-radius:12px;padding:16px;margin:10px 0}h1,h2,h3{margin:6px 0 12px}p{margin:8px 0 12px}label{display:block;font-weight:600;margin:8px 0}input,select,textarea,button,.btn{font:inherit;border:1px solid #a7b9cc;border-radius:7px;padding:10px;max-width:100%}input:not([type=checkbox]):not([type=radio]),select,textarea{width:100%;background:white}input[type=checkbox],input[type=radio]{margin-right:7px}button,.btn{background:#19598e;color:white;border:0;cursor:pointer;font-weight:650;display:inline-block;text-decoration:none;margin:3px 0}button.secondary,.btn.secondary{background:#e5edf5;color:#153b63}button.danger{background:#a12835}.warning{background:#fff0d7;color:#714800}.error{background:#fce5e5;color:#922632}.ok{background:#e0f3e7;color:#14633b}.note{color:#4e6276}.tag{display:inline-block;padding:4px 8px;border-radius:5px;background:#e6edf5;font-weight:650;font-size:.85rem}.red{color:#ac2534}.green{color:#137146}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}.flex{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.flex>*{flex:1 1 120px}.scroll{overflow:auto}table{width:100%;border-collapse:collapse;font-size:.9rem}th,td{padding:9px;border-bottom:1px solid #dae3ed;text-align:left;vertical-align:top}th{background:#e8eff6}summary{cursor:pointer;font-weight:650}small{color:#4e6276}header small{color:#e1efff}.num{font-size:1.45rem;font-weight:750}.mobile{max-width:610px}.mobile button{min-height:48px;width:100%}.mobile input[type=number]{font-size:1.35rem}.mobile .btn{margin:6px 0}.mobile article{padding:12px}.nav{display:flex;gap:8px;flex-wrap:wrap}.pill{border-radius:30px;background:#ffde96;color:#583100;padding:5px 10px;font-weight:700}code{word-break:break-all}@media(max-width:650px){main{padding:8px}section{padding:12px}header{padding:12px}.grid{grid-template-columns:1fr 1fr}}

.resultados-v154{display:grid;gap:8px;margin:10px 0}.resultado-v154{display:block;border:1px solid #ccdbe8;border-radius:9px;padding:10px 12px;text-decoration:none;color:#143b63;background:#f8fbff}.resultado-v154:hover,.resultado-v154:focus{background:#e5eff9;outline:2px solid #19598e}.resultado-v154 small,.tabla-capturas td small{display:block;overflow-wrap:anywhere;margin-top:4px}.resultado-v154 span{display:block;color:#19598e;font-size:.85rem;margin-top:5px}.captura-metricas{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:8px 0 14px}.captura-metricas div{background:#edf3f9;padding:10px;border-radius:8px}.captura-metricas small,.captura-metricas strong{display:block}.captura-metricas strong{font-size:1.5rem;color:#143b63}.tabla-capturas{table-layout:fixed;min-width:0}.tabla-capturas th:first-child{width:52%}.tabla-capturas th:nth-child(2){width:17%}.tabla-capturas th:nth-child(3){width:31%}.tabla-capturas td{overflow-wrap:anywhere;padding:8px 5px}.tabla-capturas tr:nth-child(even){background:#f6f9fc}.cantidad-col{text-align:center}.cantidad-col b{font-size:1.15rem}.editar-captura summary{display:block;background:#e5edf5;color:#153b63;padding:9px 5px;text-align:center;border-radius:7px;font-size:.86rem}.editar-captura form{margin-top:6px}.editar-captura label{font-size:.82rem}.mobile .tabla-capturas button{min-height:38px;font-size:.82rem;padding:7px 4px}.mobile .tabla-capturas input[type=number]{font-size:1rem;padding:6px}.mobile .boton-eliminar{background:#fff;color:#a12835;border:1px solid #e6b4bc}.hist-pager{display:flex;align-items:center;justify-content:center;gap:9px;margin-top:12px}.hist-pager .btn{font-size:.85rem}.filtro-capturas .btn{display:block;text-align:center}.diferencia-neutra{background:#fff0d7;color:#714800}.sugerencias-v154-titulo{font-size:.9rem;color:#4e6276;margin-top:10px}#capturarV154,#misCapturasV154{scroll-margin-top:12px}@media(max-width:380px){.tabla-capturas{font-size:.79rem}.tabla-capturas td{padding:6px 3px}.editar-captura summary{font-size:.78rem}}
</style></head><body><header><div><strong>FARMACIAS G&D · INVENTARIO</strong><br><small><?=v155e($u['nombre']??'')?> · <?=v155e($u['rol']??'')?></small></div><div><a href="<?=v155url($team?['equipo'=>$team]:[])?>" id="alertLink">Notificaciones <span class="pill" id="alertCount">—</span></a> &nbsp; <a href="logout.php">Cerrar sesión</a></div></header><main class="<?=!empty($team)||empty($viewReports)?'mobile':''?>">
<?php if($err):?><section class="error" role="alert"><?=v155e($err)?></section><?php endif;if($msg):?><section class="ok" role="status"><?=v155e($msg)?></section><?php endif;if(!isset($ctl))exit('</main></body></html>');try{?>
<?php if($team):$t=$ctl->own($team,false);$pend=$ctl->recountBoard168($team);$pend=gyd1618Hints($db,(int)$t['jornada_id'],gyd164bTuxtla($db,(int)$t['jornada_id'])?'FARMACIA':($t['area']==='BODEGA'?'BODEGA':'FARMACIA'),$pend);$search=trim((string)($_GET['codigo']??''));$matches=$search!==''&&$t['abierto_en']?$ctl->search($team,$search):[];$selected=max(0,(int)($_GET['seleccion']??0));$selectedMatches=$selected?array_values(array_filter($matches,fn($r)=>(int)$r['ref_id']===$selected)):(count($matches)===1?$matches:[]);$focusRef=max(0,(int)($_GET['reconteo_ref']??($selectedMatches[0]['ref_id']??0)));if($focusRef){$focus=[];$rest=[];foreach($pend as $pRow){if((int)$pRow['ref_id']===$focusRef)$focus[]=$pRow;else $rest[]=$pRow;}$pend=array_merge($focus,$rest);}?>
<section><a class="btn secondary" href="<?=v155url(['mis'=>1])?>">Mis conteos</a><h1><?=v155e($t['nombre'])?></h1><p><?=v155e($t['sucursal'].' · '.$t['area'])?></p><span class="tag"><?=!$t['iniciado']?'Esperando inicio':($t['cerrado_en']?'Sesión finalizada':($t['abierto_en']?'Sesión abierta':'Sin iniciar'))?></span></section>
<?php if(!$t['iniciado']):?><section><p>El administrador debe iniciar la jornada antes de capturar.</p><a class="btn" href="<?=v155url(['equipo'=>$team])?>">Actualizar</a></section><?php elseif(!$t['abierto_en']):?><section><h2>Abrir primer conteo</h2><form method="post"><?php v155hidden('abrir_sesion',['equipo'=>$team]);?><label>Área que vas a contar<select name="area" required><?php foreach($ctl->sessionAreas($team) as $a):?><option value="<?=v155e($a)?>" <?=$a===$t['area']?'selected':''?>><?=v155e($a)?></option><?php endforeach;?></select></label><p class="note">Coordina con los demás equipos qué mercancía contar para no duplicar piezas.</p><button>Iniciar nuevo conteo</button></form></section><?php elseif(!$t['cerrado_en']):?>
<section><h2>Buscar producto</h2><p class="note">Escanea el código completo o escribe al menos 4 dígitos o parte del nombre. Selecciona la presentación correcta.</p><form method="get" id="buscadorV154"><input type="hidden" name="equipo" value="<?=$team?>"><label>Código o descripción<input id="codigoV154" name="codigo" value="<?=v155e($search)?>" autocomplete="off" inputmode="text" maxlength="150" required autofocus placeholder="Ej. 7611 o NEUROBION"></label><button>Buscar producto</button></form><div id="sugerenciasV154" aria-live="polite" hidden></div>
<?php if($matches):?><p class="note"><?=count($matches)?> coincidencia(s). Verifica nombre, código y ubicación antes de contar.</p><?php if(count($matches)>1):?><div class="resultados-v154"><?php foreach($matches as $candidate):?><a class="resultado-v154" href="<?=v155e(v155url(['equipo'=>$team,'codigo'=>$search,'seleccion'=>$candidate['ref_id']]))?>#capturarV154"><strong><?=v155e($candidate['descripcion'])?></strong><small><?=v155e($candidate['articulo'].($candidate['barras']!==$candidate['articulo']?' · '.$candidate['barras']:'').($candidate['ubicacion']?' · '.$candidate['ubicacion']:''))?></small><span>Seleccionar producto →</span></a><?php endforeach;?></div><?php endif;endif;?>
<?php if($search!==''&&!$matches):?><p class="warning" style="padding:10px;border-radius:7px">No se encontraron coincidencias. Escribe al menos 4 caracteres, verifica el código completo o busca por nombre.</p><details><summary>Registrar hallazgo si el producto realmente no existe</summary><form method="post"><?php $_SESSION['v155_hallazgo_nonce']=bin2hex(random_bytes(16));v155hidden('hallazgo',['equipo'=>$team,'nonce'=>$_SESSION['v155_hallazgo_nonce']]);?><p>Escribe el código completo del empaque; no registres solo los últimos dígitos.</p><label>Código completo<input name="codigo" value="" required minlength="2" maxlength="150" autocomplete="off"></label><label><input type="checkbox" name="codigo_completo" value="1" required>Confirmo que es el código completo del producto.</label><label>Descripción / presentación<input name="descripcion" required minlength="3" maxlength="255"></label><label>Cantidad física<input type="number" inputmode="numeric" name="fisico" min="1" max="999999999" required></label><button>Guardar hallazgo</button></form></details><?php endif;?>
<?php foreach($selectedMatches as $r):?><article id="capturarV154"><strong><?=v155e($r['descripcion'])?></strong><p><code><?=v155e($r['articulo'])?></code><?= $r['barras']!==$r['articulo']?' · '.v155e($r['barras']):''?> <?= $r['ubicacion']?' · Ubicación: '.v155e($r['ubicacion']):''?></p><form method="post"><?php v155hidden('capturar',['equipo'=>$team,'ref'=>$r['ref_id'],'etapa'=>1,'version'=>$r['version']]);if($r['fisico']!==null):?><p>Tu equipo ya registró <b><?=v155e($r['fisico'])?></b> piezas en este primer conteo.</p><label><input type="radio" name="modo" value="sumar" required>Sumar las piezas adicionales encontradas</label><label><input type="radio" name="modo" value="reemplazar" required>Corregir el total de mi equipo</label><?php else:?><input type="hidden" name="modo" value="nuevo"><?php endif;?><label>Existencia física<input type="number" inputmode="numeric" name="fisico" min="0" max="999999999" required autocomplete="off"></label><button>Guardar y continuar</button></form></article><?php endforeach;?></section>
<section id="misCapturasV154"><h2>Mis productos capturados</h2>
<?php $histPage=max(1,min(100000,(int)($_GET['hp']??1)));$histFilter=substr(trim((string)($_GET['hq']??'')),0,150);$hist=$ctl->myCaptures($team,$histPage,$histFilter);$summary=$ctl->captureSummary($team);$hasNext=count($hist)>30;$hist=array_slice($hist,0,30);?>
<div class="captura-metricas"><div><small>Productos registrados</small><strong><?=v155e($summary['productos'])?></strong></div><div><small>Piezas físicas</small><strong><?=v155e($summary['piezas'])?></strong></div></div>
<form method="get" class="filtro-capturas"><input type="hidden" name="equipo" value="<?=$team?>"><label>Filtrar mis capturas<input name="hq" value="<?=v155e($histFilter)?>" placeholder="Código, últimos dígitos o nombre"></label><button class="secondary">Filtrar</button><a class="btn secondary" href="<?=v155e(v155url(['equipo'=>$team]))?>#misCapturasV154">Ver todos</a></form>
<?php if(!$hist):?><p class="note">No hay capturas en esta página.</p><?php else:?><div class="scroll"><table class="tabla-capturas"><thead><tr><th>Producto / código</th><th class="cantidad-col">Piezas</th><th>Acciones</th></tr></thead><tbody>
<?php foreach($hist as $r):?><tr><td><strong><?=v155e($r['descripcion'])?></strong><small><?=v155e($r['articulo'])?><?= $r['barras']!==$r['articulo']?' · '.v155e($r['barras']):''?></small><?php if($r['ubicacion']):?><small><?=v155e($r['ubicacion'])?></small><?php endif;?><small><?=v155e($r['actualizado'])?></small></td><td class="cantidad-col"><b><?=v155e($r['fisico'])?></b></td><td><details class="editar-captura"><summary>Corregir</summary><form method="post"><?php v155hidden('capturar',['equipo'=>$team,'ref'=>$r['ref_id'],'etapa'=>1,'version'=>$r['version'],'modo'=>'reemplazar','desde_tabla'=>1]);?><label>Nueva cantidad<input type="number" name="fisico" inputmode="numeric" min="0" max="999999999" value="<?=v155e($r['fisico'])?>" required></label><button>Guardar</button></form></details><form method="post" onsubmit="return confirm('¿Eliminar esta captura de tu equipo? No se elimina el producto del sistema.')"><?php v155hidden('eliminar_captura',['equipo'=>$team,'ref'=>$r['ref_id'],'version'=>$r['version']]);?><button class="danger boton-eliminar">Eliminar</button></form></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<div class="hist-pager"><?php if($histPage>1):?><a class="btn secondary" href="<?=v155e(v155url(['equipo'=>$team,'hq'=>$histFilter,'hp'=>$histPage-1]))?>#misCapturasV154">Anterior</a><?php endif;?><span>Página <?=$histPage?></span><?php if($hasNext):?><a class="btn secondary" href="<?=v155e(v155url(['equipo'=>$team,'hq'=>$histFilter,'hp'=>$histPage+1]))?>#misCapturasV154">Siguiente</a><?php endif;?></div>
<?php if($t['area']==='BODEGA'&&($findings=$ctl->myBodegaFindings($team))):?><h3>Hallazgos pendientes de identificación</h3><div class="scroll"><table class="tabla-capturas"><thead><tr><th>Producto / código</th><th>Piezas</th><th>Acciones</th></tr></thead><tbody><?php foreach($findings as $h):?><tr><td><strong><?=v155e($h['descripcion'])?></strong><small><?=v155e($h['codigo'])?></small></td><td><b><?=v155e($h['fisico'])?></b></td><td><details class="editar-captura"><summary>Corregir</summary><form method="post"><?php v155hidden('corregir_hallazgo_bodega',['equipo'=>$team,'hallazgo'=>$h['id'],'anterior'=>$h['fisico']]);?><label>Nueva cantidad<input type="number" name="fisico" min="1" max="999999999" inputmode="numeric" value="<?=v155e($h['fisico'])?>" required></label><button>Guardar</button></form></details><form method="post" onsubmit="return confirm('¿Eliminar este hallazgo pendiente de tu equipo?')"><?php v155hidden('eliminar_hallazgo_bodega',['equipo'=>$team,'hallazgo'=>$h['id'],'anterior'=>$h['fisico']]);?><button class="danger boton-eliminar">Eliminar</button></form></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
</section><section><h2>Finalizar primer conteo</h2><form method="post"><?php v155hidden('cerrar',['equipo'=>$team]);?><label><input type="checkbox" name="confirmar" value="1" required>Terminé de contar la mercancía que me corresponde. No volveré a contar estas mismas piezas en otra sesión.</label><button class="danger">Finalizar primer conteo de mi equipo</button></form></section>
<?php else:?><?php if($ctl->canOpenSupport($team)):?><section><h2>Apoyar en otra área</h2><p>Tu conteo anterior se conserva. Las piezas del nuevo conteo se suman a las del área seleccionada.</p><form method="post"><?php v155hidden('abrir_sesion',['equipo'=>$team]);?><label>Área que vas a contar<select name="area" required><?php foreach($ctl->sessionAreas($team) as $a):?><option value="<?=v155e($a)?>" <?=$a===$t['area']?'selected':''?>><?=v155e($a)?></option><?php endforeach;?></select></label><p class="note">Coordina con los demás equipos qué mercancía contar para no duplicar piezas.</p><button>Iniciar nuevo conteo</button></form></section><?php endif;?><section><h2>Buscar otro producto</h2><p class="note">Busca cualquier producto de la referencia de tu sesión por código completo, al menos 4 dígitos o descripción. Puedes registrar directamente un nuevo conteo si encuentras mercancía mezclada.</p><form method="get" id="buscadorV154"><input type="hidden" name="equipo" value="<?=$team?>"><label>Código o descripción<input id="codigoV154" name="codigo" value="<?=v155e($search)?>" autocomplete="off" maxlength="150" required placeholder="Ej. 7611 o NEUROBION"></label><button>Buscar producto</button></form><div id="sugerenciasV154" aria-live="polite" hidden></div>
<?php if(!$t['primer_conteo_sellado_en']):?><p class="warning">Puedes consultar productos. La captura directa se habilita al sellar el primer conteo general. No requiere autorización individual.</p><?php endif;?>
<?php if($search!==''&&!$matches):?><p class="note">Sin coincidencias en la referencia de esta jornada.</p><?php endif;?>
<?php if(count($matches)>1):?><div class="resultados-v154"><?php foreach($matches as $candidate):?><a class="resultado-v154" href="<?=v155e(v155url(['equipo'=>$team,'codigo'=>$search,'seleccion'=>$candidate['ref_id']]))?>#capturarV154"><strong><?=v155e($candidate['descripcion'])?></strong><small><?=v155e($candidate['articulo'].' · '.$candidate['barras'].' '.$candidate['ubicacion'])?></small><span>Seleccionar producto</span></a><?php endforeach;?></div><?php endif;?>
<?php foreach($selectedMatches as $r):$nextStage=$ctl->nextReviewStage($team,(int)$r['ref_id']);?><article id="capturarV154"><strong><?=v155e($r['descripcion'])?></strong><p><?=v155e($r['articulo'].' · '.$r['barras'].' '.$r['ubicacion'])?></p><?php if($nextStage):?><span class="tag">CONTEO <?=$nextStage?> · VOLUNTARIO</span><form method="post"><?php v155hidden('reverificar',['equipo'=>$team,'ref'=>$r['ref_id'],'etapa'=>$nextStage]);?><fieldset style="border:0;padding:0;margin:12px 0"><legend><b>Observaciones</b></legend><?php foreach(['Mercancía mezclada','Error de captura','Producto localizado posteriormente','Verificación adicional','Otro'] as $obs):?><label><input type="radio" name="motivo" value="<?=v155e($obs)?>" required><?=v155e($obs==='Otro'?'Otra observación':$obs)?></label><?php endforeach;?></fieldset><label>Otra observación (si seleccionaste Otra)<textarea name="observacion_otro" maxlength="1900"></textarea></label><p class="note">Primero toma el producto. Después captura el total de TODA tu área en Mis productos tomados. Las demás áreas reciben la solicitud; las solicitudes anteriores conservan su modalidad por sesión.</p><button>Solicitar y tomar producto · C<?=$nextStage?></button></form><?php else:?><p class="note">No hay una nueva etapa disponible para esta sesión. Si ya respondiste, espera a los demás equipos o consulta a INVENTARIOS.</p><?php endif;?></article><?php endforeach;?></section><?php $drafts164=$ctl->drafts164($team);$allPending164=array_values(array_filter($pend,fn($r)=>!(int)$r['por_area168']||((int)$r['owner_equipo']===$team&&!(int)$r['enviado168'])));$draftKeys164=[];foreach($drafts164 as $d)$draftKeys164[$d['etapa'].':'.$d['ref_id']]=true;
$mine168=array_values(array_filter($allPending164,fn($r)=>!isset($draftKeys164[$r['etapa'].':'.$r['ref_id']])));
$board168=array_values(array_filter($pend,fn($r)=>(int)$r['por_area168']&&(int)$r['owner_equipo']!==$team));
usort($board168,fn($a,$b)=>(int)$a['enviado168']<=>(int)$b['enviado168']?:((int)!empty($a['owner_equipo'])<=>(int)!empty($b['owner_equipo']))?:((int)$a['etapa']<=>(int)$b['etapa'])?:strcasecmp($a['descripcion'],$b['descripcion']));
$q168=substr(trim((string)($_GET['buscar168']??'')),0,150);if($q168!=='')$board168=array_values(array_filter($board168,fn($r)=>stripos($r['articulo'].' '.$r['barras'].' '.$r['descripcion'],$q168)!==false));
$page168=max(1,min(max(1,(int)ceil(count($board168)/25)),(int)($_GET['p168']??1)));?>
<section id="misTomas168"><h2>Mis productos tomados / por capturar <span class="pill"><?=count($mine168)?></span></h2><p class="note">Para las nuevas solicitudes, cuenta todo el producto de tu área, incluidas todas sus plantas. No dupliques mercancía. Los borradores quedan reservados hasta el envío.</p>
<?php foreach($mine168 as $r):?><article><span class="tag">CONTEO <?=v155e($r['etapa'])?></span> <span class="tag"><?=v155e($r['sentido'])?></span><h3><?=v155e($r['descripcion'])?></h3><p><?=v155e($r['articulo'].' · '.$r['barras'].' '.$r['ubicacion'])?></p><p class="ok"><?=(int)$r['por_area168']?'En conteo por: '.v155e($r['owner_nombre']):'Solicitud histórica por sesión'?></p><form method="post"><?php v155hidden('guardar_borrador164',['equipo'=>$team,'ref'=>$r['ref_id'],'etapa'=>$r['etapa'],'version'=>0]);?><?php gyd1618Show($r);?><label>Total físico <?= (int)$r['por_area168']?'de toda tu área':'de tu sesión' ?><input type="number" inputmode="numeric" name="fisico" min="0" max="999999999" required></label><button>Guardar captura</button><button type="button" class="secondary" onclick="this.form.elements.fisico.value='0';this.form.elements.fisico.focus()">No encontré: poner cero</button></form><?php if((int)$r['por_area168']):?><form method="post" onsubmit="return confirm('¿Liberar producto para otro dispositivo?')"><?php v155hidden('liberar168',['equipo'=>$team,'ref'=>$r['ref_id'],'etapa'=>$r['etapa']]);?><button class="secondary">Liberar producto</button></form><?php endif;?></article><?php endforeach;?></section>
<section id="reconteosV161"><h2>Productos disponibles y estado del área</h2><p class="note">El primero que tome un código será el responsable de todo su reconteo en esta área. Los demás dispositivos no pueden capturarlo.</p><form method="get"><input type="hidden" name="equipo" value="<?=$team?>"><label>Buscar código o descripción<input name="buscar168" value="<?=v155e($q168)?>"></label><button>Buscar / actualizar</button></form><p><?=count($board168)?> productos de otros dispositivos o disponibles · Página <?=$page168?></p>
<div id="tablero168"><?php foreach(array_slice($board168,($page168-1)*25,25) as $r):?><article><span class="tag">CONTEO <?=v155e($r['etapa'])?></span> <span class="tag"><?=v155e($r['sentido'])?></span><h3><?=v155e($r['descripcion'])?></h3><p><?=v155e($r['articulo'].' · '.$r['barras'].' '.$r['ubicacion'])?></p><?php if(!$r['owner_equipo']):?><form method="post"><?php v155hidden('tomar168',['equipo'=>$team,'ref'=>$r['ref_id'],'etapa'=>$r['etapa']]);?><button>Tomar producto</button></form><?php else:?><p class="<?=(int)$r['guardado168']||(int)$r['enviado168']?'ok':'warning'?>"><?= (int)$r['enviado168']?'Enviado por: ':((int)$r['guardado168']?'Guardado por: ':'En conteo por: ') ?><?=v155e($r['owner_nombre'])?></p><?php endif;?></article><?php endforeach;?></div>
<?php if($page168>1):?><a class="btn secondary" href="<?=v155url(['equipo'=>$team,'p168'=>$page168-1,'buscar168'=>$q168])?>#reconteosV161">Anterior</a><?php endif;if($page168*25<count($board168)):?><a class="btn secondary" href="<?=v155url(['equipo'=>$team,'p168'=>$page168+1,'buscar168'=>$q168])?>#reconteosV161">Siguiente</a><?php endif;?></section>
<script>(function(){let busy=false,submitting=false;const id='reconteosV161';document.addEventListener('submit',()=>{submitting=true;});function paused(p){return submitting||document.hidden||p.contains(document.activeElement)||Array.from(p.querySelectorAll('input[name=buscar168]')).some(x=>x.value!==x.defaultValue);}async function update(){const p=document.getElementById(id);if(!p||busy||paused(p))return;busy=true;try{const url=new URL(location.href);url.hash='';const r=await fetch(url,{cache:'no-store',credentials:'same-origin'});if(!r.ok)return;const next=new DOMParser().parseFromString(await r.text(),'text/html').getElementById(id);if(next&&!paused(p))p.replaceWith(next);}catch(e){}finally{busy=false;}}setInterval(update,7000);})();</script>
<?php foreach([2,3,4] as $stage164):$ds164=array_values(array_filter($drafts164,fn($d)=>(int)$d['etapa']===$stage164));$np164=count(array_filter($allPending164,fn($d)=>(int)$d['etapa']===$stage164));if(!$np164&&!$ds164)continue;?><section id="borradores164-<?=$stage164?>"><h2>Capturas provisionales · Conteo <?=$stage164?></h2><p><b><?=count($ds164)?> / <?=$np164?></b> productos por enviar · <?=number_format(array_sum(array_column($ds164,'fisico')))?> piezas provisionales.</p><p class="note">Los borradores se conservan al cerrar el navegador. No sustituyen el resultado vigente hasta enviarlos. Elimina un borrador para volver a capturar el código. El producto permanece tomado por ti hasta que lo liberes o lo envíes.</p><div class="scroll"><table><thead><tr><th>Producto / código</th><th>Observación</th><th>Cantidad y acciones</th></tr></thead><tbody><?php foreach($ds164 as $d):?><tr><td><b><?=v155e($d['descripcion'])?></b><br><small><?=v155e($d['barras']?:$d['articulo'])?></small></td><td><?=v155e($d['observacion']?:'—')?></td><td><form method="post"><?php v155hidden('guardar_borrador164',['equipo'=>$team,'ref'=>$d['ref_id'],'etapa'=>$stage164,'version'=>$d['version']]);?><label>Cantidad<input name="fisico" type="number" min="0" max="999999999" required value="<?=v155e($d['fisico'])?>"></label><button class="secondary">Corregir</button></form><form method="post" onsubmit="return confirm('¿Eliminar esta captura provisional?')"><?php v155hidden('eliminar_borrador164',['equipo'=>$team,'ref'=>$d['ref_id'],'etapa'=>$stage164,'version'=>$d['version']]);?><button class="danger">Eliminar</button></form></td></tr><?php endforeach;?></tbody></table></div><?php if($np164>0&&count($ds164)===$np164):?><form method="post" onsubmit="return confirm('¿Enviar definitivamente todas las capturas pendientes de esta etapa?')"><?php v155hidden('enviar_borradores164',['equipo'=>$team,'etapa'=>$stage164]);?><label><input type="checkbox" name="confirmar" value="1" required>Confirmo que revisé todas las cantidades.</label><button>Finalizar y enviar Conteo <?=$stage164?></button></form><?php else:?><p class="warning">Completa todos tus productos tomados antes de enviar.</p><?php endif;?></section><?php endforeach;?><section id="historialCerradoV16"><h2>Capturas de mi sesión finalizada</h2><?php $hp=max(1,min(100000,(int)($_GET['hp']??1)));$hq=substr(trim((string)($_GET['hq']??'')),0,150);$hc=$ctl->myCaptures($team,$hp,$hq);$hs=$ctl->captureSummary($team);?><p><b><?=v155e($hs['productos'])?></b> productos · <b><?=v155e($hs['piezas'])?></b> piezas del Conteo 1. Solo consulta.</p><form method="get"><input type="hidden" name="equipo" value="<?=$team?>"><label>Filtrar capturas<input name="hq" value="<?=v155e($hq)?>"></label><button class="secondary">Filtrar</button></form><div class="scroll"><table><thead><tr><th>Producto / código</th><th>Piezas</th><th>Fecha</th></tr></thead><tbody><?php foreach(array_slice($hc,0,30) as $h):?><tr><td><?=v155e($h['descripcion'])?><br><small><?=v155e($h['barras']?:$h['articulo'])?></small></td><td><?=v155e($h['fisico'])?></td><td><?=v155e($h['actualizado'])?></td></tr><?php endforeach;?></tbody></table></div><?php if(!$hc):?><p>Sin capturas en esta página.</p><?php endif;if($hp>1):?><a class="btn secondary" href="<?=v155e(v155url(['equipo'=>$team,'hp'=>$hp-1,'hq'=>$hq]))?>#historialCerradoV16">Anterior</a><?php endif;if(count($hc)>30):?><a class="btn secondary" href="<?=v155e(v155url(['equipo'=>$team,'hp'=>$hp+1,'hq'=>$hq]))?>#historialCerradoV16">Siguiente</a><?php endif;?></section><?php endif;?>
<?php elseif(!$viewReports||isset($_GET['mis'])):?><section><h1>Mis sesiones de conteo</h1><?php if($viewReports):?><a class="btn secondary" href="<?=v155url()?>">Regresar a supervisión</a><?php endif;?><p>Solo se muestran tus jornadas autorizadas.</p><?php $mine=$ctl->myTeams();foreach($mine as $t):?><article><h3><?=v155e($t['nombre'])?></h3><p><?=v155e($t['sucursal'].' · '.$t['area'].' · '.$t['jornada'])?></p><a class="btn" href="<?=v155url(['equipo'=>$t['id']])?>"><?= $t['cerrado_en']?'Ver conteo / abrir apoyo':($t['abierto_en']?'Continuar conteo':'Seleccionar área e iniciar')?></a></article><?php endforeach;if(!$mine):?><p>No tienes una jornada asignada. Solicita acceso al administrador.</p><?php endif;if(!esConteoEquipo($u)):?><a class="btn secondary" href="<?=v155e(paginaInicialUsuario($u))?>">Regresar a mis funciones habituales</a><?php endif;?></section>
<?php else:?><section><nav class="nav"><a class="btn secondary" href="<?=v155url(['mis'=>1])?>">Mis sesiones</a><?php if($admin):?><a class="btn secondary" href="inventarios_sucursales.php">Importaciones y jornadas</a><a class="btn secondary" href="usuario.php">Crear / editar usuarios</a><?php endif;?><a class="btn secondary" href="dashboard_inventarios.php">Dashboard gerencial</a><a class="btn secondary" href="<?=v155url()?>">Todas las sucursales</a></nav><h1>Centro de equipos, diferencias y reconteos</h1><?php if($supervisor):?><p>Supervisión de las cuatro sucursales · Consulta de resultados, reportes, solicitud de Conteo 2 o 3 y confirmacion de diferencias definitivas. Las demás decisiones corresponden al administrador.</p><?php else:?><p>Selecciona una jornada nueva ya aprobada. Si tiene bodega, congela antes su referencia. No mezcles con capturas anteriores.</p><?php endif;?><form method="get"><label>Jornada<select name="j" required><option value="">Seleccionar</option><?php foreach($ctl->journeys() as $r):?><option value="<?=v155e($r['id'])?>" <?= $j===(int)$r['id']?'selected':''?>><?=v155e($r['sucursal'].' · '.$r['nombre'].' #'.$r['id'].($r['cancelado_en']?' CANCELADA':($r['publicado_en']?' CONSOLIDADA':'')))?></option><?php endforeach;?></select></label><button>Abrir jornada</button></form><?php foreach($ctl->myTeams() as $mine):?><a class="btn secondary" href="<?=v155url(['equipo'=>$mine['id']])?>">Capturar como <?=v155e($mine['nombre'])?></a><?php endforeach;?></section>
<?php if(!$j):$stage1616=gyd1616Stage();$summary1613=v155summary($ctl,true,$db,$stage1616);gyd1616Tabs($stage1616);if($stage1616===1){gyd1613monitor($summary1613);}else{gyd1616Monitor($summary1613,$stage1616);}?><section><h2>Notificaciones por sucursal</h2><div class="grid"><?php foreach($summary1613 as $a):?><article><b><?=v155e($a['sucursal'].' · '.$a['tipo'])?></b><p>Equipos cerrados: <?=v155e($a['cerrados'].' / '.$a['equipos'])?></p><p class="red">Faltantes para reconteo: <?=v155e($a['faltantes'])?></p><p>Sobrantes para reconteo: <?=v155e($a['sobrantes'])?></p><p>Esperando respuestas: <?=v155e($a['esperando'])?><br>Identificación: <?=v155e($a['identificar'])?><br>Confirmar diferencias: <?=v155e($a['confirmar'])?></p><a class="btn" href="<?=v155url(['j'=>$a['j'],'tipo'=>$a['tipo']])?>">Consultar diferencias</a></article><?php endforeach;?></div><a class="btn secondary" href="<?=v155url()?>">Actualizar</a></section>
<?php else:$jj=$ctl->journey($j);$mode=$ctl->mode($j);$closed=!$jj['activa']||$jj['cerrado_en']||$jj['cancelado_en'];?><section><h2><?=v155e($jj['sucursal'].' · '.$jj['nombre'])?></h2><span class="tag"><?= $jj['cancelado_en']?'CANCELADA':($mode&&$mode['publicado_en']?'CONSOLIDADA':($closed?'CERRADA':($mode&&$mode['iniciado']?'EN PROCESO':'PREPARACIÓN')))?></span><?php if($admin&&!$mode&&!$closed):?><p>Habilita el conteo independiente por líder. Solo jornadas sin capturas anteriores.</p><?php if((int)$jj['sucursal_id']===3):$preview=null;$previewError='';try{$preview=$ctl->hidalgoPreview($j);}catch(DomainException $e){$previewError=$e->getMessage();}?><h3>Preparar Bodega de Ciudad Hidalgo</h3><p class="note">Se congelan las existencias del sistema de Bodega de Hidalgo. Solo Mostrador, Piqueo y Almacén de Farmacia realizarán conteo físico.</p><?php if($previewError):?><p class="error"><?=v155e($previewError)?></p><?php else:?><p><b><?=number_format($preview['piezas'])?> piezas de Bodega</b> · <?=number_format($preview['con_bodega'])?> productos con saldo · <?=number_format($preview['referencias'])?> referencias WinCaja.</p><p>Origen: <?=v155e($preview['origen'])?>. WinCaja general: <?=number_format($preview['wincaja'])?> piezas. Farmacia esperada: <?=number_format($preview['wincaja']-$preview['piezas'])?> piezas.</p><?php if($preview['negativos']):?><p class="warning"><?=$preview['negativos']?> referencias donde Bodega supera WinCaja. No se corregirán automáticamente; revisa su diferencia.</p><?php endif;?><form method="post"><?php v155hidden('habilitar',['j'=>$j,'huella_precarga'=>$preview['huella']]);?>
<?php if(!empty($preview['incidencias'])):?>
<section style="border:1px solid #e8b86b;padding:14px;border-radius:8px">
 <h3>Productos de Bodega pendientes de identificar</h3>
 <p>Resuelve cada producto antes de congelar la existencia.</p>

 <?php foreach($preview['incidencias'] as $pid=>$inc):?>
 <div style="border-bottom:1px solid #ddd;padding:12px 0">
  <b><?=v155e($inc['codigo'].' - '.$inc['descripcion'])?></b>
  <p style="font-weight:bold">
   Bodega: <?=number_format((int)$inc['piezas'])?> piezas
  </p>
  <label>
   Codigo exacto de WinCaja para vincular, o escribe CERO
   <input name="decisiones167[<?=v155e($pid)?>]"
          required maxlength="150"
          placeholder="Codigo WinCaja o CERO">
  </label>
  <small>
   Usa CERO solamente si verificaste que el producto no tiene
   existencia registrada en WinCaja.
   Si vinculas otro codigo, confirma que es el mismo producto.
  </small>
 </div>
 <?php endforeach;?>
</section>
<?php endif;?><label><input type="checkbox" required name="confirmar_precarga" value="1">Confirmo que el Excel es la existencia GENERAL de WinCaja de Hidalgo y que no hubo movimientos entre el corte de WinCaja y el corte de Bodega; la operación se mantiene detenida mientras se congela.</label><button>Precargar Bodega y habilitar equipos de Farmacia</button></form><?php endif;elseif((int)$jj['sucursal_id']===4):?><h3>Inventario físico general · Tuxtla</h3><p class="note">Se utilizará el Excel GENERAL de WinCaja como única referencia para Mostrador, Piqueo, Almacén y Bodega. No se precargará Bodega desde ningún sistema.</p><form method="post"><?php v155hidden('habilitar',['j'=>$j]);?><label><input type="checkbox" required name="confirmar_tuxtla" value="1">Confirmo que el Excel incluye la existencia general de Tuxtla, incluida Bodega.</label><button>Habilitar conteo físico de las cuatro áreas</button></form><?php else:?><form method="post"><?php v155hidden('habilitar',['j'=>$j]);?><button>Habilitar conteo por equipos</button></form><?php endif;endif;if($mode&&$mode['publicado_en']&&!$jj['cancelado_en']):?><p><a class="btn" href="<?=v155url(['j'=>$j,'oficial'=>1])?>">Reportes oficiales de la jornada</a></p><?php endif;?></section>
<?php if($tuxtlaGeneral):?><section><h2>Tuxtla · Inventario físico general</h2><p class="ok">Mostrador + Piqueo + Almacén + Bodega. Todos los equipos cuentan y recontean contra la misma referencia general de WinCaja. No hay existencias precargadas.</p></section><?php endif;?>
<?php if($preHidalgo):?><section><h2>Bodega precargada · Ciudad Hidalgo</h2><p class="ok"><b><?=number_format((int)$preHidalgo['piezas'])?> piezas</b> registradas desde sistema para C1. Los nuevos reconteos requieren verificación física de CDH09.</p><p class="note">Corte WinCaja: <?=v155e($preHidalgo['corte_wincaja'])?> · Corte Bodega: <?=v155e($preHidalgo['corte_bodega'])?> · Origen: <?=v155e($preHidalgo['origen'])?> · Usuario #<?=v155e($preHidalgo['usuario_id'])?>.</p><a class="btn secondary" href="<?=v155e(v155url(['j'=>$j,'precarga164b'=>1]))?>">Consultar precarga / validación por código / CSV</a><?php $bound169=gyd169Bound($db,$j);$status169=gyd169q($db,'SELECT etapa,COUNT(*) total,SUM(fisico IS NOT NULL AND enviado_en IS NULL) borradores,SUM(enviado_en IS NOT NULL) enviados FROM gyd_v169_bodega WHERE jornada_id=? GROUP BY etapa ORDER BY etapa',[$j])->fetchAll(PDO::FETCH_ASSOC);?><h3>Reconteo ciego de Bodega</h3><?php if(!$bound169):?><p class="warning">Falta asignar CDH09 a esta jornada mediante la migración V169. No se podrán emitir nuevos reconteos hasta configurarlo.</p><?php else:?><p>Responsable: <?=v155e($bound169['nombre'])?> (CDH09).</p><?php endif;foreach($status169 as $st169):?><p>Conteo <?=v155e($st169['etapa'])?> · <?=v155e($st169['enviados'])?>/<?=v155e($st169['total'])?> enviados · <?=v155e($st169['borradores'])?> borradores.</p><?php endforeach;?><a class="btn secondary" href="<?=v155url(['j'=>$j,'bodega169_admin'=>1])?>">Descargar verificaciones de Bodega CSV</a></section><?php endif;?>
<?php if($mode&&!$preHidalgo&&!$tuxtlaGeneral&&(int)$jj['sucursal_id']>=3):?><p class="note">Jornada existente con modalidad histórica: las referencias no se transforman automáticamente. Las nuevas modalidades se aplican al habilitar una jornada nueva.</p><?php endif;?>
<?php if($mode):$teams=$ctl->teams($j);?><section><h2>Sesiones de conteo (<?=count($teams)?>)</h2><div class="scroll"><table><thead><tr><th>Nombre</th><th>Área</th><th>Estado</th><th>Acción</th></tr></thead><tbody><?php foreach($teams as $t):?><tr><td><?=v155e($t['nombre'])?><br><small>Líder actual: <?=v155e($t['lider_actual']??'Sin cuenta')?></small></td><td><?=v155e($t['area'].' / '.$t['rol_actual'])?></td><td><?= $t['cerrado_en']?'Conteo 1 cerrado':($t['abierto_en']?'En proceso':'Sin iniciar')?><?=!(int)$t['estado']?' · Cuenta inactiva':''?></td><td><?php if($admin&&!$mode['iniciado']&&!$closed):?><form method="post"><?php v155hidden('quitar',['j'=>$j,'id_equipo'=>$t['id']]);?><button class="secondary">Quitar</button></form><?php elseif($admin&&$mode['iniciado']&&!$closed):?><details><summary>Cambiar líder</summary><form method="post"><?php v155hidden('reemplazar_lider',['j'=>$j,'id_equipo'=>$t['id']]);?><label>Nuevo usuario<select name="usuario" required><option value="">Seleccionar</option><?php foreach($ctl->users() as $us):?><option value="<?=v155e($us['id'])?>"><?=v155e($us['nombre'].' · '.$us['rol'])?></option><?php endforeach;?></select></label><button class="secondary">Reasignar sin borrar conteos</button></form></details><?php endif;?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($admin&&!$mode['iniciado']&&!$closed):?><form method="post"><?php v155hidden('asignar',['j'=>$j]);?><div class="grid"><label>Usuario existente<select name="usuario" required><option value="">Seleccionar usuario</option><?php foreach($ctl->users() as $us):?><option value="<?=v155e($us['id'])?>"><?=v155e($us['nombre'].' · '.$us['rol'])?></option><?php endforeach;?></select></label><label>Área<select name="area"><?php foreach((int)$jj['sucursal_id']>=3&&!$preHidalgo?['MOSTRADOR','PIQUEO','ALMACEN','BODEGA']:['MOSTRADOR','PIQUEO','ALMACEN'] as $a):?><option><?=v155e($a)?></option><?php endforeach;?></select></label></div><button>Asignar líder</button></form><p class="note">Asigna un usuario diferente por celular/líder. Ejemplo: ALMACÉN A y ALMACÉN B con rol ALMACEN. Los roles de conteo solo pueden recibir su propia área.</p><form method="post"><?php v155hidden('iniciar',['j'=>$j]);?><label><input type="checkbox" name="confirmar" value="1" required>Confirmo que todos los líderes están asignados y se coordinará el reparto físico sin duplicar mercancía.</label><button>Iniciar conteo de equipos</button></form><?php endif;?></section>
<?php if($mode['iniciado']):?>
<section><h2>Control del primer conteo</h2><?php if($mode['primer_conteo_sellado_en']):?><p class="ok">Primer conteo sellado: <?=v155e($mode['primer_conteo_sellado_en'])?>. No se permiten nuevas sesiones C1.</p><?php elseif(!$closed):?><p class="warning">Los equipos pueden abrir sesiones de apoyo hasta que supervisión selle el primer conteo. Todas las áreas deben estar cubiertas y todas las sesiones finalizadas.</p><form method="post"><?php v155hidden('sellar_c1',['j'=>$j,'tipo'=>$type]);?><label><input type="checkbox" name="confirmar" value="1" required>Confirmo que terminó el conteo de todas las áreas y ningún equipo necesita abrir otro apoyo.</label><button onclick="return confirm('¿Sellar el primer conteo? Ya no se podrán abrir sesiones adicionales.')">Sellar primer conteo y habilitar reconteos</button></form><?php endif;?></section>
<section id="actividadV16"><h2>Trazabilidad de inventarios</h2><p class="note">Consulta independiente de sesiones, códigos, responsables, apoyos, observaciones y movimientos históricos.</p><a class="btn secondary" href="<?=v155url(['j'=>$j,'traza_v162'=>1,'tt'=>$type])?>">Abrir módulo de trazabilidad / exportar</a></section>

<?php endif;?>
<?php if($mode['iniciado']):$s=$ctl->report($j,$type);$writable=$admin&&!$closed&&!$mode['publicado_en'];$canRequest=$viewReports&&!$closed&&!$mode['publicado_en'];$allRows=$s['rows'];$progress=gyd163progress($s);$filters=gyd163filters();if($preHidalgo)$filters['ceros']='WinCaja general en cero';$filter=(string)($_GET['f']??'todos');if(!isset($filters[$filter]))$filter='todos';$search=substr(trim((string)($_GET['q']??'')),0,150);$rows=array_values(array_filter($allRows,fn($r)=>(($preHidalgo&&$filter==='ceros')?($r['referencia_general']!==null&&(int)$r['referencia_general']===0):gyd163match($r,$progress['products'][$r['ref_id']],$filter))&&($search===''||stripos($r['articulo'].' '.$r['barras'].' '.$r['descripcion'].' '.$r['ubicacion'],$search)!==false)));$page=min(max(1,(int)ceil(count($rows)/35)),max(1,(int)($_GET['p']??1)));$areaNames=array_keys($progress['areas']);$other=null;if((int)$jj['sucursal_id']>=3&&!$preHidalgo&&!$tuxtlaGeneral)$other=gyd163progress($ctl->report($j,$type==='FARMACIA'?'BODEGA':'FARMACIA'));?>
<?php $status164=$ctl->draftStatus164($j);if($status164):?><section><h2>Seguimiento de reconteos por sesión</h2><p class="note">Los borradores no son respuestas oficiales. Actualiza la página para consultar cambios.</p><div class="scroll"><table><thead><tr><th>Sesión / área</th><th>Etapa</th><th>Asignados / tomados</th><th>Provisionales</th><th>Enviados</th><th>Sin capturar</th></tr></thead><tbody><?php foreach($status164 as $d):?><tr><td><?=v155e($d['nombre'].' · '.$d['area'].' #'.$d['id'])?></td><td>C<?=v155e($d['etapa'])?></td><td><?=v155e($d['solicitados'])?></td><td><?=v155e($d['borradores'])?></td><td><?=v155e($d['enviados'])?></td><td><?=max(0,(int)$d['solicitados']-(int)$d['borradores']-(int)$d['enviados'])?></td></tr><?php endforeach;?></tbody></table></div></section><?php endif;?>
<section id="panelAvance163" data-live="<?=(!$closed&&!$mode['publicado_en'])?'1':'0'?>"><nav class="nav"><a class="btn <?= $type==='FARMACIA'?'':'secondary'?>" href="<?=v155url(['j'=>$j,'tipo'=>'FARMACIA'])?>"><?=$tuxtlaGeneral?'General (4 áreas)':($preHidalgo?'General Hidalgo':'Farmacia')?></a><?php if((int)$jj['sucursal_id']>=3&&!$preHidalgo&&!$tuxtlaGeneral):?><a class="btn <?= $type==='BODEGA'?'':'secondary'?>" href="<?=v155url(['j'=>$j,'tipo'=>'BODEGA'])?>">Bodega</a><?php endif;if(!$jj['cancelado_en']):?><a class="btn secondary" href="<?=v155url(['j'=>$j,'tipo'=>$type,'csv'=>1])?>">Descargar detalle CSV</a><?php endif;?></nav><h2>Control de productos · <?=$preHidalgo?'GENERAL HIDALGO (Bodega vigente + Farmacia física)':($tuxtlaGeneral?'GENERAL TUXTLA (cuatro áreas físicas)':v155e($type))?></h2>
<?php gyd163metrics($progress,$other,$tuxtlaGeneral?'GENERAL':($preHidalgo?'FARMACIA FÍSICA':$type));?>
<?php if($preHidalgo):?><p class="note">Bodega no interviene en los porcentajes físicos. Diferencia general = Bodega congelada + físico vigente de Farmacia − neto de movimientos de Farmacia − WinCaja general. No sumar Bodega a las cantidades de farmacia otra vez.</p><?php endif;?><p class="note">Avance por referencias verificadas, no por piezas. Cero explícito y cero confirmado por cierre cuentan. Antes de sellar, el avance puede disminuir si se incorpora un apoyo. Las diferencias oficiales se calculan al sellar el primer conteo; los reconteos parciales no sustituyen el resultado vigente.</p>
<?php if(!$s['closed']):?><p class="warning">Primer conteo sin sellar o sesiones pendientes. Las existencias son parciales; aún no se habilitan las notificaciones.</p><?php endif;?>
<form method="get" class="flex"><input type="hidden" name="j" value="<?=$j?>"><input type="hidden" name="tipo" value="<?=v155e($type)?>"><label>Buscar código o descripción<input name="q" value="<?=v155e($search)?>" maxlength="150"></label><label>Filtro<select name="f"><?php foreach($filters as $k=>$label):?><option value="<?=v155e($k)?>" <?=$filter===$k?'selected':''?>><?=v155e($label)?></option><?php endforeach;?></select></label><button>Actualizar / filtrar</button></form>
<div class="flex"><p><?=count($rows)?> productos en filtro · Página <?=$page?> de <?=max(1,(int)ceil(count($rows)/35))?></p><small id="estadoAvance163" role="status">Actualización automática cada 15 segundos (se pausa al interactuar).</small></div>
<?php if($canRequest&&$s['closed']):?><div class="nav"><form method="post" id="lote163" onsubmit="return confirm('¿Notificar los productos seleccionados a todos los equipos correspondientes?')"><?php v155hidden('solicitar_seleccion',['j'=>$j,'tipo'=>$type]);?><button id="enviarLote163" disabled>Notificar seleccionados (0)</button></form><button type="button" class="secondary" id="seleccionar163">Seleccionar pendientes de esta página</button><form method="post"><?php v155hidden('solicitar',['j'=>$j,'tipo'=>$type,'todos'=>1]);?><button onclick="return confirm('¿Notificar todas las diferencias elegibles de este tipo, incluso fuera del filtro?')">Notificar todos los pendientes (<?=$progress['notify']?>)</button></form></div><?php endif;?>
<?php if($canRequest&&$s['closed']):
$pend166=0;
$falt166=0;
$sobr166=0;
$cuad166=0;
$porConfirmar166=0;

$pend1617=[
 2=>['FALTANTE'=>0,'SOBRANTE'=>0,'REVISION'=>0],
 3=>['FALTANTE'=>0,'SOBRANTE'=>0,'REVISION'=>0],4=>['FALTANTE'=>0,'SOBRANTE'=>0,'REVISION'=>0]
];

$otros1617=0;

foreach($allRows as $x166){
 if($x166['referencia']===null||$x166['dif']===null||$x166['pendiente']||
    ($x166['dif']!=0&&(int)$x166['etapa']<gyd1618Max($j)&&!$x166['motivo'])){
  $pend166++;

  $next1617=(int)$x166['etapa']+1;

  if($x166['referencia']!==null&&
     $x166['dif']!==null&&
     $next1617<=gyd1618Max($j)&&isset($pend1617[$next1617])){

   $sentido1617=
    $x166['solicitudes'][$next1617]['sentido']
    ??($x166['dif']<0?'FALTANTE':
      ($x166['dif']>0?'SOBRANTE':'REVISION'));

   if(!isset($pend1617[$next1617][$sentido1617])){
    $sentido1617='REVISION';
   }

   $pend1617[$next1617][$sentido1617]++;

  }else{
   $otros1617++;
  }

  continue;
 }

 if($x166['dif']<0)$falt166++;
 elseif($x166['dif']>0)$sobr166++;
 else $cuad166++;

 if(!$x166['motivo'])$porConfirmar166++;
}
?>
<div style="border:1px solid #cbd5e1;padding:14px;border-radius:9px;margin:14px 0">
 <h3>Confirmacion de resultados definitivos</h3>
 <p>
  <strong style="color:#991b1b">Faltantes: <?=$falt166?></strong>
  &nbsp; | &nbsp;
  <strong style="color:#1d4ed8">Sobrantes: <?=$sobr166?></strong>
  &nbsp; | &nbsp;
  <strong style="color:#166534">Cuadrados: <?=$cuad166?></strong>
  &nbsp; | &nbsp;
  Pendientes: <?=$pend166?>
 </p>

 <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:12px;margin:14px 0">

 <?php foreach(gyd1618Stages($j,2) as $n1617):?>

 <div style="border:1px solid #dbe4ed;border-radius:9px;padding:12px;background:#f8fafc">

  <h4 style="margin:0 0 10px">
   Pendientes de Conteo <?=$n1617?>:
   <?=array_sum($pend1617[$n1617])?>
  </h4>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">

   <div style="background:#fff1f2;padding:10px;border-radius:7px">
    <small style="color:#991b1b">Faltantes pendientes</small>
    <strong style="display:block;font-size:25px;color:#991b1b">
     <?=$pend1617[$n1617]['FALTANTE']?>
    </strong>
   </div>

   <div style="background:#eff6ff;padding:10px;border-radius:7px">
    <small style="color:#1d4ed8">Sobrantes pendientes</small>
    <strong style="display:block;font-size:25px;color:#1d4ed8">
     <?=$pend1617[$n1617]['SOBRANTE']?>
    </strong>
   </div>

  </div>

  <p style="font-size:12px;margin-bottom:0">
   Revisiones voluntarias:
   <b><?=$pend1617[$n1617]['REVISION']?></b>
  </p>

 </div>

 <?php endforeach;?>

 </div>

 <?php if($otros1617):?>
 <p>Otros pendientes de resolver: <b><?=$otros1617?></b></p>
 <?php endif;?>

 <p class="note">
 Los faltantes y sobrantes pendientes corresponden
 al origen del reconteo o a la diferencia vigente
 cuando todavia no se ha solicitado.
 No son diferencias definitivas.
 </p>
 <form method="post" onsubmit="return confirm('Confirmar todos los resultados definitivos de este tipo de inventario? Incluye productos fuera del filtro actual.')">
  <?php v155hidden('confirmar_final166',['j'=>$j,'tipo'=>$type,'confirmar'=>1]);?>
  <button <?=$pend166||!$porConfirmar166?'disabled':''?>>
   Confirmar todos los resultados definitivos (<?=$porConfirmar166?>)
  </button>
 </form>
 <?php if($pend166):?>
  <p class="note">Finaliza los conteos pendientes antes de confirmar todos los productos.</p>
 <?php elseif(!$porConfirmar166):?>
  <p style="color:#166534;font-weight:bold">Todos los resultados estan confirmados.</p>
 <?php endif;?>
</div>
<?php endif;?>

<div class="scroll"><table class="tabla163"><thead><tr><th>Sel.</th><th>Código / descripción</th><?php if($preHidalgo):?><th>WinCaja general</th><th>Bodega vigente / precarga</th><th>Referencia residual Farmacia</th><?php else:?><th>Referencia</th><?php endif;?><?php foreach($areaNames as $an):?><th><?=v155e($an)?></th><?php endforeach;?><th><?=$preHidalgo?'Farmacia física de etapa':'Físico de etapa'?></th><th><?=$preHidalgo?'Farmacia física vigente':'Físico vigente'?></th><?php if($preHidalgo):?><th>General de etapa (suma)</th><th>General vigente (suma)</th><?php endif;?><th>Neto vigente</th><th>Diferencia vigente</th><th>Resultado vigente</th><th>Avance / etapa</th><th>Estado / acciones</th></tr></thead><tbody>
<?php foreach(array_slice($rows,($page-1)*35,35) as $r):$pr=$progress['products'][$r['ref_id']];$bt169=$r['bodega_tareas169'][$pr['stage']]??null;$bv169=(int)($r['bodega_vigente169']??$r['bodega_precargada']??0);$bp169=$bt169?(gyd169Sent($bt169)?(int)$bt169['fisico']:null):$bv169;?><tr><td><?php if($canRequest&&$s['closed']&&$pr['notify']):?><input type="checkbox" form="lote163" name="seleccion_v163[]" value="<?=v155e($r['ref_id'].':'.($r['etapa']+1))?>" aria-label="Seleccionar <?=v155e($r['descripcion'])?>"><?php else:?>—<?php endif;?></td><td><b><?=v155e($r['descripcion'])?></b><br><small><?=v155e($r['barras']?:$r['articulo'])?> · Ref. #<?=v155e($r['ref_id'])?><?= $r['ubicacion']?' · '.v155e($r['ubicacion']):''?></small></td><?php if($preHidalgo):?><td><?=v155e($r['referencia_general']??'Sin identificar')?></td><td><b><?=number_format($bv169)?></b><br><small><?=!empty($r['bodega_corregida1621'])?'Corregido por ADMIN':(($r['bodega_etapa169']??1)>1?'Físico C'.v155e($r['bodega_etapa169']):'Precarga C1 (sistema)')?></small><br><small>Original: <?=number_format((int)$r['bodega_precargada'])?></small><?php if($bt169):?><br><small><?=gyd169Sent($bt169)?'C'.v155e($bt169['etapa']).' enviado: '.number_format((int)$bt169['fisico']):($bt169['fisico']===null?'Pendiente CDH09':'Borrador CDH09')?></small><?php endif;?></td><td class="<?=($r['referencia']??0)<0?'red':''?>"><?=v155e($r['referencia']??'Sin identificar')?></td><?php else:?><td><?=v155e($r['referencia']??'Sin identificar')?></td><?php endif;?><?php foreach($areaNames as $an):$ap=$pr['areas'][$an];?><td><?php if(isset($r['areas_oficial1621'][$an])):?><?=number_format($r['areas_oficial1621'][$an])?><br><small>Total oficial vigente</small><?php else:?><?= $ap['done']?number_format($ap['pieces']):'—'?><br><small><?=$ap['done']?>/<?=$ap['total']?> <?=!empty($pr['exclusive'])?'respuesta de área':'sesiones'?></small><?php endif;?></td><?php endforeach;?><td><b><?=number_format($pr['pieces'])?></b><br><small>C<?=$pr['stage']?> · <?=!empty($r['areas_oficial1621'])?'histórico':'parcial'?></small></td><td><?=v155e($r['fisico']??'—')?><br><small>C<?=v155e($r['etapa'])?></small></td><?php if($preHidalgo):?><td><?=$bp169===null?'—':number_format($bp169+$pr['pieces'])?><br><small>Parcial C<?=$pr['stage']?></small></td><td><?= $r['fisico']===null?'—':number_format($bv169+(int)$r['fisico'])?><br><small>C<?=v155e($r['etapa'])?> · incluye Bodega vigente</small></td><?php endif;?><td><?=v155e($r['neto']??'—')?></td><?php
$dif665 = $r['dif'] ?? null;

if ($dif665 === null) {
    $resultado665 = 'PENDIENTE';
    $fondo665 = '#f1f5f9';
    $color665 = '#475569';
} elseif ($dif665 < 0) {
    $resultado665 = 'FALTANTE';
    $fondo665 = '#fee2e2';
    $color665 = '#991b1b';
} elseif ($dif665 > 0) {
    $resultado665 = 'SOBRANTE';
    $fondo665 = '#dbeafe';
    $color665 = '#1d4ed8';
} else {
    $resultado665 = 'CUADRADO';
    $fondo665 = '#dcfce7';
    $color665 = '#166534';
}
?>
<td style="color:<?=$color665?>;font-weight:700">
    <?=$dif665===null?'—':v155e(($dif665>0?'+':'').$dif665)?>
</td>
<td>
    <span style="display:inline-block;padding:6px 9px;border-radius:6px;font-weight:700;font-size:11px;background:<?=$fondo665?>;color:<?=$color665?>">
        <?=v155e($resultado665)?>
    </span>
    <?php if($dif665!==null):?>
        <br><small>Conteo <?=v155e($r['etapa'])?></small>
    <?php endif;?>
</td><td><?php gyd163bar($pr['done'],$pr['total']);?><small>C<?=$pr['stage']?> · <?=$pr['done']?>/<?=$pr['total']?> <?=!empty($pr['exclusive'])?'áreas':'sesiones'?></small></td><td><?php if($r['motivo']&&!$r['pendiente']&&$r['dif']!==null):?>
<span class="tag" style="background:#dcfce7;color:#166534">
 <?= $r['dif']<0?'FALTANTE DEFINITIVO':($r['dif']>0?'SOBRANTE DEFINITIVO':'CUADRADO CONFIRMADO')?>
</span>
<?php else:?>
<span class="tag"><?=v155e($r['estado'])?></span>
<?php endif;?><br><a class="btn secondary" href="<?=v155url(['j'=>$j,'traza_v162'=>1,'te'=>$pr['stage'],'tt'=>$type,'tr'=>$r['ref_id']])?>">¿Quién contó?</a><?php if($canRequest&&$pr['notify']):?><form method="post"><?php v155hidden('solicitar_seleccion',['j'=>$j,'tipo'=>$type]);?><input type="hidden" name="seleccion_v163[]" value="<?=v155e($r['ref_id'].':'.($r['etapa']+1))?>"><button>Notificar C<?=v155e($r['etapa']+1)?></button></form><?php endif;?><details><summary>Acciones / detalle</summary><div class="scroll"><table><thead><tr><th>Equipo</th><th>C1</th><th>C2</th><th>C3</th><th>C4</th></tr></thead><tbody><?php foreach($s['teams'] as $t):?><tr><td><?=v155e($t['nombre'].' · '.$t['area'])?></td><?php foreach([1,2,3,4] as $n):?><td><?=v155e($r['capturas'][$n][$t['id']]['fisico']??($n===1&&$t['cerrado_en']?'0':'—'))?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div>
<?php if($r['motivo']):?><p><?=v155e($r['motivo'])?></p><?php endif;if($admin&&$type==='FARMACIA'&&$mode['publicado_en']&&$jj['cerrado_en']&&!$jj['cancelado_en']):?><p><a class="btn danger" href="<?=v155e('corregir_almacen_1620.php?'.http_build_query(['j'=>$j,'ref'=>$r['ref_id']]))?>">Corregir dato</a></p><?php endif;if(!empty($r['areas_oficial1621'])):?><p class="note">Resultado corregido por ADMIN. Los conteos por equipo de arriba son históricos.</p><?php endif;if($writable||$canRequest):if($writable&&$r['estado']==='IDENTIFICAR'&&$type==='FARMACIA'):?><form method="post"><?php v155hidden('identificar',['j'=>$j,'tipo'=>$type,'ref'=>$r['ref_id'],'referencia'=>0]);?><label>ID de referencia correcta (dejar vacío solo si comprobaste que no tiene saldo en WinCaja)<input type="number" name="destino" min="1"></label><?php v155text('motivo','Evidencia de identificación');?><button>Identificar hallazgo</button></form><?php elseif($canRequest&&$s['closed']&&$r['estado']==='CUADRADO'&&$r['etapa']<gyd1618Max($j)&&!$r['motivo']):?><form method="post"><?php v155hidden('solicitar',['j'=>$j,'tipo'=>$type,'ref'=>$r['ref_id']]);?><button class="secondary" onclick="return confirm('¿Solicitar una reverificación a todos los equipos correspondientes?')">Reverificar · Conteo <?=v155e($r['etapa']+1)?></button></form><?php elseif($canRequest&&$r['estado']==='CONFIRMAR DIFERENCIA'):?><form method="post"><?php v155hidden('confirmar_final166',['j'=>$j,'tipo'=>$type,'ref'=>$r['ref_id'],'confirmar'=>1]);?><button class="danger">Confirmar <?= $r['dif']<0?'faltante':'sobrante'?> definitivo</button></form><?php endif;if($writable&&$s['closed']&&!$r['pendiente']&&$r['referencia']!==null):?><details><summary>Conciliar movimientos (administrador)</summary><form method="post"><?php v155hidden('ajustar',['j'=>$j,'tipo'=>$type,'ref'=>$r['ref_id']]);?><label>Área<select name="area"><?php foreach($type==='BODEGA'?['BODEGA']:(($tuxtlaGeneral||($preHidalgo&&($r['bodega_etapa169']??1)>1))?EquiposInventarioV155::ROLES:['MOSTRADOR','PIQUEO','ALMACEN']) as $a):?><option><?=v155e($a)?></option><?php endforeach;?></select></label><label>Neto (entradas +, salidas −) acumulado desde corte al conteo vigente<input type="number" name="neto" required step="1"></label><?php v155text('motivo','Folios, fechas y evidencia');?><button>Guardar conciliación</button></form><?php foreach($r['ajustes'][$r['etapa']]??[] as $a):?><p><?=v155e($a['area'].' · Neto '.$a['neto'].' · '.$a['motivo'])?></p><?php endforeach;?></details><?php endif;endif;?>
</details></td></tr><?php endforeach;?></tbody></table></div><?php if(!$rows):?><p>No hay productos para este filtro.</p><?php endif;?>
<nav class="nav"><?php if($page>1):?><a class="btn secondary" href="<?=v155url(['j'=>$j,'tipo'=>$type,'f'=>$filter,'q'=>$search,'p'=>$page-1])?>#panelAvance163">Anterior</a><?php endif;if($page*35<count($rows)):?><a class="btn secondary" href="<?=v155url(['j'=>$j,'tipo'=>$type,'f'=>$filter,'q'=>$search,'p'=>$page+1])?>#panelAvance163">Siguiente</a><?php endif;?></nav></section>
<?php if($type==='BODEGA'):?><section><h2>Hallazgos de bodega</h2><?php foreach($ctl->bodegaFindings($j) as $h):?><article><b><?=v155e($h['codigo'].' · '.$h['descripcion'])?></b><p><?=v155e($h['equipo'].' · '.$h['fisico'].' piezas')?></p><?php if($h['vinculado_ref']):?><p>Vinculado a ID <?=v155e($h['vinculado_ref'])?></p><?php elseif($writable):?><form method="post"><?php v155hidden('vincular_bodega',['j'=>$j,'tipo'=>'BODEGA','hallazgo'=>$h['id']]);?><label>ID de referencia / ubicación comprobada<input type="number" name="destino" required min="1"></label><?php v155text('motivo','Evidencia de identificación');?><button>Vincular hallazgo</button></form><?php endif;?></article><?php endforeach;?><p class="note">Los hallazgos fuera de la referencia congelada de bodega bloquean el cierre hasta identificar la ubicación de referencia. No se inventa una existencia.</p></section><?php endif;?>
<?php if($writable):?><section><h2>Consolidar y cerrar sucursal</h2><p>Se conservan los tres conteos por líder. El cierre calcula la suma por área, verifica todas las respuestas y genera el resumen oficial. No modifica existencias reales.</p><form method="post"><?php v155hidden('publicar',['j'=>$j,'tipo'=>$type]);?><label><input type="checkbox" name="confirmar" value="1" required>Concilié los movimientos de todas las áreas, resolví hallazgos y diferencias y confirmo el cierre definitivo de la sucursal.</label><button class="danger">Consolidar y finalizar jornada</button></form></section><?php endif;?>
<?php endif;endif;endif;endif;?>
<?php }catch(DomainException $e){echo '<section class="error">'.v155e($e->getMessage()).'</section>';}catch(Throwable $e){error_log('V15.5 vista: '.$e->getMessage());echo '<section class="error">No se pudo cargar la información. Revisa el registro PHP.</section>';}?>
</main><script>
(function(){const url=<?=json_encode(v155url(['alertas'=>1]+($team?['equipo'=>$team]:[])),JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP)?>;const el=document.getElementById('alertCount');async function update(){if(document.hidden)return;try{const r=await fetch(url,{cache:'no-store',credentials:'same-origin'});if(!r.ok)return;const d=await r.json();if(Number.isInteger(d.pendientes)){el.textContent=d.pendientes;if(d.pendientes>0)document.getElementById('alertLink').title='Hay solicitudes o diferencias pendientes. Abre la pantalla para revisar.';}}catch(e){}}update();setInterval(update,30000);})();

(function(){
 const input=document.getElementById('codigoV154'),panel=document.getElementById('sugerenciasV154');if(!input||!panel)return;
 const form=document.getElementById('buscadorV154'),team=form.elements.equipo.value;
 let timer,controller,seq=0;
 function renderText(message){panel.replaceChildren();const p=document.createElement('p');p.className='note';p.textContent=message;panel.appendChild(p);panel.hidden=false;}
 function renderRows(rows,code){panel.replaceChildren();const title=document.createElement('p');title.className='sugerencias-v154-titulo';title.textContent=rows.length+' coincidencia(s) · Selecciona el producto';panel.appendChild(title);const list=document.createElement('div');list.className='resultados-v154';
  for(const row of rows){const a=document.createElement('a');a.className='resultado-v154';const url=new URL(location.pathname,location.origin);url.searchParams.set('equipo',team);url.searchParams.set('codigo',code);url.searchParams.set('seleccion',String(row.ref_id));url.hash='capturarV154';a.href=url.href;const strong=document.createElement('strong');strong.textContent=row.descripcion;const small=document.createElement('small');small.textContent=[row.articulo,row.barras!==row.articulo?row.barras:'',row.ubicacion].filter(Boolean).join(' · ');const go=document.createElement('span');go.textContent='Seleccionar producto →';a.append(strong,small,go);list.appendChild(a);}panel.appendChild(list);panel.hidden=false;}
 input.addEventListener('input',()=>{clearTimeout(timer);if(controller)controller.abort();const ticket=++seq,code=input.value.trim();panel.hidden=true;panel.replaceChildren();if(code.length<4){if(code.length)renderText('Escribe al menos 4 caracteres para buscar coincidencias.');return;}timer=setTimeout(async()=>{controller=new AbortController();try{const url=new URL(location.pathname,location.origin);url.searchParams.set('equipo',team);url.searchParams.set('buscar_productos','1');url.searchParams.set('codigo',code);const response=await fetch(url,{cache:'no-store',credentials:'same-origin',signal:controller.signal});if(ticket!==seq)return;if(!response.ok){renderText('No se pudo consultar sugerencias. Escribe más caracteres o usa Buscar producto.');return;}const data=await response.json();if(ticket!==seq||input.value.trim()!==code)return;if(!Array.isArray(data.productos)||!data.productos.length){renderText('Sin coincidencias. Verifica el código o pulsa Buscar producto.');return;}renderRows(data.productos,code);}catch(e){if(e.name!=='AbortError'&&ticket===seq)renderText('Usa Buscar producto para continuar.');}},300);});
})();

(function(){let busy=false,submitting=false;const id='panelAvance163';const panel=()=>document.getElementById(id);if(!panel())return;function boxes(p){return Array.from(p.querySelectorAll('input[type=checkbox][name="seleccion_v163[]"]'));}function update(p){const b=p.querySelector('#enviarLote163');if(!b)return;const n=boxes(p).filter(x=>x.checked).length;b.disabled=n===0;b.textContent='Notificar seleccionados ('+n+')';}document.addEventListener('change',e=>{const p=panel();if(p&&p.contains(e.target))update(p);});document.addEventListener('click',e=>{const p=panel();if(!p||!p.contains(e.target))return;if(e.target.id==='seleccionar163'){const a=boxes(p),all=a.length&&a.every(x=>x.checked);a.forEach(x=>x.checked=!all);update(p);}});document.addEventListener('submit',e=>{if(panel()?.contains(e.target))submitting=true;});function paused(p){return submitting||document.hidden||p.contains(document.activeElement)||p.querySelector('details[open]')||Array.from(p.querySelectorAll('form[method=get] input,form[method=get] select')).some(x=>x.tagName==='SELECT'?Array.from(x.options).some(o=>o.selected!==o.defaultSelected):x.value!==x.defaultValue)||boxes(p).some(x=>x.checked)||String(window.getSelection()||'').length;}async function refresh(){const p=panel();if(!p||p.dataset.live!=='1'||busy||paused(p))return;busy=true;try{const url=new URL(location.href);url.hash='';const response=await fetch(url,{cache:'no-store',credentials:'same-origin'});if(!response.ok)throw Error('consulta');const doc=new DOMParser().parseFromString(await response.text(),'text/html');const next=doc.getElementById(id);if(!next)throw Error('panel');if(paused(p))return;const scroll=p.querySelector('.scroll')?.scrollLeft||0;p.replaceWith(next);const t=next.querySelector('.scroll');if(t)t.scrollLeft=scroll;next.querySelector('#estadoAvance163').textContent='Actualizado: '+new Date().toLocaleTimeString()+' · se pausa al interactuar';}catch(e){const status=p.querySelector('#estadoAvance163');if(status)status.textContent='No se pudo actualizar. Usa Actualizar / filtrar.';}finally{busy=false;}}update(panel());setInterval(refresh,15000);})();
</script></body></html>
