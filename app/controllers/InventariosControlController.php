<?php
require_once __DIR__.'/InventariosAreaController.php';
require_once __DIR__.'/../helpers/inventarios_audit.php';
require_once __DIR__.'/../helpers/inventarios_movimientos.php';
require_once __DIR__.'/../helpers/inventarios_reconteos.php';
class InventariosControlController {
 private PDO $db;
 public function __construct(?PDO $db=null){$this->db=$db??(new Database())->connect();}
 private function q($sql,$args=[]){$s=$this->db->prepare($sql);$s->execute($args);return $s;}
 public function jornadas(){return $this->q("SELECT id,nombre,creado_en,cerrado_en,fusionada_en_id, CASE WHEN JSON_VALID(resumen_json) THEN JSON_EXTRACT(resumen_json,'$.cancelada') ELSE NULL END cancelada FROM inventarios_jornadas ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);}
 public function bitacoraJornadas(array $u): array {
  $this->permisoCierre($u);
  return $this->q("SELECT id,nombre,creado_en,cerrado_en,usuario_nombre,fusionada_en_id,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_UNQUOTE(JSON_EXTRACT(resumen_json,'$.cancelada')) END cancelada,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_UNQUOTE(JSON_EXTRACT(resumen_json,'$.cierre.usuario_nombre')) END cierre_nombre,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_UNQUOTE(JSON_EXTRACT(resumen_json,'$.cierre.rol')) END cierre_rol,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_UNQUOTE(JSON_EXTRACT(resumen_json,'$.total')) END total,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_UNQUOTE(JSON_EXTRACT(resumen_json,'$.capturados')) END capturados,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_UNQUOTE(JSON_EXTRACT(resumen_json,'$.finalizados')) END finalizados,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_UNQUOTE(JSON_EXTRACT(resumen_json,'$.revision')) END revision,
    CASE WHEN JSON_VALID(resumen_json) THEN JSON_CONTAINS_PATH(resumen_json,'all','$.productos','$.racks','$.total') ELSE 0 END tiene_resumen
    FROM inventarios_jornadas WHERE cerrado_en IS NOT NULL ORDER BY creado_en DESC,id DESC")->fetchAll(PDO::FETCH_ASSOC);
 }
 public function jornada($id,$lock=false){$j=$this->q('SELECT * FROM inventarios_jornadas WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC);if(!$j)throw new DomainException('Jornada no encontrada.');return $j;}
 private static function key($r){return $r['producto_id'].':'.$r['rack'].':'.$r['nivel'].':'.$r['zona'];}
 public function live(){
  $raw=$this->q("SELECT p.id producto_id,p.codigo,p.descripcion,pe.ubicacion,pe.existencia,pe.updated_at FROM producto_existencias pe JOIN productos p ON p.id=pe.producto_id WHERE UPPER(TRIM(pe.sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') AND (p.estado=1 OR pe.existencia<>0)")->fetchAll(PDO::FETCH_ASSOC);
  $out=[];foreach($raw as $r){$m=[];if(preg_match('/^R(\d+)N(\d+)Z(\d+)(?:\s*-\s*.+)?$/i',trim($r['ubicacion']??''),$m)){[$r['rack'],$r['nivel'],$r['zona']]=[(int)$m[1],(int)$m[2],(int)$m[3]];}else{if(!(int)$r['existencia'])continue;[$r['rack'],$r['nivel'],$r['zona']]=[0,0,0];}
   $k=self::key($r);if(!isset($out[$k])){$out[$k]=$r;$out[$k]['existencia']=0;} $out[$k]['existencia']+=(int)$r['existencia'];$out[$k]['updated_at']=max($out[$k]['updated_at']??'', $r['updated_at']??'');
  }return $out;
 }
 public function crear($nombre,$u){
  $nombre=trim($nombre);if($nombre===''||strlen($nombre)>150)throw new DomainException('Nombre inválido.');
  if((int)$this->q("SELECT GET_LOCK(CONCAT(DATABASE(),':inventarios_jornada'),5)")->fetchColumn()!==1)throw new DomainException('Otro usuario está creando una jornada. Intenta de nuevo.');
  try{$this->db->beginTransaction();$active=$this->q('SELECT id FROM inventarios_jornadas WHERE cerrado_en IS NULL ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);if($active)throw new DomainException('Ya existe una jornada activa. Ambos deben usar la misma. Si hay varias, un administrador puede reunirlas.');
   $this->q('INSERT INTO inventarios_jornadas(nombre,usuario_id,usuario_nombre) VALUES(?,?,?)',[$nombre,$u['id'],$u['nombre']]);$id=(int)$this->db->lastInsertId();foreach($this->live() as $r)$this->q('INSERT INTO inventarios_jornada_alcance VALUES(?,?,?,?,?,?,?,?)',[$id,$r['producto_id'],$r['codigo'],$r['descripcion'],$r['rack'],$r['nivel'],$r['zona'],$r['existencia']]);auditInventarios($this->db,$u,'Control','CREAR_JORNADA','inventario_jornada',$id,'Creó la jornada '.$nombre,null,['nombre'=>$nombre]);$this->db->commit();return $id;
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}finally{$this->q("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':inventarios_jornada'))");}
 }
 public function fusionar(int $origen,int $destino,array $u): void {
  if(($u['rol']??'')!=='ADMINISTRADOR')throw new DomainException('Solo el administrador puede reunir jornadas.');if(!$origen||!$destino||$origen===$destino)throw new DomainException('Selecciona dos jornadas distintas.');
  $this->db->beginTransaction();try{
   $ids=[$origen,$destino];sort($ids);foreach($ids as $id){$j=$this->jornada($id,true);if($j['cerrado_en'])throw new DomainException('Ambas jornadas deben estar activas.');}
   // Refuse existing overlaps, including a whole level versus a zone. No data is silently discarded.
   $conf=$this->q("SELECT a.id a,b.id b FROM inventarios_area a JOIN inventarios_area b ON a.almacen_id=b.almacen_id AND a.rack=b.rack AND a.nivel=b.nivel AND a.conteo=b.conteo AND (a.zona=0 OR b.zona=0 OR a.zona=b.zona) WHERE a.jornada_id=? AND b.jornada_id=? AND a.estado<>'CANCELADO' AND b.estado<>'CANCELADO' LIMIT 1 FOR UPDATE",[$origen,$destino])->fetch(PDO::FETCH_ASSOC);
   if($conf)throw new DomainException('No se reunieron las jornadas: los conteos #'.$conf['a'].' y #'.$conf['b'].' se superponen. Revisa ambos antes de cancelar un duplicado.');
   $busy=$this->q("SELECT d.id FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id IN (?,?) AND a.estado='EN_PROCESO' AND d.reserva_hasta>NOW() LIMIT 1 FOR UPDATE",[$origen,$destino])->fetchColumn();if($busy)throw new DomainException('Hay productos reservados. Pide a ambos usuarios guardar y liberar antes de reunir.');
   $this->q('INSERT IGNORE INTO inventarios_jornada_alcance(jornada_id,producto_id,codigo,descripcion,rack,nivel,zona,existencia) SELECT ?,producto_id,codigo,descripcion,rack,nivel,zona,existencia FROM inventarios_jornada_alcance WHERE jornada_id=?',[$destino,$origen]);
   $moved=$this->q('SELECT id FROM inventarios_area WHERE jornada_id=? ORDER BY id FOR UPDATE',[$origen])->fetchAll(PDO::FETCH_COLUMN);
   $this->q('UPDATE inventarios_area SET jornada_id=?,version=version+1 WHERE jornada_id=?',[$destino,$origen]);
   $this->q('UPDATE inventarios_jornadas SET cerrado_en=NOW(),fusionada_en_id=? WHERE id=?',[$destino,$origen]);
   auditInventarios($this->db,$u,'Control','REUNIR_JORNADAS','inventario_jornada',$destino,'Reunió jornadas #'.$origen.' y #'.$destino,['origen'=>$origen],['destino'=>$destino,'conteos'=>$moved]);$this->db->commit();
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function adminConteos(int $id,array $u): array {
  $this->soloAdmin($u);return $this->q("SELECT a.id,a.rack,a.nivel,a.zona,a.conteo,a.estado,a.usuario_nombre,(SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id) total,(SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id AND d.fisico IS NOT NULL) capturados FROM inventarios_area a WHERE a.jornada_id=? ORDER BY a.rack,a.nivel,a.zona,a.conteo,a.id",[$id])->fetchAll(PDO::FETCH_ASSOC);
 }
 private function permisoCierre(array $u): void {if(!(($u['rol']??'')==='ADMINISTRADOR'||(($u['rol']??'')==='INVENTARIOS'&&(int)($u['almacen_id']??0)===1)))throw new DomainException('Acceso denegado.');}
 private function soloAdmin(array $u): void {if(($u['rol']??'')!=='ADMINISTRADOR')throw new DomainException('Acción exclusiva del administrador.');}
 public function administrar(string $accion,int $id,int $conteo,string $motivo,array $u): void {
  $this->soloAdmin($u);$motivo=trim($motivo);if($motivo===''||strlen($motivo)>500)throw new DomainException('Indica un motivo de hasta 500 caracteres.');
  $this->db->beginTransaction();try{
   $j=$this->jornada($id,true);if($j['cerrado_en'])throw new DomainException('Solo se administran jornadas activas.');
   $counts=$this->q('SELECT id,estado FROM inventarios_area WHERE jornada_id=? ORDER BY id FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
   if($accion==='eliminar_jornada'){
    if($counts)throw new DomainException('La jornada tiene conteos. Cancélala para conservar su historial.');
    if($this->q('SELECT id FROM inventarios_jornadas WHERE fusionada_en_id=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn())throw new DomainException('La jornada tiene referencias históricas. Cancélala.');
    $this->q('DELETE FROM inventarios_jornada_alcance WHERE jornada_id=?',[$id]);$this->q('DELETE FROM inventarios_jornadas WHERE id=?',[$id]);
   }elseif($accion==='cancelar_jornada'||$accion==='cancelar_duplicado'){
    $target=null;foreach($counts as $c)if((int)$c['id']===$conteo)$target=$c;
    if($accion==='cancelar_duplicado'&&(!$target||$target['estado']==='CANCELADO'))throw new DomainException('Conteo no válido.');
    $busy=$this->q("SELECT d.id FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.estado='EN_PROCESO' AND d.reserva_hasta>NOW() LIMIT 1 FOR UPDATE",[$id])->fetchColumn();if($busy)throw new DomainException('Hay capturas reservadas. Pide a los trabajadores guardar y liberar antes de continuar.');
    if($accion==='cancelar_jornada'){
     $snapshot=$this->resumen($id);$snapshot['cancelada']=true;$snapshot['motivo_cancelacion']=$motivo;
     $this->q('UPDATE inventarios_jornadas SET cerrado_en=NOW(),resumen_json=? WHERE id=?',[json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
     $ids=array_column(array_filter($counts,fn($c)=>$c['estado']==='EN_PROCESO'),'id');
    }else{
     if($this->q("SELECT id FROM inventarios_area WHERE padre_id=? AND estado<>'CANCELADO' LIMIT 1 FOR UPDATE",[$conteo])->fetchColumn())throw new DomainException('Este conteo tiene reconteos vinculados. Revisa primero esos registros.');$ids=[$conteo];
    }
    foreach($ids as $cid){$this->q("UPDATE inventarios_area SET estado='CANCELADO',version=version+1,actualizado_en=NOW() WHERE id=?",[$cid]);$this->q('UPDATE inventarios_area_detalle SET reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE inventario_id=?',[$cid]);$this->q('INSERT INTO inventarios_area_bitacora(inventario_id,usuario_id,usuario_nombre,accion,creado_en) VALUES(?,?,?,?,NOW())',[$cid,$u['id'],$u['nombre'],'CANCELAR_ADMIN']);}
   }else throw new DomainException('Acción inválida.');
   auditInventarios($this->db,$u,'Control',strtoupper($accion),'inventario_jornada',$id,'Administración de jornada #'.$id,['nombre'=>$j['nombre']],['motivo'=>$motivo,'conteo_id'=>$conteo,'accion'=>$accion]);$this->db->commit();
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function renombrar(int $id,string $nombre,array $u): void {
  $this->soloAdmin($u);$nombre=trim($nombre);if($nombre===''||strlen($nombre)>150)throw new DomainException('Nombre inválido.');$this->db->beginTransaction();try{$j=$this->jornada($id,true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');$this->q('UPDATE inventarios_jornadas SET nombre=? WHERE id=?',[$nombre,$id]);auditInventarios($this->db,$u,'Control','RENOMBRAR_JORNADA','inventario_jornada',$id,'Renombró jornada',['nombre'=>$j['nombre']],['nombre'=>$nombre]);$this->db->commit();}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public static function justificacionPermitida(array $p): bool {
  return ($p['estado']??'')==='Diferencia de ubicación' && ($p['diferencia']??null)===0 && $p['total']>0 && $p['finalizados']===$p['total'] && !$p['revision'] && !empty($p['distribucion']);
 }
 public static function huellaJustificacion(array $p): string {
  $rows=[];foreach($p['filas'] as $r){$rows[self::key($r)]=[(int)$r['sistema'], $r['fisico']===null?null:(int)$r['fisico'],(int)$r['conteo_id'],$r['contado_en'],$r['ronda'], $r['fisico_conciliado']??$r['fisico']];}ksort($rows,SORT_STRING);
  return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
 }
 public static function motivosJustificacion(): array {return ['Mercancía colocada en otra ubicación','Salida registrada en ubicación incorrecta','Entrada registrada en ubicación incorrecta','Reubicación no registrada','Error de conteo anterior','Error de captura','Otro motivo comprobado'];}
 public static function accionesJustificacion(): array {return ['Corregir distribución en sistema','Reubicar físicamente mercancía','Verificar nuevamente'];}
 private function anexarJustificaciones(int $id,array $s): array {
  $last=[];$historicas=[];foreach($this->q('SELECT * FROM inventarios_justificaciones WHERE jornada_id=? ORDER BY id DESC',[$id])->fetchAll(PDO::FETCH_ASSOC) as $r){$pid=(int)$r['producto_id'];$historicas[$pid][]=$r;if(!isset($last[$pid]))$last[$pid]=$r;}
  $stats=['obligatorias'=>0,'registradas'=>0,'pendientes'=>0];
  foreach($s['productos'] as &$p){$pid=(int)$p['filas'][0]['producto_id'];$p['producto_id']=$pid;$p['justificaciones_historicas']=$historicas[$pid]??[];$p['justificacion']=null;$p['justificacion_estado']='';$p['huella_justificacion']=self::huellaJustificacion($p);
   if(!self::justificacionPermitida($p))continue;
   $stats['obligatorias']++;$r=$last[$pid]??null;
   if($r&&hash_equals($r['huella'],$p['huella_justificacion'])){$p['justificacion']=$r;$p['justificacion_estado']=in_array($r['estado'],['PENDIENTE','AUTORIZADA'],true)?'REGISTRADA':$r['estado'];if($p['justificacion_estado']==='REGISTRADA')$stats['registradas']++;}
   else{$p['justificacion_estado']=$r?'DESACTUALIZADA':'OBLIGATORIA';}
   if($p['justificacion_estado']!=='REGISTRADA')$stats['pendientes']++;
  }unset($p);$s['justificaciones']=$stats;return $s;
 }
 public function gestionarJustificacion(int $id,int $pid,string $accion,array $post,array $u): void {
  if(!(($u['rol']??'')==='ADMINISTRADOR'||(($u['rol']??'')==='INVENTARIOS'&&(int)($u['almacen_id']??0)===1)))throw new DomainException('Acceso denegado.');
  if($accion!=='justificar')throw new DomainException('Acción inválida. Las justificaciones no requieren autorización.');
  $this->db->beginTransaction();try{$j=$this->jornada($id,true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');
   $s=$this->resumen($id);$p=null;foreach($s['productos'] as $v)if((int)$v['producto_id']===$pid){$p=$v;break;}
   if(!$p||!self::justificacionPermitida($p))throw new DomainException('Solo se justifican diferencias de ubicación con total general igual, conteo completo y sin revisión pendiente.');
   $huella=(string)($post['huella']??'');if(!hash_equals($p['huella_justificacion'],$huella))throw new DomainException('Las cantidades cambiaron. Actualiza y vuelve a verificar.');
   $old=$p['justificacion'];
   if($accion==='justificar'){
    if($old&&in_array($old['estado'],['PENDIENTE','AUTORIZADA'],true))throw new DomainException('Ya existe una justificación vigente.');
    $motivo=(string)($post['motivo']??'');$exp=trim((string)($post['explicacion']??''));$propuesta=(string)($post['propuesta']??'');
    if(!in_array($motivo,self::motivosJustificacion(),true)||!in_array($propuesta,self::accionesJustificacion(),true)||strlen($exp)<10||strlen($exp)>4000||($post['verificado']??'')!=='1')throw new DomainException('Selecciona motivo y acción, explica la diferencia (10 a 4000 bytes) y confirma la verificación.');
    $this->q('INSERT INTO inventarios_justificaciones(jornada_id,producto_id,huella,evidencia_json,motivo,explicacion,accion_propuesta,usuario_id,usuario_nombre) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$pid,$huella,json_encode($p['filas'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$motivo,$exp,$propuesta,$u['id'],$u['nombre']]);$rid=(int)$this->db->lastInsertId();$after=['estado'=>'REGISTRADA','motivo'=>$motivo,'explicacion'=>$exp,'accion_propuesta'=>$propuesta];
   }else throw new DomainException('Acción inválida.');
   auditInventarios($this->db,$u,'Control',strtoupper($accion),'inventario_justificacion',$rid,'Justificación de distribución: '.$p['codigo'],$old?['estado'=>$old['estado']]:null,$after,['jornada_id'=>$id,'producto_id'=>$pid,'huella'=>$huella]);$this->db->commit();
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 private static function normalizarJustificacionesHistoricas(array $s): array {
  if(!isset($s['justificaciones'],$s['productos']))return $s;
  $stats=['obligatorias'=>0,'registradas'=>0,'pendientes'=>0];
  foreach($s['productos'] as &$p){$estado=$p['justificacion_estado']??'';if($estado==='')continue;$stats['obligatorias']++;if(in_array($estado,['PENDIENTE','AUTORIZADA','REGISTRADA'],true)){$p['justificacion_estado']='REGISTRADA';$stats['registradas']++;}else{$stats['pendientes']++;}}unset($p);
  $s['justificaciones']=$stats;return $s;
 }
 public function resumen($id){$j=$this->jornada($id);if($j['fusionada_en_id'])throw new DomainException('Jornada reunida en #'.$j['fusionada_en_id'].'. Consulta la jornada de destino.');if($j['cerrado_en'])return self::normalizarJustificacionesHistoricas(json_decode($j['resumen_json'],true,512,JSON_THROW_ON_ERROR));
  $live=$this->live();$scope=[];foreach($this->q('SELECT * FROM inventarios_jornada_alcance WHERE jornada_id=?',[$id])->fetchAll(PDO::FETCH_ASSOC) as $r)$scope[self::key($r)]=$r;
  $alcanceInicial=$scope;
  // Incluye nuevas ubicaciones y productos detectados durante la jornada.
  foreach($live as $k=>$r)if(isset($scope[$k])||(int)$r['existencia']!==0)$scope[$k]=$r;
  $counts=$this->q("SELECT d.*,(SELECT estado FROM inventarios_pendientes_localizacion pl WHERE pl.detalle_id=d.id) pendiente_estado,a.estado,a.conteo,a.id conteo_id,a.creado_en FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO' ORDER BY a.conteo DESC,a.id DESC",[$id])->fetchAll(PDO::FETCH_ASSOC);
  $chosen=[];$seen=[];$duplicates=[];foreach($counts as $r){$k=self::key($r);$round=$k.':'.$r['conteo'];if(isset($seen[$round]))$duplicates[$k]=true;$seen[$round]=true;if(!isset($chosen[$k]))$chosen[$k]=$r;if(!isset($scope[$k]))$scope[$k]=$r;}
  // Consultar también productos nuevos sin detalle, desde el inicio de la jornada.
  $niveles=[];foreach($this->q("SELECT id,rack,nivel,estado,finalizado_en FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND zona=0 AND estado<>'CANCELADO' ORDER BY id",[$id])->fetchAll(PDO::FETCH_ASSOC) as $h)$niveles[$h['rack'].':'.$h['nivel']][]=$h;
  $candidatos=[];$paraMovimientos=array_values($chosen);
  foreach($scope as $k=>$r){$hs=$niveles[$r['rack'].':'.$r['nivel']]??[];
   if(isset($chosen[$k])||!isset($live[$k])||(int)$live[$k]['existencia']<=0||(int)($alcanceInicial[$k]['existencia']??0)!==0||count($hs)!==1||$hs[0]['estado']!=='FINALIZADO'||empty($hs[0]['finalizado_en']))continue;
   $candidatos[$k]=$hs[0];$paraMovimientos[]=array_replace($r,['fisico'=>0,'contado_en'=>$j['creado_en']]);
  }
  $moves=InventariosMovimientos::load($this->db,$paraMovimientos);
  // Evidence of an explicit localization, scoped to this journey. Never changes stock.
  $links=[];foreach($this->q("SELECT metadata,datos_nuevos FROM auditoria_movimientos WHERE almacen_id=1 AND accion='LOCALIZAR_DIFERENCIA' AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.jornada_id'))=? ORDER BY id",[(string)$id])->fetchAll(PDO::FETCH_ASSOC) as $event){
   $m=json_decode((string)$event['metadata'],true);$v=json_decode((string)$event['datos_nuevos'],true);
   if(is_array($m)&&is_array($v)&&!empty($m['destino_detalle'])&&!empty($m['origen_detalle'])&&isset($v['fisico']))$links[(int)$m['destino_detalle']]=['origen'=>(int)$m['origen_detalle'],'producto'=>(int)$m['producto_id'],'cantidad'=>(int)$v['fisico']];
  }
  $validaciones=[];foreach($this->q('SELECT * FROM inventarios_validacion_cierre WHERE jornada_id=?',[$id])->fetchAll(PDO::FETCH_ASSOC) as $v)$validaciones[$v['clave']]=$v;
  $now=(string)$this->q('SELECT NOW()')->fetchColumn();$rows=[];$products=[];$racks=[];$capt=0;$final=0;$review=0;
  foreach($scope as $k=>$r){$c=$chosen[$k]??null;$l=$live[$k]??null;$system=(int)($l['existencia']??0);$physical=$c&&$c['fisico']!==null?(int)$c['fisico']:null;$counted=$physical!==null;$done=$counted&&$c['estado']==='FINALIZADO';$reason='';
   $analysis=$counted?InventariosMovimientos::calculate($c,$system,$moves[$r['producto_id']]??[],(string)($l['updated_at']??'')):['fisico_conciliado'=>null,'diferencia'=>null,'revision'=>'','movimientos'=>[],'neto'=>0];
   $entrada=null;if(isset($candidatos[$k])){$h=$candidatos[$k];$entrada=InventariosMovimientos::entradaPosterior($r,$system,$moves[$r['producto_id']]??[],(string)$j['creado_en'],(string)$h['finalizado_en'],(int)($alcanceInicial[$k]['existencia']??0));if($entrada){$entrada['folio_nivel']=(int)$h['id'];$analysis['movimientos']=$entrada['movimientos'];$analysis['neto']=$entrada['neto'];$analysis['entrada_posterior']=$entrada;}}
   $reason=(!$r['rack']||!$r['nivel']||!$r['zona'])?'Sin ubicación válida':$analysis['revision'];
   if(isset($duplicates[$k])){$reason='Conteos duplicados en la misma ronda: revisar';$done=false;}
   $row=['producto_id'=>(int)$r['producto_id'],'codigo'=>$r['codigo'],'descripcion'=>$r['descripcion'],'rack'=>(int)$r['rack'],'nivel'=>(int)$r['nivel'],'zona'=>(int)$r['zona'],'sistema'=>$system,'fisico'=>$physical,'fisico_conciliado'=>$analysis['fisico_conciliado'],'movimientos'=>$analysis['movimientos'],'neto'=>$analysis['neto'],'diferencia'=>$reason===''?$analysis['diferencia']:null,'finalizado'=>$done,'revision'=>$reason,'conteo_id'=>$c['conteo_id']??null,'detalle_id'=>$c['id']??null,'contado_en'=>$c['contado_en']??null,'capturado_por'=>$c['capturado_por']??null,'ronda'=>$c['conteo']??null,'encontrado_fisico'=>(int)($c['encontrado_fisico']??0),'pendiente_estado'=>$c['pendiente_estado']??null,'referencia_captura'=>$c['existencia_al_contar']??null,'reserva_activa'=>!empty($c['reserva_hasta'])&&$c['reserva_hasta']>$now,'localizacion'=>$links[(int)($c['id']??0)]??null];
   if($entrada)$row['entrada_posterior']=$entrada;
   // A missing historical row can be verified at the current cut, without reopening a completed level.
   $hs=$niveles[$r['rack'].':'.$r['nivel']]??[];
   $cerrados=array_values(array_filter($hs,fn($h)=>$h['estado']==='FINALIZADO'&&!empty($h['finalizado_en'])));
   $row['validacion_sin_captura']=$c===null&&$system>0&&$row['rack']>0&&$row['nivel']>0&&$row['zona']>0&&count($hs)>0&&count($cerrados)===count($hs);
   if($row['validacion_sin_captura'])$row['folios_nivel_cierre']=array_column($cerrados,'id');
   $row['huella_cierre']=hash('sha256',json_encode([$k,$system,$l['updated_at']??null,$c['id']??null,$c['revision_fila']??null,$c['contado_en']??null,$physical,$c['estado']??null,$c['pendiente_estado']??null,$c['reverificar']??null,$analysis,$row['localizacion'],$reason],JSON_THROW_ON_ERROR));
   $v=$validaciones[$k]??null;
   if($v&&hash_equals($v['huella'],$row['huella_cierre'])&&!$row['reserva_activa']&&!isset($duplicates[$k])){
    $row['validacion_cierre']=$v;$row['fisico_original']=$physical;$row['revision_original']=$reason;$physical=(int)$v['fisico_corte'];$counted=true;$done=true;$reason='';
    $row['fisico']=$physical;$row['fisico_conciliado']=$physical;$row['diferencia']=$physical-$system;$row['revision']='';$row['finalizado']=true;$row['pendiente_estado']='ACLARADO';
    $analysis['fisico_conciliado']=$physical;$analysis['diferencia']=$physical-$system;
    if($c===null){$row['capturado_por']=$v['usuario_nombre'];$row['contado_en']=$v['validado_en'];}
   }$rows[]=$row;
   $capt+=(int)$counted;$final+=(int)$done;$review+=(int)($reason!=='');$pid=$row['producto_id'];if(!isset($products[$pid]))$products[$pid]=['codigo'=>$row['codigo'],'descripcion'=>$row['descripcion'],'sistema'=>0,'fisico'=>0,'total'=>0,'capturados'=>0,'finalizados'=>0,'revision'=>0,'distribucion'=>false,'filas'=>[]];$p=&$products[$pid];$p['sistema']+=$system;$p['fisico']+=$analysis['fisico_conciliado']??0;$p['total']++;$p['capturados']+=(int)$counted;$p['finalizados']+=(int)$done;$p['revision']+=(int)($reason!=='');$p['distribucion']=$p['distribucion']||($counted&&$analysis['diferencia']!==null&&$analysis['diferencia']!==0);$p['filas'][]=$row;unset($p);
   foreach(['total'=>1,'capturados'=>(int)$counted,'finalizados'=>(int)$done] as $f=>$v){$a=$row['rack'];$b=$row['nivel'];$z=$row['zona'];$racks[$a][$b][$z][$f]=($racks[$a][$b][$z][$f]??0)+$v;}
  }
  $states=['Cuadrado'=>0,'Diferencia de ubicación'=>0,'Faltante general'=>0,'Sobrante general'=>0,'Pendiente'=>0];foreach($products as &$p){$p['estado']='Pendiente';$p['diferencia']=null;if($p['finalizados']===$p['total']&&!$p['revision']){$d=$p['fisico']-$p['sistema'];$p['diferencia']=$d;$p['estado']=$d<0?'Faltante general':($d>0?'Sobrante general':($p['distribucion']?'Diferencia de ubicación':'Cuadrado'));}$states[$p['estado']]++;}unset($p);ksort($racks);$s=$this->anexarJustificaciones((int)$id,['total'=>count($rows),'capturados'=>$capt,'finalizados'=>$final,'revision'=>$review,'productos'=>array_values($products),'estados'=>$states,'racks'=>$racks,'fecha'=>$this->q('SELECT NOW()')->fetchColumn()]);
  $pending=$this->q("SELECT p.* FROM inventarios_pendientes_localizacion p JOIN inventarios_area a ON a.id=p.inventario_id WHERE a.jornada_id=? AND a.estado<>'CANCELADO'",[$id])->fetchAll(PDO::FETCH_ASSOC);$by=[];foreach($pending as $pr)$by[(int)$pr['producto_id']][]=$pr;$s['pendientes_localizacion']=0;$s['pendientes_efectivos']=[];
  $s['reconteos_cuadrados']=[];
  foreach($s['productos'] as &$p){$p['pendientes_localizacion']=0;foreach($by[$p['producto_id']]??[] as $pr){$result=json_decode((string)$pr['resolucion_json'],true);$result=is_array($result)?$result:[];$row=null;foreach($p['filas'] as $f)if((int)($f['detalle_id']??0)===(int)$pr['detalle_id']){$row=$f;break;}
   if($row&&!empty($row['validacion_cierre'])){continue;}
   $safe=$row&&InventariosReconteos::sinVinculos($row,$p['filas']);
   $local=($result['tipo']??'')==='RECONTEO_LOCAL';
   $closed=$pr['estado']==='ACLARADO'&&$local&&$safe&&InventariosReconteos::vigente($row,$result);
   $current=$local?!$closed:(in_array($pr['estado'],['PENDIENTE','RECONTEO'],true)||($result['huella']??'')!==self::huellaJustificacion($p));
   if($safe&&InventariosReconteos::candidato($row,$pr,$result))$s['reconteos_cuadrados'][(int)$pr['detalle_id']]=$row;
   if($closed){foreach($p['filas'] as &$f)if((int)($f['detalle_id']??0)===(int)$pr['detalle_id']){$f['pendiente_estado']='ACLARADO';$f['reconteo_resuelto']=$result;}unset($f);}
   if($current){$p['pendientes_localizacion']++;$s['pendientes_localizacion']++;$s['pendientes_efectivos'][(int)$pr['detalle_id']]=true;}}
   if($p['pendientes_localizacion'])foreach($p['filas'] as &$f){if(!empty($s['pendientes_efectivos'][(int)($f['detalle_id']??0)]))$f['pendiente_estado']=($f['pendiente_estado']??'')==='RECONTEO'?'RECONTEO':'PENDIENTE';}unset($f);
  }unset($p);return $s;
 }
 // Regularización de ceros confirmados actualmente en niveles finalizados.
 // Conserva el alcance, las capturas previas y las incidencias de cada ubicación.
 public function analizarCerosHistoricos(int $id,array $u,bool $lock=false): array {
  $this->permisoCierre($u);$j=$this->jornada($id,$lock);
  if($j['cerrado_en']||$j['fusionada_en_id'])throw new DomainException('La jornada debe estar abierta y no integrada.');
  $suffix=$lock?' FOR UPDATE':'';
  $heads=$this->q("SELECT * FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND estado<>'CANCELADO'".$suffix,[$id])->fetchAll(PDO::FETCH_ASSOC);
  $levels=[];foreach($heads as $h)$levels[$h['rack'].':'.$h['nivel']][]=$h;
  $out=[];
  $scope=$this->q('SELECT * FROM inventarios_jornada_alcance WHERE jornada_id=? AND rack>0 AND nivel>0 AND zona>0 ORDER BY rack,nivel,zona,codigo'.$suffix,[$id])->fetchAll(PDO::FETCH_ASSOC);
  $details=$this->q("SELECT d.*,a.estado,a.conteo,(d.reserva_hasta>NOW()) vigente FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO'".$suffix,[$id])->fetchAll(PDO::FETCH_ASSOC);
  $by=[];$scopeMap=[];foreach($scope as $r)$scopeMap[self::key($r)]=$r;
  foreach($details as $d){$k=self::key($d);$by[$k][]=$d;if(!isset($scopeMap[$k]))$scopeMap[$k]=$d;}
  $pending=$this->q("SELECT p.detalle_id FROM inventarios_pendientes_localizacion p JOIN inventarios_area a ON a.id=p.inventario_id WHERE a.jornada_id=? AND a.estado<>'CANCELADO'",[$id])->fetchAll(PDO::FETCH_COLUMN);$pending=array_fill_keys($pending,true);
  $live=$this->live();
  foreach($scopeMap as $k=>$r){$ds=$by[$k]??[];if(count($ds)===1&&$ds[0]['fisico']!==null)continue;
   if((int)($live[$k]['existencia']??0)!==0)continue;
   $hs=$levels[$r['rack'].':'.$r['nivel']]??[];
   $full=array_values(array_filter($hs,fn($h)=>$h['estado']==='FINALIZADO'&&(int)$h['zona']===0&&(int)$h['conteo']===1&&$h['stock']==='todos'&&!empty($h['finalizado_en'])));
   $reason='';$h=$full[0]??null;$d=$ds[0]??null;
   if(count($full)!==1||count($hs)!==1)$reason=!$hs?'No existe un conteo finalizado del nivel.':'El nivel no tiene un único primer conteo completo finalizado; revisa sus folios.';
   elseif(count($ds)>1)$reason='Existen capturas duplicadas; revisar folios.';
   elseif($d&&((int)$d['inventario_id']!==(int)$h['id']||!empty($d['vigente'])||!empty($d['reverificar'])||!empty($d['encontrado_fisico'])||isset($pending[$d['id']])||(int)$d['revision_fila']>0))$reason='Renglón con reserva, intervención o incidencia; requiere revisión individual.';
   else {
    $pid=(int)$r['producto_id'];$loc=$r['rack'].':'.$r['nivel'].':'.$r['zona'];
    // Confirmación de cero en la fecha actual, no una captura retroactiva inventada.
    $stocks=$this->q("SELECT ubicacion,existencia,updated_at FROM producto_existencias WHERE producto_id=? AND UPPER(TRIM(sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO')".$suffix,[$pid])->fetchAll(PDO::FETCH_ASSOC);
    $found=false;foreach($stocks as $st){if(InventariosMovimientos::location($st['ubicacion'])!==$loc)continue;$found=true;if((int)$st['existencia']!==0)$reason='Existencia actual distinta de cero en esta ubicación';}
    // Una ubicación del alcance original puede haber sido retirada del catálogo. No la recreamos en bodega.
    if(!$found&&!isset($r['jornada_id']))$reason='Ubicación fuera del alcance original y ausente del catálogo';
    if(!$reason&&$this->q("SELECT 1 FROM auditoria_movimientos WHERE almacen_id=1 AND entidad='inventario_area' AND accion IN ('REINICIAR_FILA','ELIMINAR_UBICACION_ERRONEA') AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.producto_id'))=? AND registro_id=? AND (JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.detalle_id'))=? OR (JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.rack'))=? AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.nivel'))=? AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.zona'))=?)) LIMIT 1",[(string)$pid,$h['id'],(string)($d['id']??0),(string)$r['rack'],(string)$r['nivel'],(string)$r['zona']])->fetchColumn())$reason='Ubicación con reinicio o eliminación previa; revisar individualmente';
   }
   $out[$k]=$r+['folio'=>(int)($h['id']??0),'motivo'=>$reason,'detalle_regularizar'=>(int)($d['id']??0)];
  }return $out;
 }
 public function resolverCerosHistoricos(int $id,array $keys,array $u): int {
  $this->permisoCierre($u);$keys=array_values(array_unique($keys));if(!$keys||count($keys)>500)throw new DomainException('Selecciona entre 1 y 500 registros verificados.');
  $this->db->beginTransaction();try{
   $rows=$this->analizarCerosHistoricos($id,$u,true);$n=0;$folios=[];
   foreach($keys as $key){if(!is_string($key)||!isset($rows[$key])||$rows[$key]['motivo']!=='')throw new DomainException('La selección cambió o contiene una incidencia. Analiza nuevamente.');$r=$rows[$key];$h=$r['folio'];
    if($r['detalle_regularizar']){
     $detail=$r['detalle_regularizar'];$changed=$this->q('UPDATE inventarios_area_detalle SET existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=0,fisico=0,existencia_al_contar=0,contado_en=NOW(),capturado_por=?,capturado_usuario_id=?,revision_fila=revision_fila+1,movimientos_conciliados_json=NULL,reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE id=? AND inventario_id=? AND fisico IS NULL AND (reserva_hasta IS NULL OR reserva_hasta<=NOW())',[$u['nombre'],$u['id'],$detail,$h])->rowCount();if($changed!==1)throw new DomainException('La captura cambió; analiza nuevamente.');
    }else{
     $this->q('INSERT INTO inventarios_area_detalle (inventario_id,producto_id,codigo,descripcion,rack,nivel,zona,existencia,existencia_inicial,fisico,existencia_al_contar,contado_en,capturado_por,capturado_usuario_id,revision_fila) VALUES (?,?,?,?,?,?,?,0,?,0,0,NOW(),?,?,1)',[$h,$r['producto_id'],$r['codigo'],$r['descripcion'],$r['rack'],$r['nivel'],$r['zona'],$r['existencia'],$u['nombre'],$u['id']]);$detail=(int)$this->db->lastInsertId();
    }
    auditInventarios($this->db,$u,'Control','REGULARIZAR_CERO_HISTORICO','inventario_area',$h,'No hay existencia en sistema ni en físico en R'.$r['rack'].'N'.$r['nivel'].'Z'.$r['zona'],null,['fisico'=>0,'existencia'=>0],['detalle_id'=>$detail,'producto_id'=>$r['producto_id'],'jornada_id'=>$id,'rack'=>$r['rack'],'nivel'=>$r['nivel'],'zona'=>$r['zona'],'existencia_original'=>$r['existencia'],'confirmacion'=>'Usuario autorizado confirmó ausencia física actual; regularización del folio finalizado']);$folios[$h]=true;$n++;
   }
   foreach(array_keys($folios) as $h)$this->q('UPDATE inventarios_area SET version=version+1,actualizado_en=NOW() WHERE id=?',[$h]);
   $this->db->commit();return $n;
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function analizarRegularizacion(int $id,array $u,array $summary): array {
  $this->permisoCierre($u);$zeros=$this->analizarCerosHistoricos($id,$u);$result=['ceros'=>$zeros,'salidas'=>[],'localizadas'=>[],'manual'=>[]];
  foreach($summary['productos'] as $p)foreach($p['filas'] as $r){
   $key=self::key($r);if(!empty($r['validacion_cierre'])){unset($result['ceros'][$key]);if(!empty($r['entrada_posterior']))$result['salidas'][$key]=$r+['texto'=>'Entrada posterior validada documentalmente. '.InventariosMovimientos::text($r)];continue;}$open=!empty($summary['pendientes_efectivos'][(int)($r['detalle_id']??0)])||in_array($r['pendiente_estado']??'',['PENDIENTE','RECONTEO'],true);
   $ok=$r['fisico']!==null&&!empty($r['finalizado'])&&empty($r['revision'])&&$r['diferencia']!==null;
   $out=array_values(array_filter($r['movimientos']??[],fn($m)=>in_array($m['tipo']??'',['ENTRADA','SALIDA'],true)&&isset($m['delta'])));
   if($ok&&$out)$result['salidas'][$key]=$r+['texto'=>InventariosMovimientos::text($r)];
   if($ok&&!$open&&$p['diferencia']===0&&!empty($r['localizacion'])&&!$p['revision']&&$p['finalizados']===$p['total'])$result['localizadas'][$key]=$r;
   if(isset($zeros[$key])&&$zeros[$key]['motivo']==='')continue;
   if(!$ok||$open){$why=$zeros[$key]['motivo']??'';if(!$why)$why=$r['revision']?:($open?'Localización o reconteo pendiente':($r['fisico']===null?'Sin captura física; requiere revisar alcance':'Conteo no finalizado o diferencia no comparable'));$result['manual'][$key]=$r+['motivo_regularizacion'=>$why,'folio_revision'=>$zeros[$key]['folio']??0];}
  }return $result;
 }
 public function validarCierre(int $id,array $keys,array $datos,string $motivo,array $u): int {
  $this->permisoCierre($u);$keys=array_values(array_unique($keys));$motivo=trim($motivo);
  if(!$keys||count($keys)>200||strlen($motivo)<10||strlen($motivo)>2000)throw new DomainException('Selecciona hasta 200 registros e indica la evidencia de revisión (10 a 2000 caracteres).');
  $this->db->beginTransaction();try{
   $j=$this->jornada($id,true);if($j['cerrado_en']||$j['fusionada_en_id'])throw new DomainException('Jornada no disponible.');
   $this->q("SELECT id FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 FOR UPDATE",[$id])->fetchAll();
   $this->q("SELECT d.id FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 FOR UPDATE",[$id])->fetchAll();
   $this->q("SELECT pe.producto_id FROM producto_existencias pe WHERE UPPER(TRIM(pe.sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') FOR UPDATE")->fetchAll();
   $s=$this->resumen($id);$rows=[];foreach($s['productos'] as $p)foreach($p['filas'] as $r)$rows[self::key($r)]=$r;
   $n=0;foreach($keys as $key){$r=$rows[$key]??null;$d=$datos[$key]??[];
    if(!$r||!is_array($d)||!hash_equals($r['huella_cierre'],(string)($d['huella']??''))||!empty($r['validacion_cierre'])||$r['reserva_activa'])throw new DomainException('El registro cambió, está reservado o ya fue validado. Actualiza el análisis.');
    if(str_contains($r['revision'],'duplicados'))throw new DomainException('Resuelve los conteos duplicados antes del cierre.');
    if($r['finalizado']&&$r['revision']===''&&$r['diferencia']!==null&&empty($s['pendientes_efectivos'][(int)($r['detalle_id']??0)]))throw new DomainException('El registro ya es comparable.');
    $f=filter_var($d['fisico']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);
    if($f===false)throw new DomainException('Indica la cantidad física comprobada al corte para cada registro.');
    $invalid=!$r['rack']||!$r['nivel']||!$r['zona'];
    if($invalid&&($r['sistema']!==0||$f!==0))throw new DomainException('La mercancía sin ubicación válida debe localizarse primero; solo se admite cero confirmado.');
    if(!$invalid&&!$r['finalizado']){
     if($r['conteo_id']||!$this->q("SELECT 1 FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND rack=? AND nivel=? AND zona=0 AND estado='FINALIZADO' LIMIT 1",[$id,$r['rack'],$r['nivel']])->fetchColumn())throw new DomainException('Finaliza el conteo del nivel antes de validar.');
    }
    if($r['fisico']===null&&($r['sistema']!==0||$f!==0)&&!( !empty($r['entrada_posterior'])&&$f===$r['sistema'] )&&empty($r['validacion_sin_captura']))throw new DomainException('Sin captura: finaliza el nivel o comprueba la entrada posterior antes de validar.');
    if(!empty($r['entrada_posterior'])&&$f!==$r['sistema'])throw new DomainException('La validación documental exige el saldo comprobado; una diferencia física requiere revisión.');
    $nota=trim((string)($d['nota']??''));if(strlen($nota)>2000)throw new DomainException('Observación demasiado larga.');
    $texto=$motivo.($nota!==''?' | '.$nota:'');if(!empty($r['validacion_sin_captura'])&&empty($r['entrada_posterior'])){if(strlen($nota)<10)throw new DomainException('Indica evidencia específica de la comprobación física al corte (mínimo 10 caracteres).');$texto='Validación física al corte sin captura histórica. Nivel finalizado #'.implode(', #',$r['folios_nivel_cierre']).'. Físico comprobado: '.$f.'; sistema al corte: '.$r['sistema'].'. No se atribuye una captura al conteo original. | '.$texto;}if(!empty($r['entrada_posterior']))$texto='Entrada posterior al cierre del nivel #'.$r['entrada_posterior']['folio_nivel'].' ('.$r['entrada_posterior']['corte_nivel'].'). Existencia de referencia al conteo: 0; saldo documental al corte: '.$f.'. Sin nueva captura física. '.InventariosMovimientos::text(array_replace($r,['fisico_conciliado'=>$f])).' | '.$texto;
    $this->q('INSERT INTO inventarios_validacion_cierre(jornada_id,clave,huella,fisico_corte,sistema_corte,motivo,usuario_id,usuario_nombre,evidencia_json) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE huella=VALUES(huella),fisico_corte=VALUES(fisico_corte),sistema_corte=VALUES(sistema_corte),motivo=VALUES(motivo),usuario_id=VALUES(usuario_id),usuario_nombre=VALUES(usuario_nombre),evidencia_json=VALUES(evidencia_json),validado_en=NOW()',[$id,$key,$r['huella_cierre'],$f,$r['sistema'],$texto,$u['id'],$u['nombre'],json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    auditInventarios($this->db,$u,'Control','VALIDAR_CIERRE','inventario_jornada',$id,'Validación definitiva de '.$r['codigo'],$r,['fisico_corte'=>$f,'sistema_corte'=>$r['sistema'],'diferencia'=>$f-$r['sistema'],'motivo'=>$texto],['jornada_id'=>$id,'producto_id'=>$r['producto_id'],'detalle_id'=>$r['detalle_id'],'clave'=>$key]);$n++;
   }$this->db->commit();return $n;
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function cerrar($id,array $u){$this->permisoCierre($u);$this->db->beginTransaction();try{$j=$this->jornada($id,true);if($j['cerrado_en']||$j['fusionada_en_id'])throw new DomainException('Jornada cerrada.');if($this->q("SELECT 1 FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND estado='EN_PROCESO' LIMIT 1",[$id])->fetchColumn())throw new DomainException('Hay folios todavía en proceso. Finalízalos antes del cierre.');$this->q("SELECT pe.producto_id FROM producto_existencias pe WHERE UPPER(TRIM(pe.sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') FOR UPDATE")->fetchAll();$s=$this->resumen($id);foreach($s['productos'] as $p)foreach($p['filas'] as $r)if(!empty($r['reserva_activa']))throw new DomainException('Hay capturas reservadas. Libera los productos antes de cerrar.');if(!empty($s['pendientes_localizacion']))throw new DomainException('Hay pendientes de localización sin resolver.');if(!$s['total']||$s['finalizados']!==$s['total']||$s['revision'])throw new DomainException('Hay ubicaciones pendientes o movimientos por verificar.');if(!empty($s['justificaciones']['pendientes']))throw new DomainException('Hay diferencias de ubicación sin justificación registrada.');$fechaCierre=$this->q('SELECT NOW()')->fetchColumn();$s['cierre']=['usuario_id'=>(int)$u['id'],'usuario_nombre'=>(string)$u['nombre'],'rol'=>(string)$u['rol'],'fecha'=>$fechaCierre];$s['fecha']=$fechaCierre;$this->q('UPDATE inventarios_jornadas SET cerrado_en=?,resumen_json=? WHERE id=?',[$fechaCierre,json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);auditInventarios($this->db,$u,'Control','CERRAR_JORNADA','inventario_jornada',$id,'Cerró la jornada '.$j['nombre'],['estado'=>'ABIERTA'],['estado'=>'CERRADA','total'=>$s['total'],'finalizados'=>$s['finalizados']]);$this->db->commit();}catch(Throwable $e){$this->db->rollBack();throw $e;}}
}
