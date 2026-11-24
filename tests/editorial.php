<?php
declare(strict_types=1);
require dirname(__DIR__) . '/agendar/api/_comun.php';
require dirname(__DIR__) . '/socio/_contenidos.php';
function comprobar(bool $ok, string $mensaje): void {
    if (!$ok) { fwrite(STDERR, $mensaje . PHP_EOL); exit(1); }
}
$campos = ['tipo'=>'Conversatorio','cat'=>'actividades','dia'=>'2026-11-27','hora'=>'19:00','horaFin'=>'21:00','externa'=>true,'desc'=>'Memoria del barrio'];
[$datos, $errores] = validar_contenido_editorial('evento','La Maestranza que vivimos',$campos,'publicado');
comprobar(!$errores && $datos['externa'] === true, 'Evento externo válido');
$campos['horaFin'] = '18:00';
[, $errores] = validar_contenido_editorial('evento','La Maestranza que vivimos',$campos,'publicado');
comprobar(count($errores) > 0, 'Hora final inválida');
[, $errores] = validar_contenido_editorial('noticia','Noticia',[],'publicado');
comprobar(count($errores) > 0, 'Campos obligatorios');
[, $errores] = validar_contenido_editorial('noticia','Noticia',[],'borrador');
comprobar(!$errores, 'Borrador incompleto permitido');
echo "Validación editorial OK\n";
