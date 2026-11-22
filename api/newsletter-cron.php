<?php
/* Lo llama GitHub Actions (.github/workflows/newsletter.yml) los días 1 y 15.
   Crea la cartelera del día (una sola vez) y envía una tanda. Responde cuántos quedan.
   Protegido con una clave: aquí solo está su huella SHA-256; la clave está en el secreto NEWSLETTER_CLAVE de GitHub. */
require __DIR__ . '/_newsletter.php';

const CLAVE_CRON_SHA256 = 'f8597bb64e2a13e1bb1a0463e1acd971abc7462171324ae989031c164a836424';

$clave = (string)($_SERVER['HTTP_X_CLAVE'] ?? '');
if ($clave === '' || !hash_equals(CLAVE_CRON_SHA256, hash('sha256', $clave))) responder(['ok' => false, 'error' => 'No autorizado'], 403);

$creado = null;
$dia = (int)date('j');
$forzar = ($_GET['forzar'] ?? '') === '1';
if ($forzar || (in_array($dia, [1, 15], true) && (int)date('G') >= 10)) {
    $creado = news_crear_envio('cartelera-' . date('Y-m-d'), news_asunto_cartelera(), cartelera_texto());
}
$quedan = news_procesar_cola();
responder(['ok' => true, 'envio' => $creado, 'quedan' => $quedan, 'hora' => date('Y-m-d H:i')]);
