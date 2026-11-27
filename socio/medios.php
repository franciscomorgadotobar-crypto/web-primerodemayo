<?php
/* Biblioteca de fotos: subir varias, editar texto alternativo, borrar las que no se usan.
   ?json=1 entrega la lista para el selector del editor. */
require __DIR__ . '/_base.php';
require __DIR__ . '/_contenidos.php';
$u = requiere_login();
$pdo = db();

if (isset($_GET['json'])) {
    $lista = $pdo->query("SELECT id, miniatura, alt FROM medios ORDER BY id DESC LIMIT 400")->fetchAll();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_map(fn($m) => ['id' => (int)$m['id'], 'mini' => media_url($m['miniatura']), 'alt' => $m['alt']], $lista), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? '');
    if ($accion === 'subir') {
        $ok = 0; $err = [];
        foreach ($_FILES['fotos']['name'] ?? [] as $i => $n) {
            if ($n === '') continue;
            $r = guardar_imagen(['name' => $n, 'tmp_name' => $_FILES['fotos']['tmp_name'][$i], 'error' => $_FILES['fotos']['error'][$i], 'size' => $_FILES['fotos']['size'][$i]], (string)($_POST['alt'] ?? ''));
            if (is_int($r)) $ok++; else $err[] = "{$n}: {$r}";
        }
        if ($err) aviso(($ok ? "{$ok} foto(s) subidas. " : '') . 'Problemas: ' . implode(' · ', $err), 'error');
        else aviso($ok ? "{$ok} foto(s) subidas." : 'No elegiste fotos.', $ok ? 'ok' : 'error');
    } elseif ($accion === 'alt') {
        $pdo->prepare("UPDATE medios SET alt = ? WHERE id = ?")->execute([limpiar((string)($_POST['alt'] ?? ''), 250), (int)($_POST['mid'] ?? 0)]);
        aviso('Descripción guardada.');
    } elseif ($accion === 'borrar') {
        $mid = (int)($_POST['mid'] ?? 0);
        $m = medio($mid);
        if (!puede_publicar()) aviso('Solo un editor o administrador puede borrar fotos.', 'error');
        elseif (!$m) aviso('La foto no existe.', 'error');
        elseif (usos_medio($mid)) aviso('Esa foto se está usando en un contenido. Quítala de ahí antes de borrarla.', 'error');
        else {
            foreach ([$m['archivo'], $m['miniatura']] as $a) { $ruta = media_dir() . '/' . $a; if (is_file($ruta) && str_starts_with(realpath($ruta), realpath(media_dir()))) @unlink($ruta); }
            $pdo->prepare("DELETE FROM medios WHERE id = ?")->execute([$mid]);
            aviso('Foto eliminada.');
        }
    }
    redirigir('medios.php');
}

$lista = $pdo->query("SELECT * FROM medios ORDER BY id DESC LIMIT 400")->fetchAll();
$totalFotos = (int)$pdo->query("SELECT COUNT(*) FROM medios")->fetchColumn();
$maxSubida = ini_get('upload_max_filesize');
cabecera('Biblioteca de fotos', 'medios');
?>
<div class="pageHeading"><div><div class="eyebrow">Contenido del sitio</div><h1>Biblioteca de fotos</h1>
<p class="muted"><?= $totalFotos ?> fotos. Se reducen a <?= MEDIA_LADO_MAX ?> px y se convierten para cargar rápido.<?= $totalFotos > count($lista) ? ' Se muestran las últimas ' . count($lista) . '.' : '' ?></p></div></div>

<?php if ($totalFotos): ?>
<details class="panel" style="margin-bottom:22px">
  <summary class="btn btnblack" style="cursor:pointer">Exportar imágenes</summary>
  <form method="post" action="medios-exportar.php" style="display:grid;gap:10px;max-width:640px;margin-top:16px">
    <?= campo_csrf() ?>
    <label class="label" for="expAlcance">Imágenes a exportar</label>
    <select class="field" id="expAlcance" name="alcance">
      <option value="todas">Toda la biblioteca (<?= $totalFotos ?> fotos)</option>
      <option value="evento">Actividades (incluye Así fue)</option>
      <option value="exposicion">Exposiciones</option>
      <option value="noticia">Noticias</option>
      <option value="educacion">Educación</option>
      <option value="sin-usar">Fotos sin asignar</option>
    </select>
    <label class="label" for="expModo">Organización del ZIP</label>
    <select class="field" id="expModo" name="modo">
      <option value="carpetas">Carpetas por categoría y publicación</option>
      <option value="plano">Todas juntas, sin carpetas</option>
    </select>
    <p class="mini muted">Exporta las imágenes de la biblioteca en su tamaño almacenado, no las miniaturas. La opción sin carpetas evita repetir imágenes. Incluye borradores y fotos sin asignar cuando corresponda.</p>
    <button class="btn btnred" type="submit">Descargar ZIP</button>
  </form>
</details>
<?php endif; ?>

<div class="panel" style="margin-bottom:22px" data-tour="med-subir">
  <h2>Subir fotos</h2>
  <form method="post" enctype="multipart/form-data" style="display:grid;gap:10px;max-width:640px"><?= campo_csrf() ?><input type="hidden" name="accion" value="subir">
    <input class="field" type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp" multiple required>
    <input class="field" name="alt" maxlength="250" placeholder="Descripción breve (para accesibilidad), opcional">
    <button class="btn btnred" type="submit">Subir</button>
    <p class="mini muted">JPG, PNG o WEBP · hasta 12 MB cada una (límite del servidor: <?= h($maxSubida) ?>).</p>
  </form>
</div>

<?php if (!$lista): ?><div class="note">Aún no hay fotos.</div><?php else: ?>
<div class="biblioteca">
<?php foreach ($lista as $m): $usos = usos_medio((int)$m['id']); ?>
  <figure>
    <a href="<?= h(media_url($m['archivo'])) ?>" target="_blank" rel="noopener"><img src="<?= h(media_url($m['miniatura'])) ?>" alt="<?= h($m['alt']) ?>" loading="lazy"></a>
    <figcaption>
      <span class="mini muted"><?= (int)$m['ancho'] ?>×<?= (int)$m['alto'] ?> · <?= round($m['bytes'] / 1024) ?> KB · <?= $usos ? "en uso ({$usos})" : 'sin usar' ?></span>
      <form method="post" style="display:flex;gap:4px;margin-top:6px"><?= campo_csrf() ?><input type="hidden" name="accion" value="alt"><input type="hidden" name="mid" value="<?= (int)$m['id'] ?>">
        <input class="field" name="alt" value="<?= h($m['alt']) ?>" placeholder="Descripción" style="padding:5px 7px;font-size:12px" aria-label="Descripción de la foto">
        <button class="btn btnline" style="padding:5px 8px" type="submit">OK</button></form>
      <?php if (!$usos && puede_publicar()): ?>
      <form method="post" onsubmit="return confirm('¿Eliminar esta foto definitivamente?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="borrar"><input type="hidden" name="mid" value="<?= (int)$m['id'] ?>">
        <button class="enlace-borrar" type="submit">Eliminar</button></form>
      <?php endif; ?>
    </figcaption>
  </figure>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php pie();
