<?php
require_once __DIR__.'/../app/helpers/inventarios_movimientos.php';
$r=['fisico'=>100,'contado_en'=>'2026-12-08 08:30:00','rack'=>1,'nivel'=>1,'zona'=>1,'existencia'=>100,'existencia_al_contar'=>100,'reverificar'=>0];
$m=['created_at'=>'2026-12-08 08:32:00','fecha_cancelacion'=>null,'ubicacion'=>'R1N1Z01','tipo_movimiento'=>'SALIDA','tipo_operacion'=>'TICKET','cantidad'=>20,'folio'=>'TEST','cancelado'=>0,'usuario_id'=>1];
function expect($condition,$label){if(!$condition)throw new RuntimeException($label);echo "OK $label\n";}
$a=InventariosMovimientos::calculate($r,80,[$m]);expect($a['diferencia']===0&&$a['fisico_conciliado']===80,'Salida posterior');
$a=InventariosMovimientos::calculate(array_replace($r,['fisico'=>95]),80,[$m]);expect($a['diferencia']===-5,'Faltante real conservado');
$a=InventariosMovimientos::calculate($r,120,[array_replace($m,['tipo_movimiento'=>'ENTRADA','tipo_operacion'=>null])]);expect($a['diferencia']===0,'Entrada posterior');
$a=InventariosMovimientos::calculate($r,100,[array_replace($m,['ubicacion'=>'R2N1Z01'])]);expect($a['diferencia']===0&&!$a['movimientos'],'Otra ubicacion');
foreach([['ubicacion'=>null],['cancelado'=>1],['created_at'=>$r['contado_en']],['tipo_movimiento'=>'AJUSTE']] as $change){$a=InventariosMovimientos::calculate($r,80,[array_replace($m,$change)]);expect($a['diferencia']===null&&$a['revision']!=='','Movimiento ambiguo '.json_encode($change));}
$a=InventariosMovimientos::calculate($r,75,[$m]);expect($a['diferencia']===null,'Cambio sin explicar');
$a=InventariosMovimientos::calculate(array_replace($r,['existencia_al_contar'=>null]),80,[$m]);expect($a['diferencia']===0&&count($a['movimientos'])===1,'Conteo anterior con saldo exacto conserva evidencia');
foreach(['RESURTIDO','TICKET','TRASPASO'] as $doc){$a=InventariosMovimientos::calculate($r,80,[array_replace($m,['tipo_operacion'=>$doc])]);expect(str_contains(InventariosMovimientos::text($a),$doc)&&str_contains(InventariosMovimientos::text($a),'Salida de 20 piezas'),'Documento '.$doc);}
$a=InventariosMovimientos::calculate($r,80,[array_replace($m,['tipo_operacion'=>null])]);expect(str_contains(InventariosMovimientos::text($a),'Documento no identificado'),'Documento ausente no inventado');
$r2=array_replace($r,['fisico'=>108,'existencia'=>108,'existencia_al_contar'=>null,'reverificar'=>1,'zona'=>4]);
$m1=array_replace($m,['detalle_id'=>2274,'cantidad'=>60,'ubicacion'=>'R1N1Z04','tipo_operacion'=>'RESURTIDO','folio'=>'SAL-1-2274','created_at'=>'2026-12-09 16:34:11']);
$m2=array_replace($m1,['detalle_id'=>2276,'cantidad'=>48,'folio'=>'SAL-1-2276','created_at'=>'2026-12-10 08:01:44']);
$a=InventariosMovimientos::calculate($r2,0,[$m1,$m2]);expect($a['revision']===''&&$a['diferencia']===0&&$a['fisico_conciliado']===0&&$r2['fisico']===108,'Nivea 108 menos 60 y 48 sin reverificacion');
expect(InventariosMovimientos::calculate($r2,1,[$m1,$m2])['revision']!=='','Saldo no coincide');
expect(InventariosMovimientos::calculate($r2,0,[$m1,array_replace($m2,['cancelado'=>1])])['revision']!=='','Cancelacion protegida');
expect(InventariosMovimientos::calculate($r2,0,[$m1,array_replace($m2,['ubicacion'=>'R2N1Z04'])])['revision']!=='','Otra ubicacion no compensa');
expect(InventariosMovimientos::calculate(array_replace($r2,['fisico'=>110]),0,[$m1,$m2])['diferencia']===2,'Sobrante original conservado');
