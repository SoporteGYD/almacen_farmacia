<?php
declare(strict_types=1);
require_once __DIR__.'/InventariosSucursalesController.php';
require_once __DIR__.'/../helpers/inventarios_bodega_v164b.php';
require_once __DIR__.'/../helpers/inventarios_final_v1618.php';
require_once __DIR__.'/../helpers/inventarios_correccion_v1620.php';
/** Conteos por líder, con consolidación atómica al final. No altera stock real. */
final class EquiposInventarioV155 {
 const ROLES=['MOSTRADOR','PIQUEO','ALMACEN','BODEGA'];
 const EXISTENTES=['ADMINISTRADOR','GERENTE','ENCARGADO','INVENTARIOS'];
 public function __construct(private PDO $db,private array $u){}
 public function admin():bool{return $this->u['rol']==='ADMINISTRADOR';}
 public function supervisor():bool{return $this->u['rol']==='INVENTARIOS';}
 public function canViewReports():bool{return $this->admin()||$this->supervisor();}
 private function reportsOnly():void{if(!$this->canViewReports())throw new DomainException('Consulta exclusiva de administración e inventarios.');}
 private function adminOnly():void{if(!$this->admin())throw new DomainException('Operación exclusiva del administrador.');}
 private function q(string $sql,array $args=[]):PDOStatement{$s=$this->db->prepare($sql);$s->execute($args);return $s;}
 private function rows(string $s,array $a=[]):array{return $this->q($s,$a)->fetchAll(PDO::FETCH_ASSOC);}
 private function one(string $s,array $a=[]):?array{return $this->q($s,$a)->fetch(PDO::FETCH_ASSOC)?:null;}
 private function tx(callable $f){return gydInvTx($this->db,$f,static function(array $c):void{error_log('V15.5 retry '.implode(',',$c));},true);}
 private function event(int $j,string $action,array $data):void{
  $data['actor_nombre']=$this->u['nombre'];$data['actor_rol']=$this->u['rol'];
  if(!empty($data['equipo'])){$e=$this->one('SELECT nombre,area FROM gyd_v155_equipos WHERE id=? AND jornada_id=?',[$data['equipo'],$j]);if($e){$data['equipo_nombre']=$e['nombre'];$data['area']=$e['area'];$data['tipo']??=$this->type(['area'=>$e['area'],'jornada_id'=>$j]);if(isset($data['ref'],$data['etapa'])&&in_array($action,['CAPTURA','ELIMINAR_CAPTURA'],true)){$r=$this->ref($j,$this->type(['area'=>$e['area'],'jornada_id'=>$j]),(int)$data['ref']);if($r){$data['codigo']=$r['articulo'];$data['barras']=$r['barras'];$data['descripcion']=$r['descripcion'];}$data['total_area']=(int)$this->q('SELECT COALESCE(SUM(c.fisico),0) FROM gyd_v155_capturas c JOIN gyd_v155_equipos t ON t.id=c.equipo_id WHERE t.jornada_id=? AND t.area=? AND c.ref_id=? AND c.etapa=?',[$j,$e['area'],$data['ref'],$data['etapa']])->fetchColumn();}}}
  if(isset($data['ref'])&&!isset($data['descripcion'])&&in_array(($data['tipo']??''),['FARMACIA','BODEGA'],true)){$r=$this->ref($j,$data['tipo'],(int)$data['ref']);if($r){$data['codigo']=$r['articulo'];$data['barras']=$r['barras'];$data['descripcion']=$r['descripcion'];}}
  $this->q('INSERT INTO gyd_v155_eventos(jornada_id,usuario_id,accion,datos) VALUES(?,?,?,?)',[$j,$this->u['id'],$action,InventariosSucExcel::json($data)]);}
 private function audit(int $j,string $action,array $data):void{$this->q('INSERT INTO inventarios_suc_auditoria(jornada_id,accion,usuario_id,usuario_nombre,rol,datos) VALUES(?,?,?,?,?,?)',[$j,$action,$this->u['id'],$this->u['nombre'],$this->u['rol'],InventariosSucExcel::json($data)]);}
 public function journeys():array{$this->reportsOnly();return $this->rows('SELECT j.id,j.nombre,b.nombre sucursal,j.activa,j.cerrado_en,j.cancelado_en,m.iniciado,m.publicado_en FROM inventarios_suc_jornadas j JOIN inventarios_sucursales b ON b.id=j.sucursal_id LEFT JOIN gyd_v155_jornadas m ON m.jornada_id=j.id WHERE j.activa=1 OR m.jornada_id IS NOT NULL ORDER BY j.id DESC');}
 public function journey(int $j,bool $write=false):array{$r=$this->one('SELECT j.*,b.nombre sucursal FROM inventarios_suc_jornadas j JOIN inventarios_sucursales b ON b.id=j.sucursal_id WHERE j.id=?'.($write?' FOR UPDATE':''),[$j]);if(!$r)throw new DomainException('Jornada inexistente.');if($write&&(!$r['activa']||$r['cerrado_en']||$r['cancelado_en']))throw new DomainException('Jornada cerrada o cancelada.');return $r;}
 public function mode(int $j):?array{return $this->one('SELECT * FROM gyd_v155_jornadas WHERE jornada_id=?',[$j]);}
 private function working(int $j,bool $started=true):array{$r=$this->journey($j,true);$m=$this->mode($j);if(!$m||$m['publicado_en']||($started&&!(int)$m['iniciado']))throw new DomainException('Jornada de equipos no disponible para esta operación.');return $r;}
 private function clean(int $j):void{foreach(['inventarios_suc_area_capturas','inventarios_suc_resultados','inventarios_suc_farmacia_hallazgos'] as $t)if($this->q("SELECT 1 FROM $t WHERE jornada_id=? LIMIT 1",[$j])->fetchColumn())throw new DomainException('Hay capturas o hallazgos del flujo anterior. Usa una jornada nueva; no se borrarán.');if($this->q('SELECT 1 FROM inventarios_suc_detalle WHERE jornada_id=? AND fisico IS NOT NULL LIMIT 1',[$j])->fetchColumn()||$this->q('SELECT 1 FROM inventarios_suc_areas WHERE jornada_id=? AND cerrado_en IS NOT NULL LIMIT 1',[$j])->fetchColumn())throw new DomainException('La jornada ya tiene conteos o cierres.');}
 public function hidalgoMode(int $j):?array{$this->reportsOnly();return gyd164bMeta($this->db,$j);}
 public function tuxtlaMode(int $j):?array{$this->reportsOnly();return gyd164bTuxtla($this->db,$j);}
 public function hidalgoPreview(int $j):array{$this->adminOnly();$r=$this->journey($j);if((int)$r['sucursal_id']!==3||$this->mode($j))throw new DomainException('Precarga disponible solo antes de habilitar una jornada nueva de Ciudad Hidalgo.');return gyd164bPlan(gyd164bImportRows($this->db,$j),gyd164bStock($this->db));}
 private function freezeHidalgo164b(int $j,bool $confirm,string $fingerprint,array $decisiones=[]):void{
  if(!$confirm)throw new DomainException('Confirma referencia GENERAL WinCaja y corte operativo de Bodega sin movimientos intermedios.');
  if(gyd164bMeta($this->db,$j)||$this->q('SELECT 1 FROM gyd_v155_equipos WHERE jornada_id=? LIMIT 1',[$j])->fetchColumn())throw new DomainException('No se cambia la modalidad de jornadas con equipos o precarga anterior.');
  $cut=$this->one('SELECT i.corte, NOW() corte_bodega FROM inventarios_suc_jornadas j JOIN inventarios_suc_importaciones i ON i.id=j.importacion_id WHERE j.id=?',[$j]);
  if(!$cut||!$cut['corte']||strtotime($cut['corte'])>strtotime($cut['corte_bodega']))throw new DomainException('Fecha de corte WinCaja inválida o futura.');
  $p=gyd164bPlan(gyd164bImportRows($this->db,$j),gyd164bStock($this->db));if(!preg_match('/^[a-f0-9]{64}$/D',$fingerprint)||!hash_equals($p['huella'],$fingerprint))throw new DomainException('Las existencias o referencias cambiaron desde la vista previa. Actualiza y confirma de nuevo.');if(!$p['corte_bodega']||strtotime($cut['corte'])>strtotime($p['corte_bodega']))throw new DomainException('Corte de Bodega inválido.');$cut['corte_bodega']=$p['corte_bodega'];
  foreach($p['incidencias']??[] as $pid=>$inc){

   $decision=trim((string)($decisiones[$pid]??''));

   if($decision===''){
    throw new DomainException(
     'Resuelve primero la incidencia '.$inc['codigo']
    );
   }

   $codigo=$inc['barras']?:$inc['codigo'];

   if($codigo===''){
    throw new DomainException('Producto sin codigo identificable.');
   }

   if($decision==='CERO'){

    foreach($p['map'] as $existente){
     if(
      in_array($codigo,[$existente['codigo'],$existente['barras']],true)||
      ($inc['codigo']!==''&&in_array(
       $inc['codigo'],[$existente['codigo'],$existente['barras']],true
      ))
     ){
      throw new DomainException(
       'Ya existe una referencia para '.$codigo.'. Utiliza la vinculacion.'
      );
     }
    }

    $this->q(
     'INSERT INTO inventarios_suc_farmacia_hallazgos(jornada_id,codigo,descripcion,creado_por) VALUES(?,?,?,?)',
     [$j,$codigo,$inc['descripcion'],$this->u['nombre']]
    );

    $ref=(int)$this->db->lastInsertId();

    if($ref<1000000000000){
     throw new DomainException('Rango de hallazgos incompatible.');
    }

    $motivo='BODEGA PRECARGADA: administrador confirma referencia WinCaja cero.';

    $this->q(
     "UPDATE inventarios_suc_farmacia_hallazgos SET estado='CONFIRMADO',referencia_confirmada=0,motivo=?,resuelto_por=?,resuelto_en=NOW() WHERE id=?",
     [$motivo,$this->u['nombre'],$ref]
    );

    $p['map'][$ref]=[
     'ref_id'=>$ref,
     'producto_id'=>(int)$pid,
     'wincaja'=>0,
     'bodega'=>(int)$inc['piezas'],
     'codigo'=>$codigo,
     'barras'=>$codigo,
     'descripcion'=>$inc['descripcion']
    ];

   }else{

    $matches=[];

    foreach($p['map'] as $rid=>$existente){
     if(in_array($decision,[$existente['codigo'],$existente['barras']],true)){
      $matches[]=$rid;
     }
    }

    if(count($matches)!==1){
     throw new DomainException(
      'El codigo WinCaja indicado no existe o es ambiguo: '.$decision
     );
    }

    $ref=$matches[0];

    if((int)$p['map'][$ref]['bodega']!==0){
     throw new DomainException(
      'La referencia de destino ya tiene Bodega asignada. Revisa duplicidad.'
     );
    }

    $p['map'][$ref]['bodega']=(int)$inc['piezas'];
   }

   $this->event($j,'RESOLVER_PRECARGA_BODEGA',[
    'tipo'=>'FARMACIA',
    'ref'=>$ref,
    'codigo'=>$inc['codigo'],
    'descripcion'=>$inc['descripcion'],
    'producto_id'=>$pid,
    'fisico'=>$inc['piezas'],
    'motivo'=>$decision==='CERO'?'Referencia WinCaja cero':'Vinculacion administrativa: '.$decision
   ]);
  }

  if(array_sum(array_column($p['map'],'bodega'))!==$p['piezas']){
   throw new DomainException('La precarga no conserva todas las piezas.');
  }

  $p['referencias']=count($p['map']);
  $p['negativos']=count(array_filter($p['map'],fn($x)=>$x['bodega']>$x['wincaja']));

  $this->q('INSERT INTO gyd_v164b_hidalgo(jornada_id,corte_wincaja,corte_bodega,usuario_id,origen,filas,piezas) VALUES(?,?,?,?,?,?,?)',[$j,$cut['corte'],$cut['corte_bodega'],$this->u['id'],$p['origen'],$p['filas'],$p['piezas']]);
  $st=$this->db->prepare('INSERT INTO gyd_v164b_saldos(jornada_id,ref_id,producto_id,wincaja,bodega,codigo,barras,descripcion) VALUES(?,?,?,?,?,?,?,?)');foreach($p['map'] as $m)$st->execute([$j,$m['ref_id'],$m['producto_id'],$m['wincaja'],$m['bodega'],$m['codigo'],$m['barras'],$m['descripcion']]);
  $data=['origen'=>$p['origen'],'corte_wincaja'=>$cut['corte'],'corte_bodega'=>$cut['corte_bodega'],'filas'=>$p['filas'],'piezas'=>$p['piezas'],'referencias'=>$p['referencias'],'negativos'=>$p['negativos'],'corte_confirmado'=>true];$this->event($j,'PRECARGA_BODEGA_HIDALGO',$data);$this->audit($j,'PRECARGA_BODEGA_HIDALGO',$data);
 }
 public function enable(int $j,bool $confirmGeneral=false,string $fingerprint='',array $decisiones=[]):void{$this->adminOnly();$this->tx(function()use($j,$confirmGeneral,$fingerprint,$decisiones){$r=$this->journey($j,true);if($this->mode($j))throw new DomainException('Modo por equipos ya habilitado.');$this->clean($j);$bid=(int)$r['sucursal_id'];$modalidad='FISICO';if($bid===3){$this->freezeHidalgo164b($j,$confirmGeneral,$fingerprint,$decisiones);$modalidad='BODEGA_PRECARGADA';}elseif($bid===4){if(!$confirmGeneral)throw new DomainException('Confirma que la referencia WinCaja de Tuxtla es GENERAL, incluye las cuatro áreas.');$refs=gyd164bImportRows($this->db,$j);if(!$refs)throw new DomainException('Faltan referencias WinCaja aprobadas.');foreach($refs as $ref)gyd164bInt($ref['referencia']??null,(string)$ref['articulo']);$this->q('INSERT INTO gyd_v164b_tuxtla(jornada_id,usuario_id) VALUES(?,?)',[$j,$this->u['id']]);$modalidad='GENERAL_FISICO_TUXTLA';$this->event($j,'GENERAL_FISICO_TUXTLA',['referencias'=>count($refs),'origen'=>'WINCAJA_GENERAL','sin_precarga'=>true]);$this->audit($j,'GENERAL_FISICO_TUXTLA',['referencias'=>count($refs),'sin_precarga'=>true]);}elseif($bid>=3&&!$this->q('SELECT 1 FROM inventarios_suc_bodega_ref WHERE jornada_id=? LIMIT 1',[$j])->fetchColumn())throw new DomainException('Congela primero la referencia de BODEGA desde el módulo V15.4.');$this->q('INSERT INTO gyd_v155_jornadas(jornada_id,creado_por) VALUES(?,?)',[$j,$this->u['id']]);$this->event($j,'HABILITAR',['modalidad'=>$modalidad]);});}
 public function users():array{$this->adminOnly();return $this->rows("SELECT id,nombre,rol FROM usuarios WHERE estado=1 AND usuario<>'CDH09' AND rol IN ('MOSTRADOR','PIQUEO','ALMACEN','BODEGA','ADMINISTRADOR','GERENTE','ENCARGADO','INVENTARIOS') ORDER BY nombre");}
 public function teams(int $j):array{$this->reportsOnly();return $this->teamRows($j);}
 private function teamRows(int $j,?string $type=null):array{$tuxtla=$type!==null&&gyd164bTuxtla($this->db,$j)!==null;$filter=$type===null?'':($type==='BODEGA'?($tuxtla?' AND 1=0':" AND e.area='BODEGA'"):($tuxtla?'':" AND e.area<>'BODEGA'"));return $this->rows('SELECT e.*,u.estado,u.rol rol_actual,u.nombre lider_actual FROM gyd_v155_equipos e LEFT JOIN usuarios u ON u.id=e.usuario_id WHERE e.jornada_id=?'.$filter.' ORDER BY e.area,e.nombre,e.id',[$j]);}
 public function assign(int $j,int $uid,string $area):void{$this->adminOnly();$this->tx(function()use($j,$uid,$area){$this->working($j,false);if($area==='BODEGA'&&gyd164bMeta($this->db,$j))throw new DomainException('Bodega de Hidalgo está precargada; asigna equipos solo a Farmacia.');if($this->mode($j)['iniciado'])throw new DomainException('No se cambia la lista de equipos después de iniciar.');$u=$this->one('SELECT id,nombre,rol,estado,usuario FROM usuarios WHERE id=?',[$uid]);if(($u['usuario']??'')==='CDH09')throw new DomainException('CDH09 es exclusivo para reconteos de Bodega Hidalgo.');if(!$u||!(int)$u['estado']||!in_array($area,self::ROLES,true)||!$this->q('SELECT 1 FROM inventarios_suc_areas WHERE jornada_id=? AND area=?',[$j,$area])->fetchColumn())throw new DomainException('Usuario o área inválida.');if(!in_array($u['rol'],self::EXISTENTES,true)&&$u['rol']!==$area)throw new DomainException('El rol del líder no corresponde a esa área.');$this->q('INSERT INTO gyd_v155_equipos(jornada_id,usuario_id,nombre,area) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),area=VALUES(area)',[$j,$uid,$u['nombre'],$area]);$this->event($j,'ASIGNAR',['usuario'=>$uid,'nombre'=>$u['nombre'],'area'=>$area]);});}
 public function unassign(int $j,int $team):void{$this->adminOnly();$this->tx(function()use($j,$team){$this->working($j,false);if($this->mode($j)['iniciado'])throw new DomainException('La lista está congelada.');$this->q('DELETE FROM gyd_v155_equipos WHERE id=? AND jornada_id=?',[$team,$j]);$this->event($j,'QUITAR_EQUIPO',['equipo'=>$team]);});}
 public function replaceLeader(int $j,int $team,int $uid):void{$this->adminOnly();$this->tx(function()use($j,$team,$uid){$this->working($j);$old=$this->one('SELECT * FROM gyd_v155_equipos WHERE id=? AND jornada_id=? FOR UPDATE',[$team,$j]);$u=$this->one('SELECT id,nombre,rol,estado,usuario FROM usuarios WHERE id=?',[$uid]);if(($u['usuario']??'')==='CDH09')throw new DomainException('CDH09 es exclusivo para reconteos de Bodega Hidalgo.');if(!$old||!$u||!(int)$u['estado']||(!in_array($u['rol'],self::EXISTENTES,true)&&$u['rol']!==$old['area']))throw new DomainException('Líder o rol no compatible.');if($this->q('SELECT 1 FROM gyd_v155_equipos WHERE jornada_id=? AND usuario_id=? AND id<>?',[$j,$uid,$team])->fetchColumn())throw new DomainException('Ese usuario ya dirige otro equipo en la jornada.');$this->q('UPDATE gyd_v155_equipos SET usuario_id=? WHERE id=?',[$uid,$team]);$this->event($j,'REEMPLAZAR_LIDER',['equipo'=>$team,'equipo_nombre'=>$old['nombre'],'area'=>$old['area'],'usuario_anterior'=>$old['usuario_id'],'usuario_nuevo'=>$uid,'nombre_nuevo'=>$u['nombre']]);});}
 public function start(int $j):void{$this->adminOnly();$this->tx(function()use($j){$this->working($j,false);if($this->mode($j)['iniciado'])throw new DomainException('Ya inició.');$this->clean($j);$ts=$this->teamRows($j);if(gyd164bMeta($this->db,$j)&&in_array('BODEGA',array_column($ts,'area'),true))throw new DomainException('Quita los equipos de Bodega antes de iniciar la modalidad precargada.');foreach($ts as $t)if(!(int)$t['estado']||(!in_array($t['rol_actual'],self::EXISTENTES,true)&&$t['rol_actual']!==$t['area']))throw new DomainException('Existe un líder inactivo o con rol incompatible.');foreach($this->rows('SELECT area FROM inventarios_suc_areas WHERE jornada_id=?',[$j]) as $a)if(!($a['area']==='BODEGA'&&gyd164bMeta($this->db,$j))&&!in_array($a['area'],array_column($ts,'area'),true))throw new DomainException('Falta al menos un líder en '.$a['area']);$this->q('UPDATE gyd_v155_jornadas SET iniciado=1 WHERE jornada_id=?',[$j]);$this->event($j,'INICIAR',['equipos'=>array_column($ts,'id')]);});}
 public function myTeams():array{return $this->rows('SELECT e.id,e.nombre,e.area,e.cerrado_en,e.abierto_en,e.sesion_extra,j.id jornada_id,j.nombre jornada,b.nombre sucursal,m.iniciado,m.publicado_en,m.primer_conteo_sellado_en FROM gyd_v155_equipos e JOIN gyd_v155_jornadas m ON m.jornada_id=e.jornada_id JOIN inventarios_suc_jornadas j ON j.id=e.jornada_id JOIN inventarios_sucursales b ON b.id=j.sucursal_id WHERE e.usuario_id=? AND j.activa=1 AND j.cancelado_en IS NULL AND j.cerrado_en IS NULL AND m.publicado_en IS NULL ORDER BY j.id DESC,e.id DESC',[$this->u['id']]);}
 public function own(int $id,bool $opened=true):array{$t=$this->one('SELECT e.*,j.activa,j.cancelado_en,j.cerrado_en jornada_cerrada,b.nombre sucursal,m.iniciado,m.publicado_en,m.primer_conteo_sellado_en FROM gyd_v155_equipos e JOIN inventarios_suc_jornadas j ON j.id=e.jornada_id JOIN inventarios_sucursales b ON b.id=j.sucursal_id JOIN gyd_v155_jornadas m ON m.jornada_id=j.id WHERE e.id=? AND e.usuario_id=?',[$id,$this->u['id']]);if(!$t||!in_array($this->u['rol'],array_merge(self::ROLES,self::EXISTENTES),true))throw new DomainException('Equipo no asignado.');if(!$t['activa']||$t['cancelado_en']||$t['jornada_cerrada']||$t['publicado_en'])throw new DomainException('Jornada no disponible.');if($t['area']==='BODEGA'&&gyd164bMeta($this->db,(int)$t['jornada_id']))throw new DomainException('Bodega precargada: no requiere sesión física.');if($opened&&(!$t['iniciado']||!$t['abierto_en']))throw new DomainException('Abre primero una sesión de conteo.');return $t;}
 public function sessionAreas(int $team):array{$t=$this->own($team,false);$areas=array_intersect(self::ROLES,array_column($this->rows('SELECT area FROM inventarios_suc_areas WHERE jornada_id=?',[$t['jornada_id']]),'area'));if(gyd164bMeta($this->db,(int)$t['jornada_id']))$areas=array_diff($areas,['BODEGA']);return array_values($areas);}
 public function canOpenSupport(int $team):bool{$t=$this->own($team,false);return (bool)$t['cerrado_en']&&!$t['primer_conteo_sellado_en']&&!$this->q('SELECT 1 FROM gyd_v155_equipos WHERE jornada_id=? AND usuario_id=? AND cerrado_en IS NULL LIMIT 1',[$t['jornada_id'],$this->u['id']])->fetchColumn();}
 private function sessionName(int $j,string $area):string{
  $names=array_column($this->rows('SELECT nombre FROM gyd_v155_equipos WHERE jornada_id=? AND area=?',[$j,$area]),'nombre');$n=count($names)+1;
  do{$x=$n++;$letters='';while($x>0){$x--;$letters=chr(65+$x%26).$letters;$x=intdiv($x,26);}$name=$area.' '.$letters;$taken=false;foreach($names as $old)if($old===$name||str_starts_with($old,$name.' ')){$taken=true;break;}}while($taken);return $name;
 }
 public function openSession(int $source,string $area):int{
  $pre=$this->own($source,false);$j=(int)$pre['jornada_id'];return $this->tx(function()use($source,$area,$j){
   $this->working($j);$t=$this->own($source,false);$uid=(int)$this->u['id'];if($this->mode($j)['primer_conteo_sellado_en'])throw new DomainException('El primer conteo ya fue sellado por supervisión.');
   if(($area==='BODEGA'&&gyd164bMeta($this->db,$j))||!in_array($area,self::ROLES,true)||!$this->q('SELECT 1 FROM inventarios_suc_areas WHERE jornada_id=? AND area=?',[$j,$area])->fetchColumn())throw new DomainException('Área no disponible en tu sucursal.');
   if(!$t['abierto_en']){if($t['cerrado_en'])throw new DomainException('Sesión ya cerrada.');if($this->q('SELECT 1 FROM gyd_v155_equipos WHERE jornada_id=? AND usuario_id=? AND id<>? AND cerrado_en IS NULL LIMIT 1',[$j,$uid,$source])->fetchColumn())throw new DomainException('Finaliza tu otra sesión antes de abrir esta.');$name=$area===$t['area']?$t['nombre']:$this->sessionName($j,$area);$this->q('UPDATE gyd_v155_equipos SET area=?,nombre=?,abierto_en=NOW() WHERE id=?',[$area,$name,$source]);$id=$source;}
   else{if(!$t['cerrado_en']||$this->q('SELECT 1 FROM gyd_v155_equipos WHERE jornada_id=? AND usuario_id=? AND cerrado_en IS NULL LIMIT 1',[$j,$uid])->fetchColumn())throw new DomainException('Finaliza tu conteo anterior antes de abrir otro.');$n=(int)$this->q('SELECT COALESCE(MAX(sesion_extra),0)+1 FROM gyd_v155_equipos WHERE jornada_id=? AND usuario_id=?',[$j,$uid])->fetchColumn();$name=$this->sessionName($j,$area);$this->q('INSERT INTO gyd_v155_equipos(jornada_id,usuario_id,nombre,area,sesion_extra,abierto_en) VALUES(?,?,?,?,?,NOW())',[$j,$uid,$name,$area,$n]);$id=(int)$this->db->lastInsertId();}
   $this->event($j,'ABRIR_SESION',['equipo'=>$id,'equipo_origen'=>$source,'origen_nombre'=>$t['nombre'],'origen_area'=>$t['area'],'area'=>$area]);return $id;
  });
 }
 public function sealFirstRound(int $j):void{$this->reportsOnly();$this->tx(function()use($j){$this->working($j);if($this->mode($j)['primer_conteo_sellado_en'])throw new DomainException('Primer conteo ya sellado.');$ts=$this->teamRows($j);if(gyd164bMeta($this->db,$j)&&in_array('BODEGA',array_column($ts,'area'),true))throw new DomainException('Sesión de Bodega incompatible con precarga.');if(!$ts||array_filter($ts,fn($t)=>!$t['abierto_en']||!$t['cerrado_en']))throw new DomainException('Todas las sesiones deben abrirse y finalizar antes de sellar.');foreach($this->rows('SELECT area FROM inventarios_suc_areas WHERE jornada_id=?',[$j]) as $a)if(!($a['area']==='BODEGA'&&gyd164bMeta($this->db,$j))&&!in_array($a['area'],array_column($ts,'area'),true))throw new DomainException('Falta contar el área '.$a['area']);$this->q('UPDATE gyd_v155_jornadas SET primer_conteo_sellado_en=NOW() WHERE jornada_id=?',[$j]);$this->event($j,'SELLAR_CONTEO_1',['equipos'=>array_column($ts,'id')]);});}
 public function activity(int $j,int $before=0):array{$this->reportsOnly();$this->journey($j);$rows=$this->rows('SELECT e.id,e.fecha,e.accion,e.datos,e.usuario_id,u.nombre usuario FROM gyd_v155_eventos e LEFT JOIN usuarios u ON u.id=e.usuario_id WHERE e.jornada_id=?'.($before?' AND e.id<?':'').' ORDER BY e.id DESC LIMIT 50',$before?[$j,$before]:[$j]);foreach($rows as &$r){$d=json_decode($r['datos'],true);if(!is_array($d))$d=[];$type=$d['tipo']??(isset($d['area'])?$this->type(['area'=>$d['area'],'jornada_id'=>$j]):'');if(isset($d['ref'])&&!isset($d['descripcion'])&&in_array($type,['FARMACIA','BODEGA'],true)){$p=$this->ref($j,$type,(int)$d['ref']);if($p){$d['codigo']=$p['articulo'];$d['barras']=$p['barras'];$d['descripcion']=$p['descripcion'];}}$r['detalle']=$d;unset($r['datos']);}unset($r);return $rows;}
 private function type(array $t):string{return $t['area']==='BODEGA'&&!gyd164bTuxtla($this->db,(int)$t['jornada_id'])?'BODEGA':'FARMACIA';}
 private function refSQL(string $type):string{return $type==='BODEGA'?"SELECT id ref_id,codigo articulo,barras,descripcion,ubicacion,referencia,NULL hallazgo_estado FROM inventarios_suc_bodega_ref WHERE jornada_id=?":"SELECT d.id ref_id,r.articulo,r.barras,r.descripcion,'' ubicacion,r.referencia,NULL hallazgo_estado FROM inventarios_suc_detalle d JOIN inventarios_suc_importacion_detalle r ON r.id=d.referencia_id WHERE d.jornada_id=? UNION ALL SELECT h.id,h.codigo,h.codigo,h.descripcion,'',h.referencia_confirmada,h.estado FROM inventarios_suc_farmacia_hallazgos h WHERE h.jornada_id=? AND h.estado IN ('PENDIENTE','CONFIRMADO')";}
 private function refArgs(int $j,string $type):array{return $type==='BODEGA'?[$j]:[$j,$j];}
 private function refs(int $j,string $type):array{return $this->rows($this->refSQL($type),$this->refArgs($j,$type));}
 private function ref(int $j,string $type,int $ref):?array{return $this->one('SELECT * FROM ('.$this->refSQL($type).') x WHERE ref_id=?',[...$this->refArgs($j,$type),$ref]);}
 private function blind(array $r):array{return array_intersect_key($r,array_flip(['ref_id','articulo','barras','descripcion','ubicacion']));}
 public function search(int $team,string $code):array{
  $t=$this->own($team);if(!$t['iniciado'])return [];
  $code=trim($code);if($code===''||strlen($code)>150)return [];
  $type=$this->type($t);$j=(int)$t['jornada_id'];$args=[...$this->refArgs($j,$type),$team,$code,$code];
  $where='(BINARY x.articulo=? OR BINARY x.barras=?';
  if(mb_strlen($code,'UTF-8')>=4){$where.=' OR LOCATE(?,x.articulo)>0 OR LOCATE(?,x.barras)>0 OR LOCATE(LOWER(?),LOWER(x.descripcion))>0';array_push($args,$code,$code,$code);}
  $where.=')';$args[]=$code;$args[]=$code;
  $rs=$this->rows('SELECT x.ref_id,x.articulo,x.barras,x.descripcion,x.ubicacion,c.fisico,c.version FROM ('.$this->refSQL($type).') x LEFT JOIN gyd_v155_capturas c ON c.ref_id=x.ref_id AND c.equipo_id=? AND c.etapa=1 WHERE '.$where.' ORDER BY (BINARY x.articulo=? OR BINARY x.barras=?) DESC,x.descripcion,x.ubicacion,x.ref_id LIMIT 101',$args);
  if(count($rs)>100)throw new DomainException('Demasiadas coincidencias. Escribe más caracteres o el código completo.');
  $out=[];foreach($rs as $r)$out[]=$this->blind($r)+($t['cerrado_en']?[]:['fisico'=>$r['fisico'],'version'=>$r['version']??0]);return $out;
 }
 public function myCaptures(int $team,int $page=1,string $filter=''):array{
  $t=$this->own($team);
  $page=max(1,min(100000,$page));$offset=($page-1)*30;$filter=substr(trim($filter),0,150);
  $args=[...$this->refArgs((int)$t['jornada_id'],$this->type($t)),$team];$where='';
  if($filter!==''){$where=' WHERE (LOCATE(?,x.articulo)>0 OR LOCATE(?,x.barras)>0 OR LOCATE(?,x.descripcion)>0 OR LOCATE(?,x.ubicacion)>0)';array_push($args,$filter,$filter,$filter,$filter);}
  return $this->rows('SELECT x.ref_id,x.articulo,x.barras,x.descripcion,x.ubicacion,c.fisico,c.version,c.actualizado FROM ('.$this->refSQL($this->type($t)).') x JOIN gyd_v155_capturas c ON c.ref_id=x.ref_id AND c.equipo_id=? AND c.etapa=1'.$where.' ORDER BY c.actualizado DESC,x.ref_id DESC LIMIT 31 OFFSET '.$offset,$args);
 }
 public function captureSummary(int $team):array{
  $t=$this->own($team);
  return $this->one('SELECT COUNT(*) productos,COALESCE(SUM(c.fisico),0) piezas FROM ('.$this->refSQL($this->type($t)).') x JOIN gyd_v155_capturas c ON c.ref_id=x.ref_id AND c.equipo_id=? AND c.etapa=1',[...$this->refArgs((int)$t['jornada_id'],$this->type($t)),$team])??['productos'=>0,'piezas'=>0];
 }
 public function deleteCapture(int $team,int $ref,int $version):void{
  $pre=$this->own($team);$j=(int)$pre['jornada_id'];
  $this->tx(function()use($team,$ref,$version,$j){
   $this->working($j);$t=$this->own($team);if($t['cerrado_en'])throw new DomainException('Primer conteo cerrado.');
   $type=$this->type($t);$r=$this->ref($j,$type,$ref);if(!$r)throw new DomainException('Producto ajeno a esta jornada.');
   $old=$this->one('SELECT * FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=1 FOR UPDATE',[$team,$ref]);
   if(!$old||(int)$old['version']!==$version)throw new DomainException('La captura cambió o ya fue eliminada. Actualiza la tabla.');
   $this->q('DELETE FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=1',[$team,$ref]);
   $removedFinding=false;
   if($type==='FARMACIA'&&$r['hallazgo_estado']==='PENDIENTE'&&!$this->q('SELECT 1 FROM gyd_v155_capturas c JOIN gyd_v155_equipos e ON e.id=c.equipo_id WHERE e.jornada_id=? AND c.ref_id=? LIMIT 1',[$j,$ref])->fetchColumn()){
    $this->q("DELETE FROM inventarios_suc_farmacia_hallazgos WHERE jornada_id=? AND id=? AND estado='PENDIENTE'",[$j,$ref]);$removedFinding=true;
   }
   $this->event($j,'ELIMINAR_CAPTURA',['equipo'=>$team,'area'=>$t['area'],'ref'=>$ref,'etapa'=>1,'codigo'=>$r['articulo'],'descripcion'=>$r['descripcion'],'antes'=>$old,'hallazgo_eliminado'=>$removedFinding]);
  });
 }
 public function myBodegaFindings(int $team):array{
  $t=$this->own($team);if($this->type($t)!=='BODEGA'||$t['cerrado_en']||!$t['iniciado'])return [];
  return $this->rows('SELECT id,codigo,descripcion,fisico FROM gyd_v155_bodega_hallazgos WHERE jornada_id=? AND equipo_id=? AND vinculado_ref IS NULL ORDER BY id DESC',[$t['jornada_id'],$team]);
 }
 public function editBodegaFinding(int $team,int $id,mixed $previous,mixed $quantity,bool $delete):void{
  $previous=$this->qty($previous);$qty=$delete?0:$this->qty($quantity);if(!$delete&&!$qty)throw new DomainException('Un hallazgo debe tener cantidad positiva. Para retirarlo usa Eliminar.');
  $pre=$this->own($team);$j=(int)$pre['jornada_id'];
  $this->tx(function()use($team,$id,$previous,$qty,$delete,$j){
   $this->working($j);$t=$this->own($team);if($this->type($t)!=='BODEGA'||$t['cerrado_en'])throw new DomainException('Operación no permitida.');
   $old=$this->one('SELECT * FROM gyd_v155_bodega_hallazgos WHERE jornada_id=? AND equipo_id=? AND id=? AND vinculado_ref IS NULL FOR UPDATE',[$j,$team,$id]);
   if(!$old||(int)$old['fisico']!==$previous)throw new DomainException('El hallazgo cambió o fue identificado. Actualiza la tabla.');
   if($delete)$this->q('DELETE FROM gyd_v155_bodega_hallazgos WHERE id=? AND equipo_id=? AND jornada_id=? AND vinculado_ref IS NULL',[$id,$team,$j]);
   else $this->q('UPDATE gyd_v155_bodega_hallazgos SET fisico=? WHERE id=? AND equipo_id=? AND jornada_id=? AND vinculado_ref IS NULL',[$qty,$id,$team,$j]);
   $this->event($j,$delete?'ELIMINAR_HALLAZGO_BODEGA':'CORREGIR_HALLAZGO_BODEGA',['equipo'=>$team,'antes'=>$old,'fisico'=>$delete?null:$qty]);
  });
 }
 private function qty(mixed $v):int{if(!is_scalar($v)||!preg_match('/^\d{1,9}$/D',(string)$v))throw new DomainException('Cantidad entera entre 0 y 999999999.');return (int)$v;}
 public function capture(int $team,int $ref,int $stage,mixed $qty,string $mode,int $version):void{if($stage!==1)throw new DomainException('Los reconteos deben guardarse primero como borradores. Actualiza la pantalla.');$qty=$this->qty($qty);$pre=$this->own($team);$j=(int)$pre['jornada_id'];$this->tx(function()use($team,$ref,$stage,$qty,$mode,$version,$j){$this->working($j);$t=$this->own($team);$type=$this->type($t);$r=$this->ref($j,$type,$ref);if(!$r)throw new DomainException('Producto ajeno a esta jornada.');$old=$this->one('SELECT * FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=? FOR UPDATE',[$team,$ref,$stage]);if($stage===1){if($t['cerrado_en'])throw new DomainException('Primer conteo cerrado.');if($version!==(int)($old['version']??0))throw new DomainException('La captura cambió. Busca el código nuevamente.');if(!$old&&$mode!=='nuevo')throw new DomainException('Modo inválido.');if($old&&!in_array($mode,['sumar','reemplazar'],true))throw new DomainException('Elige sumar o corregir.');$total=$mode==='sumar'?(int)$old['fisico']+$qty:$qty;if($total>999999999)throw new DomainException('Total fuera de rango.');}else{if(!in_array($stage,[2,3,4],true)||!$t['cerrado_en']||$old||!$this->q('SELECT 1 FROM gyd_v155_solicitudes WHERE jornada_id=? AND tipo=? AND ref_id=? AND etapa=?',[$j,$type,$ref,$stage])->fetchColumn())throw new DomainException('Reconteo no solicitado o ya respondido.');$total=$qty;}$this->q('INSERT INTO gyd_v155_capturas(equipo_id,ref_id,etapa,fisico,usuario_id,version) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE fisico=VALUES(fisico),usuario_id=VALUES(usuario_id),version=version+1,actualizado=NOW()',[$team,$ref,$stage,$total,$this->u['id'],random_int(1,1000000000)]);$this->event($j,'CAPTURA',['equipo'=>$team,'area'=>$t['area'],'ref'=>$ref,'etapa'=>$stage,'antes'=>$old['fisico']??null,'fisico'=>$total,'modo'=>$mode]);});}
 public function discovery(int $team,string $code,string $desc,mixed $qty):void{$qty=$this->qty($qty);$pre=$this->own($team);$j=(int)$pre['jornada_id'];$code=trim($code);$desc=trim($desc);if(strlen($code)<2||strlen($code)>150||strlen($desc)<3||strlen($desc)>255||!$qty)throw new DomainException('Código, descripción y cantidad positiva obligatorios para un hallazgo.');$this->tx(function()use($team,$j,$code,$desc,$qty){$this->working($j);$t=$this->own($team);if($t['cerrado_en'])throw new DomainException('Primer conteo cerrado.');$type=$this->type($t);if($this->q('SELECT 1 FROM ('.$this->refSQL($type).') x WHERE BINARY articulo=? OR BINARY barras=? LIMIT 1',[...$this->refArgs($j,$type),$code,$code])->fetchColumn())throw new DomainException('El código existe. Búscalo y registra en el producto correcto.');if($type==='BODEGA'){$this->q('INSERT INTO gyd_v155_bodega_hallazgos(jornada_id,equipo_id,codigo,descripcion,fisico) VALUES(?,?,?,?,?)',[$j,$team,$code,$desc,$qty]);$this->event($j,'HALLAZGO_BODEGA',['equipo'=>$team,'codigo'=>$code,'descripcion'=>$desc,'fisico'=>$qty]);return;}$this->q('INSERT INTO inventarios_suc_farmacia_hallazgos(jornada_id,codigo,descripcion,creado_por) VALUES(?,?,?,?)',[$j,$code,$desc,$this->u['nombre']]);$ref=(int)$this->db->lastInsertId();if($ref<1000000000000)throw new DomainException('Rango de hallazgos incompatible.');$this->q('INSERT INTO gyd_v155_capturas(equipo_id,ref_id,etapa,fisico,usuario_id) VALUES(?,?,1,?,?)',[$team,$ref,$qty,$this->u['id']]);$this->event($j,'HALLAZGO_FARMACIA',['equipo'=>$team,'ref'=>$ref,'codigo'=>$code,'descripcion'=>$desc,'fisico'=>$qty]);});}
 public function closeTeam(int $team):void{$pre=$this->own($team);$j=(int)$pre['jornada_id'];$this->tx(function()use($team,$j){$this->working($j);$t=$this->own($team);if($t['cerrado_en'])throw new DomainException('Equipo ya finalizado.');$this->q('UPDATE gyd_v155_equipos SET cerrado_en=NOW() WHERE id=?',[$team]);$tot=$this->captureSummary($team);$this->event($j,'CERRAR_EQUIPO',['equipo'=>$team,'registros_c1'=>(int)$tot['productos'],'piezas_c1'=>(int)$tot['piezas']]);});}
 public function recountBoard168(int $team):array{
  $t=$this->own($team,false);if(!$t['cerrado_en'])return [];
  $j=(int)$t['jornada_id'];$type=$this->type($t);
  return $this->rows('SELECT x.ref_id,x.articulo,x.barras,x.descripcion,x.ubicacion,s.etapa,s.sentido,s.por_area168,k.equipo_id owner_equipo,COALESCE(u.nombre,k.usuario_nombre) owner_nombre,CASE WHEN d.equipo_id IS NULL THEN 0 ELSE 1 END guardado168,CASE WHEN co.equipo_id IS NULL THEN 0 ELSE 1 END enviado168 FROM gyd_v155_solicitudes s JOIN ('.$this->refSQL($type).') x ON x.ref_id=s.ref_id LEFT JOIN gyd_v168_tomas k ON k.jornada_id=s.jornada_id AND k.tipo=s.tipo AND k.ref_id=s.ref_id AND k.etapa=s.etapa AND k.area=? LEFT JOIN gyd_v155_equipos oe ON oe.id=k.equipo_id LEFT JOIN usuarios u ON u.id=oe.usuario_id LEFT JOIN gyd_v164_borradores d ON d.equipo_id=k.equipo_id AND d.ref_id=s.ref_id AND d.etapa=s.etapa LEFT JOIN gyd_v155_capturas co ON co.equipo_id=k.equipo_id AND co.ref_id=s.ref_id AND co.etapa=s.etapa LEFT JOIN gyd_v155_capturas c ON c.equipo_id=? AND c.ref_id=s.ref_id AND c.etapa=s.etapa WHERE s.jornada_id=? AND s.tipo=? AND (s.por_area168=1 OR c.equipo_id IS NULL) ORDER BY s.etapa,x.descripcion',[...$this->refArgs($j,$type),$t['area'],$team,$j,$type]);
 }
 public function pending(int $team):array{return array_values(array_filter($this->recountBoard168($team),fn($r)=>!(int)$r['por_area168']||(!(int)$r['enviado168']&&(!$r['owner_equipo']||(int)$r['owner_equipo']===$team))));}
 private function request168(int $j,string $type,int $ref,int $stage):?array{return $this->one('SELECT * FROM gyd_v155_solicitudes WHERE jornada_id=? AND tipo=? AND ref_id=? AND etapa=?',[$j,$type,$ref,$stage]);}
 private function claim168(array $t,int $ref,int $stage):?array{return $this->one('SELECT * FROM gyd_v168_tomas WHERE jornada_id=? AND tipo=? AND ref_id=? AND etapa=? AND area=?',[(int)$t['jornada_id'],$this->type($t),$ref,$stage,$t['area']]);}
 private function takeLocked168(array $t,int $ref,int $stage,string $reason=''):void{
  $j=(int)$t['jornada_id'];$team=(int)$t['id'];$type=$this->type($t);
  if(!in_array($stage,gyd1618Stages($j,2),true)||!$t['cerrado_en']||!$t['primer_conteo_sellado_en']||!$this->ref($j,$type,$ref))throw new DomainException('Reconteo no habilitado.');
  $req=$this->request168($j,$type,$ref,$stage);if(!$req||!(int)$req['por_area168'])throw new DomainException('Solicitud no disponible en modalidad por area.');
  $claim=$this->claim168($t,$ref,$stage);
  if($claim){if((int)$claim['equipo_id']!==$team)throw new DomainException('El producto ya fue tomado en esta area por '.$claim['usuario_nombre'].'. Actualiza.');if($this->q('SELECT 1 FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=?',[$team,$ref,$stage])->fetchColumn())throw new DomainException('Producto ya enviado.');return;}
  if($this->q('SELECT 1 FROM gyd_v155_capturas c JOIN gyd_v155_equipos e ON e.id=c.equipo_id WHERE e.jornada_id=? AND e.area=? AND c.ref_id=? AND c.etapa=? LIMIT 1',[$j,$t['area'],$ref,$stage])->fetchColumn())throw new DomainException('Ya existe respuesta de esta area.');
  $this->q('INSERT INTO gyd_v168_tomas(jornada_id,tipo,ref_id,etapa,area,equipo_id,usuario_id,usuario_nombre,observacion) VALUES(?,?,?,?,?,?,?,?,?)',[$j,$type,$ref,$stage,$t['area'],$team,$this->u['id'],$this->u['nombre'],$reason]);
  $this->event($j,'TOMAR_RECONTEO',['equipo'=>$team,'tipo'=>$type,'ref'=>$ref,'etapa'=>$stage]);
 }
 public function take168(int $team,int $ref,int $stage):void{$pre=$this->own($team);$j=(int)$pre['jornada_id'];$this->tx(function()use($team,$ref,$stage,$j){$this->working($j);$this->takeLocked168($this->own($team),$ref,$stage);});}
 public function release168(int $team,int $ref,int $stage):void{$pre=$this->own($team);$j=(int)$pre['jornada_id'];$this->tx(function()use($team,$ref,$stage,$j){$this->working($j);$t=$this->own($team);$k=$this->claim168($t,$ref,$stage);if(!$k||(int)$k['equipo_id']!==$team||$this->draft164($team,$ref,$stage)||$this->q('SELECT 1 FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=?',[$team,$ref,$stage])->fetchColumn())throw new DomainException('Solo puedes liberar una toma propia sin borrador ni envio.');$this->q('DELETE FROM gyd_v168_tomas WHERE jornada_id=? AND tipo=? AND ref_id=? AND etapa=? AND area=? AND equipo_id=?',[$j,$this->type($t),$ref,$stage,$t['area'],$team]);$this->event($j,'LIBERAR_RECONTEO',['equipo'=>$team,'tipo'=>$this->type($t),'ref'=>$ref,'etapa'=>$stage]);});}
 /** Pure comparison: absence is zero only when each team closed first round; later rounds require explicit answers. */
 public static function calculate(array $teamIds,array $caps,array $requests,array $adjustments,int $reference,bool $closed,array $teamAreas=[]):array{
  if(!$teamIds||!$closed)return ['etapa'=>1,'pendiente'=>true,'respuesta'=>0,'esperadas'=>count($teamIds),'fisico'=>null,'neto'=>null,'dif'=>null,'vigente'=>[]];
  $stage=1;$current=[];foreach($teamIds as $id)$current[$id]=(int)($caps[1][$id]['fisico']??0);$pending=false;$received=count($teamIds);$expected=count($teamIds);
  foreach([2,3,4] as $n){
   if(!isset($requests[$n]))break;$new=[];$answered=[];$duplicate=false;$byArea=!empty($requests[$n]['por_area168']);
   $expected=$byArea?count(array_unique(array_values($teamAreas))):count($teamIds);
   foreach($teamIds as $id)if(isset($caps[$n][$id])){
    $key=$byArea?($teamAreas[$id]??''):(string)$id;
    if($key===''||isset($answered[$key])){$duplicate=true;continue;}
    $answered[$key]=true;$new[$id]=(int)$caps[$n][$id]['fisico'];
   }
   $received=count($answered);if($duplicate||!$expected||$received!==$expected){$pending=true;break;}$stage=$n;$current=$new;
  }
  $f=array_sum($current);$net=array_sum(array_column($adjustments[$stage]??[],'neto'));return ['etapa'=>$stage,'pendiente'=>$pending,'respuesta'=>$received,'esperadas'=>$expected,'fisico'=>$f,'neto'=>$net,'dif'=>$f-$net-$reference,'vigente'=>$current];
 }
 private function snapshot(int $j,string $type):array{
  $meta=gyd164bMeta($this->db,$j);$tuxtla=gyd164bTuxtla($this->db,$j);if(($meta||$tuxtla)&&$type==='BODEGA')return ['teams'=>[],'rows'=>[],'closed'=>false,'precarga_hidalgo'=>$meta];
  $teams=$this->teamRows($j,$type);$ids=array_map('intval',array_column($teams,'id'));$closed=!empty($this->mode($j)['primer_conteo_sellado_en'])&&count($teams)>0&&count(array_filter($teams,fn($t)=>$t['cerrado_en']))===count($teams);$caps=[];$requests=[];$adjust=[];$final=[];
  foreach($this->rows('SELECT c.* FROM gyd_v155_capturas c JOIN gyd_v155_equipos e ON e.id=c.equipo_id WHERE e.jornada_id=? AND '.($type==='BODEGA'?"e.area='BODEGA'":($tuxtla?'1=1':"e.area<>'BODEGA'")),[$j]) as $c)$caps[$c['ref_id']][$c['etapa']][$c['equipo_id']]=$c;
  foreach($this->rows('SELECT * FROM gyd_v155_solicitudes WHERE jornada_id=? AND tipo=?',[$j,$type]) as $r)$requests[$r['ref_id']][$r['etapa']]=$r;
  foreach($this->rows('SELECT * FROM gyd_v155_ajustes WHERE jornada_id=? AND tipo=?',[$j,$type]) as $r)$adjust[$r['ref_id']][$r['etapa']][$r['area']]=$r;
  foreach($this->rows('SELECT * FROM gyd_v155_resueltos WHERE jornada_id=? AND tipo=?',[$j,$type]) as $r)$final[$r['ref_id']]=$r;
  $tasks169=$meta?gyd169TaskMap($this->db,$j):[];$refs=$this->refs($j,$type);if($meta)$refs=gyd164bRows($refs,gyd164bMap($this->db,$j),$meta);elseif($tuxtla)$refs=gyd164bTuxtlaRows($refs);$out=[];foreach($refs as $r){$id=(int)$r['ref_id'];$cc=$caps[$id]??[];$rr=$requests[$id]??[];$aa=$adjust[$id]??[];if($meta){[$r,$z]=gyd169Calculate($r,$ids,$cc,$rr,$aa,$closed,array_column($teams,'area','id'),$tasks169[$id]??[]);}else $z=self::calculate($ids,$cc,$rr,$aa,(int)$r['referencia'],$closed,array_column($teams,'area','id'));$mot=$final[$id]['motivo']??null;if($r['referencia']===null)$z['dif']=null;$z['estado']=$r['referencia']===null?'IDENTIFICAR':(!$closed?'PRIMER CONTEO ABIERTO':($z['pendiente']?'ESPERANDO RESPUESTAS':($z['dif']===0?'CUADRADO':($mot?'DIFERENCIA DOCUMENTADA':($z['etapa']<gyd1618Max($j)?'SOLICITAR CONTEO '.($z['etapa']+1):'CONFIRMAR DIFERENCIA')))));$out[$id]=$r+$z+['capturas'=>$cc,'solicitudes'=>$rr,'ajustes'=>$aa,'motivo'=>$mot];}return ['teams'=>$teams,'rows'=>$out,'closed'=>$closed];
 }
 public function report(int $j,string $type):array{$this->reportsOnly();$jj=$this->journey($j);if(!in_array($type,['FARMACIA','BODEGA'],true))throw new DomainException('Tipo inválido.');return gyd1620Overlay($this->snapshot($j,$type),$jj,$type);}
 public function request(int $j,string $type,int $ref,bool $all=false,array $selected=[]):int{$this->reportsOnly();$batch=[];if($selected){if($all||$ref||count($selected)>200)throw new DomainException('Selección inválida.');foreach($selected as $key){if(!is_string($key)||!preg_match('/^([1-9][0-9]*):([234])$/D',$key,$m))throw new DomainException('Selección inválida.');$batch[(int)$m[1]]=(int)$m[2];}}return $this->tx(function()use($j,$type,$ref,$all,$batch){$this->working($j);if(!in_array($type,['FARMACIA','BODEGA'],true))throw new DomainException('Tipo inválido.');$s=$this->snapshot($j,$type);if(!$s['closed'])throw new DomainException('Todos los equipos del tipo deben finalizar el primer recorrido.');if($type==='BODEGA'&&$this->q('SELECT 1 FROM gyd_v155_bodega_hallazgos WHERE jornada_id=? AND vinculado_ref IS NULL LIMIT 1',[$j])->fetchColumn())throw new DomainException('Identifica primero los hallazgos de bodega.');foreach($s['rows'] as $r)if($r['referencia']===null)throw new DomainException('Identifica todos los hallazgos de farmacia antes del reconteo.');if($batch){foreach($batch as $id=>$expected){$b=$s['rows'][$id]??null;if(!$b||$b['referencia']===null||$b['pendiente']||!$b['dif']||$b['motivo']||$b['etapa']>=gyd1618Max($j)||(int)$b['etapa']+1!==$expected)throw new DomainException('Una selección cambió de estado. Actualiza y vuelve a seleccionar. No se enviaron solicitudes.');}}$n=0;foreach($s['rows'] as $r){if($batch){if(!isset($batch[(int)$r['ref_id']]))continue;}elseif(!$all&&(int)$r['ref_id']!==$ref)continue;if($r['referencia']===null||$r['pendiente']||(($all||$batch)&&!$r['dif'])||$r['motivo']||$r['etapa']>=gyd1618Max($j))continue;$stage=$r['etapa']+1;$this->q('INSERT INTO gyd_v155_solicitudes(jornada_id,tipo,ref_id,etapa,sentido,creado_por,por_area168) VALUES(?,?,?,?,?,?,1)',[$j,$type,$r['ref_id'],$stage,($r['dif']<0?'FALTANTE':($r['dif']>0?'SOBRANTE':'REVISION')),$this->u['id']]);gyd169NewTask($this->db,$j,$type,(int)$r['ref_id'],$stage);$this->event($j,'SOLICITAR_RECONTEO',['tipo'=>$type,'ref'=>$r['ref_id'],'etapa'=>$stage,'diferencia'=>$r['dif'],'equipos'=>array_column($s['teams'],'id')]);$n++;}if(!$n)throw new DomainException('No hay productos elegibles para solicitar otro conteo.');return $n;});}
 // V15.6.1: una sola transaccion para crear la solicitud y registrar la respuesta.
 private static function reviewStage(array $r,int $team,int $j):int{
  if($r['referencia']===null||$r['motivo']||(int)$r['etapa']>=gyd1618Max($j))return 0;
  $stage=(int)$r['etapa']+1;
  if($r['pendiente']&&(!isset($r['solicitudes'][$stage])||isset($r['capturas'][$stage][$team])))return 0;
  return $stage;
 }
 public function nextReviewStage(int $team,int $ref):int{
  $t=$this->own($team);if(!$t['cerrado_en']||!$t['primer_conteo_sellado_en'])return 0;
  $s=$this->snapshot((int)$t['jornada_id'],$this->type($t));$r=$s['rows'][$ref]??null;
  if(!$s['closed']||!$r)return 0;$stage=self::reviewStage($r,$team,(int)$t['jornada_id']);if($stage&&isset($r['solicitudes'][$stage])){if(empty($r['solicitudes'][$stage]['por_area168']))return 0;$k=$this->claim168($t,$ref,$stage);if($k)return 0;}return $stage&&!$this->draft164($team,$ref,$stage)?$stage:0;
 }
 public function takeReview168(int $team,int $ref,int $expected,string $reason,string $other=''):int{
  $allowed=['Mercancía mezclada','Error de captura','Producto localizado posteriormente','Verificación adicional','Otro'];
  if(!in_array($reason,$allowed,true))throw new DomainException('Selecciona una observación válida.');
  if($reason==='Otro'){$other=trim($other);if($other===''||strlen($other)>1900)throw new DomainException('Especifica la observación (máximo 1900 bytes).');$reason='Otra observación: '.$other;}
  if(!in_array($expected,[2,3,4],true))throw new DomainException('Etapa inválida.');
  $pre=$this->own($team);$j=(int)$pre['jornada_id'];
  return $this->tx(function()use($team,$ref,$expected,$reason,$j){
   $this->working($j);$t=$this->own($team);if(!$t['cerrado_en']||!$t['primer_conteo_sellado_en'])throw new DomainException('Espera el sellado general del Conteo 1.');
   $type=$this->type($t);$s=$this->snapshot($j,$type);if(!$s['closed'])throw new DomainException('Espera a que todas las sesiones finalicen.');
   $r=$s['rows'][$ref]??null;if(!$r||$r['referencia']===null)throw new DomainException('Producto no disponible para reconteo.');
   $stage=self::reviewStage($r,$team,$j);if($stage!==$expected)throw new DomainException('La etapa cambió o ya registraste este reconteo. Busca nuevamente el producto.');
   if(!isset($r['solicitudes'][$stage])){
    if($type==='BODEGA'&&$this->q('SELECT 1 FROM gyd_v155_bodega_hallazgos WHERE jornada_id=? AND vinculado_ref IS NULL LIMIT 1',[$j])->fetchColumn())throw new DomainException('Consulta a INVENTARIOS por los hallazgos pendientes.');
    foreach($s['rows'] as $x)if($x['referencia']===null)throw new DomainException('Consulta a INVENTARIOS por los hallazgos pendientes.');
    $sentido=$r['dif']<0?'FALTANTE':($r['dif']>0?'SOBRANTE':'REVISION');
    $this->q('INSERT INTO gyd_v155_solicitudes(jornada_id,tipo,ref_id,etapa,sentido,creado_por,por_area168) VALUES(?,?,?,?,?,?,1)',[$j,$type,$ref,$stage,$sentido,$this->u['id']]);gyd169NewTask($this->db,$j,$type,$ref,$stage);
   }
   // INSERT exclusivo: nunca reemplaza una respuesta previa, incluso con doble clic.
   $req=$this->request168($j,$type,$ref,$stage);if(empty($req['por_area168']))throw new DomainException('Solicitud historica: usa la lista de reconteos de tu sesion.');
   $this->takeLocked168($t,$ref,$stage,$reason);
   $this->event($j,'REVERIFICACION_VOLUNTARIA',['equipo'=>$team,'tipo'=>$type,'ref'=>$ref,'codigo'=>$r['barras']?:$r['articulo'],'descripcion'=>$r['descripcion'],'etapa'=>$stage,'motivo'=>$reason,'equipos'=>array_column($s['teams'],'id')]);
   return $stage;
  });
 }

 // V15.6.4A: respuestas provisionales separadas de las capturas oficiales.
 private function draft164(int $team,int $ref,int $stage):?array{return $this->one('SELECT * FROM gyd_v164_borradores WHERE equipo_id=? AND ref_id=? AND etapa=?',[$team,$ref,$stage]);}
 private function writeDraft164(array $t,int $ref,int $stage,int $qty,string $reason,int $version):void{
  $team=(int)$t['id'];$j=(int)$t['jornada_id'];$type=$this->type($t);
  if(!in_array($stage,gyd1618Stages($j,2),true)||!$t['cerrado_en']||!$t['primer_conteo_sellado_en'])throw new DomainException('Reconteo no habilitado.');
  if(!$this->ref($j,$type,$ref)||!$this->q('SELECT 1 FROM gyd_v155_solicitudes WHERE jornada_id=? AND tipo=? AND ref_id=? AND etapa=?',[$j,$type,$ref,$stage])->fetchColumn()||$this->q('SELECT 1 FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=?',[$team,$ref,$stage])->fetchColumn())throw new DomainException('Reconteo no solicitado o ya enviado.');
  $req=$this->request168($j,$type,$ref,$stage);if(!empty($req['por_area168'])){$k=$this->claim168($t,$ref,$stage);if(!$k||(int)$k['equipo_id']!==$team)throw new DomainException('Debes tomar el producto antes de capturarlo.');if($reason==='')$reason=(string)$k['observacion'];}
  $old=$this->draft164($team,$ref,$stage);if((int)($old['version']??0)!==$version)throw new DomainException('El borrador cambió. Actualiza antes de guardar.');
  if($old){$reason=(string)$old['observacion'];$this->q('UPDATE gyd_v164_borradores SET fisico=?,usuario_id=?,version=version+1,actualizado=NOW() WHERE equipo_id=? AND ref_id=? AND etapa=?',[$qty,$this->u['id'],$team,$ref,$stage]);}
  else{$this->q('INSERT INTO gyd_v164_borradores(equipo_id,ref_id,etapa,fisico,usuario_id,observacion,version) VALUES(?,?,?,?,?,?,?)',[$team,$ref,$stage,$qty,$this->u['id'],$reason,random_int(1,1000000000)]);}
  $this->event($j,$old?'CORREGIR_BORRADOR':'GUARDAR_BORRADOR',['equipo'=>$team,'tipo'=>$type,'ref'=>$ref,'etapa'=>$stage,'antes'=>$old['fisico']??null,'fisico'=>$qty,'motivo'=>$reason]);
 }
 public function saveDraft164(int $team,int $ref,int $stage,mixed $quantity,int $version):void{
  $qty=$this->qty($quantity);$pre=$this->own($team);$j=(int)$pre['jornada_id'];$this->tx(function()use($team,$ref,$stage,$qty,$version,$j){$this->working($j);$t=$this->own($team);$this->writeDraft164($t,$ref,$stage,$qty,'',$version);});
 }
 public function deleteDraft164(int $team,int $ref,int $stage,int $version):void{
  $pre=$this->own($team);$j=(int)$pre['jornada_id'];$this->tx(function()use($team,$ref,$stage,$version,$j){$this->working($j);$t=$this->own($team);$old=$this->draft164($team,$ref,$stage);if(!in_array($stage,[2,3,4],true)||!$old||(int)$old['version']!==$version)throw new DomainException('Borrador inexistente o desactualizado.');$this->q('DELETE FROM gyd_v164_borradores WHERE equipo_id=? AND ref_id=? AND etapa=?',[$team,$ref,$stage]);$this->event($j,'ELIMINAR_BORRADOR',['equipo'=>$team,'tipo'=>$this->type($t),'ref'=>$ref,'etapa'=>$stage,'antes'=>$old['fisico'],'motivo'=>$old['observacion']]);});
 }
 public function drafts164(int $team):array{
  $t=$this->own($team);$j=(int)$t['jornada_id'];$type=$this->type($t);
  return $this->rows('SELECT d.*,x.articulo,x.barras,x.descripcion FROM gyd_v164_borradores d JOIN ('.$this->refSQL($type).') x ON x.ref_id=d.ref_id WHERE d.equipo_id=? ORDER BY d.etapa,x.descripcion',[...$this->refArgs($j,$type),$team]);
 }
 public function sendDrafts164(int $team,int $stage):int{
  $pre=$this->own($team);$j=(int)$pre['jornada_id'];if(!in_array($stage,gyd1618Stages($j,2),true))throw new DomainException('Etapa inválida.');
  return $this->tx(function()use($team,$stage,$j){$this->working($j);$t=$this->own($team);if(!$t['cerrado_en']||!$t['primer_conteo_sellado_en'])throw new DomainException('Reconteo no habilitado.');$type=$this->type($t);
   $pending=array_values(array_filter($this->pending($team),fn($r)=>(int)$r['etapa']===$stage&&(!(int)$r['por_area168']||(int)$r['owner_equipo']===$team)));if(!$pending)throw new DomainException('No hay nuevas respuestas pendientes.');
   $drafts=array_column(array_filter($this->drafts164($team),fn($r)=>(int)$r['etapa']===$stage),null,'ref_id');
   if(count($drafts)!==count($pending))throw new DomainException('Completa todas las solicitudes de esta etapa antes de enviar.');
   foreach($pending as $r)if(!isset($drafts[$r['ref_id']]))throw new DomainException('Falta capturar un producto solicitado.');
   $pieces=0;foreach($pending as $r){$d=$drafts[$r['ref_id']];$qty=(int)$d['fisico'];$pieces+=$qty;
    $this->q('INSERT INTO gyd_v155_capturas(equipo_id,ref_id,etapa,fisico,usuario_id,version) VALUES(?,?,?,?,?,?)',[$team,$r['ref_id'],$stage,$qty,$d['usuario_id'],random_int(1,1000000000)]);
    $this->event($j,'CAPTURA',['equipo'=>$team,'tipo'=>$type,'ref'=>$r['ref_id'],'etapa'=>$stage,'antes'=>null,'fisico'=>$qty,'modo'=>'reconteo_confirmado','motivo'=>$d['observacion'],'capturado_por'=>(int)$d['usuario_id']]);
   }
   $this->q('DELETE FROM gyd_v164_borradores WHERE equipo_id=? AND etapa=?',[$team,$stage]);$this->event($j,'ENVIAR_RECONTEO',['equipo'=>$team,'tipo'=>$type,'etapa'=>$stage,'registros'=>count($pending),'fisico'=>$pieces]);return count($pending);
  });
 }
 public function draftStatus164(int $j):array{
  $this->reportsOnly();$this->journey($j);return $this->rows("SELECT e.id,e.nombre,e.area,s.etapa,COUNT(*) solicitados,SUM(CASE WHEN c.equipo_id IS NOT NULL THEN 1 ELSE 0 END) enviados,SUM(CASE WHEN d.equipo_id IS NOT NULL AND c.equipo_id IS NULL THEN 1 ELSE 0 END) borradores FROM gyd_v155_equipos e JOIN gyd_v155_solicitudes s ON s.jornada_id=e.jornada_id AND s.tipo=CASE WHEN e.area='BODEGA' AND NOT EXISTS (SELECT 1 FROM gyd_v164b_tuxtla tg WHERE tg.jornada_id=e.jornada_id) THEN 'BODEGA' ELSE 'FARMACIA' END LEFT JOIN gyd_v155_capturas c ON c.equipo_id=e.id AND c.ref_id=s.ref_id AND c.etapa=s.etapa LEFT JOIN gyd_v164_borradores d ON d.equipo_id=e.id AND d.ref_id=s.ref_id AND d.etapa=s.etapa WHERE e.jornada_id=? AND (s.por_area168=0 OR EXISTS (SELECT 1 FROM gyd_v168_tomas k WHERE k.jornada_id=s.jornada_id AND k.tipo=s.tipo AND k.ref_id=s.ref_id AND k.etapa=s.etapa AND k.area=e.area AND k.equipo_id=e.id)) GROUP BY e.id,e.nombre,e.area,s.etapa ORDER BY s.etapa,e.area,e.nombre",[$j]);
 }
 public function adjust(int $j,string $type,int $ref,string $area,string $net,string $reason):void{$this->adminOnly();$reason=trim($reason);if(!preg_match('/^-?\d{1,9}$/D',$net)||strlen($reason)<8||strlen($reason)>2000)throw new DomainException('Neto entero y evidencia de movimientos obligatorios.');$this->tx(function()use($j,$type,$ref,$area,$net,$reason){$this->working($j);if(!in_array($type,['FARMACIA','BODEGA'],true)||!in_array($area,$type==='BODEGA'?['BODEGA']:((gyd164bTuxtla($this->db,$j)||gyd164bMeta($this->db,$j))?self::ROLES:['MOSTRADOR','PIQUEO','ALMACEN']),true))throw new DomainException('Área inválida.');$s=$this->snapshot($j,$type);$r=$s['rows'][$ref]??null;if(!$r||$r['pendiente']||$r['referencia']===null)throw new DomainException('Espera todos los conteos del producto.');$sum=0;if($area==='BODEGA'&&!empty($r['precarga_hidalgo'])){if((int)($r['bodega_etapa169']??1)!==(int)$r['etapa']||(int)$r['etapa']<2)throw new DomainException('Solo concilia Bodega cuando tenga verificacion fisica vigente en esta etapa.');$sum=(int)$r['bodega_vigente169'];}else foreach($s['teams'] as $t)if($t['area']===$area)$sum+=(int)($r['vigente'][$t['id']]??0);if($sum-(int)$net<0)throw new DomainException('El físico normalizado de esa área no puede ser negativo.');$this->q('INSERT INTO gyd_v155_ajustes(jornada_id,tipo,ref_id,etapa,area,neto,motivo,usuario_id) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE neto=VALUES(neto),motivo=VALUES(motivo),usuario_id=VALUES(usuario_id)',[$j,$type,$ref,$r['etapa'],$area,(int)$net,$reason,$this->u['id']]);$this->q('DELETE FROM gyd_v155_resueltos WHERE jornada_id=? AND tipo=? AND ref_id=?',[$j,$type,$ref]);$this->event($j,'AJUSTAR_MOVIMIENTOS',['tipo'=>$type,'ref'=>$ref,'etapa'=>$r['etapa'],'area'=>$area,'neto'=>$net,'motivo'=>$reason]);});}
 public function confirmFinal166(int $j,string $type,int $ref=0):int{
  $this->reportsOnly();

  return $this->tx(function()use($j,$type,$ref){
   $this->working($j);

   if(!in_array($type,['FARMACIA','BODEGA'],true)){
    throw new DomainException('Tipo invalido.');
   }

   $s=$this->snapshot($j,$type);

   if(!$s['closed']||!$s['rows']){
    throw new DomainException('El primer conteo debe estar sellado.');
   }

   if($type==='BODEGA'&&$this->q(
    'SELECT 1 FROM gyd_v155_bodega_hallazgos WHERE jornada_id=? AND vinculado_ref IS NULL LIMIT 1',
    [$j]
   )->fetchColumn()){
    throw new DomainException('Existen hallazgos de bodega pendientes.');
   }

   $targets=$ref?[$ref=>($s['rows'][$ref]??null)]:$s['rows'];

   foreach($targets as $r){
    if(!$r||$r['referencia']===null||$r['dif']===null||$r['pendiente']){
     throw new DomainException('Existen productos sin identificar o reconteos pendientes.');
    }

    if($r['dif']!=0&&(int)$r['etapa']<gyd1618Max($j)&&!$r['motivo']){
     throw new DomainException('Todavia existen diferencias pendientes de otro conteo.');
    }

    foreach($r['ajustes'] as $etapa=>$areas){
     if((int)$etapa>=(int)$r['etapa'])continue;

     foreach($areas as $area=>$ajuste){
      if(!isset($r['ajustes'][$r['etapa']][$area])){
       throw new DomainException('Falta actualizar la conciliacion de movimientos.');
      }
     }
    }
   }

   $n=0;

   foreach($targets as $r){
    if($r['motivo'])continue;

    $resultado=$r['dif']<0?'FALTANTE DEFINITIVO':
     ($r['dif']>0?'SOBRANTE DEFINITIVO':'CUADRADO CONFIRMADO');

    $motivo=$resultado.' - CONFIRMADO EN CONTEO '.$r['etapa'];

    $this->q(
     'INSERT INTO gyd_v155_resueltos(jornada_id,tipo,ref_id,motivo,usuario_id) VALUES(?,?,?,?,?)',
     [$j,$type,$r['ref_id'],$motivo,$this->u['id']]
    );

    $this->event($j,'CONFIRMAR_DIFERENCIA',[
     'tipo'=>$type,
     'ref'=>$r['ref_id'],
     'codigo'=>$r['barras']?:$r['articulo'],
     'descripcion'=>$r['descripcion'],
     'etapa'=>$r['etapa'],
     'fisico'=>$r['fisico'],
     'diferencia'=>$r['dif'],
     'motivo'=>$motivo
    ]);

    $n++;
   }

   return $n;
  });
 }

 public function resolve(int $j,string $type,int $ref,string $reason):void{$this->reportsOnly();$reason=trim($reason);if(strlen($reason)<8||strlen($reason)>2000)throw new DomainException('Documenta la diferencia definitiva.');$this->tx(function()use($j,$type,$ref,$reason){$this->working($j);if(!in_array($type,['FARMACIA','BODEGA'],true))throw new DomainException('Tipo inválido.');$r=$this->snapshot($j,$type)['rows'][$ref]??null;if(!$r||$r['pendiente']||(int)$r['etapa']!==gyd1618Max($j)||!$r['dif']||$r['referencia']===null)throw new DomainException('Solo diferencias del ultimo conteo completo.');$this->q('INSERT INTO gyd_v155_resueltos(jornada_id,tipo,ref_id,motivo,usuario_id) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE motivo=VALUES(motivo),usuario_id=VALUES(usuario_id)',[$j,$type,$ref,$reason,$this->u['id']]);$this->event($j,'CONFIRMAR_DIFERENCIA',['tipo'=>$type,'ref'=>$ref,'diferencia'=>$r['dif'],'motivo'=>$reason]);});}
 public function identify(int $j,int $ref,?int $target,mixed $reference,string $reason):void{$this->adminOnly();$reason=trim($reason);if(strlen($reason)<8||strlen($reason)>2000)throw new DomainException('Documenta la identificación.');$this->tx(function()use($j,$ref,$target,$reference,$reason){$this->working($j);$h=$this->one("SELECT * FROM inventarios_suc_farmacia_hallazgos WHERE id=? AND jornada_id=? AND estado='PENDIENTE' FOR UPDATE",[$ref,$j]);if(!$h)throw new DomainException('Hallazgo no pendiente.');if($target){$r=$this->ref($j,'FARMACIA',$target);if(!$r||$r['hallazgo_estado']!==null||$this->q("SELECT 1 FROM gyd_v155_solicitudes WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id=? LIMIT 1",[$j,$target])->fetchColumn()||$this->q("SELECT 1 FROM gyd_v155_ajustes WHERE jornada_id=? AND tipo='FARMACIA' AND ref_id=? LIMIT 1",[$j,$target])->fetchColumn())throw new DomainException('Destino inválido o ya tiene reconteos/ajustes. Identifica hallazgos antes de solicitar reconteos.');foreach($this->rows('SELECT c.* FROM gyd_v155_capturas c JOIN gyd_v155_equipos e ON e.id=c.equipo_id WHERE e.jornada_id=?'.(gyd164bTuxtla($this->db,$j)?'':" AND e.area<>'BODEGA'").' AND c.ref_id=? AND c.etapa=1',[$j,$ref]) as $c){$existing=$this->one('SELECT fisico FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=1',[$c['equipo_id'],$target]);if((int)($existing['fisico']??0)+(int)$c['fisico']>999999999)throw new DomainException('Total fuera de rango.');$this->q('INSERT INTO gyd_v155_capturas(equipo_id,ref_id,etapa,fisico,usuario_id) VALUES(?,?,1,?,?) ON DUPLICATE KEY UPDATE fisico=fisico+VALUES(fisico),version=version+1,actualizado=NOW()',[$c['equipo_id'],$target,$c['fisico'],$c['usuario_id']]);}$this->q("UPDATE inventarios_suc_farmacia_hallazgos SET estado='VINCULADO',ref_destino=?,motivo=?,resuelto_por=?,resuelto_en=NOW() WHERE id=?",[$target,$reason,$this->u['nombre'],$ref]);}else{$q=$this->qty($reference);if($q!==0)throw new DomainException('Hallazgo sin referencia congelada: solo confirma referencia cero tras verificar WinCaja, o vincula al producto correcto.');$this->q("UPDATE inventarios_suc_farmacia_hallazgos SET estado='CONFIRMADO',referencia_confirmada=0,motivo=?,resuelto_por=?,resuelto_en=NOW() WHERE id=?",[$reason,$this->u['nombre'],$ref]);}$this->event($j,'IDENTIFICAR',['ref'=>$ref,'destino'=>$target,'motivo'=>$reason]);});}
 public function bodegaFindings(int $j):array{$this->reportsOnly();return $this->rows('SELECT h.*,e.nombre equipo FROM gyd_v155_bodega_hallazgos h JOIN gyd_v155_equipos e ON e.id=h.equipo_id WHERE h.jornada_id=? ORDER BY h.id',[$j]);}
 public function linkBodega(int $j,int $id,int $target,string $reason):void{$this->adminOnly();$reason=trim($reason);if(strlen($reason)<8||strlen($reason)>2000)throw new DomainException('Explica la identificación y ubicación.');$this->tx(function()use($j,$id,$target,$reason){$this->working($j);if(gyd164bMeta($this->db,$j)||gyd164bTuxtla($this->db,$j))throw new DomainException('Los hallazgos de esta jornada se identifican desde el concentrado general.');$h=$this->one('SELECT * FROM gyd_v155_bodega_hallazgos WHERE id=? AND jornada_id=? AND vinculado_ref IS NULL FOR UPDATE',[$id,$j]);$r=$this->ref($j,'BODEGA',$target);if(!$h||!$r||$this->q("SELECT 1 FROM gyd_v155_solicitudes WHERE jornada_id=? AND tipo='BODEGA' AND ref_id=? LIMIT 1",[$j,$target])->fetchColumn()||$this->q("SELECT 1 FROM gyd_v155_ajustes WHERE jornada_id=? AND tipo='BODEGA' AND ref_id=? LIMIT 1",[$j,$target])->fetchColumn())throw new DomainException('Referencia no válida o ya en reconteo.');$old=$this->one('SELECT fisico FROM gyd_v155_capturas WHERE equipo_id=? AND ref_id=? AND etapa=1',[$h['equipo_id'],$target]);if((int)($old['fisico']??0)+(int)$h['fisico']>999999999)throw new DomainException('Total fuera de rango.');$this->q('INSERT INTO gyd_v155_capturas(equipo_id,ref_id,etapa,fisico,usuario_id) VALUES(?,?,1,?,?) ON DUPLICATE KEY UPDATE fisico=fisico+VALUES(fisico),version=version+1,actualizado=NOW()',[$h['equipo_id'],$target,$h['fisico'],$this->u['id']]);$this->q('UPDATE gyd_v155_bodega_hallazgos SET vinculado_ref=?,motivo=? WHERE id=?',[$target,$reason,$id]);$this->event($j,'VINCULAR_HALLAZGO_BODEGA',['id'=>$id,'ref'=>$target,'motivo'=>$reason]);});}
 public function publish(int $j):void{$this->adminOnly();$this->tx(function()use($j){$jj=$this->working($j);if($this->q('SELECT 1 FROM gyd_v164_borradores d JOIN gyd_v155_equipos e ON e.id=d.equipo_id WHERE e.jornada_id=? LIMIT 1',[$j])->fetchColumn())throw new DomainException('Existen borradores de reconteo sin enviar.');if($this->q('SELECT 1 FROM inventarios_suc_area_capturas WHERE jornada_id=? LIMIT 1',[$j])->fetchColumn()||$this->q('SELECT 1 FROM inventarios_suc_areas WHERE jornada_id=? AND cerrado_en IS NOT NULL LIMIT 1',[$j])->fetchColumn())throw new DomainException('Ya existen capturas/cierres del flujo anterior. No se sobrescriben.');if($this->q('SELECT 1 FROM gyd_v155_bodega_hallazgos WHERE jornada_id=? AND vinculado_ref IS NULL LIMIT 1',[$j])->fetchColumn())throw new DomainException('Hay hallazgos de bodega sin identificar.');$preHidalgo=gyd164bMeta($this->db,$j);$tuxtla=gyd164bTuxtla($this->db,$j);$types=(int)$jj['sucursal_id']>=3&&!$preHidalgo&&!$tuxtla?['FARMACIA','BODEGA']:['FARMACIA'];$snap=[];foreach($types as $type){$s=$this->snapshot($j,$type);if(!$s['closed']||!$s['rows'])throw new DomainException('Faltan equipos o referencias de '.$type);foreach($s['rows'] as $r)if($r['referencia']===null||$r['pendiente']||($r['dif']!==0&&!$r['motivo']))throw new DomainException('Existen diferencias, hallazgos o reconteos pendientes de '.$type);foreach($s['rows'] as $r){for($n=1;$n<$r['etapa'];$n++)foreach($r['ajustes'][$n]??[] as $a=>$prev)if(!isset($r['ajustes'][$r['etapa']][$a]))throw new DomainException('Revisa el neto de movimientos del último conteo para '.$r['articulo'].' / '.$a);}$snap[$type]=$s;}
  $insert=$this->db->prepare('INSERT INTO inventarios_suc_area_capturas(jornada_id,area,ref_id,fisico,neto,ubicacion,nota,usuario_nombre,contado_en,revisiones) VALUES(?,?,?,?,?,?,?,?,NOW(),?)');foreach($snap as $type=>$s){foreach($s['rows'] as $r){$stage=$r['etapa'];$areas=$type==='BODEGA'?['BODEGA']:($tuxtla?self::ROLES:['MOSTRADOR','PIQUEO','ALMACEN']);foreach($areas as $a){$total=0;$explicit=false;foreach($s['teams'] as $t)if($t['area']===$a){$total+=(int)($r['vigente'][$t['id']]??0);$explicit=$explicit||isset($r['capturas'][$stage][$t['id']]);}$adj=$r['ajustes'][$stage][$a]??null;if($type==='FARMACIA'&&!$explicit&&!$total&&!$adj)continue;$note='CONSOLIDADO POR EQUIPOS · CONTEO '.$stage.($adj?' · '.$adj['motivo']:'');$insert->execute([$j,$a,$r['ref_id'],$total,(int)($adj['neto']??0),$r['ubicacion'],$note,$this->u['nombre'],$stage-1]);}}}
  $this->q('UPDATE inventarios_suc_areas SET cerrado_en=NOW(),cerrado_por=? WHERE jornada_id=?'.($preHidalgo?" AND area<>'BODEGA'":''),[$this->u['nombre'],$j]);$ctl=new InventariosSucursalesController($this->u,$this->db);foreach($snap as $type=>$s){foreach($ctl->concentrado($j,$type) as $r){$src=$s['rows'][$r['ref_id']]??null;if(!$src||$r['dif']!==$src['dif'])throw new DomainException('Diferencia de consolidación. Se revierte la publicación.');if($src['motivo']&&$r['dif']!==0)$this->q('INSERT INTO inventarios_suc_resultados(jornada_id,tipo,ref_id,motivo,huella) VALUES(?,?,?,?,?)',[$j,$type,$r['ref_id'],($r['dif']<0?'FALTANTE':'SOBRANTE').' DEFINITIVO EN CONTEO '.$src['etapa'].' · '.$src['motivo'],$r['huella']]);if($type==='FARMACIA'&&$src['etapa']>1)$this->audit($j,'RECONTEO_FARMACIA_V9',['ref'=>$r['ref_id'],'conteo'=>$src['etapa'],'captura_hash'=>hash('sha256',InventariosSucExcel::json($r['capturas'])),'origen'=>'V15.5 EQUIPOS']);}}
  $this->q('UPDATE gyd_v155_jornadas SET publicado_en=NOW() WHERE jornada_id=?',[$j]);$this->event($j,'PUBLICAR',['tipos'=>$types]);$this->audit($j,'PUBLICAR_CONTEOS_EQUIPOS',['tipos'=>$types]);
  // Cierre con el mismo formato congelado que utiliza el reporte oficial.
  $all=[];foreach($types as $type){$rows=$ctl->concentrado($j,$type);foreach($rows as $r)if(in_array($r['estado'],['PENDIENTE','POR VERIFICAR','IDENTIFICAR HALLAZGO'],true))throw new DomainException('La consolidación oficial conserva pendientes.');$all[$type]=$rows;}$this->q('UPDATE inventarios_suc_jornadas SET activa=NULL,cerrado_en=NOW(),cierre_nombre=?,resumen_json=? WHERE id=?',[$this->u['nombre'],InventariosSucExcel::json($all),$j]);$this->audit($j,'CERRAR_SUCURSAL',['tipos'=>$types,'origen'=>'V15.5']);});}
}
