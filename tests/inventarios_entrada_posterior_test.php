<?php
require_once __DIR__.'/../app/helpers/inventarios_movimientos.php';
$r=['rack'=>5,'nivel'=>1,'zona'=>1];$inicio='2026-12-08 08:00:00';$corte='2026-12-10 16:00:00';
$m=['detalle_id'=>1,'created_at'=>'2026-12-11 10:00:00','fecha_cancelacion'=>null,'ubicacion'=>'R5N1Z01','tipo_movimiento'=>'ENTRADA','tipo_operacion'=>'FACTURA','cantidad'=>600,'folio'=>'ENT-1','cancelado'=>0,'usuario_id'=>1];
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "OK $label\n";}
function run($r,$stock,$moves,$initial=0){global $inicio,$corte;return InventariosMovimientos::entradaPosterior($r,$stock,$moves,$inicio,$corte,$initial);}
$a=run($r,600,[$m]);check($a&&$a['diferencia']===0&&$a['fisico_conciliado']===600,'Entrada 600 posterior');
check(run($r,601,[$m])===null,'Saldo diferente');
check(run($r,600,[$m],100)===null,'Existencia inicial positiva');
foreach([['created_at'=>$corte],['created_at'=>$inicio],['cancelado'=>1],['ubicacion'=>null],['ubicacion'=>'R5N1Z02'],['folio'=>''],['tipo_operacion'=>'AJUSTE']] as $change)check(run($r,600,[array_replace($m,$change)])===null,'Rechaza '.json_encode($change));
check(run($r,600,[$m,$m])===null,'Duplicado');
$s=array_replace($m,['detalle_id'=>2,'tipo_movimiento'=>'SALIDA','tipo_operacion'=>'TICKET','cantidad'=>20,'created_at'=>'2026-12-11 11:00:00']);check(run($r,580,[$m,$s])['diferencia']===0,'Entrada y salida posteriores');
