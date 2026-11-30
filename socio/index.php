<?php
/* Inicio de sesión del portal «Soy socio». */
require __DIR__ . '/_base.php';

if (usuario()) redirigir('solicitudes.php');

$pdo = db();
if ((int)$pdo->query("SELECT COUNT(*) FROM socio_usuarios")->fetchColumn() === 0) redirigir('instalar.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|login');
    $pdo->exec("DELETE FROM socio_intentos WHERE creada < (NOW() - INTERVAL 1 DAY)");
    $st = $pdo->prepare("SELECT COUNT(*) FROM socio_intentos WHERE ip_hash = ? AND creada > (NOW() - INTERVAL 15 MINUTE)");
    $st->execute([$ipHash]);
    if ((int)$st->fetchColumn() >= MAX_INTENTOS_LOGIN) {
        $error = 'Demasiados intentos. Espera 15 minutos e inténtalo de nuevo.';
    } else {
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $clave = (string)($_POST['clave'] ?? '');
        $st = $pdo->prepare("SELECT * FROM socio_usuarios WHERE email = ?");
        $st->execute([$email]);
        $u = $st->fetch();
        if ($u && $u['activo'] && password_verify($clave, $u['pass_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            $_SESSION['visto'] = time();
            unset($_SESSION['csrf']);
            $pdo->prepare("UPDATE socio_usuarios SET ultimo_acceso = NOW() WHERE id = ?")->execute([$u['id']]);
            if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare("UPDATE socio_usuarios SET pass_hash = ? WHERE id = ?")->execute([password_hash($clave, PASSWORD_DEFAULT), $u['id']]);
            }
            $volver = (string)($_SESSION['volver'] ?? '');
            unset($_SESSION['volver']);
            redirigir(preg_match('#^/socio/[a-z]+\.php(\?[\w=&]*)?$#', $volver) ? $volver : 'solicitudes.php');
        }
        $pdo->prepare("INSERT INTO socio_intentos (ip_hash, creada) VALUES (?, NOW())")->execute([$ipHash]);
        $error = 'Correo o contraseña incorrectos.';
    }
}
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Soy socio · Centro Cultural Primero de Mayo</title>
<link rel="icon" href="../img/logo.webp">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="socio.css"><link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
<meta name="theme-color" content="#0b0b0b">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Soy socio">
<link rel="stylesheet" href="/socio/ingreso.css?v=<?= (int)@filemtime(__DIR__ . '/ingreso.css') ?>">
<script src="/socio/ingreso.js?v=<?= (int)@filemtime(__DIR__ . '/ingreso.js') ?>"></script>
<script src="/pwa.js" defer></script>
</head><body>
<section class="login">
  <div class="loginArt"><div>
    <div class="logo">Centro Cultural<small>Primero de Mayo</small></div>
    <h1>La cultura se construye en comunidad.</h1>
    <p>Espacio privado del equipo para gestionar las solicitudes de espacios y, próximamente, todo el contenido del sitio.</p>
  </div></div>
  <div class="loginPanel">
    <img src="../img/logo.webp" alt="Logo Centro Cultural Primero de Mayo">
    <div class="eyebrow">Portal privado</div>
    <h1>Soy socio</h1>
    <p class="muted">Ingresa con tu correo y contraseña.</p>
    <?php if ($error): ?><div class="flash error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="on">
      <?= campo_csrf() ?>
      <label class="label" for="email">Correo electrónico</label>
      <input class="field" id="email" name="email" type="email" required autocomplete="username" value="<?= h($_POST['email'] ?? '') ?>">
      <label class="label" for="clave">Contraseña</label>
      <input class="field" id="clave" name="clave" type="password" required autocomplete="current-password">
      <button class="btn btnblack btnblock" type="submit">Iniciar sesión</button>
    </form>
    <p class="mini" style="margin-top:20px"><a href="recuperar.php">¿Olvidaste tu contraseña?</a></p>
    <p class="mini"><a href="../">← Volver al sitio</a></p>
  </div>
</section>
</body></html>
