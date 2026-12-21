<?php
// Ejecutar en CLI desde la raíz del proyecto. No reemplaza los archivos existentes.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=$argv[1]??dirname(__DIR__);$paths=[$root.'/app/views/layouts/header.php',$root.'/app/helpers/auth.php'];$new=[];$old=[];
foreach($paths as $p){$old[$p]=file_get_contents($p);if($old[$p]===false){fwrite(STDERR,"No se pudo leer $p\n");exit(1);}}
$h=$old[$paths[0]];$anchor='<a href="inventarios_control.php">Control de Inventarios</a>';$link='<a href="inventarios_sucursales.php">Inventario de Sucursales</a>';
if(!str_contains($h,$link)){if(substr_count($h,$anchor)!==2){fwrite(STDERR,"No se encontraron ambos puntos del menú. No se modificaron archivos.\n");exit(1);}$h=str_replace($anchor,$anchor."\n                ".$link,$h);}
$a=$old[$paths[1]];if(!preg_match('/function\s+verificarAccesoInventarios\s*\([^)]*\)\s*:\s*void\s*\{.*?\n\}/s',$a,$m)){fwrite(STDERR,"No se encontró la función de permisos. No se modificaron archivos.\n");exit(1);}
$fn=$m[0];if(!str_contains($fn,"'inventarios_sucursales.php'")){if(substr_count($fn,"'inventarios_control.php'")!==1){fwrite(STDERR,"No se encontró el punto exacto de permisos. No se modificaron archivos.\n");exit(1);}$fn=str_replace("'inventarios_control.php'","'inventarios_control.php', 'inventarios_sucursales.php'",$fn);$a=str_replace($m[0],$fn,$a);}
$new=[$paths[0]=>$h,$paths[1]=>$a];$backup=sys_get_temp_dir().'/inventarios_sucursales_'.bin2hex(random_bytes(6));if(!mkdir($backup,0700)){fwrite(STDERR,"No se pudo crear respaldo.\n");exit(1);}
foreach($new as $p=>$s){if(file_put_contents($backup.'/'.basename($p),$old[$p])===false||file_put_contents($backup.'/test_'.basename($p),$s)===false)exit(1);passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($backup.'/test_'.basename($p)),$code);if($code!==0)exit(1);}
foreach($new as $p=>$s)if(file_put_contents($p,$s,LOCK_EX)===false){foreach($old as $q=>$o)file_put_contents($q,$o,LOCK_EX);fwrite(STDERR,"Error al guardar. Respaldo: $backup\n");exit(1);}echo "Menú y permisos instalados. Respaldo: $backup\n";
