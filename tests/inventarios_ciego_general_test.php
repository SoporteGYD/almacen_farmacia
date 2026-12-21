<?php
require __DIR__.'/../app/helpers/inventarios_ciego_resultados.php';
require __DIR__.'/../app/helpers/inventarios_ciego_general.php';
function ok($v,$n){if(!$v)throw new Exception($n);echo "OK $n\n";}
function row($l,$s,$f,$refs,$rev=''){return ['producto_id'=>1,'codigo'=>'A','descripcion'=>'A','ubicacion'=>$l,'sistema'=>$s,'conciliado'=>$f,'revision'=>$rev,'ubicaciones_sistema'=>$refs];}
function status($rows,$conf=[]){return InventariosCiegoGeneral::clasificar(['filas'=>$rows],$conf)['productos'][1];}
$a='R1N1Z15';$b='R5N1Z04';$refs=[$a=>400,$b=>960];
ok(status([row($a,400,400,[$a=>400])])['estado']==='CUADRADO EN UBICACIÓN Y GENERAL','Única ubicación');
$p=status([row($a,400,400,$refs)]);ok(str_contains($p['estado'],'PENDIENTE GENERAL')&&$p['diferencia']===null&&!str_contains(json_encode($p),$b),'Parcial sin revelar ubicación');
ok(status([row($a,400,400,$refs),row($b,960,960,$refs)])['estado']==='CUADRADO GENERAL','Varias ubicaciones completas');
ok(status([row($a,400,360,$refs),row($b,960,1000,$refs)])['estado']==='CUADRADO GENERAL · DIFERENCIA DE DISTRIBUCIÓN','Distribución compensada');
ok(status([row($a,400,360,$refs)])['estado']==='POR VERIFICAR','Diferencia parcial no confirmada');
ok(status([row($a,400,360,[$a=>400])],[1=>['diferencia'=>-40]])['estado']==='FALTANTE CONFIRMADO','Faltante aclarado');
ok(status([row($a,400,420,[$a=>400])],[1=>['diferencia'=>20]])['estado']==='SOBRANTE CONFIRMADO','Sobrante aclarado');
ok(status([row($a,400,null,[$a=>400],'Ambiguo')])['estado']==='POR VERIFICAR','Movimiento ambiguo');
$base=['producto_id'=>1,'ubicacion'=>$a,'folio'=>1,'contado_en'=>'2026-12-15 10:00:00','fisico'=>400];$later=array_replace($base,['folio'=>2,'contado_en'=>'2026-12-16 10:00:00','fisico'=>360]);$rows=InventariosCiegoGeneral::latest([$later,$base,array_replace($later,['ubicacion'=>$b,'fisico'=>1000])]);ok(count($rows)===2&&$rows['1:'.$a]['fisico']===360,'No duplica ubicación y conserva última captura');
ok(InventariosCiegoGeneral::clasificar(['filas'=>[]])['productos']===[],'No incorpora productos omitidos');
