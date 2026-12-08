<?php
// Consulta y presentación: nunca escribe capturas, movimientos ni existencias.
function inventariosReporteUbicacion(array $r): string {
    return empty($r['rack'])?'SIN UBICACIÓN':'R'.$r['rack'].'N'.$r['nivel'].'Z'.sprintf('%02d',$r['zona']);
}
function inventariosReporteObservaciones(array $p): array {
    $rows=$p['filas']??[]; if(!$rows)return [];
    $ids=[];$locations=[];$missing=[];$review=[];$positive=[];$negative=[];$sum=0;$sys=0;$physical=0;$valid=true;
    foreach($rows as $r){
        $loc=inventariosReporteUbicacion($r);$id=(int)($r['detalle_id']??0);
        if(isset($locations[$loc])){$valid=false;$review[]=$loc.' (duplicada)';}$locations[$loc]=true;
        if($id){if(isset($ids[$id]))$valid=false;$ids[$id]=$r;}
        if(($r['fisico']??null)===null){$missing[]=$loc;continue;}
        if(!$id||!empty($r['revision'])||($r['diferencia']??null)===null||($r['fisico_conciliado']??null)===null||($r['pendiente_estado']??'')==='RECONTEO'){$review[]=$loc;continue;}
        $d=(int)$r['diferencia'];$s=(int)$r['sistema'];$f=(int)$r['fisico_conciliado'];
        if($d!==$f-$s){$review[]=$loc;continue;}
        $sum+=$d;$sys+=$s;$physical+=$f;
        if($d>0){$positive[]=$loc.' (+'.$d.')';}
        if($d<0)$negative[]=$loc.' ('.$d.')';
    }
    $complete=$valid&&!$missing&&!$review&&empty($p['revision'])&&count($rows)===(int)($p['total']??0)&&(int)($p['capturados']??0)===(int)($p['total']??0)&&$sys===(int)$p['sistema']&&$physical===(int)$p['fisico'];
    // Compensación por distribución comprobada, incluso si el destino ya estaba registrado.
    $zero=$complete&&$sum===0&&$sys===$physical&&$positive&&$negative;
    $out=[];
    foreach($ids as $id=>$r){
        $d=$r['diferencia']??null;$loc=inventariosReporteUbicacion($r);$pending=in_array($r['pendiente_estado']??'',['PENDIENTE','RECONTEO'],true);
        $note='';$status='normal';$diff=$d;
        if($zero&&$d!==null&&(int)$d!==0){
            $diff=0;$status='conciliado';
             $note='Existencia general correcta: '.number_format($sys).' piezas en sistema y '.number_format($physical).' verificadas. '.((int)$d<0?'Mercancía compensada en: '.implode(', ',$positive):'Compensa faltantes en: '.implode(', ',$negative)).'. Diferencia original: '.((int)$d>0?'+':'').$d.'.';
            if(!empty($p['pendientes_localizacion']))$note.=' Expediente de revisión aún abierto.';
            if((int)($p['finalizados']??0)<(int)$p['total'])$note.=' Conteo de destino aún abierto.';
        }elseif($d===null||((int)$d!==0&&!$complete)||$pending){
            $status='revision';
            if($missing)$note.='Falta contar físicamente: '.implode(', ',$missing).'. ';
            if($review)$note.='Es necesario reverificar: '.implode(', ',array_unique($review)).'. ';
            if(!$valid)$note.='Revisar duplicidades. ';
            if($positive&&(int)$d<0)$note.='Se encontraron piezas adicionales en: '.implode(', ',$positive).'. ';
            if($pending)$note.='Mercancía pendiente de localizar o volver a contar. ';
            if(!$note)$note='Aún no se puede determinar si hay un faltante o sobrante general. ';
            if($d!==null)$note.='Diferencia de esta ubicación: '.((int)$d>0?'+':'').$d.' piezas; no es definitiva.';
            if($pending||$d===null)$diff=null;
        }elseif($complete&&$d!==null&&(int)$d!==0){
            $note='Diferencia de esta ubicación: '.((int)$d>0?'+':'').$d.' piezas. En toda la bodega: '.($sum<0?'faltan ':($sum>0?'sobran ':'cuadran ')).number_format(abs($sum)).' piezas ('.($sum>0?'+':'').$sum.').';
            if((int)($p['finalizados']??0)<(int)$p['total'])$note.=' Resultado preliminar; hay conteos abiertos.';
        }
        $out[$id]=['diferencia'=>$diff,'sistema'=>$r['sistema'],'fisico'=>$r['fisico'],'fisico_conciliado'=>$r['fisico_conciliado']??null,'nota'=>trim($note),'estado'=>$status,'completo'=>$complete,'ubicaciones_pendientes'=>array_values(array_unique(array_merge($missing,$review))),'otras_ubicaciones'=>array_values(array_filter(array_keys($locations),fn($x)=>$x!==$loc))];
    }
    return $out;
}
// Compatibilidad con reportes de distribución existentes.
function inventariosDiferenciasReporte(array $p): array {
    return array_filter(inventariosReporteObservaciones($p),fn($r)=>$r['estado']==='conciliado');
}
