<?php
/* Formulario de contacto del sitio: envía el mensaje por correo al centro (responder = a la persona). */
require dirname(__DIR__) . '/agendar/api/_comun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(['ok' => false, 'error' => 'Método no permitido'], 405);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($in)) responder(['ok' => false, 'error' => 'Solicitud inválida'], 400);
if (!empty($in['sitio_web'])) responder(['ok' => true]);

$nombre = limpiar((string)($in['nombre'] ?? ''), 120);
$email = limpiar((string)($in['email'] ?? ''), 160);
$motivo = limpiar((string)($in['motivo'] ?? 'Consulta general'), 60);
$msg = limpiar((string)($in['mensaje'] ?? ''), 5000);
if (mb_strlen($nombre) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($msg) < 5) {
    responder(['ok' => false, 'error' => 'Completa nombre, un correo válido y tu mensaje.'], 422);
}
if (limite_superado('contacto', 5, 60)) responder(['ok' => false, 'error' => 'Recibimos varios mensajes desde tu conexión. Intenta más tarde.'], 429);

$ok = enviar_correo(AVISO_EMAIL, "Contacto web: {$motivo} · {$nombre}",
    "Mensaje desde el formulario de contacto de " . url_base() . "\n\nNombre: {$nombre}\nCorreo: {$email}\nMotivo: {$motivo}\n\n{$msg}\n\n(Responde este correo para escribirle directamente.)\n", $email);
// Acuse de recibo genérico (no repite el mensaje: así el formulario no sirve para enviar textos a terceros).
if ($ok) {
    enviar_correo($email, 'Recibimos tu mensaje · Centro Cultural Primero de Mayo',
        saludo_seguro($nombre) . "

Gracias por escribirnos. Recibimos tu mensaje y te responderemos a este correo a la brevedad.

"
        . "Mientras tanto, revisa la agenda del centro:
" . url_base() . "/#/actividades
", AVISO_EMAIL);
}
responder($ok ? ['ok' => true] : ['ok' => false, 'error' => 'No pudimos enviar tu mensaje. Escríbenos a ' . REMITENTE], $ok ? 200 : 500);
