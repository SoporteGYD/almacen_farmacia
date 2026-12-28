<?php
/** Lectura estricta de la hoja CATALOGO; los datos originales se guardan sin reescribir el archivo. */
final class InventariosSucExcel {
 public const CAMPOS=['Almacen','DescripcionCategoria','Articulo','CodigoBarras','Nombre','ExistenciaActualRegular','TipoTienda'];
 public const OFICIAL=['DescripcionSubfamilia','DescripcionCategoria','CodigoBarras','Nombre','Actual','Descontinuado','Baja'];
 public const OFICIAL_ARTICULO=['DescripcionSubfamilia','DescripcionCategoria','Articulo','CodigoBarras','Nombre','Actual','Descontinuado','Baja'];
 public const OFICIAL_CORTO=['CodigoBarras','Nombre','Actual','Descontinuado','Baja'];
 public static function json($x):string{return json_encode($x,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);}
 public static function cantidad($v):?int{
  if($v===null||$v==='')return null;
  if(is_bool($v)||!is_numeric($v)||!is_finite((float)$v)||floor((float)$v)!==(float)$v||abs((float)$v)>999999999)throw new DomainException('Existencia no entera o fuera de rango.');
  return (int)$v;
 }
 public static function normalizar(array $r,int $fila):array{
  if(($r['formato']??null)==='OFICIAL_V15_1')return self::normalizarOficial($r,$fila);
  if(count($r)!==7)throw new DomainException("Fila $fila: estructura incorrecta.");
  foreach($r as $v)if(!is_scalar($v)&&$v!==null)throw new DomainException("Fila $fila: valor inválido.");
  $code=trim((string)$r[2]);$bar=trim((string)$r[3]);$desc=trim((string)$r[4]);$cat=trim((string)$r[1]);$alm=trim((string)$r[0]);
  if($alm===''||strlen($alm)>30||$code===''||$desc===''||strlen($code)>150||strlen($bar)>150||strlen($desc)>255||strlen($cat)>255)throw new DomainException("Fila $fila: almacén, artículo, nombre o longitud inválidos.");
  try{$q=self::cantidad($r[5]);}catch(DomainException $e){throw new DomainException("Fila $fila: ".$e->getMessage());}
  return ['fila'=>$fila,'articulo'=>$code,'barras'=>$bar,'descripcion'=>$desc,'categoria'=>$cat,'almacen'=>$alm,'existencia_original'=>$q,'raw'=>self::json($r)];
 }
 public static function normalizarOficial(array $raw,int $fila):array{
  $r=$raw['valores']??null;$alm=trim((string)($raw['almacen']??''));
  if(!is_array($r)||!in_array(count($r),[5,7,8],true)||array_keys($r)!==range(0,count($r)-1)||strlen($alm)>30)throw new DomainException("Fila $fila: formato oficial o almacén confirmado inválido.");
  foreach($r as $v)if(!is_scalar($v)&&$v!==null)throw new DomainException("Fila $fila: valor inválido.");
  $short=count($r)===5;if($short)$r=[null,null,...$r];$offset=count($r)===8?1:0;$bar=trim((string)$r[2+$offset]);$code=$offset?trim((string)$r[2]):$bar;if($code==='')$code=$bar;$desc=trim((string)$r[3+$offset]);$cat=trim((string)$r[1]);
  if($desc===''||strlen($desc)>255||strlen($bar)>150||strlen($code)>150||strlen($cat)>255||str_starts_with($bar,'SIN-BARRAS-FILA-')||str_starts_with($code,'SIN-BARRAS-FILA-'))throw new DomainException("Fila $fila: nombre o código inválido.");
  $flags=[];foreach([5+$offset,6+$offset] as $idx){$f=strtoupper(str_replace(['Í','í'],'I',trim((string)$r[$idx])));if(!in_array($f,['SI','NO'],true))throw new DomainException("Fila $fila: Baja y Descontinuado deben ser SI o NO.");$flags[]=$f;}
  try{$q=self::cantidad($r[4+$offset]);}catch(DomainException $e){throw new DomainException("Fila $fila: ".$e->getMessage());}
  $exclude=in_array('SI',$flags,true);
  if($exclude&&$q!==null&&$q!==0)throw new DomainException("Fila $fila ($bar): marcada de baja/descontinuada con existencia $q. Corrige el Excel; no se descartan piezas informadas.");
  return ['fila'=>$fila,'articulo'=>$code!==''?$code:'SIN-BARRAS-FILA-'.$fila,'barras'=>$bar,'descripcion'=>$desc,'categoria'=>$cat,'almacen'=>$alm,'existencia_original'=>$q,'raw'=>self::json($raw),'oficial'=>true,'excluir_oficial'=>$exclude,'descontinuado'=>$flags[0],'baja'=>$flags[1]];
 }
 /** Clasifica únicamente las filas operativas; las bajas no participan en coincidencias. */
 public static function clasificarOficial(array $rows,array $map,array $dup):array{
  $out=[];$links=[];
  foreach($rows as $r){$f=$r['fila'];
   if($r['excluir_oficial']){$out[$f]=['identidad'=>'EXCLUIDO','producto_id'=>null,'candidatos'=>[],'incidencia'=>'BAJA/DESCONTINUADO OFICIAL: Baja='.$r['baja'].'; Descontinuado='.$r['descontinuado'],'motivo'=>$r['descontinuado']==='NO'&&$r['baja']==='SI'?'Baja exclusiva de la sucursal importada; no modifica catálogo maestro ni otras sucursales.':'Descarte por estado oficial en esta importación; original conservado para auditoría.'];continue;}
   if($r['barras']===''&&str_starts_with($r['articulo'],'SIN-BARRAS-FILA-')){$out[$f]=['identidad'=>'REVISAR','producto_id'=>null,'candidatos'=>[],'incidencia'=>'Sin código de barras ni artículo de origen; identificar por descripción','motivo'=>null];continue;}
   $c=self::conciliar($r,$map,$dup);$c['motivo']=null;$out[$f]=$c;
   if($c['producto_id']!==null)$links[(int)$c['producto_id']]=($links[(int)$c['producto_id']]??0)+1;
  }
  foreach($rows as $r){$f=$r['fila'];$c=&$out[$f];$q=$r['existencia_original'];
   if($c['identidad']==='EXCLUIDO'||$q===null||$q<0||$r['barras']===''){unset($c);continue;}
   if($c['identidad']==='COINCIDE'&&($links[(int)$c['producto_id']]??0)===1){$c['identidad']='VINCULADO';$c['motivo']='Validación automática oficial: código único y maestro activo.';}
   elseif($c['identidad']==='REVISAR'&&$c['candidatos']===[]&&$c['incidencia']==='Sin coincidencia por código'){$c['identidad']='EXCLUSIVO';$c['motivo']='Validación automática oficial: código único del catálogo de sucursal sin coincidencia maestra.';}
   unset($c);
  }return $out;
 }
 public static function resumen(array $rows):array{
  $s=['filas'=>count($rows),'positivos'=>0,'ceros'=>0,'vacios'=>0,'negativos'=>0,'piezas'=>0,'sin_barras'=>0,'barras_duplicadas'=>0];$bc=[];$ctx=hash_init('sha256');
  foreach($rows as $r){$v=$r['existencia_original'];if($v===null)$s['vacios']++;else{$s['piezas']+=$v;$s[$v>0?'positivos':($v<0?'negativos':'ceros')]++;}if($r['barras']==='')$s['sin_barras']++;else $bc[$r['barras']]=($bc[$r['barras']]??0)+1;hash_update($ctx,$r['fila'].':'.$r['raw']."\n");}
  $s['barras_duplicadas']=count(array_filter($bc,fn($n)=>$n>1));$s['huella']=hash_final($ctx);
  if($rows&&($rows[0]['oficial']??false)){$s['formato']='OFICIAL_V15_1';$s['excluidos_oficial']=0;$s['excluidos_cero']=0;$s['excluidos_vacios']=0;$s['activos_oficial']=0;$s['activos_sin_barras']=0;$s['activos_vacios']=0;$activeBars=[];foreach($rows as $r){if($r['excluir_oficial']){$s['excluidos_oficial']++;$s[$r['existencia_original']===null?'excluidos_vacios':'excluidos_cero']++;}else{$s['activos_oficial']++;if($r['barras']==='')$s['activos_sin_barras']++;else $activeBars[$r['barras']]=($activeBars[$r['barras']]??0)+1;if($r['existencia_original']===null)$s['activos_vacios']++;}}$s['activos_barras_duplicadas']=count(array_filter($activeBars,fn($n)=>$n>1));}return $s;
 }
 /** Reconoce encabezados oficiales por nombre, no por posición. */
 public static function mapaEncabezados(array $headers):array{
  $aliases=['codigobarras'=>'CodigoBarras','codigodebarras'=>'CodigoBarras','nombre'=>'Nombre','descripcion'=>'Nombre','actual'=>'Actual','existencia'=>'Actual','descontinuado'=>'Descontinuado','baja'=>'Baja','articulo'=>'Articulo','descripcionsubfamilia'=>'DescripcionSubfamilia','descripcioncategoria'=>'DescripcionCategoria'];
  $map=[];foreach($headers as $col=>$value){$key=strtolower(preg_replace('/[^A-Za-z0-9]/','',strtr(trim((string)$value),['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U'])));if(!isset($aliases[$key]))continue;$name=$aliases[$key];if(isset($map[$name]))throw new DomainException('Encabezado duplicado o ambiguo: '.$name);$map[$name]=$col;}
  $missing=array_diff(self::OFICIAL_CORTO,array_keys($map));if($missing)throw new DomainException('Faltan encabezados obligatorios: '.implode(', ',$missing));return $map;
 }
 public static function leer(string $path,string $codigoConfirmado=''):array{
  require_once __DIR__.'/../../vendor/autoload.php';
  $reader=new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();$reader->setReadDataOnly(false);$reader->setReadEmptyCells(false);
  $names=$reader->listWorksheetNames($path);$name=in_array('CATALOGO',$names,true)?'CATALOGO':(count($names)===1?$names[0]:null);
  if($name===null)throw new DomainException('Selecciona un Excel con una sola hoja oficial o la hoja CATALOGO del formato anterior.');
  $reader->setLoadSheetsOnly([$name]);$book=$reader->load($path);
  try{$sheet=$book->getSheetByName($name);if(!$sheet)throw new DomainException('Hoja de inventario no encontrada.');
   $last=$sheet->getHighestDataRow();if($last>60001)throw new DomainException('Archivo demasiado grande (máximo 60,000 artículos).');
   $header=[];foreach(range('A','G') as $c)$header[]=trim((string)$sheet->getCell($c.'1')->getValue());$header8=$header;$header8[]=trim((string)$sheet->getCell('H1')->getValue());$withArticle=$header8===self::OFICIAL_ARTICULO;$short=array_slice($header,0,5)===self::OFICIAL_CORTO&&$header[5]===''&&$header[6]===''&&$header8[7]==='';$official=$short||$withArticle||($header===self::OFICIAL&&$header8[7]==='');$columns=$short?range('A','E'):($withArticle?range('A','H'):range('A','G'));
   $flex=false;$map=[];if($official&&\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn(1))>count($columns))$official=false;
   if(!$official&&($name!=='CATALOGO'||$header!==self::CAMPOS)){
    $headers=[];$max=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn(1));if($max>256)throw new DomainException('Demasiadas columnas en el encabezado.');
    for($ci=1;$ci<=$max;$ci++){$col=\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);$headers[$col]=$sheet->getCell($col.'1')->getValue();}
    $map=self::mapaEncabezados($headers);$flex=true;$official=true;$columns=array_values($map);
   }
   if(strlen(trim($codigoConfirmado))>30)throw new DomainException('Código WinCaja demasiado largo.');
   $rows=[];$seen=[];$alm=null;for($i=2;$i<=$last;$i++){$r=[];foreach($columns as $c){$cell=$sheet->getCell($c.$i);if(in_array($cell->getDataType(),['f','e'],true))throw new DomainException("Fila $i: no se aceptan fórmulas ni errores de celda; exporta valores desde WinCaja.");$v=$cell->getValue();if(in_array($c,$flex?array_values(array_intersect_key($map,array_flip(['CodigoBarras','Articulo']))):($short?['A']:($official&&!$withArticle?['C']:['C','D'])),true)&&$v!==null){if(is_numeric($v)&&!is_string($v)){if(abs((float)$v)>=1e15||floor((float)$v)!==(float)$v)throw new DomainException("Fila $i: código numérico de precisión insegura; exporta como texto.");$v=$cell->getFormattedValue();} $v=(string)$v;}$r[]=$v;}
    if(count(array_filter($r,fn($v)=>$v!==null&&$v!==''))===0)continue;
    $meta=[];if($flex){$byCol=array_combine($columns,$r);$fields=isset($map['Articulo'])?self::OFICIAL_ARTICULO:self::OFICIAL;$meta=['encabezados_origen'=>$headers,'valores_reconocidos'=>$byCol];$r=array_map(fn($field)=>isset($map[$field])?$byCol[$map[$field]]:null,$fields);}
    $row=self::normalizar($official?['formato'=>'OFICIAL_V15_1','almacen'=>trim($codigoConfirmado),'valores'=>$r]+$meta:$r,$i);
    if(!$official){if(isset($seen[$row['articulo']]))throw new DomainException("Artículo repetido {$row['articulo']} en filas {$seen[$row['articulo']]} y $i. Corrige el archivo de origen.");$seen[$row['articulo']]=$i;}
    $alm??=$row['almacen'];if($alm!==$row['almacen'])throw new DomainException('El archivo mezcla varios almacenes.');$rows[]=$row;
   }if(!$rows)throw new DomainException('La hoja no contiene registros.');return ['almacen'=>$alm,'rows'=>$rows,'resumen'=>self::resumen($rows),'oficial'=>$official];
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
 public static function vacioValidable(array $r,array $map,array $dup,array $links):?string{
  if($r['existencia_original']!==null||$r['referencia']!==null||!in_array($r['identidad'],['REVISAR','COINCIDE','EXCLUSIVO','VINCULADO'],true))return null;
  $c=self::conciliar($r,$map,$dup);
  if(in_array($r['identidad'],['COINCIDE','VINCULADO'],true)&&$r['producto_id']!==null&&$c['identidad']==='COINCIDE'&&(int)$c['producto_id']===(int)$r['producto_id']&&($links[(int)$r['producto_id']]??0)===1)return 'VINCULADO';
  if(in_array($r['identidad'],['REVISAR','EXCLUSIVO'],true)&&$r['producto_id']===null&&$c['candidatos']===[]&&in_array($c['incidencia'],['Sin coincidencia por código; Existencia vacía','Sin coincidencia por código; Sin código de barras (usar artículo); Existencia vacía'],true)&&in_array($r['incidencia'],['Sin coincidencia por código; Existencia vacía','Sin coincidencia por código; Sin código de barras (usar artículo); Existencia vacía'],true))return 'EXCLUSIVO';
  return null;
 }
 public static function exclusivoValidable(array $r,array $map,array $dup):bool{
  if($r['identidad']!=='REVISAR'||$r['producto_id']!==null||$r['referencia']===null||(int)$r['referencia']<=0||$r['existencia_original']===null||(int)$r['existencia_original']<=0||json_decode($r['candidatos'],true)!==[])return false;
  if(!in_array($r['incidencia'],['Sin coincidencia por código','Sin coincidencia por código; Sin código de barras (usar artículo)'],true))return false;
  $c=self::conciliar($r,$map,$dup);return $c['identidad']==='REVISAR'&&$c['candidatos']===[]&&in_array($c['incidencia'],['Sin coincidencia por código','Sin coincidencia por código; Sin código de barras (usar artículo)'],true);
 }
 public static function coincidenciaValidable(array $r,array $map,array $dup,array $links):bool{
  if($r['identidad']!=='COINCIDE'||$r['referencia']===null||(int)$r['referencia']<0||$r['producto_id']===null||($links[(int)$r['producto_id']]??0)!==1)return false;
  $c=self::conciliar($r,$map,$dup);return $c['identidad']==='COINCIDE'&&(int)$c['producto_id']===(int)$r['producto_id'];
 }
}
