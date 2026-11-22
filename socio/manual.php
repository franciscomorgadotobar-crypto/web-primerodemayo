<?php
/* Manual del panel en PDF (solo con sesión iniciada; el archivo _manual.pdf no es accesible directo). */
require __DIR__ . '/_base.php';
requiere_login();
$ruta = __DIR__ . '/_manual.pdf';
if (!is_file($ruta)) { aviso('El manual aún no está disponible.', 'error'); redirigir('solicitudes.php'); }
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="Manual-Soy-socio.pdf"');
header('Content-Length: ' . filesize($ruta));
readfile($ruta);
