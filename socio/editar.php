<?php
/* Crear y editar contenido (evento, exposición, noticia, educación) con fotos y flujo editorial. */
require __DIR__ . '/_base.php';
require __DIR__ . '/_contenidos.php';
$u = requiere_login();
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$c = null;
if ($id) {
    $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ?");
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) { aviso('Ese contenido no existe.', 'error'); redirigir('contenidos.php'); }
}
$tipo = $c['tipo'] ?? (string)($_GET['tipo'] ?? $_POST['tipo'] ?? 'evento');
if (!isset(MODULOS[$tipo])) redirigir('contenidos.php');
$mod = MODULOS[$tipo];
$datos = $c ? (json_decode($c['datos'], true) ?: []) : [];
$galeria = $c ? (json_decode($c['galeria'], true) ?: []) : [];
$publicado = ($c['estado'] ?? '') === 'publicado';
$soloLectura = $publicado && !puede_publicar();
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? 'borrador');

    // Acciones de estado sin edición
    if ($c && in_array($accion, ['despublicar', 'archivar', 'restaurar'], true)) {
        if (!puede_publicar()) { aviso('Tu rol no permite cambiar la publicación.', 'error'); redirigir("editar.php?id={$id}"); }
        $nuevo = ['despublicar' => 'borrador', 'archivar' => 'archivado', 'restaurar' => 'borrador'][$accion];
        $pdo->prepare("UPDATE contenidos SET estado = ?, actualizado = NOW(), actualizado_por = ? WHERE id = ?")->execute([$nuevo, $u['id'], $id]);
        hist_contenido($id, $accion);
        aviso(['despublicar' => 'Retirado del sitio: quedó como borrador.', 'archivar' => 'Archivado: ya no aparece en el sitio.', 'restaurar' => 'Restaurado como borrador.'][$accion]);
        redirigir("editar.php?id={$id}");
    }
    if ($soloLectura) { aviso('Este contenido está publicado: solo un editor o administrador puede modificarlo.', 'error'); redirigir("editar.php?id={$id}"); }

    // Campos
    $titulo = limpiar((string)($_POST['titulo'] ?? ''), 200);
    $cuerpo = limpiar((string)($_POST['cuerpo'] ?? ''), 60000);
    $nuevos = [];
    foreach ($mod['campos'] as $k => [$label, $t]) {
        $v = $_POST['d'][$k] ?? '';
        if ($t === 'check') { $nuevos[$k] = !empty($v); continue; }
        $v = limpiar((string)$v, $t === 'textarea' ? 3000 : 300);
        if ($t === 'date' && $v !== '' && !fecha_valida($v)) { $errores[] = "«{$label}» no es una fecha válida."; $v = ''; }
        if ($t === 'time' && $v !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) { $errores[] = "«{$label}» no es una hora válida."; $v = ''; }
        if ($t === 'select' && $v !== '' && !isset($mod['campos'][$k][3][$v])) $v = '';
        $nuevos[$k] = $v;
    }
    if ($tipo === 'educacion' && $nuevos['ruta'] !== '' && !preg_match('~^(#/[\w-]*|https?://\S+)$~', $nuevos['ruta'])) { $errores[] = 'El enlace debe empezar con #/ o https://'; }
    if ($tipo === 'exposicion' && $nuevos['desde'] && $nuevos['hasta'] && $nuevos['hasta'] < $nuevos['desde']) $errores[] = '«Hasta» no puede ser anterior a «Desde».';
    if ($tipo === 'evento' && $nuevos['hora'] && $nuevos['horaFin'] && $nuevos['horaFin'] <= $nuevos['hora']) $errores[] = 'La hora de término debe ser posterior a la de inicio.';
    if (mb_strlen($titulo) < 3) $errores[] = 'Escribe un título.';

    $destino = match ($accion) { 'publicar' => 'publicado', 'revision' => 'revision', default => ($publicado ? 'publicado' : 'borrador') };
    if ($destino === 'publicado' && !puede_publicar()) $destino = 'revision';
    if ($destino !== 'borrador') {
        foreach ($mod['campos'] as $k => [$label, $t, $req]) if ($req && $t !== 'check' && ($nuevos[$k] ?? '') === '') $errores[] = "Completa «{$label}».";
    }

    // Fotos: principal y galería (existentes elegidas + nuevas subidas)
    $imagenId = (int)($_POST['imagen_id'] ?? 0) ?: null;
    if ($imagenId && !medio($imagenId)) $imagenId = null;
    if (!empty($_FILES['imagen_nueva']['name'])) {
        $r = guardar_imagen($_FILES['imagen_nueva'], $titulo);
        if (is_int($r)) $imagenId = $r; else $errores[] = "Foto principal: {$r}";
    }
    $gal = array_values(array_filter(array_map('intval', explode(',', (string)($_POST['galeria'] ?? ''))), fn($x) => $x && medio($x)));
    if (!empty($_FILES['galeria_nuevas']['name'][0])) {
        foreach ($_FILES['galeria_nuevas']['name'] as $i => $n) {
            if ($n === '') continue;
            $f = ['name' => $n, 'tmp_name' => $_FILES['galeria_nuevas']['tmp_name'][$i], 'error' => $_FILES['galeria_nuevas']['error'][$i], 'size' => $_FILES['galeria_nuevas']['size'][$i]];
            $r = guardar_imagen($f, $titulo);
            if (is_int($r)) $gal[] = $r; else $errores[] = "Galería ({$n}): {$r}";
        }
    }
    $gal = array_slice(array_values(array_unique($gal)), 0, 40);

    if ($errores) {
        // Conserva lo escrito para corregir
        $datos = $nuevos; $galeria = $gal;
        $c = array_merge($c ?? [], ['titulo' => $titulo, 'cuerpo' => $cuerpo, 'imagen_id' => $imagenId, 'estado' => $c['estado'] ?? 'borrador']);
    } else {
        if ($tipo === 'exposicion' && $nuevos['destacada'] && $destino === 'publicado') {
            // Solo una exposición destacada en la portada
            $pdo->prepare("UPDATE contenidos SET datos = JSON_SET(datos, '$.destacada', false) WHERE tipo = 'exposicion' AND id <> ?")->execute([$id]);
        }
        $json = json_encode($nuevos, JSON_UNESCAPED_UNICODE);
        $galJson = json_encode($gal);
        if ($c && $id) {
            $pdo->prepare("UPDATE contenidos SET titulo = ?, datos = ?, cuerpo = ?, imagen_id = ?, galeria = ?, estado = ?, actualizado = NOW(), actualizado_por = ?,
                           publicado = IF(? = 1 AND publicado IS NULL, NOW(), publicado) WHERE id = ?")
                ->execute([$titulo, $json, $cuerpo, $imagenId, $galJson, $destino, $u['id'], (int)($destino === 'publicado'), $id]);
        } else {
            $base = slug_de($titulo); $slug = $base; $n = 2;
            $ex = $pdo->prepare("SELECT COUNT(*) FROM contenidos WHERE tipo = ? AND slug = ?");
            while (true) { $ex->execute([$tipo, $slug]); if (!(int)$ex->fetchColumn()) break; $slug = "{$base}-" . $n++; }
            $orden = (int)$pdo->query("SELECT COALESCE(MAX(orden),0)+1 FROM contenidos WHERE tipo = " . $pdo->quote($tipo))->fetchColumn();
            $pdo->prepare("INSERT INTO contenidos (tipo, slug, titulo, estado, datos, cuerpo, imagen_id, galeria, orden, creado, creado_por, actualizado, actualizado_por, publicado)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW(), ?, IF(? = 1, NOW(), NULL))")
                ->execute([$tipo, $slug, $titulo, $destino, $json, $cuerpo, $imagenId, $galJson, $orden, $u['id'], $u['id'], (int)($destino === 'publicado')]);
            $id = (int)$pdo->lastInsertId();
        }
        hist_contenido($id, $destino === 'publicado' ? 'publicado' : ($destino === 'revision' ? 'enviado a revisión' : 'guardado como borrador'));
        if ($destino === 'revision') {
            enviar_correo(AVISO_EMAIL, "Contenido para revisar: {$titulo}",
                "{$u['nombre']} envió a revisión un(a) {$mod['singular']}: «{$titulo}».\n\nRevísalo y publícalo en: " . url_base() . "/socio/editar.php?id={$id}\n");
        }
        aviso(match ($destino) {
            'publicado' => 'Guardado y publicado: ya se ve en el sitio.',
            'revision' => 'Enviado a revisión. Un editor lo publicará.',
            default => 'Borrador guardado. Aún no se ve en el sitio.',
        });
        redirigir("editar.php?id={$id}");
    }
}

$img = medio((int)($c['imagen_id'] ?? 0));
$hist = [];
if ($id) { $q = $pdo->prepare("SELECT * FROM contenido_historial WHERE contenido_id = ? ORDER BY creada DESC, id DESC LIMIT 30"); $q->execute([$id]); $hist = $q->fetchAll(); }
$slugActual = (string)($c['slug'] ?? '');
$urlPublica = match ($tipo) { 'evento' => "../#/actividad/{$slugActual}", 'exposicion' => "../#/exposicion/{$slugActual}", 'noticia' => "../#/noticia/{$slugActual}", default => '../#/educacion' };

cabecera(($id ? 'Editar ' : 'Nuevo: ') . $mod['singular'], "mod-{$tipo}");
?>
<p class="mini"><a href="contenidos.php?tipo=<?= h($tipo) ?>">← <?= h($mod['nombre']) ?></a></p>
<div class="pageHeading">
  <div><div class="eyebrow"><?= h($mod['nombre']) ?></div><h1><?= $id ? h($c['titulo']) : h($mod['nuevo']) ?></h1>
  <?php if ($id): ?><p class="muted"><?= badge_contenido($c['estado']) ?> <?php if ($publicado): ?>· <a href="<?= h($urlPublica) ?>" target="_blank" rel="noopener">Ver en el sitio ↗</a><?php endif; ?></p><?php endif; ?></div>
</div>
<?php if ($errores): ?><div class="flash error" role="alert"><?= implode('<br>', array_map('h', $errores)) ?></div><?php endif; ?>
<?php if ($soloLectura): ?><div class="note" style="margin-bottom:16px">Este contenido está publicado. Tu rol puede verlo, pero solo un editor o administrador puede modificarlo.</div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="detalle" id="formEditar">
  <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tipo" value="<?= h($tipo) ?>">
  <fieldset class="acciones" <?= $soloLectura ? 'disabled' : '' ?> style="border:0;padding:0;margin:0;min-width:0">
    <div class="panel">
      <label class="label" for="titulo">Título *</label>
      <input class="field" id="titulo" name="titulo" required maxlength="200" value="<?= h($c['titulo'] ?? '') ?>">
      <div class="dos">
      <?php foreach ($mod['campos'] as $k => $def): [$label, $t, $req] = $def; $v = $datos[$k] ?? ''; $ancho = in_array($t, ['textarea', 'check'], true); ?>
        <div <?= $ancho ? 'style="grid-column:1/-1"' : '' ?>>
        <?php if ($t === 'check'): ?>
          <label class="check"><input type="checkbox" name="d[<?= $k ?>]" value="1" <?= $v ? 'checked' : '' ?>> <?= h($label) ?></label>
        <?php else: ?>
          <label class="label" for="f_<?= $k ?>"><?= h($label) ?><?= $req ? ' *' : '' ?></label>
          <?php if ($t === 'textarea'): ?><textarea class="field" id="f_<?= $k ?>" name="d[<?= $k ?>]" rows="3"><?= h($v) ?></textarea>
          <?php elseif ($t === 'select'): ?><select class="field" id="f_<?= $k ?>" name="d[<?= $k ?>]"><option value="">Selecciona…</option><?php foreach ($def[3] as $ok => $ot): ?><option value="<?= h($ok) ?>" <?= $ok === $v ? 'selected' : '' ?>><?= h($ot) ?></option><?php endforeach; ?></select>
          <?php else: ?><input class="field" id="f_<?= $k ?>" name="d[<?= $k ?>]" type="<?= $t ?>" value="<?= h($v) ?>"><?php endif; ?>
        <?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
      <label class="label" for="cuerpo">Texto completo (página de detalle)</label>
      <textarea class="field" id="cuerpo" name="cuerpo" rows="10" placeholder="Deja una línea en blanco entre párrafos."><?= h($c['cuerpo'] ?? '') ?></textarea>
    </div>

    <div class="panel" data-tour="ed-fotos">
      <h2>Fotos</h2>
      <label class="label">Foto principal</label>
      <input type="hidden" name="imagen_id" id="imagen_id" value="<?= (int)($c['imagen_id'] ?? 0) ?: '' ?>">
      <div class="foto-principal" id="fotoPrincipal"><?php if ($img): ?><img src="<?= h(media_url($img['miniatura'])) ?>" alt=""><?php else: ?><span class="muted mini">Sin foto principal</span><?php endif; ?></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
        <button type="button" class="btn btnline" data-elegir="principal">Elegir de la biblioteca</button>
        <label class="btn btnline">Subir nueva<input type="file" name="imagen_nueva" accept="image/jpeg,image/png,image/webp" hidden data-previa="fotoPrincipal"></label>
        <button type="button" class="btn btnline" id="quitarPrincipal">Quitar</button>
      </div>
      <label class="label" style="margin-top:22px">Galería (fotos del evento, registro, etc.)</label>
      <input type="hidden" name="galeria" id="galeria" value="<?= h(implode(',', $galeria)) ?>">
      <div class="galeria-edit" id="galeriaEdit">
        <?php foreach ($galeria as $gid): $gm = medio((int)$gid); if (!$gm) continue; ?>
          <figure data-id="<?= (int)$gid ?>"><img src="<?= h(media_url($gm['miniatura'])) ?>" alt=""><button type="button" aria-label="Quitar foto">×</button></figure>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
        <button type="button" class="btn btnline" data-elegir="galeria">Agregar desde la biblioteca</button>
        <label class="btn btnline">Subir fotos<input type="file" name="galeria_nuevas[]" accept="image/jpeg,image/png,image/webp" multiple hidden data-previa="galeriaNuevas"></label>
      </div>
      <p class="mini muted" id="galeriaNuevas"></p>
      <p class="mini muted">JPG, PNG o WEBP hasta 12 MB. Se reducen automáticamente para que la web cargue rápido.</p>
    </div>
  </fieldset>

  <div class="acciones">
    <div class="panel" data-tour="ed-publicar">
      <h2>Publicación</h2>
      <?php if (!$soloLectura): ?>
        <div style="display:grid;gap:8px">
        <?php if (puede_publicar()): ?>
          <button class="btn btnred" name="accion" value="publicar"><?= $publicado ? 'Guardar cambios (publicado)' : 'Guardar y publicar' ?></button>
          <?php if (!$publicado): ?><button class="btn btnline" name="accion" value="borrador">Guardar borrador</button><?php endif; ?>
        <?php else: ?>
          <button class="btn btnblack" name="accion" value="revision">Enviar a revisión</button>
          <button class="btn btnline" name="accion" value="borrador">Guardar borrador</button>
        <?php endif; ?>
        </div>
        <p class="mini muted" style="margin-top:10px"><?= puede_publicar() ? 'Al publicar, el cambio se ve en el sitio de inmediato.' : 'Tu rol crea borradores y los envía a revisión; un editor los publica.' ?></p>
      <?php endif; ?>
      <?php if ($id && puede_publicar()): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:14px;border-top:1px solid #eee">
          <?php if ($publicado): ?><button class="btn btnline" name="accion" value="despublicar" formnovalidate onclick="return confirm('¿Retirar del sitio?')">Retirar del sitio</button><?php endif; ?>
          <?php if ($c['estado'] !== 'archivado'): ?><button class="btn btnline" name="accion" value="archivar" formnovalidate onclick="return confirm('¿Archivar? Dejará de verse en el sitio.')">Archivar</button>
          <?php else: ?><button class="btn btnline" name="accion" value="restaurar" formnovalidate>Restaurar</button><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="panel">
      <h3>Vista previa de la tarjeta</h3>
      <div class="previa-tarjeta" id="previa">
        <div class="pv-img" id="pvImg"><?php if ($img): ?><img src="<?= h(media_url($img['miniatura'])) ?>" alt=""><?php endif; ?></div>
        <div class="pv-cuerpo"><span class="pv-tipo" id="pvTipo"></span><b id="pvTitulo"></b><p id="pvDesc"></p></div>
      </div>
    </div>

    <?php if ($hist): ?>
    <div class="panel">
      <h3>Historial</h3>
      <ul class="timeline">
        <?php foreach ($hist as $e): ?><li class="estado"><strong><?= h(ucfirst($e['accion'])) ?></strong><small><?= h($e['autor']) ?> · <?= h(date('d-m-Y H:i', strtotime($e['creada']))) ?></small></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
</form>

<!-- Selector de la biblioteca -->
<div class="selector" id="selector" hidden>
  <div class="selector-caja" role="dialog" aria-modal="true" aria-labelledby="selTitulo">
    <div class="selector-cab"><h2 id="selTitulo">Biblioteca de fotos</h2><button type="button" class="btn btnline" id="selCerrar">Cerrar</button></div>
    <div class="selector-grid" id="selGrid"><p class="muted">Cargando…</p></div>
  </div>
</div>
<script>
(function () {
  var $ = function (s) { return document.querySelector(s); };
  var modo = null;
  // Vista previa en vivo
  function previa() {
    $('#pvTitulo').textContent = $('#titulo').value || 'Título';
    var t = document.getElementById('f_tipo'), s = document.getElementById('f_sub');
    $('#pvTipo').textContent = (t && t.value) || <?= json_encode(ucfirst($mod['singular'])) ?>;
    var d = document.getElementById('f_desc') || document.getElementById('f_bajada');
    $('#pvDesc').textContent = (s && s.value) || (d && d.value) || '';
  }
  document.getElementById('formEditar').addEventListener('input', previa); previa();

  // Galería: quitar
  function syncGal() { $('#galeria').value = Array.prototype.map.call(document.querySelectorAll('#galeriaEdit figure'), function (f) { return f.dataset.id; }).join(','); }
  $('#galeriaEdit').addEventListener('click', function (e) { if (e.target.tagName === 'BUTTON') { e.target.parentNode.remove(); syncGal(); } });
  $('#quitarPrincipal').addEventListener('click', function () { $('#imagen_id').value = ''; $('#fotoPrincipal').innerHTML = '<span class="muted mini">Sin foto principal</span>'; $('#pvImg').innerHTML = ''; });

  // Previsualizar archivos nuevos
  document.querySelectorAll('input[type=file][data-previa]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      if (inp.dataset.previa === 'fotoPrincipal' && inp.files[0]) {
        var url = URL.createObjectURL(inp.files[0]);
        $('#fotoPrincipal').innerHTML = '<img src="' + url + '" alt="">'; $('#pvImg').innerHTML = '<img src="' + url + '" alt="">';
        $('#imagen_id').value = '';
      } else { $('#galeriaNuevas').textContent = inp.files.length ? inp.files.length + ' foto(s) nuevas se subirán al guardar.' : ''; }
    });
  });

  // Selector de biblioteca
  function abrir(m) {
    modo = m; $('#selector').hidden = false;
    fetch('medios.php?json=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (lista) {
      $('#selGrid').innerHTML = lista.length ? lista.map(function (x) {
        return '<button type="button" data-id="' + x.id + '" data-mini="' + x.mini + '"><img src="' + x.mini + '" alt="' + (x.alt || '').replace(/"/g, '&quot;') + '" loading="lazy"></button>';
      }).join('') : '<p class="muted">Aún no hay fotos. Súbelas desde «Subir nueva» o en Biblioteca.</p>';
    });
  }
  document.querySelectorAll('[data-elegir]').forEach(function (b) { b.addEventListener('click', function () { abrir(b.dataset.elegir); }); });
  $('#selCerrar').addEventListener('click', function () { $('#selector').hidden = true; });
  $('#selGrid').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    if (modo === 'principal') {
      $('#imagen_id').value = b.dataset.id;
      $('#fotoPrincipal').innerHTML = '<img src="' + b.dataset.mini + '" alt="">'; $('#pvImg').innerHTML = '<img src="' + b.dataset.mini + '" alt="">';
      $('#selector').hidden = true;
    } else {
      if (!document.querySelector('#galeriaEdit figure[data-id="' + b.dataset.id + '"]')) {
        $('#galeriaEdit').insertAdjacentHTML('beforeend', '<figure data-id="' + b.dataset.id + '"><img src="' + b.dataset.mini + '" alt=""><button type="button" aria-label="Quitar foto">×</button></figure>');
        syncGal();
      }
      b.style.outline = '3px solid #e3000f';
    }
  });
})();
</script>
<?php pie();
