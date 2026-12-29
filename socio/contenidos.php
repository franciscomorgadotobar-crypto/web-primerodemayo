<?php
/* Listado de un módulo de contenido (eventos, exposiciones, noticias, educación). */
require __DIR__ . '/_base.php';
require __DIR__ . '/_contenidos.php';
requiere_login();
header('Cache-Control: private, no-store');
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
if (puede_publicar()) $filtros['papelera']='Papelera';
if (!isset($filtros[$filtro])) $filtro = 'activos';
$q = trim((string)($_GET['q'] ?? ''));
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['accion'] ?? '')==='descartar_copia') {
    verificar_csrf();
    $token=(string)($_POST['token'] ?? '');
    if (contenido_token_copia($token)) {
        $pdo->prepare("UPDATE contenido_autoguardados SET consumido=1,campos='{}',medios='[]',actualizado=NOW() WHERE usuario_id=? AND token=?")->execute([usuario()['id'],$token]);
        $_SESSION['copia_descartada']=$token;
        aviso('Copia descartada. La publicación guardada no cambió.');
    }
    redirigir('contenidos.php?tipo='.$tipo.$vistaQuery.'#copias');
}
$descartada=$_SESSION['copia_descartada'] ?? ''; unset($_SESSION['copia_descartada']);


$where = ['tipo = ?'];
$vals = [$tipo];
// La misma fecha local que usa el sitio público: hoy todavía pertenece a Agenda.
if ($tipo === 'evento') {
    $dia = "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(datos,'$.dia')), 'null'), '')";
    $where[] = $asiFue ? "({$dia} <> '' AND {$dia} < ?)" : "({$dia} = '' OR {$dia} >= ?)";
    $vals[] = date('Y-m-d');
}
$whereConteo = array_merge($where,['eliminado_en IS NULL']);
$valsConteo = $vals;
if ($filtro === 'papelera') $where[]='eliminado_en IS NOT NULL';
else $where[]='eliminado_en IS NULL';
if ($filtro === 'activos') $where[] = "estado <> 'archivado'";
elseif (!in_array($filtro,['todos','papelera'],true)) { $where[] = 'estado = ?'; $vals[] = $filtro; }
if ($q !== '') { $where[] = '(titulo LIKE ? OR datos LIKE ?)'; $vals[] = "%{$q}%"; $vals[] = "%{$q}%"; }
$st = $pdo->prepare("SELECT * FROM contenidos WHERE " . implode(' AND ', $where) . " ORDER BY FIELD(estado,'revision','borrador','publicado','archivado'), {$mod['orden']}, id DESC LIMIT 500");
$st->execute($vals);
$filas = $st->fetchAll();
$conteo = $pdo->prepare("SELECT estado, COUNT(*) FROM contenidos WHERE " . implode(' AND ', $whereConteo) . " GROUP BY estado");
$conteo->execute($valsConteo);
$conteo = $conteo->fetchAll(PDO::FETCH_KEY_PAIR);


// Una reserva aprobada no es por sí sola una publicación. Mostrar las pendientes
// de difusión en la Agenda y permitir crear un único borrador vinculado.
$pendientesDifusion = [];
if ($tipo === 'evento' && !$asiFue) {
    require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
    require_once dirname(__DIR__) . '/agendar/api/_jornadas.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verificar_csrf();
        if (!puede_publicar() || ($_POST['accion'] ?? '') !== 'preparar_publicacion') {
            http_response_code(403); exit('Acceso no autorizado.');
        }
        $sid = (int)($_POST['solicitud_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM agenda_solicitudes WHERE id = ? AND jornada_de IS NULL FOR UPDATE");
            $st->execute([$sid]);
            $s = $st->fetch();
            if (!$s || $s['estado'] !== 'aprobada' || !empty($s['interna'])) throw new DomainException('Solo se puede preparar una publicación desde una solicitud aprobada no interna.');
            $st = $pdo->prepare("SELECT co.id FROM archivo_carpetas a JOIN evento_material em ON em.carpeta_id=a.id JOIN contenidos co ON co.id=em.contenido_id AND co.tipo='evento' WHERE a.solicitud_id=? LIMIT 1");
            $st->execute([$sid]);
            $cid = (int)$st->fetchColumn();
            if (!$cid) {
                $jornadas = jornadas_de($pdo, $s);
                $futuras = array_values(array_filter($jornadas, fn($j) => $j['fecha'] >= date('Y-m-d')));
                if (($jornadas && !$futuras) || (!$jornadas && $s['fecha'] < date('Y-m-d'))) throw new DomainException('La solicitud no tiene jornadas futuras.');
                $j = $futuras[0] ?? null;
                $fecha = $j['fecha'] ?? $s['fecha'];
                // No se copian nombre, teléfono, correo ni motivo: pueden contener datos privados.
                $etiqueta = limpiar((string)$s['tipo'], 60);
                $titulo = limpiar((string)($_POST['titulo'] ?? ''), 200);
                if (mb_strlen($titulo) < 3) throw new DomainException('Indica el título público de la actividad.');
                $datos = ['tipo' => $etiqueta, 'cat' => 'actividades', 'dia' => $fecha,
                    'hora' => $j ? substr($j['inicio'], 0, 5) : '',
                    'horaFin' => $j ? substr($j['fin'], 0, 5) : '',
                    'lugar' => 'Centro Cultural Primero de Mayo', 'desc' => '',
                    'externa' => false, 'ocultar_asifue' => false];
                $cuerpo = $jornadas ? "Fechas y horarios:\n" . jornadas_texto($jornadas) : '';
                $st = $pdo->prepare("SELECT id FROM archivo_carpetas WHERE solicitud_id=? ORDER BY id DESC LIMIT 1");
                $st->execute([$sid]);
                $carpetaId = (int)$st->fetchColumn();
                if (!$carpetaId) $carpetaId = (int)archivo_para_solicitud($s)['id'];
                $cid = guardar_contenido_editorial($pdo, 'evento', $titulo, $cuerpo, $datos, null, [], 'borrador', usuario());
                $pdo->prepare("INSERT INTO evento_material (carpeta_id, contenido_id) VALUES (?, ?)")->execute([$carpetaId, $cid]);
            }
            $pdo->commit();
            aviso('Ficha vinculada a la solicitud. Revisa el resumen y las fechas antes de publicar.');
            redirigir('editar.php?id=' . $cid);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Preparar publicación: ' . $e->getMessage());
            aviso($e instanceof DomainException ? $e->getMessage() : 'No se pudo preparar la publicación.', 'error');
            redirigir('contenidos.php?tipo=evento');
        }
    }
    if (in_array($filtro, ['activos','todos'], true)) {
        $sql = "SELECT s.id,s.tipo,s.motivo,s.fecha,s.hora_inicio,s.hora_fin,s.bloque,
                (SELECT MIN(j.fecha) FROM agenda_solicitudes j WHERE (j.id=s.id OR j.jornada_de=s.id) AND j.estado='aprobada' AND j.fecha>=?) proxima,
                (SELECT COUNT(*) FROM agenda_solicitudes j WHERE j.id=s.id OR j.jornada_de=s.id) n
                FROM agenda_solicitudes s WHERE s.jornada_de IS NULL AND s.estado='aprobada' AND s.interna=0
                AND NOT EXISTS (SELECT 1 FROM archivo_carpetas a JOIN evento_material em ON em.carpeta_id=a.id JOIN contenidos co ON co.id=em.contenido_id AND co.tipo='evento' WHERE a.solicitud_id=s.id)
                AND EXISTS (SELECT 1 FROM agenda_solicitudes j WHERE (j.id=s.id OR j.jornada_de=s.id) AND j.estado='aprobada' AND j.fecha>=?)";
        $params = [date('Y-m-d'), date('Y-m-d')];
        if ($q !== '') { $sql .= " AND (s.tipo LIKE ? OR s.motivo LIKE ?)"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; }
        $st = $pdo->prepare($sql . " ORDER BY proxima, s.id LIMIT 500");
        $st->execute($params);
        $pendientesDifusion = $st->fetchAll();
    }
}

$qCopias=$pdo->prepare("SELECT token,campos,actualizado,contenido_id,UNIX_TIMESTAMP(actualizado)*1000 AS fecha_ms FROM contenido_autoguardados WHERE usuario_id=? AND tipo=? AND consumido=0 ORDER BY actualizado DESC LIMIT 50");
$qCopias->execute([usuario()['id'],$tipo]); $copias=$qCopias->fetchAll();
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

<div class="panel" id="copias" style="margin-bottom:16px" data-usuario="<?= (int)usuario()['id'] ?>" data-tipo="<?= h($tipo) ?>" data-descartada="<?= h($descartada) ?>">
  <h2>Mis copias recuperables</h2>
  <?php if (!$copias): ?><p class="mini muted">No tienes cambios respaldados pendientes en esta sección.</p><?php endif; ?>
  <?php foreach ($copias as $copia): $p=json_decode($copia['campos'],true) ?: []; ?>
  <div style="padding:8px 0;border-bottom:1px solid #eee"><strong><?= h(($p['titulo'] ?? '') ?: 'Sin título') ?></strong>
    <span class="mini muted"> · <?= h(date('d-m-Y H:i',strtotime($copia['actualizado']))) ?></span>
    <a class="btn btnline" data-fecha="<?= (int)$copia['fecha_ms'] ?>" href="editar.php?recuperar=<?= h($copia['token']) ?>" onclick="return confirm('¿Abrir la copia para revisión? No se publicará nada.')">Recuperar</a>
    <form method="post" style="display:inline" onsubmit="return confirm('¿Descartar únicamente esta copia? La publicación guardada no se modifica.')"><?= campo_csrf() ?><input type="hidden" name="token" value="<?= h($copia['token']) ?>"><button class="btn btnline" name="accion" value="descartar_copia">Descartar copia</button></form></div>
  <?php endforeach; ?>
  <div id="copiasDispositivo"></div>
</div>
<script src="autoguardado-lista.js?v=<?= (int)@filemtime(__DIR__.'/autoguardado-lista.js') ?>"></script>
<?php if ($filtro==='papelera'): ?><p class="note">Las publicaciones de la papelera no aparecen en el sitio. Abre una para recuperarla como borrador.</p><?php endif; ?>
<?php if ($pendientesDifusion): ?>
  <div class="panel" style="margin-bottom:18px">
    <h2>Reservas aprobadas sin publicación (<?= count($pendientesDifusion) ?>)</h2>
    <p class="mini muted">El horario está reservado. Prepara la ficha para que la actividad pueda aparecer en la web. Las solicitudes internas no se incluyen.</p>
    <div class="tablewrap"><table class="table">
    <thead><tr><th>Actividad solicitada</th><th>Próxima fecha</th><th>Publicación</th></tr></thead><tbody>
    <?php foreach ($pendientesDifusion as $s): ?>
      <tr>
        <td><a class="fila" href="solicitud.php?id=<?= (int)$s['id'] ?>"><?= h($s['tipo']) ?> · Solicitud N° <?= (int)$s['id'] ?></a>
          <br><span class="mini muted"><?= h(mb_strimwidth($s['motivo'], 0, 220, '…')) ?></span></td>
        <td><?= h(date('d-m-Y', strtotime($s['proxima']))) ?><br><span class="mini muted"><?= (int)$s['n'] ?> jornada(s)</span></td>
        <td><span class="status pendiente">Sin publicación</span>
        <?php if (puede_publicar()): ?>
          <form method="post" style="margin-top:8px">
            <?= campo_csrf() ?><input type="hidden" name="accion" value="preparar_publicacion"><input type="hidden" name="solicitud_id" value="<?= (int)$s['id'] ?>">
            <label class="mini">Título público <input name="titulo" class="field" required minlength="3" maxlength="200" placeholder="Nombre de la actividad"></label>
            <button class="btn btnline" type="submit" style="margin-top:6px">Preparar publicación</button>
          </form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </div>
<?php endif; ?>

<?php if (!$filas): ?>
  <div class="note"><?= $pendientesDifusion ? 'Todavía no hay fichas editoriales para esta vista.' : 'No hay contenido en esta vista.' ?> <a href="editar.php?tipo=<?= h($tipo . $vistaQuery) ?>">Crear <?= h($mod['singular']) ?></a>.</div>
<?php else: ?>
<div class="tablewrap"><table class="table">
<thead><tr><th style="width:84px">Foto</th><th>Título</th><?php if ($mod['fecha']): ?><th>Fecha</th><?php endif; ?><th>Estado</th><th>Actualizado</th></tr></thead><tbody>
<?php foreach ($filas as $c): $d = json_decode($c['datos'], true) ?: []; $m = medio((int)$c['imagen_id']); ?>
<tr>
  <td><?php if ($m): ?><img src="<?= h(media_url($m['miniatura'])) ?>" alt="" style="width:72px;height:48px;object-fit:cover;border-radius:5px"><?php else: ?><span class="mini muted">Sin foto</span><?php endif; ?></td>
  <td><a class="fila" href="editar.php?id=<?= (int)$c['id'] ?><?= h($vistaQuery) ?>"><?= h($c['titulo']) ?></a>
    <br><span class="mini muted"><?= h($d['tipo'] ?? $d['sub'] ?? $d['bajada'] ?? '') ?></span>
    <?php if ($tipo === 'evento' && $filtro !== 'papelera' && puede_publicar()): ?>
      <form method="post" action="editar.php" data-titulo="<?= h($c['titulo']) ?>"
            onsubmit="return confirm('¿Enviar «' + this.dataset.titulo + '» a la papelera? Se retirará del sitio y podrás recuperarlo como borrador. La reserva del espacio se conserva.')">
        <?= campo_csrf() ?>
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <input type="hidden" name="accion" value="eliminar">
        <input type="hidden" name="version_guardada" value="<?= h($c['actualizado']) ?>">
        <input type="hidden" name="version_edicion" value="<?= h(contenido_version_token($c)) ?>">
        <?php if ($asiFue): ?><input type="hidden" name="vista" value="asi-fue"><?php endif; ?>
        <button type="submit" class="btn btnline" style="color:var(--red);margin-top:6px">Eliminar evento</button>
      </form>
    <?php endif; ?>
  </td>
  <?php if ($mod['fecha']): ?><td class="mini"><?= !empty($d[$mod['fecha']]) ? h(date('d-m-Y', strtotime($d[$mod['fecha']]))) : '—' ?><?= $tipo === 'exposicion' && !empty($d['hasta']) ? '<br>al ' . h(date('d-m-Y', strtotime($d['hasta']))) : '' ?></td><?php endif; ?>
  <td><?= $filtro==='papelera' ? '<span class="status cancelada">En papelera</span>' : badge_contenido($c['estado']) ?><?= !empty($d['destacada']) ? ' <span class="status info">Portada</span>' : '' ?><?php if ($asiFue && $c['estado'] === 'publicado'): ?><br><span class="mini muted"><?= !empty($d['ocultar_asifue']) ? 'Fuera de portada' : 'Disponible en portada' ?></span><?php endif; ?></td>
  <td class="mini muted"><?= h(date('d-m-Y H:i', strtotime($c['actualizado']))) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php pie();
