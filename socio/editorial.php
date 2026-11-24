<?php
/* Integración editorial (solo administradores): credencial para que ChatGPT publique vía GitHub Actions.
   El token se muestra UNA sola vez al generarlo; en el servidor queda solo su huella SHA-256 (privado/editorial-config.php). */
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/agendar/api/_editorial.php';
$u = requiere_login();
$pdo = db();
$cfg = editorial_config();
if (!editorial_puede_administrar($u, $cfg)) { aviso('No tienes acceso a esa sección.', 'error'); redirigir('solicitudes.php'); }
$tokenNuevo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? '');
    if ($accion === 'generar') {
        $tokenNuevo = bin2hex(random_bytes(32));
        $nueva = ['usuario_id' => (int)$u['id'], 'propietario_id' => (int)($cfg['propietario_id'] ?? $cfg['usuario_id'] ?? $u['id']), 'token_sha256' => hash('sha256', $tokenNuevo),
                  'permitir_publicar' => !empty($cfg['permitir_publicar']), 'creado' => date('Y-m-d H:i'), 'creado_por' => $u['nombre']];
        if (editorial_guardar_config($nueva)) {
            $cfg = $nueva;
            editorial_registrar('credencial', true, 200, 'Credencial generada (la anterior dejó de funcionar)', null, null, (int)$u['id']);
        } else { $tokenNuevo = null; aviso('No se pudo guardar la credencial en la carpeta privada del servidor.', 'error'); redirigir('editorial.php'); }
    } elseif ($accion === 'revocar' && editorial_activa($cfg)) {
        editorial_guardar_config(['revocado' => true, 'propietario_id' => (int)($cfg['propietario_id'] ?? $cfg['usuario_id'] ?? $u['id']), 'revocado_fecha' => date('Y-m-d H:i'), 'revocado_por' => $u['nombre']]);
        editorial_registrar('credencial', true, 200, 'Credencial revocada', null, null, (int)$u['id']);
        aviso('Credencial revocada: ChatGPT ya no puede crear ni publicar contenidos.');
        redirigir('editorial.php');
    } elseif ($accion === 'publicar' && editorial_activa($cfg)) {
        $cfg['permitir_publicar'] = empty($cfg['permitir_publicar']);
        editorial_guardar_config($cfg);
        editorial_registrar('credencial', true, 200, $cfg['permitir_publicar'] ? 'Publicación directa habilitada' : 'Solo borradores', null, null, (int)$u['id']);
        aviso($cfg['permitir_publicar'] ? 'ChatGPT ahora puede publicar directamente.' : 'ChatGPT solo podrá guardar borradores.');
        redirigir('editorial.php');
    }
}

$activa = editorial_activa($cfg);
$asociado = null;
if ($activa && isset($cfg['usuario_id'])) { $st = $pdo->prepare("SELECT nombre, email, rol, activo FROM socio_usuarios WHERE id = ?"); $st->execute([(int)$cfg['usuario_id']]); $asociado = $st->fetch(); }
$registro = $pdo->query("SELECT r.*, c.titulo FROM editorial_registro r LEFT JOIN contenidos c ON c.id = r.contenido_id ORDER BY r.id DESC LIMIT 60")->fetchAll();
$ultimoUso = $pdo->query("SELECT MAX(creada) FROM editorial_registro WHERE accion <> 'credencial'")->fetchColumn();

cabecera('Integración editorial', 'editorial');
?>
<div class="pageHeading"><div><div class="eyebrow">Administración</div><h1>Integración editorial</h1>
<p class="muted">Solo tú ves esta sección. Permite que ChatGPT cree, edite y publique actividades, noticias, exposiciones y contenido educativo, como si se ingresaran desde este panel. Solo puede trabajar con contenidos e imágenes: no ve solicitudes, usuarios ni el archivo de actividades.</p></div></div>

<?php if ($tokenNuevo): ?>
<div class="panel" style="border:2px solid var(--red);margin-bottom:22px">
  <h2>Copia esta credencial ahora</h2>
  <p>Se muestra <strong>una sola vez</strong>. Si la pierdes, genera otra.</p>
  <input class="field" readonly value="<?= h($tokenNuevo) ?>" onclick="this.select()" aria-label="Credencial editorial" style="font-family:monospace">
  <ol class="mini" style="margin-top:14px;line-height:1.7">
    <li>En GitHub, abre el repositorio <strong>web-primerodemayo</strong> → <strong>Settings</strong> → <strong>Environments</strong> → <strong>editorial</strong> (si no existe, créalo con ese nombre).</li>
    <li>En <strong>Environment secrets</strong>, crea o actualiza el secreto <strong>EDITORIAL_TOKEN</strong> y pega la credencial.</li>
    <li>No la pegues en chats, correos ni archivos.</li>
  </ol>
</div>
<?php endif; ?>

<div class="stats">
  <div class="stat"><b><?= $activa ? 'Activa' : 'Inactiva' ?></b><small>Credencial</small></div>
  <div class="stat"><b><?= $activa ? (!empty($cfg['permitir_publicar']) ? 'Publica' : 'Borradores') : '—' ?></b><small>Permiso</small></div>
  <div class="stat"><b><?= $ultimoUso ? h(date('d-m H:i', strtotime($ultimoUso))) : '—' ?></b><small>Último uso</small></div>
  <div class="stat"><b><?= count(array_filter($registro, fn($r) => in_array($r['accion'], ['guardar', 'medio'], true) && $r['ok'])) ?></b><small>Operaciones recientes</small></div>
</div>

<div class="detalle">
  <div class="acciones">
    <div class="panel">
      <h2>Credencial</h2>
      <?php if ($activa): ?>
        <p>Asociada a <strong><?= h($asociado['nombre'] ?? '¿?') ?></strong> (<?= h($asociado['email'] ?? '') ?>). Lo que haga ChatGPT queda en el historial como «<?= h(($asociado['nombre'] ?? '') . ' (API editorial)') ?>».</p>
        <p class="mini muted">Creada el <?= h($cfg['creado'] ?? '') ?> por <?= h($cfg['creado_por'] ?? '') ?>.<?= $asociado && (!$asociado['activo'] || !in_array($asociado['rol'], ['admin', 'editor'], true)) ? ' <b style="color:var(--red)">La cuenta asociada no está activa como editor o administrador: la integración no funcionará.</b>' : '' ?></p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
          <form method="post"><?= campo_csrf() ?><button class="btn <?= !empty($cfg['permitir_publicar']) ? 'btnline' : 'btnred' ?>" name="accion" value="publicar"><?= !empty($cfg['permitir_publicar']) ? 'Permitir solo borradores' : 'Permitir publicar directamente' ?></button></form>
          <form method="post" onsubmit="return confirm('¿Generar una credencial nueva? La actual dejará de funcionar y tendrás que actualizar el secreto en GitHub.')"><?= campo_csrf() ?><button class="btn btnline" name="accion" value="generar">Generar nueva (rotar)</button></form>
          <form method="post" onsubmit="return confirm('¿Revocar? ChatGPT dejará de poder crear o publicar contenidos.')"><?= campo_csrf() ?><button class="btn btnline" name="accion" value="revocar">Revocar</button></form>
        </div>
      <?php else: ?>
        <p>No hay credencial activa. Al generarla quedará asociada a tu cuenta (<?= h($u['email']) ?>), solo con permisos de contenido.</p>
        <form method="post"><?= campo_csrf() ?><button class="btn btnred" name="accion" value="generar">Generar credencial</button></form>
      <?php endif; ?>
    </div>
  </div>
  <div class="acciones">
    <div class="panel">
      <h2>Cómo funciona</h2>
      <ol class="mini" style="line-height:1.7;padding-left:18px">
        <li>ChatGPT deja una solicitud (JSON) en la carpeta <code>editorial/solicitudes/</code> del repositorio.</li>
        <li>GitHub Actions la envía a este sitio con la credencial guardada como secreto.</li>
        <li>El contenido queda creado aquí, en el panel, como borrador o publicado.</li>
        <li>El resultado queda en <code>editorial/resultados/</code> para que ChatGPT lo lea.</li>
      </ol>
    </div>
  </div>
</div>

<div class="panel" style="margin-top:22px">
  <h2>Registro de operaciones</h2>
  <?php if (!$registro): ?><p class="muted">Aún no hay operaciones.</p><?php else: ?>
  <div class="tablewrap"><table class="table"><thead><tr><th>Fecha</th><th>Operación</th><th>Contenido</th><th>Resultado</th><th>Origen</th></tr></thead><tbody>
  <?php foreach ($registro as $r): ?><tr>
    <td class="mini"><?= h(date('d-m-Y H:i', strtotime($r['creada']))) ?></td>
    <td><?= h($r['accion']) ?><?= $r['tipo'] ? ' <span class="mini muted">' . h($r['tipo']) . '</span>' : '' ?></td>
    <td><?= $r['contenido_id'] ? '<a class="fila" href="editar.php?id=' . (int)$r['contenido_id'] . '">' . h($r['titulo'] ?? ('N° ' . $r['contenido_id'])) . '</a>' : '<span class="mini muted">—</span>' ?></td>
    <td><?= $r['ok'] ? '<span class="status aprobada">OK</span>' : '<span class="status rechazada">' . (int)$r['status'] . '</span>' ?> <span class="mini muted"><?= h($r['detalle']) ?></span></td>
    <td class="mini muted"><?= h($r['origen']) ?></td>
  </tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<?php pie();
