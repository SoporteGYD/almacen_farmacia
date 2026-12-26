<?php $stage=(int)$r['conteo_etapa']; ?>
<details><summary><?=sh($ra)?> · <?= $stage<3?'CONTEO '.($stage+1):'CONFIRMAR FALTANTE'?></summary>
<form method="post"><?php sf($csrf,'reconteo_farmacia',0,$jid,$r['ref_id']);?><input type="hidden" name="area" value="<?=sh($ra)?>"><input type="hidden" name="huella" value="<?=sh($r['huella'])?>"><input type="hidden" name="conteo" value="<?=$stage+1?>">
<?php if($stage<3):?><label>Nuevo total físico de esta área (no solo piezas encontradas)<input name="fisico" type="number" min="0" max="999999999" value="<?=sh($rc['fisico']??0)?>"></label><?php endif;?>
<label>Observación / motivo<textarea name="motivo" required minlength="8" maxlength="1000"></textarea></label>
<?php if($stage<3):?><button class="suc-btn" name="decision" value="contar">CONTEO <?=$stage+1?></button><?php endif;?>
<button class="suc-btn secondary" name="decision" value="faltante" <?=$r['dif']===null?'disabled':''?>>MARCAR COMO FALTANTE</button><?php if($r['dif']===null):?><small>Faltante provisional: confirma cuando cierren las tres áreas.</small><?php endif;?></form></details>
