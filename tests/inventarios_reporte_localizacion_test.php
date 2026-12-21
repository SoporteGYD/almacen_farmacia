<?php
require __DIR__.'/../app/helpers/inventarios_reporte_diferencias.php';
function row($id,$zone,$s,$f,$found=0,$link=null){return ['detalle_id'=>$id,'producto_id'=>7,'ronda'=>1,'rack'=>2,'nivel'=>2,'zona'=>$zone,'sistema'=>$s,'fisico'=>$f,'fisico_conciliado'=>$f,'diferencia'=>$f===null?null:$f-$s,'encontrado_fisico'=>$found,'localizacion'=>$link];}
function check($v,$msg){if(!$v)throw new Exception($msg);echo "OK $msg\n";}
$a=row(1,1,480,0);$b=row(2,3,0,480,1,['origen'=>1,'producto'=>7,'cantidad'=>480]);$c=row(3,4,20,null);
$p=['filas'=>[$a,$b,$c],'total'=>3,'capturados'=>2,'sistema'=>500,'fisico'=>480];$r=inventariosReporteObservaciones($p);
check($r[2]['sistema_reporte']===480&&$r[2]['diferencia']===0,'destino cuadrado con otra ubicación pendiente');check($r[1]['sistema_reporte']===0&&$r[1]['diferencia']===0,'origen compensado sin duplicar referencia');
$p['filas'][]=row(4,5,0,480,1,['origen'=>1,'producto'=>7,'cantidad'=>480]);$r=inventariosReporteObservaciones($p);check($r[4]['diferencia']===480,'no reutiliza las mismas piezas');
$p['filas']=[$a,row(2,3,0,500,1,['origen'=>1,'producto'=>7,'cantidad'=>500]),$c];$r=inventariosReporteObservaciones($p);check($r[2]['diferencia']===20,'conserva sobrante restante');
$p['filas']=[$a,row(2,3,0,480,0),$c];$r=inventariosReporteObservaciones($p);check($r[2]['diferencia']===480,'no compensa producto sin evidencia de localización');
$p['filas']=[$a,row(2,3,0,480,1),$c];$r=inventariosReporteObservaciones($p);check($r[2]['diferencia']===0,'producto encontrado con origen negativo único verificado');
$p['filas']=[$a+['revision'=>'reverificar'],$b,$c];$r=inventariosReporteObservaciones($p);check($r[2]['diferencia']===480,'no compensa origen por reverificar');
