<?php
require_once __DIR__.'/../app/helpers/inventarios_suc_general.php';
$n=0;function ck($b,$s){global $n;if(!$b)throw new RuntimeException($s);echo "OK $s\n";$n++;}
function c($f,$n=0,$r=0){return ['fisico'=>$f,'neto'=>$n,'revisiones'=>$r];}
$a=['MOSTRADOR','PIQUEO','ALMACEN'];$r=['MOSTRADOR'=>c(15),'PIQUEO'=>c(25),'ALMACEN'=>c(60)];
ck(sucResultado($r,$a,100)['dif']===0,'Farmacia suma tres áreas');
ck(sucResultado(['MOSTRADOR'=>c(15)],$a,100)['dif']===null,'Pendiente no es faltante');
ck(sucResultado(['MOSTRADOR'=>c(0),'PIQUEO'=>c(0),'ALMACEN'=>c(0)],$a,0)['dif']===0,'Ceros explícitos');
$r['ALMACEN']=c(50);ck(sucResultado($r,$a,100)['dif']===-10,'Diferencia negativa');
$r['ALMACEN']=c(70);ck(sucResultado($r,$a,100)['dif']===10,'Diferencia positiva');
$r['ALMACEN']=c(50,-10);ck(sucResultado($r,$a,100)['dif']===0,'Venta documentada después del corte');
$r['ALMACEN']=c(70,10);ck(sucResultado($r,$a,100)['dif']===0,'Entrada documentada');
$r=['MOSTRADOR'=>c(25,10),'PIQUEO'=>c(25),'ALMACEN'=>c(50,-10)];ck(sucResultado($r,$a,100)['dif']===0,'Traslado interno normalizado por área');
$r['BODEGA']=c(500);ck(sucResultado($r,$a,100)['fisico']===100,'Bodega no se suma a farmacia');
ck(sucResultado($r,['BODEGA'],500)['dif']===0,'Bodega se compara por separado');
$z=['identidad'=>'REVISAR','existencia_original'=>'0','referencia'=>0,'producto_id'=>null,'candidatos'=>'[]','incidencia'=>'Sin coincidencia por código'];
ck(sucCeroElegible($z),'Cero explícito sin coincidencia elegible');
foreach(['existencia_original'=>null,'referencia'=>null,'candidatos'=>'[{"id":1}]','incidencia'=>'Sin coincidencia por código; Código de barras compartido','identidad'=>'EXCLUIDO','producto_id'=>1] as $k=>$v)ck(!sucCeroElegible(array_replace($z,[$k=>$v])),"Validación masiva rechaza $k incompatible");
ck(sucResultadoFarmacia([],$a,0)['estado']==='CERO NO OBLIGATORIO','Cero no contado no es faltante ni cuadrado');
ck(sucResultadoFarmacia(['MOSTRADOR'=>c(0)],$a,0)['obligatorio']===false,'Cero físico opcional');
ck(sucResultadoFarmacia(['MOSTRADOR'=>c(5)],$a,0)['estado']==='PENDIENTE','Hallazgo exige completar otras áreas');
ck(sucResultadoFarmacia(['MOSTRADOR'=>c(5),'PIQUEO'=>c(0),'ALMACEN'=>c(0)],$a,0)['dif']===5,'Hallazgo de cinco piezas');
ck(sucResultadoFarmacia(['MOSTRADOR'=>c(5,5),'PIQUEO'=>c(0),'ALMACEN'=>c(0)],$a,0)['dif']===0,'Hallazgo explicado por entrada');
ck(sucResultadoFarmacia(['MOSTRADOR'=>c(0,-1)],$a,0)['obligatorio']===true,'Movimiento activa conciliación');
ck(sucObligatorio(0,[],'BODEGA'),'Bodega conserva regla original');
ck(sucResultadoFarmacia([],$a,1)['obligatorio']===true,'Positivo continúa obligatorio');
echo "$n pruebas correctas\n";
