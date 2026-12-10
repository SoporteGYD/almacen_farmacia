<?php
require_once __DIR__.'/../app/helpers/inventarios_reconteos.php';
require_once __DIR__.'/../app/helpers/inventarios_reporte_diferencias.php';
require_once __DIR__.'/../app/helpers/inventarios_avance.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "OK $m\n";}
$r=['detalle_id'=>1,'producto_id'=>1,'ronda'=>1,'rack'=>1,'nivel'=>1,'zona'=>9,'sistema'=>852,'fisico'=>852,'fisico_conciliado'=>852,'diferencia'=>0,'referencia_captura'=>852,'contado_en'=>'2026-12-10 12:35:42','revision'=>'','reserva_activa'=>false,'finalizado'=>true,'pendiente_estado'=>'RECONTEO'];
$p=['detalle_id'=>1,'estado'=>'RECONTEO','original_json'=>json_encode(['contado_en'=>'2026-12-08 12:00:00','fisico'=>0,'existencia'=>852])];$res=['fisico'=>'852','sistema'=>852];$u=['nombre'=>'Administrador'];
ck(InventariosReconteos::candidato($r,$p,$res),'Rexona: reconteo histórico elegible');
$z=array_replace($r,['sistema'=>0,'fisico'=>0,'fisico_conciliado'=>0,'referencia_captura'=>0]);ck(InventariosReconteos::candidato($z,$p,['fisico'=>'0','sistema'=>0]),'Electrolit: cero válido');
foreach([['diferencia'=>-1],['revision'=>'Movimiento ambiguo'],['reserva_activa'=>true],['fisico'=>null],['referencia_captura'=>null],['contado_en'=>'2026-12-08 12:00:00']] as $change)ck(!InventariosReconteos::candidato(array_replace($r,$change),$p,$res),'Bloquea '.json_encode($change));
ck(!InventariosReconteos::sinVinculos($r,[$r,['detalle_id'=>2,'localizacion'=>['origen'=>1]]]),'Protege destino vinculado');
$marker=InventariosReconteos::sello($r,$res,$u);ck(InventariosReconteos::vigente($r,$marker),'Cierre local vigente');
$future=array_replace($r,['sistema'=>800,'fisico_conciliado'=>800]);ck(InventariosReconteos::vigente($future,$marker),'Movimiento posterior conciliado no reabre');
ck(!InventariosReconteos::vigente(array_replace($future,['diferencia'=>null,'revision'=>'Cambio sin explicar']),$marker),'Cambio ambiguo vuelve a revisión');
ck(!InventariosReconteos::vigente(array_replace($r,['contado_en'=>'2026-12-10 13:00:00']),$marker),'Nueva captura invalida sello anterior');
$r['reconteo_resuelto']=$marker;$r['pendiente_estado']='ACLARADO';$pr=['filas'=>[$r],'total'=>1,'capturados'=>1,'finalizados'=>1,'sistema'=>852,'fisico'=>852,'revision'=>0];$o=inventariosReporteObservaciones($pr)[1];ck($o['diferencia']===0&&$o['sistema_reporte']===852&&$o['fisico_reporte']===852&&str_contains($o['nota'],'reconteo'),'Reporte Rexona');
$z['reconteo_resuelto']=InventariosReconteos::sello($z,['fisico'=>0,'sistema'=>0],$u);$z['pendiente_estado']='ACLARADO';$pr['filas']=[$z];$pr['sistema']=$pr['fisico']=0;$o=inventariosReporteObservaciones($pr)[1];ck($o['diferencia']===0&&str_contains($o['nota'],'No hay existencia'),'Reporte Electrolit');
$advance=inventariosAvancePorRack(['productos'=>[$pr],'pendientes_efectivos'=>[]])[1];ck($advance['comparables']===1&&$advance['capturados']===1&&!$advance['pendientes'],'Avance actualizado');
