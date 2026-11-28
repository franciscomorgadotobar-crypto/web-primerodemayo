<?php
/* POST JSON: fecha, bloque, nombre, email, telefono, tipo, motivo, sitio_web (trampa anti-spam)
   Guarda la solicitud como «pendiente» (no bloquea) y avisa por correo al centro. */
require __DIR__ . '/_comun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(['ok' => false, 'error' => 'Método no permitido'], 405);

$in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($in)) responder(['ok' => false, 'error' => 'Solicitud inválida'], 400);

// Trampa para robots: se responde como si todo estuviera bien.
if (!empty($in['sitio_web'])) responder(['ok' => true, 'id' => 0]);

$fecha    = fecha_valida((string)($in['fecha'] ?? ''));
$bloque   = implode(',', bloques_validos($in['bloques'] ?? ($in['bloque'] ?? '')));
$nombre   = limpiar((string)($in['nombre'] ?? ''), 120);
$email    = limpiar((string)($in['email'] ?? ''), 160);
$telefono = limpiar((string)($in['telefono'] ?? ''), 40);
$tipo     = limpiar((string)($in['tipo'] ?? ''), 60);
$motivo   = limpiar((string)($in['motivo'] ?? ''), 2000);

$hoy = new DateTimeImmutable('today');
if (!$fecha || $fecha <= $hoy || $fecha > $hoy->modify('+6 months')) responder(['ok' => false, 'error' => 'Elige una fecha entre mañana y los próximos 6 meses.'], 422);
if (in_array($fecha->format('m-d'), CERRADOS, true)) responder(['ok' => false, 'error' => 'El centro está cerrado ese día.'], 422);
if ($bloque === '') responder(['ok' => false, 'error' => 'Horario inválido.'], 422);
if (mb_strlen($nombre) < 3) responder(['ok' => false, 'error' => 'Escribe tu nombre y apellido.'], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) responder(['ok' => false, 'error' => 'Escribe un correo válido.'], 422);
if (preg_match_all('/\d/', $telefono) < 8) responder(['ok' => false, 'error' => 'Escribe un teléfono válido.'], 422);
if ($tipo === '') responder(['ok' => false, 'error' => 'Selecciona el tipo de actividad.'], 422);
if (mb_strlen($motivo) < 10) responder(['ok' => false, 'error' => 'Cuéntanos el motivo de la solicitud.'], 422);

if (limite_superado('agenda-envios', 15, 10)) responder(['ok'=>false,'error'=>'Demasiados intentos. Intenta más tarde.'],429);
if (empty($in['acepto'])) responder(['ok' => false, 'error' => 'Debes aceptar el uso de tus datos.'], 422);
require_once __DIR__ . '/_verificacion.php';
if (!verificacion_validar($in)) responder(['ok' => false, 'codigo' => 'verificacion', 'error' => 'Completa nuevamente la verificación de seguridad.'], 422);

$pdo = db();
$ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . config()['db_pass']);

// Límite anti-abuso por IP.
$st = $pdo->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE ip_hash = ? AND creada > (NOW() - INTERVAL 1 HOUR)");
$st->execute([$ipHash]);
if ((int)$st->fetchColumn() >= MAX_SOLICITUDES_POR_HORA) responder(['ok' => false, 'error' => 'Recibimos varias solicitudes desde tu conexión. Intenta más tarde.'], 429);

// Límite adicional por correo y revisión de todos los bloques en el servidor.
$st = $pdo->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE email = ? AND creada > (NOW() - INTERVAL 1 HOUR)");
$st->execute([$email]);
if ((int)$st->fetchColumn() >= MAX_SOLICITUDES_POR_HORA) responder(['ok' => false, 'error' => 'Recibimos varias solicitudes para este correo. Intenta más tarde.'], 429);
if (horario_ocupado($fecha->format('Y-m-d'), $bloque)) responder(['ok' => false, 'codigo' => 'ocupado', 'error' => 'Uno de los horarios elegidos ya no está disponible.'], 409);

$token = bin2hex(random_bytes(32));
$tokenPersona = bin2hex(random_bytes(32));
$st = $pdo->prepare("INSERT INTO agenda_solicitudes (fecha, bloque, tipo, motivo, nombre, email, telefono, token, token_persona, ip_hash, creada)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
$st->execute([$fecha->format('Y-m-d'), $bloque, $tipo, $motivo, $nombre, $email, $telefono, $token, $tokenPersona, $ipHash]);
$id = (int)$pdo->lastInsertId();
historial($id, 'creada', 'Solicitud recibida desde la web.', $nombre);

// Otras solicitudes abiertas para el mismo bloque (informativo).
$st = $pdo->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE fecha = ? AND ((bloque + 0) & ?) <> 0 AND estado IN ('pendiente','info','propuesta') AND id <> ?");
$st->execute([$fecha->format('Y-m-d'), bloques_mascara($bloque), $id]);
$otras = (int)$st->fetchColumn();

$link = url_base() . "/socio/solicitud.php?id={$id}";
$cuerpo = "Nueva solicitud de agendamiento N° {$id}\n\n"
    . "Fecha:    " . fecha_txt($fecha->format('Y-m-d')) . "\n"
    . "Horario:  " . bloque_txt($bloque) . "\n"
    . "Tipo:     {$tipo}\n\n"
    . "Nombre:   {$nombre}\n"
    . "Correo:   {$email}\n"
    . "Teléfono: {$telefono}\n\n"
    . "Motivo:\n{$motivo}\n\n"
    . ($otras ? "Atención: hay {$otras} otra(s) solicitud(es) pendiente(s) para este mismo horario.\n\n" : '')
    . "Revísala en el panel «Soy socio» (aprobar, proponer otra fecha, pedir información o rechazar):\n{$link}\n\n"
    . "Mientras no la apruebes, el horario sigue disponible en la web.\n"
    . "Puedes responder este correo para escribirle directamente a la persona.\n";
enviar_correo(AVISO_EMAIL, "Solicitud de agendamiento N° {$id} · " . fecha_txt($fecha->format('Y-m-d')), $cuerpo, $email);

// Acuse de recibo para la persona (sin repetir textos libres que escribió, para que el formulario no sirva para enviar spam).
$tiposValidos = ['Reunión', 'Taller o clase', 'Ensayo', 'Evento cultural', 'Celebración', 'Otro'];
enviar_correo($email, "Recibimos tu solicitud N° {$id} · Centro Cultural Primero de Mayo",
    saludo_seguro($nombre) . "

"
    . "Recibimos tu solicitud para usar un espacio del Centro Cultural Primero de Mayo. El equipo la revisará y te responderemos por correo.

"
    . "Solicitud: N° {$id}
"
    . "Fecha: " . fecha_txt($fecha->format('Y-m-d')) . "
"
    . "Horario: " . bloque_txt($bloque) . "
"
    . (in_array($tipo, $tiposValidos, true) ? "Actividad: {$tipo}
" : '')
    . "Estado: Pendiente de revisión

"
    . "Importante: la fecha queda reservada solo cuando te confirmemos la aprobación. Puede que te propongamos otra fecha u horario, o que te pidamos más información.

"
    . "Si necesitas agregar algo, responde este correo.
", AVISO_EMAIL);

responder(['ok' => true, 'id' => $id]);
