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
    if (($_POST['accion'] ?? '') === 'enviar_enlace') {
        $c = archivo_carpeta((int)($_POST['id'] ?? 0));
        $volver = 'archivo.php?' . http_build_query(['f' => (string)($_GET['f'] ?? 'todas'), 'q' => (string)($_GET['q'] ?? '')]);
        if (!$c || $c['estado'] !== 'abierta') { aviso('La carpeta no existe o está cerrada. Ábrela antes de enviar el enlace.', 'error'); redirigir($volver); }
        if (!filter_var($c['email'], FILTER_VALIDATE_EMAIL)) { aviso('Agrega un correo válido en la ficha o copia el enlace.', 'error'); redirigir($volver); }
        $enviado = archivo_enviar_enlace($c);
        aviso($enviado ? 'Correo enviado a ' . $c['email'] . ' con el enlace y el kit de difusión.' : 'No se pudo enviar el correo. Puedes copiar el enlace y compartirlo manualmente.', $enviado ? 'ok' : 'error');
        redirigir($volver);
    }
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

$filtro = (string)($_GET['f'] ?? 'todas');
$filtros = ['todas' => 'Todas', 'proximas' => 'Próximas', 'sin' => 'Realizadas sin material', 'con' => 'Con material'];
if (!isset($filtros[$filtro])) $filtro = 'todas';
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
<style>
@media(max-width:760px){
.archivo-listado{border:0;background:transparent;overflow:visible}
.archivo-listado .table,.archivo-listado tbody,.archivo-listado tr,.archivo-listado td{display:block;width:100%;min-width:0;white-space:normal}
.archivo-listado thead{display:none}
.archivo-listado tbody tr{padding:12px;margin-bottom:12px;border:1px solid var(--edge);border-radius:9px;background:#fff}
.archivo-listado td{padding:5px 0;border:0;overflow-wrap:anywhere}
.archivo-listado td:nth-child(2){font-size:16px;font-weight:700}
.archivo-listado td:nth-child(5)::before{content:'Autorización: ';font-weight:600}
.archivo-listado td:last-child{padding-top:10px;border-top:1px solid var(--edge);margin-top:5px}
.archivo-listado td:last-child .btn{font-size:13px}
}
</style>
<div class="pageHeading"><div><div class="eyebrow">Gestión</div><h1>Archivo de actividades</h1>
<p class="muted" data-tour="arch-explicacion">Una vez aprobada una actividad, se envía al encargado un enlace para compartir y descargar material. El Centro Cultural pone a disposición sus logos y recursos de difusión, y el encargado sube el flyer, fotografías, videos y otros archivos de la actividad.</p></div>
<?php if (puede('gestionar')): ?><a class="btn btnred" href="#nueva-carpeta" onclick="document.getElementById('nueva-carpeta').open=true">+ Nueva carpeta</a><?php endif; ?></div>
<section class="panel" style="margin-bottom:20px">

  <ol style="padding-left:22px;margin:12px 0">
    <li><b>Prepara la carpeta:</b> se crea automáticamente al aprobar una solicitud de espacio, o puedes crearla manualmente para otras actividades.</li>
    <li><b>Comparte el enlace:</b> usa «Enviar / reenviar enlace» para mandarlo al correo del contacto o «Copiar enlace» para compartirlo por WhatsApp u otro medio.</li>
    <li><b>Revisa el material:</b> abre la carpeta, descarga los archivos o pasa las fotos autorizadas a la Biblioteca para utilizarlas en una publicación.</li>
  </ol>
  <p class="mini muted">Este archivo es privado: recibir material no lo publica automáticamente en Agenda ni en Así fue. Comparte el enlace solo con las personas responsables de la actividad.</p>
</section>

<div class="stats">
  <div class="stat"><b><?= (int)$tot['carpetas'] ?></b><small>Actividades con carpeta</small></div>
  <div class="stat"><b><?= (int)$tot['archivos'] ?></b><small>Archivos recibidos</small></div>
  <div class="stat"><b><?= h(archivo_tamano((int)$tot['peso'])) ?></b><small>Espacio usado</small></div>
  <div class="stat"><b><?= (int)$tot['pendientes'] ?></b><small>Realizadas sin material</small></div>
</div>

<form class="filtros" method="get" role="search">
  <?php foreach ($filtros as $k => $t): ?><a href="?<?= h(http_build_query(['f'=>$k,'q'=>$q])) ?>" class="<?= $k === $filtro ? 'on' : '' ?>"><?= h($t) ?></a><?php endforeach; ?>
  <input type="hidden" name="f" value="<?= h($filtro) ?>">
  <input class="field" name="q" value="<?= h($q) ?>" placeholder="Buscar…" style="max-width:220px;padding:6px 10px" aria-label="Buscar"><button class="btn btnline" type="submit">Buscar</button>
</form>

<?php if (!$filas): ?><div class="note" style="margin-bottom:22px">No hay actividades que coincidan con este filtro. Selecciona «Todas» para ver el archivo completo.</div><?php else: ?>
<div class="tablewrap archivo-listado" style="margin-bottom:24px"><table class="table">
<thead><tr><th>Fecha</th><th>Actividad</th><th>Organización</th><th>Material</th><th>Autorización</th><th>Acciones</th></tr></thead><tbody>
<?php foreach ($filas as $c): ?>
<tr>
  <td class="mini"><?= h(date('d-m-Y', strtotime($c['fecha']))) ?></td>
  <td><a class="fila" href="carpeta.php?id=<?= (int)$c['id'] ?>"><?= h($c['nombre']) ?></a><?= $c['estado'] === 'cerrada' ? ' <span class="status cancelada">Cerrada</span>' : '' ?></td>
  <td><?= h($c['organizacion'] ?: $c['contacto']) ?></td>
  <td><?= (int)$c['n'] ? '<span class="status aprobada">' . (int)$c['n'] . ' archivo' . ((int)$c['n'] === 1 ? '' : 's') . '</span> <span class="mini muted">' . h(archivo_tamano((int)$c['peso'])) . '</span>' : ($c['fecha'] < date('Y-m-d') ? '<span class="status pendiente">Sin material</span>' : '<span class="mini muted">Aún nada</span>') ?></td>
  <td class="mini"><?= $c['autoriza'] ? '✔ ' . h(date('d-m-Y', strtotime($c['autoriza_fecha']))) : '<span class="muted">Pendiente</span>' ?></td>
  <td><div style="display:flex;flex-wrap:wrap;gap:6px;min-width:160px">
    <a class="btn btnline" href="carpeta.php?id=<?= (int)$c['id'] ?>">Ver material</a>
    <?php if (puede('gestionar') && $c['estado'] === 'abierta'): ?>
      <button class="btn btnline" type="button" data-copiar-enlace="<?= h(archivo_enlace($c)) ?>">Copiar enlace</button>
      <form method="post" onsubmit="return confirm('¿Enviar el enlace de carga y el kit de difusión al contacto de esta actividad?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="enviar_enlace"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btnred" type="submit">Enviar / reenviar enlace</button></form>
    <?php elseif (puede('gestionar')): ?><span class="mini muted">Abre la carpeta para volver a enviar su enlace.</span><?php endif; ?>
  </div></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

<?php if (puede('gestionar')): ?>
<details class="panel" id="nueva-carpeta" style="max-width:720px" data-tour="arch-crear">
  <summary style="cursor:pointer;font-weight:700">Nueva carpeta de actividad</summary>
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
</details>
<?php endif; ?>
<script src="archivo-enlace.js" defer></script>
<?php pie();
