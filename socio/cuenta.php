<?php
/* Mi cuenta: cambiar la propia contraseña. */
require __DIR__ . '/_base.php';
$u = requiere_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $st = $pdo->prepare("SELECT pass_hash FROM socio_usuarios WHERE id = ?");
    $st->execute([$u['id']]);
    $actual = (string)($_POST['actual'] ?? '');
    $nueva = (string)($_POST['nueva'] ?? '');
    if (!password_verify($actual, (string)$st->fetchColumn())) aviso('La contraseña actual no es correcta.', 'error');
    elseif (mb_strlen($nueva) < 10) aviso('La nueva contraseña debe tener al menos 10 caracteres.', 'error');
    elseif ($nueva !== (string)($_POST['nueva2'] ?? '')) aviso('Las contraseñas nuevas no coinciden.', 'error');
    else {
        $pdo->prepare("UPDATE socio_usuarios SET pass_hash = ? WHERE id = ?")->execute([password_hash($nueva, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        aviso('Contraseña actualizada.');
    }
    redirigir('cuenta.php');
}
cabecera('Mi cuenta', 'cuenta');
?>
<div class="pageHeading"><div><div class="eyebrow">Cuenta</div><h1>Mi cuenta</h1>
<p class="muted"><?= h($u['nombre']) ?> · <?= h($u['email']) ?> · <?= h(ROLES[$u['rol']]) ?></p></div></div>
<div class="panel" style="max-width:520px">
  <h2>Cambiar contraseña</h2>
  <form method="post"><?= campo_csrf() ?>
    <label class="label" for="a">Contraseña actual</label><input class="field" id="a" name="actual" type="password" required autocomplete="current-password">
    <label class="label" for="n1">Nueva contraseña (mínimo 10 caracteres)</label><input class="field" id="n1" name="nueva" type="password" minlength="10" required autocomplete="new-password">
    <label class="label" for="n2">Repite la nueva contraseña</label><input class="field" id="n2" name="nueva2" type="password" minlength="10" required autocomplete="new-password">
    <button class="btn btnred btnblock" type="submit">Guardar</button>
  </form>
</div>
<?php pie();
