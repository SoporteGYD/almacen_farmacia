<?php
require_once __DIR__.'/InventariosAreaController.php';
require_once __DIR__.'/../helpers/inventarios_audit.php';
require_once __DIR__.'/InventariosControlController.php';
require_once __DIR__.'/InventariosPendientesController.php';
class InventariosBitacoraController {
    private PDO $db;
    public function __construct() { $this->db=(new Database())->connect(); }
    private function run(string $sql,array $params=[]): PDOStatement { $s=$this->db->prepare($sql); $s->execute($params); return $s; }
    private function log(int $id,array $u,string $action): void { $this->run('INSERT INTO inventarios_area_bitacora (inventario_id,usuario_id,usuario_nombre,accion,creado_en) VALUES (?,?,?,?,NOW())',[$id,$u['id'],$u['nombre'],$action]); }
    public function get(int $id,bool $lock=false): array { $r=$this->run('SELECT * FROM inventarios_area WHERE id=? AND almacen_id=1'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC); if(!$r) throw new DomainException('Conteo no encontrado.'); return $r; }
    public function rows(int $id,bool $lock=false): array { $rows=$this->run('SELECT *, (SELECT estado FROM inventarios_pendientes_localizacion p WHERE p.detalle_id=inventarios_area_detalle.id) pendiente_estado, IF(reserva_hasta>NOW(),reserva_usuario,NULL) ocupado_por, IF(reserva_hasta>NOW(),reserva_token,NULL) ocupado_token FROM inventarios_area_detalle WHERE inventario_id=? ORDER BY zona,codigo,id'.($lock?' FOR UPDATE':''),[$id])->fetchAll(PDO::FETCH_ASSOC); $auto=$this->incorporacionesAutomaticas($rows);foreach($rows as &$r)$r['incorporado_auto']=isset($auto[(string)$r['id']])?1:0;unset($r);return $rows; }
    private function incorporacionesAutomaticas(array $rows): array {
        if(!$rows)return [];
        $result=[];
        foreach(array_chunk(array_column($rows,'id'),200) as $ids){
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $sql="SELECT DISTINCT JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.detalle_id')) AS detalle FROM auditoria_movimientos WHERE almacen_id=1 AND entidad='inventario_area' AND accion='INCORPORAR_UBICACION' AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.detalle_id')) IN ($marks)";
            foreach($this->run($sql,array_map('strval',$ids))->fetchAll(PDO::FETCH_COLUMN) as $detail)$result[(string)$detail]=true;
        }
        return $result;
    }
    public function estadoColaborativo(int $id,string $token): array {
        $this->db->beginTransaction();try{
            $h=$this->get($id);$rows=[];
            foreach($this->rows($id) as $r)$rows[]=['id'=>(int)$r['id'],'fisico'=>$r['fisico']===null?null:(string)$r['fisico'],'existencia'=>(string)$r['existencia'],'inicial'=>$r['existencia_inicial'],'revision'=>(int)$r['revision_fila'],'ocupado'=>$r['ocupado_por'],'mio'=>$r['ocupado_token']!==null&&hash_equals($r['ocupado_token'],$token),'capturado_por'=>$r['capturado_por'],'codigo'=>$r['codigo'],'descripcion'=>$r['descripcion'],'rack'=>(int)$r['rack'],'nivel'=>(int)$r['nivel'],'zona'=>(int)$r['zona'],'reverificar'=>(int)$r['reverificar'],'encontrado'=>(int)$r['encontrado_fisico'],'incorporado_auto'=>(int)$r['incorporado_auto'],'conciliacion'=>InventariosMovimientos::saved($r),'contado_en'=>$r['contado_en'],'pendiente'=>$r['pendiente_estado']];
            $this->db->commit();return ['estado'=>$h['estado'],'jornada_id'=>$h['jornada_id'],'version'=>(int)$h['version'],'filas'=>$rows];
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function lockEditable(int $id): array {
        $pre=$this->get($id); if(!empty($pre['jornada_id'])) { $j=(new InventariosControlController($this->db))->jornada((int)$pre['jornada_id'],true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.'); }
        $h=$this->get($id,true); if($h['jornada_id']!==$pre['jornada_id'])throw new DomainException('El conteo cambió de jornada. Recarga.');if($h['estado']!=='EN_PROCESO')throw new DomainException('El conteo está cerrado.');return $h;
    }
    public function renovar(int $id,string $token,array $u): array {
        $this->db->beginTransaction();try{$this->lockEditable($id);
            $this->run('UPDATE inventarios_area_detalle SET reserva_hasta=DATE_ADD(NOW(),INTERVAL 10 MINUTE) WHERE inventario_id=? AND reserva_token=? AND reserva_usuario_id=? AND reserva_hasta>NOW()',[$id,$token,$u['id']]);
            $this->db->commit();return $this->estadoColaborativo($id,$token);
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function reservar(int $id,int $detalle,string $token,array $u,bool $liberar=false): array {
        $this->db->beginTransaction();try{$h=$this->lockEditable($id);
            $r=$detalle===0&&!$liberar?$this->run('SELECT *,reserva_hasta>NOW() vigente FROM inventarios_area_detalle WHERE inventario_id=? AND (fisico IS NULL OR reverificar=1) AND (reserva_hasta IS NULL OR reserva_hasta<=NOW()) ORDER BY zona,codigo,id LIMIT 1 FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC):$this->run('SELECT *,reserva_hasta>NOW() vigente FROM inventarios_area_detalle WHERE id=? AND inventario_id=? FOR UPDATE',[$detalle,$id])->fetch(PDO::FETCH_ASSOC);
            if(!$r)throw new DomainException($detalle===0?'No hay productos pendientes libres.':'Producto no encontrado.');$detalle=(int)$r['id'];
            if(!$liberar && $h['jornada_id']){
                $duplicate=$this->run("SELECT a.id FROM inventarios_area a JOIN inventarios_area_detalle d ON d.inventario_id=a.id WHERE a.jornada_id=? AND a.conteo=? AND a.estado<>'CANCELADO' AND a.id<>? AND d.producto_id=? AND d.rack=? AND d.nivel=? AND d.zona=? LIMIT 1 FOR UPDATE",[$h['jornada_id'],$h['conteo'],$id,$r['producto_id'],$r['rack'],$r['nivel'],$r['zona']])->fetchColumn();
                if($duplicate)throw new DomainException('Este producto está duplicado en el conteo #'.$duplicate.'. Un administrador debe revisar los conteos existentes antes de capturar.');
            }

            $mio=$r['reserva_token']!==null&&hash_equals($r['reserva_token'],$token)&&(int)$r['reserva_usuario_id']===(int)$u['id'];
            if($liberar){if($mio)$this->run('UPDATE inventarios_area_detalle SET reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE id=?',[$detalle]);}
            else {if($r['vigente']&&!$mio)throw new DomainException('Este producto lo está contando '.$r['reserva_usuario'].'.');$this->run('UPDATE inventarios_area_detalle SET reserva_token=?,reserva_usuario_id=?,reserva_usuario=?,reserva_hasta=DATE_ADD(NOW(),INTERVAL 10 MINUTE) WHERE id=?',[$token,$u['id'],$u['nombre'],$detalle]);}
            if(!$liberar||$mio)auditInventarios($this->db,$u,'Virtual',$liberar?'LIBERAR_PRODUCTO':'RESERVAR_PRODUCTO','inventario_area',$id,($liberar?'Liberó ':'Reservó ').$r['codigo'],null,null,['detalle_id'=>$detalle,'producto_id'=>$r['producto_id'],'rack'=>$r['rack'],'nivel'=>$r['nivel'],'zona'=>$r['zona'],'jornada_id'=>$h['jornada_id']]);
            $this->db->commit();return $this->estadoColaborativo($id,$token)+['seleccionado'=>$detalle];
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function all(): array { return $this->run('SELECT a.*, EXISTS(SELECT 1 FROM inventarios_area_bitacora b WHERE b.inventario_id=a.id AND b.accion=\'REUNIDO_NIVEL\') reunido_nivel, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id) total, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id AND d.fisico IS NOT NULL) capturados,(SELECT GROUP_CONCAT(DISTINCT d.capturado_por) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id AND d.fisico IS NOT NULL) participantes FROM inventarios_area a WHERE almacen_id=1 ORDER BY creado_en DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC); }
    public function create(int $rack,int $nivel,int $zona,int $conteo,string $stock,array $u,int $padre=0,int $jornada=0): int {
        $this->db->beginTransaction(); try {
            if(!$jornada)throw new DomainException('Selecciona una jornada activa.'); $j=(new InventariosControlController($this->db))->jornada($jornada,true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');
            // El alcance virtual es siempre rack/nivel completo, por jornada y ronda.
            $zona=0;$stock='todos';
            $over=$this->run("SELECT * FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND rack=? AND nivel=? AND conteo=? AND estado<>'CANCELADO' ORDER BY zona,id FOR UPDATE",[$jornada,$rack,$nivel,$conteo])->fetchAll(PDO::FETCH_ASSOC);
            if($over){
                if(count($over)===1&&(int)$over[0]['zona']===0&&$over[0]['stock']==='todos'){$this->db->commit();return (int)$over[0]['id'];}
                if(!(($u['rol']??'')==='ADMINISTRADOR'||(strtoupper(trim((string)($u['rol']??'')))==='INVENTARIOS'&&(int)($u['almacen_id']??0)===1)))throw new DomainException('No tienes permiso para integrar conteos de Ciudad Hidalgo.');
                $id=$this->reunirNivel($over,$u,$padre);$this->db->commit();return $id;
            }
            if((int)$this->run('SELECT COUNT(*) FROM inventarios_jornadas WHERE cerrado_en IS NULL')->fetchColumn()>1)throw new DomainException('Hay varias jornadas activas. Pide al administrador reunirlas antes de abrir un conteo nuevo. Puedes continuar los existentes.');
            if($padre){$p=$this->get($padre,true);if((int)$p['jornada_id']!==$jornada)throw new DomainException('El conteo vinculado pertenece a otra jornada.');if($conteo<=1 || (int)$p['conteo']!==1 || $p['estado']!=='FINALIZADO' || (int)$p['rack']!==$rack || (int)$p['nivel']!==$nivel || (int)$p['zona']!==$zona) throw new DomainException('El primer conteo vinculado debe estar finalizado y tener la misma ubicación.');}
            $rows=(new InventariosAreaController($this->db))->productos($rack,$nivel,$zona,$stock);
            $this->run('INSERT INTO inventarios_area (rack,nivel,zona,conteo,stock,usuario_id,usuario_nombre,padre_id,jornada_id,creado_en,actualizado_en) VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())',[$rack,$nivel,$zona,$conteo,$stock,$u['id'],$u['nombre'],$padre?:null,$jornada]); $id=(int)$this->db->lastInsertId();
            foreach($rows as $r) $this->run('INSERT INTO inventarios_area_detalle (inventario_id,producto_id,codigo,descripcion,rack,nivel,zona,existencia) VALUES (?,?,?,?,?,?,?,?)',[$id,$r['id'],$r['codigo'],$r['descripcion'],$r['rack'],$r['nivel'],$r['zona'],$r['existencia']]);
            $this->log($id,$u,'CREADO');auditInventarios($this->db,$u,'Virtual','CREAR_CONTEO','inventario_area',$id,'Creó el conteo #'.$id,null,['rack'=>$rack,'nivel'=>$nivel,'zona'=>$zona,'conteo'=>$conteo,'jornada_id'=>$jornada,'productos'=>count($rows)]);$this->db->commit();return $id;
        } catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    // Reutiliza el folio principal y los IDs de detalle. No suma capturas ni borra filas.
    private function reunirNivel(array $heads,array $u,int $padre): int {
        $base=$heads[0];$id=(int)$base['id'];$ids=array_map(fn($h)=>(int)$h['id'],$heads);$marks=implode(',',array_fill(0,count($ids),'?'));
        foreach($heads as $h){if($h['estado']!=='EN_PROCESO'||$h['padre_id']!==null||($padre!==0))throw new DomainException('Hay conteos finalizados o vinculados. Se requiere revisión manual; no se modificó nada.');}
        if($this->run("SELECT id FROM inventarios_area WHERE padre_id IN ($marks) LIMIT 1 FOR UPDATE",$ids)->fetchColumn())throw new DomainException('Existen reconteos vinculados. No se pueden reunir automáticamente.');
        $rows=$this->run("SELECT *,IF(reserva_hasta>NOW(),1,0) vigente FROM inventarios_area_detalle WHERE inventario_id IN ($marks) ORDER BY id FOR UPDATE",$ids)->fetchAll(PDO::FETCH_ASSOC);
        $seen=[];foreach($rows as $r){if($r['vigente'])throw new DomainException('Hay productos reservados. Guarda y libera las capturas antes de reunir.');if((int)$r['rack']!==(int)$base['rack']||(int)$r['nivel']!==(int)$base['nivel'])throw new DomainException('Ubicación incompatible; revisión manual requerida.');$k=$r['producto_id'].':'.$r['zona'];if(isset($seen[$k]))throw new DomainException('Hay productos duplicados entre conteos. No se modificó nada.');$seen[$k]=true;}
        foreach($heads as $h){$old=(int)$h['id'];if($old===$id)continue;
            $this->run('UPDATE inventarios_area_detalle SET inventario_id=?,revision_fila=revision_fila+1,reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE inventario_id=?',[$id,$old]);
            $this->run('UPDATE inventarios_pendientes_localizacion SET inventario_id=? WHERE inventario_id=?',[$id,$old]);
            $this->run("UPDATE inventarios_area SET estado='CANCELADO',version=version+1,actualizado_en=NOW() WHERE id=?",[$old]);
            $this->log($old,$u,'REUNIDO_NIVEL');
            auditInventarios($this->db,$u,'Virtual','REUNIR_NIVEL','inventario_area',$old,'Conteo por zona integrado al nivel #'.$id,['conteo'=>$h],['destino'=>$id],['detalle_ids'=>array_values(array_map(fn($r)=>(int)$r['id'],array_filter($rows,fn($r)=>(int)$r['inventario_id']===$old)))]);
        }
        $this->run("UPDATE inventarios_area SET zona=0,stock='todos',version=version+1,actualizado_en=NOW() WHERE id=?",[$id]);
        $base=$this->get($id,true);
        foreach($this->ubicacionesActuales($base) as $r){$k=$r['id'].':'.$r['zona'];if(!isset($seen[$k])){$this->insertarUbicacion($base,$r,(int)$r['existencia'],0,$u);$seen[$k]=true;}}
        $this->log($id,$u,'AMPLIAR_NIVEL');auditInventarios($this->db,$u,'Virtual','AMPLIAR_NIVEL','inventario_area',$id,'Consolidó el conteo de nivel completo', ['conteos'=>$ids],['zona'=>0,'filas'=>count($seen)]);
        return $id;
    }
    // Referencia para una nueva comprobación física, no para borrar una diferencia.
    public static function referenciaReverificacion(array $r,array $live): array {
        $k=$r['producto_id'].':'.$r['rack'].':'.$r['nivel'].':'.$r['zona'];
        $stock=(int)($live[$k]['existencia']??0);
        return ['stock'=>$stock,'huella'=>hash('sha256',json_encode([$stock,$live[$k]['updated_at']??null],JSON_THROW_ON_ERROR))];
    }
    public function reverificarFinalizado(int $id,int $detalle,int $revision,array $u,string $cantidad,string $huella): void {
        if(!(($u['rol']??'')==='ADMINISTRADOR'||(($u['rol']??'')==='INVENTARIOS'&&(int)($u['almacen_id']??0)===1)))throw new DomainException('Acceso no autorizado.');
        if(!preg_match('/^\d{1,10}$/D',$cantidad)||!preg_match('/^[a-f0-9]{64}$/D',$huella))throw new DomainException('Captura la cantidad física total y consulta la referencia actual.');
        $pre=$this->get($id);if(empty($pre['jornada_id']))throw new DomainException('Conteo sin jornada.');
        $this->db->beginTransaction();try {
            $control=new InventariosControlController($this->db);
            $j=$control->jornada((int)$pre['jornada_id'],true);
            if($j['cerrado_en']||!empty($j['fusionada_en_id']))throw new DomainException('Jornada cerrada o integrada.');
            $h=$this->get($id,true);
            if($h['estado']!=='FINALIZADO'||$h['jornada_id']!==$pre['jornada_id'])throw new DomainException('El conteo cambió. Recarga la página.');
            $r=$this->run('SELECT *,IF(reserva_hasta>NOW(),1,0) vigente FROM inventarios_area_detalle WHERE id=? AND inventario_id=? FOR UPDATE',[$detalle,$id])->fetch(PDO::FETCH_ASSOC);
            if(!$r||$r['fisico']===null||(int)$r['revision_fila']!==$revision||$r['vigente'])throw new DomainException('El producto cambió o está reservado. Recarga antes de verificar.');
            $other=$this->run("SELECT d.id FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO' AND a.conteo>=? AND d.producto_id=? AND d.rack=? AND d.nivel=? AND d.zona=? AND d.id<>? LIMIT 1 FOR UPDATE",[$h['jornada_id'],$h['conteo'],$r['producto_id'],$r['rack'],$r['nivel'],$r['zona'],$detalle])->fetchColumn();
            if($other)throw new DomainException('Existe otro conteo vigente para este producto y ubicación. Verifica la ronda correspondiente.');
            // Serializa con las escrituras de existencias del producto durante esta operación.
            $this->run('SELECT producto_id FROM producto_existencias WHERE producto_id=? FOR UPDATE',[$r['producto_id']])->fetchAll();
            $live=$control->live();$ref=self::referenciaReverificacion($r,$live);
            if(!hash_equals($ref['huella'],$huella))throw new DomainException('La existencia de bodega cambió. Recarga y vuelve a verificar físicamente.');
            $s=$control->resumen((int)$h['jornada_id']);$needs=false;
            foreach($s['productos'] as $p)foreach($p['filas'] as $f)if((int)($f['detalle_id']??0)===$detalle&&!empty($f['revision']))$needs=true;
            if(!$needs&&empty($r['reverificar']))throw new DomainException('Este renglón ya no requiere reverificación. Recarga el conteo.');
            $stock=$ref['stock'];
            $this->run('UPDATE inventarios_area_detalle SET existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=?,fisico=?,contado_en=NOW(),capturado_por=?,capturado_usuario_id=?,existencia_al_contar=?,movimientos_conciliados_json=NULL,reverificar=0,revision_fila=revision_fila+1,reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE id=? AND inventario_id=?',[$stock,$cantidad,$u['nombre'],$u['id'],$stock,$detalle,$id]);
            $this->run('UPDATE inventarios_area SET version=version+1,actualizado_en=NOW() WHERE id=?',[$id]);
            $this->log($id,$u,'REVERIFICAR_FILA');
            $after=$this->run('SELECT * FROM inventarios_area_detalle WHERE id=?',[$detalle])->fetch(PDO::FETCH_ASSOC);
            auditInventarios($this->db,$u,'Virtual','REVERIFICAR_FILA','inventario_area',$id,'Nueva verificación física de '.$r['codigo'],$r,$after,['detalle_id'=>$detalle,'jornada_id'=>$h['jornada_id']]);
            (new InventariosPendientesController($this->db))->sincronizarReverificacion((int)$h['jornada_id'],$id,$detalle,$u,$r);
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function reiniciarFila(int $id,int $detalle,int $revision,array $u,string $token,string $motivo,bool $desdeFinalizado=false): array {
        if(($u['rol']??'')!=='ADMINISTRADOR')throw new DomainException('Solo el administrador puede reiniciar una captura.');
        $motivo=trim($motivo);if($motivo===''||strlen($motivo)>500)throw new DomainException('Indica un motivo de hasta 500 bytes.');
        $this->db->beginTransaction();try{
            // Reabrir el mismo folio solo por petición explícita del administrador.
            if($desdeFinalizado){
                $pre=$this->get($id);$jid=(int)$pre['jornada_id'];
                if(!$jid)throw new DomainException('Conteo sin jornada.');
                $j=(new InventariosControlController($this->db))->jornada($jid,true);
                if($j['cerrado_en']||!empty($j['fusionada_en_id']))throw new DomainException('Jornada cerrada o integrada.');
                $h=$this->get($id,true);
                if((int)$h['jornada_id']!==$jid||$h['estado']!=='FINALIZADO')throw new DomainException('El conteo cambió de estado. Recarga.');
                // No reabrir una ronda de la que depende otra verificación.
                if($this->run("SELECT id FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND estado<>'CANCELADO' AND id<>? AND (padre_id=? OR (rack=? AND nivel=? AND conteo>?)) LIMIT 1 FOR UPDATE",[$jid,$id,$id,$h['rack'],$h['nivel'],$h['conteo']])->fetchColumn())throw new DomainException('Existe una verificación posterior vinculada a este nivel. Reinicia en la ronda vigente.');
            }else{$h=$this->lockEditable($id);}
            $r=$this->run('SELECT *, reserva_hasta>NOW() vigente FROM inventarios_area_detalle WHERE id=? AND inventario_id=? FOR UPDATE',[$detalle,$id])->fetch(PDO::FETCH_ASSOC);
            if(!$r||($r['fisico']===null&&!$r['vigente']))throw new DomainException('El producto ya está pendiente y libre. Actualiza.');
            if((int)$r['revision_fila']!==$revision)throw new DomainException('La captura cambió. Actualiza y revisa antes de reiniciar.');
            if($desdeFinalizado){
                if($this->run("SELECT d.id FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO' AND a.conteo>=? AND d.producto_id=? AND d.rack=? AND d.nivel=? AND d.zona=? AND d.id<>? LIMIT 1 FOR UPDATE",[$jid,$h['conteo'],$r['producto_id'],$r['rack'],$r['nivel'],$r['zona'],$detalle])->fetchColumn())throw new DomainException('Existe otra captura vigente de este producto y ubicación. Revisa ese conteo.');
                if($this->run('SELECT 1 FROM inventarios_pendientes_localizacion WHERE detalle_id=? LIMIT 1',[$detalle])->fetchColumn())throw new DomainException('Este renglón tiene un expediente de revisión. Gestiona el reconteo desde Pendientes.');
                if($this->run('SELECT 1 FROM inventarios_justificaciones WHERE jornada_id=? AND producto_id=? LIMIT 1',[$jid,$r['producto_id']])->fetchColumn())throw new DomainException('El producto tiene una justificación registrada. Revisa esa resolución antes de reabrir.');
            }
            // El administrador puede revocar la reserva de este único renglón.
            // save() exige la revisión y el token vigentes; una captura anterior queda invalidada.
            $before=array_intersect_key($r,array_flip(['fisico','contado_en','capturado_por','capturado_usuario_id','existencia','existencia_al_contar','movimientos_conciliados_json','reverificar','revision_fila','encontrado_fisico','reserva_usuario_id','reserva_usuario','reserva_hasta']));
            $this->run('UPDATE inventarios_area_detalle SET fisico=NULL,contado_en=NULL,capturado_por=NULL,capturado_usuario_id=NULL,reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL,existencia_al_contar=NULL,movimientos_conciliados_json=NULL,reverificar=0,revision_fila=revision_fila+1 WHERE id=? AND inventario_id=?',[$detalle,$id]);
            if($desdeFinalizado){
                $this->run('SELECT producto_id FROM producto_existencias WHERE producto_id=? FOR UPDATE',[$r['producto_id']])->fetchAll();
                $ref=self::referenciaReverificacion($r,(new InventariosControlController($this->db))->live());
                $this->run('UPDATE inventarios_area_detalle SET existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=? WHERE id=? AND inventario_id=?',[$ref['stock'],$detalle,$id]);
                $this->run("UPDATE inventarios_area SET estado='EN_PROCESO',finalizado_en=NULL,version=version+1,actualizado_en=NOW() WHERE id=?",[$id]);
                $this->log($id,$u,'REABRIR_CONTEO');
                auditInventarios($this->db,$u,'Virtual','REABRIR_CONTEO','inventario_area',$id,'Reabrió el folio para volver a contar '.$r['codigo'],['estado'=>$h['estado'],'finalizado_en'=>$h['finalizado_en'],'version'=>$h['version']],['estado'=>'EN_PROCESO','finalizado_en'=>null,'version'=>(int)$h['version']+1],['detalle_id'=>$detalle,'producto_id'=>$r['producto_id'],'jornada_id'=>$h['jornada_id'],'motivo'=>$motivo]);
            }else{$this->run('UPDATE inventarios_area SET version=version+1,actualizado_en=NOW() WHERE id=?',[$id]);}
            $this->log($id,$u,'REINICIAR_FILA');
            auditInventarios($this->db,$u,'Virtual','REINICIAR_FILA','inventario_area',$id,'Reinicio de captura '.$r['codigo'].' en R'.$r['rack'].'N'.$r['nivel'].'Z'.$r['zona'],$before,['fisico'=>null,'existencia'=>$desdeFinalizado?$ref['stock']:$r['existencia'],'revision_fila'=>$revision+1,'reserva_usuario_id'=>null,'reserva_usuario'=>null,'reserva_hasta'=>null],['reserva_revocada'=>(bool)$r['vigente'],'motivo'=>$motivo,'detalle_id'=>$detalle,'producto_id'=>$r['producto_id'],'jornada_id'=>$h['jornada_id'],'rack'=>$r['rack'],'nivel'=>$r['nivel'],'zona'=>$r['zona']]);
            $this->db->commit();return $this->estadoColaborativo($id,$token);
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function save(int $id,int $version,array $counts,string $action,array $u,string $token,bool $confirmarCeros=false): array {
        if(!in_array($action,['guardar','actualizar','finalizar','cancelar'],true)) throw new DomainException('Acción inválida.');
        $this->db->beginTransaction(); try {
            $h=$this->lockEditable($id);$version=(int)$h['version'];$changes=0;$rows=$this->rows($id,true);
            if($action==='cancelar' && (int)$h['usuario_id']!==(int)$u['id'] && ($u['rol']??'')!=='ADMINISTRADOR')throw new DomainException('Solo el creador o administrador puede cancelar.');
            $captureLive=$counts?(new InventariosControlController($this->db))->live():[];
            $map=[];foreach($rows as $r)$map[$r['id']]=$r;
            if($action!=='cancelar')foreach($counts as $key=>$change){
                $r=$map[$key]??null;if(!$r||!is_array($change)||!array_key_exists('valor',$change)||!isset($change['revision'])||!is_int($change['revision'])||$change['revision']<0)throw new DomainException('Producto o cambio inválido.');
                $v=$change['valor'];if($v===null&&$r['fisico']!==null)throw new DomainException('No puedes borrar una captura guardada. Solo el administrador puede reiniciarla mediante su botón.');if($v!==null&&(!is_string($v)||!preg_match('/^\d{1,10}$/D',$v)))throw new DomainException('Cantidad inválida.');
                if((int)$change['revision']!==(int)$r['revision_fila'] || !$r['ocupado_token'] || !hash_equals($r['ocupado_token'],$token) || (int)$r['reserva_usuario_id']!==(int)$u['id'])throw new DomainException('Conflicto en '.$r['codigo'].': vuelve a tomar el producto antes de guardar.');
                $changes++;auditInventarios($this->db,$u,'Virtual','CAPTURAR_EXISTENCIA_FISICA','inventario_area',$id,'Captura de '.$r['codigo'].' en R'.$r['rack'].'N'.$r['nivel'].'Z'.$r['zona'],['fisico'=>$r['fisico']],['fisico'=>$v],['detalle_id'=>$key,'producto_id'=>$r['producto_id'],'codigo'=>$r['codigo'],'jornada_id'=>$h['jornada_id']]);
                 $captureKey=$r['producto_id'].':'.$r['rack'].':'.$r['nivel'].':'.$r['zona'];$baseline=(int)($captureLive[$captureKey]['existencia']??0);
                $needsReview=$v!==null && $baseline!==(int)$r['existencia'];
                $this->run('UPDATE inventarios_area_detalle SET existencia_al_contar=?,movimientos_conciliados_json=NULL,reverificar=?,fisico=?,contado_en=IF(? IS NULL,NULL,NOW()),capturado_por=?,capturado_usuario_id=?,revision_fila=revision_fila+1,reserva_hasta=DATE_ADD(NOW(),INTERVAL 10 MINUTE) WHERE id=? AND inventario_id=?',[$v===null||$needsReview?null:$baseline,$needsReview?1:0,$v,$v,$v===null?null:$u['nombre'],$v===null?null:$u['id'],$key,$id]);
            }
            // El cierre confirma explícitamente la ausencia física de los ceros pendientes.
            // Nunca completar una captura reiniciada, una localización ni una incidencia.
            $ceros=0;
            if($action==='finalizar' && $confirmarCeros && (int)$h['conteo']===1){
                foreach($this->rows($id,true) as $r){
                    if($r['fisico']!==null || (int)$r['existencia']!==0 || $r['existencia_inicial']===null || (int)$r['existencia_inicial']!==0 || !empty($r['reverificar']) || !empty($r['encontrado_fisico']) || !empty($r['incorporado_auto']) || !empty($r['pendiente_estado']) || !empty($r['ocupado_token']))continue;
                    // Read current stock under lock, require an official zero location.
                    $stocks=$this->run("SELECT ubicacion,existencia,updated_at FROM producto_existencias WHERE producto_id=? AND UPPER(TRIM(sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') FOR UPDATE",[$r['producto_id']])->fetchAll(PDO::FETCH_ASSOC);
                    $loc=(int)$r['rack'].':'.(int)$r['nivel'].':'.(int)$r['zona'];$found=false;$safe=true;
                    foreach($stocks as $st){if(InventariosMovimientos::location($st['ubicacion'])!==$loc)continue;$found=true;if((int)$st['existencia']!==0||($st['updated_at']??'')>=$h['creado_en'])$safe=false;}
                    if(!$found||!$safe)continue;
                    $incident=$this->run("SELECT 1 FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.estado<>'CANCELADO' AND d.producto_id=? AND (d.reverificar=1 OR d.encontrado_fisico=1 OR (d.fisico IS NOT NULL AND d.fisico<>d.existencia) OR EXISTS(SELECT 1 FROM inventarios_pendientes_localizacion p WHERE p.detalle_id=d.id)) LIMIT 1",[$h['jornada_id'],$r['producto_id']])->fetchColumn();
                    if($incident)continue;
                    $history=$this->run("SELECT 1 FROM auditoria_movimientos WHERE almacen_id=1 AND entidad='inventario_area' AND accion IN ('REINICIAR_FILA','INCORPORAR_UBICACION','PRODUCTO_ENCONTRADO','CAPTURAR_EXISTENCIA_FISICA') AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.detalle_id'))=? LIMIT 1",[(string)$r['id']])->fetchColumn();
                    if($history)continue;
                    $movement=$this->run("SELECT 1 FROM movimiento_detalle d JOIN movimientos m ON m.id=d.movimiento_id WHERE m.almacen_id=1 AND d.producto_id=? AND (m.created_at>=? OR m.fecha_cancelacion>=?) LIMIT 1",[$r['producto_id'],$h['creado_en'],$h['creado_en']])->fetchColumn();
                    if($movement)continue;
                    $this->run('UPDATE inventarios_area_detalle SET fisico=0,existencia_al_contar=0,contado_en=NOW(),capturado_por=?,capturado_usuario_id=?,revision_fila=revision_fila+1,movimientos_conciliados_json=NULL WHERE id=? AND inventario_id=? AND fisico IS NULL',[$u['nombre'],$u['id'],$r['id'],$id]);
                    auditInventarios($this->db,$u,'Virtual','CONFIRMAR_CERO_AL_FINALIZAR','inventario_area',$id,'Sin existencia en sistema ni en físico en R'.$r['rack'].'N'.$r['nivel'].'Z'.$r['zona'],['fisico'=>null],['fisico'=>0],['detalle_id'=>$r['id'],'producto_id'=>$r['producto_id'],'jornada_id'=>$h['jornada_id'],'confirmacion'=>'Cierre del nivel y verificación física de ceros']);$ceros++;
                }
            }
            if($action==='finalizar'&&!$rows)throw new DomainException('No hay productos contados.');
            if(in_array($action,['finalizar','cancelar'],true))foreach($this->rows($id,true) as $r){if($r['ocupado_token']&&!hash_equals($r['ocupado_token'],$token))throw new DomainException('Otro dispositivo está contando. Espera a que termine.');if($action==='finalizar'&&($r['fisico']===null))throw new DomainException('Todavía hay productos sin contar o por reverificar.');}
            $refresh=[]; $changed=0; $added=0; $outside=0; $refreshAt=null;
            if($action==='actualizar'){
                $live=$this->ubicacionesActuales($h);
                $byKey=[];foreach($live as $r)$byKey[$r['id'].':'.$r['zona']]=(int)$r['existencia'];
                // Conservar todas las capturas; ampliar solamente dentro del filtro de ubicación.
                $known=[];foreach($rows as $r)$known[$r['producto_id'].':'.$r['zona']]=true;
                foreach($live as $r){$key=$r['id'].':'.$r['zona'];if(isset($known[$key]))continue;
                    if($this->otroConteo($h,(int)$r['id'],(int)$r['zona'])){$outside++;continue;}
                    $this->insertarUbicacion($h,$r,(int)$r['existencia'],0,$u);$added++;
                }
                $rows=$this->rows($id,true);$movements=InventariosMovimientos::load($this->db,$rows);$liveFull=(new InventariosControlController($this->db))->live();
                foreach($rows as $r){
                    $key=$r['producto_id'].':'.$r['zona'];$value=$byKey[$key]??0;
                    $original=(int)($r['existencia_inicial']??$r['existencia']);
                    if($value!==(int)$r['existencia']){$changed++;auditInventarios($this->db,$u,'Virtual','ACTUALIZAR_EXISTENCIA_SISTEMA','inventario_area',$id,'Actualizó referencia de '.$r['codigo'].' en R'.$r['rack'].'N'.$r['nivel'].'Z'.$r['zona'],['existencia'=>$r['existencia']],['existencia'=>$value],['detalle_id'=>$r['id'],'producto_id'=>$r['producto_id'],'jornada_id'=>$h['jornada_id']]);}
                    $lk=$r['producto_id'].':'.$r['rack'].':'.$r['nivel'].':'.$r['zona'];
                    $a=InventariosMovimientos::calculate($r,$value,$movements[$r['producto_id']]??[],(string)($liveFull[$lk]['updated_at']??''));
                    $json=json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$rev=$a['revision']!==''?1:0;
                    if($value!==(int)$r['existencia']||$rev!==(int)$r['reverificar']||$json!==$r['movimientos_conciliados_json'])$this->run('UPDATE inventarios_area_detalle SET reverificar=?,movimientos_conciliados_json=?,revision_fila=revision_fila+1,existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=? WHERE id=? AND inventario_id=?',[$rev,$json,$value,$r['id'],$id]);
                    $refresh[]=['id'=>(int)$r['id'],'existencia'=>$value,'inicial'=>$original];
                }
                $refreshAt=$this->run('SELECT NOW()')->fetchColumn();
            }
            if($action==='finalizar'){
                $liveMap=[];foreach($this->ubicacionesActuales($h) as $r)$liveMap[$r['id'].':'.$r['zona']]=$r;
                $finalRows=$this->rows($id,true);$finalMoves=InventariosMovimientos::load($this->db,$finalRows);$finalLive=(new InventariosControlController($this->db))->live();$stored=[];foreach($finalRows as $r){$lk=$r['producto_id'].':'.$r['rack'].':'.$r['nivel'].':'.$r['zona'];$a=InventariosMovimientos::calculate($r,(int)($finalLive[$lk]['existencia']??0),$finalMoves[$r['producto_id']]??[],(string)($finalLive[$lk]['updated_at']??''));if($a['revision']!==''||(!empty($r['reverificar'])&&empty($a['movimientos'])))throw new DomainException('Hay movimientos o incidencias sin conciliar. Actualiza antes de finalizar.');$k=$r['producto_id'].':'.$r['zona'];$stored[$k]=true;$current=(int)($finalLive[$lk]['existencia']??0);if($current!==(int)($liveMap[$k]['existencia']??0))throw new DomainException('Las consultas de existencia no coinciden. Actualiza antes de finalizar.');if($a!==InventariosMovimientos::saved($r)||$current!==(int)$r['existencia']||!empty($r['reverificar'])){ $this->run('UPDATE inventarios_area_detalle SET existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=?,reverificar=0,movimientos_conciliados_json=?,revision_fila=revision_fila+1 WHERE id=? AND inventario_id=?',[$current,json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$r['id'],$id]); auditInventarios($this->db,$u,'Virtual','CONCILIAR_AL_FINALIZAR','inventario_area',$id,'Conciliación al finalizar '.$r['codigo'],['existencia'=>$r['existencia'],'fisico'=>$r['fisico']],['existencia'=>$current,'fisico_original'=>$r['fisico'],'conciliacion'=>$a],['detalle_id'=>$r['id'],'producto_id'=>$r['producto_id'],'jornada_id'=>$h['jornada_id']]); }}
                foreach($liveMap as $k=>$r)if(!isset($stored[$k])&&!$this->otroConteo($h,(int)$r['id'],(int)$r['zona']))throw new DomainException('Hay nuevas ubicaciones o productos. Actualiza antes de finalizar.');
            }
            $estado=$action==='finalizar'?'FINALIZADO':($action==='cancelar'?'CANCELADO':'EN_PROCESO');
            if($estado!=='EN_PROCESO')$this->run('UPDATE inventarios_area_detalle SET reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE inventario_id=?',[$id]);
            $this->run('UPDATE inventarios_area SET estado=?,version=version+1,actualizado_en=NOW(),finalizado_en=IF(?=\'FINALIZADO\',NOW(),NULL) WHERE id=?',[$estado,$estado,$id]);$this->log($id,$u,strtoupper($action));auditInventarios($this->db,$u,'Virtual',strtoupper($action).'_CONTEO','inventario_area',$id,'Acción '.$action.' en conteo #'.$id,['estado'=>$h['estado'],'version'=>$version],['estado'=>$estado,'version'=>$version+1,'capturas_modificadas'=>$changes,'existencias_actualizadas'=>$changed],['jornada_id'=>$h['jornada_id'],'rack'=>$h['rack'],'nivel'=>$h['nivel'],'zona'=>$h['zona']]);$this->db->commit();return $this->estadoColaborativo($id,$token)+['existencias'=>$refresh,'cambiados'=>$changed,'agregados'=>$added,'otros_conteos'=>$outside,'actualizado'=>$refreshAt,'ceros_confirmados'=>$ceros];
        } catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function ubicacionesActuales(array $h): array {
        $raw=$this->run("SELECT p.id,p.codigo,p.descripcion,pe.ubicacion,SUM(COALESCE(pe.existencia,0)) AS existencia FROM producto_existencias pe JOIN productos p ON p.id=pe.producto_id WHERE UPPER(TRIM(COALESCE(pe.sucursal,''))) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') AND (p.estado=1 OR pe.existencia<>0) AND UPPER(TRIM(pe.ubicacion)) LIKE ? GROUP BY p.id,p.codigo,p.descripcion,pe.ubicacion",['R'.$h['rack'].'N'.$h['nivel'].'Z%'])->fetchAll(PDO::FETCH_ASSOC);
        $rows=InventariosAreaController::ordenar($raw,(int)$h['rack'],(int)$h['nivel'],(int)$h['zona'],'todos');
        // Zero-stock additions outside the original scope are not countable new stock.
        // Existing detail rows are preserved by the refresh loop; their reference falls back to zero.
        $scope=[];
        if(!empty($h['jornada_id']))foreach($this->run('SELECT producto_id,zona FROM inventarios_jornada_alcance WHERE jornada_id=? AND rack=? AND nivel=?',[$h['jornada_id'],$h['rack'],$h['nivel']])->fetchAll(PDO::FETCH_ASSOC) as $r)$scope[$r['producto_id'].':'.$r['zona']]=true;
        return array_values(array_filter($rows,static fn($r)=>(int)$r['existencia']!==0||isset($scope[$r['id'].':'.$r['zona']])));
    }
    private function otroConteo(array $h,int $pid,int $zona): int {
        if(!$h['jornada_id'])return 0;
        return (int)$this->run("SELECT a.id FROM inventarios_area a JOIN inventarios_area_detalle d ON d.inventario_id=a.id WHERE a.jornada_id=? AND a.conteo=? AND a.estado<>'CANCELADO' AND a.id<>? AND d.producto_id=? AND d.rack=? AND d.nivel=? AND d.zona=? LIMIT 1 FOR UPDATE",[$h['jornada_id'],$h['conteo'],$h['id'],$pid,$h['rack'],$h['nivel'],$zona])->fetchColumn();
    }
    private function insertarUbicacion(array $h,array $r,int $stock,int $found,array $u): int {
        $this->run('INSERT INTO inventarios_area_detalle (inventario_id,producto_id,codigo,descripcion,rack,nivel,zona,existencia,existencia_inicial,encontrado_fisico) VALUES (?,?,?,?,?,?,?,?,?,?)',[$h['id'],$r['id'],$r['codigo'],$r['descripcion'],$h['rack'],$h['nivel'],$r['zona'],$stock,$stock,$found]);
        $detail=(int)$this->db->lastInsertId();
        auditInventarios($this->db,$u,'Virtual',$found?'PRODUCTO_ENCONTRADO':'INCORPORAR_UBICACION','inventario_area',$h['id'],'Agregó '.$r['codigo'].' en R'.$h['rack'].'N'.$h['nivel'].'Z'.$r['zona'],null,['existencia'=>$stock,'fisico'=>null],['detalle_id'=>$detail,'producto_id'=>$r['id'],'jornada_id'=>$h['jornada_id']]);return $detail;
    }
    public function buscarCatalogo(string $texto): array {
        $texto=trim($texto);if(strlen($texto)<2||strlen($texto)>255)throw new DomainException('Escribe al menos dos caracteres.');
        $exact=$this->run('SELECT id,codigo,codigo_barras,descripcion FROM productos WHERE codigo=? OR codigo_barras=? ORDER BY id LIMIT 31',[$texto,$texto])->fetchAll(PDO::FETCH_ASSOC);
        if($exact)return $exact;
        $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$texto).'%';
        return $this->run("SELECT id,codigo,codigo_barras,descripcion FROM productos WHERE codigo LIKE ? ESCAPE '!' OR codigo_barras LIKE ? ESCAPE '!' OR descripcion LIKE ? ESCAPE '!' ORDER BY descripcion,id LIMIT 30",[$like,$like,$like])->fetchAll(PDO::FETCH_ASSOC);
    }
    // Read-only catalog lookup, independent of the selected count and its reservations.
    public function consultaFlotante(int $pid,int $jornada): array {
        if($pid<=0)throw new DomainException('Selecciona un producto.');
        $p=$this->run('SELECT id,codigo,codigo_barras,descripcion,existencia_bodega FROM productos WHERE id=?',[$pid])->fetch(PDO::FETCH_ASSOC);
        if(!$p)throw new DomainException('Producto no encontrado.');
        $raw=$this->run("SELECT ubicacion, SUM(existencia) existencia FROM producto_existencias WHERE producto_id=? AND UPPER(TRIM(sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') GROUP BY ubicacion ORDER BY ubicacion",[$pid])->fetchAll(PDO::FETCH_ASSOC);
        $counts=$jornada?$this->run("SELECT d.id,d.rack,d.nivel,d.zona,d.fisico,d.capturado_por,d.encontrado_fisico,d.reverificar,a.id conteo_id,a.conteo ronda,a.estado FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO' AND d.producto_id=? ORDER BY d.rack,d.nivel,d.zona,a.conteo DESC",[$jornada,$pid])->fetchAll(PDO::FETCH_ASSOC):[];
        return ['producto'=>$p,'ubicaciones'=>$raw,'total'=>array_sum(array_column($raw,'existencia')),'capturas'=>$counts];
    }
    public function eliminarUbicacionErronea(int $id,int $detalle,int $revision,array $u,string $motivo): void {
        if(($u['rol']??'')!=='ADMINISTRADOR')throw new DomainException('Solo el administrador puede eliminar ubicaciones erróneas.');
        $motivo=trim($motivo);if($motivo===''||strlen($motivo)>500)throw new DomainException('Indica el motivo (máximo 500 bytes).');
        $this->db->beginTransaction();try{
            $pre=$this->get($id);$jid=(int)$pre['jornada_id'];if(!$jid)throw new DomainException('Conteo sin jornada.');
            $j=(new InventariosControlController($this->db))->jornada($jid,true);if($j['cerrado_en']||$j['fusionada_en_id'])throw new DomainException('Jornada cerrada o integrada.');
            $h=$this->get($id,true);if((int)$h['jornada_id']!==$jid||!in_array($h['estado'],['EN_PROCESO','FINALIZADO'],true))throw new DomainException('Conteo no disponible.');
            $r=$this->run('SELECT *, IF(reserva_hasta>NOW(),1,0) vigente FROM inventarios_area_detalle WHERE id=? AND inventario_id=? FOR UPDATE',[$detalle,$id])->fetch(PDO::FETCH_ASSOC);
            if(!$r||(int)$r['revision_fila']!==$revision)throw new DomainException('La fila no existe o pudo cambiar. Recarga.');
            $auto=isset($this->incorporacionesAutomaticas([$r])[(string)$r['id']]);
            if(!(int)$r['encontrado_fisico']&&!$auto)throw new DomainException('No hay evidencia de que la ubicación se incorporó durante el inventario.');
            if($r['vigente'])throw new DomainException('Hay una reserva activa. Libera primero el producto.');
            if((int)$r['existencia']!==0||(int)($r['existencia_inicial']??0)!==0)throw new DomainException('La ubicación tiene existencia registrada o histórica. No se puede eliminar.');
            $raw=$this->run("SELECT ubicacion,existencia FROM producto_existencias WHERE producto_id=? AND UPPER(TRIM(sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') FOR UPDATE",[$r['producto_id']])->fetchAll(PDO::FETCH_ASSOC);
            foreach($raw as $official)if(preg_match('/^R(\d+)N(\d+)Z(\d+)(?:\s*-\s*.+)?$/i',trim((string)$official['ubicacion']),$m)&&(int)$m[1]===(int)$r['rack']&&(int)$m[2]===(int)$r['nivel']&&(int)$m[3]===(int)$r['zona']&&(!$auto||$official['existencia']===null||(int)$official['existencia']!==0))throw new DomainException('La ubicación oficial está protegida. No se puede eliminar desde inventarios.');
            if($this->run('SELECT 1 FROM inventarios_jornada_alcance WHERE jornada_id=? AND producto_id=? AND rack=? AND nivel=? AND zona=? LIMIT 1',[$jid,$r['producto_id'],$r['rack'],$r['nivel'],$r['zona']])->fetchColumn())throw new DomainException('La ubicación pertenece al alcance original.');
            if($this->run('SELECT 1 FROM inventarios_pendientes_localizacion WHERE detalle_id=?',[$detalle])->fetchColumn())throw new DomainException('Tiene un expediente de revisión. Resuélvelo antes de eliminar.');
            if($this->run('SELECT 1 FROM inventarios_justificaciones WHERE jornada_id=? AND producto_id=? LIMIT 1',[$jid,$r['producto_id']])->fetchColumn())throw new DomainException('El producto tiene una justificación registrada. Requiere revisión administrativa.');
            if($this->run("SELECT 1 FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.estado<>'CANCELADO' AND d.producto_id=? AND d.rack=? AND d.nivel=? AND d.zona=? AND d.id<>? LIMIT 1",[$jid,$r['producto_id'],$r['rack'],$r['nivel'],$r['zona'],$detalle])->fetchColumn())throw new DomainException('Hay otro conteo de esa ubicación.');
            if($this->run("SELECT 1 FROM auditoria_movimientos WHERE almacen_id=1 AND accion='LOCALIZAR_DIFERENCIA' AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.jornada_id'))=? AND JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.origen_detalle'))=? LIMIT 1",[(string)$jid,(string)$detalle])->fetchColumn())throw new DomainException('Esta fila es origen de otra localización. Revísala primero.');
            if($h['estado']==='FINALIZADO'&&(int)$this->run('SELECT COUNT(*) FROM inventarios_area_detalle WHERE inventario_id=?',[$id])->fetchColumn()<=1)throw new DomainException('No se puede dejar vacío un conteo finalizado.');
            unset($r['reserva_token']);auditInventarios($this->db,$u,'Virtual','ELIMINAR_UBICACION_ERRONEA','inventario_area',$id,'Retiró una ubicación incorporada por error: '.$r['codigo'],$r,null,['detalle_id'=>$detalle,'producto_id'=>$r['producto_id'],'jornada_id'=>$jid,'motivo'=>$motivo]);
            $this->run('DELETE FROM inventarios_area_detalle WHERE id=? AND inventario_id=?',[$detalle,$id]);
            $this->run('UPDATE inventarios_area SET version=version+1,actualizado_en=NOW() WHERE id=?',[$id]);$this->log($id,$u,'ELIMINAR_UBICACION_ERRONEA');$this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function validarZonaEncontrada(array $h,int $zona): void {
        $rack=(int)$h['rack'];$nivel=(int)$h['nivel'];$max=[1=>22,2=>20,3=>20,4=>16,5=>15,6=>22,7=>1,8=>1,9=>1];$min=$nivel===3&&in_array($rack,[4,5],true)?10:1;
        if($zona<$min||$zona>($max[$rack]??0)||((int)$h['zona']!==0&&(int)$h['zona']!==$zona))throw new DomainException('La zona debe pertenecer al conteo abierto. Abre el conteo de la ubicación real.');
    }
    private function fichaEncontrado(array $h,int $pid,int $zona): array {
        if($zona!==0)$this->validarZonaEncontrada($h,$zona);
        if(!$h['jornada_id'])throw new DomainException('El conteo debe pertenecer a una jornada.');
        $p=$this->run('SELECT id,codigo,descripcion,existencia_bodega FROM productos WHERE id=?',[$pid])->fetch(PDO::FETCH_ASSOC);
        if(!$p)throw new DomainException('Producto no encontrado.');
        $raw=$this->run("SELECT ubicacion,existencia FROM producto_existencias WHERE producto_id=? AND UPPER(TRIM(sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') ORDER BY ubicacion",[$pid])->fetchAll(PDO::FETCH_ASSOC);
        $loc=[];$total=0;$invalid=0;
        foreach($raw as $r){$v=(int)$r['existencia'];$total+=$v;if(!preg_match('/^R(\d+)N(\d+)Z(\d+)(?:\s*-\s*.+)?$/i',trim($r['ubicacion']??''),$m)){$invalid+=$v;continue;}$k=(int)$m[1].':'.(int)$m[2].':'.(int)$m[3];$loc[$k]=($loc[$k]??0)+$v;}
        $counts=$this->run("SELECT d.id,d.rack,d.nivel,d.zona,d.fisico,d.capturado_por,d.contado_en,d.reverificar,d.revision_fila,IF(d.reserva_hasta>NOW(),d.reserva_usuario,NULL) ocupado,a.id conteo_id,a.conteo ronda,a.estado FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.estado<>'CANCELADO' AND d.producto_id=? ORDER BY a.conteo DESC,a.id DESC,d.id",[$h['jornada_id'],$pid])->fetchAll(PDO::FETCH_ASSOC);
        $out=[];$sum=0;$duplicate=false;$seen=[];$target=$h['rack'].':'.$h['nivel'].':'.$zona;$existing=null;
        foreach($counts as $r){$k=$r['rack'].':'.$r['nivel'].':'.$r['zona'];$rk=$k.':'.$r['ronda'];if(isset($seen[$rk]))$duplicate=true;$seen[$rk]=true;if($k===$target&&(int)$r['ronda']===(int)$h['conteo'])$existing=$r;if(!isset($out[$k])){$out[$k]=$r;$sum+=(int)($r['fisico']??0);}if(!isset($loc[$k]))$loc[$k]=0;}
        ksort($loc,SORT_NATURAL);$rows=[];foreach($loc as $k=>$v){$r=$out[$k]??null;$rows[]=['ubicacion'=>$k,'sistema'=>$v,'captura'=>$r];}
        $data=['producto'=>$p,'total_ubicaciones'=>$total,'sin_ubicacion'=>$invalid,'fisico_acumulado'=>$sum,'filas'=>$rows,'duplicado'=>$duplicate,'destino'=>$zona===0?null:$target,'existente'=>$existing,'jornada'=>(int)$h['jornada_id'],'ronda'=>(int)$h['conteo']];
        $data['huella']=hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));return $data;
    }
    public function consultarEncontrado(int $id,int $pid,int $zona): array {
        $this->db->beginTransaction();try{$h=$this->lockEditable($id);$data=$this->fichaEncontrado($h,$pid,$zona);$this->db->commit();return $data;}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function encontrado(int $id,int $pid,int $zona,string $token,array $u,string $huella): array {
        $this->db->beginTransaction();try{$h=$this->lockEditable($id);$rack=(int)$h['rack'];$nivel=(int)$h['nivel'];$max=[1=>22,2=>20,3=>20,4=>16,5=>15,6=>22,7=>1,8=>1,9=>1];$min=$nivel===3&&in_array($rack,[4,5],true)?10:1;
            if($zona<$min||$zona>($max[$rack]??0)||((int)$h['zona']!==0&&(int)$h['zona']!==$zona))throw new DomainException('La zona debe pertenecer al conteo abierto. Abre el conteo de la ubicación real.');
            $ficha=$this->fichaEncontrado($h,$pid,$zona);if(!hash_equals($ficha['huella'],$huella))throw new DomainException('La información cambió. Consulta nuevamente el producto antes de agregarlo.');
            if($ficha['duplicado'])throw new DomainException('Hay conteos duplicados previos de este producto. Pide al administrador revisarlos.');
            $r=$ficha['producto'];$r['zona']=$zona;
            $other=$this->otroConteo($h,(int)$r['id'],$zona);if($other)throw new DomainException('Ya existe en el conteo #'.$other.'. Continúa desde la bitácora.');
            $detail=(int)$this->run('SELECT id FROM inventarios_area_detalle WHERE inventario_id=? AND producto_id=? AND zona=? FOR UPDATE',[$id,$r['id'],$zona])->fetchColumn();
            if(!$detail){$stock=0;foreach((new InventariosControlController($this->db))->live() as $l)if((int)$l['producto_id']===(int)$r['id']&&(int)$l['rack']===$rack&&(int)$l['nivel']===$nivel&&(int)$l['zona']===$zona)$stock=(int)$l['existencia'];$detail=$this->insertarUbicacion($h,$r,$stock,1,$u);$this->run('UPDATE inventarios_area SET version=version+1,actualizado_en=NOW() WHERE id=?',[$id]);}
            $this->db->commit();return $this->estadoColaborativo($id,$token)+['seleccionado'=>$detail];
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    /** Preview and register a physical count in another location, under the same journey lock. */
    public function enviarPendiente(int $id,int $detalle,int $rev,array $u,string $motivo,string $token): array {
        (new InventariosPendientesController($this->db))->enviar($id,$detalle,$rev,$u,$motivo);return $this->estadoColaborativo($id,$token);
    }
    public function localizarDiferencia(int $id,int $detalle,int $rack,int $nivel,int $zona,array $u,string $token,?string $cantidad=null,string $huella=''): array {
        $this->db->beginTransaction();try{
            $pre=$this->get($id);if(!$pre['jornada_id'])throw new DomainException('Conteo sin jornada.');
            $j=(new InventariosControlController($this->db))->jornada((int)$pre['jornada_id'],true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');
            $h=$this->get($id,true);if($h['jornada_id']!==$pre['jornada_id']||($h['estado']!=='EN_PROCESO'&&($h['estado']!=='FINALIZADO'||!$this->run("SELECT 1 FROM inventarios_pendientes_localizacion WHERE detalle_id=? AND inventario_id=? AND estado IN ('PENDIENTE','RECONTEO')",[$detalle,$id])->fetchColumn())))throw new DomainException('Conteo no disponible para localización.');
            if(!$h['jornada_id'])throw new DomainException('El conteo debe pertenecer a una jornada.');
            $source=$this->run('SELECT * FROM inventarios_area_detalle WHERE id=? AND inventario_id=? FOR UPDATE',[$detalle,$id])->fetch(PDO::FETCH_ASSOC);
            if(!$source||$source['fisico']===null)throw new DomainException('Guarda primero el conteo original.');
            $pid=(int)$source['producto_id'];$round=(int)$h['conteo'];$journey=(int)$h['jornada_id'];
            $max=[1=>22,2=>20,3=>20,4=>16,5=>15,6=>22,7=>1,8=>1,9=>1];
            $min=$nivel===3&&in_array($rack,[4,5],true)?10:1;
            if(!isset($max[$rack])||$nivel<1||$nivel>3||($rack>=7&&$nivel!==1)||$zona<$min||$zona>$max[$rack])throw new DomainException('Selecciona una ubicación física válida.');
            if($rack===(int)$source['rack']&&$nivel===(int)$source['nivel']&&$zona===(int)$source['zona'])throw new DomainException('La ubicación encontrada debe ser diferente a la original.');
            if($this->run("SELECT d.id FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.estado<>'CANCELADO' AND a.conteo>? AND d.producto_id=? AND ((d.rack=? AND d.nivel=? AND d.zona=?) OR (d.rack=? AND d.nivel=? AND d.zona=?)) LIMIT 1",[$journey,$round,$pid,$source['rack'],$source['nivel'],$source['zona'],$rack,$nivel,$zona])->fetchColumn())throw new DomainException('Existe un reconteo posterior. Usa la ronda vigente.');
            $global=$this->fichaEncontrado($h,$pid,0);if($global['duplicado'])throw new DomainException('Hay conteos duplicados. Solicita revisión al administrador.');
            $live=(new InventariosControlController($this->db))->live();
            $sk=$pid.':'.$source['rack'].':'.$source['nivel'].':'.$source['zona'];$dk=$pid.':'.$rack.':'.$nivel.':'.$zona;
            $current=(int)($live[$sk]['existencia']??0);$stock=(int)($live[$dk]['existencia']??0);
            $moves=InventariosMovimientos::load($this->db,[$source]);$a=InventariosMovimientos::calculate($source,$current,$moves[$pid]??[],(string)($live[$sk]['updated_at']??''));
            // A verified empty zero-stock origin can locate merchandise without claiming a shortage.
            $origenCero=$current===0&&(int)$source['existencia']===0&&(int)$source['fisico']===0&&(int)$a['diferencia']===0;
            if($a['revision']!==''||$a['diferencia']===null||($a['diferencia']>=0&&!$origenCero))throw new DomainException('El origen no tiene un faltante comparable ni una ubicación vacía verificada. Actualiza y reverifica primero.');
            if(!empty($source['reserva_hasta'])&&$this->run('SELECT 1 FROM inventarios_area_detalle WHERE id=? AND reserva_hasta>NOW()',[$detalle])->fetchColumn())throw new DomainException('El origen está reservado. Libera la captura antes de localizar.');
            $heads=$this->run("SELECT * FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND conteo=? AND rack=? AND nivel=? AND estado<>'CANCELADO' ORDER BY id FOR UPDATE",[$journey,$round,$rack,$nivel])->fetchAll(PDO::FETCH_ASSOC);
            if(count($heads)>1||($heads&&(int)$heads[0]['zona']!==0))throw new DomainException('El destino tiene conteos antiguos por zona. Abre el rack y nivel completo desde Nuevo conteo para reunirlos antes de localizar.');
            $dest=$heads[0]??null;
            $target=$this->run("SELECT d.*,a.estado,IF(d.reserva_hasta>NOW(),1,0) vigente FROM inventarios_area_detalle d JOIN inventarios_area a ON a.id=d.inventario_id WHERE a.jornada_id=? AND a.almacen_id=1 AND a.conteo=? AND a.estado<>'CANCELADO' AND d.producto_id=? AND d.rack=? AND d.nivel=? AND d.zona=? FOR UPDATE",[$journey,$round,$pid,$rack,$nivel,$zona])->fetchAll(PDO::FETCH_ASSOC);
            if(count($target)>1)throw new DomainException('Hay renglones duplicados en destino. Solicita revisión al administrador.');
            $t=$target[0]??null;if($t&&(!$dest||(int)$dest['id']!==(int)$t['inventario_id']))throw new DomainException('El renglón destino no corresponde al alcance del conteo.');
            $block=$t&&$t['fisico']!==null?'Esta ubicación ya fue contada. Consulta la captura existente; no se sumarán piezas.':($dest&&$dest['estado']!=='EN_PROCESO'?'El destino está finalizado. Abre un reconteo mediante el flujo normal.':($t&&!empty($t['vigente'])?'La ubicación está reservada por otro dispositivo. Libérala antes de registrar.':''));
            if(!$dest&&((int)$this->run('SELECT COUNT(*) FROM inventarios_jornadas WHERE cerrado_en IS NULL')->fetchColumn()>1))$block='Hay varias jornadas activas. Reúnelas antes de crear el conteo destino.';
            $data=['producto'=>$global['producto'],'filas'=>$global['filas'],'origen'=>['ubicacion'=>$source['rack'].':'.$source['nivel'].':'.$source['zona'],'sistema'=>$current,'fisico'=>(int)$source['fisico'],'faltante'=>-$a['diferencia'],'revision'=>(int)$source['revision_fila']],'destino'=>['ubicacion'=>$rack.':'.$nivel.':'.$zona,'sistema'=>$stock,'conteo_id'=>$dest?(int)$dest['id']:null,'fisico'=>$t['fisico']??null,'responsable'=>$t['capturado_por']??null,'revision'=>$t['revision_fila']??null,'actualizado'=>$live[$dk]['updated_at']??null],'bloqueo'=>$block];
            $data['huella']=hash('sha256',json_encode([$data,$global['huella'],$a,$live[$sk]['updated_at']??null],JSON_THROW_ON_ERROR));
            if($cantidad===null){$this->db->commit();return $data;}
            if(!hash_equals($data['huella'],$huella))throw new DomainException('Cambió la información. Consulta de nuevo antes de registrar.');
            if($block!=='')throw new DomainException($block);
            if(!preg_match('/^\d{1,10}$/D',$cantidad)||(int)$cantidad<=0)throw new DomainException('Indica la cantidad física total encontrada.');
            if(!$dest){
                // Preparar el nivel completo; la zona pertenece únicamente al detalle.
                $this->run('INSERT INTO inventarios_area (rack,nivel,zona,conteo,stock,usuario_id,usuario_nombre,jornada_id,creado_en,actualizado_en) VALUES (?,?,?,?,?,?,?,?,NOW(),NOW())',[$rack,$nivel,0,$round,'todos',$u['id'],$u['nombre'],$journey]);
                $dest=$this->get((int)$this->db->lastInsertId(),true);$destId=(int)$dest['id'];
                foreach($this->ubicacionesActuales($dest) as $row)$this->insertarUbicacion($dest,$row,(int)$row['existencia'],0,$u);
                $this->log($destId,$u,'CREADO');auditInventarios($this->db,$u,'Virtual','CREAR_CONTEO','inventario_area',$destId,'Conteo de nivel completo desde Localizar diferencia',null,['jornada_id'=>$journey,'rack'=>$rack,'nivel'=>$nivel,'zona'=>0,'conteo'=>$round]);
            }
            $destId=(int)$dest['id'];
            $targetId=(int)$this->run('SELECT id FROM inventarios_area_detalle WHERE inventario_id=? AND producto_id=? AND zona=? FOR UPDATE',[$destId,$pid,$zona])->fetchColumn();
            if(!$targetId){$row=$global['producto'];$row['zona']=$zona;$targetId=$this->insertarUbicacion($dest,$row,$stock,1,$u);}
            $changed=$this->run('UPDATE inventarios_area_detalle SET existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=?,existencia_al_contar=?,fisico=?,contado_en=NOW(),capturado_por=?,capturado_usuario_id=?,encontrado_fisico=1,reverificar=0,movimientos_conciliados_json=NULL,revision_fila=revision_fila+1,reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE id=? AND fisico IS NULL AND (reserva_hasta IS NULL OR reserva_hasta<=NOW())',[$stock,$stock,$cantidad,$u['nombre'],$u['id'],$targetId])->rowCount();
            if($changed!==1)throw new DomainException('Otro dispositivo ya tomó o guardó este producto. Consulta nuevamente.');
            $this->run('UPDATE inventarios_area SET version=version+1,actualizado_en=NOW() WHERE id=?',[$destId]);
            $this->log($destId,$u,'LOCALIZAR_DIFERENCIA');
            auditInventarios($this->db,$u,'Virtual','LOCALIZAR_DIFERENCIA','inventario_area',$destId,'Registró '.$source['codigo'].' en ubicación física real',null,['fisico'=>$cantidad,'existencia'=>$stock],['jornada_id'=>$journey,'producto_id'=>$pid,'origen_conteo'=>$id,'origen_detalle'=>$detalle,'destino_detalle'=>$targetId,'origen'=>$data['origen']['ubicacion'],'destino'=>$data['destino']['ubicacion']]);
            $this->db->commit();return ['destino_conteo'=>$destId,'destino_detalle'=>$targetId,'cantidad'=>(int)$cantidad,'ubicacion'=>$data['destino']['ubicacion']];
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function logs(int $id): array { return $this->run('SELECT usuario_nombre,accion,creado_en FROM inventarios_area_bitacora WHERE inventario_id=? ORDER BY id DESC',[$id])->fetchAll(PDO::FETCH_ASSOC); }
}
