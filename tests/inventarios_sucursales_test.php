<?php
require_once __DIR__.'/../app/helpers/inventarios_suc_excel.php';
$n=0;function check($ok,$msg){global $n;if(!$ok)throw new RuntimeException('FALLÓ: '.$msg);echo 'OK: '.$msg.PHP_EOL;$n++;}
function row($code,$bar,$qty,$n=2){return InventariosSucExcel::normalizar([5,'CAT',$code,$bar,'PRODUCTO',$qty,5],$n);}
check(row('000123','000123',0)['articulo']==='000123','Ceros iniciales conservados');
check(row('A','',null)['existencia_original']===null,'Vacío no se convierte en cero');
check(row('A','',0)['existencia_original']===0,'Cero explícito conservado');
try{row('A','',1.5);$bad=false;}catch(DomainException $e){$bad=true;}check($bad,'Rechaza existencias fraccionarias');
$map=InventariosSucExcel::mapa([['id'=>1,'codigo'=>'000123','codigo_barras'=>'B','descripcion'=>'P','estado'=>1],['id'=>2,'codigo'=>'C','codigo_barras'=>'D','descripcion'=>'Q','estado'=>1],['id'=>3,'codigo'=>'X','codigo_barras'=>'Z','descripcion'=>'Q','estado'=>0]]);
check(InventariosSucExcel::conciliar(row('000123','B',12),$map,[])['producto_id']===1,'Coincidencia única');
check(InventariosSucExcel::conciliar(row('000123','D',12),$map,[])['identidad']==='REVISAR','Códigos en conflicto');
check(InventariosSucExcel::conciliar(row('NEW','',12),$map,[])['identidad']==='REVISAR','Producto desconocido');
check(InventariosSucExcel::conciliar(row('000123','B',12),$map,['B'=>2])['identidad']==='REVISAR','Código compartido');
check(InventariosSucExcel::conciliar(row('X','Z',12),$map,[])['identidad']==='REVISAR','Producto maestro inactivo');
$a=InventariosSucExcel::resumen([row('A','B',0),row('C','B',null,3),row('D','',12,4)]);check($a['filas']===3&&$a['ceros']===1&&$a['vacios']===1&&$a['positivos']===1&&$a['piezas']===12&&$a['sin_barras']===1&&$a['barras_duplicadas']===1,'Totales y anomalías');
$b=InventariosSucExcel::resumen([row('A','B',1),row('C','B',null,3),row('D','',11,4)]);check($a['piezas']===$b['piezas']&&$a['huella']!==$b['huella'],'Detecta cambios compensados de cantidades');
if(isset($argv[1])){if(str_ends_with(strtolower($argv[1]),'.xlsx')){$x=InventariosSucExcel::leer($argv[1]);$actual=$x['resumen'];}else{$source=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);$rows=[];foreach($source as $r)$rows[]=InventariosSucExcel::normalizar($r['v'],$r['fila']);$actual=InventariosSucExcel::resumen($rows);}
check($actual['filas']===4752&&$actual['positivos']===1640&&$actual['ceros']===3046&&$actual['vacios']===66&&$actual['piezas']===145570&&$actual['negativos']===0&&$actual['sin_barras']===10&&$actual['barras_duplicadas']===1,'Archivo de Toscana: 4,752 filas, 145,570 piezas y anomalías esperadas');echo InventariosSucExcel::json($actual).PHP_EOL;}
echo "$n pruebas correctas.\n";
