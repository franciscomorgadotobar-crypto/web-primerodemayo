<?php
/* Listado de solicitudes de espacios. */
require __DIR__ . '/_base.php';
requiere_login();

$pdo = db();
$filtro = (string)($_GET['estado'] ?? 'abiertas');
$filtros = ['abiertas' => 'Por resolver', 'pendiente' => 'Pendientes', 'info' => 'Esperando respuesta', 'propuesta' => 'Otra fecha propuesta',
            'aprobada' => 'Aprobadas', 'rechazada' => 'Rechazadas', 'cancelada' => 'Canceladas', 'todas' => 'Todas'];
if (!isset($filtros[$filtro])) $filtro = 'abiertas';

$conteo = $pdo->query("SELECT estado, COUNT(*) n FROM agenda_solicitudes GROUP BY estado")->fetchAll(PDO::FETCH_KEY_PAIR);
$proximas = (int)$pdo->query("SELECT COUNT(*) FROM agenda_solicitudes WHERE estado = 'aprobada' AND fecha >= CURDATE()")->fetchColumn();

$where = match ($filtro) {
    'abiertas' => "estado IN ('pendiente','info','propuesta')",
    'todas'    => '1=1',
    default    => 'estado = ' . $pdo->quote($filtro),
};
$orden = in_array($filtro, ['abiertas', 'pendiente', 'info', 'propuesta', 'aprobada'], true) ? 'fecha ASC, id ASC' : 'id DESC';
$filas = $pdo->query("SELECT id, fecha, bloque, prop_fecha, prop_bloque, tipo, nombre, estado, creada,
        (SELECT COUNT(*) FROM agenda_solicitudes s2 WHERE s2.fecha = s.fecha AND ((s2.bloque + 0) & (s.bloque + 0)) <> 0 AND s2.id <> s.id AND s2.estado IN ('pendiente','info','propuesta','aprobada')) AS cruces
    FROM agenda_solicitudes s WHERE {$where} ORDER BY {$orden} LIMIT 300")->fetchAll();

cabecera('Solicitudes de espacios', 'solicitudes');
?>
<div class="pageHeading">
  <div><div class="eyebrow">Gestión</div><h1>Solicitudes de espacios</h1>
  <p class="muted">Lo que llega desde <a href="../agendar/" target="_blank" rel="noopener">culturasanbernardo.cl/agendar</a>. Solo las aprobadas ocupan el horario en la web.</p></div>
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
  <thead><tr><th>N°</th><th>Fecha y horario</th><th>Solicitante</th><th>Tipo</th><th>Estado</th><th>Recibida</th></tr></thead>
  <tbody>
  <?php foreach ($filas as $s): ?>
    <tr>
      <td><a class="fila" href="solicitud.php?id=<?= (int)$s['id'] ?>"><?= (int)$s['id'] ?></a></td>
      <td><a class="fila" href="solicitud.php?id=<?= (int)$s['id'] ?>"><?= h(fecha_txt($s['fecha'])) ?></a><br>
        <span class="mini muted"><?= h(bloque_txt($s['bloque'])) ?></span>
        <?php if ($s['estado'] === 'propuesta' && $s['prop_fecha']): ?><br><span class="mini">Propuesta: <?= h(fecha_txt($s['prop_fecha']) . ', ' . bloque_txt($s['prop_bloque'])) ?></span><?php endif; ?>
        <?php if ($s['cruces'] && in_array($s['estado'], ['pendiente','info','propuesta'], true)): ?><br><span class="mini" style="color:#9b5b00">⚠ <?= (int)$s['cruces'] ?> otra(s) para el mismo horario</span><?php endif; ?>
      </td>
      <td><?= h($s['nombre']) ?></td>
      <td><?= h($s['tipo']) ?></td>
      <td><?= estado_badge($s['estado']) ?></td>
      <td class="mini muted"><?= h(date('d-m-Y H:i', strtotime($s['creada']))) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<div class="solicitudes-fichas" aria-label="Solicitudes de espacios">
<?php foreach ($filas as $s): ?>
  <a class="sol-ficha" href="solicitud.php?id=<?= (int)$s['id'] ?>">
    <div class="sol-ficha-top"><span class="mini muted">#<?= (int)$s['id'] ?> · <?= h($s['tipo']) ?></span><?= estado_badge($s['estado']) ?></div>
    <strong class="sol-ficha-nombre"><?= h($s['nombre']) ?></strong>
    <div class="sol-ficha-fecha"><?= h(fecha_txt($s['fecha'])) ?></div>
    <div class="sol-ficha-horarios"><?php foreach(explode(' · ',bloque_txt($s['bloque'])) as $horario): ?><span><?= h($horario) ?></span><?php endforeach; ?></div>
    <?php if ($s['estado'] === 'propuesta' && $s['prop_fecha']): ?><div class="sol-ficha-propuesta">Propuesta: <?= h(fecha_txt($s['prop_fecha']).' · '.bloque_txt($s['prop_bloque'])) ?></div><?php endif; ?>
    <?php if ($s['cruces'] && in_array($s['estado'], ['pendiente','info','propuesta'], true)): ?><div class="sol-ficha-cruce">⚠ <?= (int)$s['cruces'] ?> otra(s) para el mismo horario</div><?php endif; ?>
    <div class="sol-ficha-pie"><small class="muted">Recibida <?= h(date('d-m-Y H:i',strtotime($s['creada']))) ?></small><strong>Ver solicitud ›</strong></div>
  </a>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php pie();
