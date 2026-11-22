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
        if (mb_strlen($nombre) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(ROLES[$rol])) aviso('Revisa nombre, correo y rol.', 'error');
        else {
            try {
                // Contraseña aleatoria inutilizable: la persona crea la suya desde el enlace de invitación.
                $pdo->prepare("INSERT INTO socio_usuarios (nombre, email, pass_hash, rol, activo, activada, tour_modulos, creado) VALUES (?, ?, ?, ?, 1, 0, 'auto', NOW())")
                    ->execute([$nombre, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $rol]);
                $nuevo = ['id' => (int)$pdo->lastInsertId(), 'nombre' => $nombre, 'email' => $email, 'rol' => $rol];
                if (enviar_enlace_clave($nuevo, 'invitacion')) aviso("Cuenta creada. Enviamos a {$email} un correo de invitación para que cree su contraseña (válido 72 horas).");
                else aviso("Cuenta creada, pero no se pudo enviar el correo a {$email}. Usa «Reenviar invitación».", 'error');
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
    } elseif ($objetivo && $accion === 'tour') {
        // Asignar (o quitar) partes del tutorial guiado; la persona lo verá en su próximo ingreso al panel.
        $partes = array_values(array_intersect(tour_partes_rol($objetivo['rol']), (array)($_POST['partes'] ?? [])));
        $pdo->prepare("UPDATE socio_usuarios SET tour_modulos = ? WHERE id = ?")->execute([$partes ? implode(',', $partes) : null, $uid]);
        aviso($partes ? "Tutorial asignado a {$objetivo['nombre']}: lo verá al entrar al panel." : "Se quitó el tutorial pendiente de {$objetivo['nombre']}.");
    } elseif ($objetivo && $accion === 'enlace') {
        if (!$objetivo['activo']) aviso('Activa la cuenta antes de enviar el enlace.', 'error');
        else {
            $tipo = $objetivo['activada'] ? 'recuperar' : 'invitacion';
            if (enviar_enlace_clave($objetivo, $tipo)) aviso(($tipo === 'invitacion' ? 'Invitación reenviada' : 'Enlace para nueva contraseña enviado') . " a {$objetivo['email']}.");
            else aviso("No se pudo enviar el correo a {$objetivo['email']}.", 'error');
        }
    }
    redirigir('usuarios.php');
}

$lista = $pdo->query("SELECT id, nombre, email, rol, activo, activada, enlace_expira, ultimo_acceso, tour_modulos, tour_visto, tour_resultado FROM socio_usuarios ORDER BY activo DESC, nombre")->fetchAll();
cabecera('Usuarios y permisos', 'usuarios');
?>
<div class="pageHeading"><div><div class="eyebrow">Administración</div><h1>Usuarios y permisos</h1>
<p class="muted">Administrador: todo. Editor: gestiona solicitudes, publica contenido y ve el newsletter. Socio colaborador: ve solicitudes, agrega notas internas y crea borradores que envía a revisión.</p></div></div>

<div class="tablewrap" style="margin-bottom:24px"><table class="table tablaUsuarios">
<thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th>Tutorial</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($lista as $x): ?>
<tr>
  <td><strong><?= h($x['nombre']) ?></strong><?= (int)$x['id'] === (int)$u['id'] ? ' <span class="mini muted">(tú)</span>' : '' ?></td>
  <td><?= h($x['email']) ?></td>
  <td data-tour="usr-rol"><form method="post" style="display:flex;gap:6px"><?= campo_csrf() ?><input type="hidden" name="accion" value="rol"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>">
    <select class="field" name="rol" style="padding:6px;min-width:150px" aria-label="Rol de <?= h($x['nombre']) ?>"><?php foreach (ROLES as $k => $t): ?><option value="<?= $k ?>" <?= $k === $x['rol'] ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select>
    <button class="btn btnline" type="submit">Guardar</button></form></td>
  <td><?= !$x['activo'] ? '<span class="status cancelada">Desactivada</span>' : ($x['activada'] ? '<span class="status aprobada">Activa</span>' : '<span class="status pendiente">Invitación pendiente</span>') ?></td>
  <td class="mini muted"><?= $x['ultimo_acceso'] ? h(date('d-m-Y H:i', strtotime($x['ultimo_acceso']))) : 'Nunca' ?></td>
  <td data-tour="usr-tutorial"><?php $pend = tour_pendiente($x); ?>
    <span class="mini"><?php if ($pend): ?><span class="status pendiente" title="<?= h(implode(', ', array_map(fn($k) => TOUR_PARTES[$k][0], $pend))) ?>">Pendiente</span><br><span class="muted"><?= count($pend) === count(tour_partes_rol($x['rol'])) ? 'Completo' : count($pend) . (count($pend) === 1 ? ' parte' : ' partes') ?></span>
      <?php elseif ($x['tour_visto']): ?><span class="status <?= $x['tour_resultado'] === 'completo' ? 'aprobada' : 'cancelada' ?>"><?= $x['tour_resultado'] === 'completo' ? 'Completado' : 'Omitido' ?></span><br><span class="muted"><?= h(date('d-m-Y', strtotime($x['tour_visto']))) ?></span>
      <?php else: ?><span class="muted">Sin asignar</span><?php endif; ?></span>
    <details class="asignarTour"><summary class="btn btnline">Asignar</summary>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="tour"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>">
        <?php foreach (tour_partes_rol($x['rol']) as $k): ?><label class="check"><input type="checkbox" name="partes[]" value="<?= h($k) ?>" <?= in_array($k, $pend, true) ? 'checked' : '' ?>> <?= h(TOUR_PARTES[$k][0]) ?></label><?php endforeach; ?>
        <button class="btn btnblack" type="submit" style="margin-top:10px">Guardar</button>
        <p class="mini muted">Lo verá al entrar al panel. Sin marcar nada, se quita lo pendiente.</p>
      </form></details></td>
  <td data-tour="usr-acciones">
    <form method="post" style="display:inline"><?= campo_csrf() ?><input type="hidden" name="accion" value="activo"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>">
      <button class="btn btnline" type="submit"><?= $x['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
    <?php if ($x['activo']): ?>
    <form method="post" style="display:inline"><?= campo_csrf() ?><input type="hidden" name="accion" value="enlace"><input type="hidden" name="uid" value="<?= (int)$x['id'] ?>">
      <button class="btn btnline" type="submit"><?= $x['activada'] ? 'Enviar enlace de contraseña' : 'Reenviar invitación' ?></button></form>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table></div>

<div class="panel" style="max-width:640px" data-tour="usr-crear">
  <h2>Crear cuenta</h2>
  <p class="mini muted">No hay registro público. La persona recibirá un correo de invitación para crear su propia contraseña (el enlace dura 72 horas). Al entrar por primera vez verá el tutorial guiado de su rol.</p>
  <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="crear">
    <div class="dos">
      <div><label class="label" for="n">Nombre</label><input class="field" id="n" name="nombre" required></div>
      <div><label class="label" for="em">Correo (usuario)</label><input class="field" id="em" name="email" type="email" required autocomplete="off"></div>
      <div><label class="label" for="r">Rol</label><select class="field" id="r" name="rol"><?php foreach (ROLES as $k => $t): ?><option value="<?= $k ?>" <?= $k === 'socio' ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></div>
    </div>
    <button class="btn btnred btnblock" type="submit">Crear cuenta y enviar invitación</button>
  </form>
</div>
<?php pie();
