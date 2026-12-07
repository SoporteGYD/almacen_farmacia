<?php
require_once __DIR__.'/audit.php';
function auditInventarios(PDO $db, array $u, string $module, string $action, string $entity, int $id, string $description, ?array $before=null, ?array $after=null, array $meta=[]): void {
    $u['almacen_id']=1; $u['almacen_nombre']='CD HIDALGO';
    if (!auditLog(['usuario'=>$u,'modulo'=>'Área de Inventarios - '.$module,'accion'=>$action,'entidad'=>$entity,'registro_id'=>$id,'descripcion'=>$description,'anteriores'=>$before,'nuevos'=>$after,'metadata'=>$meta],$db)) {
        throw new RuntimeException('No se pudo registrar la auditoría de inventarios.');
    }
}
