<?php
/* PDF institucional autónomo: texto real y anotaciones URI, sin dependencias externas. */
declare(strict_types=1);

function material_pdf(string $texto, string $base, ?string $logoPath = null): string {
    $W=595.28; $H=841.89; $red='0.89 0 0.06'; $black='0.043 0.043 0.043'; $ink='0.10 0.10 0.10'; $muted='0.34 0.34 0.34';
    $ops=''; $links=[]; $pages=[];
    $num=static fn(float $v):string=>number_format($v,2,'.','');
    $enc=static fn(string $s):string=>iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s) ?: '';
    $rect=static function(float $x,float $top,float $w,float $h,string $color) use (&$ops,$H,$num):void {
        $ops.="$color rg ".$num($x).' '.$num($H-$top-$h).' '.$num($w).' '.$num($h)." re f\n";
    };
    $txt=static function(string $s,float $x,float $top,float $size=14,bool $bold=false,string $color='0.1 0.1 0.1') use (&$ops,$H,$num,$enc):void {
        $ops.="$color rg BT /".($bold?'F2':'F1').' '.$num($size).' Tf 1 0 0 1 '.$num($x).' '.$num($H-$top-$size).' Tm <'.bin2hex($enc($s))."> Tj ET\n";
    };
    // Standard Helvetica/Helvetica-Bold widths, in thousandths of an em.
    $regular=[278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,600,222,556,333,1000,556,556,333,1000,667,333,1000,600,611,600,600,222,222,333,333,350,556,1000,333,1000,500,333,944,600,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500]; $heavy=[278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,600,278,556,500,1000,556,556,333,1000,667,333,1000,600,611,600,600,278,278,500,500,350,556,1000,333,1000,556,333,944,600,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556];
    $width=static function(string $s,float $size,bool $bold=false) use ($enc,$regular,$heavy):float {
        $sum=0; $table=$bold?$heavy:$regular;
        foreach(unpack('C*',$enc($s)) ?: [] as $v) $sum+=$table[$v-32] ?? 600;
        return $sum*$size/1000;
    };
    $wrap=static function(string $s,float $max,float $size,bool $bold=false) use ($width):array {
        $out=[]; $line='';
        foreach(preg_split('/\s+/u',trim($s),-1,PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if($line!=='' && $width($line.' '.$word,$size,$bold)>$max) {$out[]=$line;$line='';}
            if($width($word,$size,$bold)>$max) {
                foreach(preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                    if($line!=='' && $width($line.$ch,$size,$bold)>$max) {$out[]=$line;$line='';}
                    $line.=$ch;
                }
            } else $line.=($line!==''?' ':'').$word;
        }
        if($line!=='')$out[]=$line;
        return $out;
    };
    $logo=null;
    if($logoPath && is_file($logoPath) && function_exists('imagecreatefrompng') && function_exists('imagejpeg')) {
        $src=@imagecreatefrompng($logoPath);
        if($src) {
            $im=imagecreatetruecolor(200,200); imagefill($im,0,0,imagecolorallocate($im,11,11,11));
            $k=min(200/imagesx($src),200/imagesy($src)); $w=(int)round(imagesx($src)*$k); $h=(int)round(imagesy($src)*$k);
            imagecopyresampled($im,$src,(int)((200-$w)/2),(int)((200-$h)/2),0,0,$w,$h,imagesx($src),imagesy($src));
            ob_start();imagejpeg($im,null,94);$jpg=ob_get_clean();imagedestroy($im);imagedestroy($src);
            if(is_string($jpg)&&$jpg!=='')$logo=$jpg;
        }
    }
    $left=43; $right=$W-$left; $cw=$right-$left;
    $kit=false;$data=[];$blocks=[];
    foreach(preg_split('/\R/u',trim($texto)) ?: [] as $line) {
        $line=trim($line);if($line==='')continue;
        if(preg_match('/^(Actividad|Fecha|Lugar):\s*(.*)$/u',$line,$m)){$data[$m[1]]=$m[2];continue;}
        if($line==='KIT DE DIFUSIÓN'){$kit=true;$blocks[]=['section',$line];continue;}
        if($line==='COMPARTE TU MATERIAL'){$blocks[]=['section',$line];continue;}
        if(preg_match('~^https?://[^\s]+$~i',$line)){$blocks[]=['button',$line];continue;}
        // A PDF is not an email thread; the footer supplies real contact links.
        if($line==='Saludos,' || $line==='Centro Cultural Primero de Mayo')continue;
        if(str_starts_with($line,'Si tienes alguna duda, responde este correo.')){$blocks[]=['note','Si tienes alguna duda, escríbenos al correo de contacto indicado al pie de esta página.'];continue;}
        $blocks[]=[str_starts_with($line,'Hola')?'greeting':'paragraph',$line];
    }
    // Build a single flow; place the event information before the instructions.
    $flow=[];$inserted=false;
    foreach($blocks as $block){if(!$inserted && $block[0]==='section'){$flow[]=['data',$data];$inserted=true;}$flow[]=$block;}
    if(!$inserted && $data)$flow[]=['data',$data];
    $y=0;$scale=1.0;
    $start=static function(bool $first=true) use (&$ops,&$links,&$y,$rect,$txt,$logo,$H,$num,$red,$black,$left):void {
        $ops='';$links=[];$rect(0,0,595.28,94,$black);$rect(0,94,595.28,5,$red);
        if($logo!==null)$ops.='q 64 0 0 64 '.$num($left).' '.$num($H-15-64)." cm /Logo Do Q\n";
        $x=$logo!==null?$left+79:$left;
        $txt('CENTRO CULTURAL',$x,24,18,true,'1 1 1');$txt('PRIMERO DE MAYO',$x,47,16,true,'1 0.20 0.24');
        $y=121;
        $txt('SOLICITUD DE CONTENIDOS',$left,$y,11,true,$red);$y+=22;
        $txt($first?'Comparte el material':'Comparte el material (cont.)',$left,$y,27,true,$black);$y+=32;
        if($first){$txt('de tu actividad',$left,$y,27,true,$black);$y+=42;}else $y+=10;
    };
    $finish=static function() use (&$pages,&$ops,&$links,$rect,$txt,$width,$red,$black,$base,$H,$left):void {
        $rect(0,774,595.28,67.89,$black);$rect(0,771,595.28,3,$red);
        $txt('CENTRO CULTURAL PRIMERO DE MAYO',$left,785,11,true,'1 1 1');
        $txt('1º de Mayo 147, San Bernardo',$left,801,10,false,'0.82 0.82 0.82');
        $site='culturasanbernardo.cl';$mail='contactocc1m@culturasanbernardo.cl';$x=$left;
        $txt($site,$x,817,10,false,'1 1 1');$sw=$width($site,10);
        $links[]=['rect'=>[$x,$H-830,$x+$sw,$H-815],'url'=>$base.'/'];$x+=$sw+18;
        $txt($mail,$x,817,10,false,'1 1 1');$links[]=['rect'=>[$x,$H-830,$x+$width($mail,10),$H-815],'url'=>'mailto:'.$mail];
        $pages[]=['ops'=>$ops,'links'=>$links];
    };
    // Layout uses the actual glyph widths. Fit ordinary messages on one page;
    // retain a readable continuation page for unusually long titles or messages.
    $measure=static function(array $b,float $s) use ($wrap,$cw):float {
        [$kind,$value]=$b;
        if($kind==='section')return 26*$s;
        if($kind==='button')return 56*$s;
        if($kind==='data'){
            $h=18*$s;foreach($value as $k=>$v)$h+=(count($wrap($v,$cw-116,13*$s,$k==='Actividad'))*17+9)*$s;
            return $h+15*$s;
        }
        $size=($kind==='greeting'?15:($kind==='note'?11:14))*$s;
        return count($wrap($value,$cw,$size,$kind==='greeting'))*19*$s+10*$s;
    };
    foreach(($kit?[1.0,.96,.92,.88,.84]:[1.22,1.16,1.10,1.04,1.0,.96,.92,.88,.84]) as $s){$scale=$s;$total=0;foreach($flow as $b)$total+=$measure($b,$s);if($total<=548)break;}
    $start();
    foreach($flow as $b) {
        [$kind,$value]=$b;$s=$scale;$need=$measure($b,$s);
        if($y+$need>752){$finish();$start(false);}
        if($kind==='data'){
            $h=$need-15*$s;$rect($left,$y,$cw,$h,'0.956 0.956 0.956');$rect($left,$y,4,$h,$red);$top=$y+10*$s;
            foreach($value as $k=>$v){$vlines=$wrap($v,$cw-116,13*$s,$k==='Actividad');$txt(strtoupper($k),$left+13,$top+2,10*$s,true,$muted);foreach($vlines as $i=>$vl)$txt($vl,$left+103,$top+$i*17*$s,13*$s,$k==='Actividad',$ink);$top+=(count($vlines)*17+9)*$s;}
        }elseif($kind==='section'){
            $txt($value,$left,$y+3*$s,12*$s,true,$red);
        }elseif($kind==='button'){
            $primary=str_contains($value,'/entrega/') || str_contains($value,'/m/');$label=$primary?'SUBIR MATERIAL':(str_contains($value,'/difusion/')?'VER KIT DE DIFUSIÓN':'ABRIR ENLACE');
            $bh=42*$s;$rect($left,$y,$cw,$bh,$primary?$red:$black);
            $sz=15*$s;$txt($label,$left+($cw-$width($label,$sz,true))/2,$y+($bh-$sz)/2-2,$sz,true,'1 1 1');
            $links[]=['rect'=>[$left,$H-$y-$bh,$right,$H-$y],'url'=>$value];
        }else{
            $size=($kind==='greeting'?15:($kind==='note'?11:14))*$s;$ls=$wrap($value,$cw,$size,$kind==='greeting');
            foreach($ls as $i=>$v)$txt($v,$left,$y+$i*19*$s,$size,$kind==='greeting',$kind==='note'?$muted:$ink);
        }
        $y+=$need;
    }
    $finish();
    $obj=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
    $add=static function(string $o) use (&$obj):int{$id=count($obj)+1;$obj[$id]=$o;return $id;};
    $logoId=$logo===null?null:$add('<< /Type /XObject /Subtype /Image /Width 200 /Height 200 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($logo)." >>\nstream\n".$logo."\nendstream");
    $kids=[];
    foreach($pages as $page){$stream=$page['ops'];$content=$add('<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream');$ann=[];
        foreach($page['links'] as $l){$r=implode(' ',array_map($num,$l['rect']));$ann[]=$add('<< /Type /Annot /Subtype /Link /Rect ['.$r.'] /Border [0 0 0] /A << /S /URI /URI <'.bin2hex($l['url']).'> >> >>').' 0 R';}
        $resources='<< /Font << /F1 3 0 R /F2 4 0 R >>'.($logoId?' /XObject << /Logo '.$logoId.' 0 R >>':'').' >>';
        $kids[]=$add('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources '.$resources.' /Contents '.$content.' 0 R /Annots ['.implode(' ',$ann).'] >>').' 0 R';
    }
    $obj[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';$pdf="%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";$offset=[0];
    foreach($obj as $id=>$o){$offset[$id]=strlen($pdf);$pdf.="$id 0 obj\n$o\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 ".(count($obj)+1)."\n0000000000 65535 f \n";
    for($i=1;$i<=count($obj);$i++)$pdf.=sprintf("%010d 00000 n \n",$offset[$i]);
    return $pdf."trailer\n<< /Size ".(count($obj)+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
