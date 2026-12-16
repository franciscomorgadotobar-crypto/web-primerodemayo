<?php
/* Listado de solicitudes de espacios. */
require __DIR__ . '/_base.php';
$u = requiere_login();
require_once __DIR__ . '/_contenidos.php';

$pdo = db();
$filtro = (string)($_GET['estado'] ?? 'abiertas');
$filtros = ['abiertas' => 'Por resolver', 'pendiente' => 'Pendientes', 'info' => 'Esperando respuesta', 'propuesta' => 'Otra fecha propuesta',
            'aprobada' => 'Aprobadas', 'rechazada' => 'Rechazadas', 'cancelada' => 'Canceladas', 'todas' => 'Todas'];
if (!isset($filtros[$filtro])) $filtro = 'abiertas';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    if (!puede('gestionar')) { http_response_code(403); exit('Acceso no autorizado.'); }
    $id = (int)($_POST['id'] ?? 0);
    $volver = !empty($_POST['volver_ficha']) ? "solicitud.php?id={$id}" : 'solicitudes.php?estado=' . rawurlencode($filtro);
    if (($_POST['accion'] ?? '') !== 'visibilidad') { http_response_code(400); exit('Acción no válida.'); }
    $interna = isset($_POST['interna']) ? 1 : 0;
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT interna FROM agenda_solicitudes WHERE id=? AND jornada_de IS NULL FOR UPDATE");
        $st->execute([$id]);
        $anterior = $st->fetchColumn();
        if ($anterior === false) { $pdo->rollBack(); http_response_code(404); exit('Solicitud no encontrada.'); }
        if ((int)$anterior !== $interna) {
            $pdo->prepare("UPDATE agenda_solicitudes SET interna=?, actualizada=NOW() WHERE id=?")->execute([$interna,$id]);
            historial($id, 'nota', $interna ? 'Marcada como evento interno.' : 'Desmarcada como evento interno.', $u['nombre'], (int)$u['id']);
        }
        $retiradas = 0;
        if ($interna) {
            $st = $pdo->prepare("SELECT DISTINCT c.id FROM contenidos c JOIN evento_material em ON em.contenido_id=c.id JOIN archivo_carpetas a ON a.id=em.carpeta_id WHERE a.solicitud_id=? AND c.estado='publicado'");
            $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                $pdo->prepare("UPDATE contenidos SET estado='borrador', actualizado=NOW(), actualizado_por=? WHERE id=? AND estado='publicado'")->execute([$u['id'],$cid]);
                hist_contenido((int)$cid, 'retirado del sitio', 'Solicitud interna N° ' . $id, $u);
                $retiradas++;
            }
        }
        $pdo->commit();
        aviso($interna ? 'Evento interno guardado. Si está aprobado, conserva el horario reservado.' . ($retiradas ? ' Las publicaciones vinculadas quedaron como borrador.' : '') : 'Evento interno desmarcado. Los borradores no se publican automáticamente.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    redirigir($volver);
}

function check_evento_interno(array $s, string $filtro): void {
    $id = (int)$s['id'];
    if (!puede('gestionar')) {
        echo !empty($s['interna']) ? '<span class="mini">✓ Interno</span>' : '<span class="mini muted">No</span>';
        return;
    }
    ?>
    <form method="post" action="solicitudes.php?estado=<?= h($filtro) ?>" style="margin:0">
      <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="visibilidad">
      <label style="display:inline-flex;align-items:center;gap:7px;cursor:pointer;white-space:nowrap;min-height:36px">
        <input type="checkbox" name="interna" value="1" <?= !empty($s['interna']) ? 'checked' : '' ?> aria-label="Evento interno, solicitud N° <?= $id ?>" onchange="this.form.submit()" style="width:20px;height:20px;accent-color:#e3000f">
        <span class="mini">Interno</span>
      </label>
      <noscript><button class="btn btnline" type="submit">Guardar</button></noscript>
    </form>
    <?php
}

$conteo = $pdo->query("SELECT estado, COUNT(*) n FROM agenda_solicitudes WHERE jornada_de IS NULL GROUP BY estado")->fetchAll(PDO::FETCH_KEY_PAIR);
$proximas = (int)$pdo->query("SELECT COUNT(*) FROM agenda_solicitudes s WHERE estado = 'aprobada' AND jornada_de IS NULL AND (fecha >= CURDATE() OR EXISTS (SELECT 1 FROM agenda_solicitudes j WHERE j.jornada_de = s.id AND j.fecha >= CURDATE()))")->fetchColumn();

$where = match ($filtro) {
    'abiertas' => "estado IN ('pendiente','info','propuesta')",
    'todas'    => '1=1',
    default    => 'estado = ' . $pdo->quote($filtro),
};
$orden = in_array($filtro, ['abiertas', 'pendiente', 'info', 'propuesta', 'aprobada'], true) ? 'fecha ASC, id ASC' : 'id DESC';
$filas = $pdo->query("SELECT id, fecha, bloque, prop_fecha, prop_bloque, tipo, nombre, estado, creada, interna,
        (SELECT COUNT(*) FROM agenda_solicitudes s2 WHERE s2.fecha = s.fecha AND ((s2.bloque + 0) & (s.bloque + 0)) <> 0 AND COALESCE(s2.jornada_de,s2.id) <> s.id AND s2.estado IN ('pendiente','info','propuesta','aprobada')) AS cruces,
        (SELECT COUNT(*) FROM agenda_solicitudes j WHERE j.jornada_de = s.id) AS jornadas_adicionales
    FROM agenda_solicitudes s WHERE s.jornada_de IS NULL AND ({$where}) ORDER BY {$orden} LIMIT 300")->fetchAll();

cabecera('Solicitudes de espacios', 'solicitudes');
?>
<div class="pageHeading">
  <div><div class="eyebrow">Gestión</div><h1>Solicitudes de espacios</h1>
  <p class="muted">Lo que llega desde <a href="../agendar/" target="_blank" rel="noopener">culturasanbernardo.cl/agendar</a>. Marca Evento interno para impedir la difusión de publicaciones vinculadas. Las aprobadas, internas o no, ocupan el horario sin mostrar datos de la solicitud.</p></div>
</div>

<div class="stats">
  <div class="stat"><b><?= (int)($conteo['pendiente'] ?? 0) ?></b><small>Pendientes de revisar</small></div>
  <div class="stat"><b><?= (int)($conteo['info'] ?? 0) + (int)($conteo['propuesta'] ?? 0) ?></b><small>Esperando a la persona</small></div>
  <div class="stat"><b><?= $proximas ?></b><small>Aprobadas próximas</small></div>
  <div class="stat"><b><?= array_sum(array_map('intval', $conteo)) ?></b><small>Total recibidas</small></div>
</div>

<nav class="filtros" aria-label="Filtrar por estado">
<?php foreach ($filtros as $k => $t): ?>
  <a href="?estado=<?= h($k) ?>" class="<?= $k === $filtro ? 'on' : '' ?>"><?= h($t) ?></a>
<?php endforeach; ?>
</nav>

<?php if (!$filas): ?>
  <div class="note">No hay solicitudes en esta vista.</div>
<?php else: ?>
<div class="tablewrap solicitudes-tabla"><table class="table">
  <thead><tr><th>N°</th><th>Fecha y horario</th><th>Solicitante</th><th>Tipo</th><th>Estado</th><th>Interno</th><th>Recibida</th></tr></thead>
  <tbody>
  <?php foreach ($filas as $s): ?>
    <tr>
      <td><a class="fila" href="solicitud.php?id=<?= (int)$s['id'] ?>"><?= (int)$s['id'] ?></a></td>
      <td><a class="fila" href="solicitud.php?id=<?= (int)$s['id'] ?>"><?= h(fecha_txt($s['fecha'])) ?><?php if ($s['jornadas_adicionales']): ?> · <?= (int)$s['jornadas_adicionales'] + 1 ?> jornadas<?php endif; ?></a><br>
        <span class="mini muted"><?= h(bloque_txt($s['bloque'])) ?></span>
        <?php if ($s['estado'] === 'propuesta' && $s['prop_fecha']): ?><br><span class="mini">Propuesta: <?= h(fecha_txt($s['prop_fecha']) . ', ' . bloque_txt($s['prop_bloque'])) ?></span><?php endif; ?>
        <?php if ($s['cruces'] && in_array($s['estado'], ['pendiente','info','propuesta'], true)): ?><br><span class="mini" style="color:#9b5b00">⚠ <?= (int)$s['cruces'] ?> otra(s) para el mismo horario</span><?php endif; ?>
      </td>
      <td><?= h($s['nombre']) ?></td>
      <td><?= h($s['tipo']) ?></td>
      <td><?= estado_badge($s['estado']) ?></td>
      <td><?php check_evento_interno($s, $filtro); ?></td>
      <td class="mini muted"><?= h(date('d-m-Y H:i', strtotime($s['creada']))) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<div class="solicitudes-fichas" aria-label="Solicitudes de espacios">
<?php foreach ($filas as $s): ?>
  <div class="sol-ficha">
    <a href="solicitud.php?id=<?= (int)$s['id'] ?>" style="display:grid;gap:6px;color:inherit;text-decoration:none">
    <div class="sol-ficha-top"><span class="mini muted">#<?= (int)$s['id'] ?> · <?= h($s['tipo']) ?></span><?= estado_badge($s['estado']) ?></div>
    <strong class="sol-ficha-nombre"><?= h($s['nombre']) ?></strong>
    <div class="sol-ficha-fecha"><?= h(fecha_txt($s['fecha'])) ?><?php if ($s['jornadas_adicionales']): ?> · <?= (int)$s['jornadas_adicionales'] + 1 ?> jornadas<?php endif; ?></div>
    <div class="sol-ficha-horarios"><?php foreach(explode(' · ',bloque_txt($s['bloque'])) as $horario): ?><span><?= h($horario) ?></span><?php endforeach; ?></div>
    <?php if ($s['estado'] === 'propuesta' && $s['prop_fecha']): ?><div class="sol-ficha-propuesta">Propuesta: <?= h(fecha_txt($s['prop_fecha']).' · '.bloque_txt($s['prop_bloque'])) ?></div><?php endif; ?>
    <?php if ($s['cruces'] && in_array($s['estado'], ['pendiente','info','propuesta'], true)): ?><div class="sol-ficha-cruce">⚠ <?= (int)$s['cruces'] ?> otra(s) para el mismo horario</div><?php endif; ?>
    <div class="sol-ficha-pie"><small class="muted">Recibida <?= h(date('d-m-Y H:i',strtotime($s['creada']))) ?></small><strong>Ver solicitud ›</strong></div>
    </a>
    <?php check_evento_interno($s, $filtro); ?>
  </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php pie();
