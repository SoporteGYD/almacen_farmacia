<?php
require_once __DIR__.'/../app/helpers/auth.php';
require_once __DIR__.'/../app/helpers/utils.php';
require_once __DIR__.'/../app/controllers/InventariosBitacoraController.php';
requireLogin();
$u=currentUser(); if(!(($u['rol']??'')==='ADMINISTRADOR'||(esInventarios($u)&&(int)($u['almacen_id']??0)===1))){http_response_code(403);exit('Acceso exclusivo de Inventarios de Ciudad Hidalgo.');}
$csrf=$_SESSION['iv_csrf']??=bin2hex(random_bytes(32));
if($_SERVER['REQUEST_METHOD']==='POST')header('Cache-Control: no-store, private');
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
  $id=ivNum($_POST['id']??null,1,PHP_INT_MAX);$token=$_POST['token']??'';
  if(!$id||!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token))throw new DomainException('Sesión de captura inválida.');
  if($a==='encontrado'){ $new=$db->encontrado($id,(string)($_POST['codigo']??''),ivNum($_POST['zona_real']??null,1,22),$token,$u);header('Content-Type: application/json');echo json_encode(['ok'=>true]+$new);exit; }
  if(in_array($a,['estado','reservar','liberar','siguiente','renovar'],true)){
   $new=$a==='estado'?$db->estadoColaborativo($id,$token):($a==='renovar'?$db->renovar($id,$token,$u):$db->reservar($id,$a==='siguiente'?0:ivNum($_POST['detalle']??null,1,PHP_INT_MAX),$token,$u,$a==='liberar'));header('Content-Type: application/json');echo json_encode(['ok'=>true]+$new,JSON_THROW_ON_ERROR);exit;
  }
  $ver=filter_var($_POST['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);$counts=json_decode($_POST['cantidades']??'{}',true,512,JSON_THROW_ON_ERROR);
  if(!$id||$ver===false||!is_array($counts))throw new DomainException('Solicitud inválida.');
  $new=$db->save($id,$ver,$counts,$a,$u,$token);header('Content-Type: application/json');echo json_encode(['ok'=>true]+$new);exit;
 }
 if($id){$h=$db->get($id);$productos=$db->rows($id);if(!esInventarios($u)) $logs=$db->logs($id);} elseif($view==='bitacora'){foreach($db->all() as $row)$groups[substr($row['creado_en'],0,4)][(int)substr($row['creado_en'],5,2)][]=$row;}
} catch(Throwable $ex){$error=$ex instanceof DomainException?$ex->getMessage():'No se pudo completar la operación. Verifica que las tablas estén instaladas.';if(!($ex instanceof DomainException))error_log($ex->getMessage());if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['accion']??'')!=='crear'){http_response_code(409);header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>$error]);exit;}}
$moduleCss='inventarios_virtual';include __DIR__.'/../app/views/layouts/header.php';
?>
<div class="ia-screen iv-screen">
<div class="ia-no-print">
<section class="ia-panel"><small>ÁREA DE INVENTARIOS · CIUDAD HIDALGO</small><h2>Inventario virtual</h2><nav class="iv-nav"><a href="inventarios_virtual.php">Nuevo conteo</a><a href="inventarios_virtual.php?vista=bitacora">Bitácora de inventarios</a></nav><?php if($error):?><p role="alert" class="ia-error"><?= e($error) ?></p><?php endif;?></section>
<?php if(!$id && $view!=='bitacora'):?><section class="ia-panel"><h3>Nuevo conteo</h3>
    <form method="post" class="ia-filters">
      <label>Jornada de inventario<select name="jornada_id" required><option value="">Seleccionar jornada activa</option><?php foreach($jornadas??[] as $j):if($j['cerrado_en'])continue;?><option value="<?= (int)$j['id'] ?>" <?= (int)($_GET['jornada_id']??$_POST['jornada_id']??(count(array_filter($jornadas??[],fn($x)=>!$x['cerrado_en']))===1?$j['id']:0))===(int)$j['id']?'selected':'' ?>><?= e($j['nombre']) ?> · #<?= (int)$j['id'] ?></option><?php endforeach;?></select><a href="inventarios_control.php">Crear o consultar jornadas</a></label>
      <label>Rack<select name="rack" id="iaRack" required><option value="">Seleccionar</option><?php for($i=1;$i<=9;$i++): ?><option value="<?= $i ?>" <?= $rack===$i?'selected':'' ?>>Rack <?= $i ?></option><?php endfor; ?></select></label>
      <label>Nivel<select name="nivel" id="iaNivel" required><option value="">Seleccionar</option><?php for($i=1;$i<=3;$i++): ?><option value="<?= $i ?>" <?= $nivel===$i?'selected':'' ?>>Nivel <?= $i ?></option><?php endfor; ?></select></label>
      <label>Zona (opcional)<select name="zona" id="iaZona"><option value="">Todas</option><?php for($i=1;$i<=22;$i++): ?><option value="<?= $i ?>" <?= $zona===$i?'selected':'' ?>><?= sprintf('%02d',$i) ?></option><?php endfor; ?></select></label>
      <label>Verificación<select name="conteo"><?php foreach($etiquetas as $i=>$texto): ?><option value="<?= $i ?>" <?= $conteo===$i?'selected':'' ?>><?= e($texto) ?></option><?php endforeach; ?></select></label>
      <label>Productos<select name="stock"><option value="todos" <?= $stock==='todos'?'selected':'' ?>>Todos los productos</option><option value="positivo" <?= $stock==='positivo'?'selected':'' ?>>Con existencia positiva</option><option value="sin_stock" <?= $stock==='sin_stock'?'selected':'' ?>>Sin existencia (≤ 0)</option></select></label>
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="accion" value="crear"><label>Primer conteo vinculado (opcional)<input type="number" min="1" name="padre" placeholder="ID del primer conteo"></label><div class="ia-actions"><button name="generar" value="1">Abrir o continuar conteo compartido</button></div>
    </form>
</section><?php endif; ?>
<?php if(!$id && $view==='bitacora'):?><section class="ia-panel"><h3>Bitácora de inventarios</h3><?php if(!$groups):?><p>No hay conteos guardados.</p><?php endif;?><?php foreach($groups as $year=>$months):?><details class="iv-folder" open><summary>📁 <?= e((string)$year) ?></summary><?php foreach($months as $month=>$items):?><details class="iv-folder"><summary>📁 <?= e($meses[$month]) ?> · <?= count($items) ?> conteos</summary><?php foreach($items as $item):?><article class="iv-record"><strong><?= e(ivFolio($item)) ?> · <?= e($etiquetas[$item['conteo']]) ?></strong><span><?= e($item['creado_en']) ?> · Rack <?= $item['rack'] ?> · Nivel <?= $item['nivel'] ?> · Zona <?= $item['zona']?:'Todas' ?></span><span><?= e($item['estado']) ?> · Jornada <?= $item['jornada_id'] ? '#'.(int)$item['jornada_id'] : 'Anterior (sin jornada)' ?> · <?= $item['capturados'] ?>/<?= $item['total'] ?> · Creado por <?= e($item['usuario_nombre']) ?><?= $item['participantes']?' · Capturas: '.e($item['participantes']):'' ?></span><div class="iv-nav"><a href="?id=<?= $item['id'] ?>"><?= $item['estado']==='EN_PROCESO'?'Continuar':'Consultar' ?></a><a href="?id=<?= $item['id'] ?>&vista=imprimir">Imprimir guardado</a></div></article><?php endforeach;?></details><?php endforeach;?></details><?php endforeach;?></section><?php endif;?>
<?php if($h): $editable=$h['estado']==='EN_PROCESO' && $view!=='imprimir';$capturados=count(array_filter($productos,fn($f)=>$f['fisico']!==null));$iguales=count(array_filter($productos,fn($f)=>$f['fisico']!==null && (int)$f['fisico']===(int)$f['existencia']));$sobran=count(array_filter($productos,fn($f)=>$f['fisico']!==null && (int)$f['fisico']>(int)$f['existencia']));$faltan=$capturados-$iguales-$sobran; ?>
<section class="iv-results"><div class="iv-summary"><div><strong><?= e(ivFolio($h)) ?> · <?= e($etiquetas[$h['conteo']]) ?></strong><small><?= e($h['creado_en']) ?> · <?= e($h['estado']) ?> · Jornada #<?= (int)$h['jornada_id'] ?> · Creado por <?= e($h['usuario_nombre']) ?></small><strong>Rack <?= $h['rack'] ?> · Nivel <?= $h['nivel'] ?> · Zona <?= $h['zona']?:'Todas' ?></strong><?php if($h['padre_id']):?><a style="color:white" href="?id=<?= $h['padre_id'] ?>">Primer conteo #<?= $h['padre_id'] ?></a><?php endif;?></div><div><small>Capturados</small><strong id="ivProgress"><?= $capturados ?> / <?= count($productos) ?></strong></div></div>
<p class="iv-note">Existencias de referencia del último guardado de existencias (o del inicio del conteo). No modifica el stock real. Correctos: <span id="ivEqual"><?= $iguales ?></span> · Sobrantes: <span id="ivPlus"><?= $sobran ?></span> · Faltantes: <span id="ivMinus"><?= $faltan ?></span></p>
<?php if($editable):?><div class="ia-panel" style="padding:12px"><strong>Conteo compartido</strong><p id="ivTeam" aria-live="polite"></p><progress id="ivSharedProgress" max="<?= max(1,count($productos)) ?>" value="<?= $capturados ?>" style="width:100%"></progress><p>Antes de contar una mercancía, pulsa Tomar. Tu compañero verá que está ocupada. Al guardar, el avance de ambos se suma sin duplicar productos.</p><label><input id="ivPendingOnly" type="checkbox"> Mostrar solo pendientes</label></div><div class="iv-nav"><button type="button" id="ivNext">Tomar siguiente pendiente</button><button type="button" id="ivRefresh">↻ Actualizar existencias y ubicaciones</button></div><p class="iv-note" id="ivRefreshStatus" role="status" aria-live="polite">Conserva las cantidades capturadas. Verifica físicamente los productos cuya existencia cambie.</p><details class="ia-panel" style="padding:14px"><summary style="cursor:pointer;font-weight:bold">+ Registrar producto encontrado en esta ubicación</summary><p>Captura el código completo y la zona física dentro de este rack y nivel. Si está en otro rack, nivel o fuera de la zona seleccionada, <a href="inventarios_virtual.php?jornada_id=<?= (int)$h['jornada_id'] ?>">abre el conteo de la ubicación real en la misma jornada</a>. Guarda tu avance antes de salir. Se añadirá un renglón en la ubicación física sin mover ni copiar la captura anterior. Comprueba también la ubicación original; si está vacía, captura 0.</p><label>Código o código de barras <input id="ivFoundCode" type="text" maxlength="255" autocomplete="off" style="max-width:100%"></label> <label>Zona real <input id="ivFoundZone" type="number" min="1" max="22" value="<?= $h['zona']?:'' ?>" style="width:90px" <?= $h['zona']?'readonly':'' ?>></label><div class="iv-nav"><button id="ivFound" type="button">Agregar producto encontrado</button></div><p id="ivFoundStatus" role="status"></p></details><?php endif;?>
<div class="iv-nav"><a href="?id=<?= $id ?>&vista=imprimir">Imprimir conteo guardado</a><?php if($view==='imprimir'):?><button type="button" onclick="window.print()">Imprimir A4</button><a href="?id=<?= $id ?>">Regresar al conteo</a><?php endif;?></div>
<?php if($view!=='imprimir'):?><div class="iv-table-wrap"><table class="iv-table"><thead><tr><?php foreach(['Código','Descripción','Rack','Nivel','Zona','Existencia sistema','Existencia física','Diferencia'] as $label):?><th><?= e($label) ?></th><?php endforeach;?></tr></thead><tbody>
<?php foreach($productos as $f):?><tr data-stock="<?= (int)$f['existencia'] ?>"><td class="iv-code" data-label="Código"><?= e($f['codigo']) ?></td><td class="iv-desc" data-label="Descripción"><?= e($f['descripcion']) ?></td><td class="iv-rack" data-label="Rack"><?= $f['rack'] ?></td><td class="iv-level" data-label="Nivel"><?= $f['nivel'] ?></td><td class="iv-zone" data-label="Zona"><?= sprintf('%02d',$f['zona']) ?></td><td class="iv-system" data-label="Existencia sistema"><span class="iv-stock-value"><?= number_format($f['existencia']) ?></span><?php if($editable):?><small class="iv-stock-change" style="font-size:12px;color:#805000;display:block"><?php if(isset($f['existencia_inicial']) && (int)$f['existencia_inicial']!==(int)$f['existencia']):?>Inicial: <?= number_format($f['existencia_inicial']) ?><?php endif;?></small><?php endif;?></td><td class="iv-physical" data-label="Existencia física"><?php if($editable):?><input class="iv-count" data-id="<?= $f['id'] ?>" readonly type="text" inputmode="numeric" enterkeyhint="next" pattern="[0-9]+" maxlength="10" autocomplete="off" placeholder="—" value="<?= e((string)($f['fisico']??'')) ?>" aria-label="Conteo de <?= e($f['descripcion']) ?>"><div class="iv-nav" style="margin:4px 0"><button class="iv-claim" type="button" style="font-size:12px;padding:7px 10px">Tomar</button></div><small class="iv-owner" style="display:block"></small><?php else:?><?= $f['fisico']===null?'—':$f['fisico'] ?><?php endif;?></td><td class="iv-difference" data-label="Diferencia"><output class="iv-diff <?= $f['fisico']===null?'':((int)$f['fisico']>(int)$f['existencia']?'iv-positive':((int)$f['fisico']<(int)$f['existencia']?'iv-negative':'iv-equal')) ?>"><?= e(ivDiff($f)) ?></output></td></tr><?php endforeach;?></tbody></table></div>
<?php if($editable):?><div class="iv-save"><span id="ivStatus" role="status" aria-live="polite">Avance guardado</span><div class="iv-nav"><button id="ivSave">Guardar avance</button><button id="ivNextBottom" type="button">Siguiente pendiente</button><button id="ivFinish">Finalizar conteo</button><button id="ivCancel" class="iv-cancel">Cancelar conteo</button></div></div><?php endif;?>
<?php if(!esInventarios($u)):?><details class="ia-panel"><summary>Historial de acciones</summary><?php foreach($logs as $l):?><p><?= e($l['creado_en']) ?> · <?= e($l['usuario_nombre']) ?> · <?= e($l['accion']) ?></p><?php endforeach;?></details><?php endif;?><?php endif;?></section><?php endif;?></div>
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

})();</script>
<?php if($h && $editable):?><script>window.ivConfig=<?= json_encode(['id'=>(int)$id,'csrf'=>$csrf,'version'=>(int)$h['version'],'jornada'=>(int)$h['jornada_id']],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script><script src="assets/js/inventarios_colaborativos.js?v=2" defer></script><?php endif;?>

<?php include __DIR__.'/../app/views/layouts/footer.php'; ?>
