<?php
declare(strict_types=1);
require_once __DIR__.'/../app/helpers/auth.php';
requireLogin();
require_once __DIR__.'/../app/controllers/EquiposInventarioV155.php';
require_once __DIR__.'/../app/helpers/inventarios_correccion_v1620.php';
header('Cache-Control: no-store, private');
if((currentUser()['rol']??'')!=='ADMINISTRADOR'){http_response_code(403);exit('Acceso exclusivo de ADMINISTRADOR.');}
function h1620($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$j=filter_var($_GET['j']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$ref=filter_var($_GET['ref']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$j||!$ref){http_response_code(400);exit('Selecciona un producto desde Control de productos.');}
$url='corregir_almacen_1620.php?'.http_build_query(['j'=>$j,'ref'=>$ref]);
$back='inventarios_equipos_v15.php?'.http_build_query(['j'=>$j,'tipo'=>'FARMACIA']);
$_SESSION['csrf1620']??=bin2hex(random_bytes(32));
$msg=(string)($_SESSION['msg1620']??'');unset($_SESSION['msg1620']);$err='';
try{
 $db=(new Database())->connect();$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $u=gyd1620Query($db,'SELECT id,nombre,rol,estado FROM usuarios WHERE id=?',[currentUser()['id']])->fetch(PDO::FETCH_ASSOC);
 if(!$u||!(int)$u['estado']||$u['rol']!=='ADMINISTRADOR'){http_response_code(403);exit('Cuenta no autorizada.');}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  try{
   if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf1620'],$_POST['csrf'])||($_POST['confirmar']??'')!=='1')throw new DomainException('Confirma la corrección y actualiza el formulario.');
   $after=gyd1621Apply($db,$u,$j,$ref,is_array($_POST['cantidades']??null)?$_POST['cantidades']:[],(string)($_POST['motivo']??''),(string)($_POST['token']??''));
   $_SESSION['msg1620']='Corrección aplicada. Diferencia final: '.$after['dif'].'.';
   header('Location: '.$url,true,303);exit;
  }catch(DomainException $e){$err=$e->getMessage();}catch(Throwable $e){error_log('GYD1620 apply: '.$e->getMessage());$err='No se aplicó la corrección. Se revirtió la operación. Consulta el registro del servidor.';}
 }
 $jj=gyd1620Closed($db,$j);$snap=json_decode($jj['resumen_json'],true,512,JSON_THROW_ON_ERROR);[, $r]=gyd1620Find($snap,$ref);
 $values=gyd1621Values($r);$general=array_sum($values);
 $history=[];foreach(gyd1620Query($db,"SELECT datos FROM gyd_v155_eventos WHERE jornada_id=? AND accion IN ('CORREGIR_ALMACEN1620','CORREGIR_DATO1621') ORDER BY id DESC",[$j])->fetchAll(PDO::FETCH_COLUMN) as $raw){$d=json_decode($raw,true);if((int)($d['ref']??0)===$ref)$history[]=$d;}
}catch(DomainException $e){http_response_code(400);exit(h1620($e->getMessage()));}catch(Throwable $e){error_log('GYD1621 page: '.$e->getMessage());http_response_code(503);exit('No se pudo consultar la corrección.');}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Corregir dato · G&amp;D</title><style>
*{box-sizing:border-box}body{margin:0;background:#eef3f8;color:#173553;font:15px system-ui}header{background:#143b63;color:white;padding:18px}main{max-width:900px;margin:auto;padding:16px}section{background:white;padding:18px;border:1px solid #d6e0e9;border-radius:12px;margin:12px 0}a,button{display:inline-block;background:#19598e;color:white;padding:10px 15px;border:0;border-radius:7px;text-decoration:none;cursor:pointer;font:inherit}label{display:block;margin:12px 0}input:not([type=checkbox]),textarea{width:100%;padding:10px;border:1px solid #a7b9cc;border-radius:6px;font:inherit}table{width:100%;border-collapse:collapse}td,th{padding:9px;text-align:left;border-bottom:1px solid #d6e0e9}th{background:#e5edf5}small,.note{color:#4e6276}.ok,.warn,.err{padding:12px;border-radius:7px}.ok{background:#dcfce7;color:#166534}.warn{background:#fff2d5;color:#825b17}.err{background:#fee2e2;color:#991b1b}.changed{background:#fff2d5}button{background:#a52630;font-weight:700}h1,h2{margin-top:0}.scroll{overflow:auto}input[type=number]{min-width:90px}.num{font-weight:bold;font-size:20px}
</style></head><body><header><b>FARMACIAS G&amp;D · CORRECCIÓN ADMINISTRATIVA</b><br><?=h1620($u['nombre'])?></header><main>
<a href="<?=h1620($back.'&q='.rawurlencode($r['barras']?:$r['articulo']))?>">Regresar al producto</a>
<?php if($msg):?><p class="ok"><?=h1620($msg)?></p><?php endif;if($err):?><p class="err"><?=h1620($err)?></p><?php endif;?>
<section><h1>Corregir dato de inventario</h1><p><?=h1620($jj['sucursal'])?> · Jornada #<?=$j?> · FINALIZADA</p><h2><?=h1620($r['descripcion'])?></h2><p>Código: <?=h1620($r['barras']?:$r['articulo'])?> · Ref. #<?=$ref?></p>
<p class="warn">Captura el TOTAL correcto de cada área correspondiente al inventario original. No escribas únicamente la diferencia ni el stock actual. Las cantidades que no cambies permanecen intactas; se conserva el neto de movimientos original.</p>
<form method="post" action="<?=h1620($url)?>" onsubmit="return confirm('¿Aplicar estos cambios únicamente al producto seleccionado?');">
<input type="hidden" name="csrf" value="<?=h1620($_SESSION['csrf1620'])?>"><input type="hidden" name="token" value="<?=h1620(gyd1620Token($r))?>">
<div class="scroll"><table><thead><tr><th>Área</th><th>Captura oficial</th><th>Nuevo total</th></tr></thead><tbody>
<?php foreach($values as $a=>$v):?><tr><td><b><?=h1620($a)?></b><?php if($a==='BODEGA'&&!empty($r['precarga_hidalgo'])):?><br><small>Saldo vigente; original preservado</small><?php endif;?></td><td><?=number_format($v)?></td><td><input aria-label="Nuevo total <?=h1620($a)?>" name="cantidades[<?=h1620($a)?>]" type="number" min="0" max="999999999" step="1" required value="<?=$v?>" data-old="<?=$v?>"></td></tr><?php endforeach;?>
<tr><td>Físico general</td><td><?=$general?></td><td class="num" id="total"><?=$general?></td></tr><tr><td>Referencia WinCaja</td><td colspan="2"><?=number_format((int)($r['referencia_general']??$r['referencia']))?></td></tr><tr><td>Neto (sin cambios)</td><td colspan="2"><?=number_format((int)$r['neto'])?></td></tr><tr><td>Diferencia</td><td><?=h1620($r['dif'])?></td><td class="num" id="dif"><?=h1620($r['dif'])?></td></tr></tbody></table></div>
<p id="preview" class="note">Sin cambios.</p>
<label>Motivo / evidencia<textarea name="motivo" required minlength="8" maxlength="500" placeholder="Ej. El responsable informó que se capturó mal el total de Almacén."></textarea></label>
<label><input type="checkbox" name="confirmar" value="1" required> Confirmo que estas son las cantidades correctas del inventario original de este código.</label><button id="save" disabled>Guardar corrección</button></form></section>
<section><h2>Historial de correcciones de este código</h2><?php if(!$history):?><p>Sin correcciones previas.</p><?php else:?><div class="scroll"><table><tr><th>Fecha / administrador</th><th>Antes → después</th><th>Motivo</th></tr><?php foreach($history as $h):?><tr><td><?=h1620($h['fecha']??'')?> · <?=h1620($h['usuario']??'')?></td><td><?php foreach($h['cambios']??['ALMACEN'=>['antes'=>$h['antes']??'','despues'=>$h['despues']??'']] as $a=>$ch):?><div><?=h1620($a.': '.$ch['antes'].' → '.$ch['despues'])?></div><?php endforeach;?></td><td><?=h1620($h['motivo']??'')?></td></tr><?php endforeach;?></table></div><?php endif;?></section></main>
<script>const inputs=[...document.querySelectorAll('input[data-old]')],oldDiff=<?=json_encode((int)$r['dif'])?>;function update(){let total=0,delta=0,changed=0,ok=true;for(const x of inputs){const n=Number(x.value),old=Number(x.dataset.old);if(x.value===''||!x.validity.valid){ok=false;continue;}total+=n;delta+=n-old;changed+=n!==old?1:0;x.closest('tr').classList.toggle('changed',n!==old);}document.getElementById('total').textContent=ok?total.toLocaleString('es-MX'):'—';document.getElementById('dif').textContent=ok?(oldDiff+delta).toLocaleString('es-MX'):'—';document.getElementById('preview').textContent=ok?changed+' área(s) modificada(s).':'Completa las cantidades.';document.getElementById('save').disabled=!ok||!changed;}inputs.forEach(x=>x.addEventListener('input',update));update();</script></body></html>