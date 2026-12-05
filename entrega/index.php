<?php
/* Página para la ORGANIZACIÓN de una actividad: sube afiche, fotos y videos a su carpeta en el centro.
   Acceso con el enlace personal del correo (c + t). Basado en el «Manual de difusión y registro de actividades». */
require __DIR__ . '/../agendar/api/_archivo.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// En los enlaces cortos, el código de la ruta es la única credencial de entrada.
$codigo = (string)($_GET['codigo'] ?? '');
if (preg_match('~^/m/([^/?]+)/?$~', parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', $m)) $codigo = $m[1];
$id = (int)($_REQUEST['c'] ?? 0);
$t = (string)($_REQUEST['t'] ?? '');
$c = $codigo !== '' ? archivo_por_codigo($codigo) : archivo_por_enlace($id, $t);
if ($c) { $id = (int)$c['id']; $t = $c['token']; }
if (!$c) http_response_code(404);
$mensaje = '';

if ($c && $c['estado'] === 'abierta' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'autorizar') {
    $creditos = limpiar((string)($_POST['creditos'] ?? ''), 300);
    if (empty($_POST['autoriza'])) { $mensaje = 'Para subir material necesitamos tu autorización de uso.'; }
    else {
        db()->prepare("UPDATE archivo_carpetas SET autoriza = 1, autoriza_fecha = COALESCE(autoriza_fecha, NOW()), creditos = ? WHERE id = ?")->execute([$creditos, $c['id']]);
        header('Location: ' . archivo_enlace($c) . '#subir', true, 303);
        exit;
    }
}
$archivos = $c ? archivo_lista((int)$c['id']) : [];
$pasada = $c && $c['fecha'] < date('Y-m-d');
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Material de tu actividad · Centro Cultural Primero de Mayo</title>
<!-- Vista previa genérica al compartir: no incluye nombres ni credenciales privadas. -->
<meta property="og:type" content="website">
<meta property="og:title" content="Material de tu actividad · Centro Cultural Primero de Mayo">
<meta property="og:description" content="Comparte las fotografías, videos y otros contenidos de tu actividad.">
<meta property="og:image" content="<?= e(url_base()) ?>/img/entrega-compartir-v2.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:alt" content="Centro Cultural Primero de Mayo">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= e(url_base()) ?>/img/entrega-compartir-v2.jpg">
<link rel="icon" href="/img/logo.webp">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/styles.css?v=<?= (int)@filemtime(__DIR__ . '/../styles.css') ?>">
<style>
.ent{max-width:820px;display:grid;gap:22px}
.ent .panel-r{border:1px solid var(--gris-2);border-top:6px solid var(--rojo);border-radius:var(--radio);padding:26px;display:grid;gap:12px;background:#fff}
.ent h1,.ent h2{font-family:var(--display);text-transform:uppercase;line-height:1}
.ent h1{font-size:clamp(2rem,5vw,3rem)}.ent h2{font-size:1.6rem}
.ent ul{margin:0;padding-left:20px}.ent li{margin:3px 0}
.ent .err{padding:12px 14px;background:#fde2e3;border-left:5px solid var(--rojo);font-weight:600}
.ent .ok{padding:12px 14px;background:#eaf6ee;border-left:5px solid #0f7a3a;font-weight:600}
.ent .dos{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.ent label.chk{display:flex;gap:10px;align-items:flex-start}.ent label.chk input{margin-top:4px;accent-color:var(--rojo);width:18px;height:18px}
.ent input[type=text]{width:100%;padding:11px 12px;border:1px solid #ccc;border-radius:6px;font:inherit}
.zona{border:2px dashed #bbb;border-radius:10px;padding:34px 18px;text-align:center;background:var(--gris);cursor:pointer;transition:border-color .2s,background .2s}
.zona:hover,.zona.sobre{border-color:var(--rojo);background:#fff5f5}
.zona b{display:block;font-family:var(--display);text-transform:uppercase;font-size:1.4rem;margin-bottom:6px}
.cola{display:grid;gap:8px}
.cola .it{display:grid;grid-template-columns:1fr auto;gap:4px 12px;align-items:center;padding:10px 12px;border:1px solid var(--gris-2);border-radius:8px;background:#fff}
.cola .it small{color:var(--texto-suave)}
.cola .barra{grid-column:1/-1;height:6px;background:#eee;border-radius:3px;overflow:hidden}.cola .barra i{display:block;height:100%;width:0;background:var(--rojo);transition:width .2s}
.cola .it.listo .barra i{background:#0f7a3a}.cola .it.error{border-color:var(--rojo)}
.subidos{width:100%;border-collapse:collapse;font-size:.92rem}.subidos td{padding:8px 6px;border-bottom:1px solid #eee}
.subidos button{border:0;background:none;color:var(--rojo);font-weight:700;cursor:pointer;padding:0}
@media(max-width:700px){.ent .dos{grid-template-columns:1fr}}
</style>
</head><body>
<header class="cabecera"><div class="contenedor"><a href="/#/" class="marca"><img src="/img/logo.webp" alt="Logo Centro Cultural Primero de Mayo"><span>Centro Cultural<small>Primero de Mayo</small></span></a></div></header>
<main class="seccion"><div class="contenedor ent">
<?php if (!$c): ?>
  <div class="panel-r"><h1>Enlace no válido</h1><p>El enlace está incompleto o ya no corresponde a una carpeta. Si necesitas ayuda, responde el correo que te enviamos o escríbenos a <a href="mailto:<?= e(REMITENTE) ?>"><?= e(REMITENTE) ?></a>.</p></div>
<?php else: ?>
  <div class="panel-r">
    <p class="migas" style="color:var(--texto-suave)">Carpeta de material · <?= e($c['contacto']) ?><?= $c['organizacion'] ? ' · ' . e($c['organizacion']) : '' ?></p>
    <h1><?= e($c['nombre']) ?></h1>
    <p><strong><?= e(fecha_txt($c['fecha'])) ?></strong> · <?= e(NOMBRE_ESPACIO) ?></p>
    <?php if ($c['estado'] !== 'abierta'): ?><div class="err">Esta carpeta ya está cerrada. Si necesitas enviar algo más, responde nuestro correo.</div><?php endif; ?>
  </div>

  <div class="panel-r">
    <h2>Tu material nos ayuda a llegar a más personas</h2>
    <p><?= $pasada
      ? 'Las fotos y videos de tu actividad nos permiten mostrar lo que pasa en el centro, invitar a nuevas personas y guardar la memoria de lo que hacemos juntos. Siempre mencionaremos a quien los tomó.'
      : 'Con tu afiche podemos difundir la actividad en nuestras redes y llegar a más gente. Después, las fotos y videos nos ayudan a mostrar lo que pasa en el centro y a guardar su memoria.' ?></p>
    <p>Súbelo aquí mismo: es tu carpeta, no necesitas crear un Drive.</p>
  </div>

  <?php if ($c['estado'] === 'abierta'): ?>
  <div class="panel-r" id="subir">
    <h2>Autorización de uso</h2>
    <?php if ($mensaje): ?><div class="err" role="alert"><?= e($mensaje) ?></div><?php endif; ?>
    <form method="post" action="<?= e(archivo_enlace($c)) ?>" style="display:grid;gap:12px">
      <input type="hidden" name="c" value="<?= (int)$c['id'] ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="accion" value="autorizar">
      <label class="chk"><input type="checkbox" name="autoriza" value="1" <?= $c['autoriza'] ? 'checked' : '' ?> required>
        <span>Autorizo al Centro Cultural Primero de Mayo a reutilizar este material en su difusión, archivo histórico y promoción cultural, respetando los créditos de autoría. Declaro contar con los permisos de las personas que aparecen.</span></label>
      <div><label for="cr"><strong>Créditos de fotografía o video</strong> (opcional)</label>
        <input type="text" id="cr" name="creditos" maxlength="300" value="<?= e($c['creditos']) ?>" placeholder="Ej.: Fotos de Ana Pérez"></div>
      <div><button class="btn btn-<?= $c['autoriza'] ? 'borde' : 'rojo' ?>"><?= $c['autoriza'] ? 'Actualizar' : 'Guardar y continuar' ?></button></div>
    </form>

    <?php if ($c['autoriza']): ?>
    <h2 style="margin-top:12px">Subir archivos</h2>
    <label class="zona" id="zona" tabindex="0">
      <b>Arrastra aquí tus archivos</b>o haz clic para elegirlos. Fotos (JPG, PNG, HEIC), videos (MP4, MOV) y PDF, hasta <?= e(archivo_tamano(ARCHIVO_MAX_BYTES)) ?> cada uno.
      <input type="file" id="archivos" multiple hidden accept="image/*,video/*,application/pdf,.heic,.heif,.mov">
    </label>
    <p style="color:var(--texto-suave);font-size:.9rem">Puedes cerrar la página cuando todos los archivos estén en verde. Los videos grandes pueden tardar varios minutos.</p>
    <div class="cola" id="cola" aria-live="polite"></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="panel-r">
    <h2>Archivos recibidos (<?= count($archivos) ?>)</h2>
    <?php if (!$archivos): ?><p style="color:var(--texto-suave)">Aún no hay archivos.</p><?php else: ?>
    <table class="subidos"><tbody>
    <?php foreach ($archivos as $a): $quitable = $c['estado'] === 'abierta' && !$a['medio_id'] && strtotime($a['subido']) > time() - 86400; ?>
      <tr><td><?= e($a['nombre']) ?></td><td style="white-space:nowrap;color:var(--texto-suave)"><?= e(archivo_tamano((int)$a['bytes'])) ?> · <?= e(date('d-m-Y H:i', strtotime($a['subido']))) ?></td>
        <td style="text-align:right"><?php if ($quitable): ?><button type="button" data-quitar="<?= (int)$a['id'] ?>">Quitar</button><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table><?php endif; ?>
  </div>
  <?php if (!$pasada): ?><a href="/difusion/" class="btn btn-negro" style="justify-self:start">Kit de difusión del centro</a><?php endif; ?>
<?php endif; ?>
</div></main>
<?php if ($c): ?>
<script>
(function () {
  var C = <?= (int)$c['id'] ?>, T = <?= json_encode($t) ?>;
  var zona = document.getElementById('zona'), input = document.getElementById('archivos'), cola = document.getElementById('cola');
  function post(datos) {
    var fd = new FormData(); fd.append('c', C); fd.append('t', T);
    Object.keys(datos).forEach(function (k) { fd.append(k, datos[k]); });
    return fetch('/entrega/subir.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Respuesta inválida del servidor.', reintentar: true }; }); });
  }
  function tam(b) { var u = ['B', 'KB', 'MB', 'GB'], i = 0; while (b >= 1024 && i < 3) { b /= 1024; i++; } return (i ? b.toFixed(b < 10 ? 1 : 0) : b) + ' ' + u[i]; }
  function esperar(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  async function subir(file, fila) {
    var barra = fila.querySelector('i'), estado = fila.querySelector('small');
    var ini = await post({ accion: 'iniciar', nombre: file.name, bytes: file.size });
    if (!ini.ok) throw new Error(ini.error);
    var offset = 0, intentos = 0;
    while (offset < file.size) {
      var r;
      try { r = await post({ accion: 'parte', id: ini.id, offset: offset, parte: file.slice(offset, offset + ini.parte) }); }
      catch (e) { r = { ok: false, reintentar: true, error: 'Sin conexión.' }; }
      if (!r.ok) {
        if (r.reintentar && intentos++ < 8) { estado.textContent = 'Conexión inestable, reintentando…'; await esperar(1500 * intentos); continue; }
        throw new Error(r.error);
      }
      intentos = 0; offset = r.recibido;
      var p = Math.round(offset / file.size * 100);
      barra.style.width = p + '%'; estado.textContent = tam(offset) + ' de ' + tam(file.size) + ' · ' + p + '%';
    }
    var fin = await post({ accion: 'terminar', id: ini.id });
    if (!fin.ok) throw new Error(fin.error);
  }

  var pendientes = [], ocupado = false, hubo = false;
  function agregar(files) {
    Array.prototype.forEach.call(files, function (f) {
      var fila = document.createElement('div'); fila.className = 'it';
      fila.innerHTML = '<span></span><small>En espera</small><div class="barra"><i></i></div>';
      fila.firstChild.textContent = f.name + ' (' + tam(f.size) + ')';
      cola.appendChild(fila); pendientes.push([f, fila]);
    });
    siguiente();
  }
  async function siguiente() {
    if (ocupado || !pendientes.length) { if (!ocupado && hubo && !pendientes.length) setTimeout(function () { location.reload(); }, 1500); return; }
    ocupado = true; hubo = true;
    var par = pendientes.shift();
    try { await subir(par[0], par[1]); par[1].classList.add('listo'); par[1].querySelector('small').textContent = 'Listo ✓'; par[1].querySelector('i').style.width = '100%'; }
    catch (e) { par[1].classList.add('error'); par[1].querySelector('small').textContent = e.message || 'No se pudo subir.'; }
    ocupado = false; siguiente();
  }
  window.addEventListener('beforeunload', function (e) { if (ocupado || pendientes.length) { e.preventDefault(); e.returnValue = ''; } });

  if (zona) {
    zona.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
    input.addEventListener('change', function () { agregar(input.files); input.value = ''; });
    ['dragenter', 'dragover'].forEach(function (t) { zona.addEventListener(t, function (e) { e.preventDefault(); zona.classList.add('sobre'); }); });
    ['dragleave', 'drop'].forEach(function (t) { zona.addEventListener(t, function (e) { e.preventDefault(); zona.classList.remove('sobre'); }); });
    zona.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files.length) agregar(e.dataTransfer.files); });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-quitar]'); if (!b) return;
    if (!confirm('¿Quitar este archivo?')) return;
    post({ accion: 'borrar', archivo: b.dataset.quitar }).then(function (r) { if (r.ok) location.reload(); else alert(r.error); });
  });
})();
</script>
<?php endif; ?>
</body></html>
