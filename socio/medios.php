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
    $volver = (string)($_POST['carpeta'] ?? '');
    redirigir('medios.php' . (preg_match('/^(?:[1-9][0-9]*|sin-asignar)$/D', $volver) ? '?abrir=' . rawurlencode($volver) . '&pagina=' . max(1,min(100000,(int)($_POST['pagina'] ?? 1))) . '#carpeta-' . rawurlencode($volver) : ''));
}

// Carpetas virtuales por publicación: no mover archivos ni alterar sus URLs.
$idsExistentes = array_fill_keys(array_map('intval', $pdo->query("SELECT id FROM medios ORDER BY id DESC")->fetchAll(PDO::FETCH_COLUMN)), true);
$totalFotos = count($idsExistentes);
$carpetas = []; $usados = []; $usos = [];
$categorias = ['evento'=>'Agenda y actividades','exposicion'=>'Exposiciones','noticia'=>'Noticias','educacion'=>'Educación'];
foreach ($pdo->query("SELECT id,tipo,titulo,datos,imagen_id,galeria FROM contenidos ORDER BY id DESC") as $pub) {
    $d = json_decode($pub['datos'], true) ?: [];
    $ids = array_values(array_unique(array_filter(array_map('intval', array_merge(
        [$pub['imagen_id'], $d['miniatura_id'] ?? 0, $d['portada_id'] ?? 0, $d['franja_id'] ?? 0], (array)json_decode($pub['galeria'],true), (array)($d['portada_fotos'] ?? [])
    )), fn($mid) => isset($idsExistentes[$mid]))));
    if (!$ids) continue;
    foreach ($ids as $mid) { $usados[$mid] = true; $usos[$mid] = ($usos[$mid] ?? 0) + 1; }
    $fecha = (string)($d['dia'] ?? $d['desde'] ?? $d['fecha'] ?? '');
    $categoria = $pub['tipo'] === 'evento' && $fecha !== '' && $fecha < date('Y-m-d') ? 'Así fue' : ($categorias[$pub['tipo']] ?? 'Publicaciones');
    $carpetas[(string)$pub['id']] = ['nombre'=>$pub['titulo'],'categoria'=>$categoria,'fecha'=>$fecha,'ids'=>$ids];
}
$sinAsignar = array_keys(array_diff_key($idsExistentes,$usados));
if ($sinAsignar) $carpetas['sin-asignar']=['nombre'=>'Fotos sin asignar','categoria'=>'Sin publicación','fecha'=>'','ids'=>$sinAsignar];
// Selector del editor: carpetas sin imágenes y páginas acotadas de miniaturas.
if (isset($_GET['selector'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    $modo = (string)$_GET['selector'];
    $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    if ($modo === 'carpetas') {
        $lista = [];
        foreach ($carpetas as $id => $c) $lista[] = ['id'=>(string)$id,'nombre'=>$c['nombre'],'categoria'=>$c['categoria'],'fecha'=>$c['fecha'],'total'=>count($c['ids'])];
        echo json_encode(['carpetas'=>$lista,'total'=>$totalFotos], $flags);
        exit;
    }
    if ($modo !== 'fotos') { http_response_code(400); echo json_encode(['error'=>'Consulta inválida']); exit; }
    $carpeta = (string)($_GET['carpeta'] ?? 'todas');
    $pagina = max(1, min(100000, (int)($_GET['pagina'] ?? 1)));
    $q = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 150));
    $lote = 24;
    $ids = $carpeta === 'todas' ? null : ($carpetas[$carpeta]['ids'] ?? null);
    if ($carpeta !== 'todas' && $ids === null) { http_response_code(404); echo json_encode(['error'=>'Carpeta no encontrada']); exit; }
    $where = []; $params = [];
    if ($ids !== null) {
        if (!$ids) { echo json_encode(['fotos'=>[],'total'=>0,'pagina'=>1,'paginas'=>1],$flags); exit; }
        $where[] = 'id IN (' . implode(',', array_fill(0,count($ids),'?')) . ')';
        $params = $ids;
    }
    if ($q !== '') { $where[] = '(original LIKE ? OR alt LIKE ?)'; $params[] = '%'.$q.'%'; $params[] = '%'.$q.'%'; }
    $cond = $where ? ' WHERE '.implode(' AND ',$where) : '';
    $st = $pdo->prepare('SELECT COUNT(*) FROM medios'.$cond); $st->execute($params);
    $total = (int)$st->fetchColumn(); $paginas = max(1,(int)ceil($total/$lote)); $pagina = min($pagina,$paginas);
    $offset = ($pagina-1)*$lote;
    $st = $pdo->prepare('SELECT id,miniatura,original,alt,ancho,alto FROM medios'.$cond.' ORDER BY id DESC LIMIT '.$lote.' OFFSET '.$offset);
    $st->execute($params);
    $fotos = array_map(fn($m)=>['id'=>(int)$m['id'],'mini'=>media_url($m['miniatura']),'nombre'=>$m['original'],'alt'=>$m['alt'],'ancho'=>(int)$m['ancho'],'alto'=>(int)$m['alto']],$st->fetchAll());
    echo json_encode(['fotos'=>$fotos,'total'=>$total,'pagina'=>$pagina,'paginas'=>$paginas],$flags);
    exit;
}

const MEDIOS_LOTE = 12;
function medios_lote(PDO $pdo, array $ids, array $usos, string $carpeta, int $pagina): string {
    $lote=array_slice($ids,($pagina-1)*MEDIOS_LOTE,MEDIOS_LOTE);
    if (!$lote) return '';
    $st=$pdo->prepare("SELECT id,archivo,miniatura,original,alt,ancho,alto,bytes FROM medios WHERE id IN (" . implode(',',array_fill(0,count($lote),'?')) . ")");
    $st->execute($lote); $filas=[];
    foreach($st as $m) $filas[(int)$m['id']]=$m;
    ob_start();
    foreach($lote as $mid):
      if (!isset($filas[$mid])) continue;
      $m=$filas[$mid]; $n=$usos[$mid]??0;
    ?>
    <figure class="med-mini">
      <a class="med-preview" href="<?= h(media_url($m['archivo'])) ?>" target="_blank" rel="noopener" aria-label="Ver imagen ampliada: <?= h($m['alt'] ?: $m['original']) ?>">
        <img src="<?= h(media_url($m['miniatura'])) ?>" alt="<?= h($m['alt']) ?>" loading="lazy" decoding="async" width="160" height="120">
      </a>
      <details class="med-opciones"><summary>Detalles</summary>
        <p class="mini muted"><?= (int)$m['ancho'] ?>×<?= (int)$m['alto'] ?> · <?= round($m['bytes']/1024) ?> KB · <?= $n ? "en uso ($n)" : 'sin asignar' ?></p>
        <form method="post" action="medios.php"><?= campo_csrf() ?><input type="hidden" name="accion" value="alt"><input type="hidden" name="mid" value="<?= $mid ?>"><input type="hidden" name="carpeta" value="<?= h($carpeta) ?>"><input type="hidden" name="pagina" value="<?= $pagina ?>">
          <label class="label">Descripción<input class="field" name="alt" maxlength="250" value="<?= h($m['alt']) ?>"></label>
          <button class="btn btnline" type="submit">Guardar</button>
        </form>
        <?php if (!$n && puede_publicar()): ?>
          <form method="post" action="medios.php" onsubmit="return confirm('¿Eliminar esta foto definitivamente?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="borrar"><input type="hidden" name="mid" value="<?= $mid ?>"><input type="hidden" name="carpeta" value="<?= h($carpeta) ?>"><input type="hidden" name="pagina" value="<?= $pagina ?>"><button class="enlace-borrar" type="submit">Eliminar</button></form>
        <?php endif; ?>
      </details>
    </figure>
    <?php endforeach;
    return (string)ob_get_clean();
}
if (isset($_GET['lote'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    $carpeta=(string)($_GET['carpeta']??'');
    $pagina=max(1,min(100000,(int)($_GET['pagina']??1)));
    if (!isset($carpetas[$carpeta])) { http_response_code(404); echo json_encode(['error'=>'Carpeta no encontrada']); exit; }
    $ids=$carpetas[$carpeta]['ids'];
    echo json_encode(['html'=>medios_lote($pdo,$ids,$usos,$carpeta,$pagina),'mostradas'=>min(count($ids),$pagina*MEDIOS_LOTE),'total'=>count($ids)], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$abrir = (string)($_GET['abrir'] ?? '');
$paginaInicial = max(1,min(100000,(int)($_GET['pagina'] ?? 1)));
$maxSubida = ini_get('upload_max_filesize');
cabecera('Biblioteca de fotos', 'medios');
?>
<div class="pageHeading med-heading"><div><div class="eyebrow">Contenido del sitio</div><h1>Biblioteca de fotos</h1>
<p class="muted"><?= $totalFotos ?> fotos · <?= count($carpetas) ?> carpetas.</p></div></div>

<div class="med-tools">
  <div class="med-toolbuttons">
<?php if ($totalFotos): ?>
<details class="med-tool" name="med-herramientas">
  <summary class="btn btnblack">Exportar imágenes</summary>
  <form method="post" action="medios-exportar.php" class="med-toolform">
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

<details class="med-tool" name="med-herramientas" data-tour="med-subir">
  <summary class="btn btnline">+ Subir fotos</summary>
  <form method="post" enctype="multipart/form-data" class="med-toolform"><?= campo_csrf() ?><input type="hidden" name="accion" value="subir">
    <input class="field" type="file" name="fotos[]" accept="image/jpeg,image/png,image/webp" multiple required>
    <input class="field" name="alt" maxlength="250" placeholder="Descripción breve (para accesibilidad), opcional">
    <button class="btn btnred" type="submit">Subir</button>
    <p class="mini muted">JPG, PNG o WEBP · hasta 12 MB cada una (límite del servidor: <?= h($maxSubida) ?>).</p>
  </form>
</details>
  </div>
  <?php if ($carpetas): ?>
  <div class="med-search">
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg>
    <input class="field" id="medBuscar" type="search" aria-label="Buscar carpeta" placeholder="Buscar carpeta…" autocomplete="off">
  </div>
  <?php endif; ?>
</div>
<style>
.med-heading{margin-bottom:14px!important}
.med-heading p{margin-bottom:0}
.med-tools{display:grid;grid-template-columns:1fr minmax(170px,1fr);align-items:start;gap:8px;margin-bottom:14px}
.med-toolbuttons{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;position:relative;align-items:start}
.med-tool{min-width:0;margin:0}
.med-tool>summary{display:flex;width:100%;min-height:42px;justify-content:center;align-items:center;cursor:pointer;white-space:nowrap;list-style:none;padding:8px 10px;font-size:13px}
.med-tool>summary::-webkit-details-marker{display:none}
.med-tool[open]{display:contents}
.med-tool[open]>.med-toolform{grid-column:1/-1;grid-row:2}
.med-toolform{display:grid;gap:8px;padding:12px;border:1px solid var(--edge);background:white;border-radius:8px;min-width:0}
.med-toolform .label,.med-toolform p{margin:0}
.med-toolform .field{min-width:0;max-width:100%;box-sizing:border-box}
.med-search{display:flex;align-items:center;gap:8px;background:white;border:1px solid #cfcfcf;border-radius:7px;padding:0 10px;min-height:42px;color:#777}
.med-search svg{flex-shrink:0}
.med-search .field{border:0;background:transparent;padding:8px 0;min-width:0;font-size:14px}
.med-search:focus-within{border-color:var(--red)}
@media(max-width:759px){.med-tools{grid-template-columns:1fr;gap:8px}.med-heading{margin-bottom:10px!important}}
.med-carpetas{display:grid;gap:8px}
.med-carpeta{border:1px solid var(--edge);border-radius:9px;background:#fff;min-width:0}
.med-carpeta>summary{display:flex;align-items:center;gap:10px;padding:12px 14px;cursor:pointer;list-style:none}
.med-carpeta>summary::-webkit-details-marker{display:none}
.med-carpeta>summary::after{content:'›';font-size:24px;color:#555;line-height:1;transform:rotate(90deg);margin-left:auto}
.med-carpeta[open]>summary::after{transform:rotate(-90deg)}
.med-folder{width:23px;height:23px;flex:0 0 23px;color:#a2731b}
.med-name{flex:1;min-width:0;overflow-wrap:anywhere;font-weight:700;font-size:14px}
.med-name small{display:block;font-weight:400;color:#777;font-size:12px}
.med-count{font-size:12px;color:#666;white-space:nowrap}
.med-cuerpo{padding:12px;border-top:1px solid var(--edge)}
.med-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(105px,1fr));gap:8px;align-items:start}
.med-mini{margin:0;min-width:0}
.med-preview{display:block;background:#eee;border-radius:6px;overflow:hidden}
.med-preview img{display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:cover}
.med-opciones{font-size:12px;margin-top:3px}
.med-opciones>summary{cursor:pointer;color:#555}
.med-opciones .field{padding:6px;font-size:12px}
.med-opciones .btn{font-size:12px;padding:6px;margin-top:5px}
.med-opciones .mini{overflow-wrap:anywhere;margin:5px 0}
.med-mas{display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;margin-top:12px}
.med-carpeta[hidden],.med-mas [hidden]{display:none!important}
@media(max-width:759px){.med-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(min-width:760px){.med-grid{grid-template-columns:repeat(auto-fill,minmax(140px,1fr))}}
</style>
<?php if (!$carpetas): ?><div class="note">Aún no hay fotos.</div><?php else: ?>
<div class="med-carpetas" data-tour="med-carpetas">
<?php foreach($carpetas as $id=>$carp): $id=(string)$id; $abierta=$abrir===$id; $total=count($carp['ids']); $pag=$abierta?min($paginaInicial,(int)ceil($total/MEDIOS_LOTE)):1; $mostradas=$abierta?min($pag*MEDIOS_LOTE,$total):0; ?>
  <details class="med-carpeta" id="carpeta-<?= h($id) ?>" data-carpeta="<?= h($id) ?>" data-pagina="<?= $abierta?$pag:0 ?>" data-total="<?= $total ?>" <?= $abierta?'open':'' ?>>
    <summary>
      <svg class="med-folder" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 7V5a2 2 0 0 1 2-2h5l3 3h6a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>
      <span class="med-name"><?= h($carp['nombre']) ?><small><?= h($carp['categoria']) ?><?= $carp['fecha'] ? ' · '.h($carp['fecha']) : '' ?></small></span>
      <span class="med-count"><?= $total ?> <?= $total===1?'foto':'fotos' ?></span>
    </summary>
    <div class="med-cuerpo">
      <div class="med-grid"><?php if($abierta) echo medios_lote($pdo,$carp['ids'],$usos,$id,$pag); ?></div>
      <div class="med-mas">
        <span class="mini muted med-estado" aria-live="polite"><?= $abierta ? (($pag-1)*MEDIOS_LOTE+1)."–$mostradas de $total fotos" : '' ?></span>
        <button type="button" class="btn btnline med-cargar" <?= $abierta&&$mostradas===$total?'hidden':'' ?>><?= $abierta?'Ver más':'Ver fotos' ?></button>
        <?php if($abierta && $pag>1): ?><a class="mini" href="?abrir=<?= h($id) ?>&pagina=<?= $pag-1 ?>#carpeta-<?= h($id) ?>">Lote anterior</a><?php endif; ?>
        <noscript><a href="?abrir=<?= h($id) ?>&pagina=<?= $abierta?min($pag+1,(int)ceil($total/MEDIOS_LOTE)):1 ?>#carpeta-<?= h($id) ?>">Ver fotos / siguiente lote</a></noscript>
      </div>
    </div>
  </details>
<?php endforeach; ?>
</div>
<p class="note" id="medVacio" hidden>No se encontraron carpetas.</p>
<script src="medios-carpetas.js?v=<?= (int)@filemtime(__DIR__.'/medios-carpetas.js') ?>" defer></script>
<?php endif; ?>
<?php pie();
