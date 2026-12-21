<?php
require_once __DIR__.'/../app/helpers/inventarios_reporte_diferencias.php';
function check($condition,$name){if(!$condition)throw new RuntimeException($name);echo "OK: $name\n";}
function result(array $override=[]): array {
 $r=array_replace(['detalle_id'=>1,'producto_id'=>1,'rack'=>2,'nivel'=>1,'zona'=>8,'ronda'=>1,'sistema'=>0,'fisico'=>0,'fisico_conciliado'=>0,'diferencia'=>0,'revision'=>'','movimientos'=>[],'pendiente_estado'=>null,'encontrado_fisico'=>0],$override);
 return inventariosReporteObservaciones(['filas'=>[$r],'total'=>1,'capturados'=>$r['fisico']===null?0:1,'finalizados'=>1,'revision'=>0,'sistema'=>$r['sistema'],'fisico'=>$r['fisico_conciliado']??0])[1];
}
$note='No hay existencia en sistema ni en físico en esta ubicación.';
check(result()['nota']===$note && result()['diferencia']===0,'Cero comprobado');
check(result(['fisico'=>null,'fisico_conciliado'=>null,'diferencia'=>null])['nota']!==$note,'Sin captura no equivale a cero');
check(result(['fisico'=>5,'fisico_conciliado'=>5,'diferencia'=>5])['diferencia']===5,'Sobrante conservado');
check(result(['sistema'=>5,'diferencia'=>-5])['diferencia']===-5,'Faltante conservado');
check(result(['pendiente_estado'=>'PENDIENTE'])['nota']!==$note,'Pendiente no se oculta');
check(result(['revision'=>'Reverificar','fisico_conciliado'=>null,'diferencia'=>null])['nota']!==$note,'Reverificación no se oculta');
check(result(['movimientos'=>[['tipo'=>'SALIDA']]])['nota']!==$note,'Movimiento no se oculta');
