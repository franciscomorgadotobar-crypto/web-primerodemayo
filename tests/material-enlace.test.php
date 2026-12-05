<?php
require __DIR__.'/../agendar/api/_archivo.php';
$token=bin2hex(random_bytes(32));
$codigo=archivo_codigo_corto($token);
if(strlen($codigo)!==22 || archivo_prefijo_codigo($codigo)!==substr($token,0,32)) throw new RuntimeException('Código no reversible');
if(archivo_codigo_corto(str_repeat('0',64))!==str_repeat('A',22)) throw new RuntimeException('Código de prueba incorrecto');
foreach(['','123','AAAAAAAAAAAAAAAAAAAAAB','AAAAAAAAAAAAAAAAAAAAA/'] as $bad) if(archivo_prefijo_codigo($bad)!==null) throw new RuntimeException('Aceptó código inválido');
if(correo_texto_boton('https://culturasanbernardo.cl/m/'.$codigo)!=='Subir material') throw new RuntimeException('Etiqueta incorrecta');
echo "Enlace corto y validación verificados\n";
