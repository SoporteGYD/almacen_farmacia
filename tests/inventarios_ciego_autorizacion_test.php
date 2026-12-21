<?php
// Tests of controller security boundaries with an in-memory PDO double (no production access).
require_once __DIR__.'/../app/controllers/InventariosCiegoController.php';
class CiegoFakePDO extends PDO {
 public bool $active=false; public bool $closed=true; public bool $historical=false; public array $permit=[]; public array $events=[]; private bool $transaction=false;
 public function __construct(){}
 public function beginTransaction():bool{$this->transaction=true;return true;}
 public function commit():bool{$this->transaction=false;return true;}
 public function rollBack():bool{$this->transaction=false;return true;}
 public function inTransaction():bool{return $this->transaction;}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new CiegoFakeStmt($this,$query);}
}
class CiegoFakeStmt extends PDOStatement {
 private array $rows=[]; private int $idx=0;
 public function __construct(private CiegoFakePDO $db,private string $sql){}
 public function execute(?array $params=null):bool{
  $s=$this->sql;$d=$this->db;$this->idx=0;$this->rows=[];
  if(str_starts_with($s,'SELECT id FROM inventarios_ciego_jornadas WHERE activa=1'))$this->rows=$d->active?[['id'=>3]]:[];
  elseif(str_starts_with($s,'SELECT ciclo_id FROM'))$this->rows=[['ciclo_id'=>1]];
  elseif(str_starts_with($s,'SELECT * FROM inventarios_ciego_ciclos'))$this->rows=[['id'=>1,'cerrado_en'=>null,'nombre'=>'Jornada']];
  elseif(str_starts_with($s,'SELECT * FROM inventarios_ciego_autorizacion'))$this->rows=$d->permit?[$d->permit]:[];
  elseif(str_starts_with($s,'SELECT finalizado_en FROM inventarios_ciego_revision'))$this->rows=$d->historical?[['finalizado_en'=>'2026-12-15 12:00:00']]:[];
  elseif(str_starts_with($s,'SELECT * FROM inventarios_ciego_revision'))$this->rows=[];
  elseif(str_starts_with($s,'SELECT resumen_json FROM inventarios_ciego_jornadas'))$this->rows=[['resumen_json'=>'{"alcance":"SELECTIVO","filas":[],"productos":[],"totales":[]}']];
  elseif(str_starts_with($s,'SELECT cerrado_en,resumen_json FROM inventarios_ciego_jornadas'))$this->rows=[['cerrado_en'=>$d->closed?'2026-12-15 10:00:00':null,'resumen_json'=>'{"alcance":"SELECTIVO","filas":[],"productos":[],"totales":[]}']];
  elseif(str_starts_with($s,'SELECT cerrado_en FROM inventarios_ciego_jornadas'))$this->rows=[['cerrado_en'=>$d->closed?'2026-12-15 10:00:00':null]];
  elseif(str_starts_with($s,'SELECT id,nombre,creado_en,usuario_nombre,cerrado_en,cierre_nombre FROM inventarios_ciego_jornadas WHERE'))$this->rows=[['id'=>1,'nombre'=>'Conteo','creado_en'=>'2026-12-15','usuario_nombre'=>'Usuario','cerrado_en'=>$d->closed?'2026-12-15 10:00:00':null,'cierre_nombre'=>'Usuario']];
  elseif(str_starts_with($s,'SELECT id,producto_id,codigo,descripcion,ubicacion,fisico,usuario_nombre,contado_en,nota,version FROM'))$this->rows=[['id'=>2,'producto_id'=>10,'codigo'=>'123','descripcion'=>'P','ubicacion'=>'R1N1Z01','fisico'=>5,'usuario_nombre'=>'Usuario','contado_en'=>'2026-12-15','nota'=>'','version'=>1]];
  elseif(str_starts_with($s,'INSERT INTO inventarios_ciego_autorizacion'))$d->permit=['solicitado_en'=>'2026-12-15 11:00:00','solicitado_por'=>$params[2],'impresion_confirmada_en'=>'2026-12-15 11:00:00'];
  elseif(str_starts_with($s,'UPDATE inventarios_ciego_autorizacion'))$d->permit+=['autorizado_en'=>'2026-12-15 11:01:00','autorizado_por'=>$params[1]];
  elseif(str_starts_with($s,'SELECT cerrado_en FROM inventarios_ciego_ciclos'))$this->rows=[['cerrado_en'=>null]];
  elseif(str_starts_with($s,'INSERT INTO inventarios_ciego_revision'))$this->rows=[];
  elseif(str_starts_with($s,'SELECT a.id,a.fecha'))$this->rows=[];
  elseif(str_starts_with($s,'INSERT INTO inventarios_ciego_auditoria'))$d->events[]=$params;
  elseif(str_starts_with($s,'SELECT id,referencia FROM inventarios_ciego_detalle'))$this->rows=[['id'=>2,'referencia'=>7]];
  elseif(str_starts_with($s,'SELECT p.id producto_id'))$this->rows=[['producto_id'=>10,'codigo'=>'123','descripcion'=>'P','ubicacion'=>'R1N1Z01','existencia'=>6,'updated_at'=>'2026-12-15']];
  elseif(str_starts_with($s,'SELECT d.*,d.jornada_id')||str_starts_with($s,'SELECT r.*,j.id folio'))$this->rows=[];
  elseif($s==='SELECT NOW()')$this->rows=[['now'=>'2026-12-15 12:00:00']];
  elseif(str_starts_with($s,'SELECT j.id,j.nombre'))$this->rows=[];
  else throw new RuntimeException('Consulta inesperada: '.$s);
  return true;
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[$this->idx++]??false;}
 public function fetchColumn(int $column=0):mixed{$r=$this->fetch();return $r===false?false:array_values($r)[$column];}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$db=new CiegoFakePDO();$admin=new InventariosCiegoController(['id'=>1,'nombre'=>'Admin','rol'=>'ADMINISTRADOR'],$db);$inv=new InventariosCiegoController(['id'=>2,'nombre'=>'Inventarios','rol'=>'INVENTARIOS','almacen_id'=>1],$db);
$n=0;function checkCiego($name,$condition){global $n;if(!$condition)throw new RuntimeException($name);$n++;echo "OK $name\n";}
function blockedCiego(callable $f):bool{try{$f();return false;}catch(DomainException){return true;}}
checkCiego('Revisión disponible sin autorización',isset($inv->revision(1)['productos']));
checkCiego('Historial disponible sin autorización',$inv->historialRevision(1)===[]);
$db->closed=false;checkCiego('No se reverifica un conteo abierto',blockedCiego(fn()=>$inv->revision(1)));checkCiego('No se guarda revisión de conteo abierto',blockedCiego(fn()=>$inv->guardarRevision(1,['accion'=>'rev_cerrar','rev_version'=>0,'confirmar'=>'1'])));
$db->closed=true;$db->active=true;checkCiego('Inventarios no consulta resultados durante captura',blockedCiego(fn()=>$inv->revision(1)));checkCiego('Historial bloqueado durante captura',blockedCiego(fn()=>$inv->historialRevision(1)));checkCiego('No se guarda revisión durante captura',blockedCiego(fn()=>$inv->guardarRevision(1,['accion'=>'rev_cerrar','rev_version'=>0,'confirmar'=>'1'])));checkCiego('Admin supervisa resultados',isset($admin->consultar(1)['resultados']));checkCiego('Admin tampoco guarda revisión durante captura',blockedCiego(fn()=>$admin->guardarRevision(1,['accion'=>'rev_cerrar','rev_version'=>0,'confirmar'=>'1'])));
$db->active=false;$inv->guardarRevision(1,['accion'=>'rev_cerrar','rev_version'=>0,'confirmar'=>'1']);checkCiego('Cierre de revisión auditado sin autorización',$db->events[0][3]==='INVENTARIOS'&&$db->events[0][4]==='REV_CERRAR');
$db->closed=false;$open=$inv->consultar(1);checkCiego('Inventarios conserva captura ciega',!isset($open['supervision'])&&!isset($open['capturas'][0]['referencia']));checkCiego('Admin conserva supervisión',isset($admin->consultar(1)['supervision']));echo "$n pruebas correctas\n";
