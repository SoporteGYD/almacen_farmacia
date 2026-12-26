<?php
// Se incluye antes de cualquier consulta administrativa; nunca se renderiza el concentrado.
$blindArea=(string)($_GET['area']??'');$blindJ=(int)($_GET['j']??0);
if(isset($_GET['ciego_api'])){
 header('Content-Type: application/json; charset=utf-8');
 try{
  if(!$blindJ||!sucFarmaciaArea($blindArea))throw new DomainException('Selecciona una jornada y área válidas.');
  $ctl->comprobarArea($blindJ,$blindArea);$op=(string)$_GET['ciego_api'];$method=$_SERVER['REQUEST_METHOD'];
  if($method==='GET'&&$op==='buscar')$result=$ctl->buscarCiego($blindJ,$blindArea,substr((string)($_GET['q']??''),0,150));
  elseif($method==='GET'&&$op==='estado')$result=$ctl->estadoCiego($blindJ,$blindArea,max(1,(int)($_GET['p']??1)));
  elseif($method==='POST'){
   if(!is_string($_POST['csrf']??null)||!hash_equals($csrf,$_POST['csrf']))throw new DomainException('Sesión vencida. Actualiza la página.');
   switch($op){
    case 'guardar':$result=$ctl->guardarCiego($blindJ,$blindArea,(int)($_POST['id']??0),$_POST);break;
    case 'hallazgo':$result=$ctl->nuevoHallazgoCiego($blindJ,$blindArea,$_POST);break;
    case 'cerrar':$ctl->cerrarArea($blindJ,$blindArea,($_POST['confirmar']??'')==='1');$result=['cerrado'=>true];break;
    default:throw new DomainException('Operación no permitida.');
   }
  }else throw new DomainException('Operación no permitida.');
  echo json_encode(['ok'=>true,'datos'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }catch(DomainException $e){http_response_code(422);echo json_encode(['ok'=>false,'mensaje'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);}catch(Throwable $e){error_log('Captura ciega: '.$e->getMessage());http_response_code(500);echo json_encode(['ok'=>false,'mensaje'=>'No se pudo completar la operación. Comprueba el estado antes de repetir.']);}exit;
}
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(403);exit('Usa la captura ciega autorizada.');}
$blindJornada=null;$blindState=null;$blindError='';
if($blindJ&&sucFarmaciaArea($blindArea)){
 try{$ctl->comprobarArea($blindJ,$blindArea);$blindJornada=$ctl->jornada($blindJ);$blindState=$ctl->estadoCiego($blindJ,$blindArea);}catch(DomainException $e){http_response_code(403);$blindError=$e->getMessage();}catch(Throwable $e){error_log('Captura ciega: '.$e->getMessage());$blindError='No se pudo cargar el área. Comprueba que instalaste la migración de farmacia ciega.';}
}
$moduleCss='inventarios_sucursales';include __DIR__.'/../layouts/header.php';?>
<link rel="stylesheet" href="assets/css/inventarios_suc_farmacia_ciega.css?v=1">
<div class="suc-main suc-blind">
<?php if($blindError):?><section class="suc-panel"><p class="suc-warning" role="alert"><?=sh($blindError)?></p><a class="suc-btn" href="inventarios_sucursales.php">Volver</a></section>
<?php elseif(!$blindJornada||!$blindState):?>
<section class="suc-panel"><h1>Mis equipos de inventario</h1><p>Selecciona tu área asignada. Las existencias de sistema no se muestran en farmacia.</p>
<?php foreach($ctl->misAreasFarmacia() as $a):?><div class="suc-item"><b><?=sh($a['sucursal'])?> · <?=sh($a['area'])?></b><br><?=sh($a['nombre'])?> · <?=($a['cerrado_en']||$a['jornada_cerrada'])?'Cerrada':'En proceso'?> <a class="suc-btn" href="<?=sh(su(['j'=>$a['jornada_id'],'area'=>$a['area']]))?>">Abrir área</a></div><?php endforeach;?>
</section>
<?php else:?>
<?php if($blindState['cerrado']&&!$blindJornada['cerrado_en']):?><p><a class="suc-btn" href="inventarios_reconteos_sucursales.php?<?=sh(http_build_query(['j'=>$blindJ,'area'=>$blindArea]))?>">RECONTEOS PENDIENTES</a></p><?php endif;?>
<div id="sucBlind" data-j="<?=sh($blindJ)?>" data-area="<?=sh($blindArea)?>" data-csrf="<?=sh($csrf)?>">
<section class="suc-panel blind-heading"><div class="blind-heading-top"><div><small>INVENTARIO CIEGO · FARMACIA</small><h1><?=sh($blindJornada['sucursal'])?> · <?=sh($blindArea)?></h1><p><?=sh($blindJornada['nombre'])?></p></div><a class="suc-btn secondary" href="<?=sh($ctl->admin()?su(['j'=>$blindJ]):su([]))?>"><?= $ctl->admin()?'Control administrativo':'Mis áreas'?></a></div><p id="blindStatus"><?= $blindState['cerrado']?'Área cerrada · Consulta de capturas':'Área abierta · Captura únicamente la mercancía que encuentres'?></p></section>
<section class="suc-panel"><div class="suc-stats"><div><small>Productos registrados en esta área</small><strong id="blindProducts"><?=sn($blindState['productos'])?></strong></div><div><small>Piezas físicas acumuladas</small><strong id="blindPieces"><?=sn($blindState['piezas'])?></strong></div></div>
<p id="blindFeedback" class="suc-muted" role="status" aria-live="polite"></p>
<div id="blindCapture" <?=$blindState['cerrado']?'hidden':''?>>
<h2>1. Buscar o escanear producto</h2><form id="blindSearch" class="blind-search"><label for="blindQuery">Código de barras, código interno, últimos dígitos o descripción</label><div class="blind-search-row"><input id="blindQuery" type="search" autocomplete="off" maxlength="150" placeholder="Escanea o escribe el código" autofocus><button class="suc-btn" type="submit">Buscar</button></div></form>
<p class="suc-muted">Enter: buscar código exacto. Ctrl+B: volver al buscador.</p><div id="blindResults" class="blind-results" aria-live="polite"></div>
<form id="blindQuantityForm" hidden><h2>2. Capturar cantidad física</h2><div id="blindSelected" class="blind-selected"></div><div id="blindDuplicate" class="suc-warning" hidden><p id="blindPrevious"></p><fieldset><legend>¿Qué deseas hacer?</legend><label class="suc-inline"><input type="radio" name="modo" value="sumar"> Sumar las nuevas piezas encontradas</label><label class="suc-inline"><input type="radio" name="modo" value="reemplazar"> Corregir el total anterior</label></fieldset></div><label for="blindQuantity" id="blindQuantityLabel">Piezas físicas encontradas</label><input id="blindQuantity" name="fisico" type="number" min="1" max="999999999" step="1" inputmode="numeric" required><label for="blindNote" id="blindNoteLabel">Observación (opcional)</label><input id="blindNote" name="nota" maxlength="2000" autocomplete="off"><div class="suc-actions"><button class="suc-btn suc-match" type="submit" id="blindSave">Guardar conteo</button><button class="suc-btn secondary" type="button" id="blindCancel">Cancelar</button></div></form>
<form id="blindUnknownForm" hidden><h2>Registrar producto no encontrado en la búsqueda</h2><p>Verifica el código completo y la presentación. Se enviará a identificación administrativa sin cambiar el catálogo.</p><label>Código completo<input name="codigo" required minlength="2" maxlength="150"></label><label>Descripción / presentación<input name="descripcion" required minlength="3" maxlength="255"></label><label>Piezas encontradas<input name="fisico" type="number" min="1" max="999999999" step="1" inputmode="numeric" required></label><label>Observación (opcional)<input name="nota" maxlength="2000"></label><div class="suc-actions"><button class="suc-btn suc-match">Guardar hallazgo</button><button type="button" class="suc-btn secondary" id="blindUnknownCancel">Cancelar</button></div></form>
<button type="button" class="suc-btn secondary" id="blindUnknown">Registrar producto no encontrado</button>
</div></section>
<section class="suc-panel"><div class="blind-heading-top"><h2>Productos capturados en esta área</h2><button type="button" class="suc-btn secondary" id="blindRefresh">Actualizar</button></div><div id="blindRecent" aria-live="polite"></div><div class="suc-actions"><button type="button" class="suc-btn secondary" id="blindPrev" disabled>Anterior</button><span id="blindPage">Página 1</span><button type="button" class="suc-btn secondary" id="blindNext" disabled>Siguiente</button></div></section>
<section class="suc-panel" id="blindClosePanel" <?=$blindState['cerrado']?'hidden':''?>><h2>Finalizar área</h2><p>No necesitas registrar los artículos que no encontraste. Finaliza únicamente cuando todos los integrantes hayan recorrido y contado toda la mercancía del área.</p><form id="blindCloseForm"><label class="suc-inline"><input type="checkbox" name="confirmar" value="1" required> Confirmo que terminamos el recorrido completo y registramos todas las piezas encontradas.</label><button class="suc-btn" type="submit">Finalizar conteo del área</button></form></section>
<noscript><p class="suc-warning">Activa JavaScript para usar la captura rápida.</p></noscript>
</div><script src="assets/js/inventarios_suc_farmacia_ciega.js?v=1" defer></script>
<?php endif;?></div><?php include __DIR__.'/../layouts/footer.php';?>
