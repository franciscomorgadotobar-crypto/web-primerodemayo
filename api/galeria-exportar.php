<?php
/* La exportación masiva es interna: usar /socio/medios.php (sesión + POST + CSRF). */
http_response_code(403);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
exit('La exportación de imágenes está disponible únicamente en Soy socio.');
