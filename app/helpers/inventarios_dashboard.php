<?php
declare(strict_types=1);
// Read-only aggregation of the authoritative controller results. A row in bodega is a location, not a SKU.
function gydDashSummary(array $rows, bool $closed): array {
 $s=array_fill_keys(['ref','physical','covered','shortage','surplus','provisional_short','provisional_surplus','confirmed_short','confirmed_surplus','total','resolved','pending','unknown','zero','square1','square2','square3','square4','square_other','different','net'],0);
 foreach($rows as $r){$ref=$r['referencia']??null;$f=(int)($r['fisico']??0);$net=(int)($r['neto']??0);$state=$r['estado']??'';$d=$r['dif']??null;
  if($ref!==null&&(int)$ref===0&&$f===0&&$net===0&&in_array($state,['CUADRADO','CERO SIN HALLAZGO','CERO NO OBLIGATORIO'],true)){$s['zero']++;continue;}
  $s['total']++;$s['physical']+=$f;$s['net']+=$net;if($ref!==null){$s['ref']+=(int)$ref;$s['covered']+=min((int)$ref,max(0,$f-$net));}
  if($ref===null||$d===null){$s['unknown']++;$s['pending']++;continue;}
  $d=(int)$d; $resolved=in_array($state,['CUADRADO','FALTANTE ACLARADO','SOBRANTE ACLARADO'],true);$s[$resolved?'resolved':'pending']++;
  if($d===0&&$state==='CUADRADO'){$stage=(int)($r['conteo_etapa']??1);$mot=(string)($r['motivo']??'');$key=$stage===1?(((int)($r['revisiones']??0)>0&&!isset($r['conteo_etapa']))?'square_other':'square1'):($mot==='CUADRADO EN CONTEO 2'?'square2':($mot==='CUADRADO EN CONTEO 3'?'square3':($mot==='CUADRADO EN CONTEO 4'?'square4':'square_other')));if((!empty($r['correccion_admin1621'])||!empty($r['correccion_almacen1620'])))$key='square_other';$s[$key]++;}
  if($d!==0){$s['different']++;$s['shortage']+=max(0,-$d);$s['surplus']+=max(0,$d);if($d<0)$s[$state==='FALTANTE ACLARADO'?'confirmed_short':'provisional_short']+=-$d;else $s[$state==='SOBRANTE ACLARADO'?'confirmed_surplus':'provisional_surplus']+=$d;}
 }
 return $s+['closed'=>$closed];
}
require_once __DIR__.'/inventarios_dashboard_v1617.php';

function gydDashRead(PDO $db,$ctl,int $cycle,?array $sim):array{
 $groups=[];$teams=[];$people=[];$warnings=[];$journeys=$ctl->cicloSucursales($cycle);
 foreach($journeys as $j){$id=(int)$j['id'];$name=$j['sucursal'];$areas=$ctl->areas($id);$assigned=$ctl->equipos($id);$types=['FARMACIA'];$bodegaPlan=null;if(in_array('BODEGA',array_column($areas,'area'),true))$types[]='BODEGA';
  $teamMode=$ctl->modoEquiposV155($id);
  if($teamMode){$ts=$db->prepare("SELECT e.id,e.nombre,e.area,e.usuario_id,e.cerrado_en,COUNT(c.ref_id) n,COALESCE(SUM(c.fisico),0) pieces,MAX(c.actualizado) last_capture FROM gyd_v155_equipos e LEFT JOIN gyd_v155_capturas c ON c.equipo_id=e.id AND c.etapa=1 WHERE e.jornada_id=? GROUP BY e.id,e.nombre,e.area,e.usuario_id,e.cerrado_en ORDER BY e.area,e.nombre");$ts->execute([$id]);$ev=$db->prepare("SELECT usuario_id,datos,fecha FROM gyd_v155_eventos WHERE jornada_id=? AND accion='CAPTURA' ORDER BY id");$ev->execute([$id]);$acts=[];foreach($ev->fetchAll(PDO::FETCH_ASSOC) as $x){$d=json_decode($x['datos'],true);$key=(int)($d['equipo']??0);$a=$acts[$key]??['ops'=>0,'first'=>$x['fecha'],'last'=>$x['fecha']];$a['ops']++;$a['last']=$x['fecha'];$acts[$key]=$a;}
   foreach($ts->fetchAll(PDO::FETCH_ASSOC) as $t){$a=$acts[(int)$t['id']]??[];$teams[]=['j'=>$id,'branch'=>$name,'area'=>$t['area'].' · '.$t['nombre'],'members'=>1,'names'=>[$t['nombre']],'processed'=>(int)$t['n'],'pieces'=>(int)$t['pieces'],'ops'=>(int)($a['ops']??0),'first'=>$a['first']??null,'last'=>$a['last']??$t['last_capture'],'closed'=>!empty($t['cerrado_en']),'plan'=>null,'errors'=>null,'recovered'=>null,'source'=>'ERP'];}
   foreach(gyd1617Activity($db,$id,$name) as $re1617){
    $teams[]=$re1617;
   }
   if(!$teamMode['publicado_en']){$warnings[]=$name.': conteo por equipos V15.5 sin consolidar; las diferencias y los reconteos se consultan en el Centro V15.5. No se muestran cifras oficiales parciales.';continue;}
  }
  $st=$db->prepare('SELECT area,COUNT(*) n,SUM(fisico) pieces,MAX(contado_en) last_capture FROM inventarios_suc_area_capturas WHERE jornada_id=? GROUP BY area');$st->execute([$id]);$caps=array_column($st->fetchAll(PDO::FETCH_ASSOC),null,'area');
  // Audit is the source of operation counts and user identity; the current row only stores the last editor.
  $st=$db->prepare("SELECT usuario_id,usuario_nombre,accion,datos,creado_en FROM inventarios_suc_auditoria WHERE jornada_id=? AND accion IN ('CAPTURA_CIEGA_FARMACIA','CAPTURAR_AREA','REVERIFICAR_AREA','RECONTEO_FARMACIA_V9') ORDER BY id");$st->execute([$id]);$activity=[];$pa=[];$recoveredPieces=0;$recountOps=0;
  while($e=$st->fetch(PDO::FETCH_ASSOC)){$v=json_decode($e['datos'],true);$a=$v['area']??'';if($e['accion']==='RECONTEO_FARMACIA_V9'){ $recountOps++;$recoveredPieces+=max(0,(int)($v['fisico']??0)-(int)($v['antes']['fisico']??0));}if(!in_array($a,['ALMACEN','PIQUEO','MOSTRADOR','BODEGA'],true))continue;$uid=(int)$e['usuario_id'];$key=$a.'|'.$uid;$ts=$e['creado_en'];$activity[$a]??=['ops'=>0,'first'=>$ts,'last'=>$ts,'refs'=>[]];$pa[$key]??=['branch'=>$name,'area'=>$a,'name'=>$e['usuario_nombre'],'uid'=>$uid,'ops'=>0,'first'=>$ts,'last'=>$ts,'refs'=>[]];$activity[$a]['ops']++;$activity[$a]['last']=$ts;$pa[$key]['ops']++;$pa[$key]['last']=$ts;if(isset($v['ref'])){$activity[$a]['refs'][(string)$v['ref']]=1;$pa[$key]['refs'][(string)$v['ref']]=1;}}
  foreach($teamMode?[]:$pa as $p){$p['distinct']=count($p['refs']);unset($p['refs']);$people[]=$p;}
  foreach($types as $type){$rows=$ctl->concentradoSupervision($id,$type);if($type==='BODEGA'&&$rows){$bodegaPlan=count($rows);foreach($rows as &$br){if((int)($br['revisiones']??0)>0)$br['conteo_etapa']=0;}unset($br);}$aa=array_values(array_filter($areas,fn($a)=>($a['area']==='BODEGA')===($type==='BODEGA')));$closed=count($aa)>0&&count(array_filter($aa,fn($a)=>!empty($a['cerrado_en'])))===count($aa);$g=gydDashSummary($rows,$closed);$groups[]=$g+['j'=>$id,'branch'=>$name,'type'=>$type,'areas'=>count($aa),'areas_closed'=>count(array_filter($aa,fn($a)=>!empty($a['cerrado_en']))),'admin_closed'=>!empty($j['cerrado_en']),'has_ref'=>count($rows)>0,'recovered_pieces'=>$type==='FARMACIA'?$recoveredPieces:null,'recount_ops'=>$type==='FARMACIA'?$recountOps:null];if(!$rows)$warnings[]=$name.' · '.$type.': sin referencia disponible';unset($rows);}
  foreach($teamMode?[]:$areas as $a){$key=$a['area'];$c=$caps[$key]??[];$act=$activity[$key]??[];$mem=array_values(array_filter($assigned,fn($u)=>$u['area']===$key));$t=['j'=>$id,'branch'=>$name,'area'=>$key,'members'=>count($mem),'names'=>array_column($mem,'nombre'),'processed'=>(int)($c['n']??0),'pieces'=>(int)($c['pieces']??0),'ops'=>(int)($act['ops']??0),'first'=>$act['first']??null,'last'=>$act['last']??($c['last_capture']??null),'closed'=>!empty($a['cerrado_en']),'plan'=>$key==='BODEGA'?$bodegaPlan:null,'errors'=>null,'recovered'=>null,'source'=>'ERP'];
   if($sim){foreach($sim['teams'] as $ss){if((int)$ss['j']===$id&&$ss['area']===$key){$t['processed']=(int)($ss['processed']??0);$t['plan']=(int)$ss['planned'];$t['ops']=(int)($ss['ok']??0);$t['errors']=(int)($ss['failed']??0);$t['recovered']=(int)($ss['recovered']??0);$t['source']='SIM';$t['incident_details']=array_values(array_map(fn($e)=>is_array($e)?implode(' | ',array_map('strval',array_filter([$e['date']??null,$e['code']??null,$e['operation']??null,$e['message']??null]))):(string)$e,array_merge($ss['incidents']??[],$ss['errors']??[])));break;}}}
   $teams[]=$t;
  }
 }
 return ['generated'=>date(DATE_ATOM),'cycle'=>$cycle,'groups'=>$groups,'teams'=>$teams,'people'=>$people,'warnings'=>$warnings,'sim'=>$sim!==null,'sim_status'=>$sim['control']['status']??null];
}

/** Executive workbook from exactly the dashboard snapshot, with text cells (never formulas). */
function gydDashXlsx(array $d,string $branch='',string $type=''):string{
 require_once __DIR__.'/inventarios_suc_pdf.php';
 $match=static fn($x)=>($branch===''||$x['branch']===$branch)&&($type===''||($x['type']??(($x['area']??'')==='BODEGA'?'BODEGA':'FARMACIA'))===$type);
 $sets=[
 'Resumen'=>[['Sucursal','Tipo','Referencia','Físico','Faltantes evaluados','Sobrantes evaluados','Filas evaluables','Conciliadas','Pendientes','Áreas cerradas','Áreas','Cierre administrativo']],
 'Reconteos'=>[['Sucursal','Tipo','Cuadradas C1','Cuadradas C2','Cuadradas C3','Cuadradas C4','Corrección administrativa / otra etapa','Faltantes confirmados','Faltantes pendientes','Sobrantes aclarados','Sobrantes pendientes','Sin resultado','Piezas agregadas en reconteos','Operaciones de reconteo']],
 'Equipos'=>[['Sucursal','Área','Usuarios asignados','Capturados','Plan conocido','Operaciones','Piezas físicas','Primera actividad','Última actividad','Estado','Errores de simulación','Bloqueos recuperados']],
 'Colaboradores'=>[['Colaborador','Sucursal','Área','Referencias distintas','Operaciones','Primera actividad','Última actividad']]
 ];
 foreach(array_filter($d['groups'],$match) as $x){$sets['Resumen'][]=[$x['branch'],$x['type'],$x['ref'],$x['physical'],$x['shortage'],$x['surplus'],$x['total'],$x['resolved'],$x['pending'],$x['areas_closed'],$x['areas'],$x['admin_closed']?'CERRADO':'PENDIENTE'];$sets['Reconteos'][]=[$x['branch'],$x['type'],$x['square1'],$x['square2'],$x['square3'],$x['square4']??0,$x['square_other'],$x['confirmed_short'],$x['provisional_short'],$x['confirmed_surplus'],$x['provisional_surplus'],$x['unknown'],$x['recovered_pieces'],$x['recount_ops']];}
 foreach(array_filter($d['teams'],$match) as $x)$sets['Equipos'][]=[$x['branch'],$x['area'],$x['members'],$x['processed'],$x['plan'],$x['ops'],$x['pieces'],$x['first'],$x['last'],$x['closed']?'CERRADA':'ABIERTA',$x['errors'],$x['recovered']];
 foreach(array_filter($d['people'],$match) as $x)$sets['Colaboradores'][]=[$x['name'],$x['branch'],$x['area'],$x['distinct'],$x['ops'],$x['first'],$x['last']];

 $xml=static fn($v)=>htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',(string)$v)??'',ENT_QUOTES|ENT_XML1|ENT_SUBSTITUTE,'UTF-8');
 $ns='http://schemas.openxmlformats.org';$decl='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';$main=$ns.'/spreadsheetml/2006/main';$office=$ns.'/officeDocument/2006/relationships';$pack=$ns.'/package/2006/relationships';
 $sheets='';$rels='';$over='';$files=[];$i=0;
 foreach($sets as $name=>$rows){$i++;$sheets.='<sheet name="'.$xml($name).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';$rels.='<Relationship Id="rId'.$i.'" Type="'.$office.'/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';$over.='<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
  $width=count($rows[0]);$sheet=$decl.'<worksheet xmlns="'.$main.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="30" customWidth="1"/><col min="2" max="'.$width.'" width="22" customWidth="1"/></cols><sheetData>';
  $rows=array_merge([['DISTRIBUCIÓN G&D · DASHBOARD GERENCIAL'],[($d['sim']?'SIMULACIÓN - SIN VALIDEZ OPERATIVA':'INVENTARIO REAL').' · Ciclo '.$d['cycle'].' · '.$d['generated']],[]],$rows);
  foreach($rows as $ri=>$row){$n=$ri+1;$sheet.='<row r="'.$n.'">';foreach($row as $ci=>$v){if($v===null)continue;$cell=chr(65+$ci).$n;$style=$n===4?' s="1"':'';if(is_int($v)||is_float($v))$sheet.='<c r="'.$cell.'"'.$style.'><v>'.$v.'</v></c>';else $sheet.='<c r="'.$cell.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'.$xml($v).'</t></is></c>';}$sheet.='</row>';}
  $sheet.='</sheetData><autoFilter ref="A4:'.chr(64+$width).count($rows).'"/></worksheet>';$files['xl/worksheets/sheet'.$i.'.xml']=$sheet;
 }
 $files['[Content_Types].xml']=$decl.'<Types xmlns="'.$ns.'/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$over.'</Types>';
 $files['_rels/.rels']=$decl.'<Relationships xmlns="'.$pack.'"><Relationship Id="rId1" Type="'.$office.'/officeDocument" Target="xl/workbook.xml"/></Relationships>';
 $files['xl/workbook.xml']=$decl.'<workbook xmlns="'.$main.'" xmlns:r="'.$office.'"><sheets>'.$sheets.'</sheets></workbook>';
 $files['xl/_rels/workbook.xml.rels']=$decl.'<Relationships xmlns="'.$pack.'">'.$rels.'<Relationship Id="rIdStyles" Type="'.$office.'/styles" Target="styles.xml"/></Relationships>';
 $files['xl/styles.xml']=$decl.'<styleSheet xmlns="'.$main.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF174675"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
 return gydInvZip($files);
}
