<?php
// Consulta y presentación: nunca escribe capturas, movimientos ni existencias.
function inventariosReporteUbicacion(array $r): string {
    return (empty($r['rack'])||empty($r['nivel'])||empty($r['zona']))?'SIN UBICACIÓN':'R'.$r['rack'].'N'.$r['nivel'].'Z'.sprintf('%02d',$r['zona']);
}
function inventariosReporteObservaciones(array $p): array {
    $rows=$p['filas']??[]; if(!$rows)return [];
    $ids=[];$locations=[];$missing=[];$review=[];$positive=[];$negative=[];$sum=0;$sys=0;$physical=0;$valid=true;
    foreach($rows as $r){
        $loc=inventariosReporteUbicacion($r);$id=(int)($r['detalle_id']??0);
        if(isset($locations[$loc])){$valid=false;$review[]=$loc.' (duplicada)';}$locations[$loc]=true;
        if($id){if(isset($ids[$id]))$valid=false;$ids[$id]=$r;}
        if(($r['fisico']??null)===null){$missing[]=$loc;continue;}
        if((!$id&&empty($r['validacion_cierre']))||!empty($r['revision'])||($r['diferencia']??null)===null||($r['fisico_conciliado']??null)===null||($r['pendiente_estado']??'')==='RECONTEO'){$review[]=$loc;continue;}
        $d=(int)$r['diferencia'];$s=(int)$r['sistema'];$f=(int)$r['fisico_conciliado'];
        if($d!==$f-$s){$review[]=$loc;continue;}
        $sum+=$d;$sys+=$s;$physical+=$f;
        if($d>0){$positive[]=$loc.' (+'.$d.')';}
        if($d<0)$negative[]=$loc.' ('.$d.')';
    }
    $complete=$valid&&!$missing&&!$review&&empty($p['revision'])&&count($rows)===(int)($p['total']??0)&&(int)($p['capturados']??0)===(int)($p['total']??0)&&$sys===(int)$p['sistema']&&$physical===(int)$p['fisico'];
    // Compensación por distribución comprobada, incluso si el destino ya estaba registrado.
    $zero=$complete&&$sum===0&&$sys===$physical&&$positive&&$negative;
    // Allocate only documented, verified opposite differences, once per source budget.
    $allocation=[];$budget=[];
    foreach($ids as $id=>$r)if(empty($r['revision'])&&($r['diferencia']??0)<0&&($r['fisico_conciliado']??null)!==null&&($r['pendiente_estado']??'')!=='RECONTEO')$budget[$id]=-(int)$r['diferencia'];
    if($valid){ksort($ids);foreach($ids as $id=>$r){
        $link=$r['localizacion']??null;
        if(!$link&&!empty($r['encontrado_fisico'])){
            $candidates=array_filter($ids,fn($x)=>($x['producto_id']??null)===($r['producto_id']??null)&&($x['ronda']??null)===($r['ronda']??null)&&empty($x['revision'])&&($x['diferencia']??0)<0&&($x['pendiente_estado']??'')!=='RECONTEO');
            if(count($candidates)===1)$link=['origen'=>(int)array_key_first($candidates),'cantidad'=>(int)$r['fisico'],'producto'=>(int)$r['producto_id'],'inferido'=>true];
        }
        $origin=(int)($link['origen']??0);$source=$ids[$origin]??null;$d=(int)($r['diferencia']??0);
        if(!$source||$origin===$id||empty($r['encontrado_fisico'])||!empty($r['revision'])||($r['pendiente_estado']??'')==='RECONTEO'||$d<=0||($r['fisico_conciliado']??null)===null||($link['cantidad']??null)!==(int)$r['fisico']||($link['producto']??null)!==(int)($r['producto_id']??0)||($source['producto_id']??null)!==($r['producto_id']??null)||($source['ronda']??null)!==($r['ronda']??null)||$d!==(int)$r['fisico_conciliado']-(int)$r['sistema']||!isset($budget[$origin]))continue;
        if((int)$source['diferencia']!==(int)$source['fisico_conciliado']-(int)$source['sistema'])continue;
        $n=min($d,$budget[$origin]);if($n<=0)continue;$budget[$origin]-=$n;
        $allocation[$id][]=['cantidad'=>$n,'otro'=>inventariosReporteUbicacion($source),'signo'=>1,'inferido'=>!empty($link['inferido'])];
        $allocation[$origin][]=['cantidad'=>$n,'otro'=>inventariosReporteUbicacion($r),'signo'=>-1,'inferido'=>!empty($link['inferido'])];
    }}
    $out=[];
    foreach($ids as $id=>$r){
        $d=$r['diferencia']??null;$loc=inventariosReporteUbicacion($r);$pending=in_array($r['pendiente_estado']??'',['PENDIENTE','RECONTEO'],true);
        $note='';$status='normal';$diff=$d;
        if($zero&&$d!==null&&(int)$d!==0){
            $diff=0;$status='conciliado';
             $note='Existencia general correcta: '.number_format($sys).' piezas en sistema y '.number_format($physical).' verificadas. '.((int)$d<0?'Se encontraron piezas en otras ubicaciones: '.implode(', ',$positive):'Se encontraron piezas adicionales aquí; las ubicaciones con menos piezas de las registradas son: '.implode(', ',$negative)).'. Diferencia original: '.((int)$d>0?'+':'').$d.'.';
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
        $reportSystem=null;$reportPhysical=null;
        if(isset($allocation[$id])){
            $offset=0;$notes=[];foreach($allocation[$id] as $a){
                $offset+=$a['signo']*$a['cantidad'];$n=number_format($a['cantidad']);
                if($a['signo']>0){
                    $notes[]=$n.' piezas se encontraron físicamente en '.$loc.(!empty($a['inferido'])?'; la ubicación registrada '.$a['otro'].' presenta una diferencia verificada de la misma mercancía, pero el origen no está vinculado directamente.':' y no en '.$a['otro'].', donde estaban registradas en el sistema.');
                }else{
                    $notes[]=$n.' piezas se encontraron físicamente en '.$a['otro'].' y no en '.$loc.(!empty($a['inferido'])?'; la relación con esta ubicación es indicativa.':', donde estaban registradas en el sistema.');
                }
            }
            $reportSystem=(int)$r['sistema']+$offset;$reportPhysical=(int)$r['fisico_conciliado'];
            $diff=$reportPhysical-$reportSystem;$status=$diff===0?'conciliado':'revision';
            $note=implode(' ',$notes).((int)$r['sistema']===0?' En el sistema aparecen 0 piezas en esta ubicación porque aún no se ha actualizado su ubicación registrada. La cantidad de sistema mostrada es una referencia únicamente para este reporte. ':' La cantidad registrada en esta ubicación es '.number_format((int)$r['sistema']).' piezas; la referencia del reporte refleja la mercancía localizada. ').($diff===0?'Ubicación cuadrada.':'Diferencia restante: '.($diff>0?'+':'').$diff.' piezas.');
            if($missing)$note.=' Falta contar: '.implode(', ',$missing).'.';
            if($review)$note.=' Falta reverificar: '.implode(', ',array_unique($review)).'.';
            if(!$complete)$note.=' Resultado general aún pendiente.';
            if($pending)$note.=' Expediente de revisión aún abierto.';
        }
        if($status==='normal' && $diff===0 && $r['fisico']!==null && (int)$r['fisico']===0 && (int)$r['sistema']===0 && ($r['fisico_conciliado']??null)!==null && (int)$r['fisico_conciliado']===0 && empty($r['revision']) && empty($r['movimientos']) && !$pending && empty($r['encontrado_fisico'])){
            $note='No hay existencia en sistema ni en físico en esta ubicación.';
        }
        if(!empty($r['reconteo_resuelto']) && $diff===0 && !$pending && empty($r['revision'])){
            $note=(int)$r['fisico']===0?'Se realizó un reconteo. No hay existencia en sistema ni en físico en esta ubicación al momento del reconteo.':'Se realizó un reconteo físico de '.number_format((int)$r['fisico']).' piezas. La cantidad coincide con la existencia del sistema al reconteo.';
            $reportSystem=(int)$r['reconteo_resuelto']['sistema'];$reportPhysical=(int)$r['fisico'];
        }
        $out[$id]=['sistema_reporte' =>$reportSystem,'fisico_reporte'=>$reportPhysical,'diferencia'=>$diff,'sistema'=>$r['sistema'],'fisico'=>$r['fisico'],'fisico_conciliado'=>$r['fisico_conciliado']??null,'nota'=>trim($note),'movimientos'=>$r['movimientos']??[],'revision'=>$r['revision']??'','estado'=>$status,'completo'=>$complete,'ubicaciones_pendientes'=>array_values(array_unique(array_merge($missing,$review))),'otras_ubicaciones'=>array_values(array_filter(array_keys($locations),fn($x)=>$x!==$loc))];
    }
    return $out;
}
// Compatibilidad con reportes de distribución existentes.
function inventariosDiferenciasReporte(array $p): array {
    return array_filter(inventariosReporteObservaciones($p),fn($r)=>$r['estado']==='conciliado');
}
