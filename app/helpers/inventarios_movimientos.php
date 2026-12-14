<?php
/** Read-only reconciliation of posted warehouse movements. Never changes warehouse stock. */
final class InventariosMovimientos {
    public static function location($value): ?string {
        if (!preg_match('/^R(\d+)N(\d+)Z(\d+)(?:\s*-\s*.+)?$/i', trim((string)$value), $m)) return null;
        return (int)$m[1].':'.(int)$m[2].':'.(int)$m[3];
    }
    public static function load(PDO $db, array $rows): array {
        $ids=[]; $start=null;
        foreach($rows as $r) if($r['fisico']!==null && !empty($r['contado_en'])) { $ids[(int)$r['producto_id']]=true; $start=$start===null?$r['contado_en']:min($start,$r['contado_en']); }
        if(!$ids)return [];
        $out=[];
        foreach(array_chunk(array_keys($ids),400) as $chunk){
            $in=implode(',',array_fill(0,count($chunk),'?'));
            $q=$db->prepare("SELECT d.id detalle_id,d.producto_id,d.ubicacion,d.cantidad,m.id movimiento_id,m.folio,m.tipo_movimiento,m.tipo_operacion,m.created_at,m.fecha_cancelacion,m.cancelado,m.usuario_id FROM movimiento_detalle d JOIN movimientos m ON m.id=d.movimiento_id WHERE m.almacen_id=1 AND d.producto_id IN ($in) AND (m.created_at>=? OR m.fecha_cancelacion>=?) ORDER BY m.created_at,m.id,d.id");
            $q->execute(array_merge($chunk,[$start,$start]));
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $m)$out[(int)$m['producto_id']][]=$m;
        }return $out;
    }
    public static function calculate(array $r,int $stock,array $moves,string $updated=''): array {
        $physical=$r['fisico']===null?null:(int)$r['fisico'];$t=$r['contado_en']??null;
        $result=['fisico_conciliado'=>$physical,'diferencia'=>$physical===null?null:$physical-$stock,'revision'=>'','movimientos'=>[],'neto'=>0];
        if($physical===null)return $result;
        if(!$t){$result['revision']='Sin hora individual de captura';$result['diferencia']=null;return $result;}
        $location=(int)$r['rack'].':'.(int)$r['nivel'].':'.(int)$r['zona'];$net=0;$uncertain=false;$last='';$seen=[];
        foreach($moves as $m){
            $when=(string)$m['created_at'];$cancel=(string)($m['fecha_cancelacion']??'');
            if(max($when,$cancel)<$t)continue;
            $loc=self::location($m['ubicacion']);if($loc!==null&&$loc!==$location)continue;
            $kind=$m['tipo_movimiento'];$qty=(int)$m['cantidad'];
            if(!empty($m['detalle_id'])){ $key=(string)$m['detalle_id']; if(isset($seen[$key])){$uncertain=true;continue;} $seen[$key]=true; }
            $valid=$loc!==null&&$when>$t&&empty($m['cancelado'])&&$cancel===''&&$qty>0&&trim((string)($m['folio']??''))!==''&&in_array($kind,['ENTRADA','SALIDA'],true)&&!in_array(strtoupper((string)($m['tipo_operacion']??'')),['AJUSTE','MERMA','DEVOLUCION'],true);
            $delta=$valid?($kind==='SALIDA'?-$qty:$qty):null;
            $result['movimientos'][]=['fecha'=>$when,'tipo'=>$kind,'cantidad'=>$qty,'folio'=>$m['folio'],'tipo_documento'=>trim((string)($m['tipo_operacion']??'')),'ubicacion'=>$m['ubicacion'],'delta'=>$delta,'cancelado'=>(int)$m['cancelado'],'fecha_cancelacion'=>$cancel,'usuario_id'=>(int)$m['usuario_id']];
            if(!$valid){$uncertain=true;continue;}$net+=$delta;$last=max($last,$when);
        }
        $result['neto']=$net;$baseline=$r['existencia_al_contar']??null;
        if($uncertain)$result['revision']='Movimiento ambiguo, simultáneo o cancelado: reverificar';
        elseif($baseline===null){
            // Legacy capture: use the saved reference only if documented movements
            // explain the exact balance, with no negative intermediate balances.
            $legacy=(int)$r['existencia'];$running=$legacy;$runningPhysical=$physical;$safe=true;
            foreach($result['movimientos'] as $move){$running+=$move['delta'];$runningPhysical+=$move['delta'];if($running<0||$runningPhysical<0)$safe=false;}
            if($result['movimientos']&&$safe&&$legacy+$net===$stock){$baseline=$legacy;$result['referencia_historica']=true;}
            elseif($result['movimientos']||!empty($r['reverificar'])||$stock!==$legacy||($updated!==''&&$updated>=$t))$result['revision']='Captura anterior sin referencia verificable: reverificar';
        }
        elseif((int)$baseline+$net!==$stock||$physical+$net<0)$result['revision']='Los movimientos no explican completamente el cambio: reverificar';
        // El timestamp de la fila puede ser posterior al documento por la escritura de existencias.
        // Con movimientos inequívocos y saldo exacto no se exige recuento solo por ese timestamp.
        elseif(!$result['movimientos']&&!empty($r['reverificar']))$result['revision']='Reverificación pendiente sin movimiento comprobado';
        elseif(!$result['movimientos']&&$updated!==''&&$updated>max($t,$last))$result['revision']='Ubicación modificada después del último movimiento: reverificar';
        if($result['revision']!==''){$result['fisico_conciliado']=null;$result['diferencia']=null;}else{$result['fisico_conciliado']=$physical+$net;$result['diferencia']=$physical+$net-$stock;}
        return $result;
    }
    /** Evidence only: no physical capture is manufactured. Require zero at journey
     * start, no relevant movement until level closure and a fully explained balance. */
    public static function entradaPosterior(array $r,int $stock,array $moves,string $inicio,string $corte,int $inicial): ?array {
        if($stock<=0||$inicial!==0||$inicio===''||$corte<$inicio||empty($r['rack'])||empty($r['nivel'])||empty($r['zona']))return null;
        $loc=(int)$r['rack'].':'.(int)$r['nivel'].':'.(int)$r['zona'];
        foreach($moves as $m){
            $ml=self::location($m['ubicacion']??null);
            if($ml!==null&&$ml!==$loc)continue;
            if($ml===null||($m['created_at']??'')<=$corte)return null;
        }
        $base=array_replace($r,['fisico'=>0,'contado_en'=>$corte,'existencia'=>0,'existencia_al_contar'=>0,'reverificar'=>0]);
        $a=self::calculate($base,$stock,$moves);
        if($a['revision']!==''||$a['diferencia']!==0||!$a['movimientos']||$a['movimientos'][0]['tipo']!=='ENTRADA')return null;
        $balance=0;foreach($a['movimientos'] as $m){if($m['delta']===null||trim((string)$m['tipo_documento'])==='')return null;$balance+=$m['delta'];if($balance<0)return null;}
        $a['entrada_posterior']=true;$a['corte_nivel']=$corte;$a['referencia_inicial']=0;
        return $a;
    }
    public static function saved(array $r): array {
        $data=json_decode((string)($r['movimientos_conciliados_json']??''),true);
        if(is_array($data)&&array_key_exists('diferencia',$data))return $data;
        $physical=$r['fisico']===null?null:(int)$r['fisico'];
        return ['fisico_conciliado'=>!empty($r['reverificar'])?null:$physical,'diferencia'=>$physical===null||!empty($r['reverificar'])?null:$physical-(int)$r['existencia'],'revision'=>!empty($r['reverificar'])?'Reverificación requerida':'','movimientos'=>[],'neto'=>0];
    }
    public static function text(array $a): string {
        $parts=[];foreach($a['movimientos']??[] as $m){
            $doc=trim((string)($m['tipo_documento']??''));
            $tipo=match($m['tipo']??''){'SALIDA'=>'Salida','ENTRADA'=>'Entrada',default=>(string)($m['tipo']??'Movimiento')};
            $parts[]=$tipo.' de '.number_format((int)$m['cantidad']).' piezas · '.($doc!==''?$doc:'Documento no identificado').' · Registro: '.$m['fecha'].' · Folio: '.$m['folio'].(!empty($m['cancelado'])?' (cancelado)':'').(($m['delta']??null)===null?' (por verificar)':'');
        }
        if(!empty($a['revision']))$parts[]=$a['revision'];elseif($parts)$parts[]='Físico conciliado: '.$a['fisico_conciliado'];return implode(' | ',$parts);
    }
}
