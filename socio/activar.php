<?php
/* Crear contraseña desde el enlace del correo (invitación nueva o recuperación). */
require __DIR__ . '/_base.php';
$pdo = db();

$uid = (int)($_REQUEST['u'] ?? 0);
$t = (string)($_REQUEST['t'] ?? '');
$st = $pdo->prepare("SELECT * FROM socio_usuarios WHERE id = ? AND activo = 1 AND enlace_hash IS NOT NULL AND enlace_expira > NOW()");
$st->execute([$uid]);
$usr = $st->fetch();
$valido = $usr && preg_match('/^[a-f0-9]{64}$/', $t) && hash_equals($usr['enlace_hash'], hash('sha256', $t));

$error = '';
if ($valido && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $clave = (string)($_POST['clave'] ?? '');
    if (mb_strlen($clave) < 10) $error = 'La contraseña debe tener al menos 10 caracteres.';
    elseif ($clave !== (string)($_POST['clave2'] ?? '')) $error = 'Las contraseñas no coinciden.';
    else {
        $pdo->prepare("UPDATE socio_usuarios SET pass_hash = ?, enlace_hash = NULL, enlace_expira = NULL, activada = 1, ultimo_acceso = NOW() WHERE id = ?")
            ->execute([password_hash($clave, PASSWORD_DEFAULT), $uid]);
        cerrar_sesion();
        session_start();
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['visto'] = time();
        aviso($usr['activada'] ? 'Contraseña actualizada.' : '¡Cuenta activada! Bienvenido/a a Soy socio.');
        redirigir('solicitudes.php');
    }
}

cabecera($valido ? 'Crear contraseña' : 'Enlace no válido');
?>
<div class="panel">
  <img src="../img/logo.webp" alt="Logo Centro Cultural Primero de Mayo" style="width:64px;height:64px;border-radius:50%">
<?php if (!$valido): ?>
  <h1>Enlace no válido</h1>
  <p class="muted">El enlace venció, ya se usó o está incompleto. Pide a un administrador que te envíe uno nuevo, o usa «¿Olvidaste tu contraseña?» en la página de ingreso.</p>
  <a class="btn btnblack" href="./">Ir al ingreso</a>
<?php else: ?>
  <div class="eyebrow">Soy socio</div>
  <h1><?= $usr['activada'] ? 'Nueva contraseña' : 'Activa tu cuenta' ?></h1>
  <p class="muted"><?= h($usr['nombre']) ?> · <?= h($usr['email']) ?></p>
  <?php if ($error): ?><div class="flash error" role="alert"><?= h($error) ?></div><?php endif; ?>
  <form method="post">
    <?= campo_csrf() ?><input type="hidden" name="u" value="<?= $uid ?>"><input type="hidden" name="t" value="<?= h($t) ?>">
    <input type="email" name="usuario" value="<?= h($usr['email']) ?>" autocomplete="username" hidden>
    <label class="label" for="c1">Contraseña (mínimo 10 caracteres)</label>
    <input class="field" id="c1" name="clave" type="password" minlength="10" required autocomplete="new-password">
    <label class="label" for="c2">Repite la contraseña</label>
    <input class="field" id="c2" name="clave2" type="password" minlength="10" required autocomplete="new-password">
    <button class="btn btnred btnblock" type="submit">Guardar y entrar</button>
  </form>
<?php endif; ?>
</div>
<?php pie();
