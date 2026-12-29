<section class="suc-panel" id="gydCarpetas"><h2>Jornadas generales · cuatro sucursales</h2>
<style>
#gydCarpetas .gyd-folder{border:1px solid #dce4ec;border-radius:9px;margin:9px 0;background:#fff;padding:10px 12px}#gydCarpetas .gyd-folder>summary{cursor:pointer;list-style:none;display:flex;align-items:center;gap:9px;flex-wrap:wrap;font-weight:700;padding:6px 0;color:#183d60}#gydCarpetas .gyd-folder>summary::-webkit-details-marker{display:none}#gydCarpetas .gyd-folder>summary::before{content:'▸';color:#183d60}#gydCarpetas .gyd-folder[open]>summary::before{content:'▾'}#gydCarpetas .gyd-indent{padding-left:15px;border-left:2px solid #e1e9f0;margin:7px 0 0 9px}#gydCarpetas .gyd-meta{font-size:.85rem;color:#53677c;font-weight:400}#gydCarpetas .gyd-stage{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:9px 4px;border-bottom:1px solid #e5ebf0}#gydCarpetas .gyd-stage:last-child{border-bottom:0}#gydCarpetas .gyd-state{font-size:.78rem;border-radius:5px;background:#e8eff6;padding:4px 7px}#gydCarpetas .gyd-cancelled{color:#96313b;background:#f9e6e8}@media(max-width:600px){#gydCarpetas .gyd-indent{padding-left:7px;margin-left:3px}#gydCarpetas .gyd-folder{padding:7px}}
</style>
<p class="suc-muted">Abre una jornada, selecciona la sucursal, después el área y el líder. Cada etapa conserva sus propias capturas. Las jornadas canceladas se consultan únicamente como historial.</p>
<?php
$cycles=$ctl->ciclos();$active=false;$gydFolderLinked=[];
// Carga de metadatos únicamente; el detalle de productos se consulta al abrir una etapa.
$folderDb=(new Database())->connect();$folderTuxtla=array_column($folderDb->query('SELECT jornada_id FROM gyd_v164b_tuxtla')->fetchAll(PDO::FETCH_ASSOC),null,'jornada_id');$folderPrecarga=array_column($folderDb->query('SELECT jornada_id,piezas,corte_bodega FROM gyd_v164b_hidalgo')->fetchAll(PDO::FETCH_ASSOC),null,'jornada_id');
$folderTeamRows=$folderDb->query('SELECT e.id,e.jornada_id,e.nombre,e.area,e.cerrado_en,e.abierto_en,u.nombre lider_actual FROM gyd_v155_equipos e LEFT JOIN usuarios u ON u.id=e.usuario_id ORDER BY e.area,e.nombre,e.id')->fetchAll(PDO::FETCH_ASSOC);
$folderTeams=[];foreach($folderTeamRows as $ft)$folderTeams[(int)$ft['jornada_id']][$ft['area']][]=$ft;
$folderStats=[];foreach($folderDb->query("SELECT c.equipo_id,c.etapa,COUNT(*) n,COALESCE(SUM(c.fisico),0) piezas FROM gyd_v155_capturas c JOIN gyd_v155_equipos e ON e.id=c.equipo_id LEFT JOIN gyd_v164b_tuxtla tg ON tg.jornada_id=e.jornada_id LEFT JOIN inventarios_suc_farmacia_hallazgos h ON (e.area<>'BODEGA' OR tg.jornada_id IS NOT NULL) AND h.id=c.ref_id AND h.jornada_id=e.jornada_id WHERE h.id IS NULL OR h.estado<>'VINCULADO' GROUP BY c.equipo_id,c.etapa")->fetchAll(PDO::FETCH_ASSOC) as $fs)$folderStats[(int)$fs['equipo_id']][(int)$fs['etapa']]=$fs;
$folderRequests=[];foreach($folderDb->query('SELECT jornada_id,tipo,etapa,COUNT(*) n FROM gyd_v155_solicitudes GROUP BY jornada_id,tipo,etapa')->fetchAll(PDO::FETCH_ASSOC) as $fr)$folderRequests[(int)$fr['jornada_id']][$fr['tipo']][(int)$fr['etapa']]=(int)$fr['n'];
foreach($cycles as $cy):
 $active=$active||(!empty($cy['activa'])&&empty($cy['cancelado_en']));$cid=(int)$cy['id'];$cancelCycle=!empty($cy['cancelado_en']);
 $current=$ctl->cicloSucursales($cid);$old=$admin?$ctl->cicloCanceladas($cid):[];
 foreach(array_merge($current,$old) as $linked)$gydFolderLinked[(int)$linked['id']]=true;
 $currentByBranch=array_column($current,null,'sucursal_id');$oldByBranch=[];foreach($old as $o)$oldByBranch[(int)$o['sucursal_id']][]=$o;
?>
<details class="gyd-folder" <?=$cy['activa']&&!$cancelCycle?'open':''?>>
 <summary>📁 <?=sh($cy['nombre'])?> <span class="gyd-state <?=$cancelCycle?'gyd-cancelled':''?>"><?=$cancelCycle?'CANCELADA':($cy['activa']?'ACTIVA':'FINALIZADA')?></span><span class="gyd-meta"><?=sh($cy['creado_en'])?> · <?=count($current)?> / <?=count($branches)?> sucursales vigentes vinculadas</span></summary>
 <div class="gyd-indent"><p><a class="suc-btn secondary" href="<?=sh(su(['ciclo'=>$cid]))?>"><?=$cancelCycle?'Historial de cancelación':'Control general y reportes'?></a></p>
 <?php if($cancelCycle)sucInfoCancelacion($cy);elseif($admin&&$cy['activa'])sucFormularioCancelacion($csrf,'ciclo',$cid);?>
 <?php foreach($branches as $b):$bid=(int)$b['id'];$now=$currentByBranch[$bid]??null;$history=$oldByBranch[$bid]??[];$areaNames=$bid>=3?['MOSTRADOR','PIQUEO','ALMACEN','BODEGA']:['MOSTRADOR','PIQUEO','ALMACEN'];?>
 <details class="gyd-folder"><summary>📁 <?=sh($b['nombre'])?> <span class="gyd-meta"><?=$now?sh(sucEstadoCancelacion($now)):($history?'Historial cancelado':'Sin referencia aprobada')?></span></summary>
 <div class="gyd-indent">
 <?php if(!$now&&!$history):?><p class="suc-muted">Importa y aprueba la referencia de esta sucursal para comenzar. Las áreas se muestran como estructura prevista.</p><?php foreach($areaNames as $an):?><details class="gyd-folder"><summary>📁 <?=sh($an)?></summary><p class="suc-muted">Sin jornada vinculada.</p></details><?php endforeach;endif;?>
 <?php foreach(array_merge($now?[$now]:[],$history) as $jr):$id=(int)$jr['id'];$cancel=!empty($jr['cancelado_en']);$mode=$ctl->modoEquiposV155($id);$teamAreas=$folderTeams[$id]??[];$actualAreas=$ctl->areas($id);$areaMap=array_column($actualAreas,null,'area');?>
 <div class="gyd-folder"><p><b>#<?=sh($id)?> · <?=sh($jr['nombre'])?></b> <span class="gyd-state <?=$cancel?'gyd-cancelled':''?>"><?=sh(sucEstadoCancelacion($jr))?></span></p>
 <p><a class="suc-btn secondary" href="<?=sh(su(['j'=>$id]))?>"><?=$cancel?'Historial y motivo de cancelación':'Abrir control de sucursal'?></a> <?php if($mode&&!$cancel):?><a class="suc-btn secondary" href="<?=sh('inventarios_equipos_v15.php?'.http_build_query(['j'=>$id]))?>">Equipos y reconteos</a><?php endif;?></p>
 <?php if($cancel)sucInfoCancelacion($jr);?>
 <?php foreach(array_unique(array_merge($areaNames,array_keys($areaMap),array_keys($teamAreas))) as $an):if($an==='BODEGA'&&isset($folderPrecarga[$id])):$bp=$folderPrecarga[$id];?><details class="gyd-folder"><summary>📁 BODEGA <span class="gyd-state">PRECARGADA · SIN CONTEO FÍSICO</span></summary><p><?=sn($bp['piezas'])?> piezas del sistema · <?=sh($bp['corte_bodega'])?></p><?php if(!$cancel):?><a class="suc-btn secondary" href="<?=sh('inventarios_equipos_v15.php?'.http_build_query(['j'=>$id,'precarga164b'=>1]))?>">Consultar productos precargados</a><?php endif;?></details><?php continue;endif;$ts=$teamAreas[$an]??[];$kind=$an==='BODEGA'&&!isset($folderTuxtla[$id])?'BODEGA':'FARMACIA';?>
 <details class="gyd-folder"><summary>📁 <?=sh($an)?> <span class="gyd-meta"><?=count($ts)?> sesiones</span></summary><div class="gyd-indent">
 <?php if(!$ts):?><p class="suc-muted"><?=$mode?'Sin sesiones a esta área.':'Jornada del flujo anterior; no existen conteos separados por líder.'?></p><?php if(!$mode&&!$cancel&&isset($areaMap[$an])):?><a class="suc-btn secondary" href="<?=sh(su(['j'=>$id,'area'=>$an]))?>">Consultar área en flujo anterior</a><?php endif;endif;?>
 <?php foreach($ts as $ft):$tid=(int)$ft['id'];?>
 <details class="gyd-folder"><summary>📁 <?=sh($ft['nombre'])?> <span class="gyd-meta"><?=$ft['cerrado_en']?'Conteo 1 cerrado':($ft['abierto_en']?'Conteo 1 abierto':'Sin iniciar')?></span></summary><div class="gyd-indent">
 <?php if($ft['lider_actual']!==$ft['nombre']):?><p class="gyd-meta">Líder actual: <?=sh($ft['lider_actual']??'No disponible')?></p><?php endif;?>
 <?php foreach([1,2,3] as $stage):$st=$folderStats[$tid][$stage]??['n'=>0,'piezas'=>0];$req=$folderRequests[$id][$kind][$stage]??0;$n=(int)$st['n'];$label=$stage===1?($ft['cerrado_en']?'Finalizado':($ft['abierto_en']?'En proceso':'Sin iniciar')):($req===0?'Sin solicitud':($n>=$req?'Respondido':($req-$n).' pendientes'));?>
 <div class="gyd-stage"><span>📄 <b>Conteo <?=$stage?></b> · <?=sh($label)?><br><small><?=sn($n)?> capturas · <?=sn($st['piezas'])?> piezas</small></span><a class="suc-btn secondary" href="<?=sh('inventarios_equipos_v15.php?'.http_build_query(['j'=>$id,'carpeta_equipo'=>$tid,'etapa'=>$stage,'ciclo_origen'=>$cid]))?>">Ver conteo</a></div>
 <?php endforeach;?></div></details>
 <?php endforeach;?></div></details>
 <?php endforeach;?><p class="gyd-meta">Las etapas son independientes; sus piezas no se suman entre conteos. Los hallazgos de bodega sin vincular se consultan aparte dentro del Conteo 1.</p></div>
 <?php endforeach;?></div></details>
 <?php endforeach;?></div></details>
 <?php endforeach;if(!$cycles):?><p>No hay jornadas generales registradas.</p><?php endif;?>
 <?php if($admin&&!$active):?><form method="post"><?php sf($csrf,'crear_ciclo');?><label>Nombre de jornada general<input name="nombre" required maxlength="150" placeholder="Inventario general G&D 2026"></label><button class="suc-btn">Crear jornada general</button></form><?php endif;?></section>
