<?php
// Vista de solo lectura. El controlador ya verificó el rol y la sede.
$meses=[1=>'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$grupos=[];
foreach($historico as $h){$fecha=(string)$h['creado_en'];$anio=substr($fecha,0,4);$mes=(int)substr($fecha,5,2);$grupos[$anio][$mes][]=$h;}
?>
<section class="ic-card">
<h2>Bitácora de Control de Inventarios</h2>
<p class="ic-note">Jornadas guardadas por año y mes de inicio. Los resultados cerrados se consultan desde el resumen histórico, sin recalcular las existencias actuales.</p>
<?php if(!$grupos):?><p>No hay jornadas históricas disponibles.</p><?php endif;?>
<?php foreach($grupos as $anio=>$months):?>
<details class="ic-rack" open><summary><strong>📁 <?= e((string)$anio) ?></strong></summary>
<div style="padding:10px">
<?php foreach($months as $mes=>$rows):?>
<details class="ic-rack"><summary><strong>📁 <?= e($meses[$mes]??'Mes sin fecha') ?> · <?= count($rows) ?> jornada(s)</strong></summary>
<div style="padding:10px;display:grid;gap:10px">
<?php foreach($rows as $h):$hid=(int)$h['id'];$reunida=(int)($h['fusionada_en_id']??0);$cancelada=in_array($h['cancelada']??null,['true','1',1,true],true);$guardado=(int)$h['tiene_resumen']===1;$total=(int)$h['total'];$responsable=$h['cierre_nombre']??'';?>
<article style="background:#edf2f7;border-radius:8px;padding:14px;overflow-wrap:anywhere">
<strong style="color:#174675">INV-GRAL-<?= e(substr((string)$h['creado_en'],0,4)) ?>-<?= sprintf('%04d',$hid) ?></strong>
<h3 style="margin:6px 0"><?= e($h['nombre']) ?></h3>
<p><strong style="color:<?= $cancelada||$reunida?'#805000':'#16834e' ?>"><?= $reunida?'REUNIDA':($cancelada?'CANCELADA':'FINALIZADA') ?></strong></p>
<p>Inicio: <?= e($h['creado_en']) ?> · Cierre: <?= e($h['cerrado_en']) ?></p>
<p>Creado por: <?= e($h['usuario_nombre']??'No registrado') ?></p>
<?php if(!$reunida&&!$cancelada):?><p>Finalizado por: <strong><?= e($responsable&&$responsable!=='null'?$responsable:'No registrado en el cierre histórico') ?></strong><?= !empty($h['cierre_rol'])&&$h['cierre_rol']!=='null'?' · '.e($h['cierre_rol']):'' ?></p><?php endif;?>
<?php if($guardado&&$total>0):?><div class="ic-grid"><div><b>Avance de captura guardado</b><?php icBar((int)$h['capturados'],$total);?></div><div><b>Registros finalizados</b><?php icBar((int)$h['finalizados'],$total);?></div></div><p class="ic-note">Registros por revisar al cierre: <?= (int)$h['revision'] ?></p><?php endif;?>
<div class="ic-actions" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:10px">
<?php if($reunida):?><a class="ic-button" href="?id=<?= $reunida ?>">Consultar jornada de destino #<?= $reunida ?></a><?php elseif($guardado):?><a class="ic-button" href="?id=<?= $hid ?>">Consultar resultados</a><a class="ic-button" target="_blank" rel="noopener" href="?id=<?= $hid ?>&amp;reporte=general">Imprimir reporte general</a><?php else:?><p class="ic-note">No existe un resumen histórico completo disponible. No se reconstruirá con el stock actual.</p><?php endif;?>
</div></article>
<?php endforeach;?></div></details><?php endforeach;?></div></details><?php endforeach;?>
</section>
