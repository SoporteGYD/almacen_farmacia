<?php
require_once __DIR__.'/../app/helpers/inventarios_movimientos.php';
require_once __DIR__.'/../app/helpers/inventarios_avance.php';
function check($v,$label){if(!$v)throw new RuntimeException($label);echo "OK $label\n";}
$r=['fisico'=>100,'contado_en'=>'2026-12-08 08:30:00','rack'=>1,'nivel'=>1,'zona'=>1,'existencia'=>100,'existencia_al_contar'=>100,'reverificar'=>1];
$m=['detalle_id'=>1,'created_at'=>'2026-12-08 08:32:00','fecha_cancelacion'=>null,'ubicacion'=>'R1N1Z01','tipo_movimiento'=>'SALIDA','tipo_operacion'=>'RESURTIDO','cantidad'=>20,'folio'=>'TEST','cancelado'=>0,'usuario_id'=>1];
$a=InventariosMovimientos::calculate($r,80,[$m],'2026-12-08 08:32:02');
check($a['revision']===''&&$a['diferencia']===0&&$a['fisico_conciliado']===80&&$r['fisico']===100,'Salida exacta con marca anterior y escritura posterior');
check(str_contains(InventariosMovimientos::text($a),'RESURTIDO'),'Tipo documento conservado');
check(InventariosMovimientos::calculate(array_replace($r,['fisico'=>105]),80,[$m])['diferencia']===5,'Sobrante original permanece');
check(InventariosMovimientos::calculate($r,75,[$m])['revision']!=='','Saldo sin explicar exige revisión');
check(InventariosMovimientos::calculate($r,60,[$m,$m])['revision']!=='','No suma dos veces el mismo detalle');
check(InventariosMovimientos::calculate($r,80,[array_replace($m,['tipo_operacion'=>'TRASPASO'])])['diferencia']===0,'Traspaso con salida y ubicación comprobadas');
check(InventariosMovimientos::calculate($r,80,[array_replace($m,['ubicacion'=>''])])['revision']!=='','Ubicación ambigua bloqueada');
check(InventariosMovimientos::calculate($r,100,[])['revision']!=='','Marca de revisión sin evidencia se conserva');
$f=['rack'=>1,'nivel'=>1,'zona'=>1,'fisico'=>100,'sistema'=>80,'diferencia'=>0,'finalizado'=>true,'revision'=>'','conteo_id'=>1,'detalle_id'=>1];
$summary=['productos'=>[['filas'=>[$f,array_replace($f,['detalle_id'=>2,'fisico'=>0,'sistema'=>0,'diferencia'=>0]),array_replace($f,['detalle_id'=>3,'fisico'=>null,'diferencia'=>null,'finalizado'=>false]),array_replace($f,['detalle_id'=>4,'revision'=>'Movimiento ambiguo','diferencia'=>null]),array_replace($f,['detalle_id'=>5,'diferencia'=>-5]),array_replace($f,['detalle_id'=>6])]]],'pendientes_efectivos'=>[6=>true]];
$p=inventariosAvancePorRack($summary)[1];
check($p['total']===6&&$p['capturados']===5&&$p['comparables']===3&&$p['sin_captura']===1,'Avance físico y conciliación independientes');
check(count($p['pendientes'])===3&&str_contains($p['pendientes'][0]['motivo_avance'],'sin captura'),'Listado con motivo exacto');
