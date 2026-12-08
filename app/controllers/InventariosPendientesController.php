<?php
require_once __DIR__.'/InventariosControlController.php';
final class InventariosPendientesController {
 private PDO $db;
 public function __construct(?PDO $db=null){$this->db=$db??(new Database())->connect();}
 private function q($sql,$args=[]){$s=$this->db->prepare($sql);$s->execute($args);return $s;}
 public function listar(int $j): array {return $this->q("SELECT p.*,d.codigo,d.descripcion,d.rack,d.nivel,d.zona,d.existencia,d.fisico,d.contado_en,d.capturado_por,d.revision_fila,d.reserva_hasta,a.estado conteo_estado,a.jornada_id FROM inventarios_pendientes_localizacion p JOIN inventarios_area_detalle d ON d.id=p.detalle_id JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO' ORDER BY p.creado_en DESC",[$j])->fetchAll(PDO::FETCH_ASSOC);}
 public function enviar(int $id,int $detalle,int $rev,array $u,string $motivo): void {
  $this->db->beginTransaction();try{
   $r=$this->lock($id,$detalle);if($r['fisico']===null||(int)$r['revision_fila']!==$rev||$r['vigente'])throw new DomainException('Guarda y libera el producto; actualiza antes de enviarlo.');
   if(InventariosMovimientos::saved($r)['diferencia']===0 && empty($r['reverificar']))throw new DomainException('No hay diferencia para revisar.');
   $old=$this->q('SELECT * FROM inventarios_pendientes_localizacion WHERE detalle_id=? FOR UPDATE',[$detalle])->fetch(PDO::FETCH_ASSOC);
   if($old&&in_array($old['estado'],['PENDIENTE','RECONTEO'],true)){$this->db->commit();return;}
   $motivo=trim($motivo);if($motivo===''||strlen($motivo)>1000)throw new DomainException('Indica el motivo.');
   $snapshot=json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   $this->q("INSERT INTO inventarios_pendientes_localizacion(detalle_id,inventario_id,producto_id,original_json,motivo,usuario_id,usuario_nombre) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE estado='PENDIENTE',motivo=VALUES(motivo),usuario_id=VALUES(usuario_id),usuario_nombre=VALUES(usuario_nombre),resuelto_en=NULL,resolucion_json=NULL",[$detalle,$id,$r['producto_id'],$snapshot,$motivo,$u['id'],$u['nombre']]);
   auditInventarios($this->db,$u,'Virtual','ENVIAR_PENDIENTE','inventario_area',$id,'Pendiente de localización: '.$r['codigo'],$old?:null,['motivo'=>$motivo,'detalle_id'=>$detalle,'captura'=>$r]);$this->db->commit();
  }catch(Throwable $e){$this->db->rollBack();throw $e;}
 }
 private function lock(int $id,int $detalle):array {
  $a=$this->q('SELECT jornada_id FROM inventarios_area WHERE id=? AND almacen_id=1',[$id])->fetch(PDO::FETCH_ASSOC);if(!$a||!$a['jornada_id'])throw new DomainException('Conteo sin jornada.');
  $j=(new InventariosControlController($this->db))->jornada((int)$a['jornada_id'],true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');
  $r=$this->q("SELECT d.*,a.jornada_id,a.estado conteo_estado,IF(d.reserva_hasta>NOW(),1,0) vigente FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE d.id=? AND a.id=? AND a.almacen_id=1 AND a.jornada_id=? AND a.estado<>'CANCELADO' FOR UPDATE",[$detalle,$id,$a['jornada_id']])->fetch(PDO::FETCH_ASSOC);if(!$r)throw new DomainException('Registro no disponible.');return $r;
 }
 public function resolver(int $id,int $detalle,int $rev,string $accion,string $cantidad,string $motivo,array $u,string $referencia='',string $huella=''):void {
  $this->db->beginTransaction();try{
   $r=$this->lock($id,$detalle);$p=$this->q('SELECT * FROM inventarios_pendientes_localizacion WHERE detalle_id=? FOR UPDATE',[$detalle])->fetch(PDO::FETCH_ASSOC);
   if(!$p||$r['vigente']||(int)$r['revision_fila']!==$rev)throw new DomainException('El registro cambió o está reservado. Actualiza.');
   $motivo=trim($motivo);if($motivo===''||strlen($motivo)>1000)throw new DomainException('Indica observaciones de la verificación.');
   $control=new InventariosControlController($this->db);$j=(int)$r['jornada_id'];$after=['motivo'=>$motivo];$s=$control->resumen($j);if(empty($s['pendientes_efectivos'][$detalle]))throw new DomainException('Este pendiente ya está resuelto y vigente.');
   if($accion==='reconteo'){
    if(!preg_match('/^\d{1,10}$/D',$cantidad))throw new DomainException('Captura la cantidad física total, incluso cero.');
    if($this->q("SELECT COUNT(*) FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.estado<>'CANCELADO' AND d.producto_id=? AND d.rack=? AND d.nivel=? AND d.zona=? AND d.id<>? AND a.conteo >= (SELECT conteo FROM inventarios_area WHERE id=?)",[$j,$r['producto_id'],$r['rack'],$r['nivel'],$r['zona'],$detalle,$id])->fetchColumn())throw new DomainException('Existe otra captura vigente. Revisa la ronda correspondiente.');
    $live=$control->live();$k=$r['producto_id'].':'.$r['rack'].':'.$r['nivel'].':'.$r['zona'];$stock=(int)($live[$k]['existencia']??0);
    if($referencia===''||!hash_equals(hash('sha256',json_encode([$stock,$live[$k]['updated_at']??null],JSON_THROW_ON_ERROR)),$referencia))throw new DomainException('Cambió la referencia de bodega. Consulta de nuevo y verifica físicamente antes de guardar.');
    $this->q('UPDATE inventarios_area_detalle SET existencia=?,fisico=?,contado_en=NOW(),capturado_por=?,capturado_usuario_id=?,existencia_al_contar=?,movimientos_conciliados_json=NULL,reverificar=0,revision_fila=revision_fila+1 WHERE id=?',[$stock,$cantidad,$u['nombre'],$u['id'],$stock,$detalle]);
    $this->q('UPDATE inventarios_area SET version=version+1,actualizado_en=NOW() WHERE id=?',[$id]);$estado='RECONTEO';$after+=['fisico'=>$cantidad,'sistema'=>$stock];
   }elseif($accion==='confirmar'){
    if(!$s['total']||$s['finalizados']!==$s['total']||$s['revision'])throw new DomainException('Termina la verificación general y los movimientos pendientes antes de confirmar.');
    $prod=null;foreach($s['productos'] as $v)if((int)$v['producto_id']===(int)$r['producto_id']){$prod=$v;break;}
    if(!$prod||$prod['diferencia']===null||!hash_equals(InventariosControlController::huellaJustificacion($prod),$huella))throw new DomainException('No hay comparación general válida.');
    $d=(int)$prod['diferencia'];$estado=$d<0?'FALTANTE':($d>0?'SOBRANTE':'ACLARADO');$after+=['diferencia_general'=>$d,'huella'=>InventariosControlController::huellaJustificacion($prod),'sistema'=>$prod['sistema'],'fisico'=>$prod['fisico']];
   }else throw new DomainException('Acción inválida.');
   $json=json_encode($after+['usuario'=>$u['nombre']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
   if($accion==='confirmar')$this->q("UPDATE inventarios_pendientes_localizacion p JOIN inventarios_area a ON a.id=p.inventario_id SET p.estado=?,p.resuelto_en=NOW(),p.resolucion_json=? WHERE a.jornada_id=? AND a.estado<>'CANCELADO' AND p.producto_id=?",[$estado,$json,$j,$r['producto_id']]);
   else $this->q('UPDATE inventarios_pendientes_localizacion SET estado=?,resuelto_en=NULL,resolucion_json=? WHERE detalle_id=?',[$estado,$json,$detalle]);
   auditInventarios($this->db,$u,'Control','RESOLVER_PENDIENTE','inventario_area',$id,'Revisión de '.$r['codigo'],$r,$after+['estado'=>$estado,'detalle_id'=>$detalle]);$this->db->commit();
  }catch(Throwable $e){$this->db->rollBack();throw $e;}
 }
}
