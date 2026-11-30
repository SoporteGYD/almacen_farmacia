<?php
require_once __DIR__.'/InventariosAreaController.php';
class InventariosBitacoraController {
    private PDO $db;
    public function __construct() { $this->db=(new Database())->connect(); }
    private function run(string $sql,array $params=[]): PDOStatement { $s=$this->db->prepare($sql); $s->execute($params); return $s; }
    private function log(int $id,array $u,string $action): void { $this->run('INSERT INTO inventarios_area_bitacora (inventario_id,usuario_id,usuario_nombre,accion,creado_en) VALUES (?,?,?,?,NOW())',[$id,$u['id'],$u['nombre'],$action]); }
    public function get(int $id,bool $lock=false): array { $r=$this->run('SELECT * FROM inventarios_area WHERE id=? AND almacen_id=1'.($lock?' FOR UPDATE':''),[$id])->fetch(PDO::FETCH_ASSOC); if(!$r) throw new DomainException('Conteo no encontrado.'); return $r; }
    public function rows(int $id): array { return $this->run('SELECT * FROM inventarios_area_detalle WHERE inventario_id=? ORDER BY zona,codigo,id',[$id])->fetchAll(PDO::FETCH_ASSOC); }
    public function all(): array { return $this->run('SELECT a.*, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id) total, (SELECT COUNT(*) FROM inventarios_area_detalle d WHERE d.inventario_id=a.id AND d.fisico IS NOT NULL) capturados FROM inventarios_area a WHERE almacen_id=1 ORDER BY creado_en DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC); }
    public function create(int $rack,int $nivel,int $zona,int $conteo,string $stock,array $u,int $padre=0): int {
        $this->db->beginTransaction(); try {
            if($padre){$p=$this->get($padre,true);if($conteo<=1 || (int)$p['conteo']!==1 || $p['estado']!=='FINALIZADO' || (int)$p['rack']!==$rack || (int)$p['nivel']!==$nivel || (int)$p['zona']!==$zona) throw new DomainException('El primer conteo vinculado debe estar finalizado y tener la misma ubicación.');}
            $rows=(new InventariosAreaController($this->db))->productos($rack,$nivel,$zona,$stock); if(!$rows) throw new DomainException('No hay productos para esta selección.');
            $this->run('INSERT INTO inventarios_area (rack,nivel,zona,conteo,stock,usuario_id,usuario_nombre,padre_id,creado_en,actualizado_en) VALUES (?,?,?,?,?,?,?,?,NOW(),NOW())',[$rack,$nivel,$zona,$conteo,$stock,$u['id'],$u['nombre'],$padre?:null]); $id=(int)$this->db->lastInsertId();
            foreach($rows as $r) $this->run('INSERT INTO inventarios_area_detalle (inventario_id,producto_id,codigo,descripcion,rack,nivel,zona,existencia) VALUES (?,?,?,?,?,?,?,?)',[$id,$r['id'],$r['codigo'],$r['descripcion'],$r['rack'],$r['nivel'],$r['zona'],$r['existencia']]);
            $this->log($id,$u,'CREADO');$this->db->commit();return $id;
        } catch(Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function save(int $id,int $version,array $counts,string $action,array $u): int {
        if(!in_array($action,['guardar','finalizar','cancelar'],true)) throw new DomainException('Acción inválida.');
        $this->db->beginTransaction(); try {
            $h=$this->get($id,true);if($h['estado']!=='EN_PROCESO') throw new DomainException('El conteo está cerrado.');if((int)$h['version']!==$version) throw new DomainException('Otro dispositivo guardó cambios. Copia tus cantidades y recarga antes de continuar.');
            if($action!=='cancelar'){
                $rows=$this->rows($id);if(count($counts)!==count($rows)) throw new DomainException('La lista de productos no coincide.');
                foreach($rows as $r){$key=$r['id'];if(!array_key_exists($key,$counts)) throw new DomainException('Falta un producto.');$v=$counts[$key];if($v!==null && (!is_string($v)||!preg_match('/^\d{1,10}$/D',$v))) throw new DomainException('Cantidad inválida.');if($action==='finalizar' && $v===null) throw new DomainException('Captura todos los productos antes de finalizar.');$this->run('UPDATE inventarios_area_detalle SET fisico=? WHERE id=? AND inventario_id=?',[$v,$key,$id]);}
            }
            $estado=$action==='finalizar'?'FINALIZADO':($action==='cancelar'?'CANCELADO':'EN_PROCESO');
            $this->run('UPDATE inventarios_area SET estado=?,version=version+1,actualizado_en=NOW(),finalizado_en=IF(?=\'FINALIZADO\',NOW(),NULL) WHERE id=?',[$estado,$estado,$id]);$this->log($id,$u,strtoupper($action));$this->db->commit();return $version+1;
        } catch(Throwable $e){$this->db->rollBack();throw $e;}
    }
    public function logs(int $id): array { return $this->run('SELECT usuario_nombre,accion,creado_en FROM inventarios_area_bitacora WHERE inventario_id=? ORDER BY id DESC',[$id])->fetchAll(PDO::FETCH_ASSOC); }
}
