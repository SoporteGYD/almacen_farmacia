<?php
require_once __DIR__.'/../app/helpers/inventarios_ciego_resultados.php';
function test($ok,$name){if(!$ok)throw new RuntimeException($name);echo "OK $name\n";}
function row($id,$loc,$s){return ['producto_id'=>$id,'codigo'=>(string)$id,'descripcion'=>'Producto '.$id,'ubicacion'=>$loc,'existencia'=>$s,'updated_at'=>'2026-12-01 00:00:00'];}
function cap($r,$qty,$ref){return $r+['fisico'=>$qty,'referencia'=>$ref,'contado_en'=>'2026-12-15 09:00:00','usuario_nombre'=>'Prueba','nota'=>''];}
function calc($start,$actual,$c,$m=[]){$key=fn($rows)=>array_column(array_map(fn($r)=>['k'=>InventariosCiegoResultados::key($r),'r'=>$r],$rows),'r','k');return InventariosCiegoResultados::construir($key($start),$key($actual),$key($c),$m,'2026-12-15 08:00:00');}
$a=row(1,'R1N2Z07',64);$b=row(1,'R2N2Z01',0);
test(InventariosCiegoResultados::ubicacion('r01n2z7 - PASILLO')==='R1N2Z07','Normalización de ubicación');
test(calc([$a],[$a],[cap($a,64,64)])['totales']['cuadrados']===1,'Cuadrado');
test(calc([$a],[$a],[cap($a,60,64)])['totales']['faltantes']===1,'Faltante');
test(calc([$a],[$a],[cap($a,70,64)])['totales']['sobrantes']===1,'Sobrante');
test(calc([$a],[$a],[])['productos']===[],'Sin capturas no se generan faltantes');
test(calc([$a],[$a],[cap($b,64,0)])['totales']['ubicaciones']===1,'Cuadra total pero difiere ubicación');
$end=row(1,'R1N2Z07',56);$move=['detalle_id'=>1,'ubicacion'=>'R1N2Z07','created_at'=>'2026-12-15 09:10:00','fecha_cancelacion'=>null,'tipo_movimiento'=>'SALIDA','cantidad'=>8,'folio'=>'SAL-1','tipo_operacion'=>'TICKET','cancelado'=>0,'usuario_id'=>2];
test(calc([$a],[$end],[cap($a,64,64)],[1=>[$move]])['totales']['cuadrados']===1,'Salida posterior conciliada');
test(calc([$a],[$end],[])['totales']['revision']===0,'Omitido con cambios fuera del alcance');
test(calc([$a],[$end],[cap($a,64,64)])['totales']['revision']===1,'Cambio sin documento requiere revisión');
$move['cancelado']=1;test(calc([$a],[$end],[cap($a,64,64)],[1=>[$move]])['totales']['revision']===1,'Cancelado requiere revisión');
test(calc([],[],[cap($b,5,0)])['totales']['ubicaciones']===1,'Producto en ubicación no registrada');

$other=row(2,'R1N2Z07',1000);$elsewhere=row(1,'R3N2Z01',1500);
$r=calc([$a,$other,$elsewhere],[$a,$other,$elsewhere],[cap($a,64,64)]);
test(count($r['productos'])===1 && count($r['filas'])===1 && $r['productos'][0]['sistema']===64 && $r['totales']['cuadrados']===1,'Solo producto y ubicación contados; no suma otras ubicaciones');
test($r['filas'][0]['ubicaciones_sistema']['R3N2Z01']===1500,'Otras ubicaciones visibles como referencia');
$r=calc([$a],[$a,$b],[cap($b,64,0)]);test($r['totales']['ubicaciones']===1 && $r['productos'][0]['diferencia']===null,'Ubicación sin saldo con stock en otra ubicación');
$r=calc([],[$b],[cap($b,5,0)]);test($r['totales']['sobrantes']===1,'Ubicación registrada sin stock ni otras ubicaciones');
$r=calc([$a],[$a],[cap($a,0,64)]);test($r['totales']['faltantes']===1,'Cero capturado explícitamente sí se compara');
$legacy=['filas'=>[['producto_id'=>1,'codigo'=>'1','descripcion'=>'A','ubicacion'=>'R1N2Z07','sistema'=>64,'sistema_captura'=>64,'fisico'=>64,'conciliado'=>64,'diferencia'=>0,'revision'=>''],['producto_id'=>2,'codigo'=>'2','descripcion'=>'B','ubicacion'=>'R1N2Z07','sistema'=>1000,'sistema_captura'=>null,'fisico'=>null,'conciliado'=>0,'diferencia'=>-1000,'revision'=>'']]];
$r=InventariosCiegoResultados::historico($legacy);test(count($r['productos'])===1 && $r['totales']['cuadrados']===1 && $r['historico_adaptado'],'Histórico filtrado sin consultar stock');
test(InventariosCiegoResultados::historico(['filas'=>[$legacy['filas'][1]]])['productos']===[],'Histórico vacío sin falsos faltantes');
