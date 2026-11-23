<?php
/* Archivo de actividades: carpetas donde cada organización sube su material con un enlace personal.
   Ver: todos los roles. Crear carpetas y enviar enlaces: administrador y editor. */
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
$u = requiere_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    if (!puede('gestionar')) { aviso('Tu rol no permite crear carpetas.', 'error'); redirigir('archivo.php'); }
    $nombre = limpiar((string)($_POST['nombre'] ?? ''), 200);
    $fecha = (string)($_POST['fecha'] ?? '');
    $contacto = limpiar((string)($_POST['contacto'] ?? ''), 120);
    $email = mb_strtolower(limpiar((string)($_POST['email'] ?? ''), 160));
    $org = limpiar((string)($_POST['organizacion'] ?? ''), 160);
    if (mb_strlen($nombre) < 3 || !fecha_valida($fecha) || mb_strlen($contacto) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        aviso('Revisa nombre de la actividad, fecha, contacto y correo.', 'error'); redirigir('archivo.php');
    }
    $c = archivo_crear($nombre, $fecha, $contacto, $email, $org, null, (int)$u['id']);
    $enviado = !empty($_POST['enviar']) && archivo_enviar_enlace($c);
    aviso('Carpeta creada.' . (!empty($_POST['enviar']) ? ($enviado ? " Enviamos el enlace a {$email}." : ' No se pudo enviar el correo: copia el enlace desde la ficha.') : ''), !empty($_POST['enviar']) && !$enviado ? 'error' : 'ok');
    redirigir("carpeta.php?id={$c['id']}");
}

$filtro = (string)($_GET['f'] ?? 'proximas');
$filtros = ['proximas' => 'Próximas', 'sin' => 'Pasadas sin material', 'con' => 'Con material', 'todas' => 'Todas'];
if (!isset($filtros[$filtro])) $filtro = 'proximas';
$q = trim((string)($_GET['q'] ?? ''));
$where = match ($filtro) {
    'proximas' => "c.fecha >= CURDATE()",
    'sin' => "c.fecha < CURDATE() AND n = 0",
    'con' => "n > 0",
    default => '1=1',
};
$vals = [];
if ($q !== '') { $where .= " AND (c.nombre LIKE ? OR c.organizacion LIKE ? OR c.contacto LIKE ?)"; $vals = ["%{$q}%", "%{$q}%", "%{$q}%"]; }
$st = $pdo->prepare("SELECT * FROM (SELECT c.*, (SELECT COUNT(*) FROM archivo_archivos a WHERE a.carpeta_id = c.id) n,
        (SELECT COALESCE(SUM(bytes),0) FROM archivo_archivos a WHERE a.carpeta_id = c.id) peso FROM archivo_carpetas c) c
    WHERE {$where} ORDER BY " . ($filtro === 'proximas' ? 'c.fecha ASC' : 'c.fecha DESC') . ", c.id DESC LIMIT 300");
$st->execute($vals);
$filas = $st->fetchAll();
$tot = $pdo->query("SELECT COUNT(*) carpetas, (SELECT COUNT(*) FROM archivo_archivos) archivos, (SELECT COALESCE(SUM(bytes),0) FROM archivo_archivos) peso,
    (SELECT COUNT(*) FROM archivo_carpetas c WHERE fecha < CURDATE() AND NOT EXISTS (SELECT 1 FROM archivo_archivos a WHERE a.carpeta_id = c.id)) pendientes FROM archivo_carpetas")->fetch();

cabecera('Archivo de actividades', 'archivo');
?>
<div class="pageHeading"><div><div class="eyebrow">Gestión</div><h1>Archivo de actividades</h1>
<p class="muted">Cada actividad tiene una carpeta privada. La organización sube su afiche, fotos y videos con su enlace personal; aquí se conservan como archivo del centro.</p></div></div>

<div class="stats">
  <div class="stat"><b><?= (int)$tot['carpetas'] ?></b><small>Carpetas</small></div>
  <div class="stat"><b><?= (int)$tot['archivos'] ?></b><small>Archivos recibidos</small></div>
  <div class="stat"><b><?= h(archivo_tamano((int)$tot['peso'])) ?></b><small>Espacio usado</small></div>
  <div class="stat"><b><?= (int)$tot['pendientes'] ?></b><small>Realizadas sin material</small></div>
</div>

<form class="filtros" method="get" role="search">
  <?php foreach ($filtros as $k => $t): ?><a href="?f=<?= h($k) ?>" class="<?= $k === $filtro ? 'on' : '' ?>"><?= h($t) ?></a><?php endforeach; ?>
  <input type="hidden" name="f" value="<?= h($filtro) ?>">
  <input class="field" name="q" value="<?= h($q) ?>" placeholder="Buscar…" style="max-width:220px;padding:6px 10px" aria-label="Buscar">
</form>

<?php if (!$filas): ?><div class="note" style="margin-bottom:22px">No hay carpetas en esta vista.</div><?php else: ?>
<div class="tablewrap" style="margin-bottom:24px"><table class="table">
<thead><tr><th>Fecha</th><th>Actividad</th><th>Organización</th><th>Material</th><th>Autorización</th></tr></thead><tbody>
<?php foreach ($filas as $c): ?>
<tr>
  <td class="mini"><?= h(date('d-m-Y', strtotime($c['fecha']))) ?></td>
  <td><a class="fila" href="carpeta.php?id=<?= (int)$c['id'] ?>"><?= h($c['nombre']) ?></a><?= $c['estado'] === 'cerrada' ? ' <span class="status cancelada">Cerrada</span>' : '' ?></td>
  <td><?= h($c['organizacion'] ?: $c['contacto']) ?></td>
  <td><?= (int)$c['n'] ? '<span class="status aprobada">' . (int)$c['n'] . ' archivo' . ((int)$c['n'] === 1 ? '' : 's') . '</span> <span class="mini muted">' . h(archivo_tamano((int)$c['peso'])) . '</span>' : ($c['fecha'] < date('Y-m-d') ? '<span class="status pendiente">Sin material</span>' : '<span class="mini muted">Aún nada</span>') ?></td>
  <td class="mini"><?= $c['autoriza'] ? '✔ ' . h(date('d-m-Y', strtotime($c['autoriza_fecha']))) : '<span class="muted">—</span>' ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

<?php if (puede('gestionar')): ?>
<div class="panel" style="max-width:720px" data-tour="arch-crear">
  <h2>Nueva carpeta</h2>
  <p class="mini muted">Para actividades que no llegaron por «Solicitar un espacio» (esas reciben su carpeta al aprobarse). La persona recibe un correo con el kit de difusión y el enlace para subir su material.</p>
  <form method="post"><?= campo_csrf() ?>
    <div class="dos">
      <div style="grid-column:1/-1"><label class="label" for="an">Nombre de la actividad</label><input class="field" id="an" name="nombre" required maxlength="200"></div>
      <div><label class="label" for="af">Fecha de la actividad</label><input class="field" id="af" name="fecha" type="date" required></div>
      <div><label class="label" for="ao">Organización (opcional)</label><input class="field" id="ao" name="organizacion" maxlength="160"></div>
      <div><label class="label" for="ac">Persona de contacto</label><input class="field" id="ac" name="contacto" required maxlength="120"></div>
      <div><label class="label" for="ae">Correo</label><input class="field" id="ae" name="email" type="email" required maxlength="160"></div>
    </div>
    <label class="check"><input type="checkbox" name="enviar" value="1" checked> Enviar ahora el correo con el kit de difusión y el enlace</label>
    <button class="btn btnred btnblock" type="submit">Crear carpeta</button>
  </form>
</div>
<?php endif; ?>
<?php pie();
