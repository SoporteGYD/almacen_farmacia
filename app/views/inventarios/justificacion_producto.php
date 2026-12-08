<?php if(!empty($p['justificacion_estado'])):
$jr=$p['justificacion']??null;$pos=0;$neg=0;foreach($p['filas'] as $fr){$pos+=max(0,(int)$fr['diferencia']);$neg+=min(0,(int)$fr['diferencia']);}
?>
<div style="margin:12px;padding:14px;border:1px solid #d9b878;background:#fff7e6;border-radius:9px;color:#653b09">
<strong>Justificación de distribución</strong><p>El total general coincide. Hay <?= $pos ?> piezas sobrantes y <?= abs($neg) ?> faltantes por ubicación, que se compensan. Esto no demuestra por sí solo la causa; verifica físicamente las ubicaciones.</p>
<?php if($jr):?><p><b>Motivo:</b> <?= e($jr['motivo']) ?><br><b>Explicación:</b> <?= nl2br(e($jr['explicacion'])) ?><br><b>Acción propuesta:</b> <?= e($jr['accion_propuesta']) ?><br><b>Registró:</b> <?= e($jr['usuario_nombre'].' · '.$jr['creado_en']) ?><br><b>Estado:</b> <?= e($p['justificacion_estado']) ?><?php if($jr['revisado_en']):?><br><b>Revisión histórica:</b> <?= e($jr['revisor_nombre'].' · '.$jr['revisado_en']) ?><br><?= nl2br(e($jr['revision_nota']??'')) ?><?php endif;?></p><?php endif;?>
<?php if(!$j['cerrado_en']&&in_array($p['justificacion_estado'],['OBLIGATORIA','DESACTUALIZADA','RECHAZADA'],true)):?>
<form method="post" class="ic-no-print" style="display:grid;gap:10px;max-width:700px">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="producto_id" value="<?= (int)$p['producto_id'] ?>"><input type="hidden" name="huella" value="<?= e($p['huella_justificacion']) ?>"><input type="hidden" name="accion" value="justificar">
<label>Motivo comprobado<select name="motivo" required style="display:block;width:100%"><option value="">Seleccionar</option><?php foreach(InventariosControlController::motivosJustificacion() as $m):?><option><?= e($m) ?></option><?php endforeach;?></select></label>
<label>Explicación de las diferencias<textarea name="explicacion" required minlength="10" maxlength="4000" rows="4" style="display:block;width:100%;box-sizing:border-box" placeholder="Explica dónde estaban las piezas y cómo se comprobó."></textarea></label>
<label>Acción propuesta<select name="propuesta" required style="display:block;width:100%"><option value="">Seleccionar</option><?php foreach(InventariosControlController::accionesJustificacion() as $m):?><option><?= e($m) ?></option><?php endforeach;?></select></label>
<label><input type="checkbox" name="verificado" value="1" required> Verifiqué las ubicaciones y los movimientos correspondientes.</label><button>Guardar justificación</button></form>
<?php endif;?><small>Guardar la explicación no modifica el stock ni aplica ajustes de ubicación.</small></div>
<?php elseif(in_array($p['estado'],['Faltante general','Sobrante general'],true)):?><p style="padding:12px;color:#a52525"><b><?= e(strtoupper($p['estado'])) ?>:</b> <?= abs((int)$p['diferencia']) ?> piezas. Sin opción de justificación. Verificar mediante reconteo y reportar la diferencia real.</p><?php endif;?>
