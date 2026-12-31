<?php
declare(strict_types=1);
require_once __DIR__.'/inventarios_efectividad_v1619.php';
// Generador PDF autónomo: no depende de Composer ni modifica la BD.
final class GydInventarioPdf {
    private array $pages=[]; private string $scope; private bool $sim; private string $meta; private string $section=""; private string $stream=''; private float $y=0; private ?string $logo=null; private int $logoW=0; private int $logoH=0;
    private const W=595.28; private const H=841.89; private const M=20; private const RIGHT=575.28; private const TABLE_W=555.28; private const BODY_END=807; private const SIGNATURE_SPACE=64; private const FINAL_END=self::BODY_END-self::SIGNATURE_SPACE-2;
    private function enc(string $s):string { $s=preg_replace('/[\x00-\x1F\x7F]/u',' ', $s)??''; $encoded=iconv('UTF-8','Windows-1252//TRANSLIT',$s);return $encoded===false?'?':$encoded; }
    private function text(float $x,float $y,string $s,float $size=9,bool $bold=false,string $color='0.12 0.15 0.19'):void { $v=str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$this->enc($s)); $this->stream.=sprintf("BT %s rg /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",$color,$bold?'F2':'F1',$size,$x,self::H-$y,$v); }
    private function rect(float $x,float $y,float $w,float $h,string $fill):void { $this->stream.=sprintf("%s rg %.2F %.2F %.2F %.2F re f\n",$fill,$x,self::H-$y-$h,$w,$h); }
    private function line(float $x,float $y,float $x2,float $y2):void { $this->stream.=sprintf("0.18 0.18 0.18 RG 0.4 w %.2F %.2F m %.2F %.2F l S\n",$x,self::H-$y,$x2,self::H-$y2); }
    private function measure(string $s,float $size):float {static $widths=[761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,556,222,556,333,1000,556,556,333,1000,667,333,1000,556,611,556,556,222,222,333,333,350,556,1000,333,1000,500,333,944,556,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500];$sum=0;foreach(str_split($this->enc($s)) as $c)$sum+=$widths[ord($c)];return $sum*$size/1000;}
    private function wrap(string $s,float $w,float $size=9):array {
        $out=[];foreach(preg_split('/\R/u',$s)?:[''] as $part){$line='';foreach(preg_split('/\s+/u',trim($part))?:[] as $word){
            if($line!==''&&$this->measure($line.' '.$word,$size)>$w){$out[]=$line;$line='';}
            while($this->measure($word,$size)>$w){$chunk='';foreach(preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY)?:[] as $char){if($chunk!==''&&$this->measure($chunk.$char,$size)>$w)break;$chunk.=$char;}if($chunk==='')break;$out[]=$chunk;$word=iconv_substr($word,iconv_strlen($chunk,'UTF-8'),iconv_strlen($word,'UTF-8'),'UTF-8');}
            $line.=($line===''?'':' ').$word;
        }$out[]=$line;}return $out;
    }
    private function centered(float $y,string $s,float $size=10,bool $bold=false):void { $w=$this->measure($s,$size); $this->text(max(20,(self::W-$w)/2),$y,$s,$size,$bold,'0 0 0'); }
    private function newPage():void {
        if($this->stream!=='')$this->pages[]=gzcompress($this->stream,6);$this->stream='';
        if($this->logo!==null){$w=60;$h=min(59,$w*$this->logoH/$this->logoW);$w=$h*$this->logoW/$this->logoH;$this->stream.=sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Logo Do Q\n",$w,$h,20,self::H-12-$h);}
        $this->centered(27,'DISTRIBUCIÓN G&D S.A. DE C.V.',13,true);$this->centered(41,$this->scope,10,true);$this->centered(53,'ÁREA: INVENTARIOS | VERIFICACIÓN: CONCENTRADO DE CONTEOS',8);$this->centered(64,$this->sim?'SIMULACIÓN - SIN VALIDEZ OPERATIVA':'INVENTARIO REAL',8,true);
        $this->y=70;foreach($this->wrap($this->meta.' | FECHA: '.(new DateTimeImmutable('now',new DateTimeZone('America/Mexico_City')))->format('d/m/Y'),self::TABLE_W-10,7.5) as $l){$this->centered($this->y+8,$l,7.5);$this->y+=9;} $this->y+=4;
        if($this->section!==''){$this->text(20,$this->y+8,$this->section,7.5,true,'0 0 0');$this->y+=12;}
    }
    private function ensure(float $h):void {if($this->y+$h>self::BODY_END)$this->newPage();}
    public function section(string $s):void {$this->section=$s;} public function nextSection(string $s):void {$this->section=$s;$this->newPage();}
    public function paragraph(string $s,bool $bold=false):void {foreach($this->wrap($s,self::TABLE_W-4,8) as $l){$this->ensure(12);$this->text(22,$this->y+8,$l,8,$bold);$this->y+=10;}$this->y+=3;}
    // One line per cell, fixed row height; preserve all digits and text.
    private function fittedText(float $x,float $top,float $w,float $baseline,string $s,float $size,bool $bold,bool $center,string $color):void {
        $s=trim(preg_replace('/\s+/u',' ',$s)??'');
        $natural=$this->measure($s,$size)*($bold?1.12:1.02);
        $available=max(1,$w-4);
        $scale=$natural>0?min(100,100*$available/$natural):100;
        $actual=$this->measure($s,$size)*$scale/100;
        $left=$center?max($x+2,$x+($w-$actual)/2):$x+2;
        $v=str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$this->enc($s));
        $this->stream.=sprintf("BT %s rg /%s %.2F Tf %.3F Tz 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",$color,$bold?'F2':'F1',$size,$scale,$left,self::H-$top-$baseline,$v);
    }
    public function table(array $heads,array $widths,array $rows,array $redCols=[],array $blueCols=[],bool $final=true):void {
        $font=7.2;$headerFont=7.0;$rowH=11.4;$headerH=11.6;$obs=count($heads)-1;$obsFont=6.8;$leading=8.2;
        // Preserve ordinary compact rows; wrap observations rather than compressing them unreadably.
        $prepared=[];
        foreach($rows as $cells){
            $lines=$this->wrap((string)$cells[$obs],$widths[$obs]-5,$obsFont);
            // Very long explanations remain in the table, with repeated product identification.
            foreach(array_chunk($lines,60) as $part=>$chunk){
                $copy=$cells;if($part>0){$copy[0]=(string)$cells[0].'*';for($k=3;$k<$obs;$k++)$copy[$k]='';}
                $prepared[]=['cells'=>$copy,'lines'=>$chunk,'h'=>max($rowH,count($chunk)*$leading+3.2)];
            }
        }
        $draw=function(array $cells,float $h,bool $header=false,array $lines=[])use($widths,$redCols,$blueCols,$font,$headerFont,$obs,$obsFont,$leading){
            $top=$this->y;$x=self::M;
            if($header)$this->rect($x,$top,self::TABLE_W,$h,'0.24 0.40 0.94');
            foreach($cells as $i=>$value){
                $txt=(string)$value;
                if(!$header&&in_array($i,[6,7,10],true)&&!in_array($i,$redCols,true)&&$i!==$obs)$this->rect($x,$top,$widths[$i],$h,$i===6?'0.85 0.85 0.85':'0.68 0.68 0.68');
                $this->line($x,$top,$x,$top+$h);
                $color=!$header&&in_array($i,$redCols,true)&&str_starts_with($txt,'-')?'0.65 0.10 0.12':(!$header&&in_array($i,$blueCols,true)&&str_starts_with($txt,'+')?'0.10 0.28 0.65':'0 0 0');
                if(!$header&&$i===$obs){foreach($lines as $k=>$line)$this->fittedText($x,$top,$widths[$i],7.9+$k*$leading,$line,$obsFont,false,false,$color);}
                else $this->fittedText($x,$top,$widths[$i],7.9,$txt,$header?$headerFont:$font,$header,$header||$i!==2,$color);
                $x+=$widths[$i];
            }
            $this->line(self::M,$top,self::RIGHT,$top);$this->line(self::RIGHT,$top,self::RIGHT,$top+$h);$this->line(self::M,$top+$h,self::RIGHT,$top+$h);$this->y+=$h;
        };
        $n=count($prepared);$i=0;
        while($i<$n){
            if($this->y+$headerH+$prepared[$i]['h']>self::BODY_END)$this->newPage();
            $draw($heads,$headerH,true);
            $regular=0;$last=0;$sum=0;
            for($k=$i;$k<$n;$k++){$sum+=$prepared[$k]['h'];if($this->y+$sum>self::BODY_END)break;$regular++;if($this->y+$sum<=self::FINAL_END)$last++;}
            $remaining=$n-$i;
            if($final&&$remaining<=$last){
                $take=$remaining;
            }elseif($final&&$remaining<=$regular){
                $take=max(1,$remaining-3);
            }else{
                $take=$regular;
                if($final&&$remaining-$take===1&&$take>3){
                    $take-=2;
                }
            }
            if($take<=0)throw new RuntimeException('Observación excede el espacio disponible.');
            $end=$i+$take;
            while($i<$end){$r=$prepared[$i++];$draw($r['cells'],$r['h'],false,$r['lines']);}
            if($i<$n)$this->newPage();
        }
        $this->y+=2;
    }
    public function signatures():void {if($this->y+64>self::BODY_END)$this->newPage();foreach(['GERENTE DE SUCURSAL','GERENCIA ADMINISTRATIVA','ADMINISTRATIVO','ADMINISTRATIVO'] as $i=>$role){$x=($i%2)*277.5+35;$y=$this->y+16+intdiv($i,2)*30;$this->line($x,$y,$x+247,$y);$this->text($x+123.5-strlen($this->enc($role))*7.5*.26,$y+12,$role,7.5,true,'0 0 0');}}
    public function __construct(string $scope,bool $sim,string $meta){$this->scope=$scope;$this->sim=$sim;$this->meta=$meta; $file=dirname(__DIR__,2).'/public/assets/img/principal2.png';if(is_file($file)&&function_exists('imagecreatefrompng')){try{$src=@imagecreatefrompng($file);if($src){$this->logoW=imagesx($src);$this->logoH=imagesy($src);$im=imagecreatetruecolor($this->logoW,$this->logoH);imagefill($im,0,0,imagecolorallocate($im,255,255,255));imagealphablending($im,true);imagecopy($im,$src,0,0,0,0,$this->logoW,$this->logoH);ob_start();imagejpeg($im,null,88);$this->logo=ob_get_clean()?:null;imagedestroy($im);imagedestroy($src);}}catch(Throwable $e){$this->logo=null;}}if($this->logo===null&&is_file(__DIR__.'/inventarios_suc_logo.jpg')){$fallback=__DIR__.'/inventarios_suc_logo.jpg';$size=getimagesize($fallback);if($size&&$size[2]===IMAGETYPE_JPEG){$this->logoW=$size[0];$this->logoH=$size[1];$this->logo=file_get_contents($fallback)?:null;}}$this->newPage(); }
    public function bytes():string {if($this->stream!==''){$this->signatures();$this->pages[]=gzcompress($this->stream,6);$this->stream='';}$n=count($this->pages);$objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];$logoId=5+$n*2;if($this->logo!==null)$objects[$logoId]='<< /Type /XObject /Subtype /Image /Width '.$this->logoW.' /Height '.$this->logoH.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($this->logo)." >>\nstream\n".$this->logo."\nendstream";$kids=[];foreach($this->pages as $i=>$page){$this->stream=gzuncompress($page);$this->line(20,818,575.28,818);$this->text(20,831,$this->sim?'G&D | SIMULACIÓN - SIN VALIDEZ OPERATIVA':'G&D | CONTROL DE INVENTARIOS',7.5);$this->text(510,831,'Hoja '.($i+1).' de '.$n,8);$p=5+$i*2;$c=$p+1;$kids[]="$p 0 R";$objects[$p]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> '.($this->logo!==null?'/XObject << /Logo '.$logoId.' 0 R >>':'').' >> /Contents '.$c.' 0 R >>';$compressed=gzcompress($this->stream,6);$objects[$c]='<< /Filter /FlateDecode /Length '.strlen($compressed)." >>\nstream\n".$compressed."\nendstream";}$objects[2]='<< /Type /Pages /Count '.$n.' /Kids ['.implode(' ',$kids).'] >>';ksort($objects);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offset=[0];foreach($objects as $i=>$o){$offset[$i]=strlen($pdf);$pdf.="$i 0 obj\n$o\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 ".count($offset)."\n0000000000 65535 f \n";for($i=1;$i<count($offset);$i++)$pdf.=sprintf('%010d 00000 n ', $offset[$i])."\n";return $pdf.'trailer << /Size '.count($offset)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n"; }
}

function gydInvNum($v):string{return $v===null?'—':number_format((int)$v);}
function gydInvDiff($v):string{return $v===null?'—':((int)$v>0?'+':'').gydInvNum($v);}
function gydInvSections($ctl,array $ids,?string $only=null):iterable{
 foreach(array_unique(array_map('intval',$ids)) as $id){
  $j=$ctl->jornada($id);$areas=$ctl->areas($id);$has=in_array('BODEGA',array_column($areas,'area'),true);
  if($only==='BODEGA'){yield ['j'=>$j,'areas'=>$areas,'has_bodega'=>$has,'precarga_hidalgo'=>false,'tuxtla_fisico_general'=>false,'farmacia'=>[],'bodega'=>$has?$ctl->concentrado($id,'BODEGA'):[]];continue;}
  $farm=$ctl->concentrado($id,'FARMACIA');$first=$farm?reset($farm):[];$precarga=!empty($first['precarga_hidalgo']);$tuxtla=!empty($first['tuxtla_fisico_general']);
  yield ['j'=>$j,'areas'=>$areas,'has_bodega'=>$has,'precarga_hidalgo'=>$precarga,'tuxtla_fisico_general'=>$tuxtla,'farmacia'=>($only==='BODEGA'&&!$precarga&&!$tuxtla)?[]:$farm,'bodega'=>$has&&!$precarga&&!$tuxtla?$ctl->concentrado($id,'BODEGA'):[]];
 }
}
function gydInvClosed($ctl,array $ids):bool{if(!$ids)return false;foreach($ids as $id)if(empty($ctl->jornada((int)$id)['cerrado_en']))return false;return true;}
function gydInvNotes(array $r,string $prefix=''):array{
 $n=[];$state=(string)($r['estado']??'');$mot=trim((string)($r['motivo']??''));$dif=$r['dif']??null;$pre=$r['dif_preliminar']??null;$stage=(int)($r['conteo_etapa']??1);$d=$dif??$pre;$isBodega=str_starts_with($prefix,'Bodega');
 if($state==='CERO SIN HALLAZGO'||$state==='CERO NO OBLIGATORIO'||($state==='CUADRADO'&&(int)($r['referencia']??-1)===0&&(int)($r['fisico']??-1)===0&&empty($r['neto'])))$label='SIN EXISTENCIA / SIN HALLAZGO';
 elseif($state==='CUADRADO')$label=str_starts_with($mot,'CUADRADO EN CONTEO ')?$mot:(!empty($r['neto'])?'CUADRADO TRAS MOVIMIENTOS':(($isBodega||$stage>1)?'CUADRADO':'CUADRADO EN CONTEO 1'));
 elseif($d!==null&&$d<0&&in_array($state,['PENDIENTE','POR VERIFICAR'],true))$label='FALTANTE PROVISIONAL: '.gydInvNum(abs((int)$d)).' PZAS. | '.($isBodega?'PENDIENTE DE VERIFICAR':($stage<3?'PENDIENTE DE CONTEO '.($stage+1):'PENDIENTE DE CONFIRMAR'));
 elseif($state==='FALTANTE ACLARADO'&&str_starts_with($mot,'FALTANTE DEFINITIVO'))$label=$mot.' | FALTAN '.gydInvNum(abs((int)$d)).' PZAS.';
 elseif($d!==null&&$d>0&&in_array($state,['PENDIENTE','POR VERIFICAR'],true))$label='SOBRANTE PROVISIONAL: '.gydInvNum($d).' PZAS.';
 elseif($state==='PENDIENTE')$label='PENDIENTE DE CONTEO / CIERRE';
 else $label=$state;
 $autoFinal=false;

 if($dif!==null&&$mot!==''){
  $autoFinal=(bool)preg_match(
   '/^(?:(?:FALTANTE|SOBRANTE) DEFINITIVO EN CONTEO [1234]\s*·\s*)?(?:FALTANTE DEFINITIVO|SOBRANTE DEFINITIVO|CUADRADO CONFIRMADO)\s*-\s*CONFIRMADO EN CONTEO ([1234])$/u',
   $mot,$m
  );
 }

 if($autoFinal){
  $stage=(int)$m[1];
  if((int)$dif<0){
   $label='FALTANTE DEFINITIVO C'.$stage.': '.gydInvNum(abs((int)$dif)).' PZAS.';
  }elseif((int)$dif>0){
   $label='SOBRANTE DEFINITIVO C'.$stage.': '.gydInvNum((int)$dif).' PZAS.';
  }else{
   $label='CUADRADO EN C'.$stage;
  }
 }

 if(!empty($r['correccion_admin1621'])){$label=$mot;$c1621=$r['correccion_admin1621'];$n[]=$prefix.'Áreas corregidas: '.implode(', ',array_keys($c1621['cambios']??[]));}
 if($label!=='')$n[]=$prefix.$label;
 if(($r['referencia']??null)===null)$n[]=$prefix.'Referencia pendiente de identificar';
 if($dif===null&&$pre!==null&&$state!=='CERO SIN HALLAZGO'&&$state!=='CERO NO OBLIGATORIO')$n[]=$prefix.'Dif. preliminar: '.gydInvDiff($pre);
 if(!empty($r['neto']))$n[]=$prefix.'Mov. neto: '.gydInvDiff($r['neto']);
 if(!$autoFinal&&$mot!==''&&$mot!==$label&&!str_starts_with($label,$mot.' | ')&&!str_starts_with($mot,'FALTANTE PROVISIONAL'))$n[]=$prefix.$mot;
 if(!empty($r['hallazgo_motivo']))$n[]=$prefix.$r['hallazgo_motivo'];
 foreach($r['capturas']??[] as $a=>$c){
  if(empty($c['nota']))continue;
  $nota=trim((string)$c['nota']);
  $nota=preg_replace('/^CONSOLIDADO POR EQUIPOS\s*·\s*CONTEO [1234](?:\s*·\s*)?/u','',$nota);
  if($nota!=='')$n[]=$prefix.$a.': '.$nota;
 }
 return array_values(array_unique($n));
}
function gydInvAreaCount(?array $r,string $area,array $closed){if($r===null)return null;return $r['capturas'][$area]['fisico']??(!empty($closed[$area])?0:null);}
/** Only verified shared product IDs are joined. Bodega locations remain independently reconciled. */
function gyd164bReportRows(array $s,bool|string $onlyDiff=false):array{
 $closed=array_column($s['areas'],'cerrado_en','area');$out=[];
 foreach($s['farmacia'] as $f){$g=$f['referencia_general']??null;$b=(int)($f['bodega_vigente169']??$f['bodega_precargada']??0);$p=$f['fisico']??null;$d=$f['dif']??null;$pre=$f['dif_preliminar']??null;
  if($d===null&&!($f['capturas']??[]))$p=null;
  if($onlyDiff==='diferencias'){if(($d??$pre)===null||(int)($d??$pre)===0)continue;$d=$d??$pre;}
  if($onlyDiff===true&&$d!==null&&(int)$d===0)continue;
  if($onlyDiff==='sin_ceros'&&$g!==null&&(int)$g===0&&$b===0&&$p!==null&&(int)$p===0&&($d===null||(int)$d===0)&&empty($f['neto']))continue;
  $notes=gydInvNotes($f,'Farmacia: ');$notes[]=!empty($f['bodega_corregida1621'])?'Bodega corregida por ADMIN; precarga original conservada.':(($f['bodega_etapa169']??1)>1?'Bodega física C'.$f['bodega_etapa169'].' por CDH09; precarga original: '.($f['bodega_precargada']??0).' piezas.':'Bodega precargada desde sistema; NO verificada físicamente. Corte: '.($f['corte_bodega']??'—'));if(!empty($f['bodega_motivo169']))$notes[]='Bodega: neto '.$f['bodega_neto169'].' · '.$f['bodega_motivo169'];if(($f['referencia']??0)<0)$notes[]='Bodega supera WinCaja; revisar.';
  $out[]=[(string)(($f['barras']??'')?:($f['articulo']??'')),$f['descripcion']??'',gydInvNum($g),gydInvNum(gydInvAreaCount($f,'MOSTRADOR',$closed)),gydInvNum(gydInvAreaCount($f,'PIQUEO',$closed)),gydInvNum(gydInvAreaCount($f,'ALMACEN',$closed)),gydInvNum($p===null?null:$b+(int)$p),gydInvDiff($d),gydInvNum($b),gydInvNum($p),gydInvNum($f['referencia']??null),implode(' | ',array_filter($notes))];
 }
 if($onlyDiff==='diferencias')return gyd1619Sort($out,$s);usort($out,fn($a,$b)=>strcasecmp($a[1],$b[1])?:strcmp($a[0],$b[0]));return $out;
}
function gyd164bTuxtlaReportRows(array $s,bool|string $onlyDiff=false):array{
 $closed=array_column($s['areas'],'cerrado_en','area');$out=[];
 foreach($s['farmacia'] as $r){$ref=$r['referencia']??null;$p=$r['fisico']??null;$d=$r['dif']??null;$pre=$r['dif_preliminar']??null;
  if($d===null&&!($r['capturas']??[]))$p=null;
  if($onlyDiff==='diferencias'){if(($d??$pre)===null||(int)($d??$pre)===0)continue;$d=$d??$pre;}
  if($onlyDiff===true&&$d!==null&&(int)$d===0)continue;
  if($onlyDiff==='sin_ceros'&&$ref!==null&&(int)$ref===0&&$p!==null&&(int)$p===0&&($d===null||(int)$d===0)&&empty($r['neto']))continue;
  $b=gydInvAreaCount($r,'BODEGA',$closed);$m=gydInvAreaCount($r,'MOSTRADOR',$closed);$pi=gydInvAreaCount($r,'PIQUEO',$closed);$a=gydInvAreaCount($r,'ALMACEN',$closed);$farm=($m===null&&$pi===null&&$a===null)?null:(int)$m+(int)$pi+(int)$a;
  $notes=gydInvNotes($r);$notes[]='Bodega contada físicamente; referencia general WinCaja, sin precarga.';
  $out[]=[(string)(($r['barras']??'')?:($r['articulo']??'')),$r['descripcion']??'',gydInvNum($ref),gydInvNum($m),gydInvNum($pi),gydInvNum($a),gydInvNum($p),gydInvDiff($d),gydInvNum($farm),gydInvNum($b),gydInvNum($r['neto']??null),implode(' | ',array_filter($notes))];
 }
 if($onlyDiff==='diferencias')return gyd1619Sort($out,$s);usort($out,fn($a,$b)=>strcasecmp($a[1],$b[1])?:strcmp($a[0],$b[0]));return $out;
}
function gydInvReportRows(array $s,bool|string $onlyDiff=false):array{
 if(!empty($s['tuxtla_fisico_general']))return gyd164bTuxtlaReportRows($s,$onlyDiff);
 if(!empty($s['precarga_hidalgo']))return gyd164bReportRows($s,$onlyDiff);
 $closed=array_column($s['areas'],'cerrado_en','area');$groups=[];$farmIds=[];$bodegaIds=[];
 foreach($s['farmacia'] as $r){$id=(int)($r['producto_id']??0);if($id>0)$farmIds[$id]=($farmIds[$id]??0)+1;}
 foreach($s['farmacia'] as $i=>$r){$id=(int)($r['producto_id']??0);$key=$id>0&&$farmIds[$id]===1?'p'.$id:'f'.$i;$groups[$key]=['f'=>$r,'b'=>[]];}
 foreach($s['bodega'] as $i=>$r){$id=(int)($r['producto_id']??0);$key=$id>0?'p'.$id:'b'.$i;if(!isset($groups[$key]))$groups[$key]=['f'=>null,'b'=>[]];$groups[$key]['b'][]=$r;}
 $out=[];foreach($groups as $g){$f=$g['f'];$b=$g['b'];$r=$f??$b[0];$notes=$f?gydInvNotes($f,$s['has_bodega']?'Farmacia: ':''):[];
  $fRef=$f['referencia']??null;$fDif=$f['dif']??null;$fPhysical=$f['fisico']??null;if($f&&!($f['capturas']??[])&&$fDif===null)$fPhysical=null;
  $bRef=$b?0:null;$bPhysical=$b?0:null;$bDif=$b?0:null;$bPending=false;$bUnknownRef=false;$bHasDiff=false;$bMissingCapture=false;
  foreach($b as $br){$loc=(string)($br['ubicacion']??'SIN UBICACION');if(($br['referencia']??null)===null)$bUnknownRef=true;else $bRef+=(int)$br['referencia'];$cap=$br['capturas']['BODEGA']??null;if($cap===null)$bMissingCapture=true;else $bPhysical+=(int)$cap['fisico'];$d=$br['dif']??null;if($onlyDiff==='diferencias'&&$d===null)$d=$br['dif_preliminar']??null;if($d===null)$bPending=true;else{$bDif+=(int)$d;if((int)$d!==0)$bHasDiff=true;}
   $notes[]='Bodega '.$loc.': sis. '.gydInvNum($br['referencia']??null).', fís. '.gydInvNum($cap['fisico']??null).', dif. '.gydInvDiff($d);$notes=array_merge($notes,gydInvNotes($br,'Bodega '.$loc.': '));if(!empty($cap['ubicacion'])&&$cap['ubicacion']!==$loc)$notes[]='Ubicación capturada: '.$cap['ubicacion'];
  }
  if($bUnknownRef)$bRef=null;if($bPending)$bDif=null;if($bMissingCapture){$notes[]='Bodega: conteo incompleto; subtotal capturado '.gydInvNum($bPhysical);$bPhysical=null;}
  if($bHasDiff&&$bDif===0)$notes[]='Bodega: diferencias por ubicación; saldo neto cero no implica cuadre.';
  // V11: strict differences include measured provisional discrepancies, not unknown counts.
  $actualDiff=static function(array $x):bool{$v=$x['dif']??$x['dif_preliminar']??null;return $v!==null&&(int)$v!==0;};
  $nonzero=static function(array $x):bool{foreach(['referencia','fisico','dif','dif_preliminar','neto'] as $k)if(isset($x[$k])&&(int)$x[$k]!==0)return true;foreach($x['capturas']??[] as $c)if(!empty($c['fisico']))return true;return false;};
  if($onlyDiff==='diferencias'&&!($f&&$actualDiff($f))&&!array_filter($b,$actualDiff))continue;
  if($onlyDiff==='sin_ceros'&&!($f&&($nonzero($f)||($f['referencia']??null)===null||($f['dif']??null)===null&&!in_array($f['estado']??'',['CERO SIN HALLAZGO','CERO NO OBLIGATORIO'],true)))&&!array_filter($b,fn($x)=>$nonzero($x)||($x['referencia']??null)===null||($x['dif']??null)===null))continue;
  $fIssue=$f&&(($fDif===null&&($f['estado']??'')!=='CERO SIN HALLAZGO')||($fDif!==null&&(int)$fDif!==0));if($onlyDiff===true&&!$fIssue&&!$bPending&&!$bHasDiff)continue;
  if($onlyDiff==='diferencias'&&$fDif===null&&$f)$fDif=$f['dif_preliminar']??null;
  $row=[(string)(($r['barras']??'')?:($r['articulo']??'')),$r['descripcion']??'',gydInvNum($fRef),gydInvNum(gydInvAreaCount($f,'MOSTRADOR',$closed)),gydInvNum(gydInvAreaCount($f,'PIQUEO',$closed)),gydInvNum(gydInvAreaCount($f,'ALMACEN',$closed)),gydInvNum($fPhysical),gydInvDiff($fDif)];
  if($s['has_bodega'])array_push($row,gydInvNum($bRef),gydInvNum($bPhysical),gydInvDiff($bDif));
  $row[]=implode(' | ',array_filter($notes));$out[]=$row;
 }
 if($onlyDiff==='diferencias')return gyd1619Sort($out,$s);usort($out,fn($a,$b)=>strcasecmp($a[1],$b[1])?:strcmp($a[0],$b[0]));return $out;
}
function gydInvBuild(iterable $sections,bool $sim,string $scope='INVENTARIO GENERAL DE SUCURSALES',string $folio='',bool $allClosed=false,bool|string $onlyDiff=false):string{
 $p=new GydInventarioPdf($scope,$sim,($folio?$folio.' | ':'').($allClosed?'FINALIZADO':'PROVISIONAL / PENDIENTE DE CIERRE').($onlyDiff==='diferencias'?' | SOLO DIFERENCIAS':($onlyDiff==='sin_ceros'?' | SIN PRODUCTOS EN CERO':($onlyDiff===true?' | DIFERENCIAS Y PENDIENTES':''))));


 $sections=is_array($sections)?array_values($sections):iterator_to_array($sections,false);foreach($sections as $sectionIndex=>$s){$j=$s['j'];$label=strtoupper($j['sucursal']).' | JORNADA #'.$j['id'];if($sectionIndex===0)$p->section($label);else $p->nextSection($label);$p->paragraph('FORMATO: '.($j['nombre']??'PRODUCTOS GENERALES').' | FECHA DE CORTE: '.($j['corte']??'—'));
 $heads=['#','CÓDIGO','DESCRIPCIÓN','ALM.','PIQ.','MOST.','TOTAL','SIST.','DIF.'];$widths=[20,65,145,27,27,27,30,30,29];$diff=[8];
 if($s['has_bodega']){$widths=[18,61,112,23,23,25,26,26,26];if(!empty($s['precarga_hidalgo'])){$heads[6]='TOT. GEN.';$heads[7]='WINCAJA';$heads[8]='DIF. GEN.';array_push($heads,'FIS. FARM.','BOD. VIG.','REF. FARM.');$p->paragraph('BODEGA VIGENTE: PRECARGA C1 O ÚLTIMA VERIFICACIÓN FÍSICA. TOTAL GENERAL = FARMACIA FÍSICA + BODEGA.');}elseif(!empty($s['tuxtla_fisico_general'])){$heads[6]='TOT. GEN.';$heads[7]='WINCAJA';$heads[8]='DIF. GEN.';array_push($heads,'BOD. FÍS.','FIS. FARM.','NETO GEN.');$p->paragraph('TUXTLA: CUATRO ÁREAS CONTADAS FÍSICAMENTE. NO EXISTE PRECARGA DE BODEGA.');}else{array_push($heads,'BODEGA','SIST. BOD.','DIF. BOD.');$diff[]=11;}array_push($widths,29,31,31);}
 $heads[]='OBSERVACIONES';$widths[]=555.28-array_sum($widths);$out=[];foreach(gydInvReportRows($s,$onlyDiff) as $i=>$r){$line=[$i+1,$r[0],$r[1],$r[5],$r[4],$r[3],$r[6],$r[2],$r[7]];if($s['has_bodega'])array_push($line,$r[9],$r[8],$r[10]);$line[]=gyd1619CleanNotes($r[count($r)-1]);$out[]=$line;}
 [$heads,$out,$order]=gyd1619Grid($heads,$out,$s);
$widths=array_map(static fn($i)=>$widths[$i],$order);
$diff=array_values(array_keys(array_filter($heads,static fn($h)=>str_starts_with($h,'DIF.'))));
if($out)$p->table($heads,$widths,$out,$diff,$diff,$sectionIndex===count($sections)-1);else $p->paragraph('SIN REGISTROS EN EL FILTRO O SIN REFERENCIA DISPONIBLE.');

 }
 return $p->bytes();
}
/** ZIP store format: no dependency on the optional PHP zip extension. */
function gydInvZip(array $files):string{
 $body='';$central='';foreach($files as $name=>$data){$offset=strlen($body);$n=strlen($name);$len=strlen($data);$crc=crc32($data);$body.=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$len,$len,$n,0).$name.$data;$central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$len,$len,$n,0,0,0,0,0,$offset).$name;}
 return $body.$central.pack('VvvvvVVv',0x06054b50,0,0,count($files),count($files),strlen($central),strlen($body),0);
}
function gydInvBranchZip($ctl,array $ids,bool $sim,string $folio='',bool $onlyDiff=false):string{
 $files=[];foreach(gydInvSections($ctl,$ids) as $s){$j=$s['j'];$name=preg_replace('/[^A-Za-z0-9_-]+/','_',iconv('UTF-8','ASCII//TRANSLIT',$j['sucursal'])?:'Sucursal');$files['Inventario_'.$name.'_J'.$j['id'].'.pdf']=gydInvBuild([$s],$sim,'SUCURSAL: '.strtoupper($j['sucursal']),$folio,!empty($j['cerrado_en']),$onlyDiff);}
 if(!$files)throw new RuntimeException('No hay jornadas para reportar.');return gydInvZip($files);
}
