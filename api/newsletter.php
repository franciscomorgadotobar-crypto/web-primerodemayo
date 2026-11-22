<?php
/* POST JSON {nombre, email, sitio_web}: suscribe y envía de inmediato la bienvenida con la cartelera actual. */
require __DIR__ . '/_newsletter.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(['ok' => false, 'error' => 'Método no permitido'], 405);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 5000), true);
if (!is_array($in)) responder(['ok' => false, 'error' => 'Solicitud inválida'], 400);
if (!empty($in['sitio_web'])) responder(['ok' => true]); // trampa para robots

$nombre = limpiar((string)($in['nombre'] ?? ''), 120);
$email = mb_strtolower(limpiar((string)($in['email'] ?? ''), 160));
if (mb_strlen($nombre) < 2) responder(['ok' => false, 'error' => 'Escribe tu nombre.'], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) responder(['ok' => false, 'error' => 'Escribe un correo válido.'], 422);
if (limite_superado('newsletter', 5, 60)) responder(['ok' => false, 'error' => 'Demasiados intentos. Prueba más tarde.'], 429);

$pdo = db();
$st = $pdo->prepare("SELECT * FROM newsletter WHERE email = ?");
$st->execute([$email]);
$s = $st->fetch();
if ($s && $s['estado'] === 'activo') responder(['ok' => true, 'ya' => true]);
if ($s) {
    $pdo->prepare("UPDATE newsletter SET estado = 'activo', nombre = ?, baja = NULL WHERE id = ?")->execute([$nombre, $s['id']]);
    $s['nombre'] = $nombre; $s['estado'] = 'activo';
} else {
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO newsletter (email, nombre, token, ip_hash, creado) VALUES (?, ?, ?, ?, NOW())")
        ->execute([$email, $nombre, $token, hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '')]);
    $s = ['id' => (int)$pdo->lastInsertId(), 'email' => $email, 'nombre' => $nombre, 'token' => $token, 'estado' => 'activo'];
}
news_bienvenida($s);
responder(['ok' => true]);
