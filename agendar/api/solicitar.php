<?php
/* POST JSON: fecha, bloque, nombre, email, telefono, tipo, motivo, sitio_web (trampa anti-spam)
   Guarda la solicitud como «pendiente» (no bloquea) y avisa por correo al centro. */
require __DIR__ . '/_comun.php';
require __DIR__ . '/_jornadas.php';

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
$jornadas = [];
$envio = null;
if (array_key_exists('jornadas', $in)) {
    try { $jornadas = jornadas_validar($in['jornadas'], $hoy); }
    catch (InvalidArgumentException $e) { responder(['ok' => false, 'error' => $e->getMessage()], 422); }
    $fecha = fecha_valida($jornadas[0]['fecha']);
    $bloque = $jornadas[0]['bloque'];
    if (!is_string($in['envio'] ?? null) || !preg_match('/^[a-f0-9-]{36}$/D', $in['envio'])) {
        responder(['ok' => false, 'error' => 'Recarga el formulario y vuelve a intentarlo.'], 422);
    }
    $envio = hash('sha256', serialize([$in['envio'], $jornadas, $nombre, $email, $telefono, $tipo, $motivo]));
}
if (!$fecha || $fecha <= $hoy || $fecha > $hoy->modify('+6 months')) responder(['ok' => false, 'error' => 'Elige una fecha entre mañana y los próximos 6 meses.'], 422);
if (in_array($fecha->format('m-d'), CERRADOS, true)) responder(['ok' => false, 'error' => 'El centro está cerrado ese día.'], 422);
if ($bloque === '') responder(['ok' => false, 'error' => 'Horario inválido.'], 422);
if (mb_strlen($nombre) < 3) responder(['ok' => false, 'error' => 'Escribe tu nombre y apellido.'], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) responder(['ok' => false, 'error' => 'Escribe un correo válido.'], 422);
if (preg_match_all('/\d/', $telefono) < 8) responder(['ok' => false, 'error' => 'Escribe un teléfono válido.'], 422);
if ($tipo === '') responder(['ok' => false, 'error' => 'Selecciona el tipo de actividad.'], 422);
if (mb_strlen($motivo) < 10) responder(['ok' => false, 'error' => 'Cuéntanos el motivo de la solicitud.'], 422);

$buscarEnvio = static function () use ($envio) {
    if (!$envio) return false;
    $st = db()->prepare('SELECT id FROM agenda_solicitudes WHERE envio_clave = ?');
    $st->execute([$envio]);
    return $st->fetchColumn();
};
if ($existente = $buscarEnvio()) responder(['ok' => true, 'id' => (int)$existente]);
if (limite_superado('agenda-envios', 15, 10)) responder(['ok'=>false,'error'=>'Demasiados intentos. Intenta más tarde.'],429);
if (empty($in['acepto'])) responder(['ok' => false, 'error' => 'Debes aceptar el uso de tus datos.'], 422);
require_once __DIR__ . '/_verificacion.php';
if (!verificacion_validar($in)) responder(['ok' => false, 'codigo' => 'verificacion', 'error' => 'Completa nuevamente la verificación de seguridad.'], 422);

$pdo = db();
$ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . config()['db_pass']);

// Límite anti-abuso por IP.
$st = $pdo->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE jornada_de IS NULL AND ip_hash = ? AND creada > (NOW() - INTERVAL 1 HOUR)");
$st->execute([$ipHash]);
if ((int)$st->fetchColumn() >= MAX_SOLICITUDES_POR_HORA) responder(['ok' => false, 'error' => 'Recibimos varias solicitudes desde tu conexión. Intenta más tarde.'], 429);

// Límite adicional por correo y revisión de todos los bloques en el servidor.
$st = $pdo->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE jornada_de IS NULL AND email = ? AND creada > (NOW() - INTERVAL 1 HOUR)");
$st->execute([$email]);
if ((int)$st->fetchColumn() >= MAX_SOLICITUDES_POR_HORA) responder(['ok' => false, 'error' => 'Recibimos varias solicitudes para este correo. Intenta más tarde.'], 429);
if ($jornadas && ($cruce = jornadas_cruce($jornadas))) responder(['ok' => false, 'codigo' => 'ocupado', 'error' => 'El horario del ' . fecha_txt($cruce['fecha']) . ' ya no está disponible.'], 409);
if (!$jornadas && horario_ocupado($fecha->format('Y-m-d'), $bloque)) responder(['ok' => false, 'codigo' => 'ocupado', 'error' => 'Uno de los horarios elegidos ya no está disponible.'], 409);

$token = bin2hex(random_bytes(32));
$tokenPersona = bin2hex(random_bytes(32));
$pdo->beginTransaction();
try {
    $st = $pdo->prepare("INSERT INTO agenda_solicitudes (fecha, bloque, tipo, motivo, nombre, email, telefono, token, token_persona, ip_hash, creada, jornada_de, hora_inicio, hora_fin, envio_clave)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)");
    $st->execute([$fecha->format('Y-m-d'), $bloque, $tipo, $motivo, $nombre, $email, $telefono, $token, $tokenPersona, $ipHash, null, $jornadas[0]['inicio'] ?? null, $jornadas[0]['fin'] ?? null, $envio]);
    $id = (int)$pdo->lastInsertId();
    foreach (array_slice($jornadas, 1) as $j) {
        $st->execute([$j['fecha'], $j['bloque'], $tipo, $motivo, $nombre, $email, $telefono, bin2hex(random_bytes(32)), null, $ipHash, $id, $j['inicio'], $j['fin'], null]);
    }
    historial($id, 'creada', $jornadas ? 'Solicitud de varias jornadas recibida desde la web.' : 'Solicitud recibida desde la web.', $nombre);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PDOException && (string)$e->getCode() === '23000' && ($existente = $buscarEnvio())) {
        responder(['ok' => true, 'id' => (int)$existente]);
    }
    throw $e;
}
$detalleHorario = $jornadas ? "Jornadas solicitadas:\n" . jornadas_texto($jornadas) . "\n"
    : "Fecha: " . fecha_txt($fecha->format('Y-m-d')) . "\nHorario: " . bloque_txt($bloque) . "\n";

// Otras solicitudes abiertas para el mismo bloque (informativo).
$st = $pdo->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE fecha = ? AND ((bloque + 0) & ?) <> 0 AND estado IN ('pendiente','info','propuesta') AND id <> ?");
$otras = 0;
foreach ($jornadas ?: [['fecha' => $fecha->format('Y-m-d'), 'bloque' => $bloque]] as $j) {
    $st->execute([$j['fecha'], bloques_mascara($j['bloque']), $id]);
    $otras += (int)$st->fetchColumn();
}

$link = url_base() . "/socio/solicitud.php?id={$id}";
$cuerpo = "Nueva solicitud de agendamiento N° {$id}\n\n"
    . $detalleHorario
    . "Tipo:     {$tipo}\n\n"
    . "Nombre:   {$nombre}\n"
    . "Correo:   {$email}\n"
    . "Teléfono: {$telefono}\n\n"
    . "Motivo:\n{$motivo}\n\n"
    . ($otras ? "Atención: hay {$otras} otra(s) solicitud(es) pendiente(s) en los horarios solicitados.\n\n" : '')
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
    . $detalleHorario
    . (in_array($tipo, $tiposValidos, true) ? "Actividad: {$tipo}
" : '')
    . "Estado: Pendiente de revisión

"
    . "Importante: la fecha queda reservada solo cuando te confirmemos la aprobación. Puede que te propongamos otra fecha u horario, o que te pidamos más información.

"
    . "Si necesitas agregar algo, responde este correo.
", AVISO_EMAIL);

responder(['ok' => true, 'id' => $id]);
