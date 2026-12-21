<?php
// CLI only. Patch the exact installed auth.php without replacing unrelated local changes.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=$argv[1]??dirname(__DIR__);$path=$root.'/app/helpers/auth.php';$source=file_get_contents($path);
if($source===false){fwrite(STDERR,"No se pudo leer auth.php.\n");exit(1);}
$marker='inventariosCiegoControlAcceso(currentUser())';
if(str_contains($source,$marker)){echo "Candado ya instalado.\n";exit;}
$needle='verificarAccesoInventarios();';
if(substr_count($source,$needle)!==1||!str_contains($source,'function requireLogin()')){fwrite(STDERR,"No se encontró el punto exacto de integración. No se cambió auth.php.\n");exit(1);}
$replacement="require_once __DIR__ . '/inventarios_ciego_acceso.php';\n    if (!inventariosCiegoControlAcceso(currentUser())) verificarAccesoInventarios();";
$new=str_replace($needle,$replacement,$source);
$backup=sys_get_temp_dir().'/auth_pre_ciego_'.bin2hex(random_bytes(6)).'.php';
if(file_put_contents($backup,$source,LOCK_EX)===false){fwrite(STDERR,"No se pudo respaldar auth.php.\n");exit(1);}
$tmp=tempnam(dirname($path),'auth_ciego_');if($tmp===false||file_put_contents($tmp,$new,LOCK_EX)===false){fwrite(STDERR,"No se pudo preparar auth.php.\n");exit(1);}
$cmd=escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp);passthru($cmd,$code);if($code!==0){unlink($tmp);exit(1);}
// Windows rename over an existing file may fail; write only after syntax and backup verified.
if(file_put_contents($path,$new,LOCK_EX)===false){unlink($tmp);fwrite(STDERR,"No se pudo guardar auth.php. Respaldo: $backup\n");exit(1);}unlink($tmp);echo "Candado instalado. Respaldo fuera del proyecto: $backup\n";
