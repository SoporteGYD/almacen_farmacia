<?php
require_once __DIR__.'/../config/database.php';
/** Return true when the ciego route is explicitly allowed; otherwise preserve the old allowlist. */
function inventariosCiegoControlAcceso(?array $u):bool {
 if(strtoupper(trim((string)($u['rol']??'')))!=='INVENTARIOS'||(int)($u['almacen_id']??0)!==1)return false;
 $script=basename((string)($_SERVER['SCRIPT_NAME']??''));
 if($script==='inventarios_ciego.php')return true;
 if(in_array($script,['logout.php','session_keepalive.php'],true))return false;
 try{$db=(new Database())->connect();$active=(int)$db->query('SELECT id FROM inventarios_ciego_jornadas WHERE activa=1 LIMIT 1')->fetchColumn();}
 catch(Throwable $e){error_log('Candado de inventario ciego: '.$e->getMessage());http_response_code(503);exit('No se pudo comprobar el candado de Inventario Ciego. Informa al administrador.');}
 if(!$active)return false;
 header('Cache-Control: no-store, private');
 if(in_array($script,['existencias.php','inventarios_fisico.php','inventarios_virtual.php','inventarios_control.php','inventarios_pendientes.php','dashboard.php'],true)&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'text/html')){
  header('Location: '.rtrim(dirname((string)$_SERVER['SCRIPT_NAME']),'/\\').'/inventarios_ciego.php?id='.$active, true,303);exit;
 }
 http_response_code(403);exit('Conteo ciego activo: las consultas de existencias y otros módulos están bloqueadas hasta finalizar el conteo.');
}
