<?php
require_once __DIR__.'/../app/helpers/inventarios_suc_general.php';
$n=0;function fc($ok,$name){global $n;if(!$ok)throw new RuntimeException($name);echo "OK $name\n";$n++;}function falla(callable $fn,string $name){try{$fn();}catch(DomainException $e){fc(true,$name);return;}fc(false,$name);}
function cc($f,$net=0,$r=0,$v=1){return ['fisico'=>$f,'neto'=>$net,'revisiones'=>$r,'version'=>$v,'usuario_nombre'=>'Usuario','contado_en'=>'2026-12-22 11:00:00'];}
$abiertas=array_fill_keys(SUC_FARMACIA_AREAS,null);$cerradas=array_fill_keys(SUC_FARMACIA_AREAS,'2026-12-22 12:00:00');
$x=sucResultadoCiego(['MOSTRADOR'=>cc(5),'PIQUEO'=>cc(7),'ALMACEN'=>cc(8)],$abiertas,20);fc($x['fisico']===20&&$x['dif']===null&&$x['pendientes']===3,'Las tres áreas abiertas conservan diferencia preliminar');
fc(sucResultadoCiego(['MOSTRADOR'=>cc(5)],$abiertas,20)['estado']==='PENDIENTE','No clasificar faltantes durante conteo');
fc(sucResultadoCiego(['MOSTRADOR'=>cc(5)],$abiertas,20)['dif_preliminar']===-15,'Total parcial visible únicamente en concentrado');
fc(sucResultadoCiego(['MOSTRADOR'=>cc(5)],$cerradas,20)['dif']===-15,'Área cerrada sin captura equivale a cero');
fc(sucResultadoCiego([],$cerradas,20)['dif']===-20,'Sin hallazgos y áreas cerradas: faltante completo');
fc(sucResultadoCiego([],$cerradas,0)['estado']==='CUADRADO','Cero sin hallazgo cuadra tras cierre');
fc(sucResultadoCiego(['PIQUEO'=>cc(9)],$cerradas,0)['dif']===9,'Sobrante de referencia cero');
fc(sucResultadoCiego(['PIQUEO'=>cc(9,9)],$cerradas,0)['dif']===0,'Entrada documentada explica hallazgo');
fc(sucResultadoCiego(['PIQUEO'=>cc(9,-1)],$cerradas,10)['dif']===0,'Salida documentada normaliza al corte');
fc(sucResultadoCiego(['MOSTRADOR'=>cc(3),'PIQUEO'=>cc(4),'ALMACEN'=>cc(5),'BODEGA'=>cc(100)],$cerradas,12)['fisico']===12,'Bodega no se suma a farmacia');
$parcial=$cerradas;$parcial['PIQUEO']=null;fc(sucResultadoCiego(['MOSTRADOR'=>cc(3)],$parcial,3)['dif']===null,'Reapertura invalida diferencia definitiva');
fc(sucCantidadCiega(null,0,'nuevo',5,'')===5,'Captura inicial');
fc(sucCantidadCiega(cc(5),1,'sumar',3,'')===8,'Suma explícita');
fc(sucCantidadCiega(cc(5),1,'reemplazar',2,'Recuento confirmado')===2,'Corrección explícita');
fc(sucCantidadCiega(cc(5),1,'reemplazar',0,'Captura equivocada')===0,'Corrección a cero');
falla(fn()=>sucCantidadCiega(cc(5),0,'sumar',3,''),'Versión desactualizada bloquea doble suma');
falla(fn()=>sucCantidadCiega(cc(5),1,'nuevo',3,''),'Duplicado exige decisión');
falla(fn()=>sucCantidadCiega(cc(5),1,'reemplazar',2,''),'Corrección sin motivo bloqueada');
falla(fn()=>sucCantidadCiega(null,0,'nuevo',0,''),'Cero inicial no obligatorio');
falla(fn()=>sucCantidadCiega(cc(999999999),1,'sumar',1,''),'Evita desbordamiento físico');
falla(fn()=>sucCantidadCiega(null,0,'nuevo',-1,''),'Rechaza negativo');
$r=['ref_id'=>1000000000001,'articulo'=>'000123','barras'=>'000123','descripcion'=>'Producto','referencia'=>42,'dif'=>-37,'hallazgo_estado'=>'PENDIENTE','motivo'=>'privado'];$pub=sucCiegoPublico($r,cc(5,8));fc(array_keys($pub)===['id','codigo','barras','descripcion','fisico','version','usuario','fecha'],'Lista blanca no revela referencia, neto, diferencia ni identidad');fc($pub['id']==='1000000000001'&&$pub['codigo']==='000123','Identificadores y códigos conservados como texto');fc(sucCiegoPublico($r,null)['fisico']===null,'No confunde sin captura con cero');fc(!sucFarmaciaArea('BODEGA')&&sucFarmaciaArea('ALMACEN'),'Bodega excluida del flujo ciego');
echo "$n pruebas correctas.\n";
