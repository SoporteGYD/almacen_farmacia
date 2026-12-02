<?php
require_once __DIR__.'/InventariosAreaController.php';
require_once __DIR__.'/InventariosControlController.php';
class InventariosBitacoraController {
    private PDO $db;
    public function __construct() { $this->db=(new Database())->connect(); }
    private function run(string $sql,array $params=[]): PDOStatement { $s=$this->db->prepare($sql); $s->execute($params); return $s; }
    private function log(int $id,array $u,string $action): void { $this->run('INSERT INTO inventarios_area_bitacora (inventario_id,usuario_id,usuario_nombre,accion,creado_en) VALUES (?,?,?,?,NOW())',[$id,$u['id'],$u['nombre'],$action]); }
    public function get(int $id,bool $lock=false): array { $r=$this->run('SELECT * FROM inventarios_area WHERE id=? AND almacen_id=1'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC); if(!$r) throw new DomainException('Conteo no encontrado.'); return $r; }
    public function rows(int $id): array { return $this->run('SELECT * FROM inventarios_area_detalle WHERE inventario_id=? ORDER BY zona,codigo,id',[$id])->fetchAll(PDO::FETCH_ASSOC); }
    public function all(): array { return $this->run('SELECT a.*, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id) total, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id AND d.fisico IS NOT NULL) capturados FROM inventarios_area a WHERE almacen_id=1 ORDER BY creado_en DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC); }
    public function create(int $rack,int $nivel,int $zona,int $conteo,string $stock,array $u,int $padre=0,int $jornada=0): int {
        $this->db->beginTransaction(); try {
            if(!$jornada)throw new DomainException('Selecciona una jornada activa.'); $j=(new InventariosControlController($this->db))->jornada($jornada,true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');
            if($padre){$p=$this->get($padre,true);if((int)$p['jornada_id']!==$jornada)throw new DomainException('El conteo vinculado pertenece a otra jornada.');if($conteo<=1 || (int)$p['conteo']!==1 || $p['estado']!=='FINALIZADO' || (int)$p['rack']!==$rack || (int)$p['nivel']!==$nivel || (int)$p['zona']!==$zona) throw new DomainException('El primer conteo vinculado debe estar finalizado y tener la misma ubicación.');}
            $rows=(new InventariosAreaController($this->db))->productos($rack,$nivel,$zona,$stock); if(!$rows) throw new DomainException('No hay productos para esta selección.');
            $this->run('INSERT INTO inventarios_area (rack,nivel,zona,conteo,stock,usuario_id,usuario_nombre,padre_id,jornada_id,creado_en,actualizado_en) VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())',[$rack,$nivel,$zona,$conteo,$stock,$u['id'],$u['nombre'],$padre?:null,$jornada]); $id=(int)$this->db->lastInsertId();
            foreach($rows as $r) $this->run('INSERT INTO inventarios_area_detalle (inventario_id,producto_id,codigo,descripcion,rack,nivel,zona,existencia) VALUES (?,?,?,?,?,?,?,?)',[$id,$r['id'],$r['codigo'],$r['descripcion'],$r['rack'],$r['nivel'],$r['zona'],$r['existencia']]);
            $this->log($id,$u,'CREADO');$this->db->commit();return $id;
        } catch(Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function save(int $id,int $version,array $counts,string $action,array $u): array {
        if(!in_array($action,['guardar','actualizar','finalizar','cancelar'],true)) throw new DomainException('Acción inválida.');
        $this->db->beginTransaction(); try {
            $pre=$this->get($id);if(!empty($pre['jornada_id'])){$j=(new InventariosControlController($this->db))->jornada((int)$pre['jornada_id'],true);if($j['cerrado_en'])throw new DomainException('Jornada cerrada.');}$h=$this->get($id,true);if($h['estado']!=='EN_PROCESO') throw new DomainException('El conteo está cerrado.');if((int)$h['version']!==$version) throw new DomainException('Otro dispositivo guardó cambios. Copia tus cantidades y recarga antes de continuar.');
            if($action!=='cancelar'){
                $rows=$this->rows($id);if(count($counts)!==count($rows)) throw new DomainException('La lista de productos no coincide.');
                foreach($rows as $r){$key=$r['id'];if(!array_key_exists($key,$counts)) throw new DomainException('Falta un producto.');$v=$counts[$key];if($v!==null && (!is_string($v)||!preg_match('/^\d{1,10}$/D',$v))) throw new DomainException('Cantidad inválida.');if($action==='finalizar' && $v===null) throw new DomainException('Captura todos los productos antes de finalizar.');$this->run('UPDATE inventarios_area_detalle SET contado_en=CASE WHEN NOT (fisico <=> ?) THEN IF(? IS NULL,NULL,NOW()) ELSE contado_en END,fisico=? WHERE id=? AND inventario_id=?',[$v,$v,$v,$key,$id]);}
            }
            $refresh=[]; $changed=0; $refreshAt=null;
            if($action==='actualizar'){
                // Misma agrupación por producto y zona, incluso si un producto fue desactivado.
                $sql="SELECT p.id,p.codigo,p.descripcion,pe.ubicacion,SUM(COALESCE(pe.existencia,0)) AS existencia
                      FROM producto_existencias pe INNER JOIN productos p ON p.id=pe.producto_id
                      WHERE UPPER(TRIM(COALESCE(pe.sucursal,''))) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO')
                      AND UPPER(TRIM(pe.ubicacion)) LIKE ? GROUP BY p.id,p.codigo,p.descripcion,pe.ubicacion";
                $raw=$this->run($sql,['R'.$h['rack'].'N'.$h['nivel'].'Z%'])->fetchAll(PDO::FETCH_ASSOC);
                $live=InventariosAreaController::ordenar($raw,(int)$h['rack'],(int)$h['nivel'],(int)$h['zona'],'todos');
                $byKey=[];foreach($live as $r)$byKey[$r['id'].':'.$r['zona']]=(int)$r['existencia'];
                // No quitar filas por el filtro de stock ni agregar otras: conservar alcance y capturas.
                foreach($rows as $r){
                    $key=$r['producto_id'].':'.$r['zona'];$value=$byKey[$key]??0;
                    $original=(int)($r['existencia_inicial']??$r['existencia']);
                    if($value!==(int)$r['existencia'])$changed++;
                    $this->run('UPDATE inventarios_area_detalle SET existencia_inicial=COALESCE(existencia_inicial,existencia),existencia=? WHERE id=? AND inventario_id=?',[$value,$r['id'],$id]);
                    $refresh[]=['id'=>(int)$r['id'],'existencia'=>$value,'inicial'=>$original];
                }
                $refreshAt=$this->run('SELECT NOW()')->fetchColumn();
            }
            $estado=$action==='finalizar'?'FINALIZADO':($action==='cancelar'?'CANCELADO':'EN_PROCESO');
            $this->run('UPDATE inventarios_area SET estado=?,version=version+1,actualizado_en=NOW(),finalizado_en=IF(?=\'FINALIZADO\',NOW(),NULL) WHERE id=?',[$estado,$estado,$id]);$this->log($id,$u,strtoupper($action));$this->db->commit();return ['version'=>$version+1,'existencias'=>$refresh,'cambiados'=>$changed,'actualizado'=>$refreshAt];
        } catch(Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function logs(int $id): array { return $this->run('SELECT usuario_nombre,accion,creado_en FROM inventarios_area_bitacora WHERE inventario_id=? ORDER BY id DESC',[$id])->fetchAll(PDO::FETCH_ASSOC); }
}
