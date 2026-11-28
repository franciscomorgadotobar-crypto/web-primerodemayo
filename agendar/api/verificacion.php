<?php
require __DIR__ . '/_comun.php';
require __DIR__ . '/_verificacion.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') responder(['ok'=>false],405);
if (limite_superado('agenda-verificacion', 30, 10)) responder(['ok'=>false,'error'=>'Demasiados intentos.'],429);
responder(verificacion_crear());
