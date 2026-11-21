<?php
/* ¿Olvidaste tu contraseña? Envía un enlace de recuperación si el correo corresponde a una cuenta activa.
   La respuesta es siempre la misma para no revelar qué correos tienen cuenta. */
require __DIR__ . '/_base.php';
if (usuario()) redirigir('cuenta.php');
$pdo = db();

$enviado = false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|recuperar');
    $st = $pdo->prepare("SELECT COUNT(*) FROM socio_intentos WHERE ip_hash = ? AND creada > (NOW() - INTERVAL 1 HOUR)");
    $st->execute([$ipHash]);
    if ((int)$st->fetchColumn() >= 5) {
        $error = 'Demasiadas solicitudes. Inténtalo más tarde.';
    } else {
        $pdo->prepare("INSERT INTO socio_intentos (ip_hash, creada) VALUES (?, NOW())")->execute([$ipHash]);
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $st = $pdo->prepare("SELECT * FROM socio_usuarios WHERE email = ? AND activo = 1");
        $st->execute([$email]);
        if ($usr = $st->fetch()) enviar_enlace_clave($usr, $usr['activada'] ? 'recuperar' : 'invitacion');
        $enviado = true;
    }
}
cabecera('Recuperar contraseña');
?>
<div class="panel">
  <img src="../img/logo.webp" alt="Logo Centro Cultural Primero de Mayo" style="width:64px;height:64px;border-radius:50%">
  <div class="eyebrow">Soy socio</div>
  <h1>Recuperar contraseña</h1>
  <?php if ($enviado): ?>
    <div class="flash" role="status">Si el correo tiene una cuenta activa, te enviamos un enlace para crear una nueva contraseña. Revisa también la carpeta de spam.</div>
    <a class="btn btnblack" href="./">Volver al ingreso</a>
  <?php else: ?>
    <p class="muted">Escribe el correo de tu cuenta y te enviaremos un enlace (válido por 2 horas).</p>
    <?php if ($error): ?><div class="flash error" role="alert"><?= h($error) ?></div><?php endif; ?>
    <form method="post"><?= campo_csrf() ?>
      <label class="label" for="email">Correo</label>
      <input class="field" id="email" name="email" type="email" required autocomplete="username">
      <button class="btn btnblack btnblock" type="submit">Enviar enlace</button>
    </form>
    <p class="mini"><a href="./">← Volver al ingreso</a></p>
  <?php endif; ?>
</div>
<?php pie();
