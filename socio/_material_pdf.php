<?php
/* PDF institucional autónomo, con enlaces URI reales y sin dependencias externas. */
declare(strict_types=1);

function material_pdf(string $texto, string $base, ?string $logoPath = null): string {
    $W = 595.28; $H = 841.89;
    $red = '0.89 0 0.06'; $black = '0.043 0.043 0.043'; $ink = '0.10 0.10 0.10';
    $ops = ''; $links = []; $pages = [];
    $num = static fn(float $v): string => number_format($v, 2, '.', '');
    $hex = static function(string $s): string {
        $b = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return '<'.bin2hex($b === false ? '' : $b).'>';
    };
    $rect = static function(float $x,float $top,float $w,float $h,string $color) use (&$ops,$H,$num): void {
        $ops .= "$color rg ".$num($x).' '.$num($H-$top-$h).' '.$num($w).' '.$num($h)." re f\n";
    };
    $txt = static function(string $s,float $x,float $top,float $size=12,bool $bold=false,string $color='0.1 0.1 0.1') use (&$ops,$H,$num,$hex): void {
        $ops .= "$color rg BT /".($bold?'F2':'F1').' '.$num($size).' Tf 1 0 0 1 '.$num($x).' '.$num($H-$top-$size).' Tm '.$hex($s)." Tj ET\n";
    };
    // Conservative glyph widths for Helvetica; split very long words too.
    $width = static function(string $s,float $size,bool $bold=false): float {
        $chars = preg_split('//u',$s,-1,PREG_SPLIT_NO_EMPTY) ?: [];
        $sum = 0;
        foreach ($chars as $ch) {
            if (str_contains(' ilI.,:;!|[]()',$ch)) $sum += .34;
            elseif (str_contains('mwMW@%&',$ch)) $sum += .94;
            elseif (preg_match('/[A-ZÁÉÍÓÚÑ]/u',$ch)) $sum += .76;
            else $sum += .62;
        }
        return $sum*$size*($bold?1.05:1);
    };
    $wrap = static function(string $s,float $max,float $size,bool $bold=false) use ($width): array {
        $out=[]; $line='';
        foreach (preg_split('/\s+/u',trim($s),-1,PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if ($line !== '' && $width($line.' '.$word,$size,$bold)>$max) { $out[]=$line; $line=''; }
            if ($width($word,$size,$bold)>$max) {
                if ($line !== '') { $out[]=$line; $line=''; }
                foreach (preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
                    if ($line!=='' && $width($line.$ch,$size,$bold)>$max) { $out[]=$line; $line=''; }
                    $line.=$ch;
                }
            } else $line.=($line!==''?' ':'').$word;
        }
        if ($line!=='') $out[]=$line;
        return $out;
    };
    // Embed the same institutional logo as the email, if GD is available.
    $logo = null;
    if ($logoPath && is_file($logoPath) && function_exists('imagecreatefrompng') && function_exists('imagejpeg')) {
        $src = @imagecreatefrompng($logoPath);
        if ($src) {
            $im = imagecreatetruecolor(160,160);
            imagefill($im,0,0,imagecolorallocate($im,11,11,11));
            imagecopyresampled($im,$src,0,0,0,0,160,160,imagesx($src),imagesy($src));
            ob_start(); imagejpeg($im,null,92); $jpg=ob_get_clean();
            imagedestroy($im); imagedestroy($src);
            if (is_string($jpg) && $jpg!=='') $logo=$jpg;
        }
    }
    $y=0;
    $start = static function(bool $first=true) use (&$ops,&$links,&$y,$rect,$txt,$logo,$H,$num,$red,$black): void {
        $ops=''; $links=[];
        $rect(0,0,595.28,85,$black);
        if ($logo !== null) $ops.="q 53 0 0 53 35 ".$num($H-16-53)." cm /Logo Do Q\n";
        $x=$logo!==null?101:36;
        $txt('CENTRO CULTURAL',$x,22,17,true,'1 1 1');
        $txt('PRIMERO DE MAYO',$x,44,15,true,$red);
        $rect(0,85,595.28,5,$red);
        $y=108;
        $txt($first?'COMPARTE EL MATERIAL':'COMPARTE EL MATERIAL (CONT.)',36,$y,21,true,$black); $y+=26;
        if ($first) { $txt('DE TU ACTIVIDAD',36,$y,21,true,$black); $y+=37; }
        else $y+=12;
    };
    $finish = static function() use (&$pages,&$ops,&$links,$rect,$txt,$red,$black,$base,$H): void {
        $rect(0,770,595.28,71.89,$black);
        $txt('CENTRO CULTURAL PRIMERO DE MAYO',36,781,10,true,'1 1 1');
        $txt('1º de Mayo 147, San Bernardo',36,797,10,false,'0.78 0.78 0.78');
        $txt('culturasanbernardo.cl',36,813,10,false,'1 1 1');
        $links[]=['rect'=>[36,$H-826,160,$H-811],'url'=>$base.'/'];
        $pages[]=['ops'=>$ops,'links'=>$links];
    };
    $ensure = static function(float $h) use (&$y,$finish,$start): void { if ($y+$h>750) { $finish(); $start(false); } };
    $paragraph = static function(string $s,float $size=12,bool $bold=false,string $color='0.1 0.1 0.1') use (&$y,$wrap,$txt,$ensure): void {
        foreach ($wrap($s,523,$size,$bold) as $line) { $ensure($size+5); $txt($line,36,$y,$size,$bold,$color); $y+=$size+5; }
        $y+=7;
    };
    $start();
    $lines = preg_split('/\R/u', trim($texto)) ?: [];
    foreach ($lines as $line) {
        $line=trim($line); if ($line==='') continue;
        if (preg_match('~^https?://[^\s]+$~i',$line)) {
            // Only URLs produced by the common institutional mail text become buttons.
            $label = str_contains($line,'/entrega/')?'SUBIR MATERIAL':(str_contains($line,'/difusion/')?'VER KIT DE DIFUSIÓN':'ABRIR ENLACE');
            $ensure(43); $rect(36,$y,224,35,$red);
            $txt($label,50,$y+9,12,true,'1 1 1');
            $links[]=['rect'=>[36,$H-$y-35,260,$H-$y],'url'=>$line]; $y+=48;
        } elseif (preg_match('/^(Actividad|Fecha|Lugar):\s*(.*)$/u',$line,$m)) {
            $wrapped=$wrap($m[2],420,11.5);
            $h=max(25,count($wrapped)*15+10); $ensure($h);
            $rect(36,$y,523,$h,'0.96 0.96 0.96'); $rect(36,$y,3,$h,$red);
            $txt($m[1],46,$y+6,10,true,'0.30 0.30 0.30');
            foreach($wrapped as $i=>$v) $txt($v,126,$y+5+$i*15,11.5,false,$ink);
            $y+=$h+2;
        } elseif (in_array($line,['COMPARTE TU MATERIAL','KIT DE DIFUSIÓN'],true)) {
            $y+=5; $paragraph($line,12,true,$red);
        } else $paragraph($line,12,str_starts_with($line,'Hola'),$ink);
    }
    $finish();
    $obj=[1=>'<< /Type /Catalog /Pages 2 0 R >>',2=>'',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
    $add=static function(string $o) use (&$obj): int { $id=count($obj)+1; $obj[$id]=$o; return $id; };
    $logoId=$logo===null?null:$add("<< /Type /XObject /Subtype /Image /Width 160 /Height 160 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($logo)." >>\nstream\n".$logo."\nendstream");
    $kids=[];
    foreach($pages as $page) {
        $stream=$page['ops']; $content=$add("<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream");
        $ann=[];
        foreach($page['links'] as $l) {
            $r=implode(' ',array_map($num,$l['rect']));
            $ann[]=$add('<< /Type /Annot /Subtype /Link /Rect ['.$r.'] /Border [0 0 0] /A << /S /URI /URI <'.bin2hex($l['url']).'> >> >>').' 0 R';
        }
        $resources='<< /Font << /F1 3 0 R /F2 4 0 R >>'.($logoId?' /XObject << /Logo '.$logoId.' 0 R >>':'').' >>';
        $kids[]=$add('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources '.$resources.' /Contents '.$content.' 0 R /Annots ['.implode(' ',$ann).'] >>').' 0 R';
    }
    $obj[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
    $pdf="%PDF-1.4\n%\xe2\xe3\xcf\xd3\n"; $offset=[0];
    foreach($obj as $id=>$o) { $offset[$id]=strlen($pdf); $pdf.="$id 0 obj\n$o\nendobj\n"; }
    $xref=strlen($pdf); $pdf.="xref\n0 ".(count($obj)+1)."\n0000000000 65535 f \n";
    for($i=1;$i<=count($obj);$i++) $pdf.=sprintf("%010d 00000 n \n",$offset[$i]);
    return $pdf."trailer\n<< /Size ".(count($obj)+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}
