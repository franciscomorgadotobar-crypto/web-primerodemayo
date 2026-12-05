<?php
require __DIR__.'/../socio/_material_pdf.php';
$base='https://culturasanbernardo.cl';$link=$base.'/entrega/?c=42&t='.str_repeat('a',64);
foreach([false,true] as $future){
    $fecha=$future?'sábado 19 de diciembre de 2026':'viernes 4 de diciembre de 2026';
    $texto="Hola Paula:\n\n".($future?'Queremos ayudarte a difundir tu actividad en el Centro Cultural Primero de Mayo.':'Gracias por realizar tu actividad en el Centro Cultural Primero de Mayo. Nos encantaría recibir el registro de este encuentro.')."\n\nActividad: Flores: cuarto aniversario junto a Los Bekas\nFecha: ".$fecha."\nLugar: Centro Cultural Primero de Mayo, 1º de Mayo 147, San Bernardo\n\nCOMPARTE TU MATERIAL\n\n".($future?'Envíanos el afiche para difundir la actividad. Después podrás utilizar el mismo enlace para compartir fotografías y videos.':'Comparte las fotografías y videos de la jornada para conservar la memoria del centro y mostrar lo que hacemos juntos.')."\n\nPuedes subir los archivos directamente a tu carpeta privada, sin iniciar sesión ni crear un Drive. No se publicarán automáticamente.\n\n".$link."\n\n".($future?"KIT DE DIFUSIÓN\n\nEncuentra nuestros logos, recursos de difusión y redes sociales en el kit. Recuerda etiquetarnos como @centroculturalprimerodemayo.\n\n".$base."/difusion/\n\n":'')."Si tienes alguna duda, responde este correo.\n\nSaludos,\nCentro Cultural Primero de Mayo";
    $pdf=material_pdf($texto,$base);
    if (!str_starts_with($pdf,'%PDF-1.4') || !str_contains($pdf,'/URI <'.bin2hex($link).'>')) throw new RuntimeException('Falta enlace real de entrega');
    if (str_contains($pdf,'/URI <'.bin2hex($base.'/difusion/').'>') !== $future) throw new RuntimeException('Kit incorrecto');
    if (substr_count($pdf,'/Subtype /Link')!==($future?4:3)) throw new RuntimeException('Anotaciones incorrectas');
    if (!str_contains($pdf,'/URI <'.bin2hex('mailto:contactocc1m@culturasanbernardo.cl').'>')) throw new RuntimeException('Falta enlace de contacto');
    if (!preg_match('/startxref\n(\d+)\n%%EOF/',$pdf,$m) || substr($pdf,(int)$m[1],4)!=='xref') throw new RuntimeException('xref inválido');
    if (!str_contains($pdf,'/Count 1')) throw new RuntimeException('Se esperaba una página');
    if(isset($argv[1]))file_put_contents($argv[1].($future?'-proxima':'-realizada').'.pdf',$pdf);
}
echo "PDF, paginación y enlaces verificados\n";
