<?php
/* Newsletter: suscriptores, vista previa de la cartelera, prueba, envío manual e historial. */
require __DIR__ . '/_base.php';
require dirname(__DIR__) . '/api/_newsletter.php';
$u = requiere_login();
if (!in_array($u['rol'], ['admin', 'editor'], true)) { aviso('Solo administradores y editores ven el newsletter.', 'error'); redirigir('solicitudes.php'); }
$pdo = db();

// Paso de envío por tandas (lo llama el navegador en bucle mientras queden pendientes)
if (isset($_GET['procesar'])) {
    verificar_csrf();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['quedan' => news_procesar_cola()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? '');
    if ($accion === 'prueba') {
        $c = cartelera_datos();
        $ok = news_enviar(['id' => 0, 'token' => str_repeat('0', 64), 'email' => $u['email'], 'nombre' => $u['nombre']], '[PRUEBA] ' . news_asunto_cartelera(), cartelera_texto($c), news_html_cartelera($c));
        aviso($ok ? "Prueba enviada a {$u['email']}." : 'No se pudo enviar la prueba.', $ok ? 'ok' : 'error');
    } elseif ($accion === 'enviar' && $u['rol'] === 'admin') {
        $id = news_crear_cartelera('manual-' . date('Y-m-d-His'));
        aviso("Envío creado. No cierres esta página hasta que termine.");
        redirigir('newsletter.php?enviando=' . (int)$id);
    } elseif ($accion === 'baja') {
        $pdo->prepare("UPDATE newsletter SET estado = 'baja', baja = NOW() WHERE id = ?")->execute([(int)($_POST['sid'] ?? 0)]);
        aviso('Suscriptor dado de baja.');
    }
    redirigir('newsletter.php');
}

$activos = (int)$pdo->query("SELECT COUNT(*) FROM newsletter WHERE estado = 'activo'")->fetchColumn();
$bajas = (int)$pdo->query("SELECT COUNT(*) FROM newsletter WHERE estado = 'baja'")->fetchColumn();
$subs = $pdo->query("SELECT * FROM newsletter ORDER BY estado, creado DESC LIMIT 1000")->fetchAll();
$envios = $pdo->query("SELECT * FROM newsletter_envios ORDER BY id DESC LIMIT 20")->fetchAll();
$pendientes = (int)$pdo->query("SELECT COUNT(*) FROM newsletter_cola WHERE enviado IS NULL")->fetchColumn();
cabecera('Newsletter', 'newsletter');
?>
<div class="pageHeading"><div><div class="eyebrow">Comunicación</div><h1>Newsletter</h1>
<p class="muted">Se envía automáticamente los días 1 y 15 a las 10:00 con la cartelera. Al suscribirse, cada persona recibe de inmediato la cartelera actual.</p></div></div>

<div class="stats">
  <div class="stat"><b><?= $activos ?></b><small>Suscriptores activos</small></div>
  <div class="stat"><b><?= $bajas ?></b><small>Dados de baja</small></div>
  <div class="stat"><b><?= count($envios) ?></b><small>Envíos realizados</small></div>
  <div class="stat"><b id="pend"><?= $pendientes ?></b><small>Correos en cola</small></div>
</div>

<?php if ($pendientes): ?>
<div class="flash" id="progreso">Enviando… quedan <span id="quedan"><?= $pendientes ?></span>. No cierres esta página.</div>
<script>
(function paso() {
  fetch('newsletter.php?procesar=1', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'csrf=<?= h(csrf()) ?>' })
    .then(function (r) { return r.json(); }).then(function (j) {
      document.getElementById('quedan').textContent = j.quedan; document.getElementById('pend').textContent = j.quedan;
      if (j.quedan > 0) setTimeout(paso, 2000); else { document.getElementById('progreso').textContent = 'Envío terminado.'; setTimeout(function () { location.href = 'newsletter.php'; }, 1500); }
    }).catch(function () { document.getElementById('progreso').textContent = 'Se interrumpió el envío. Recarga la página para continuar.'; });
})();
</script>
<?php endif; ?>

<div class="detalle newsletter-layout">
  <div class="acciones">
    <div class="panel">
      <h2>Próxima cartelera (vista previa)</h2>
      <p class="mini muted">Se arma sola con los eventos y exposiciones <strong>publicados</strong> en el panel. Asunto: «<?= h(news_asunto_cartelera()) ?>»</p>
      <?php $vista = str_replace(['{{SALUDO}}', '{{BAJA}}'], ['Hola ' . h($u['nombre']) . ':', '#'], news_html_cartelera()); ?>
      <iframe title="Vista previa del correo" srcdoc="<?= h($vista) ?>" class="newsletter-preview" sandbox></iframe>
      <details style="margin:10px 0"><summary class="mini" style="cursor:pointer">Ver versión solo texto</summary>
      <pre style="white-space:pre-wrap;background:#f7f7f7;border-radius:7px;padding:14px;font-size:13px;max-height:360px;overflow:auto"><?= h(cartelera_texto()) ?></pre></details>
      <div style="display:flex;gap:8px;flex-wrap:wrap" data-tour="news-envio">
        <form method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="prueba"><button class="btn btnblack" type="submit">Enviarme una prueba</button></form>
        <?php if ($u['rol'] === 'admin'): ?>
        <form method="post" onsubmit="return confirm('¿Enviar la cartelera ahora a <?= $activos ?> suscriptores?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="enviar"><button class="btn btnred" type="submit" <?= $activos ? '' : 'disabled' ?>>Enviar ahora a todos</button></form>
        <?php endif; ?>
      </div>
    </div>
    <div class="panel">
      <h2>Envíos</h2>
      <?php if (!$envios): ?><p class="muted">Aún no hay envíos de cartelera.</p><?php else: ?>
      <div class="tablewrap"><table class="table"><thead><tr><th>Fecha</th><th>Asunto</th><th>Enviados</th><th>Estado</th></tr></thead><tbody>
      <?php foreach ($envios as $e): ?><tr><td class="mini"><?= h(date('d-m-Y H:i', strtotime($e['creado']))) ?></td><td><?= h($e['asunto']) ?></td><td><?= (int)$e['enviados'] ?>/<?= (int)$e['total'] ?><?= $e['fallidos'] ? ' <span class="mini" style="color:#a4000b">(' . (int)$e['fallidos'] . ' fallidos)</span>' : '' ?></td><td><?= $e['estado'] === 'terminado' ? '<span class="status aprobada">Terminado</span>' : '<span class="status pendiente">Enviando</span>' ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </div>
  </div>
  <div class="panel" data-tour="news-subs">
    <h2>Suscriptores</h2>
    <?php if (!$subs): ?><p class="muted">Aún no hay suscriptores. El formulario está al final de cada página del sitio.</p><?php else: ?>
    <ul class="news-subs-list" aria-label="Suscriptores del newsletter">
    <?php foreach ($subs as $s): ?>
      <li class="news-subs-row">
        <div class="news-subs-person">
          <strong><?= h($s['nombre'] ?: 'Sin nombre') ?></strong>
          <span class="news-subs-email"><?= h($s['email']) ?></span>
          <span class="mini muted news-subs-date">Desde <?= h(date('d-m-Y', strtotime($s['creado']))) ?></span>
        </div>
        <div class="news-subs-action">
        <?php if ($s['estado'] === 'activo'): ?>
          <form method="post" onsubmit="return confirm('¿Dar de baja a este suscriptor?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="baja"><input type="hidden" name="sid" value="<?= (int)$s['id'] ?>"><button class="btn btnline" type="submit" aria-label="Dar de baja a <?= h($s['nombre'] ?: $s['email']) ?>">Dar de baja</button></form>
        <?php else: ?><span class="status cancelada">Baja</span><?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
    </ul><?php endif; ?>
  </div>
</div>
<?php pie();
