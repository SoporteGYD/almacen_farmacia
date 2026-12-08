<?php
require_once __DIR__.'/InventariosAreaController.php';
require_once __DIR__.'/../helpers/inventarios_audit.php';
require_once __DIR__.'/InventariosControlController.php';
class InventariosBitacoraController {
    private PDO $db;
    public function __construct() { $this->db=(new Database())->connect(); }
    private function run(string $sql,array $params=[]): PDOStatement { $s=$this->db->prepare($sql); $s->execute($params); return $s; }
    private function log(int $id,array $u,string $action): void { $this->run('INSERT INTO inventarios_area_bitacora (inventario_id,usuario_id,usuario_nombre,accion,creado_en) VALUES (?,?,?,?,NOW())',[$id,$u['id'],$u['nombre'],$action]); }
    public function get(int $id,bool $lock=false): array { $r=$this->run('SELECT * FROM inventarios_area WHERE id=? AND almacen_id=1'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC); if(!$r) throw new DomainException('Conteo no encontrado.'); return $r; }
    public function rows(int $id,bool $lock=false): array { return $this->run('SELECT *, IF(reserva_hasta>NOW(),reserva_usuario,NULL) ocupado_por, IF(reserva_hasta>NOW(),reserva_token,NULL) ocupado_token FROM inventarios_area_detalle WHERE inventario_id=? ORDER BY zona,codigo,id'.($lock?' FOR UPDATE':''),[$id])->fetchAll(PDO::FETCH_ASSOC); }
    public function estadoColaborativo(int $id,string $token): array {
        $this->db->beginTransaction();try{
            $h=$this->get($id);$rows=[];
            foreach($this->rows($id) as $r)$rows[]=['id'=>(int)$r['id'],'fisico'=>$r['fisico']===null?null:(string)$r['fisico'],'existencia'=>(string)$r['existencia'],'inicial'=>$r['existencia_inicial'],'revision'=>(int)$r['revision_fila'],'ocupado'=>$r['ocupado_por'],'mio'=>$r['ocupado_token']!==null&&hash_equals($r['ocupado_token'],$token),'capturado_por'=>$r['capturado_por'],'codigo'=>$r['codigo'],'descripcion'=>$r['descripcion'],'rack'=>(int)$r['rack'],'nivel'=>(int)$r['nivel'],'zona'=>(int)$r['zona'],'reverificar'=>(int)$r['reverificar'],'encontrado'=>(int)$r['encontrado_fisico']];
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
    public function all(): array { return $this->run('SELECT a.*, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id) total, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id AND d.fisico IS NOT NULL) capturados,(SELECT GROUP_CONCAT(DISTINCT d.capturado_por) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id AND d.fisico IS NOT NULL) participantes FROM inventarios_area a WHERE almacen_id=1 ORDER BY creado_en DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC); }
    public function create(int $rack,int $nivel,int $zona,int $conteo,string $stock,array $u,int $padre=0,int $jornada=0): int {
        $this->db->beginTransaction(); try {
            if(!$jornada)throw new DomainException('Selecciona una jornada activa.'); $j=(new InventariosControlController($this->db))->jornada($jornada,true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');
            // Serializado por el bloqueo de jornada: no duplicar un mismo alcance y ronda.
            $over=$this->run("SELECT id,zona,stock,estado FROM inventarios_area WHERE jornada_id=? AND almacen_id=1 AND rack=? AND nivel=? AND conteo=? AND estado<>'CANCELADO' AND (zona=0 OR ?=0 OR zona=?) ORDER BY id",[$jornada,$rack,$nivel,$conteo,$zona,$zona])->fetchAll(PDO::FETCH_ASSOC);
            if($over){foreach($over as $existing){if(((int)$existing['zona']===$zona || ((int)$existing['zona']===0 && $zona>0)) && ($existing['stock']===$stock || $existing['stock']==='todos')){ $this->db->commit();return (int)$existing['id']; }}throw new DomainException('Hay un conteo de zona que se superpone (#'.$over[0]['id'].'). Continúa desde la bitácora o selecciona una zona que no esté cubierta.');}
            if((int)$this->run('SELECT COUNT(*) FROM inventarios_jornadas WHERE cerrado_en IS NULL')->fetchColumn()>1)throw new DomainException('Hay varias jornadas activas. Pide al administrador reunirlas antes de abrir un conteo nuevo. Puedes continuar los existentes.');
            if($padre){$p=$this->get($padre,true);if((int)$p['jornada_id']!==$jornada)throw new DomainException('El conteo vinculado pertenece a otra jornada.');if($conteo<=1 || (int)$p['conteo']!==1 || $p['estado']!=='FINALIZADO' || (int)$p['rack']!==$rack || (int)$p['nivel']!==$nivel || (int)$p['zona']!==$zona) throw new DomainException('El primer conteo vinculado debe estar finalizado y tener la misma ubicación.');}
            $rows=(new InventariosAreaController($this->db))->productos($rack,$nivel,$zona,$stock);
            $this->run('INSERT INTO inventarios_area (rack,nivel,zona,conteo,stock,usuario_id,usuario_nombre,padre_id,jornada_id,creado_en,actualizado_en) VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())',[$rack,$nivel,$zona,$conteo,$stock,$u['id'],$u['nombre'],$padre?:null,$jornada]); $id=(int)$this->db->lastInsertId();
            foreach($rows as $r) $this->run('INSERT INTO inventarios_area_detalle (inventario_id,producto_id,codigo,descripcion,rack,nivel,zona,existencia) VALUES (?,?,?,?,?,?,?,?)',[$id,$r['id'],$r['codigo'],$r['descripcion'],$r['rack'],$r['nivel'],$r['zona'],$r['existencia']]);
            $this->log($id,$u,'CREADO');auditInventarios($this->db,$u,'Virtual','CREAR_CONTEO','inventario_area',$id,'Creó el conteo #'.$id,null,['rack'=>$rack,'nivel'=>$nivel,'zona'=>$zona,'conteo'=>$conteo,'jornada_id'=>$jornada,'productos'=>count($rows)]);$this->db->commit();return $id;
        } catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function save(int $id,int $version,array $counts,string $action,array $u,string $token): array {
        if(!in_array($action,['guardar','actualizar','finalizar','cancelar'],true)) throw new DomainException('Acción inválida.');
        $this->db->beginTransaction(); try {
            $h=$this->lockEditable($id);$version=(int)$h['version'];$changes=0;$rows=$this->rows($id,true);
            if($action==='cancelar' && (int)$h['usuario_id']!==(int)$u['id'] && ($u['rol']??'')!=='ADMINISTRADOR')throw new DomainException('Solo el creador o administrador puede cancelar.');
            $map=[];foreach($rows as $r)$map[$r['id']]=$r;
            if($action!=='cancelar')foreach($counts as $key=>$change){
                $r=$map[$key]??null;if(!$r||!is_array($change)||!array_key_exists('valor',$change)||!isset($change['revision'])||!is_int($change['revision'])||$change['revision']<0)throw new DomainException('Producto o cambio inválido.');
                $v=$change['valor'];if($v!==null&&(!is_string($v)||!preg_match('/^\d{1,10}$/D',$v)))throw new DomainException('Cantidad inválida.');
                if((int)$change['revision']!==(int)$r['revision_fila'] || !$r['ocupado_token'] || !hash_equals($r['ocupado_token'],$token) || (int)$r['reserva_usuario_id']!==(int)$u['id'])throw new DomainException('Conflicto en '.$r['codigo'].': vuelve a tomar el producto antes de guardar.');
                $changes++;auditInventarios($this->db,$u,'Virtual','CAPTURAR_EXISTENCIA_FISICA','inventario_area',$id,'Captura de '.$r['codigo'].' en R'.$r['rack'].'N'.$r['nivel'].'Z'.$r['zona'],['fisico'=>$r['fisico']],['fisico'=>$v],['detalle_id'=>$key,'producto_id'=>$r['producto_id'],'codigo'=>$r['codigo'],'jornada_id'=>$h['jornada_id']]);
                $this->run('UPDATE inventarios_area_detalle SET reverificar=0,fisico=?,contado_en=IF(? IS NULL,NULL,NOW()),capturado_por=?,capturado_usuario_id=?,revision_fila=revision_fila+1,reserva_hasta=DATE_ADD(NOW(),INTERVAL 10 MINUTE) WHERE id=? AND inventario_id=?',[$v,$v,$v===null?null:$u['nombre'],$v===null?null:$u['id'],$key,$id]);
            }
            if($action==='finalizar'&&!$rows)throw new DomainException('No hay productos contados.');
            if(in_array($action,['finalizar','cancelar'],true))foreach($this->rows($id,true) as $r){if($r['ocupado_token']&&!hash_equals($r['ocupado_token'],$token))throw new DomainException('Otro dispositivo está contando. Espera a que termine.');if($action==='finalizar'&&($r['fisico']===null||(int)$r['reverificar']))throw new DomainException('Todavía hay productos sin contar o por reverificar.');}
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
                foreach($rows as $r){
                    $key=$r['producto_id'].':'.$r['zona'];$value=$byKey[$key]??0;
                    $original=(int)($r['existencia_inicial']??$r['existencia']);
                    if($value!==(int)$r['existencia']){$changed++;auditInventarios($this->db,$u,'Virtual','ACTUALIZAR_EXISTENCIA_SISTEMA','inventario_area',$id,'Actualizó referencia de '.$r['codigo'].' en R'.$r['rack'].'N'.$r['nivel'].'Z'.$r['zona'],['existencia'=>$r['existencia']],['existencia'=>$value],['detalle_id'=>$r['id'],'producto_id'=>$r['producto_id'],'jornada_id'=>$h['jornada_id']]);}
                    if($value!==(int)$r['existencia'])$this->run('UPDATE inventarios_area_detalle SET reverificar=IF(fisico IS NULL,0,1),revision_fila=revision_fila+1,existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=? WHERE id=? AND inventario_id=?',[$value,$r['id'],$id]);
                    $refresh[]=['id'=>(int)$r['id'],'existencia'=>$value,'inicial'=>$original];
                }
                $refreshAt=$this->run('SELECT NOW()')->fetchColumn();
            }
            if($action==='finalizar'){
                $liveMap=[];foreach($this->ubicacionesActuales($h) as $r)$liveMap[$r['id'].':'.$r['zona']]=$r;
                $stored=[];foreach($this->rows($id,true) as $r){$k=$r['producto_id'].':'.$r['zona'];$stored[$k]=true;if((int)$r['existencia']!==(int)($liveMap[$k]['existencia']??0))throw new DomainException('Cambió la existencia durante el conteo. Actualiza y vuelve a verificar.');}
                foreach($liveMap as $k=>$r)if(!isset($stored[$k])&&!$this->otroConteo($h,(int)$r['id'],(int)$r['zona']))throw new DomainException('Hay nuevas ubicaciones o productos. Actualiza antes de finalizar.');
            }
            $estado=$action==='finalizar'?'FINALIZADO':($action==='cancelar'?'CANCELADO':'EN_PROCESO');
            if($estado!=='EN_PROCESO')$this->run('UPDATE inventarios_area_detalle SET reserva_token=NULL,reserva_usuario_id=NULL,reserva_usuario=NULL,reserva_hasta=NULL WHERE inventario_id=?',[$id]);
            $this->run('UPDATE inventarios_area SET estado=?,version=version+1,actualizado_en=NOW(),finalizado_en=IF(?=\'FINALIZADO\',NOW(),NULL) WHERE id=?',[$estado,$estado,$id]);$this->log($id,$u,strtoupper($action));auditInventarios($this->db,$u,'Virtual',strtoupper($action).'_CONTEO','inventario_area',$id,'Acción '.$action.' en conteo #'.$id,['estado'=>$h['estado'],'version'=>$version],['estado'=>$estado,'version'=>$version+1,'capturas_modificadas'=>$changes,'existencias_actualizadas'=>$changed],['jornada_id'=>$h['jornada_id'],'rack'=>$h['rack'],'nivel'=>$h['nivel'],'zona'=>$h['zona']]);$this->db->commit();return $this->estadoColaborativo($id,$token)+['existencias'=>$refresh,'cambiados'=>$changed,'agregados'=>$added,'otros_conteos'=>$outside,'actualizado'=>$refreshAt];
        } catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function ubicacionesActuales(array $h): array {
        $raw=$this->run("SELECT p.id,p.codigo,p.descripcion,pe.ubicacion,SUM(COALESCE(pe.existencia,0)) AS existencia FROM producto_existencias pe JOIN productos p ON p.id=pe.producto_id WHERE UPPER(TRIM(COALESCE(pe.sucursal,''))) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO') AND (p.estado=1 OR pe.existencia<>0) AND UPPER(TRIM(pe.ubicacion)) LIKE ? GROUP BY p.id,p.codigo,p.descripcion,pe.ubicacion",['R'.$h['rack'].'N'.$h['nivel'].'Z%'])->fetchAll(PDO::FETCH_ASSOC);
        return InventariosAreaController::ordenar($raw,(int)$h['rack'],(int)$h['nivel'],(int)$h['zona'],'todos');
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
    public function logs(int $id): array { return $this->run('SELECT usuario_nombre,accion,creado_en FROM inventarios_area_bitacora WHERE inventario_id=? ORDER BY id DESC',[$id])->fetchAll(PDO::FETCH_ASSOC); }
}
