<?php
/* Ficha de una carpeta del archivo de actividades: datos, enlace, archivos y acciones. */
require __DIR__ . '/_base.php';
require_once __DIR__ . '/_contenidos.php';
require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
$u = requiere_login();
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$c = archivo_carpeta($id);
if (!$c) { aviso('Esa carpeta no existe.', 'error'); redirigir('archivo.php'); }
$gestor = puede('gestionar');
$stEvento = $pdo->prepare("SELECT co.id,co.titulo FROM evento_material em JOIN contenidos co ON co.id=em.contenido_id AND co.tipo='evento' WHERE em.carpeta_id=?");
$stEvento->execute([$id]); $eventoVinculado=$stEvento->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? '');
    if (!$gestor) { aviso('Tu rol permite ver y descargar el material, no modificarlo.', 'error'); redirigir("carpeta.php?id={$id}"); }
    if ($accion === 'reenviar') {
        if ($c['estado'] !== 'abierta') { aviso('Abre la carpeta antes de enviar el enlace.', 'error'); redirigir("carpeta.php?id={$id}"); }
        if (!filter_var($c['email'], FILTER_VALIDATE_EMAIL)) { aviso('Agrega un correo válido antes de enviar o copia el enlace.', 'error'); redirigir("carpeta.php?id={$id}"); }
        $enviado = archivo_enviar_enlace($c);
        aviso($enviado ? "Correo enviado a {$c['email']} con el enlace de carga y el kit de difusión." : 'No se pudo enviar el correo. Copia el enlace para compartirlo manualmente.', $enviado ? 'ok' : 'error');
    } elseif ($accion === 'estado') {
        $nuevo = $c['estado'] === 'abierta' ? 'cerrada' : 'abierta';
        $pdo->prepare("UPDATE archivo_carpetas SET estado = ? WHERE id = ?")->execute([$nuevo, $id]);
        aviso($nuevo === 'cerrada' ? 'Carpeta cerrada: ya no se pueden subir archivos.' : 'Carpeta abierta de nuevo.');
    } elseif ($accion === 'editar') {
        $nombre = limpiar((string)($_POST['nombre'] ?? ''), 200);
        $fecha = (string)($_POST['fecha'] ?? '');
        $email = mb_strtolower(limpiar((string)($_POST['email'] ?? ''), 160));
        if (mb_strlen($nombre) < 3 || !fecha_valida($fecha) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) aviso('Revisa los datos.', 'error');
        else {
            $pdo->prepare("UPDATE archivo_carpetas SET nombre = ?, fecha = ?, organizacion = ?, contacto = ?, email = ? WHERE id = ?")
                ->execute([$nombre, $fecha, limpiar((string)($_POST['organizacion'] ?? ''), 160), limpiar((string)($_POST['contacto'] ?? ''), 120), $email, $id]);
            aviso('Datos actualizados.');
        }
    } elseif (in_array($accion, ['biblioteca', 'borrar'], true)) {
        if ($accion === 'biblioteca' && !$c['autoriza']) { aviso('Se necesita autorización de uso antes de pasar fotos a la Biblioteca.', 'error'); redirigir("carpeta.php?id={$id}"); }
        $ids = array_map('intval', (array)($_POST['sel'] ?? []));
        if (!$ids) { aviso('Selecciona al menos un archivo.', 'error'); redirigir("carpeta.php?id={$id}"); }
        $ok = 0; $errores = []; $omitidos = [];
        foreach (archivo_lista($id) as $a) {
            if (!in_array((int)$a['id'], $ids, true)) continue;
            $abs = archivo_dir() . '/' . $a['ruta'];
            if ($accion === 'biblioteca') {
                if ($a['medio_id']) { $ok++; continue; }
                if (!preg_match('~^image/(jpeg|png|webp)$~', $a['tipo'])) { $omitidos[] = $a['nombre']; continue; }
                $r = guardar_imagen(['name' => $a['nombre'], 'tmp_name' => $abs, 'size' => (int)$a['bytes'], 'error' => UPLOAD_ERR_OK],
                    $c['nombre'] . ($c['creditos'] ? ' · ' . $c['creditos'] : ''));
                if (is_int($r)) { $pdo->prepare("UPDATE archivo_archivos SET medio_id = ? WHERE id = ?")->execute([$r, $a['id']]); $ok++; }
                else $errores[] = "{$a['nombre']}: {$r}";
            } else {
                @unlink($abs); if ($a['mini']) @unlink(archivo_dir() . '/' . $a['mini']);
                $pdo->prepare("DELETE FROM archivo_archivos WHERE id = ?")->execute([$a['id']]);
                $ok++;
            }
        }
        if ($accion === 'biblioteca') aviso("{$ok} foto(s) en la Biblioteca de fotos: ya puedes usarlas en eventos y galerías."
            . ($omitidos ? ' Se omitieron (solo fotos JPG, PNG o WEBP): ' . implode(', ', $omitidos) . '.' : '')
            . ($errores ? ' No se pudieron pasar: ' . implode(' · ', $errores) : ''), $errores && !$ok ? 'error' : 'ok');
        else aviso("{$ok} archivo(s) eliminados.");
    } elseif ($accion === 'eliminar_carpeta' && $u['rol'] === 'admin') {
        archivo_borrar_carpeta_fisica($c['carpeta']);
        $pdo->prepare("DELETE FROM archivo_archivos WHERE carpeta_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM archivo_carpetas WHERE id = ?")->execute([$id]);
        aviso('Carpeta eliminada con todo su contenido.');
        redirigir('archivo.php');
    }
    redirigir("carpeta.php?id={$id}");
}

$archivos = archivo_lista($id);
$peso = array_sum(array_map(fn($a) => (int)$a['bytes'], $archivos));
$enlace = archivo_enlace($c);
cabecera($c['nombre'], 'archivo');
?>
<p class="mini"><?php if ($eventoVinculado): ?><a href="editar.php?id=<?= (int)$eventoVinculado['id'] ?>">← <?= h($eventoVinculado['titulo']) ?></a><?php elseif ($c['solicitud_id']): ?><a href="solicitud.php?id=<?= (int)$c['solicitud_id'] ?>">← Volver a la solicitud</a><?php else: ?><a href="contenidos.php?tipo=evento">← Agenda y actividades</a><?php endif; ?></p>
<div class="pageHeading">
  <div><div class="eyebrow">Carpeta · <?= h(date('d-m-Y', strtotime($c['fecha']))) ?></div><h1><?= h($c['nombre']) ?></h1>
  <p class="muted"><?= h($c['organizacion'] ? $c['organizacion'] . ' · ' : '') ?><?= h($c['contacto']) ?> · <?= count($archivos) ?> archivo(s), <?= h(archivo_tamano($peso)) ?>
    <?= $c['estado'] === 'cerrada' ? ' · <span class="status cancelada">Cerrada</span>' : ' · <span class="status aprobada">Abierta</span>' ?>
    <?= $c['solicitud_id'] ? ' · <a href="solicitud.php?id=' . (int)$c['solicitud_id'] . '">Solicitud N° ' . (int)$c['solicitud_id'] . '</a>' : '' ?></p></div>
  <?php if ($archivos): ?><a class="btn btnblack" href="archivo-ver.php?carpeta=<?= $id ?>&zip=1">Descargar todo (ZIP)</a><?php endif; ?>
</div>

<div style="margin-bottom:18px" data-tour="arch-enlace"><div class="panel">
      <h2>Solicitar material a la organización</h2>
      <p class="mini muted">Comparte este enlace personal para que la organización suba su afiche, fotos o videos sin iniciar sesión. Puedes enviarlo tantas veces como sea necesario: siempre es el mismo enlace.</p>
      <?php if ($gestor): ?>
        <p class="mini"><b>Destinatario:</b> <?= h($c['contacto']) ?> · <?= h($c['email']) ?></p>
        <?php if ($c['estado'] === 'abierta'): ?>
        <input class="field" readonly value="<?= h($enlace) ?>" onclick="this.select()" aria-label="Enlace para subir material">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
          <button class="btn btnline" type="button" data-copiar-enlace="<?= h($enlace) ?>">Copiar enlace</button>
          <form method="post" onsubmit="return confirm('¿Enviar el enlace y el kit de difusión al contacto indicado?')"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btnred" name="accion" value="reenviar">Enviar / reenviar enlace</button></form>
        </div>
        <?php else: ?><p class="note">La carpeta está cerrada. Ábrela para que la organización pueda subir archivos y para volver a enviar el enlace.</p><?php endif; ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
          <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btnline" name="accion" value="estado"><?= $c['estado'] === 'abierta' ? 'Cerrar carpeta' : 'Abrir carpeta' ?></button></form>
        </div>
      <?php endif; ?>
      <p class="mini muted" style="margin-top:10px">Recordatorios automáticos: <?= $c['rec_previo'] ? 'previo ' . h(date('d-m', strtotime($c['rec_previo']))) : 'previo pendiente' ?> · <?= $c['rec_post'] ? 'registro ' . h(date('d-m', strtotime($c['rec_post']))) : 'registro pendiente' ?><?= $c['rec_post2'] ? ' · último ' . h(date('d-m', strtotime($c['rec_post2']))) : '' ?></p>
    </div></div>
<div class="detalle">
  <div class="acciones">
    <div class="panel" data-tour="arch-archivos">
      <h2>Material recibido</h2>
      <?php if (!$archivos): ?>
        <div class="note">Aún no hay archivos. <?= $c['fecha'] < date('Y-m-d') ? 'El sistema le recuerda automáticamente a la organización que suba el registro.' : 'Antes del evento debería llegar el afiche.' ?></div>
      <?php else: ?>
      <form method="post" id="formArch"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>">
        <div class="archivos-grid">
        <?php foreach ($archivos as $a): $img = str_starts_with($a['tipo'], 'image/'); $vid = str_starts_with($a['tipo'], 'video/'); ?>
          <figure>
            <a href="archivo-ver.php?id=<?= (int)$a['id'] ?>" target="_blank" rel="noopener" class="arch-prev">
              <?php if ($a['mini']): ?><img src="archivo-ver.php?id=<?= (int)$a['id'] ?>&mini=1" alt="" loading="lazy">
              <?php else: ?><span class="arch-ico"><?= $vid ? '▶ Video' : ($img ? 'Foto' : 'PDF') ?></span><?php endif; ?>
            </a>
            <figcaption>
              <?php if ($gestor): ?><label class="check" style="margin:0"><input type="checkbox" name="sel[]" value="<?= (int)$a['id'] ?>"> <span class="mini" style="word-break:break-all"><?= h($a['nombre']) ?></span></label>
              <?php else: ?><span class="mini" style="word-break:break-all"><?= h($a['nombre']) ?></span><?php endif; ?>
              <span class="mini muted"><?= h(archivo_tamano((int)$a['bytes'])) ?> · <?= h(date('d-m H:i', strtotime($a['subido']))) ?><?= $a['medio_id'] ? ' · <b style="color:#0f7a3a">En biblioteca</b>' : '' ?></span>
              <a class="mini" href="archivo-ver.php?id=<?= (int)$a['id'] ?>&descargar=1">Descargar</a>
            </figcaption>
          </figure>
        <?php endforeach; ?>
        </div>
        <?php if ($gestor): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
          <button class="btn btnred" name="accion" value="biblioteca">Pasar fotos seleccionadas a la Biblioteca</button>
          <button class="btn btnline" name="accion" value="borrar" onclick="return confirm('¿Eliminar los archivos seleccionados? No se puede deshacer.')">Eliminar seleccionados</button>
        </div>
        <p class="mini muted" style="margin-top:8px">Las fotos que pases a la Biblioteca se pueden usar como foto principal o galería de un evento, y aparecen en la Galería del sitio cuando ese evento está publicado.<?= !$c['autoriza'] ? ' <b>Ojo: esta carpeta no tiene autorización de uso.</b>' : '' ?></p>
        <?php endif; ?>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="acciones">
    <div class="panel">
      <h2>Autorización</h2>
      <?php if ($c['autoriza']): ?>
        <p><span class="status aprobada">Autorizado</span> <span class="mini muted"><?= h(date('d-m-Y H:i', strtotime($c['autoriza_fecha']))) ?></span></p>
        <p class="mini">Uso en difusión, archivo histórico y promoción cultural.<?= $c['creditos'] ? '<br><b>Créditos:</b> ' . h($c['creditos']) : '' ?></p>
      <?php else: ?><p class="mini muted">La organización aún no autoriza el uso (se pide antes de subir).</p><?php endif; ?>
    </div>
    <?php if ($gestor): ?>
    <details class="accion">
      <summary>Editar datos</summary>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="editar">
        <label class="label" for="en">Actividad</label><input class="field" id="en" name="nombre" value="<?= h($c['nombre']) ?>" required>
        <div class="dos">
          <div><label class="label" for="ef">Fecha</label><input class="field" id="ef" type="date" name="fecha" value="<?= h($c['fecha']) ?>" required></div>
          <div><label class="label" for="eo">Organización</label><input class="field" id="eo" name="organizacion" value="<?= h($c['organizacion']) ?>"></div>
          <div><label class="label" for="ec">Contacto</label><input class="field" id="ec" name="contacto" value="<?= h($c['contacto']) ?>"></div>
          <div><label class="label" for="ee">Correo</label><input class="field" id="ee" type="email" name="email" value="<?= h($c['email']) ?>"></div>
        </div>
        <button class="btn btnblack btnblock">Guardar</button>
      </form>
    </details>
    <?php endif; ?>
    <?php if ($u['rol'] === 'admin'): ?>
    <details class="accion">
      <summary>Eliminar carpeta</summary>
      <form method="post" onsubmit="return confirm('¿Eliminar la carpeta y TODOS sus archivos? No se puede deshacer.')"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="eliminar_carpeta">
        <p class="mini muted">Borra la carpeta y sus archivos del servidor. Las fotos ya pasadas a la Biblioteca se conservan.</p>
        <button class="btn btnline btnblock">Eliminar definitivamente</button>
      </form>
    </details>
    <?php endif; ?>
  </div>
</div>
<script src="archivo-enlace.js" defer></script>
<?php pie();
