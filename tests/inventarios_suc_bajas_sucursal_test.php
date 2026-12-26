<?php
declare(strict_types=1);
require_once __DIR__.'/../app/helpers/inventarios_suc_excel.php';
$n=0;function ok(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException('FALLO: '.$m);$n++;echo "OK: $m\n";}
function f(int $i,string $bar,?int $qty,string $des='NO',string $baja='NO'):array{return InventariosSucExcel::normalizar(['formato'=>'OFICIAL_V15_1','almacen'=>'HID','valores'=>['SUB','CAT',$bar,'PRODUCTO '.$i,$qty,$des,$baja]],$i);}
$rows=[f(2,'000123',0,'SI'),f(3,'X',null,'NO','SI'),f(4,'000123',5),f(5,'NEW',3),f(6,'',2),f(7,'VAC',null),f(8,'DUP',1),f(9,'DUP',2),f(10,'INACT',1),f(11,'CERO',0),f(12,'ALT',2),f(13,'ALT2',3)];
$map=InventariosSucExcel::mapa([['id'=>1,'codigo'=>'000123','codigo_barras'=>'000123','descripcion'=>'P','estado'=>1],['id'=>2,'codigo'=>'INACT','codigo_barras'=>'INACT','descripcion'=>'P','estado'=>0],['id'=>3,'codigo'=>'ALT','codigo_barras'=>'ALT2','descripcion'=>'P','estado'=>1]]);
$c=InventariosSucExcel::clasificarOficial($rows,$map,['DUP'=>2]);
ok($c[2]['identidad']==='EXCLUIDO'&&$c[3]['identidad']==='EXCLUIDO','Baja o descontinuado, cero o vacío, descartados');
ok($c[4]['identidad']==='VINCULADO'&&$c[4]['producto_id']===1,'Código activo no afectado por fila descartada');
ok($c[5]['identidad']==='EXCLUSIVO'&&$c[11]['identidad']==='EXCLUSIVO','Códigos únicos sin maestro se conservan');
ok($c[6]['identidad']==='REVISAR'&&$rows[4]['barras']===''&&$rows[4]['articulo']==='SIN-BARRAS-FILA-6','Sin barras: identificador interno, revisión obligatoria');
ok($c[7]['identidad']==='REVISAR'&&$rows[5]['existencia_original']===null,'Vacío activo sin confirmar');
ok($c[8]['identidad']==='REVISAR'&&$c[9]['identidad']==='REVISAR','Duplicados activos se revisan');
ok($c[10]['identidad']==='REVISAR','Maestro inactivo se revisa');
ok($c[12]['identidad']==='COINCIDE'&&$c[13]['identidad']==='COINCIDE','Dos códigos vinculados al mismo maestro no se aprueban automáticamente');
$r=InventariosSucExcel::resumen($rows);$round=array_map(fn($x)=>InventariosSucExcel::normalizar(json_decode($x['raw'],true,512,JSON_THROW_ON_ERROR),$x['fila']),$rows);ok($r===InventariosSucExcel::resumen($round),'Huella y resumen reproducibles desde datos originales');
ok($r['excluidos_oficial']===2&&$r['activos_oficial']===10&&$r['excluidos_vacios']===1&&$r['activos_vacios']===1,'Resumen operativo correcto');
foreach([['SI','NO',1],['NO','SI',-1],['NO','?',0]] as [$d,$b,$q]){try{f(20,'Z',$q,$d,$b);$bad=false;}catch(DomainException $e){$bad=true;}ok($bad,'Estado contradictorio o desconocido no se descarta silenciosamente');}
// Cada llamada representa una referencia independiente de una sucursal.
$hid=f(2,'000123',0,'NO','SI');$tap=$hid;$tap=InventariosSucExcel::normalizar(['formato'=>'OFICIAL_V15_1','almacen'=>'TAP','valores'=>['SUB','CAT','000123','PRODUCTO 2',50,'NO','NO']],2);
$ch=InventariosSucExcel::clasificarOficial([$hid],$map,[]);$ct=InventariosSucExcel::clasificarOficial([$tap],$map,[]);
ok($ch[2]['identidad']==='EXCLUIDO'&&$ch[2]['producto_id']===null&&str_contains($ch[2]['motivo'],'sucursal importada'),'Baja local Hidalgo, sin vínculo maestro');
ok($ct[2]['identidad']==='VINCULADO'&&$ct[2]['producto_id']===1&&$tap['existencia_original']===50,'Mismo código activo Tapachula después de baja Hidalgo');
ok(InventariosSucExcel::clasificarOficial([$tap],$map,[])===$ct,'La clasificación no conserva estado global de bajas');
if(isset($argv[1])){
 if(str_ends_with(strtolower($argv[1]),'.xlsx')){$res=InventariosSucExcel::leer($argv[1],$argv[2]??'HID');$data=$res['rows'];}
 else{$raw=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);$data=array_map(fn($x)=>InventariosSucExcel::normalizar(['formato'=>'OFICIAL_V15_1','almacen'=>'HID','valores'=>$x['valores']],$x['fila']),$raw);}
 $summary=InventariosSucExcel::resumen($data);echo InventariosSucExcel::json($summary)."\n";
 $b=[];foreach($data as $x)if(!$x['excluir_oficial']&&$x['barras']!=='')$b[$x['barras']]=($b[$x['barras']]??0)+1;
 $class=InventariosSucExcel::clasificarOficial($data,[],array_filter($b,fn($v)=>$v>1));$counts=array_count_values(array_column($class,'identidad'));
 echo InventariosSucExcel::json($counts)." (prueba con catálogo maestro vacío)\n";
 ok($summary['filas']===4765&&$summary['excluidos_oficial']===2311&&$summary['activos_oficial']===2454&&$summary['piezas']===1064643&&$summary['activos_sin_barras']===8&&$summary['activos_vacios']===308,'Archivo oficial Hidalgo: filas, piezas y excepciones esperadas');
 ok(($counts['EXCLUIDO']??0)===2311,'Clasificación del archivo oficial');
 ok($summary===InventariosSucExcel::resumen(array_map(fn($x)=>InventariosSucExcel::normalizar(json_decode($x['raw'],true,512,JSON_THROW_ON_ERROR),$x['fila']),$data)),'Integridad de las 4765 filas originales');
}
echo "$n pruebas correctas.\n";
