<?php
/* Enlaces antiguos de los correos: ahora las solicitudes se gestionan en el panel «Soy socio» (con inicio de sesión). */
$id = (int)($_GET['id'] ?? 0);
header('Location: ../../socio/solicitud.php' . ($id ? "?id={$id}" : ''), true, 302);
exit;
