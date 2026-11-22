<?php
/* Crea la PRIMERA cuenta de administrador. Solo funciona mientras no exista ningún usuario
   y exige el código de instalación entregado al responsable (aquí solo se guarda su huella SHA-256). */
require __DIR__ . '/_base.php';

const CODIGO_INSTALACION_SHA256 = 'c10877e9d0647cd565f2c5617177c31b533b5a5d81565936f941dd9e8611e9ca';

$pdo = db();
if ((int)$pdo->query("SELECT COUNT(*) FROM socio_usuarios")->fetchColumn() > 0) redirigir('./');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $codigo = strtoupper(trim((string)($_POST['codigo'] ?? '')));
    $nombre = limpiar((string)($_POST['nombre'] ?? ''), 120);
    $email  = mb_strtolower(limpiar((string)($_POST['email'] ?? ''), 160));
    $clave  = (string)($_POST['clave'] ?? '');
    if (!hash_equals(CODIGO_INSTALACION_SHA256, hash('sha256', $codigo))) { sleep(2); $error = 'El código de instalación no es correcto.'; }
    elseif (mb_strlen($nombre) < 3) $error = 'Escribe tu nombre.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Escribe un correo válido.';
    elseif (mb_strlen($clave) < 10) $error = 'La contraseña debe tener al menos 10 caracteres.';
    elseif ($clave !== (string)($_POST['clave2'] ?? '')) $error = 'Las contraseñas no coinciden.';
    else {
        $pdo->prepare("INSERT INTO socio_usuarios (nombre, email, pass_hash, rol, activo, tour_modulos, creado) VALUES (?, ?, ?, 'admin', 1, 'auto', NOW())")
            ->execute([$nombre, $email, password_hash($clave, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$pdo->lastInsertId();
        $_SESSION['visto'] = time();
        aviso('Cuenta de administrador creada. ¡Bienvenido/a!');
        redirigir('solicitudes.php');
    }
}
cabecera('Instalación');
?>
<div class="panel">
  <div class="eyebrow">Primer ingreso</div>
  <h1>Crear administrador</h1>
  <p class="muted">Esta página solo funciona una vez: crea la primera cuenta de administrador del portal. Después podrás crear las cuentas del resto del equipo desde «Usuarios y permisos».</p>
  <?php if ($error): ?><div class="flash error" role="alert"><?= h($error) ?></div><?php endif; ?>
  <form method="post">
    <?= campo_csrf() ?>
    <label class="label" for="codigo">Código de instalación</label>
    <input class="field" id="codigo" name="codigo" required autocomplete="off" placeholder="XXXXXX-XXXXXX-XXXXXX">
    <label class="label" for="nombre">Tu nombre</label>
    <input class="field" id="nombre" name="nombre" required autocomplete="name" value="<?= h($_POST['nombre'] ?? '') ?>">
    <label class="label" for="email">Correo (será tu usuario)</label>
    <input class="field" id="email" name="email" type="email" required autocomplete="username" value="<?= h($_POST['email'] ?? '') ?>">
    <label class="label" for="clave">Contraseña (mínimo 10 caracteres)</label>
    <input class="field" id="clave" name="clave" type="password" required minlength="10" autocomplete="new-password">
    <label class="label" for="clave2">Repite la contraseña</label>
    <input class="field" id="clave2" name="clave2" type="password" required minlength="10" autocomplete="new-password">
    <button class="btn btnred btnblock" type="submit">Crear administrador</button>
  </form>
</div>
<?php pie();
