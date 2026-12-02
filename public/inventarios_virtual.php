<?php
require_once __DIR__.'/../app/helpers/auth.php';
require_once __DIR__.'/../app/helpers/utils.php';
require_once __DIR__.'/../app/controllers/InventariosBitacoraController.php';
requireLogin();
$u=currentUser(); if(!esInventarios() || (int)($u['almacen_id']??0)!==1){http_response_code(403);exit('Acceso exclusivo de Inventarios de Ciudad Hidalgo.');}
$csrf=$_SESSION['iv_csrf']??=bin2hex(random_bytes(32));
$etiquetas=[1=>'1ER CONTEO',2=>'2DO CONTEO',3=>'3ER CONTEO'];
$meses=[1=>'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
function ivNum($v,int $min,int $max): int {return filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]])?:0;}
function ivFolio(array $h): string {return 'INV-'.substr($h['creado_en'],0,4).'-'.str_pad((string)$h['id'],4,'0',STR_PAD_LEFT);}
function ivDiff($f): string {if($f['fisico']===null)return '—';$d=(int)$f['fisico']-(int)$f['existencia'];return ($d>0?'+':'').$d;}
$input=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:$_GET;
$rack=ivNum($input['rack']??null,1,9);$nivel=ivNum($input['nivel']??null,1,3);$zona=ivNum($input['zona']??null,1,22);$conteo=ivNum($input['conteo']??null,1,3)?:1;$stock=$input['stock']??'todos';if(!in_array($stock,['todos','positivo','sin_stock'],true))$stock='todos';
$max=[1=>22,2=>20,3=>20,4=>16,5=>15,6=>22,7=>1,8=>1,9=>1];$min=$nivel===3&&in_array($rack,[4,5],true)?10:1;
$error='';$h=null;$productos=[];$groups=[];$logs=[];$view=$_GET['vista']??'nuevo';$id=ivNum($_GET['id']??null,1,PHP_INT_MAX);
try {
 $db=new InventariosBitacoraController();
 $jornadas=(new InventariosControlController())->jornadas();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new DomainException('Sesión de formulario inválida. Recarga la página.');
  $a=$_POST['accion']??'';
  if($a==='crear'){
   if(!$rack||!$nivel||($rack>=7&&$nivel!==1)||(($input['zona']??'')!==''&&(!$zona||$zona<$min||$zona>$max[$rack])))throw new DomainException('Selecciona una ubicación válida.');
   $id=$db->create($rack,$nivel,$zona,$conteo,$stock,$u,ivNum($_POST['padre']??null,1,PHP_INT_MAX),ivNum($_POST['jornada_id']??null,1,PHP_INT_MAX));header('Location: inventarios_virtual.php?id='.$id);exit;
  }
  $id=ivNum($_POST['id']??null,1,PHP_INT_MAX);$ver=filter_var($_POST['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);$counts=json_decode($_POST['cantidades']??'{}',true,512,JSON_THROW_ON_ERROR);
  if(!$id||$ver===false||!is_array($counts))throw new DomainException('Solicitud inválida.');
  $new=$db->save($id,$ver,$counts,$a,$u);header('Content-Type: application/json');echo json_encode(['ok'=>true]+$new);exit;
 }
 if($id){$h=$db->get($id);$productos=$db->rows($id);$logs=$db->logs($id);} elseif($view==='bitacora'){foreach($db->all() as $row)$groups[substr($row['creado_en'],0,4)][(int)substr($row['creado_en'],5,2)][]=$row;}
} catch(Throwable $ex){$error=$ex instanceof DomainException?$ex->getMessage():'No se pudo completar la operación. Verifica que las tablas estén instaladas.';if(!($ex instanceof DomainException))error_log($ex->getMessage());if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['accion']??'')!=='crear'){http_response_code(409);header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>$error]);exit;}}
$moduleCss='inventarios_virtual';include __DIR__.'/../app/views/layouts/header.php';
?>
<div class="ia-screen iv-screen">
<div class="ia-no-print">
<section class="ia-panel"><small>ÁREA DE INVENTARIOS · CIUDAD HIDALGO</small><h2>Inventario virtual</h2><nav class="iv-nav"><a href="inventarios_virtual.php">Nuevo conteo</a><a href="inventarios_virtual.php?vista=bitacora">Bitácora de inventarios</a></nav><?php if($error):?><p role="alert" class="ia-error"><?= e($error) ?></p><?php endif;?></section>
<?php if(!$id && $view!=='bitacora'):?><section class="ia-panel"><h3>Nuevo conteo</h3>
    <form method="post" class="ia-filters">
      <label>Jornada de inventario<select name="jornada_id" required><option value="">Seleccionar jornada activa</option><?php foreach($jornadas??[] as $j):if($j['cerrado_en'])continue;?><option value="<?= (int)$j['id'] ?>" <?= (int)($_GET['jornada_id']??$_POST['jornada_id']??0)===(int)$j['id']?'selected':'' ?>><?= e($j['nombre']) ?></option><?php endforeach;?></select><a href="inventarios_control.php">Crear o consultar jornadas</a></label>
      <label>Rack<select name="rack" id="iaRack" required><option value="">Seleccionar</option><?php for($i=1;$i<=9;$i++): ?><option value="<?= $i ?>" <?= $rack===$i?'selected':'' ?>>Rack <?= $i ?></option><?php endfor; ?></select></label>
      <label>Nivel<select name="nivel" id="iaNivel" required><option value="">Seleccionar</option><?php for($i=1;$i<=3;$i++): ?><option value="<?= $i ?>" <?= $nivel===$i?'selected':'' ?>>Nivel <?= $i ?></option><?php endfor; ?></select></label>
      <label>Zona (opcional)<select name="zona" id="iaZona"><option value="">Todas</option><?php for($i=1;$i<=22;$i++): ?><option value="<?= $i ?>" <?= $zona===$i?'selected':'' ?>><?= sprintf('%02d',$i) ?></option><?php endfor; ?></select></label>
      <label>Verificación<select name="conteo"><?php foreach($etiquetas as $i=>$texto): ?><option value="<?= $i ?>" <?= $conteo===$i?'selected':'' ?>><?= e($texto) ?></option><?php endforeach; ?></select></label>
      <label>Productos<select name="stock"><option value="todos" <?= $stock==='todos'?'selected':'' ?>>Todos los productos</option><option value="positivo" <?= $stock==='positivo'?'selected':'' ?>>Con existencia positiva</option><option value="sin_stock" <?= $stock==='sin_stock'?'selected':'' ?>>Sin existencia (≤ 0)</option></select></label>
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="accion" value="crear"><label>Primer conteo vinculado (opcional)<input type="number" min="1" name="padre" placeholder="ID del primer conteo"></label><div class="ia-actions"><button name="generar" value="1">Crear conteo y cargar productos</button></div>
    </form>
</section><?php endif; ?>
<?php if(!$id && $view==='bitacora'):?><section class="ia-panel"><h3>Bitácora de inventarios</h3><?php if(!$groups):?><p>No hay conteos guardados.</p><?php endif;?><?php foreach($groups as $year=>$months):?><details class="iv-folder" open><summary>📁 <?= e((string)$year) ?></summary><?php foreach($months as $month=>$items):?><details class="iv-folder"><summary>📁 <?= e($meses[$month]) ?> · <?= count($items) ?> conteos</summary><?php foreach($items as $item):?><article class="iv-record"><strong><?= e(ivFolio($item)) ?> · <?= e($etiquetas[$item['conteo']]) ?></strong><span><?= e($item['creado_en']) ?> · Rack <?= $item['rack'] ?> · Nivel <?= $item['nivel'] ?> · Zona <?= $item['zona']?:'Todas' ?></span><span><?= e($item['estado']) ?> · Jornada <?= $item['jornada_id'] ? '#'.(int)$item['jornada_id'] : 'Anterior (sin jornada)' ?> · <?= $item['capturados'] ?>/<?= $item['total'] ?> · <?= e($item['usuario_nombre']) ?></span><div class="iv-nav"><a href="?id=<?= $item['id'] ?>"><?= $item['estado']==='EN_PROCESO'?'Continuar':'Consultar' ?></a><a href="?id=<?= $item['id'] ?>&vista=imprimir">Imprimir guardado</a></div></article><?php endforeach;?></details><?php endforeach;?></details><?php endforeach;?></section><?php endif;?>
<?php if($h): $editable=$h['estado']==='EN_PROCESO' && $view!=='imprimir';$capturados=count(array_filter($productos,fn($f)=>$f['fisico']!==null));$iguales=count(array_filter($productos,fn($f)=>$f['fisico']!==null && (int)$f['fisico']===(int)$f['existencia']));$sobran=count(array_filter($productos,fn($f)=>$f['fisico']!==null && (int)$f['fisico']>(int)$f['existencia']));$faltan=$capturados-$iguales-$sobran; ?>
<section class="iv-results"><div class="iv-summary"><div><strong><?= e(ivFolio($h)) ?> · <?= e($etiquetas[$h['conteo']]) ?></strong><small><?= e($h['creado_en']) ?> · <?= e($h['estado']) ?> · <?= e($h['usuario_nombre']) ?></small><strong>Rack <?= $h['rack'] ?> · Nivel <?= $h['nivel'] ?> · Zona <?= $h['zona']?:'Todas' ?></strong><?php if($h['padre_id']):?><a style="color:white" href="?id=<?= $h['padre_id'] ?>">Primer conteo #<?= $h['padre_id'] ?></a><?php endif;?></div><div><small>Capturados</small><strong id="ivProgress"><?= $capturados ?> / <?= count($productos) ?></strong></div></div>
<p class="iv-note">Existencias de referencia del último guardado de existencias (o del inicio del conteo). No modifica el stock real. Correctos: <span id="ivEqual"><?= $iguales ?></span> · Sobrantes: <span id="ivPlus"><?= $sobran ?></span> · Faltantes: <span id="ivMinus"><?= $faltan ?></span></p>
<?php if($editable):?><div class="iv-nav"><button type="button" id="ivRefresh">↻ Actualizar existencias</button></div><p class="iv-note" id="ivRefreshStatus" role="status" aria-live="polite">Conserva las cantidades capturadas. Verifica físicamente los productos cuya existencia cambie.</p><?php endif;?>
<div class="iv-nav"><a href="?id=<?= $id ?>&vista=imprimir">Imprimir conteo guardado</a><?php if($view==='imprimir'):?><button type="button" onclick="window.print()">Imprimir A4</button><a href="?id=<?= $id ?>">Regresar al conteo</a><?php endif;?></div>
<?php if($view!=='imprimir'):?><div class="iv-table-wrap"><table class="iv-table"><thead><tr><?php foreach(['Código','Descripción','Rack','Nivel','Zona','Existencia sistema','Existencia física','Diferencia'] as $label):?><th><?= e($label) ?></th><?php endforeach;?></tr></thead><tbody>
<?php foreach($productos as $f):?><tr data-stock="<?= (int)$f['existencia'] ?>"><td class="iv-code" data-label="Código"><?= e($f['codigo']) ?></td><td class="iv-desc" data-label="Descripción"><?= e($f['descripcion']) ?></td><td class="iv-rack" data-label="Rack"><?= $f['rack'] ?></td><td class="iv-level" data-label="Nivel"><?= $f['nivel'] ?></td><td class="iv-zone" data-label="Zona"><?= sprintf('%02d',$f['zona']) ?></td><td class="iv-system" data-label="Existencia sistema"><span class="iv-stock-value"><?= number_format($f['existencia']) ?></span><?php if($editable):?><small class="iv-stock-change" style="font-size:12px;color:#805000;display:block"><?php if(isset($f['existencia_inicial']) && (int)$f['existencia_inicial']!==(int)$f['existencia']):?>Inicial: <?= number_format($f['existencia_inicial']) ?><?php endif;?></small><?php endif;?></td><td class="iv-physical" data-label="Existencia física"><?php if($editable):?><input class="iv-count" data-id="<?= $f['id'] ?>" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="10" autocomplete="off" placeholder="—" value="<?= e((string)($f['fisico']??'')) ?>" aria-label="Conteo de <?= e($f['descripcion']) ?>"><?php else:?><?= $f['fisico']===null?'—':$f['fisico'] ?><?php endif;?></td><td class="iv-difference" data-label="Diferencia"><output class="iv-diff <?= $f['fisico']===null?'':((int)$f['fisico']>(int)$f['existencia']?'iv-positive':((int)$f['fisico']<(int)$f['existencia']?'iv-negative':'iv-equal')) ?>"><?= e(ivDiff($f)) ?></output></td></tr><?php endforeach;?></tbody></table></div>
<?php if($editable):?><div class="iv-save"><span id="ivStatus" role="status" aria-live="polite">Avance guardado</span><div class="iv-nav"><button id="ivSave">Guardar avance</button><button id="ivFinish">Finalizar conteo</button><button id="ivCancel" class="iv-cancel">Cancelar conteo</button></div></div><?php endif;?>
<details class="ia-panel"><summary>Historial de acciones</summary><?php foreach($logs as $l):?><p><?= e($l['creado_en']) ?> · <?= e($l['usuario_nombre']) ?> · <?= e($l['accion']) ?></p><?php endforeach;?></details><?php endif;?></section><?php endif;?></div>
<?php if($h && $view==='imprimir'): $paginas=array_chunk($productos,25);$rack=$h['rack'];$nivel=$h['nivel'];$zona=$h['zona'];$conteo=$h['conteo']; ?>
  <div class="ia-preview">
  <?php foreach($paginas as $pagina=>$filas): ?>
    <section class="ia-sheet">
      <header class="ia-heading"><img src="assets/img/principal2.png" alt="G&D"><div><h2>DISTRIBUCIÓN G&amp;D S.A. DE C.V.</h2><h3>BODEGA - CD. HIDALGO</h3><div>ÁREA: <b>INVENTARIOS</b> &nbsp; VERIFICACIÓN: <b><?= e($etiquetas[$conteo]) ?></b></div><div>FORMATO: <b>RACK: <?= $rack ?> NIVEL: <?= $nivel ?> ZONA: <?= $zona?sprintf('%02d',$zona):'TODAS' ?></b></div><div>FECHA: <b><?= e($h['creado_en']) ?> · <?= e(ivFolio($h)) ?> · <?= e($h['estado']) ?></b></div></div></header>
      <table class="ia-table"><colgroup><col style="width:15%"><col style="width:32%"><col style="width:6%"><col style="width:6%"><col style="width:6%"><col style="width:13%"><col style="width:12%"><col style="width:10%"></colgroup><thead><tr><th>CÓDIGO</th><th>DESCRIPCIÓN</th><th>RACK</th><th>NIVEL</th><th>ZONA</th><th>EXISTENCIA SISTEMA</th><th>EXISTENCIA FÍSICA</th><th>DIF.</th></tr></thead><tbody>
      <?php for($i=0;$i<25;$i++): $f=$filas[$i]??null; ?><tr><td><?= e($f['codigo']??'') ?></td><td><?= e($f['descripcion']??'') ?></td><td><?= $f?$f['rack']:'' ?></td><td><?= $f?$f['nivel']:'' ?></td><td><?= $f?sprintf('%02d',$f['zona']):'' ?></td><td><?= $f?number_format($f['existencia']):'' ?></td><td><?= $f && $f['fisico']!==null?number_format($f['fisico']):'' ?></td><td><?= $f?e(ivDiff($f)):'' ?></td></tr><?php endfor; ?>
      </tbody></table>
      <div class="ia-signatures" aria-label="Firmas de verificación">
        <div class="ia-signature"><div class="ia-signature-line">C. Leonel Martinez Zamorano</div><strong>JEFE DE BODEGA</strong></div>
        <div class="ia-signature"><div class="ia-signature-line">Lic. Daniel Gamboa Guzmán</div><strong>JEFE DE INVENTARIOS</strong></div>
        <div class="ia-signature"><div class="ia-signature-line">C. Karime Monserrat Pérez Farfán</div><strong>AUXILIAR DE BODEGA</strong></div>
        <div class="ia-signature"><div class="ia-signature-line">Ing. Diego Armando Martínez Pérez</div><strong>AUXILIAR DE INVENTARIOS</strong></div>
      </div>
      <footer class="ia-page-number">Hoja <?= $pagina+1 ?> de <?= count($paginas) ?></footer>
    </section>
  <?php endforeach; ?>
  </div>
<?php endif;?>
</div>
<script>
(()=>{
const r=document.getElementById('iaRack'),n=document.getElementById('iaNivel'),z=document.getElementById('iaZona'),max=[0,22,20,20,16,15,22,1,1,1];
function actualizar(){const rack=+r.value;for(const o of n.options)o.disabled=+o.value>1&&rack>=7;if(n.selectedOptions[0]?.disabled)n.value='1';const min=+n.value===3&&(rack===4||rack===5)?10:1;for(const o of z.options)o.disabled=!!o.value&&(+o.value<min||+o.value>(max[rack]||22));if(z.selectedOptions[0]?.disabled)z.value='';}if(r&&n&&z){r.addEventListener('change',actualizar);n.addEventListener('change',actualizar);actualizar();}

const inputs=[...document.querySelectorAll('.iv-count')];if(!inputs.length)return;
const progress=document.getElementById('ivProgress'),status=document.getElementById('ivStatus'),buttons=['ivSave','ivFinish','ivCancel','ivRefresh'].map(id=>document.getElementById(id));let version=<?= (int)($h['version']??0) ?>,dirty=false,busy=false,timer=null,blocked=false,revision=0,closing=false;
const valid=v=>/^\d{1,10}$/.test(v);function update(){let filled=0,eq=0,plus=0,minus=0;for(const i of inputs){const v=i.value.trim(),ok=valid(v),row=i.closest('tr'),out=row.querySelector('.iv-diff');i.setAttribute('aria-invalid',String(v!==''&&!ok));out.className='iv-diff';if(!ok){out.textContent=v===''?'—':'Inválido';continue;}filled++;const d=Number(v)-Number(row.dataset.stock);out.textContent=(d>0?'+':'')+d;out.classList.add(d>0?'iv-positive':d<0?'iv-negative':'iv-equal');if(d>0)plus++;else if(d<0)minus++;else eq++;}progress.textContent=filled+' / '+inputs.length;document.getElementById('ivEqual').textContent=eq;document.getElementById('ivPlus').textContent=plus;document.getElementById('ivMinus').textContent=minus;}
function scheduleSave(){clearTimeout(timer);if(!blocked&&!closing)timer=setTimeout(()=>save(),1200);}
async function save(action='guardar'){
 if(busy||blocked||closing)return;
 if(action!=='cancelar'&&inputs.some(i=>i.value.trim()!==''&&!valid(i.value.trim()))){status.textContent='Corrige las cantidades inválidas.';return;}
 if(action==='finalizar'&&inputs.some(i=>!valid(i.value.trim()))){status.textContent='Captura todos los productos antes de finalizar.';return;}
 clearTimeout(timer);busy=true;closing=action==='finalizar'||action==='cancelar';const sentRevision=revision;let success=false;
 buttons.forEach(b=>b.disabled=true);
 if(closing)inputs.forEach(i=>i.readOnly=true);
 status.textContent=action==='actualizar'?'Actualizando existencias y guardando…':'Guardando…';
 if(action==='actualizar')document.getElementById('ivRefreshStatus').textContent='Consultando existencias de bodega…';
 try{
  const counts={};inputs.forEach(i=>counts[i.dataset.id]=i.value.trim()||null);
  const data=new URLSearchParams({csrf:<?= json_encode($csrf) ?>,accion:action,id:<?= (int)$id ?>,version,cantidades:JSON.stringify(counts)});
  const res=await fetch('inventarios_virtual.php',{method:'POST',body:data,credentials:'same-origin'});
  const result=await res.json();
  if(!res.ok||!result.ok){if(res.status===409)blocked=true;throw Error(result.error||'No se guardó el conteo.');}
  version=result.version;success=true;dirty=revision!==sentRevision;
  if(action==='actualizar'){
   const live=new Map(result.existencias.map(r=>[String(r.id),r]));
   for(const i of inputs){const row=i.closest('tr'),r=live.get(i.dataset.id);if(!r)continue;const old=Number(row.dataset.stock);row.dataset.stock=String(r.existencia);row.querySelector('.iv-stock-value').textContent=Number(r.existencia).toLocaleString('en-US');const label=row.querySelector('.iv-stock-change');label.textContent=old!==Number(r.existencia)?'Cambió: '+old+' → '+r.existencia+' · Verificar':(Number(r.inicial)!==Number(r.existencia)?'Inicial: '+r.inicial:'');}
   update();document.getElementById('ivRefreshStatus').textContent='Última actualización: '+result.actualizado+' · '+result.cambiados+' producto(s) con cambios. Verifica los productos que cambiaron.';
  }
  status.textContent=dirty?'Cambios pendientes':'Guardado correctamente';
  if(closing){dirty=false;location.href='?id=<?= (int)$id ?>';}
 }catch(e){dirty=true;status.textContent=e.message+' · Los cambios siguen en pantalla.';if(action==='actualizar')document.getElementById('ivRefreshStatus').textContent='No se confirmó la actualización. Tus cantidades siguen en pantalla.';}
 finally{
  busy=false;
  if(!(closing&&success)){
   if(closing)inputs.forEach(i=>i.readOnly=false);
   closing=false;buttons.forEach(b=>b.disabled=blocked);
   if(dirty&&!blocked&&(success||revision!==sentRevision))scheduleSave();
  }
 }
}
inputs.forEach((i,j)=>{i.addEventListener('input',()=>{dirty=true;revision++;update();if(blocked){status.textContent='Guardado bloqueado por conflicto o error. Conserva tus cantidades antes de recargar.';return;}status.textContent='Cambios pendientes';scheduleSave();});i.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();inputs[j+1]?.focus();}});});update();buttons[0].onclick=()=>save();buttons[3].onclick=()=>save('actualizar');buttons[1].onclick=()=>{if(confirm('¿Finalizar y bloquear este conteo?'))save('finalizar');};buttons[2].onclick=()=>{if(confirm('¿Cancelar el conteo? Se conservará el último avance guardado.'))save('cancelar');};window.addEventListener('beforeunload',e=>{if(dirty||busy){e.preventDefault();e.returnValue='';}});
})();</script>
<?php include __DIR__.'/../app/views/layouts/footer.php'; ?>
