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
$base=row('000123','B',12)+['identidad'=>'COINCIDE','referencia'=>12,'producto_id'=>1];
check(InventariosSucExcel::coincidenciaValidable($base,$map,[],[1=>1]),'Validación masiva: coincidencia única');
check(InventariosSucExcel::coincidenciaValidable(array_replace($base,['referencia'=>0]),$map,[],[1=>1]),'Validación masiva: cero con coincidencia');
check(!InventariosSucExcel::coincidenciaValidable(array_replace($base,['referencia'=>null]),$map,[],[1=>1]),'Validación masiva: no convierte vacío');
check(!InventariosSucExcel::coincidenciaValidable($base,$map,['B'=>2],[1=>1]),'Validación masiva: barras compartidas');
check(!InventariosSucExcel::coincidenciaValidable($base,$map,[],[1=>2]),'Validación masiva: vínculo duplicado');
check(!InventariosSucExcel::coincidenciaValidable(array_replace($base,['barras'=>'D']),$map,[],[1=>1]),'Validación masiva: conflicto de códigos');
check(!InventariosSucExcel::coincidenciaValidable(array_replace($base,['identidad'=>'VINCULADO']),$map,[],[1=>1]),'Validación masiva: no revalida confirmados');
check(!InventariosSucExcel::coincidenciaValidable(array_replace($base,['articulo'=>'X','barras'=>'Z','producto_id'=>3]),$map,[],[3=>1]),'Validación masiva: maestro inactivo');
check(!InventariosSucExcel::coincidenciaValidable($base,$map,[],[2=>1]),'Validación masiva: vínculo no confirmado');
$ex=row('NUEVO','NB',5)+['identidad'=>'REVISAR','referencia'=>5,'producto_id'=>null,'candidatos'=>'[]','incidencia'=>'Sin coincidencia por código'];
check(InventariosSucExcel::exclusivoValidable($ex,$map,[]),'Exclusivos masivos: positivo sin coincidencia');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['referencia'=>null]),$map,[]),'Exclusivos masivos: referencia vacía');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['referencia'=>0]),$map,[]),'Exclusivos masivos: cero conserva su flujo');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['existencia_original'=>null]),$map,[]),'Exclusivos masivos: original vacío');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['identidad'=>'EXCLUIDO']),$map,[]),'Exclusivos masivos: no reabre descartados');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['identidad'=>'EXCLUSIVO']),$map,[]),'Exclusivos masivos: idempotencia');
check(!InventariosSucExcel::exclusivoValidable($ex,$map,['NB'=>2]),'Exclusivos masivos: barras compartidas');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['barras'=>'B']),$map,[]),'Exclusivos masivos: nueva coincidencia maestro');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['barras'=>'Z']),$map,[]),'Exclusivos masivos: maestro inactivo');
check(!InventariosSucExcel::exclusivoValidable(array_replace($ex,['incidencia'=>'Coincidencia ambigua']),$map,[]),'Exclusivos masivos: conflicto registrado');
check(InventariosSucExcel::exclusivoValidable(array_replace($ex,['barras'=>'','incidencia'=>'Sin coincidencia por código; Sin código de barras (usar artículo)']),$map,[]),'Exclusivos masivos: artículo único sin barras');
$empty=row('NUEVO','NB',null)+['identidad'=>'REVISAR','referencia'=>null,'producto_id'=>null,'candidatos'=>'[]','incidencia'=>'Sin coincidencia por código; Existencia vacía'];
check(InventariosSucExcel::vacioValidable($empty,$map,[],[])==='EXCLUSIVO','Vacíos: conserva artículo de sucursal');
$match=row('000123','B',null)+['identidad'=>'COINCIDE','referencia'=>null,'producto_id'=>1,'incidencia'=>'Existencia vacía'];
check(InventariosSucExcel::vacioValidable($match,$map,[],[1=>1])==='VINCULADO','Vacíos: confirma coincidencia única');
check(InventariosSucExcel::vacioValidable($empty,$map,['NB'=>2],[])===null,'Vacíos: bloquea barras compartidas');
check(InventariosSucExcel::vacioValidable($match,$map,[],[1=>2])===null,'Vacíos: bloquea vínculo duplicado');
check(InventariosSucExcel::vacioValidable(array_replace($match,['barras'=>'D']),$map,[],[1=>1])===null,'Vacíos: bloquea conflicto');
check(InventariosSucExcel::vacioValidable(array_replace($empty,['referencia'=>0]),$map,[],[])===null,'Vacíos: idempotencia');
check(InventariosSucExcel::vacioValidable(array_replace($empty,['referencia'=>5]),$map,[],[])===null,'Vacíos: respeta cantidad corregida');
check(InventariosSucExcel::vacioValidable(array_replace($empty,['existencia_original'=>0]),$map,[],[])===null,'Vacíos: no cambia cero explícito');
check(InventariosSucExcel::vacioValidable(array_replace($empty,['identidad'=>'EXCLUIDO']),$map,[],[])===null,'Vacíos: respeta descartados');
check(InventariosSucExcel::vacioValidable(array_replace($empty,['identidad'=>'EXCLUSIVO']),$map,[],[])==='EXCLUSIVO','Vacíos: conserva identidad ya resuelta');
check(InventariosSucExcel::vacioValidable(array_replace($match,['articulo'=>'X','barras'=>'Z','producto_id'=>3]),$map,[],[3=>1])===null,'Vacíos: bloquea maestro inactivo');
if(isset($argv[1])){if(str_ends_with(strtolower($argv[1]),'.xlsx')){$x=InventariosSucExcel::leer($argv[1]);$actual=$x['resumen'];}else{$source=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);$rows=[];foreach($source as $r)$rows[]=InventariosSucExcel::normalizar($r['v'],$r['fila']);$actual=InventariosSucExcel::resumen($rows);}
check($actual['filas']===4752&&$actual['positivos']===1640&&$actual['ceros']===3046&&$actual['vacios']===66&&$actual['piezas']===145570&&$actual['negativos']===0&&$actual['sin_barras']===10&&$actual['barras_duplicadas']===1,'Archivo de Toscana: 4,752 filas, 145,570 piezas y anomalías esperadas');echo InventariosSucExcel::json($actual).PHP_EOL;}
echo "$n pruebas correctas.\n";
