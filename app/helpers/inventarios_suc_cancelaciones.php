<?php
/** V15.3: cancelación lógica, exclusivamente administrativa. */
trait InventariosSucCancelaciones {
 private function motivoCancelacion(string $motivo,bool $ok):string {
  $motivo=trim($motivo);
  if(!$ok||strlen($motivo)<8||strlen($motivo)>2000)throw new DomainException('Confirma la cancelación y explica el motivo (8 a 2000 caracteres).');
  return $motivo;
 }
 private function cancelarImportacionInterna(array $i,string $motivo,bool $liberar):void {
  if($i['estado']==='CANCELADA')throw new DomainException('La importación ya fue cancelada.');
  $j=$this->q('SELECT id,cancelado_en FROM inventarios_suc_jornadas WHERE importacion_id=? FOR UPDATE',[$i['id']])->fetch();
  if($j&&empty($j['cancelado_en']))throw new DomainException('Cancela primero la jornada vinculada.');
  if($i['estado']==='APROBADA'&&!$j)throw new DomainException('Importación aprobada sin jornada: requiere revisión.');
  $this->q("UPDATE inventarios_suc_importaciones SET estado='CANCELADA',cancelado_en=NOW(),cancelado_por=?,motivo_cancelacion=? WHERE id=?",[$this->u['nombre'],$motivo,$i['id']]);
  $this->audit((int)$i['id'],$j?(int)$j['id']:null,'CANCELAR_IMPORTACION',['motivo'=>$motivo,'estado_anterior'=>$i['estado'],'sucursal_id'=>$i['sucursal_id'],'archivo'=>$i['archivo'],'sha256'=>$i['sha256']]);
  if($liberar){
   $b=$this->branch((int)$i['sucursal_id'],true);
   if($b['wincaja_codigo']!==null&&$b['wincaja_codigo']===$i['codigo_origen']){
    if($this->q("SELECT id FROM inventarios_suc_importaciones WHERE sucursal_id=? AND estado='APROBADA' LIMIT 1 FOR UPDATE",[$b['id']])->fetchColumn())throw new DomainException('Hay otra importación aprobada en esta sucursal. No se puede desvincular el código. Desmarca esa opción para cancelar sin desvincularlo.');
    $this->q('UPDATE inventarios_sucursales SET wincaja_codigo=NULL WHERE id=?',[$b['id']]);
    $this->audit((int)$i['id'],$j?(int)$j['id']:null,'DESVINCULAR_CODIGO_WINCAJA',['sucursal_id'=>$b['id'],'codigo_anterior'=>$b['wincaja_codigo'],'motivo'=>$motivo]);
   }
  }
 }
 private function cancelarJornadaInterna(array $j,string $motivo):void {
  if(!empty($j['cancelado_en']))throw new DomainException('La jornada ya fue cancelada.');
  $c=$this->q('SELECT c.id,c.activa,c.cancelado_en FROM inventarios_suc_ciclo_jornadas l JOIN inventarios_suc_ciclos c ON c.id=l.ciclo_id WHERE l.jornada_id=? FOR UPDATE',[$j['id']])->fetch();
  if(!$c||!$c['activa']||$c['cancelado_en'])throw new DomainException('Solo se permite cancelar jornadas de un ciclo general activo. Los ciclos finalizados se conservan.');
  $this->q('INSERT INTO inventarios_suc_ciclo_jornadas_canceladas(ciclo_id,jornada_id,sucursal_id) SELECT ciclo_id,jornada_id,sucursal_id FROM inventarios_suc_ciclo_jornadas WHERE jornada_id=?',[$j['id']]);
  // Se archiva únicamente la asignación al ciclo. No se eliminan referencias ni capturas.
  $this->q('DELETE FROM inventarios_suc_ciclo_jornadas WHERE jornada_id=?',[$j['id']]);
  $this->q('UPDATE inventarios_suc_jornadas SET activa=NULL,cancelado_en=NOW(),cancelado_por=?,motivo_cancelacion=? WHERE id=?',[$this->u['nombre'],$motivo,$j['id']]);
  $this->audit((int)$j['importacion_id'],(int)$j['id'],'CANCELAR_JORNADA',['motivo'=>$motivo,'ciclo_id'=>(int)$c['id'],'sucursal_id'=>(int)$j['sucursal_id'],'activa_anterior'=>$j['activa'],'cierre_anterior'=>$j['cerrado_en'],'capturas_conservadas'=>$this->capturasCanceladas((int)$j['id'])]);
 }
 public function cancelarImportacion(int $id,string $motivo,bool $ok,bool $liberar=false):void {
  $this->exigirAdmin();$motivo=$this->motivoCancelacion($motivo,$ok);
  $this->tx(function()use($id,$motivo,$liberar){
   $pre=$this->imp($id);$this->branch((int)$pre['sucursal_id'],true);$i=$this->imp($id,true);
   if($i['estado']==='CANCELADA')throw new DomainException('La importación ya fue cancelada.');
   $j=$this->q('SELECT id FROM inventarios_suc_jornadas WHERE importacion_id=? FOR UPDATE',[$id])->fetchColumn();
   if($j){$jj=$this->jornada((int)$j,true);if(empty($jj['cancelado_en']))$this->cancelarJornadaInterna($jj,$motivo);}
   $this->cancelarImportacionInterna($i,$motivo,$liberar);
  });
 }
 public function cancelarJornada(int $id,string $motivo,bool $ok,bool $cancelarImportacion=true,bool $liberar=false):void {
  $this->exigirAdmin();$motivo=$this->motivoCancelacion($motivo,$ok);
  if($liberar&&!$cancelarImportacion)throw new DomainException('Para desvincular el código también debes cancelar la importación.');
  $this->tx(function()use($id,$motivo,$cancelarImportacion,$liberar){
   $pre=$this->jornada($id);$this->branch((int)$pre['sucursal_id'],true);$i=$this->imp((int)$pre['importacion_id'],true);$j=$this->jornada($id,true);
   $this->cancelarJornadaInterna($j,$motivo);
   if($cancelarImportacion)$this->cancelarImportacionInterna($i,$motivo,$liberar);
  });
 }
 public function cancelarCiclo(int $id,string $motivo,bool $ok):void {
  $this->exigirAdmin();$motivo=$this->motivoCancelacion($motivo,$ok);
  $this->tx(function()use($id,$motivo){
   $c=$this->q('SELECT * FROM inventarios_suc_ciclos WHERE id=? FOR UPDATE',[$id])->fetch();
   if(!$c||!$c['activa']||$c['cancelado_en'])throw new DomainException('Solo se pueden cancelar ciclos generales activos.');
   $links=$this->q('SELECT jornada_id,sucursal_id FROM inventarios_suc_ciclo_jornadas WHERE ciclo_id=? ORDER BY sucursal_id FOR UPDATE',[$id])->fetchAll();
   foreach($links as $l){$this->branch((int)$l['sucursal_id'],true);$j=$this->jornada((int)$l['jornada_id'],true);$i=$this->imp((int)$j['importacion_id'],true);$this->cancelarJornadaInterna($j,$motivo);$this->cancelarImportacionInterna($i,$motivo,false);}
   $this->q('UPDATE inventarios_suc_ciclos SET activa=NULL,cancelado_en=NOW(),cancelado_por=?,motivo_cancelacion=? WHERE id=?',[$this->u['nombre'],$motivo,$id]);
   $this->audit(null,null,'CANCELAR_CICLO',['ciclo_id'=>$id,'motivo'=>$motivo,'jornadas'=>array_column($links,'jornada_id')]);
  });
 }
 public function cicloCanceladas(int $id):array {
  $this->exigirAdmin();return $this->q('SELECT j.*,b.nombre sucursal FROM inventarios_suc_ciclo_jornadas_canceladas c JOIN inventarios_suc_jornadas j ON j.id=c.jornada_id JOIN inventarios_sucursales b ON b.id=j.sucursal_id WHERE c.ciclo_id=? ORDER BY j.id DESC',[$id])->fetchAll();
 }
 public function capturasCanceladas(int $id):array {
  $this->exigirAdmin();return ['equipos_v155'=>(int)$this->q('SELECT COUNT(*) FROM gyd_v155_capturas c JOIN gyd_v155_equipos e ON e.id=c.equipo_id WHERE e.jornada_id=?',[$id])->fetchColumn(),'areas'=>(int)$this->q('SELECT COUNT(*) FROM inventarios_suc_area_capturas WHERE jornada_id=?',[$id])->fetchColumn(),'individuales'=>(int)$this->q('SELECT COUNT(*) FROM inventarios_suc_detalle WHERE jornada_id=? AND fisico IS NOT NULL',[$id])->fetchColumn()];
 }
}
