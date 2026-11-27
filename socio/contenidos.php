<?php
/* Listado de un módulo de contenido (eventos, exposiciones, noticias, educación). */
require __DIR__ . '/_base.php';
require __DIR__ . '/_contenidos.php';
requiere_login();
$pdo = db();

$tipo = (string)($_GET['tipo'] ?? 'evento');
if (!isset(MODULOS[$tipo])) $tipo = 'evento';
$mod = MODULOS[$tipo];
$asiFue = $tipo === 'evento' && ($_GET['vista'] ?? '') === 'asi-fue';
$vistaQuery = $asiFue ? '&vista=asi-fue' : '';
if ($asiFue) {
    $mod['nombre'] = 'Así fue';
    $mod['nuevo'] = 'Nueva actividad realizada';
    $mod['singular'] = 'actividad realizada';
}
$filtro = (string)($_GET['estado'] ?? 'activos');
$filtros = ['activos' => 'Activos', 'publicado' => 'Publicados', 'revision' => 'En revisión', 'borrador' => 'Borradores', 'archivado' => 'Archivados', 'todos' => 'Todos'];
if (!isset($filtros[$filtro])) $filtro = 'activos';
$q = trim((string)($_GET['q'] ?? ''));

$where = ['tipo = ?'];
$vals = [$tipo];
// La misma fecha local que usa el sitio público: hoy todavía pertenece a Agenda.
if ($tipo === 'evento') {
    $dia = "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(datos,'$.dia')), 'null'), '')";
    $where[] = $asiFue ? "({$dia} <> '' AND {$dia} < ?)" : "({$dia} = '' OR {$dia} >= ?)";
    $vals[] = date('Y-m-d');
}
$whereConteo = $where;
$valsConteo = $vals;
if ($filtro === 'activos') $where[] = "estado <> 'archivado'";
elseif ($filtro !== 'todos') { $where[] = 'estado = ?'; $vals[] = $filtro; }
if ($q !== '') { $where[] = '(titulo LIKE ? OR datos LIKE ?)'; $vals[] = "%{$q}%"; $vals[] = "%{$q}%"; }
$st = $pdo->prepare("SELECT * FROM contenidos WHERE " . implode(' AND ', $where) . " ORDER BY FIELD(estado,'revision','borrador','publicado','archivado'), {$mod['orden']}, id DESC LIMIT 500");
$st->execute($vals);
$filas = $st->fetchAll();
$conteo = $pdo->prepare("SELECT estado, COUNT(*) FROM contenidos WHERE " . implode(' AND ', $whereConteo) . " GROUP BY estado");
$conteo->execute($valsConteo);
$conteo = $conteo->fetchAll(PDO::FETCH_KEY_PAIR);

cabecera($mod['nombre'], $asiFue ? 'mod-asi-fue' : "mod-{$tipo}");
?>
<div class="pageHeading">
  <div><div class="eyebrow">Contenido del sitio</div><h1><?= h($mod['nombre']) ?></h1>
  <p class="muted"><?= (int)($conteo['publicado'] ?? 0) ?> publicados · <?= (int)($conteo['revision'] ?? 0) ?> en revisión · <?= (int)($conteo['borrador'] ?? 0) ?> borradores</p></div>
  <a class="btn btnred" href="editar.php?tipo=<?= h($tipo . $vistaQuery) ?>">+ <?= h($mod['nuevo']) ?></a>
</div>

<?php if ($asiFue): ?>
  <p class="note">Registro de actividades de fechas anteriores. Edita su reseña, fotos y galería; los cambios publicados se reflejan en la web. Puedes ocultarlas de la portada sin retirarlas del sitio.</p>
<?php endif; ?>
<form class="filtros" method="get" role="search">
  <?php if ($asiFue): ?><input type="hidden" name="vista" value="asi-fue"><?php endif; ?>
  <input type="hidden" name="tipo" value="<?= h($tipo) ?>">
  <?php foreach ($filtros as $k => $t): ?><a href="?tipo=<?= h($tipo . $vistaQuery) ?>&amp;estado=<?= h($k) ?><?= $q !== '' ? '&amp;q=' . h(rawurlencode($q)) : '' ?>" class="<?= $k === $filtro ? 'on' : '' ?>"><?= h($t) ?></a><?php endforeach; ?>
  <input class="field" name="q" value="<?= h($q) ?>" placeholder="Buscar…" style="max-width:220px;padding:6px 10px" aria-label="Buscar">
</form>

<?php if (!$filas): ?>
  <div class="note">No hay contenido en esta vista. <a href="editar.php?tipo=<?= h($tipo . $vistaQuery) ?>">Crear <?= h($mod['singular']) ?></a>.</div>
<?php else: ?>
<div class="tablewrap"><table class="table">
<thead><tr><th style="width:84px">Foto</th><th>Título</th><?php if ($mod['fecha']): ?><th>Fecha</th><?php endif; ?><th>Estado</th><th>Actualizado</th></tr></thead><tbody>
<?php foreach ($filas as $c): $d = json_decode($c['datos'], true) ?: []; $m = medio((int)$c['imagen_id']); ?>
<tr>
  <td><?php if ($m): ?><img src="<?= h(media_url($m['miniatura'])) ?>" alt="" style="width:72px;height:48px;object-fit:cover;border-radius:5px"><?php else: ?><span class="mini muted">Sin foto</span><?php endif; ?></td>
  <td><a class="fila" href="editar.php?id=<?= (int)$c['id'] ?><?= h($vistaQuery) ?>"><?= h($c['titulo']) ?></a>
    <br><span class="mini muted"><?= h($d['tipo'] ?? $d['sub'] ?? $d['bajada'] ?? '') ?></span></td>
  <?php if ($mod['fecha']): ?><td class="mini"><?= !empty($d[$mod['fecha']]) ? h(date('d-m-Y', strtotime($d[$mod['fecha']]))) : '—' ?><?= $tipo === 'exposicion' && !empty($d['hasta']) ? '<br>al ' . h(date('d-m-Y', strtotime($d['hasta']))) : '' ?></td><?php endif; ?>
  <td><?= badge_contenido($c['estado']) ?><?= !empty($d['destacada']) ? ' <span class="status info">Portada</span>' : '' ?><?php if ($asiFue && $c['estado'] === 'publicado'): ?><br><span class="mini muted"><?= !empty($d['ocultar_asifue']) ? 'Fuera de portada' : 'Disponible en portada' ?></span><?php endif; ?></td>
  <td class="mini muted"><?= h(date('d-m-Y H:i', strtotime($c['actualizado']))) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php pie();
