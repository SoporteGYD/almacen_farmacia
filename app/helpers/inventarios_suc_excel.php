<?php
/** Lectura estricta de la hoja CATALOGO; los datos originales se guardan sin reescribir el archivo. */
final class InventariosSucExcel {
 public const CAMPOS=['Almacen','DescripcionCategoria','Articulo','CodigoBarras','Nombre','ExistenciaActualRegular','TipoTienda'];
 public static function json($x):string{return json_encode($x,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);}
 public static function cantidad($v):?int{
  if($v===null||$v==='')return null;
  if(is_bool($v)||!is_numeric($v)||!is_finite((float)$v)||floor((float)$v)!==(float)$v||abs((float)$v)>999999999)throw new DomainException('Existencia no entera o fuera de rango.');
  return (int)$v;
 }
 public static function normalizar(array $r,int $fila):array{
  if(count($r)!==7)throw new DomainException("Fila $fila: estructura incorrecta.");
  foreach($r as $v)if(!is_scalar($v)&&$v!==null)throw new DomainException("Fila $fila: valor inválido.");
  $code=trim((string)$r[2]);$bar=trim((string)$r[3]);$desc=trim((string)$r[4]);$cat=trim((string)$r[1]);$alm=trim((string)$r[0]);
  if($alm===''||strlen($alm)>30||$code===''||$desc===''||strlen($code)>150||strlen($bar)>150||strlen($desc)>255||strlen($cat)>255)throw new DomainException("Fila $fila: almacén, artículo, nombre o longitud inválidos.");
  try{$q=self::cantidad($r[5]);}catch(DomainException $e){throw new DomainException("Fila $fila: ".$e->getMessage());}
  return ['fila'=>$fila,'articulo'=>$code,'barras'=>$bar,'descripcion'=>$desc,'categoria'=>$cat,'almacen'=>$alm,'existencia_original'=>$q,'raw'=>self::json($r)];
 }
 public static function resumen(array $rows):array{
  $s=['filas'=>count($rows),'positivos'=>0,'ceros'=>0,'vacios'=>0,'negativos'=>0,'piezas'=>0,'sin_barras'=>0,'barras_duplicadas'=>0];$bc=[];$ctx=hash_init('sha256');
  foreach($rows as $r){$v=$r['existencia_original'];if($v===null)$s['vacios']++;else{$s['piezas']+=$v;$s[$v>0?'positivos':($v<0?'negativos':'ceros')]++;}if($r['barras']==='')$s['sin_barras']++;else $bc[$r['barras']]=($bc[$r['barras']]??0)+1;hash_update($ctx,$r['fila'].':'.$r['raw']."\n");}
  $s['barras_duplicadas']=count(array_filter($bc,fn($n)=>$n>1));$s['huella']=hash_final($ctx);return $s;
 }
 public static function leer(string $path):array{
  require_once __DIR__.'/../../vendor/autoload.php';
  $reader=new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();$reader->setReadDataOnly(false);$reader->setLoadSheetsOnly(['CATALOGO']);
  $book=$reader->load($path);
  try{$sheet=$book->getSheetByName('CATALOGO');if(!$sheet)throw new DomainException('No se encontró la hoja CATALOGO.');
   $last=$sheet->getHighestDataRow();if($last>60001)throw new DomainException('Archivo demasiado grande (máximo 60,000 artículos).');
   $header=[];foreach(range('A','G') as $c)$header[]=trim((string)$sheet->getCell($c.'1')->getValue());if($header!==self::CAMPOS)throw new DomainException('Encabezados de CATALOGO distintos del formato WinCaja esperado.');
   $rows=[];$seen=[];$alm=null;for($i=2;$i<=$last;$i++){$r=[];foreach(range('A','G') as $c){$cell=$sheet->getCell($c.$i);if($cell->getDataType()==='f')throw new DomainException("Fila $i: no se aceptan fórmulas; exporta valores desde WinCaja.");$v=$cell->getValue();if(in_array($c,['C','D'],true)&&$v!==null){if(is_numeric($v)&&!is_string($v)){if(abs((float)$v)>=1e15)throw new DomainException("Fila $i: código numérico de precisión insegura; exporta como texto.");$v=$cell->getFormattedValue();} $v=(string)$v;}$r[]=$v;}
    if(count(array_filter($r,fn($v)=>$v!==null&&$v!==''))===0)continue;
    $row=self::normalizar($r,$i);if(isset($seen[$row['articulo']]))throw new DomainException("Artículo repetido {$row['articulo']} en filas {$seen[$row['articulo']]} y $i. Corrige el archivo de origen.");$seen[$row['articulo']]=$i;
    $alm??=$row['almacen'];if($alm!==$row['almacen'])throw new DomainException('El archivo mezcla varios almacenes.');$rows[]=$row;
   }if(!$rows)throw new DomainException('CATALOGO no contiene registros.');return ['almacen'=>$alm,'rows'=>$rows,'resumen'=>self::resumen($rows)];
  }finally{$book->disconnectWorksheets();}
 }
 public static function mapa(array $catalogo):array{$m=[];foreach($catalogo as $p)foreach(['codigo','codigo_barras'] as $k){$c=trim((string)($p[$k]??''));if($c!=='')$m[$c][(int)$p['id']]=$p;}return $m;}
 public static function conciliar(array $r,array $map,array $duplicados):array{
  $matches=($map[$r['articulo']]??[])+($map[$r['barras']]??[]);$ids=array_keys($matches);$duplicate=$r['barras']!==''&&isset($duplicados[$r['barras']]);$issues=[];
  if(!$ids)$issues[]='Sin coincidencia por código';elseif(count($ids)>1)$issues[]='Coincidencia ambigua';
  if($duplicate)$issues[]='Código de barras compartido';if($r['barras']==='')$issues[]='Sin código de barras (usar artículo)';
  if(count($ids)===1&&(int)($matches[$ids[0]]['estado']??1)!==1)$issues[]='Producto maestro inactivo';
  if($r['existencia_original']===null)$issues[]='Existencia vacía';elseif($r['existencia_original']<0)$issues[]='Existencia negativa';
  $ok=count($ids)===1&&!$duplicate&&(int)($matches[$ids[0]]['estado']??1)===1;
  return ['identidad'=>$ok?'COINCIDE':'REVISAR','producto_id'=>$ok?$ids[0]:null,'candidatos'=>array_values($matches),'incidencia'=>implode('; ',$issues)];
 }
}
