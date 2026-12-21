<?php
require_once __DIR__.'/../app/helpers/inventarios_ciego_resultados.php';
require_once __DIR__.'/../app/helpers/inventarios_ciego_revision.php';
$pid=1;$t='2026-12-15 10:45:08';$a='R1N1Z15';$b='R5N1Z04';$c='R6N2Z03';
$r=['producto_id'=>1,'codigo'=>'7501008443026','descripcion'=>'ALKA SELTZER','ubicacion'=>$a,'fisico'=>360,'sistema_captura'=>400,'sistema'=>400,'diferencia'=>-40,'contado_en'=>$t,'usuario'=>'Kevin','estado'=>'POSIBLE FALTANTE','ubicaciones_sistema'=>[$a=>400,$b=>960]];
$res=['filas'=>[$r]];$live=['1:'.$a=>['producto_id'=>1,'ubicacion'=>$a,'existencia'=>400],'1:'.$b=>['producto_id'=>1,'ubicacion'=>$b,'existencia'=>960]];
$cap=fn($q,$ref,$type='REVERIFICACIÓN')=>['fisico'=>$q,'referencia'=>$ref,'contado_en'=>'2026-12-15 11:00:00','usuario'=>'Daniel','tipo'=>$type,'nota'=>''];
$n=0;function check($ok,$name){global $n;if(!$ok)throw new RuntimeException($name);echo 'OK '.$name.PHP_EOL;$n++;}
$run=fn($captures=[],$moves=[],$stock=null)=>InventariosCiegoRevision::evaluar($res,$stock??$live,[1=>['capturas'=>$captures]],$moves)[1];
$p=$run();check(!$p['completo']&&$p['diferencia']===null,'Ubicación pendiente no declara faltante');
$p=$run([$b=>$cap(1000,960)]);check($p['completo']&&$p['diferencia']===0&&str_contains($p['estado'],'DISTRIBUCIÓN'),'400/360 y 960/1000 cuadran general');
check($p['fisico']===1360,'Suma total sin duplicar');
check(str_contains(InventariosCiegoRevision::observacion($p),'Conteo ciego en R1N1Z15'),'Observación conserva conteo original');
$p=$run([$b=>$cap(960,960)]);check($p['diferencia']===-40&&str_contains($p['estado'],'FALTANTE'),'Persiste faltante');
check(str_contains(InventariosCiegoRevision::observacion($p),'Pendiente de aclaración'),'No inventa conversación con encargado');
$p=$run([$b=>$cap(1020,960)]);check($p['diferencia']===20&&str_contains($p['estado'],'SOBRANTE'),'Sobrante tras revisión');
$p=$run([$b=>$cap(0,960,'AUSENCIA COMPROBADA'),$c=>$cap(1000,0,'LOCALIZACIÓN')]);check($p['completo']&&$p['diferencia']===0&&count($p['filas'])===3,'Localización alternativa suma una vez');
$l=$live;$l['1:'.$b]['existencia']=950;$p=$run([$b=>$cap(960,960)],[],$l);check(!$p['completo'],'Movimiento no explicado bloquea cierre');
$m=['detalle_id'=>1,'created_at'=>'2026-12-15 11:01:00','fecha_cancelacion'=>null,'ubicacion'=>$b,'tipo_movimiento'=>'SALIDA','cantidad'=>10,'folio'=>'T1','tipo_operacion'=>'TICKET','cancelado'=>0,'usuario_id'=>1];$p=$run([$b=>$cap(1000,960)],[1=>[$m]],$l);check($p['completo']&&$p['diferencia']===0,'Salida documentada posterior conciliada');
$res2=['filas'=>[array_replace($r,['estado'=>'CUADRADO'])]];check(InventariosCiegoRevision::pendientes($res2)===[],'No incorpora productos cuadrados');
echo "$n pruebas correctas\n";
