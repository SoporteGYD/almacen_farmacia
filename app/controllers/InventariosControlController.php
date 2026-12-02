<?php
require_once __DIR__.'/InventariosAreaController.php';
class InventariosControlController {
 private PDO $db;
 public function __construct(?PDO $db=null){$this->db=$db??(new Database())->connect();}
 private function q($sql,$args=[]){$s=$this->db->prepare($sql);$s->execute($args);return $s;}
 public function jornadas(){return $this->q('SELECT id,nombre,creado_en,cerrado_en FROM inventarios_jornadas ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);}
 public function jornada($id,$lock=false){$j=$this->q('SELECT * FROM inventarios_jornadas WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC);if(!$j)throw new DomainException('Jornada no encontrada.');return $j;}
 private static function key($r){return $r['producto_id'].':'.$r['rack'].':'.$r['nivel'].':'.$r['zona'];}
 public function live(){
  $raw=$this->q("SELECT p.id producto_id,p.codigo,p.descripcion,pe.ubicacion,pe.existencia,pe.updated_at FROM producto_existencias pe JOIN productos p ON p.id=pe.producto_id WHERE UPPER(TRIM(pe.sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') AND (p.estado=1 OR pe.existencia<>0)")->fetchAll(PDO::FETCH_ASSOC);
  $out=[];foreach($raw as $r){$m=[];if(preg_match('/^R(\d+)N(\d+)Z(\d+)(?:\s*-\s*.+)?$/i',trim($r['ubicacion']??''),$m)){[$r['rack'],$r['nivel'],$r['zona']]=[(int)$m[1],(int)$m[2],(int)$m[3]];}else{if(!(int)$r['existencia'])continue;[$r['rack'],$r['nivel'],$r['zona']]=[0,0,0];}
   $k=self::key($r);if(!isset($out[$k])){$out[$k]=$r;$out[$k]['existencia']=0;} $out[$k]['existencia']+=(int)$r['existencia'];$out[$k]['updated_at']=max($out[$k]['updated_at']??'', $r['updated_at']??'');
  }return $out;
 }
 public function crear($nombre,$u){$nombre=trim($nombre);if($nombre===''||strlen($nombre)>150)throw new DomainException('Nombre inválido.');$this->db->beginTransaction();try{$this->q('INSERT INTO inventarios_jornadas(nombre,usuario_id,usuario_nombre) VALUES(?,?,?)',[$nombre,$u['id'],$u['nombre']]);$id=(int)$this->db->lastInsertId();foreach($this->live() as $r)$this->q('INSERT INTO inventarios_jornada_alcance VALUES(?,?,?,?,?,?,?,?)',[$id,$r['producto_id'],$r['codigo'],$r['descripcion'],$r['rack'],$r['nivel'],$r['zona'],$r['existencia']]);$this->db->commit();return $id;}catch(Throwable $e){$this->db->rollBack();throw $e;}}
 public function resumen($id){$j=$this->jornada($id);if($j['cerrado_en'])return json_decode($j['resumen_json'],true,512,JSON_THROW_ON_ERROR);
  $live=$this->live();$scope=[];foreach($this->q('SELECT * FROM inventarios_jornada_alcance WHERE jornada_id=?',[$id])->fetchAll(PDO::FETCH_ASSOC) as $r)$scope[self::key($r)]=$r;
  // Incluye nuevas ubicaciones y productos detectados durante la jornada.
  foreach($live as $k=>$r)$scope[$k]=$r;
  $counts=$this->q("SELECT d.*,a.estado,a.conteo,a.id conteo_id,a.creado_en FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO' ORDER BY a.conteo DESC,a.id DESC",[$id])->fetchAll(PDO::FETCH_ASSOC);
  $chosen=[];foreach($counts as $r){$k=self::key($r);if(!isset($chosen[$k]))$chosen[$k]=$r;if(!isset($scope[$k]))$scope[$k]=$r;}
  // Los movimientos sin ubicación fiable se consideran pendientes de revisión, no se ajustan automáticamente.
  $moves=[];foreach($this->q("SELECT d.producto_id,d.ubicacion,m.created_at,m.fecha_cancelacion,m.folio,m.tipo_movimiento FROM movimiento_detalle d JOIN movimientos m ON m.id=d.movimiento_id WHERE m.almacen_id=1 AND (m.created_at>=? OR m.fecha_cancelacion>=?)",[$j['creado_en'],$j['creado_en']])->fetchAll(PDO::FETCH_ASSOC) as $m)$moves[$m['producto_id']][]=$m;
  $rows=[];$products=[];$racks=[];$capt=0;$final=0;$review=0;
  foreach($scope as $k=>$r){$c=$chosen[$k]??null;$l=$live[$k]??null;$system=(int)($l['existencia']??0);$physical=$c&&$c['fisico']!==null?(int)$c['fisico']:null;$counted=$physical!==null;$done=$counted&&$c['estado']==='FINALIZADO';$reason='';
   if(!$r['rack'])$reason='Sin ubicación válida';elseif($counted){$t=$c['contado_en']??null;if(!$t)$reason='Sin hora individual de captura';elseif(!$l||($l['updated_at']??'')>=$t||$system!==(int)$c['existencia'])$reason='Existencia modificada o ubicación retirada: verificar';foreach($moves[$r['producto_id']]??[] as $m){if(max($m['created_at']??'',$m['fecha_cancelacion']??'')>=$t && $t){$reason='Movimiento posterior o simultáneo: verificar';break;}}}
   $row=['producto_id'=>(int)$r['producto_id'],'codigo'=>$r['codigo'],'descripcion'=>$r['descripcion'],'rack'=>(int)$r['rack'],'nivel'=>(int)$r['nivel'],'zona'=>(int)$r['zona'],'sistema'=>$system,'fisico'=>$physical,'diferencia'=>$counted?$physical-$system:null,'finalizado'=>$done,'revision'=>$reason,'conteo_id'=>$c['conteo_id']??null,'contado_en'=>$c['contado_en']??null];$rows[]=$row;
   $capt+=(int)$counted;$final+=(int)$done;$review+=(int)($reason!=='');$pid=$row['producto_id'];if(!isset($products[$pid]))$products[$pid]=['codigo'=>$row['codigo'],'descripcion'=>$row['descripcion'],'sistema'=>0,'fisico'=>0,'total'=>0,'capturados'=>0,'finalizados'=>0,'revision'=>0,'distribucion'=>false,'filas'=>[]];$p=&$products[$pid];$p['sistema']+=$system;$p['fisico']+=$physical??0;$p['total']++;$p['capturados']+=(int)$counted;$p['finalizados']+=(int)$done;$p['revision']+=(int)($reason!=='');$p['distribucion']=$p['distribucion']||($counted&&$physical!==$system);$p['filas'][]=$row;unset($p);
   foreach(['total'=>1,'capturados'=>(int)$counted,'finalizados'=>(int)$done] as $f=>$v){$a=$row['rack'];$b=$row['nivel'];$z=$row['zona'];$racks[$a][$b][$z][$f]=($racks[$a][$b][$z][$f]??0)+$v;}
  }
  $states=['Cuadrado'=>0,'Diferencia de ubicación'=>0,'Faltante general'=>0,'Sobrante general'=>0,'Pendiente'=>0];foreach($products as &$p){$p['estado']='Pendiente';$p['diferencia']=null;if($p['finalizados']===$p['total']&&!$p['revision']){$d=$p['fisico']-$p['sistema'];$p['diferencia']=$d;$p['estado']=$d<0?'Faltante general':($d>0?'Sobrante general':($p['distribucion']?'Diferencia de ubicación':'Cuadrado'));}$states[$p['estado']]++;}unset($p);ksort($racks);return ['total'=>count($rows),'capturados'=>$capt,'finalizados'=>$final,'revision'=>$review,'productos'=>array_values($products),'estados'=>$states,'racks'=>$racks,'fecha'=>$this->q('SELECT NOW()')->fetchColumn()];
 }
 public function cerrar($id){$this->db->beginTransaction();try{$j=$this->jornada($id,true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');$s=$this->resumen($id);if(!$s['total']||$s['finalizados']!==$s['total']||$s['revision'])throw new DomainException('Hay ubicaciones pendientes o movimientos por verificar.');$this->q('UPDATE inventarios_jornadas SET cerrado_en=NOW(),resumen_json=? WHERE id=?',[json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);$this->db->commit();}catch(Throwable $e){$this->db->rollBack();throw $e;}}
}
