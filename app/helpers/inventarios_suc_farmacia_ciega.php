<?php
require_once __DIR__.'/inventarios_bodega_v164b.php';
/** Farmacia: las áreas son sectores físicos, NO ubicaciones de catálogo. */
const SUC_FARMACIA_AREAS = ['MOSTRADOR','PIQUEO','ALMACEN'];
const SUC_HALLAZGO_ID_BASE = 1000000000000;
function sucFarmaciaArea(string $a):bool{return in_array($a,SUC_FARMACIA_AREAS,true);}
function sucResultadoCiego(array $cs,array $cierres,int $ref,array $areas=SUC_FARMACIA_AREAS):array{
 $fisico=0;$neto=0;$revisiones=0;$pend=0;
 foreach($areas as $a){$c=$cs[$a]??null;if($c){$fisico+=(int)$c['fisico'];$neto+=(int)$c['neto'];$revisiones+=(int)$c['revisiones'];}if(empty($cierres[$a]))$pend++;}
 $pre=$fisico-$neto-$ref;$dif=$pend?null:$pre;
 if($pend&&$ref===0&&$fisico===0&&$neto===0&&!$cs)return ['fisico'=>0,'neto'=>0,'pendientes'=>0,'dif'=>null,'dif_preliminar'=>0,'revisiones'=>0,'obligatorio'=>false,'estado'=>'CERO SIN HALLAZGO'];
 return ['fisico'=>$fisico,'neto'=>$neto,'pendientes'=>$pend,'dif'=>$dif,'dif_preliminar'=>$pre,'revisiones'=>$revisiones,'obligatorio'=>$ref!==0||$fisico!==0||$neto!==0,'estado'=>$pend?'PENDIENTE':($dif===0?'CUADRADO':'POR VERIFICAR')];
}
/** La versión evita sobrescrituras y dobles sumas por reintento. */
function sucCantidadCiega(?array $old,int $version,string $mode,int $qty,string $note):int{
 if($qty<0||$qty>999999999)throw new DomainException('Cantidad física fuera de rango.');
 if($version!==(int)($old['version']??0))throw new DomainException('La captura cambió. Busca el producto nuevamente y comprueba el total antes de repetir.');
 if(!$old){if($mode!=='nuevo'||$qty===0)throw new DomainException('Captura las piezas encontradas (mayor que cero).');return $qty;}
 if($mode==='sumar'){if(!$qty)throw new DomainException('Indica las nuevas piezas encontradas.');$total=(int)$old['fisico']+$qty;}
 elseif($mode==='reemplazar'){if(strlen(trim($note))<8)throw new DomainException('Explica la corrección en al menos 8 caracteres.');$total=$qty;}
 else throw new DomainException('El producto ya fue contado. Elige sumar o corregir.');
 if($total>999999999)throw new DomainException('Total físico fuera de rango.');return $total;
}
function sucCiegoPublico(array $r,?array $c):array{
 // Lista explícita de datos permitidos; nunca referencia, neto, diferencia, ni notas administrativas.
 return ['id'=>(string)$r['ref_id'],'codigo'=>(string)$r['articulo'],'barras'=>(string)$r['barras'],'descripcion'=>(string)$r['descripcion'],'fisico'=>$c?(int)$c['fisico']:null,'version'=>$c?(int)$c['version']:0,'usuario'=>$c?(string)$c['usuario_nombre']:'','fecha'=>$c?(string)$c['contado_en']:''];
}
function sucPuedeRecontar(array $r):bool{return $r['referencia']!==null&&in_array($r['estado'],['PENDIENTE','POR VERIFICAR'],true)&&($r['dif']??$r['dif_preliminar']??0)<0;}
trait InventariosSucFarmaciaCiega {
 private function exigirFarmacia(string $a):void{if(!sucFarmaciaArea($a))throw new DomainException('Área de farmacia inválida.');}
 public function misAreasFarmacia():array{
  $sql='SELECT a.area,a.cerrado_en,j.id jornada_id,j.nombre,b.nombre sucursal,j.cerrado_en jornada_cerrada FROM inventarios_suc_areas a JOIN inventarios_suc_jornadas j ON j.id=a.jornada_id JOIN inventarios_sucursales b ON b.id=j.sucursal_id';
  $args=[];if(!$this->admin()){$sql.=' JOIN inventarios_suc_equipos e ON e.jornada_id=a.jornada_id AND e.area=a.area WHERE e.usuario_id=?';$args[]=$this->u['id'];}else{$sql.=' WHERE 1=1';}
  return $this->q($sql.' AND j.cancelado_en IS NULL ORDER BY j.creado_en DESC,b.nombre,a.area',$args)->fetchAll();
 }
 public function comprobarArea(int $j,string $a):array{return $this->area($j,$a);}
 private function farmaciaReferencias(int $j):array{
  $rs=$this->q("SELECT d.id ref_id,r.articulo,r.barras,r.descripcion,'' ubicacion,r.referencia,r.producto_id,i.corte,NULL hallazgo_estado,NULL hallazgo_motivo FROM inventarios_suc_detalle d JOIN inventarios_suc_importacion_detalle r ON r.id=d.referencia_id JOIN inventarios_suc_importaciones i ON i.id=r.importacion_id WHERE d.jornada_id=? ORDER BY r.descripcion,r.id",[$j])->fetchAll();
  foreach($rs as $r)if((int)$r['ref_id']>=SUC_HALLAZGO_ID_BASE)throw new DomainException('Rango de identificadores de farmacia incompatible.');
  $hs=$this->q("SELECT h.id ref_id,h.codigo articulo,h.codigo barras,h.descripcion,'' ubicacion,CASE WHEN h.estado='CONFIRMADO' THEN h.referencia_confirmada ELSE NULL END referencia,NULL producto_id,i.corte,h.estado hallazgo_estado,h.motivo hallazgo_motivo FROM inventarios_suc_farmacia_hallazgos h JOIN inventarios_suc_jornadas j ON j.id=h.jornada_id JOIN inventarios_suc_importaciones i ON i.id=j.importacion_id WHERE h.jornada_id=? AND h.estado IN ('PENDIENTE','CONFIRMADO') ORDER BY h.descripcion,h.id",[$j])->fetchAll();
  return gyd164bApply($this->db,$j,array_merge($rs,$hs));
 }
 private function farmaciaCapturas(int $j,string $a):array{return array_column($this->q('SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND area=?',[$j,$a])->fetchAll(),null,'ref_id');}
 public function buscarCiego(int $j,string $a,string $term):array{
  $this->exigirFarmacia($a);$this->area($j,$a);$this->jornada($j);$term=trim($term);if(strlen($term)<2||strlen($term)>150)return ['exactos'=>0,'productos'=>[]];
  $exact=[];$partial=[];foreach($this->farmaciaReferencias($j) as $r){if($term===$r['articulo']||($r['barras']!==''&&$term===$r['barras']))$exact[]=$r;elseif(stripos($r['articulo'].' '.$r['barras'].' '.$r['descripcion'],$term)!==false)$partial[]=$r;}
  $cs=$this->farmaciaCapturas($j,$a);$out=[];foreach(array_slice(array_merge($exact,$partial),0,35) as $r)$out[]=sucCiegoPublico($r,$cs[$r['ref_id']]??null);
  return ['exactos'=>count($exact),'productos'=>$out];
 }
 public function estadoCiego(int $j,string $a,int $page=1):array{
  $this->exigirFarmacia($a);$ar=$this->area($j,$a);$jj=$this->jornada($j);$refs=array_column($this->farmaciaReferencias($j),null,'ref_id');$rows=[];$piezas=0;
  foreach($this->farmaciaCapturas($j,$a) as $id=>$c)if(isset($refs[$id])){$rows[]=sucCiegoPublico($refs[$id],$c);$piezas+=(int)$c['fisico'];}
  usort($rows,fn($x,$y)=>strcmp($y['fecha'],$x['fecha'])?:strcmp($x['codigo'],$y['codigo']));$page=max(1,min($page,max(1,(int)ceil(count($rows)/40))));
  return ['cerrado'=>!empty($ar['cerrado_en'])||!empty($jj['cerrado_en']),'productos'=>count($rows),'piezas'=>$piezas,'pagina'=>$page,'paginas'=>max(1,(int)ceil(count($rows)/40)),'capturas'=>array_slice($rows,($page-1)*40,40)];
 }
 private function escribirCiego(int $j,string $a,int $ref,array $v):array{
  $old=$this->q('SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND area=? AND ref_id=? FOR UPDATE',[$j,$a,$ref])->fetch()?:null;
  $qty=InventariosSucExcel::cantidad($v['fisico']??null);$note=trim((string)($v['nota']??''));$mode=(string)($v['modo']??'');$version=filter_var($v['version']??null,FILTER_VALIDATE_INT);
  if($qty===null||$version===false||strlen($note)>2000)throw new DomainException('Cantidad, versión u observación inválida.');$total=sucCantidadCiega($old,$version,$mode,$qty,$note);
  $this->q("INSERT INTO inventarios_suc_area_capturas(jornada_id,area,ref_id,fisico,neto,ubicacion,nota,usuario_nombre,contado_en) VALUES(?,?,?,?,0,'',?,?,NOW()) ON DUPLICATE KEY UPDATE fisico=VALUES(fisico),neto=0,ubicacion='',nota=VALUES(nota),usuario_nombre=VALUES(usuario_nombre),contado_en=NOW(),version=version+1,revisiones=revisiones+1",[$j,$a,$ref,$total,$note,$this->u['nombre']]);
  $this->q("DELETE FROM inventarios_suc_resultados WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id=?",[$j,$ref]);
  $this->audit(null,$j,'CAPTURA_CIEGA_FARMACIA',['area'=>$a,'ref'=>$ref,'modo'=>$mode,'cantidad_operacion'=>$qty,'antes'=>$old,'fisico'=>$total,'nota'=>$note,'neto_requiere_revision'=>!empty($old['neto'])]);
  return $this->q('SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND area=? AND ref_id=?',[$j,$a,$ref])->fetch();
 }
 public function guardarCiego(int $j,string $a,int $ref,array $v):array{
  $this->exigirFarmacia($a);return $this->txCaptura(function()use($j,$a,$ref,$v){$this->activa($j);$ar=$this->area($j,$a,true);if($ar['cerrado_en'])throw new DomainException('El área está cerrada. Solicita reapertura al administrador.');$refs=array_column($this->farmaciaReferencias($j),null,'ref_id');if(!isset($refs[$ref]))throw new DomainException('Producto no disponible en esta jornada.');return sucCiegoPublico($refs[$ref],$this->escribirCiego($j,$a,$ref,$v));});
 }
 public function nuevoHallazgoCiego(int $j,string $a,array $v):array{
  $this->exigirFarmacia($a);return $this->txCaptura(function()use($j,$a,$v){$this->activa($j);$ar=$this->area($j,$a,true);if($ar['cerrado_en'])throw new DomainException('Área cerrada.');
   $code=trim((string)($v['codigo']??''));$desc=trim((string)($v['descripcion']??''));if(strlen($code)<2||strlen($code)>150||strlen($desc)<3||strlen($desc)>255)throw new DomainException('Escribe el código completo y descripción del producto encontrado.');
   foreach($this->farmaciaReferencias($j) as $r)if(strcasecmp($r['articulo'],$code)===0||strcasecmp($r['barras'],$code)===0)throw new DomainException('El código ya está registrado. Búscalo para continuar el conteo.');
   if($this->q('SELECT id FROM inventarios_suc_farmacia_hallazgos WHERE jornada_id=? AND codigo=?',[$j,$code])->fetchColumn())throw new DomainException('El código ya fue identificado. Consulta al administrador.');
   $this->q('INSERT INTO inventarios_suc_farmacia_hallazgos(jornada_id,codigo,descripcion,creado_por) VALUES(?,?,?,?)',[$j,$code,$desc,$this->u['nombre']]);$id=(int)$this->db->lastInsertId();if($id<SUC_HALLAZGO_ID_BASE)throw new DomainException('Migración de hallazgos incorrecta.');
   $this->audit(null,$j,'HALLAZGO_FARMACIA_NUEVO',['ref'=>$id,'area'=>$a,'codigo'=>$code,'descripcion'=>$desc]);
   $c=$this->escribirCiego($j,$a,$id,['fisico'=>$v['fisico']??null,'nota'=>$v['nota']??'','version'=>0,'modo'=>'nuevo']);return sucCiegoPublico(['ref_id'=>$id,'articulo'=>$code,'barras'=>$code,'descripcion'=>$desc],$c);
  });
 }
 public function reabrirFarmacia(int $j,string $a,string $mot):void{
  $this->exigirAdmin();$this->exigirFarmacia($a);$mot=trim($mot);if(strlen($mot)<8||strlen($mot)>2000)throw new DomainException('Explica el motivo de reapertura.');$this->tx(function()use($j,$a,$mot){$this->activa($j);$r=$this->area($j,$a,true);if(!$r['cerrado_en'])throw new DomainException('Área ya abierta.');$this->q('UPDATE inventarios_suc_areas SET cerrado_en=NULL,cerrado_por=NULL WHERE jornada_id=? AND area=?',[$j,$a]);$this->q("DELETE FROM inventarios_suc_resultados WHERE jornada_id=? AND tipo='FARMACIA'",[$j]);$this->audit(null,$j,'REABRIR_FARMACIA',['area'=>$a,'antes'=>$r,'motivo'=>$mot]);});
 }
 public function ajustarFarmacia(int $j,int $ref,array $v):void{
  $this->exigirAdmin();$this->tx(function()use($j,$ref,$v){$this->activa($j);$a=(string)($v['area']??'');$this->exigirFarmacia($a);$ar=$this->area($j,$a,true);if(!$ar['cerrado_en'])throw new DomainException('Finaliza el área antes de conciliar sus movimientos.');
   $r=array_column($this->farmaciaReferencias($j),null,'ref_id')[$ref]??null;if(!$r||$r['referencia']===null)throw new DomainException('Identifica primero el producto.');
   $old=$this->q('SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND area=? AND ref_id=? FOR UPDATE',[$j,$a,$ref])->fetch()?:null;if((int)($old['version']??0)!==(int)($v['version']??-1))throw new DomainException('La captura cambió. Actualiza.');
   $net=InventariosSucExcel::cantidad($v['neto']??null);$mot=trim((string)($v['motivo']??''));if($net===null||strlen($mot)<8||strlen($mot)>4000)throw new DomainException('Indica el neto y documenta folios, fechas y movimientos.');
   if($old)$this->q('UPDATE inventarios_suc_area_capturas SET neto=?,nota=?,version=version+1 WHERE id=?',[$net,$mot,$old['id']]);else $this->q("INSERT INTO inventarios_suc_area_capturas(jornada_id,area,ref_id,fisico,neto,ubicacion,nota,usuario_nombre,contado_en) VALUES(?,?,?,0,?,'',?,?,?)",[$j,$a,$ref,$net,$mot,$this->u['nombre'],$ar['cerrado_en']]);
   $this->q("DELETE FROM inventarios_suc_resultados WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id=?",[$j,$ref]);$this->audit(null,$j,'MOVIMIENTO_FARMACIA',['area'=>$a,'ref'=>$ref,'antes'=>$old,'neto'=>$net,'evidencia'=>$mot]);
  });
 }
 /** Revisión dirigida; no reabre el área ni modifica existencias del ERP. */
 public function pendientesReconteo(int $j,string $a):array{
  $this->exigirFarmacia($a);$ar=$this->area($j,$a);if(!$ar['cerrado_en']||$this->jornada($j)['cerrado_en'])return [];
  $out=[];foreach($this->concentradoInterno($j,'FARMACIA') as $r){if(!sucPuedeRecontar($r))continue;$c=$r['capturas'][$a]??null;$out[]=['ref_id'=>$r['ref_id'],'articulo'=>$r['articulo'],'descripcion'=>$r['descripcion'],'fisico'=>(int)($c['fisico']??0),'conteo_etapa'=>$r['conteo_etapa'],'huella'=>$r['huella'],'puede_confirmar'=>$r['dif']!==null];}return $out;
 }
 public function reconteoFarmacia(int $j,int $ref,array $v):void{
  $this->tx(function()use($j,$ref,$v){$this->activa($j);$a=(string)($v['area']??'');$this->exigirFarmacia($a);$ar=$this->area($j,$a,true);if(!$ar['cerrado_en'])throw new DomainException('Finaliza el primer conteo del área.');
   $r=array_column($this->concentradoInterno($j,'FARMACIA'),null,'ref_id')[$ref]??null;
   if(!$r||!sucPuedeRecontar($r)||!hash_equals($r['huella'],(string)($v['huella']??'')))throw new DomainException('Producto actualizado o sin faltante pendiente. Actualiza la lista.');
   $stage=(int)$r['conteo_etapa'];$mode=(string)($v['decision']??'');$mot=trim((string)($v['motivo']??''));if(strlen($mot)<8||strlen($mot)>1000)throw new DomainException('Documenta la revisión (8 a 1000 caracteres).');
   if($mode==='faltante'){
    if($r['dif']===null||$r['dif']>=0)throw new DomainException('Confirma el faltante solo cuando las tres áreas estén cerradas.');
    $this->q('INSERT INTO inventarios_suc_resultados VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE motivo=VALUES(motivo),huella=VALUES(huella)',[$j,'FARMACIA',$ref,'FALTANTE DEFINITIVO EN CONTEO '.$stage.' · '.$mot,$r['huella']]);
    $this->audit(null,$j,'CONFIRMAR_FALTANTE_V9',['ref'=>$ref,'conteo'=>$stage,'area'=>$a,'diferencia'=>$r['dif'],'motivo'=>$mot]);return;
   }
   if($mode!=='contar'||$stage>=3||(int)($v['conteo']??0)!==$stage+1)throw new DomainException('Conteo no disponible.');
   $qty=InventariosSucExcel::cantidad($v['fisico']??null);if($qty===null||$qty<0||$qty>999999999)throw new DomainException('Cantidad inválida.');
   $old=$r['capturas'][$a]??null;$net=(int)($old['neto']??0);$stage++;
   $this->q("INSERT INTO inventarios_suc_area_capturas(jornada_id,area,ref_id,fisico,neto,ubicacion,nota,usuario_nombre,contado_en) VALUES(?,?,?,?,?,'',?,?,NOW()) ON DUPLICATE KEY UPDATE fisico=VALUES(fisico),nota=VALUES(nota),usuario_nombre=VALUES(usuario_nombre),contado_en=NOW(),version=version+1,revisiones=revisiones+1",[$j,$a,$ref,$qty,$net,'CONTEO '.$stage.' · '.$mot,$this->u['nombre']]);
   $this->q("DELETE FROM inventarios_suc_resultados WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id=?",[$j,$ref]);
   $after=array_column($this->q('SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND ref_id=? AND area IN (?,?,?)',[$j,$ref,...SUC_FARMACIA_AREAS])->fetchAll(),null,'area');$cs=[];foreach(SUC_FARMACIA_AREAS as $fa)if(isset($after[$fa]))$cs[$fa]=$after[$fa];
   $this->audit(null,$j,'RECONTEO_FARMACIA_V9',['ref'=>$ref,'conteo'=>$stage,'area'=>$a,'antes'=>$old,'fisico'=>$qty,'motivo'=>$mot,'captura_hash'=>hash('sha256',InventariosSucExcel::json($cs))]);
  });
 }
 public function identificarHallazgo(int $j,int $ref,array $v):void{
  $this->exigirAdmin();$this->tx(function()use($j,$ref,$v){$this->activa($j);$h=$this->q("SELECT * FROM inventarios_suc_farmacia_hallazgos WHERE jornada_id=? AND id=? AND estado='PENDIENTE' FOR UPDATE",[$j,$ref])->fetch();if(!$h)throw new DomainException('Hallazgo pendiente no disponible.');$mot=trim((string)($v['motivo']??''));if(strlen($mot)<8||strlen($mot)>4000||($v['confirmar']??'')!=='1')throw new DomainException('Documenta la identificación y confirma.');
   $mode=(string)($v['modo']??'');if($mode==='confirmar'){
    // Si coincide con algún registro excluido del Excel, no inventar una referencia cero.
    $jj=$this->jornada($j);if($this->q('SELECT id FROM inventarios_suc_importacion_detalle WHERE importacion_id=? AND (articulo=? OR barras=?) LIMIT 1',[$jj['importacion_id'],$h['codigo'],$h['codigo']])->fetchColumn())throw new DomainException('El código existe en el Excel original. Comprueba su identidad y alcance antes de confirmar.');
    $this->q("UPDATE inventarios_suc_farmacia_hallazgos SET estado='CONFIRMADO',referencia_confirmada=0,motivo=?,resuelto_por=?,resuelto_en=NOW() WHERE id=?",[$mot,$this->u['nombre'],$ref]);
   }elseif($mode==='reincorporar'){
    $jj=$this->jornada($j);$rr=$this->q('SELECT * FROM inventarios_suc_importacion_detalle WHERE importacion_id=? AND (articulo=? OR barras=?)',[$jj['importacion_id'],$h['codigo'],$h['codigo']])->fetchAll();$refVer=InventariosSucExcel::cantidad($v['referencia_verificada']??null);
    if(count($rr)!==1||$rr[0]['identidad']!=='EXCLUIDO'||$refVer===null||$refVer<0)throw new DomainException('Solo se reincorpora un artículo descartado inequívoco con referencia comprobada.');
    if($rr[0]['referencia']!==null&&(int)$rr[0]['referencia']!==$refVer)throw new DomainException('La cantidad comprobada debe coincidir con la referencia descartada. Si no coincide, revisa el corte antes de continuar.');
    $this->q("UPDATE inventarios_suc_farmacia_hallazgos SET estado='CONFIRMADO',referencia_confirmada=?,motivo=?,resuelto_por=?,resuelto_en=NOW() WHERE id=?",[$refVer,$mot,$this->u['nombre'],$ref]);$this->audit(null,$j,'REINCORPORAR_EXCLUIDO',['hallazgo'=>$ref,'fila_original'=>$rr[0]['id'],'referencia'=>$refVer,'motivo'=>$mot]);
   }elseif($mode==='anular'){
    if($this->q("SELECT id FROM inventarios_suc_area_capturas WHERE jornada_id=? AND ref_id=? AND area IN ('MOSTRADOR','PIQUEO','ALMACEN') AND (fisico<>0 OR neto<>0) LIMIT 1",[$j,$ref])->fetchColumn())throw new DomainException('Primero corrige a cero todas las capturas equivocadas; no se eliminan piezas.');
    $this->q("UPDATE inventarios_suc_farmacia_hallazgos SET estado='ANULADO',motivo=?,resuelto_por=?,resuelto_en=NOW() WHERE id=?",[$mot,$this->u['nombre'],$ref]);
   }elseif($mode==='vincular'){
    $target=trim((string)($v['codigo_destino']??''));if($target==='')throw new DomainException('Escribe el código exacto de destino.');$matches=[];foreach($this->farmaciaReferencias($j) as $r)if((int)$r['ref_id']<SUC_HALLAZGO_ID_BASE&&($r['articulo']===$target||$r['barras']===$target))$matches[]=$r;if(count($matches)!==1)throw new DomainException('El destino debe identificar un solo artículo aprobado.');$dst=(int)$matches[0]['ref_id'];
    foreach(SUC_FARMACIA_AREAS as $a){$src=$this->q('SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND area=? AND ref_id=? FOR UPDATE',[$j,$a,$ref])->fetch();if(!$src)continue;$old=$this->q('SELECT * FROM inventarios_suc_area_capturas WHERE jornada_id=? AND area=? AND ref_id=? FOR UPDATE',[$j,$a,$dst])->fetch();$f=(int)$src['fisico']+(int)($old['fisico']??0);if($f>999999999)throw new DomainException('Total físico fuera de rango.');
     if($old)$this->q('UPDATE inventarios_suc_area_capturas SET fisico=?,neto=0,nota=?,version=version+1,revisiones=revisiones+1 WHERE id=?',[$f,$mot,$old['id']]);else $this->q('UPDATE inventarios_suc_area_capturas SET ref_id=?,neto=0,nota=?,version=version+1 WHERE id=?',[$dst,$mot,$src['id']]);if($old)$this->q('DELETE FROM inventarios_suc_area_capturas WHERE id=?',[$src['id']]);$this->audit(null,$j,'VINCULAR_HALLAZGO_AREA',['area'=>$a,'origen'=>$src,'destino_antes'=>$old,'destino'=>$dst,'fisico'=>$f,'motivo'=>$mot]);
    }
    $this->q("DELETE FROM inventarios_suc_resultados WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id IN (?,?)",[$j,$ref,$dst]);$this->q("UPDATE inventarios_suc_farmacia_hallazgos SET estado='VINCULADO',ref_destino=?,motivo=?,resuelto_por=?,resuelto_en=NOW() WHERE id=?",[$dst,$mot,$this->u['nombre'],$ref]);
   }else throw new DomainException('Acción de identificación inválida.');
   $this->audit(null,$j,'IDENTIFICAR_HALLAZGO',['ref'=>$ref,'antes'=>$h,'modo'=>$mode,'motivo'=>$mot,'destino'=>$dst??null]);
  });
 }
}
