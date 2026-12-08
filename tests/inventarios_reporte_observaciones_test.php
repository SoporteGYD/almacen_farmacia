<?php
require __DIR__.'/../app/helpers/inventarios_reporte_diferencias.php';
function row($id,$level,$sys,$phys,$review='',$pending='') {return ['detalle_id'=>$id,'rack'=>1,'nivel'=>$level,'zona'=>2,'sistema'=>$sys,'fisico'=>$phys,'fisico_conciliado'=>$phys,'diferencia'=>$phys===null||$review?null:$phys-$sys,'revision'=>$review,'pendiente_estado'=>$pending,'finalizado'=>true];}
function product($rows){return ['filas'=>$rows,'total'=>count($rows),'capturados'=>count(array_filter($rows,fn($r)=>$r['fisico']!==null)),'finalizados'=>count($rows),'revision'=>0,'sistema'=>array_sum(array_column($rows,'sistema')),'fisico'=>array_sum(array_column($rows,'fisico_conciliado'))];}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "OK $label\n";}
$a=row(1,1,2880,0);$b=row(2,2,0,2880);
$r=inventariosReporteObservaciones(product([$a,$b]));check($r[1]['diferencia']===0&&str_contains($r[1]['nota'],'R1N2Z02'),'ubicaciones compensadas');
$r=inventariosReporteObservaciones(product([$a,$b,row(0,3,0,null)]));check($r[1]['diferencia']===-2880&&str_contains($r[1]['nota'],'R1N3Z02'),'ubicación pendiente explícita');
$r=inventariosReporteObservaciones(product([$a,row(2,2,0,2700)]));check($r[1]['diferencia']===-2880&&str_contains($r[1]['nota'],'-180'),'faltante general no oculto');
$r=inventariosReporteObservaciones(product([$a,row(2,2,0,3000)]));check($r[2]['diferencia']===3000&&str_contains($r[2]['nota'],'+120'),'sobrante general no oculto');
$r=inventariosReporteObservaciones(product([$a,row(2,2,0,2880,'reverificar')]));check($r[1]['diferencia']!==0&&str_contains($r[1]['nota'],'reverificar'),'movimiento ambiguo no conciliado');
$r=inventariosReporteObservaciones(product([row(1,1,2880,0,'','PENDIENTE'),row(0,2,0,null)]));check($r[1]['diferencia']===null,'pendiente separado');
$r=inventariosReporteObservaciones(product([$a,row(2,2,0,2880,'','RECONTEO')]));check($r[1]['diferencia']!==0,'reconteo no conciliado');
$r=inventariosReporteObservaciones(product([$a,$b,row(3,2,0,0)]));check($r[1]['diferencia']!==0,'duplicidad no conciliada');
