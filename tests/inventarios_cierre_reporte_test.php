<?php
require_once __DIR__.'/../app/helpers/inventarios_avance.php';
require_once __DIR__.'/../app/helpers/inventarios_movimientos.php';
require_once __DIR__.'/../app/helpers/inventarios_reporte_diferencias.php';
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function check($b,$label){if(!$b)throw new RuntimeException($label);echo "OK $label\n";}
$v=['fisico_corte'=>655,'sistema_corte'=>655,'motivo'=>'Documentos y ubicación comprobados en cierre','usuario_nombre'=>'Inventarios','validado_en'=>'2026-12-12 09:00:00'];
$r=['producto_id'=>1,'codigo'=>'75076818','descripcion'=>'Rexona','rack'=>2,'nivel'=>1,'zona'=>17,'sistema'=>655,'fisico'=>655,'fisico_original'=>1076,'fisico_conciliado'=>655,'diferencia'=>0,'revision'=>'','finalizado'=>true,'detalle_id'=>5,'conteo_id'=>5,'pendiente_estado'=>'ACLARADO','validacion_cierre'=>$v,'movimientos'=>[['tipo'=>'SALIDA','cantidad'=>421,'tipo_documento'=>'RESURTIDO','fecha'=>'2026-12-12 08:00:00','folio'=>'SAL-PRUEBA','delta'=>-421,'cancelado'=>0]]];
$z=array_replace($r,['rack'=>0,'nivel'=>0,'zona'=>0,'sistema'=>0,'fisico'=>0,'fisico_original'=>null,'fisico_conciliado'=>0,'detalle_id'=>null,'conteo_id'=>null,'movimientos'=>[],'validacion_cierre'=>array_replace($v,['fisico_corte'=>0,'sistema_corte'=>0])]);
$p=['codigo'=>'75076818','descripcion'=>'Rexona','sistema'=>655,'fisico'=>655,'total'=>2,'capturados'=>2,'finalizados'=>2,'revision'=>0,'diferencia'=>0,'estado'=>'Cuadrado','filas'=>[$r,$z],'justificaciones_historicas'=>[['id'=>1,'motivo'=>'Reubicación','explicacion'=>'Justificación de prueba','accion_propuesta'=>'Actualizar ubicación','usuario_nombre'=>'Inventarios','creado_en'=>'2026-12-12']]];
$s=['productos'=>[$p],'total'=>2,'capturados'=>2,'finalizados'=>2,'revision'=>0,'fecha'=>'2026-12-12 09:00:00'];$a=inventariosAvancePorRack($s);
check($a[2]['comparables']===1&&$a[0]['comparables']===1,'Ambos registros validados son comparables');
check(inventariosReporteObservaciones($p)[5]['completo'],'Cero confirmado sin folio no bloquea la comparación');
$id=1;$j=['nombre'=>'Prueba','cerrado_en'=>'2026-12-12'];$_GET=['reporte'=>'general'];ob_start();require __DIR__.'/../app/views/inventarios/reporte_colaborativo.php';$html=ob_get_clean();
foreach(['DISTRIBUCION G&amp;D','Karyme Monserrat','1076','SAL-PRUEBA','Justificación de prueba','No hay existencia en sistema ni en físico','Documentos y ubicación comprobados'] as $text)check(str_contains($html,$text),"Reporte contiene $text");
