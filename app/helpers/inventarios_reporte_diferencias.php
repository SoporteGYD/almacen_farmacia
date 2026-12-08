<?php
// Solo presentación: no altera capturas, existencias ni estados de cierre.
function inventariosDiferenciasReporte(array $p): array {
    $rows=$p['filas']??[];
    if (!$rows || !empty($p['revision']) || (int)($p['capturados']??0)!==(int)($p['total']??0)) return [];
    $sum=0;$pos=false;$neg=false;$found=false;$ids=[];$locations=[];
    foreach ($rows as $r) {
        $id=(int)($r['detalle_id']??0);
        if (!$id || isset($ids[$id]) || !empty($r['revision']) || ($r['fisico']??null)===null || ($r['diferencia']??null)===null || ($r['fisico_conciliado']??null)===null || ($r['pendiente_estado']??'')==='RECONTEO') return [];
        $d=(int)$r['diferencia'];
        if ($d !== (int)$r['fisico_conciliado']-(int)$r['sistema']) return [];
        $sum+=$d;$pos=$pos||$d>0;$neg=$neg||$d<0;$found=$found||($d>0&&!empty($r['encontrado_fisico']));$ids[$id]=$r;
        if($d>0)$locations[]='R'.$r['rack'].'N'.$r['nivel'].'Z'.sprintf('%02d',$r['zona']);
    }
    if ($sum!==0 || !$pos || !$neg || !$found || (int)$p['sistema']!==(int)$p['fisico']) return [];
    $out=[];
    foreach($ids as $id=>$r) if((int)$r['diferencia']!==0){
        $d=(int)$r['diferencia'];
        $out[$id]=['diferencia'=>0,'sistema'=>$r['sistema'],'fisico'=>$r['fisico'],'fisico_conciliado'=>$r['fisico_conciliado'],'nota'=>'Cuadrado por localización'.(!empty($r['finalizado'])?'':' (conteo abierto)').'. Dif. ubicación: '.($d>0?'+':'').$d.'. Ubic. con excedente: '.implode(', ',$locations).'. Total general: 0.'.(!empty($p['pendientes_localizacion'])?' Revisión administrativa pendiente.':'')];
    }
    return $out;
}
