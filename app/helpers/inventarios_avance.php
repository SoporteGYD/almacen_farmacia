<?php
/** Read-only progress; never synthesizes physical captures. */
function inventariosAvancePorRack(array $summary): array {
    $out=[];
    foreach($summary['productos']??[] as $p)foreach($p['filas']??[] as $r){
        $rack=(int)$r['rack'];
        if(!isset($out[$rack]))$out[$rack]=['total'=>0,'capturados'=>0,'comparables'=>0,'sin_captura'=>0,'pendientes'=>[]];
        $a=&$out[$rack];$a['total']++;
        $capturado=($r['fisico']??null)!==null;
        $a['capturados']+=(int)$capturado;$a['sin_captura']+=(int)!$capturado;
        $motivos=[];
        if(!$capturado)$motivos[]=empty($r['conteo_id'])?'Ubicación prevista o nueva sin conteo guardado':'Producto sin captura física';
        if($capturado&&empty($r['finalizado']))$motivos[]='Conteo aún no finalizado';
        if(!empty($r['revision']))$motivos[]=$r['revision'];
        if($capturado&&($r['diferencia']??null)===null&&empty($r['revision']))$motivos[]='Diferencia todavía no comparable';
        if(!empty($summary['pendientes_efectivos'][(int)($r['detalle_id']??0)])||in_array($r['pendiente_estado']??'',['PENDIENTE','RECONTEO'],true))$motivos[]='Localización o reconteo pendiente';
        if(!$motivos)$a['comparables']++;
        else $a['pendientes'][]=$r+['motivo_avance'=>implode(' · ',array_unique($motivos))];
        unset($a);
    }
    return $out;
}
