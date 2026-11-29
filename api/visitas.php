<?php
declare(strict_types=1);
/* Receptor público de contadores. No devuelve estadísticas ni almacena IP, UA o URLs completas. */
require dirname(__DIR__) . '/agendar/api/_comun.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://culturasanbernardo.cl' || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1024) { http_response_code(403); exit; }
if (preg_match('/bot|crawler|spider|headless|preview/i', $_SERVER['HTTP_USER_AGENT'] ?? '')) { http_response_code(204); exit; }
if (($_SERVER['HTTP_SEC_GPC'] ?? '') === '1' || ($_SERVER['HTTP_DNT'] ?? '') === '1') { http_response_code(204); exit; }
$d = json_decode((string)file_get_contents('php://input', false, null, 0, 1024), true);
if (!is_array($d)) { http_response_code(400); exit; }
$ruta = $d['ruta'] ?? ''; $origen = $d['origen'] ?? ''; $evento = $d['evento'] ?? '';
if (!is_string($ruta) || !is_string($origen) || !is_string($evento) || strlen($ruta)>190 ||
    !preg_match('#^/(?:|enlaces|agendar(?:/instagram)?|actividades|exposiciones|educacion|galeria|centro|noticias|contacto|arriendo|mapa|terminos|(?:actividad|noticia|exposicion|educacion)/[a-z0-9-]{1,150})$#D', $ruta) ||
    !in_array($origen, ['Instagram','Facebook','Google','WhatsApp','Otra red','Otro sitio','Directo'], true) ||
    !in_array($evento, ['vista','solicitar','navegar','instagram','mapa','correo'], true) ||
    ($evento !== 'vista' && $ruta !== '/enlaces')) { http_response_code(400); exit; }
try {
    $st=db()->prepare("INSERT INTO web_visitas_diarias (fecha,ruta,origen,evento,cantidad) VALUES (?,?,?,?,1) ON DUPLICATE KEY UPDATE cantidad=cantidad+1");
    $st->execute([date('Y-m-d'),$ruta,$origen,$evento]);
    http_response_code(204);
} catch (Throwable $e) { error_log('web visitas: '.$e->getMessage()); http_response_code(503); }
