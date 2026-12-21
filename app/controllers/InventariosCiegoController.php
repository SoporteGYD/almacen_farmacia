<?php
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../helpers/inventarios_ciego_resultados.php';
require_once __DIR__.'/../helpers/inventarios_ciego_revision.php';
require_once __DIR__.'/../helpers/inventarios_ciego_general.php';
require_once __DIR__.'/../helpers/inventarios_audit.php';
final class InventariosCiegoController {
 private PDO $db; private array $u;
 public function __construct(array $u,?PDO $db=null){if(!self::permitido($u))throw new DomainException('Acceso denegado.');$this->u=$u;$this->db=$db??(new Database())->connect();}
 public static function permitido(array $u):bool{return ($u['rol']??'')==='ADMINISTRADOR'||(($u['rol']??'')==='INVENTARIOS'&&(int)($u['almacen_id']??0)===1);}
 private function q(string $sql,array $args=[]):PDOStatement{$s=$this->db->prepare($sql);$s->execute($args);return $s;}
 private function tx(callable $fn){$this->db->beginTransaction();try{$x=$fn();$this->db->commit();return $x;}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}}
 private function audit(int $id,string $accion,array $data):void{$this->q('INSERT INTO inventarios_ciego_auditoria(jornada_id,usuario_id,usuario_nombre,usuario_rol,accion,datos) VALUES(?,?,?,?,?,?)',[$id,$this->u['id'],$this->u['nombre'],$this->u['rol'],$accion,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);}
 private function live(?int $pid=null):array{
  $sql="SELECT p.id producto_id,p.codigo,p.descripcion,pe.ubicacion,pe.existencia,pe.updated_at FROM producto_existencias pe JOIN productos p ON p.id=pe.producto_id WHERE UPPER(TRIM(pe.sucursal)) COLLATE utf8mb4_general_ci IN ('CIUDAD HIDALGO','CD HIDALGO')";
  $raw=$this->q($sql.($pid!==null?' AND p.id=?':''),$pid!==null?[$pid]:[])->fetchAll();$out=[];
  foreach($raw as $r){$r['ubicacion']=InventariosCiegoResultados::ubicacion((string)$r['ubicacion']);$k=InventariosCiegoResultados::key($r);if(!isset($out[$k])){$out[$k]=$r;$out[$k]['existencia']=0;}$out[$k]['existencia']+=(int)$r['existencia'];$out[$k]['updated_at']=max($out[$k]['updated_at']??'',$r['updated_at']??'');}return $out;
 }
 public function conteoActivo():int{return (int)$this->q('SELECT id FROM inventarios_ciego_jornadas WHERE activa=1')->fetchColumn();}
 private function esAdmin():bool{return $this->u['rol']==='ADMINISTRADOR';}
 private function sinConteoActivo():void{if($this->conteoActivo())throw new DomainException('Primero finaliza el conteo ciego activo. Los resultados y reverificaciones permanecen ocultos.');}
 public function historialRevision(int $id):array {
  if(!$this->esAdmin())$this->sinConteoActivo();
  $this->revisionBase($id);
  return $this->q("SELECT a.id,a.fecha,a.usuario_nombre,a.usuario_rol,a.accion,a.datos FROM inventarios_ciego_auditoria a WHERE a.jornada_id=? AND a.accion IN ('REV_CAPTURAR','REV_LOCALIZAR','REV_ACLARAR','REV_CERRAR') ORDER BY a.id DESC",[$id])->fetchAll(PDO::FETCH_ASSOC);
 }
 public function lista():array{return $this->q('SELECT id,nombre,creado_en,usuario_nombre,cerrado_en,cierre_nombre FROM inventarios_ciego_jornadas ORDER BY id DESC')->fetchAll();}
 private function abierta(int $id):array{$this->cicloAbierto($this->cicloDe($id));$j=$this->q('SELECT id,nombre,creado_en,cerrado_en FROM inventarios_ciego_jornadas WHERE id=? FOR UPDATE',[$id])->fetch();if(!$j||$j['cerrado_en'])throw new DomainException('La jornada no está activa.');return $j;}
 public function buscar(string $term,int $pagina=1,bool $catalogo=false):array{
  $term=trim($term);$pagina=max(1,min(100000,$pagina));$limit=40;$offset=($pagina-1)*$limit;
  if(strlen($term)>150||(!$catalogo&&$term===''))return ['productos'=>[],'mas'=>false,'pagina'=>$pagina];
  $where=[];$args=[];$order='descripcion,id';$orderArgs=[];
  if($term!==''){
   $like=static fn(string $v):string=>'%'.str_replace(['!','%','_'],['!!','!%','!_'],$v).'%';
   $code=static fn(string $col):string=>"REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(TRIM($col),' ',''),'-',''),CHAR(9),''),CHAR(13),''),CHAR(10),'')";
   $normalized=preg_replace('/[\s-]+/u','',$term)??$term;
   $c=$code('codigo');$b=$code('codigo_barras');
   $where[]="(codigo LIKE ? ESCAPE '!' OR codigo_barras LIKE ? ESCAPE '!' OR descripcion LIKE ? ESCAPE '!' OR $c LIKE ? ESCAPE '!' OR $b LIKE ? ESCAPE '!')";
   $args=[$like($term),$like($term),$like($term),$like($normalized?:$term),$like($normalized?:$term)];
   $order="CASE WHEN TRIM(codigo)=? OR TRIM(codigo_barras)=? THEN 0 WHEN $c=? OR $b=? THEN 1 ELSE 2 END,descripcion,id";
   $orderArgs=[$term,$term,$normalized,$normalized];
  }
  $sql='SELECT id,codigo,codigo_barras,descripcion FROM productos'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY '.$order.' LIMIT '.($limit+1).' OFFSET '.$offset;
  $rows=$this->q($sql,array_merge($args,$orderArgs))->fetchAll(PDO::FETCH_ASSOC);$mas=count($rows)>$limit;
  return ['productos'=>array_slice($rows,0,$limit),'mas'=>$mas,'pagina'=>$pagina];
 }

 public function crear(string $name,int $cid):int{$name=trim($name);if($name===''||strlen($name)>150)throw new DomainException('Indica un nombre de hasta 150 caracteres.');return $this->tx(function()use($name,$cid){$this->cicloAbierto($cid);if($this->q('SELECT id FROM inventarios_ciego_jornadas WHERE activa=1')->fetchColumn())throw new DomainException('Ya existe un conteo activo.');$this->q('INSERT INTO inventarios_ciego_jornadas(nombre,usuario_id,usuario_nombre) VALUES(?,?,?)',[$name,$this->u['id'],$this->u['nombre']]);$id=(int)$this->db->lastInsertId();$this->q('INSERT INTO inventarios_ciego_ciclo_conteos(conteo_id,ciclo_id) VALUES(?,?)',[$id,$cid]);foreach($this->live() as $r){if(!(int)$r['existencia'])continue;$this->q('INSERT INTO inventarios_ciego_alcance(jornada_id,producto_id,ubicacion,codigo,descripcion,existencia) VALUES(?,?,?,?,?,?)',[$id,$r['producto_id'],$r['ubicacion'],$r['codigo'],$r['descripcion'],$r['existencia']]);}$this->audit($id,'CREAR',['nombre'=>$name]);return $id;});}
 public function consultar(int $id):array{$j=$this->q('SELECT id,nombre,creado_en,usuario_nombre,cerrado_en,cierre_nombre FROM inventarios_ciego_jornadas WHERE id=?',[$id])->fetch();if(!$j)throw new DomainException('Jornada inexistente.');if($j['cerrado_en']){if(!$this->esAdmin())$this->sinConteoActivo();$json=$this->q('SELECT resumen_json FROM inventarios_ciego_jornadas WHERE id=? AND cerrado_en IS NOT NULL',[$id])->fetchColumn();$j['resultados']=InventariosCiegoResultados::historico(json_decode((string)$json,true,512,JSON_THROW_ON_ERROR));return $j;}$j['capturas']=$this->q('SELECT id,producto_id,codigo,descripcion,ubicacion,fisico,usuario_nombre,contado_en,nota,version FROM inventarios_ciego_detalle WHERE jornada_id=? ORDER BY id DESC',[$id])->fetchAll();if($this->esAdmin()){
   $refs=$this->q('SELECT id,referencia FROM inventarios_ciego_detalle WHERE jornada_id=?',[$id])->fetchAll();$byId=array_column($refs,'referencia','id');$stock=[];$j['supervision']=[];
   foreach($j['capturas'] as $r){$pid=(int)$r['producto_id'];if(!isset($stock[$pid]))$stock[$pid]=$this->live($pid);$locs=[];foreach($stock[$pid] as $v)if((int)$v['existencia']!==0)$locs[]=$v['ubicacion'].' ('.$v['existencia'].' pzas.)';$ref=$byId[$r['id']]??null;$j['supervision'][$r['id']]=['referencia'=>$ref,'actual'=>(int)($stock[$pid][$pid.':'.$r['ubicacion']]['existencia']??0),'diferencia'=>$ref===null?null:(int)$r['fisico']-(int)$ref,'ubicaciones'=>$locs];}
  }return $j;}
 public function guardar(int $id,array $v):void{
  $pid=(int)($v['producto_id']??0);$rid=(int)($v['registro']??0);$version=(int)($v['version']??0);$qty=(string)($v['fisico']??'');$nota=trim((string)($v['nota']??''));
  $coords=[];foreach(['rack','nivel','zona'] as $key){$val=(string)($v[$key]??'');if(!preg_match('/^\d{1,3}$/D',$val)||(int)$val<1)throw new DomainException('Ubicación inválida.');$coords[]=(int)$val;}
  $loc=sprintf('R%dN%dZ%02d',...$coords);if(!preg_match('/^\d{1,9}$/D',$qty)||strlen($nota)>500||!$pid)throw new DomainException('Cantidad o datos inválidos.');
  $this->tx(function()use($id,$pid,$rid,$version,$qty,$nota,$loc){$this->abierta($id);$p=$this->q('SELECT id,codigo,descripcion FROM productos WHERE id=?',[$pid])->fetch();if(!$p)throw new DomainException('Producto no encontrado.');$old=null;
   if($rid){$old=$this->q('SELECT * FROM inventarios_ciego_detalle WHERE jornada_id=? AND id=? FOR UPDATE',[$id,$rid])->fetch();if(!$old||(int)$old['version']!==$version)throw new DomainException('La captura cambió. Actualiza antes de editar.');if((int)$old['usuario_id']!==(int)$this->u['id']&&$this->u['rol']!=='ADMINISTRADOR')throw new DomainException('Solo el autor o un administrador puede corregir esta captura.');if((int)$old['producto_id']!==$pid)throw new DomainException('No se puede cambiar el producto de una captura.');}
   $dup=$this->q('SELECT id FROM inventarios_ciego_detalle WHERE jornada_id=? AND producto_id=? AND ubicacion=? AND id<>?',[$id,$pid,$loc,$rid])->fetchColumn();if($dup)throw new DomainException('Producto ya capturado en esta ubicación. Revisa el registro existente.');
   $live=$this->live($pid);$ref=(int)($live[$pid.':'.$loc]['existencia']??0);$args=[$loc,$p['codigo'],$p['descripcion'],(int)$qty,$ref,$this->u['id'],$this->u['nombre'],$nota];
   if($rid){$this->q('UPDATE inventarios_ciego_detalle SET ubicacion=?,codigo=?,descripcion=?,fisico=?,referencia=?,contado_en=NOW(),usuario_id=?,usuario_nombre=?,nota=?,version=version+1 WHERE id=?',array_merge($args,[$rid]));}else{$this->q('INSERT INTO inventarios_ciego_detalle(ubicacion,codigo,descripcion,fisico,referencia,contado_en,usuario_id,usuario_nombre,nota,jornada_id,producto_id) VALUES(?,?,?,?,?,NOW(),?,?,?, ?,?)',array_merge($args,[$id,$pid]));$rid=(int)$this->db->lastInsertId();}
   $this->audit($id,$old?'CORREGIR':'CAPTURAR',['id'=>$rid,'producto_id'=>$pid,'ubicacion'=>$loc,'fisico'=>(int)$qty,'nota'=>$nota,'anterior'=>$old?['ubicacion'=>$old['ubicacion'],'fisico'=>$old['fisico']]:null]);});
 }
 public function retirar(int $id,int $rid,int $version):void{$this->tx(function()use($id,$rid,$version){$this->abierta($id);$old=$this->q('SELECT * FROM inventarios_ciego_detalle WHERE id=? AND jornada_id=? FOR UPDATE',[$rid,$id])->fetch();if(!$old||(int)$old['version']!==$version)throw new DomainException('Registro desactualizado.');if((int)$old['usuario_id']!==(int)$this->u['id']&&$this->u['rol']!=='ADMINISTRADOR')throw new DomainException('Solo el autor o un administrador puede retirar la captura.');$this->audit($id,'RETIRAR',['id'=>$rid,'producto_id'=>$old['producto_id'],'ubicacion'=>$old['ubicacion'],'fisico'=>$old['fisico'],'nota_original'=>$old['nota']]);$this->q('DELETE FROM inventarios_ciego_detalle WHERE id=?',[$rid]);});}
 public function cerrar(int $id):void{$this->tx(function()use($id){$j=$this->abierta($id);$start=[];$captures=[];$load=[];foreach($this->q('SELECT * FROM inventarios_ciego_alcance WHERE jornada_id=?',[$id])->fetchAll() as $r)$start[InventariosCiegoResultados::key($r)]=$r;foreach($this->q('SELECT * FROM inventarios_ciego_detalle WHERE jornada_id=?',[$id])->fetchAll() as $r)$captures[InventariosCiegoResultados::key($r)]=$r;if(!$captures)throw new DomainException('Agrega al menos un producto antes de finalizar.');$actual=$this->live();foreach($captures as $r)$load[]=['producto_id'=>$r['producto_id'],'fisico'=>0,'contado_en'=>$j['creado_en']];$moves=InventariosMovimientos::load($this->db,$load);$res=InventariosCiegoResultados::construir($start,$actual,$captures,$moves,$j['creado_en']);$this->q('UPDATE inventarios_ciego_jornadas SET activa=NULL,cerrado_en=NOW(),cierre_usuario_id=?,cierre_nombre=?,resumen_json=? WHERE id=?',[$this->u['id'],$this->u['nombre'],json_encode($res,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);$this->audit($id,'CERRAR',['totales'=>$res['totales']]);});}
 private function revisionBase(int $id,bool $lock=false):array {
  $j=$this->q('SELECT cerrado_en,resumen_json FROM inventarios_ciego_jornadas WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch();if(!$j||!$j['cerrado_en'])throw new DomainException('Primero finaliza el conteo ciego.');
  $res=InventariosCiegoResultados::historico(json_decode($j['resumen_json'],true,512,JSON_THROW_ON_ERROR));
  $record=$this->q('SELECT * FROM inventarios_ciego_revision WHERE jornada_id=?',[$id])->fetch();$data=$record?json_decode($record['datos'],true,512,JSON_THROW_ON_ERROR):[];
  return [$res,$record,$data];
 }
 private function revisionEvaluar(array $res,array $data):array {
  $live=[];$load=[];foreach(InventariosCiegoRevision::pendientes($res) as $pid=>$_){$live+=$this->live($pid);}
  foreach($res['filas'] as $r)if(isset(InventariosCiegoRevision::pendientes($res)[(int)$r['producto_id']]))$load[]=$r;
  foreach($data['productos']??[] as $pid=>$p)foreach($p['capturas']??[] as $c)$load[]=$c+['producto_id'=>$pid];
  return InventariosCiegoRevision::evaluar($res,$live,$data['productos']??[],InventariosMovimientos::load($this->db,$load));
 }
 public function revision(int $id):array {
  if(!$this->esAdmin())$this->sinConteoActivo();
  [$res,$record,$data]=$this->revisionBase($id);$closed=$record['finalizado_en']??null; if(!$closed){$p=$this->q('SELECT cerrado_en FROM inventarios_ciego_ciclos WHERE id=?',[$this->cicloDe($id)])->fetchColumn();if($p)return ['productos'=>[],'version'=>0,'finalizado_en'=>$p,'finalizado_por'=>'Jornada cerrada'];}
  return ['productos'=>$closed?($data['resultado']??[]):$this->revisionEvaluar($res,$data),'version'=>(int)($record['version']??0),'finalizado_en'=>$closed,'finalizado_por'=>$record['finalizado_por']??null];
 }
 private function revTexto(array $v,string $k,int $max,bool $required=true):string {$s=trim((string)($v[$k]??''));if(($required&&$s==='')||strlen($s)>$max)throw new DomainException('Completa los datos de revisión.');return $s;}
 public function guardarRevision(int $id,array $v):void {
  $this->tx(function()use($id,$v){$this->cicloAbierto($this->cicloDe($id));$this->sinConteoActivo();[$res,$record,$data]=$this->revisionBase($id,true);if(!empty($record['finalizado_en']))throw new DomainException('La revisión definitiva ya está cerrada.');if((int)($v['rev_version']??-1)!==(int)($record['version']??0))throw new DomainException('Otro usuario actualizó la revisión. Recarga la página.');
   $pid=(int)($v['pid']??0);$action=$v['accion'];$antes=$data['productos'][$pid]??null;$eval=$this->revisionEvaluar($res,$data);$now=(string)$this->q('SELECT NOW()')->fetchColumn();$closed=null;$by=null;
   if($action==='rev_cerrar'){
    if(($v['confirmar']??'')!=='1')throw new DomainException('Confirma el cierre definitivo.');
    foreach($eval as $p){if(!$p['completo'])throw new DomainException('Existen ubicaciones o movimientos por verificar.');if($p['diferencia']!==0&&(!$p['aclaracion']||$p['aclaracion']['huella']!==$p['huella']))throw new DomainException('Registra o actualiza la aclaración de cada diferencia definitiva.');}
    $data['resultado']=$eval;$closed=$now;$by=$this->u['nombre'];
   }else{
    if(!isset($eval[$pid]))throw new DomainException('Producto fuera de la revisión.');$p=$eval[$pid];$data['productos'][$pid]??=[];$d=&$data['productos'][$pid];
    if($action==='rev_aclarar'){
     if(!$p['completo']||$p['diferencia']===0)throw new DomainException('Primero completa las verificaciones de la diferencia.');
     $d['aclaracion']=['persona'=>$this->revTexto($v,'persona',150),'explicacion'=>$this->revTexto($v,'explicacion',2000),'conclusion'=>$this->revTexto($v,'conclusion',2000),'usuario'=>$this->u['nombre'],'fecha'=>$now,'huella'=>$p['huella']];
    }else{
     $origin=(string)($v['ubicacion']??'');if(!isset($p['filas'][$origin])&&$origin!=='NUEVA')throw new DomainException('Ubicación fuera de la revisión.');
     $qty=(string)($v['fisico']??'');if(!preg_match('/^\d{1,9}$/D',$qty))throw new DomainException('Captura una cantidad física válida.');$qty=(int)$qty;$nota=$this->revTexto($v,'nota',500,false);$live=$this->live($pid);
     $dest=$origin;if($action==='rev_localizar'||$origin==='NUEVA'){$coords=[];foreach(['rack','nivel','zona'] as $k){$n=(string)($v[$k]??'');if(!preg_match('/^\d{1,3}$/D',$n)||(int)$n<1)throw new DomainException('Ubicación inválida.');$coords[]=(int)$n;}$dest=sprintf('R%dN%dZ%02d',...$coords);}
     if($dest==='SIN UBICACION'||!InventariosMovimientos::location($dest))throw new DomainException('La ubicación debe ser identificable. Corrige la referencia de sistema antes del cierre si no tiene ubicación.');
     $capture=function(string $loc,int $q,string $tipo)use($pid,$live,$now,$nota){return ['fisico'=>$q,'referencia'=>(int)($live[$pid.':'.$loc]['existencia']??0),'contado_en'=>$now,'usuario'=>$this->u['nombre'],'tipo'=>$tipo,'nota'=>$nota];};
     if($action==='rev_localizar'){
      if($origin==='NUEVA'||$dest===$origin||$qty<1)throw new DomainException('Indica una ubicación diferente y una cantidad positiva.');
      if(isset($p['filas'][$dest])&&$p['filas'][$dest]['captura'])throw new DomainException('El destino ya tiene captura. Registra cero en el origen y reverifica el total completo del destino, sin sumar dos veces.');
      $d['capturas'][$origin]=$capture($origin,0,'AUSENCIA COMPROBADA');$d['capturas'][$dest]=$capture($dest,$qty,'LOCALIZACIÓN');$d['localizaciones'][]=['origen'=>$origin,'destino'=>$dest,'fisico'=>$qty,'usuario'=>$this->u['nombre'],'fecha'=>$now];
     }elseif($action==='rev_capturar'){$d['capturas'][$dest]=$capture($dest,$qty,'REVERIFICACIÓN');}else throw new DomainException('Acción inválida.');
     unset($d['aclaracion']);
    }unset($d);
   }
   $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if($record)$this->q('UPDATE inventarios_ciego_revision SET datos=?,version=version+1,finalizado_en=?,finalizado_por=? WHERE jornada_id=?',[$json,$closed,$by,$id]);else $this->q('INSERT INTO inventarios_ciego_revision(jornada_id,datos,finalizado_en,finalizado_por) VALUES(?,?,?,?)',[$id,$json,$closed,$by]);
   $this->audit($id,strtoupper($action),['producto_id'=>$pid,'ubicacion'=>$v['ubicacion']??null,'fisico'=>$v['fisico']??null,'antes'=>$antes,'datos'=>$data['productos'][$pid]??null,'nota'=>$v['nota']??null,'cierre'=>$closed]);
  });
 }
 public function ciclos():array{return $this->q('SELECT id,nombre,creado_en,cerrado_en,cierre_nombre,usuario_nombre FROM inventarios_ciego_ciclos ORDER BY id DESC')->fetchAll();}
 public function cicloDe(int $id):int{return (int)$this->q('SELECT ciclo_id FROM inventarios_ciego_ciclo_conteos WHERE conteo_id=?',[$id])->fetchColumn();}
 private function cicloAbierto(int $id):array{$p=$this->q('SELECT * FROM inventarios_ciego_ciclos WHERE id=? FOR UPDATE',[$id])->fetch();if(!$p||$p['cerrado_en'])throw new DomainException('La jornada no está activa.');return $p;}
 public function crearCiclo(string $name):int{$name=trim($name);if($name===''||strlen($name)>150)throw new DomainException('Indica un nombre válido.');return $this->tx(function()use($name){if($this->q('SELECT id FROM inventarios_ciego_ciclos WHERE activa=1 FOR UPDATE')->fetchColumn())throw new DomainException('Ya existe una jornada activa.');$this->q('INSERT INTO inventarios_ciego_ciclos(nombre,usuario_id,usuario_nombre) VALUES(?,?,?)',[$name,$this->u['id'],$this->u['nombre']]);$id=(int)$this->db->lastInsertId();auditInventarios($this->db,$this->u,'Ciego','CREAR_CICLO','inventario_ciego_ciclo',$id,'Creó jornada de inventario ciego',null,['nombre'=>$name]);return $id;});}
 public function conteos(int $cid):array{return $this->q('SELECT j.id,j.nombre,j.creado_en,j.cerrado_en,j.usuario_nombre,j.cierre_nombre,r.finalizado_en revision_cerrada,(SELECT COUNT(*) FROM inventarios_ciego_detalle d WHERE d.jornada_id=j.id) capturas FROM inventarios_ciego_ciclo_conteos m JOIN inventarios_ciego_jornadas j ON j.id=m.conteo_id LEFT JOIN inventarios_ciego_revision r ON r.jornada_id=j.id WHERE m.ciclo_id=? ORDER BY j.id DESC',[$cid])->fetchAll();}
 private function construirGeneral(int $cid):array{
  $raw=$this->q('SELECT d.*,d.jornada_id folio,d.id orden FROM inventarios_ciego_ciclo_conteos m JOIN inventarios_ciego_jornadas j ON j.id=m.conteo_id JOIN inventarios_ciego_detalle d ON d.jornada_id=j.id WHERE m.ciclo_id=? AND j.cerrado_en IS NOT NULL',[$cid])->fetchAll();
  $base=[];$confirm=[];$revs=$this->q('SELECT r.*,j.id folio FROM inventarios_ciego_ciclo_conteos m JOIN inventarios_ciego_jornadas j ON j.id=m.conteo_id JOIN inventarios_ciego_revision r ON r.jornada_id=j.id WHERE m.ciclo_id=? AND j.cerrado_en IS NOT NULL',[$cid])->fetchAll();
  foreach($raw as $r){$base[(int)$r['producto_id']]=$r;}
  foreach($revs as $r){$d=json_decode($r['datos'],true,512,JSON_THROW_ON_ERROR);foreach($d['productos']??[] as $pid=>$p){if(!isset($base[$pid]))continue;foreach($p['capturas']??[] as $loc=>$c){$b=$base[$pid];$raw[]=array_replace($b,$c,['ubicacion'=>$loc,'folio'=>(int)$r['folio'],'orden'=>PHP_INT_MAX,'usuario_nombre'=>$c['usuario']??'','tipo'=>$c['tipo']??'REVERIFICACIÓN']);}}
   if($r['finalizado_en'])foreach($d['resultado']??[] as $pid=>$p)if(!empty($p['completo'])&&!empty($p['aclaracion']))$confirm[$pid][]=$p;
  }
  $latest=InventariosCiegoGeneral::latest($raw);$live=[];$ids=[];foreach($latest as $c)$ids[(int)$c['producto_id']]=true;foreach($ids as $pid=>$_)$live+=$this->live($pid);
  $res=InventariosCiegoResultados::construir([],$live,$latest,InventariosMovimientos::load($this->db,array_values($latest)),'');
  $verified=[];foreach($confirm as $pid=>$ps)foreach($ps as $p){$matches=true;$n=0;foreach($res['filas'] as $row){if($row['producto_id']!=$pid)continue;$n++;$old=$p['filas'][$row['ubicacion']]??null;$c=$latest[InventariosCiegoResultados::key($row)];if(!$old||!$old['captura']||$old['captura']['contado_en']!==$c['contado_en']||(int)$old['captura']['fisico']!==(int)$c['fisico']||(int)$old['sistema']!==(int)$row['sistema']||($old['analisis']['fisico_conciliado']??null)!==$row['conciliado'])$matches=false;}if($matches&&$n===count($p['filas']))$verified[$pid]=$p;}
  $class=InventariosCiegoGeneral::clasificar($res,$verified);$rows=[];foreach($res['filas'] as $r){$c=$latest[InventariosCiegoResultados::key($r)];$p=$class['productos'][$r['producto_id']];$r['folio']=$c['folio'];$r['tipo']=$c['tipo']??'CONTEO CIEGO';$r['resultado_general']=$p['estado'];$r['observacion_general']=$p['observacion'];if($p['completo'])$r['observacion_general'].=' Total del producto: sistema '.$p['sistema'].', físico conciliado '.$p['fisico'].', diferencia '.$p['diferencia'].'.';if(isset($verified[$r['producto_id']]))$r['observacion_general'].=' '.InventariosCiegoRevision::observacion($verified[$r['producto_id']]);foreach($raw as $prior)if(InventariosCiegoResultados::key($prior)===InventariosCiegoResultados::key($r)&&($prior['contado_en']!==$c['contado_en']||(int)$prior['folio']!==(int)$c['folio']||(int)$prior['fisico']!==(int)$c['fisico']))$r['observacion_general'].=' Captura anterior #'.$prior['folio'].': '.$prior['fisico'].' piezas ('.$prior['contado_en'].'), sustituida para el acumulado; '.($prior['nota']??'').'.';unset($r['ubicaciones_sistema']);$rows[]=$r;}
  return $class+['filas'=>$rows,'corte'=>(string)$this->q('SELECT NOW()')->fetchColumn()];
 }
 public function general(int $cid):array{$p=$this->q('SELECT * FROM inventarios_ciego_ciclos WHERE id=?',[$cid])->fetch();if(!$p)throw new DomainException('Jornada inexistente.');$locked=!$this->esAdmin()&&(bool)$this->conteoActivo();$data=$locked?['filas'=>[],'productos'=>[],'indicadores'=>[],'corte'=>null]:($p['cerrado_en']?json_decode($p['resumen_json'],true,512,JSON_THROW_ON_ERROR):$this->construirGeneral($cid));unset($p['resumen_json']);return ['jornada'=>$p,'datos'=>$data,'conteos'=>$this->conteos($cid),'bloqueado'=>$locked];}
 public function cerrarCiclo(int $cid):void{$this->tx(function()use($cid){$this->cicloAbierto($cid);foreach($this->conteos($cid) as $r){if(!$r['cerrado_en'])throw new DomainException('Finaliza el conteo abierto antes de cerrar la jornada.');if(!$r['revision_cerrada']&&$this->q('SELECT jornada_id FROM inventarios_ciego_revision WHERE jornada_id=?',[$r['id']])->fetchColumn())throw new DomainException('Finaliza la revisión iniciada del conteo #'.$r['id'].' antes del cierre general.');}$data=$this->construirGeneral($cid);if(!$data['filas'])throw new DomainException('No hay ubicaciones evaluadas.');foreach($data['productos'] as $p)if(str_contains($p['estado'],'POR VERIFICAR'))throw new DomainException('Existen diferencias por verificar.');$this->q('UPDATE inventarios_ciego_ciclos SET activa=NULL,cerrado_en=NOW(),cierre_nombre=?,cierre_usuario_id=?,resumen_json=? WHERE id=?',[$this->u['nombre'],$this->u['id'],json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$cid]);auditInventarios($this->db,$this->u,'Ciego','CERRAR_CICLO','inventario_ciego_ciclo',$cid,'Cerró jornada de inventario ciego',null,['productos'=>count($data['productos']),'ubicaciones'=>count($data['filas'])]);});}
}
