<?php
require __DIR__.'/../socio/_material_pdf.php';
$base='https://culturasanbernardo.cl';
$link=$base.'/entrega/?c=42&t='.str_repeat('a',64);
$fixture="Hola Paula:\n\nActividad: Flores: cuarto aniversario junto a Los Bekas\nFecha: viernes 4 de diciembre de 2026\nLugar: Centro Cultural Primero de Mayo, 1º de Mayo 147, San Bernardo\n\nCOMPARTE TU MATERIAL\n\nComparte las fotografías y videos de la jornada.\n\n".$link."\n\nSaludos,\nCentro Cultural Primero de Mayo";
foreach([false,true] as $future) {
    $s=$fixture.($future?"\nKIT DE DIFUSIÓN\n".$base."/difusion/":'');
    $pdf=material_pdf($s,$base);
    if (!str_starts_with($pdf,'%PDF-1.4') || !str_contains($pdf,'/URI <'.bin2hex($link).'>')) throw new RuntimeException('Falta enlace real de entrega');
    if (str_contains($pdf,'/URI <'.bin2hex($base.'/difusion/').'>') !== $future) throw new RuntimeException('Kit incorrecto');
    if (substr_count($pdf,'/Subtype /Link')!==($future?3:2)) throw new RuntimeException('Anotaciones incorrectas');
    if (!preg_match('/startxref\n(\d+)\n%%EOF/',$pdf,$m) || substr($pdf,(int)$m[1],4)!=='xref') throw new RuntimeException('xref inválido');
    if (!str_contains($pdf,'/Count 1')) throw new RuntimeException('Se esperaba una página');
    if (isset($argv[1])) file_put_contents($argv[1].($future?'-proxima':'-realizada').'.pdf',$pdf);
}
echo "PDF y enlaces verificados\n";
