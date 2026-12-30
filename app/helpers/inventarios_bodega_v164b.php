<?php
declare(strict_types=1);
require_once __DIR__.'/inventarios_bodega_v169.php';
/** V15.6.4B. Frozen, read-only warehouse contribution for NEW Hidalgo team journeys. */
function gyd164bQuery(PDO $db,string $sql,array $args=[]):PDOStatement{$s=$db->prepare($sql);$s->execute($args);return $s;}
function gyd164bMeta(PDO $db,int $j):?array{
 $r=gyd164bQuery($db,'SELECT h.* FROM gyd_v164b_hidalgo h JOIN inventarios_suc_jornadas j ON j.id=h.jornada_id AND j.sucursal_id=3 WHERE h.jornada_id=?',[$j])->fetch(PDO::FETCH_ASSOC);return $r?:null;
}
function gyd164bMap(PDO $db,int $j):array{return array_column(gyd164bQuery($db,'SELECT * FROM gyd_v164b_saldos WHERE jornada_id=? ORDER BY ref_id',[$j])->fetchAll(PDO::FETCH_ASSOC),null,'ref_id');}
function gyd164bStock(PDO $db):array{
 // Same Hidalgo source names used by the original Bodega import; no other branch.
 return gyd164bQuery($db,"SELECT e.producto_id,p.id catalogo_id,p.codigo,p.codigo_barras barras,p.descripcion,NOW() corte,COUNT(*) filas,SUM(e.existencia) total,MIN(e.existencia) minimo,SUM(CASE WHEN e.existencia IS NULL THEN 1 ELSE 0 END) nulos,GROUP_CONCAT(DISTINCT e.sucursal ORDER BY e.sucursal SEPARATOR ' | ') origenes FROM producto_existencias e LEFT JOIN productos p ON p.id=e.producto_id WHERE UPPER(TRIM(e.sucursal)) IN ('CD HIDALGO','CIUDAD HIDALGO') GROUP BY e.producto_id,p.id,p.codigo,p.codigo_barras,p.descripcion ORDER BY e.producto_id")->fetchAll(PDO::FETCH_ASSOC);
}
function gyd164bImportRows(PDO $db,int $j):array{return gyd164bQuery($db,'SELECT d.id ref_id,r.producto_id,r.articulo,r.barras,r.descripcion,r.referencia FROM inventarios_suc_detalle d JOIN inventarios_suc_importacion_detalle r ON r.id=d.referencia_id WHERE d.jornada_id=? ORDER BY d.id',[$j])->fetchAll(PDO::FETCH_ASSOC);}
function gyd164bInt(mixed $x,string $label):int{if(!is_int($x)&&(!is_string($x)||!preg_match('/^-?\d{1,15}(?:\.0+)?$/D',$x)))throw new DomainException('Cantidad no entera o fuera de rango: '.$label);if(abs((int)$x)>999999999999999)throw new DomainException('Cantidad fuera de rango: '.$label);return (int)$x;}
/** Exact validated catalog identity only. Never guess by name or silently drop positive stock. */
function gyd164bPlan(array $refs,array $stock):array{
 if(!$refs)throw new DomainException('No hay referencias WinCaja aprobadas para esta jornada.');
 if(!$stock)throw new DomainException('No hay registros de producto_existencias con sucursal CD HIDALGO / CIUDAD HIDALGO. No se puede asumir Bodega en cero.');
 $map=[];$ids=[];$issues=[];$pending167=[];$sourceRows=0;$sourcePieces=0;$origins=[];
 foreach($refs as $r){$id=(int)$r['ref_id'];if($id<=0||isset($map[$id]))throw new DomainException('Referencia WinCaja duplicada o inválida.');$pid=(int)($r['producto_id']??0);$g=gyd164bInt($r['referencia']??null,(string)$r['articulo']);$map[$id]=['ref_id'=>$id,'producto_id'=>$pid?:null,'wincaja'=>$g,'bodega'=>0,'codigo'=>(string)$r['articulo'],'barras'=>(string)($r['barras']??''),'descripcion'=>(string)$r['descripcion']];if($pid)$ids[$pid][]=$id;}
 $seen=[];foreach($stock as $s){$pid=(int)($s['producto_id']??0);$label=(string)($s['barras']?:($s['codigo']?:('#'.$pid)));$label.=' · '.(string)($s['descripcion']??'Sin catálogo');$sourceRows+=(int)$s['filas'];foreach(explode(' | ',(string)$s['origenes']) as $o)if($o!=='')$origins[$o]=true;
  if((int)$s['nulos']||$s['minimo']===null){$issues[]=$label.': existencia vacía en Bodega';continue;}
  $q=gyd164bInt($s['total'],$label);$min=gyd164bInt($s['minimo'],$label);if($q<0||$min<0){$issues[]=$label.': existencia negativa en Bodega';continue;}
  if($q===0)continue;$sourcePieces+=$q;
  if($pid<=0||(int)($s['catalogo_id']??0)!==$pid||isset($seen[$pid])){$issues[]=$label.': identidad de Bodega no válida';continue;}$seen[$pid]=true;
  if(count($ids[$pid]??[])!==1){
   $pending167[$pid]=[
    'producto_id'=>$pid,
    'codigo'=>(string)($s['codigo']??''),
    'barras'=>(string)($s['barras']??''),
    'descripcion'=>(string)$s['descripcion'],
    'piezas'=>$q
   ];
   continue;
  }
  $id=$ids[$pid][0];$map[$id]['bodega']=$q;
 }
 if($issues)throw new DomainException('Precarga detenida: '.count($issues).' producto(s) requieren revisar identidad o saldo. '.implode(' | ',array_slice($issues,0,12)).(count($issues)>12?' | Se muestran los primeros 12.':''));
 if($sourceRows<1||!$origins)throw new DomainException('No se confirmó un origen de Bodega válido.');
 if(array_sum(array_column($map,'bodega'))+array_sum(array_column($pending167,'piezas'))!==$sourcePieces)throw new DomainException('Las piezas de Bodega no coinciden con la precarga preparada.');
 $originList=array_keys($origins);sort($originList,SORT_STRING);$fingerprint=hash('sha256',json_encode([$map,$originList,$sourceRows,$pending167],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));return ['map'=>$map,'incidencias'=>$pending167,'huella'=>$fingerprint,'corte_bodega'=>$stock[0]['corte']??null,'origen'=>implode(' | ',$originList),'filas'=>$sourceRows,'piezas'=>$sourcePieces,'referencias'=>count($map),'con_bodega'=>count(array_filter($map,fn($x)=>$x['bodega']>0)),'wincaja'=>array_sum(array_column($map,'wincaja')),'negativos'=>count(array_filter($map,fn($x)=>$x['bodega']>$x['wincaja']))];
}
/** Do not overwrite the original WinCaja import; compare Farmacia against the residual. */
function gyd164bRows(array $rows,array $map,array $meta):array{
 foreach($rows as &$r){$id=(int)$r['ref_id'];$m=$map[$id]??null;
  if($m===null&&($r['hallazgo_estado']??null)===null)throw new DomainException('Referencia sin precarga congelada. Ref. #'.$id.'. No se puede recalcular el corte.');
  $original=$m===null?($r['referencia']===null?null:(int)$r['referencia']):(int)$m['wincaja'];
  if($m!==null&&($r['referencia']===null||(int)$r['referencia']!==$original))throw new DomainException('La referencia original cambió después de congelar Bodega. Ref. #'.$id.'.');
  $b=(int)($m['bodega']??0);$r['referencia_general']=$original;$r['bodega_precargada']=$b;$r['referencia']=$original===null?null:$original-$b;$r['precarga_hidalgo']=true;$r['corte_bodega']=$meta['corte_bodega'];$r['corte_wincaja']=$meta['corte_wincaja'];
 }unset($r);return $rows;
}
function gyd164bApply(PDO $db,int $j,array $rows):array{$m=gyd164bMeta($db,$j);return $m?gyd169Official($db,$j,gyd164bRows($rows,gyd164bMap($db,$j),$m)):(gyd164bTuxtla($db,$j)?gyd164bTuxtlaRows($rows):$rows);}

function gyd164bTuxtla(PDO $db,int $j):?array{$r=gyd164bQuery($db,'SELECT t.* FROM gyd_v164b_tuxtla t JOIN inventarios_suc_jornadas j ON j.id=t.jornada_id AND j.sucursal_id=4 WHERE t.jornada_id=?',[$j])->fetch(PDO::FETCH_ASSOC);return $r?:null;}
function gyd164bTuxtlaRows(array $rows):array{foreach($rows as &$r)$r['tuxtla_fisico_general']=true;unset($r);return $rows;}
