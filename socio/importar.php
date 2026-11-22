<?php
/* Importa el histórico de Instagram (paquete preparado en /importar/instagram-2026) como EVENTOS en BORRADOR.
   Solo administradores. Es idempotente: si un evento ya existe (mismo título), no lo duplica. */
require __DIR__ . '/_base.php';
require __DIR__ . '/_contenidos.php';
$u = requiere_login();
if ($u['rol'] !== 'admin') { aviso('Solo administradores.', 'error'); redirigir('solicitudes.php'); }
$pdo = db();

$dirPaquete = dirname(__DIR__) . '/importar/instagram-2026';
$items = is_file("{$dirPaquete}/import.json") ? (json_decode((string)file_get_contents("{$dirPaquete}/import.json"), true) ?: []) : [];
$existe = $pdo->prepare("SELECT id FROM contenidos WHERE tipo = 'evento' AND titulo = ?");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $items) {
    verificar_csrf();
    $creados = 0; $fotos = 0;
    asegurar_htaccess_media();
    foreach ($items as $i => $e) {
        $existe->execute([$e['titulo']]);
        if ($existe->fetchColumn()) continue;
        $ids = [];
        foreach ($e['fotos'] as $f) {
            if (!preg_match('/^[a-f0-9]{16}\.webp$/', $f['archivo']) || !preg_match('/^[a-f0-9]{16}-mini\.webp$/', $f['mini'])) continue;
            $sub = substr($e['dia'], 0, 4) . '/' . substr($e['dia'], 5, 2);
            $dir = media_dir() . "/{$sub}";
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            if (!@copy("{$dirPaquete}/fotos/{$f['archivo']}", "{$dir}/{$f['archivo']}") || !@copy("{$dirPaquete}/fotos/{$f['mini']}", "{$dir}/{$f['mini']}")) continue;
            $pdo->prepare("INSERT INTO medios (archivo, miniatura, original, ancho, alto, bytes, alt, subido_por, creado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())")
                ->execute(["{$sub}/{$f['archivo']}", "{$sub}/{$f['mini']}", 'instagram/' . $f['archivo'], (int)$f['ancho'], (int)$f['alto'], (int)filesize("{$dir}/{$f['archivo']}"), mb_substr($e['titulo'], 0, 250), $u['id']]);
            $ids[] = (int)$pdo->lastInsertId();
            $fotos++;
        }
        $datos = ['tipo' => $e['tipo'], 'cat' => $e['cat'], 'dia' => $e['dia'], 'hora' => $e['hora'], 'horaFin' => '', 'lugar' => $e['lugar'], 'desc' => $e['desc']];
        $base = slug_de($e['titulo']); $slug = $base; $n = 2;
        $ex = $pdo->prepare("SELECT COUNT(*) FROM contenidos WHERE tipo = 'evento' AND slug = ?");
        while (true) { $ex->execute([$slug]); if (!(int)$ex->fetchColumn()) break; $slug = "{$base}-" . $n++; }
        $pdo->prepare("INSERT INTO contenidos (tipo, slug, titulo, estado, datos, cuerpo, imagen_id, galeria, orden, creado, creado_por, actualizado, actualizado_por)
                       VALUES ('evento', ?, ?, 'borrador', ?, ?, ?, ?, 0, NOW(), ?, NOW(), ?)")
            ->execute([$slug, $e['titulo'], json_encode($datos, JSON_UNESCAPED_UNICODE), $e['cuerpo'], $ids[0] ?? null, json_encode(array_slice($ids, 1)), $u['id'], $u['id']]);
        hist_contenido((int)$pdo->lastInsertId(), 'importado desde Instagram (borrador)');
        $creados++;
    }
    aviso("Importación lista: {$creados} eventos en borrador y {$fotos} fotos. Revísalos y publícalos desde Agenda y actividades.");
    redirigir('contenidos.php?tipo=evento&estado=borrador');
}

cabecera('Importar Instagram', 'importar');
?>
<div class="pageHeading"><div><div class="eyebrow">Contenido del sitio</div><h1>Importar histórico de Instagram</h1>
<p class="muted">Se crean como <strong>eventos en borrador</strong>: no se ven en el sitio hasta que los publiques.</p></div></div>
<?php if (!$items): ?>
  <div class="note">No hay un paquete de importación en el servidor.</div>
<?php else: ?>
<div class="tablewrap" style="margin-bottom:18px"><table class="table">
<thead><tr><th>Fecha</th><th>Título</th><th>Etiqueta</th><th>Fotos</th><th>Estado</th></tr></thead><tbody>
<?php foreach ($items as $e): $existe->execute([$e['titulo']]); $ya = (bool)$existe->fetchColumn(); ?>
<tr><td class="mini"><?= h(date('d-m-Y', strtotime($e['dia']))) ?><?= $e['hora'] ? ' ' . h($e['hora']) : '' ?></td><td><strong><?= h($e['titulo']) ?></strong><br><span class="mini muted"><?= h($e['desc']) ?></span></td>
<td><?= h($e['tipo']) ?></td><td><?= count($e['fotos']) ?></td><td><?= $ya ? '<span class="status aprobada">Ya importado</span>' : '<span class="status">Por importar</span>' ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<form method="post"><?= campo_csrf() ?><button class="btn btnred" type="submit">Importar como borradores</button></form>
<?php endif; ?>
<?php pie();
