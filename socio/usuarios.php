<?php
/* Usuarios y permisos (solo administradores). Sin registro público: el administrador crea cada cuenta. */
require __DIR__ . '/_base.php';
$u = requiere_login();
if (!puede('usuarios')) { aviso('Solo un administrador puede gestionar usuarios.', 'error'); redirigir('solicitudes.php'); }
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? '');
    $uid = (int)($_POST['uid'] ?? 0);
    $admins = (int)$pdo->query("SELECT COUNT(*) FROM socio_usuarios WHERE rol = 'admin' AND activo = 1")->fetchColumn();
    $objetivo = null;
    if ($uid) { $q = $pdo->prepare("SELECT * FROM socio_usuarios WHERE id = ?"); $q->execute([$uid]); $objetivo = $q->fetch(); }

    if ($accion === 'crear') {
        $nombre = limpiar((string)($_POST['nombre'] ?? ''), 120);
        $email = mb_strtolower(limpiar((string)($_POST['email'] ?? ''), 160));
        $rol = (string)($_POST['rol'] ?? 'socio');
        $clave = (string)($_POST['clave'] ?? '');
        if (mb_strlen($nombre) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(ROLES[$rol])) aviso('Revisa nombre, correo y rol.', 'error');
        elseif (mb_strlen($clave) < 10) aviso('La contraseña inicial debe tener al menos 10 caracteres.', 'error');
        else {
            try {
                $pdo->prepare("INSERT INTO socio_usuarios (nombre, email, pass_hash, rol, activo, creado) VALUES (?, ?, ?, ?, 1, NOW())")
                    ->execute([$nombre, $email, password_hash($clave, PASSWORD_DEFAULT), $rol]);
                aviso("Cuenta creada para {$nombre}. Entrégale su contraseña inicial por un canal privado y pídele cambiarla en «Mi cuenta».");
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') throw $e;
                aviso('Ya existe una cuenta con ese correo.', 'error');
            }
        }
    } elseif ($objetivo && $accion === 'rol') {
        $rol = (string)($_POST['rol'] ?? '');
        if (!isset(ROLES[$rol])) aviso('Rol inválido.', 'error');
        elseif ($objetivo['rol'] === 'admin' && $rol !== 'admin' && $admins <= 1) aviso('Debe quedar al menos un administrador activo.', 'error');
        else { $pdo->prepare("UPDATE socio_usuarios SET rol = ? WHERE id = ?")->execute([$rol, $uid]); aviso('Rol actualizado.'); }
    } elseif ($objetivo && $accion === 'activo') {
        $activar = !$objetivo['activo'];
        if (!$activar && $objetivo['rol'] === 'admin' && $admins <= 1) aviso('Debe quedar al menos un administrador activo.', 'error');
        elseif ($uid === (int)$u['id']) aviso('No puedes desactivar tu propia cuenta.', 'error');
        else { $pdo->prepare("UPDATE socio_usuarios SET activo = ? WHERE id = ?")->execute([$activar ? 1 : 0, $uid]); aviso($activar ? 'Cuenta activada.' : 'Cuenta desactivada: ya no puede ingresar.'); }
    } elseif ($objetivo && $accion === 'clave') {
        $clave = (string)($_POST['clave'] ?? '');
        if (mb_strlen($clave) < 10) aviso('La nueva contraseña debe tener al menos 10 caracteres.', 'error');
        else { $pdo->prepare("UPDATE socio_usuarios SET pass_hash = ? WHERE id = ?")->execute([password_hash($clave, PASSWORD_DEFAULT), $uid]); aviso('Contraseña restablecida. Entrégala por un canal privado.'); }
    }
    redirigir('usuarios.php');
}

$lista = $pdo->query("SELECT id, nombre, email, rol, activo, ultimo_acceso FROM socio_usuarios ORDER BY activo DESC, nombre")->fetchAll();
cabecera('Usuarios y permisos', 'usuarios');
?>
<div class="pageHeading"><div><div class="eyebrow">Administración</div><h1>Usuarios y permisos</h1>
<p class="muted">Administrador: todo. Editor: gestiona solicitudes. Socio colaborador: ve solicitudes y agrega notas internas.</p></div></div>

<div class="tablewrap" style="margin-bottom:24px"><table class="table">
<thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($lista as $x): ?>
<tr>
  <td><strong><?= h($x['nombre']) ?></strong><?= (int)$x['id'] === (int)$u['id'] ? ' <span class="mini muted">(tú)</span>' : '' ?></td>
  <td><?= h($x['email']) ?></td>
  <td><form method="post" style="display:flex;gap:6px"><?= campo_csrf() ?><input type="hidden" name="accion" value="rol"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>">
    <select class="field" name="rol" style="padding:6px" aria-label="Rol de <?= h($x['nombre']) ?>"><?php foreach (ROLES as $k => $t): ?><option value="<?= $k ?>" <?= $k === $x['rol'] ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select>
    <button class="btn btnline" type="submit">Guardar</button></form></td>
  <td><?= $x['activo'] ? '<span class="status aprobada">Activa</span>' : '<span class="status cancelada">Desactivada</span>' ?></td>
  <td class="mini muted"><?= $x['ultimo_acceso'] ? h(date('d-m-Y H:i', strtotime($x['ultimo_acceso']))) : 'Nunca' ?></td>
  <td>
    <form method="post" style="display:inline"><?= campo_csrf() ?><input type="hidden" name="accion" value="activo"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>">
      <button class="btn btnline" type="submit"><?= $x['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
    <details style="margin-top:6px"><summary class="mini" style="cursor:pointer">Restablecer contraseña</summary>
      <form method="post" style="display:flex;gap:6px;margin-top:6px"><?= campo_csrf() ?><input type="hidden" name="accion" value="clave"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>">
        <input class="field" type="password" name="clave" minlength="10" required autocomplete="new-password" placeholder="Nueva (mín. 10)" style="padding:6px">
        <button class="btn btnline" type="submit">Cambiar</button></form></details>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div>

<div class="panel" style="max-width:640px">
  <h2>Crear cuenta</h2>
  <p class="mini muted">No hay registro público. Crea la cuenta con una contraseña inicial y entrégala por un canal privado.</p>
  <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="crear">
    <div class="dos">
      <div><label class="label" for="n">Nombre</label><input class="field" id="n" name="nombre" required></div>
      <div><label class="label" for="em">Correo (usuario)</label><input class="field" id="em" name="email" type="email" required autocomplete="off"></div>
      <div><label class="label" for="r">Rol</label><select class="field" id="r" name="rol"><?php foreach (ROLES as $k => $t): ?><option value="<?= $k ?>" <?= $k === 'socio' ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></div>
      <div><label class="label" for="c">Contraseña inicial</label><input class="field" id="c" name="clave" type="password" minlength="10" required autocomplete="new-password"></div>
    </div>
    <button class="btn btnred btnblock" type="submit">Crear cuenta</button>
  </form>
</div>
<?php pie();
