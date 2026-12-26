<?php
/** Presentación administrativa: no cambia estados, cantidades ni permisos. */
function sucVisualResultado(array $r):array {
 $ref=$r['referencia']??null;
 $def=$r['dif']??null;
 $d=$def??($r['dif_preliminar']??null);
 $state=(string)($r['estado']??'');
 if($ref===null||$d===null||$state==='IDENTIFICAR HALLAZGO')return ['clase'=>'pendiente','cantidad'=>'—','etiqueta'=>'POR IDENTIFICAR','detalle'=>'REFERENCIA PENDIENTE'];
 $d=(int)$d;$pre=$def===null;
 $label=$d>0?'SOBRANTE':($d<0?'FALTANTE':'CUADRADO');
 $class=$d>0?'sobrante':($d<0?'faltante':'cuadrado');
 if($state==='CERO SIN HALLAZGO'){ $label='SIN EXISTENCIA';$class='cero'; }
 elseif($d===0&&$pre&&empty($r['capturas'])){$label='PENDIENTE DE CONTEO';$class='pendiente';}
 $detail=in_array($state,['SOBRANTE ACLARADO','FALTANTE ACLARADO'],true)?'ACLARADO':($pre?'PRELIMINAR':($state==='POR VERIFICAR'?'POR VERIFICAR':'DEFINITIVO'));
 if($d<0&&in_array($state,['PENDIENTE','POR VERIFICAR'],true)){$label='FALTANTE PROVISIONAL';$class='pendiente';$detail=(int)($r['conteo_etapa']??1)<3?'PENDIENTE DE CONTEO '.((int)($r['conteo_etapa']??1)+1):'PENDIENTE DE CONFIRMAR';}
 if($d<0&&$state==='FALTANTE ACLARADO'&&str_starts_with($r['motivo']??'','FALTANTE DEFINITIVO')){$label='FALTANTE DEFINITIVO';$detail='CONFIRMADO';}
 if($state==='CERO SIN HALLAZGO')$detail='SIN HALLAZGO';
 return ['clase'=>$class,'cantidad'=>($d>0?'+':'').number_format($d),'etiqueta'=>$label,'detalle'=>$detail];
}
