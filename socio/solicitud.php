<?php
/* Ficha de una solicitud: datos, historial y acciones del equipo. */
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
require_once dirname(__DIR__) . '/agendar/api/_jornadas.php';
$u = requiere_login();
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$cargar = function () use ($pdo, $id) {
    $st = $pdo->prepare("SELECT * FROM agenda_solicitudes WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch();
};
$s = $cargar();
if (!$s) { http_response_code(404); cabecera('No encontrada', 'solicitudes'); echo '<div class="note">La solicitud no existe. <a href="solicitudes.php">Volver al listado</a></div>'; pie(); exit; }

if (!empty($s['jornada_de'])) redirigir('solicitud.php?id=' . (int)$s['jornada_de']);
$jornadas = jornadas_de($pdo, $s);
$propuestas = $jornadas && $s['jornadas_propuestas'] ? json_decode($s['jornadas_propuestas'], true, 512, JSON_THROW_ON_ERROR) : [];
$detalleSolicitud = $jornadas ? "\n" . jornadas_texto($jornadas) : fecha_txt($s['fecha']) . ', ' . bloque_txt($s['bloque']);

$firma = "\n\nCentro Cultural Primero de Mayo\n" . url_base() . "\n";
$saludo = "Hola {$s['nombre']}:\n\n";
$detalle = fn($f, $b) => fecha_txt($f) . ', ' . bloque_txt($b);
$correo = fn(string $asunto, string $cuerpo) => enviar_correo($s['email'], $asunto . ' · Centro Cultural Primero de Mayo', $cuerpo, AVISO_EMAIL);
$cambiarEstado = function (string $nuevo, array $extra = []) use ($pdo, $id, $s, $jornadas) {
    if ($jornadas) { jornadas_cambiar($pdo, $s, $nuevo, $extra); return; }
    $sets = ['estado = ?', 'actualizada = NOW()', 'gestionada = NOW()'];
    $vals = [$nuevo];
    foreach ($extra as $k => $v) { $sets[] = "{$k} = ?"; $vals[] = $v; }
    $vals[] = $id;
    $pdo->prepare("UPDATE agenda_solicitudes SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
};
$abierta = in_array($s['estado'], ['pendiente', 'info', 'propuesta'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    $accion = (string)($_POST['accion'] ?? '');
    $msg = limpiar((string)($_POST['mensaje'] ?? ''), 2000);
    $autor = $u['nombre'];

    try {
    if ($accion === 'nota' && puede('notas')) {
        if (mb_strlen($msg) < 2) { aviso('Escribe la nota.', 'error'); }
        else { historial($id, 'nota', $msg, $autor, (int)$u['id']); aviso('Nota interna guardada.'); }
    }
    elseif (!puede('gestionar')) { aviso('Tu rol no permite gestionar solicitudes; solo puedes agregar notas.', 'error'); }

    elseif ($accion === 'aprobar' && $abierta) {
        try {
            if (!$jornadas && horario_ocupado($s['fecha'], $s['bloque'], $id)) throw new PDOException('Horario ocupado', 23000);
            $cambiarEstado('aprobada', ['clave_aprobada' => null, 'prop_fecha' => null, 'prop_bloque' => null]);
            historial($id, 'estado', 'Aprobada.' . ($msg ? "\nMensaje a la persona: {$msg}" : ''), $autor, (int)$u['id']);
            // Carpeta para el material de difusión y registro (Manual de difusión): el enlace va en el mismo correo.
            $carpeta = archivo_para_solicitud($s);
            $correo('Tu solicitud fue aprobada', $saludo . "Tu solicitud N° {$id} fue APROBADA.\n\nFecha y horario: " . $detalleSolicitud
                . ($msg ? "\n\n{$msg}" : '') . "\n\n" . archivo_kit_texto($carpeta) . "\n\nSi necesitas coordinar detalles, responde este correo." . $firma);
            historial($id, 'estado', 'Se creó la carpeta de material y se envió el kit de difusión.', $autor, (int)$u['id']);
            aviso('Solicitud aprobada: el horario quedó ocupado en la web, se avisó a la persona y se le envió el kit de difusión con su carpeta para subir material.');
        } catch (PDOException $e) {
            if ((string)$e->getCode() !== '23000') throw $e;
            aviso('No se pudo aprobar: ese horario ya está aprobado para otra solicitud. Puedes proponer otra fecha.', 'error');
        }
    }

    elseif ($accion === 'proponer_jornadas' && $abierta && $jornadas) {
        try {
            $alternativas = jornadas_validar($_POST['jornadas'] ?? null, new DateTimeImmutable('today'));
            if (count($alternativas) !== count($jornadas)) throw new InvalidArgumentException('El número de jornadas debe mantenerse.');
            if ($cruce = jornadas_cruce($alternativas)) throw new InvalidArgumentException('Horario no disponible: ' . fecha_txt($cruce['fecha']) . '.');
            $cambiarEstado('propuesta', ['jornadas_propuestas' => json_encode($alternativas, JSON_THROW_ON_ERROR)]);
            $texto = jornadas_texto($alternativas);
            historial($id, 'propuesta', "Jornadas alternativas:\n" . $texto . ($msg ? "\n{$msg}" : ''), $autor, (int)$u['id']);
            $correo('Te proponemos otras jornadas', $saludo . "Para tu solicitud N° {$id}, te proponemos:\n{$texto}\n\n"
                . ($msg ? "{$msg}\n\n" : '') . "Puedes aceptar o rechazar la propuesta aquí:\n" . enlace_persona($cargar()) . $firma);
            aviso('Propuesta enviada. Los horarios se reservan solo cuando la persona acepta y siguen disponibles.');
        } catch (InvalidArgumentException $e) { aviso($e->getMessage(), 'error'); }
    }

    elseif ($accion === 'proponer' && $abierta && !$jornadas) {
        $pf = fecha_valida((string)($_POST['prop_fecha'] ?? ''));
        $pb = implode(',', bloques_validos($_POST['prop_bloque'] ?? []));
        $hoy = new DateTimeImmutable('today');
        if (!$pf || $pf <= $hoy) aviso('Elige una fecha futura para proponer.', 'error');
        elseif ($pb === '') aviso('Elige el horario a proponer.', 'error');
        elseif (in_array($pf->format('m-d'), CERRADOS, true)) aviso('El centro está cerrado ese día.', 'error');
        elseif (horario_ocupado($pf->format('Y-m-d'), $pb, $id)) aviso('Ese horario ya está aprobado para otra solicitud.', 'error');
        else {
            $cambiarEstado('propuesta', ['prop_fecha' => $pf->format('Y-m-d'), 'prop_bloque' => $pb]);
            $txt = 'Propuesta: ' . $detalle($pf->format('Y-m-d'), $pb) . ($msg ? "\n{$msg}" : '');
            historial($id, 'propuesta', $txt, $autor, (int)$u['id']);
            $s2 = $cargar();
            $correo('Te proponemos otra fecha', $saludo . "Recibimos tu solicitud N° {$id} para el " . $detalleSolicitud . ".\n\n"
                . "Te proponemos esta alternativa:\n  " . $detalle($pf->format('Y-m-d'), $pb) . "\n\n" . ($msg ? "{$msg}\n\n" : '')
                . "Para ACEPTAR o RECHAZAR la propuesta abre:\n" . enlace_persona($s2) . "\n\n"
                . "El horario propuesto se reserva solo cuando lo aceptes y siga disponible." . $firma);
            aviso('Propuesta enviada a la persona. Quedará «Otra fecha propuesta» hasta que responda.');
        }
    }

    elseif ($accion === 'info' && $abierta) {
        if (mb_strlen($msg) < 5) aviso('Escribe qué información necesitas.', 'error');
        else {
            $cambiarEstado('info');
            historial($id, 'mensaje', $msg, $autor, (int)$u['id']);
            $correo('Necesitamos más información', $saludo . "Sobre tu solicitud N° {$id} (" . $detalleSolicitud . "):\n\n{$msg}\n\n"
                . "Responde aquí:\n" . enlace_persona($s) . $firma);
            aviso('Pregunta enviada. La solicitud queda «Esperando respuesta».');
        }
    }

    elseif ($accion === 'rechazar' && $abierta) {
        $cambiarEstado('rechazada', ['prop_fecha' => null, 'prop_bloque' => null]);
        historial($id, 'estado', 'Rechazada.' . ($msg ? "\nMensaje a la persona: {$msg}" : ''), $autor, (int)$u['id']);
        $correo('Respuesta a tu solicitud', $saludo . "Lamentablemente no podemos acoger tu solicitud N° {$id} para el " . $detalleSolicitud . '.'
            . ($msg ? "\n\n{$msg}" : '') . "\n\nPuedes revisar otras fechas disponibles en " . url_base() . "/agendar/" . $firma);
        aviso('Solicitud rechazada y persona avisada.');
    }

    elseif ($accion === 'cancelar' && $s['estado'] === 'aprobada') {
        $avisar = !empty($_POST['avisar']);
        $cambiarEstado('cancelada', ['clave_aprobada' => null]);
        historial($id, 'estado', 'Cancelada (horario liberado). ' . ($avisar ? 'Se avisó a la persona.' : 'Sin aviso a la persona.') . ($msg ? "\nMotivo: {$msg}" : ''), $autor, (int)$u['id']);
        if ($avisar) {
            $correo('Tu reserva fue cancelada', $saludo . "Te informamos que tu reserva N° {$id} para el " . $detalleSolicitud . ' fue cancelada.'
                . ($msg ? "\n\n{$msg}" : '') . "\n\nSi tienes dudas, responde este correo." . $firma);
        }
        aviso('Reserva cancelada: el horario volvió a quedar disponible' . ($avisar ? ' y se avisó a la persona.' : '. No se envió aviso.'));
    }
    elseif ($accion === 'reabrir' && in_array($s['estado'], ['rechazada', 'cancelada'], true)) {
        // Corrige un rechazo o una cancelación hecha por error: vuelve a «Pendiente» para decidir de nuevo.
        $avisar = !empty($_POST['avisar']);
        $cambiarEstado('pendiente', ['clave_aprobada' => null]);
        historial($id, 'estado', 'Vuelta a pendiente (antes: ' . mb_strtolower(ESTADOS[$s['estado']]) . '). ' . ($avisar ? 'Se avisó a la persona.' : 'Sin aviso a la persona.') . ($msg ? "\nMotivo: {$msg}" : ''), $autor, (int)$u['id']);
        if ($avisar) {
            $correo('Estamos revisando de nuevo tu solicitud', $saludo . "Volvimos a revisar tu solicitud N° {$id} para el " . $detalleSolicitud . '. Te escribiremos pronto con la respuesta.'
                . ($msg ? "\n\n{$msg}" : '') . "\n\nSi tienes dudas, responde este correo." . $firma);
        }
        aviso('La solicitud volvió a «Pendiente»: ya puedes aprobarla, proponer otra fecha o pedir información.' . ($avisar ? ' Se avisó a la persona.' : ''));
    }
    else { aviso('Esa acción no está disponible para el estado actual.', 'error'); }

    } catch (DomainException $e) { aviso($e->getMessage(), 'error'); }
    redirigir("solicitud.php?id={$id}");
}

$hist = $pdo->prepare("SELECT * FROM agenda_historial WHERE solicitud_id = ? ORDER BY creada, id");
$hist->execute([$id]);
$hist = $hist->fetchAll();
$buscarCruces = $pdo->prepare("SELECT COALESCE(jornada_de,id) id, nombre, estado FROM agenda_solicitudes WHERE fecha = ? AND ((bloque + 0) & ?) <> 0 AND COALESCE(jornada_de,id) <> ? AND estado IN ('pendiente','info','propuesta','aprobada')");
$cruces = [];
foreach ($jornadas ?: [$s] as $j) {
    $buscarCruces->execute([$j['fecha'], bloques_mascara($j['bloque']), $id]);
    foreach ($buscarCruces->fetchAll() as $c) $cruces[] = $c + ['fecha' => $j['fecha']];
}
$manana = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$etiquetaTipo = ['creada' => 'Recibida', 'estado' => 'Cambio de estado', 'nota' => 'Nota', 'mensaje' => 'Pregunta a la persona', 'respuesta' => 'Respuesta de la persona', 'propuesta' => 'Otra fecha propuesta'];

$stMaterial = $pdo->prepare("SELECT a.id,a.estado,(SELECT COUNT(*) FROM archivo_archivos x WHERE x.carpeta_id=a.id) n,co.id evento_id FROM archivo_carpetas a LEFT JOIN evento_material em ON em.carpeta_id=a.id LEFT JOIN contenidos co ON co.id=em.contenido_id AND co.tipo='evento' WHERE a.solicitud_id=? ORDER BY a.id DESC LIMIT 1");
$stMaterial->execute([$id]); $materialSolicitud=$stMaterial->fetch();
cabecera("Solicitud N° {$id}", 'solicitudes');
?>
<p class="mini"><a href="solicitudes.php">← Volver a solicitudes</a></p>
<div class="pageHeading">
  <div><div class="eyebrow">Solicitud N° <?= $id ?></div><h1><?= $jornadas ? count($jornadas) . ' jornadas' : h(fecha_txt($s['fecha'])) ?></h1>
  <p class="muted"><?= $jornadas ? 'Solicitud de varias jornadas' : h(bloque_txt($s['bloque'])) ?> · <?= estado_badge($s['estado']) ?></p></div>
</div>

<div class="panel" style="margin-bottom:18px">
  <h2>Visibilidad de la solicitud</h2>
  <?php if (puede('gestionar')): ?>
  <form method="post" action="solicitudes.php">
    <?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="visibilidad"><input type="hidden" name="volver_ficha" value="1">
    <label style="display:flex;align-items:center;gap:10px;cursor:pointer"><input type="checkbox" name="interna" value="1" <?= !empty($s['interna']) ? 'checked' : '' ?> onchange="this.form.submit()" style="width:22px;height:22px;accent-color:#e3000f"><strong>Evento interno</strong></label>
    <noscript><button type="submit" class="btn btnline">Guardar</button></noscript>
  </form>
  <?php else: ?><p><?= !empty($s['interna']) ? 'Evento interno' : 'No marcado como interno' ?></p><?php endif; ?>
  <p class="mini muted" style="margin-top:8px">Las publicaciones vinculadas quedan como borrador al marcar esta casilla y no podrán publicarse mientras esté activa. Si se aprueba la solicitud, el horario seguirá ocupado sin revelar los datos de la actividad. Desmarcar no publica automáticamente.</p>
</div>
<?php if ($materialSolicitud): ?>
<div class="panel" style="margin-bottom:18px"><h2>Material de la actividad (interno)</h2>
<p class="mini muted"><?= (int)$materialSolicitud['n'] ?> archivos recibidos · El enlace se envía con la aprobación y se puede reenviar desde la carpeta.</p>
<a class="btn btnline" href="carpeta.php?id=<?= (int)$materialSolicitud['id'] ?>">Ver material / reenviar enlace</a>
<?php if ($materialSolicitud['evento_id']): ?><a class="btn btnline" href="editar.php?id=<?= (int)$materialSolicitud['evento_id'] ?>">Ver evento vinculado</a><?php elseif (puede('gestionar')): ?><p class="mini muted">Para vincular este material, abre el evento en Agenda o Así fue y selecciona su carpeta en Material recibido (interno).</p><?php endif; ?>
</div>
<?php endif; ?>
<div class="detalle">
  <div class="acciones">
    <div class="panel">
      <h2>Datos</h2>
      <dl class="ficha">
        <dt>Nombre</dt><dd><?= h($s['nombre']) ?></dd>
        <dt>Correo</dt><dd><a href="mailto:<?= h($s['email']) ?>"><?= h($s['email']) ?></a></dd>
        <dt>Teléfono</dt><dd><a href="tel:<?= h(preg_replace('/[^\d+]/', '', $s['telefono'])) ?>"><?= h($s['telefono']) ?></a></dd>
        <dt>Tipo</dt><dd><?= h($s['tipo']) ?></dd>
        <?php if ($jornadas): ?>
        <dt>Jornadas solicitadas</dt><dd><ul>
          <?php foreach ($jornadas as $j): ?><li><?= h(jornadas_texto([$j])) ?> <small>(<?= h(bloque_txt($j['bloque'])) ?>)</small></li><?php endforeach; ?>
        </ul></dd>
        <?php endif; ?>
        <?php if ($propuestas): ?><dt>Propuesta enviada</dt><dd><ul>
          <?php foreach ($propuestas as $j): ?><li><?= h(jornadas_texto([$j])) ?></li><?php endforeach; ?>
        </ul></dd><?php endif; ?>
        <dt>Motivo</dt><dd><?= h($s['motivo']) ?></dd>
        <?php if ($s['estado'] === 'propuesta' && $s['prop_fecha']): ?>
        <dt>Propuesta</dt><dd><?= h($detalle($s['prop_fecha'], $s['prop_bloque'])) ?> (esperando respuesta)</dd>
        <?php endif; ?>
      </dl>
      <?php if ($cruces): ?>
        <div class="note" style="margin-top:14px">⚠ Mismo horario:
          <?php foreach ($cruces as $c): ?><a href="solicitud.php?id=<?= (int)$c['id'] ?>">N° <?= (int)$c['id'] ?></a> (<?= h(fecha_txt($c['fecha'])) ?> · <?= h($c['nombre']) ?>, <?= h(ESTADOS[$c['estado']]) ?>) <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if (puede('gestionar') && $abierta): ?>
    <details class="accion" open data-tour="sol-acciones">
      <summary>✔ Aprobar y reservar</summary>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="aprobar">
        <label class="label" for="m1">Mensaje para la persona (opcional)</label>
        <textarea class="field" id="m1" name="mensaje" placeholder="Ej.: Te esperamos 15 minutos antes para abrir la sala."></textarea>
        <button class="btn btnred btnblock" type="submit"><?= $jornadas ? 'Aprobar las ' . count($jornadas) . ' jornadas' : 'Aprobar ' . h(bloque_txt($s['bloque'])) . ' del ' . h(date('d-m-Y', strtotime($s['fecha']))) ?></button>
      </form>
    </details>
    <?php if ($jornadas): ?>
    <details class="accion">
      <summary>↻ Proponer fechas u horarios para la serie</summary>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="proponer_jornadas">
        <p class="mini muted">Edita las jornadas que necesiten cambios. La persona recibe la serie completa y decide si la acepta.</p>
        <?php foreach ($propuestas ?: $jornadas as $i => $j): ?>
        <fieldset>
          <legend>Jornada <?= $i + 1 ?></legend>
          <label>Fecha <input class="field" type="date" name="jornadas[<?= $i ?>][fecha]" value="<?= h($j['fecha']) ?>" min="<?= h($manana) ?>" required></label>
          <label>Desde <input class="field" type="time" name="jornadas[<?= $i ?>][inicio]" value="<?= h(substr($j['inicio'], 0, 5)) ?>" required></label>
          <label>Hasta <input class="field" type="time" name="jornadas[<?= $i ?>][fin]" value="<?= h(substr($j['fin'], 0, 5)) ?>" required></label>
        </fieldset>
        <?php endforeach; ?>
        <label class="label" for="serieMensaje">Mensaje para la persona (opcional)</label>
        <textarea class="field" id="serieMensaje" name="mensaje"></textarea>
        <button class="btn btnblack btnblock" type="submit">Enviar propuesta</button>
      </form>
    </details>
    <?php else: ?>
    <details class="accion">
      <summary>↻ Proponer otra fecha u horario</summary>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="proponer">
        <div class="dos">
          <div><label class="label" for="pf">Fecha</label><input class="field" id="pf" type="date" name="prop_fecha" min="<?= h($manana) ?>" required></div>
          <div id="pb"><span class="label">Horarios (puedes marcar varios)</span>
            <?php foreach (BLOQUES as $k => $b): ?><label class="check"><input type="checkbox" name="prop_bloque[]" value="<?= h($k) ?>" <?= in_array($k, bloques_validos($s['prop_bloque'] ?? $s['bloque']), true) ? 'checked' : '' ?>> <?= h(bloque_txt($k)) ?></label><?php endforeach; ?></div>
        </div>
        <p class="mini" id="pfAviso" style="color:#9b5b00" hidden></p>
        <label class="label" for="m2">Mensaje para la persona (opcional)</label>
        <textarea class="field" id="m2" name="mensaje" placeholder="Ej.: Ese día tenemos un concierto; ¿te acomoda esta fecha?"></textarea>
        <button class="btn btnblack btnblock" type="submit">Enviar propuesta</button>
        <p class="mini muted">La persona recibe un correo con un enlace para aceptar o rechazar. Si acepta y el horario sigue libre, queda aprobada.</p>
      </form>
    </details>
    <?php endif; ?>
    <details class="accion">
      <summary>? Pedir más información</summary>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="info">
        <label class="label" for="m3">¿Qué necesitas saber?</label>
        <textarea class="field" id="m3" name="mensaje" required placeholder="Ej.: ¿Cuántas personas asistirán y necesitan equipo de sonido?"></textarea>
        <button class="btn btnblack btnblock" type="submit">Enviar pregunta</button>
      </form>
    </details>
    <details class="accion">
      <summary>✖ Rechazar</summary>
      <form method="post" onsubmit="return confirm('¿Rechazar la solicitud N° <?= $id ?>? Se avisará a la persona.')"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="rechazar">
        <label class="label" for="m4">Mensaje para la persona (opcional)</label>
        <textarea class="field" id="m4" name="mensaje"></textarea>
        <button class="btn btnline btnblock" type="submit">Rechazar solicitud</button>
      </form>
    </details>
    <?php endif; ?>

    <?php if (puede('gestionar') && $s['estado'] === 'aprobada'): ?>
    <details class="accion">
      <summary>⊘ Cancelar reserva aprobada</summary>
      <form method="post" onsubmit="return confirm('¿Cancelar la reserva N° <?= $id ?>? El horario quedará libre.')"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="cancelar">
        <label class="label" for="m5">Motivo</label>
        <textarea class="field" id="m5" name="mensaje"></textarea>
        <label class="check"><input type="checkbox" name="avisar" value="1" checked> Avisar a la persona por correo (con el motivo)</label>
        <button class="btn btnline btnblock" type="submit">Cancelar reserva</button>
      </form>
    </details>
    <?php endif; ?>

    <?php if (puede('gestionar') && in_array($s['estado'], ['rechazada', 'cancelada'], true)): ?>
    <details class="accion" open>
      <summary>↺ Volver a pendiente</summary>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="reabrir">
        <p class="mini muted">Para corregir un <?= $s['estado'] === 'rechazada' ? 'rechazo' : 'cancelación' ?> hecho por error. La solicitud vuelve a «Pendiente» y podrás aprobarla, proponer otra fecha o pedir información.</p>
        <label class="label" for="m6">Motivo (opcional)</label>
        <textarea class="field" id="m6" name="mensaje" placeholder="Ej.: Se rechazó por error."></textarea>
        <label class="check"><input type="checkbox" name="avisar" value="1"> Avisar a la persona por correo que estamos revisando de nuevo</label>
        <button class="btn btnblack btnblock" type="submit">Volver a pendiente</button>
      </form>
    </details>
    <?php endif; ?>

    <?php if (!puede('gestionar')): ?><div class="note">Tu rol (<?= h(ROLES[$u['rol']]) ?>) permite ver solicitudes y agregar notas internas.</div><?php endif; ?>
  </div>

  <div class="acciones">
    <div class="panel">
      <h2>Historial</h2>
      <ul class="timeline">
      <?php foreach ($hist as $e): ?>
        <li class="<?= h($e['tipo']) ?>"><strong><?= h($etiquetaTipo[$e['tipo']] ?? $e['tipo']) ?></strong><?php if ($e['tipo'] === 'nota'): ?><span class="interna">Interna</span><?php endif; ?>
          <small><?= h($e['autor']) ?> · <?= h(date('d-m-Y H:i', strtotime($e['creada']))) ?></small>
          <p><?= h($e['texto']) ?></p></li>
      <?php endforeach; ?>
      </ul>
    </div>
    <div class="panel" data-tour="sol-nota">
      <h3>Nota interna</h3>
      <p class="mini muted">Solo la ve el equipo. No se envía a la persona.</p>
      <form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="accion" value="nota">
        <textarea class="field" name="mensaje" required aria-label="Nota interna"></textarea>
        <button class="btn btnblack btnblock" type="submit">Guardar nota</button>
      </form>
    </div>
  </div>
</div>

<script src="../datos-agenda.js"></script>
<script src="../api/datos.php"></script>
<script>
// Aviso si la fecha propuesta coincide con un evento publicado en la agenda.
(function () {
  var f = document.getElementById('pf'), b = document.getElementById('pb'), a = document.getElementById('pfAviso');
  if (!f || !window.CCPM_AGENDA) return;
  var R = { manana: [540, 780], tarde: [840, 1080], noche: [1140, 1320] };
  function m(h) { var p = h.split(':'); return +p[0] * 60 + (+p[1] || 0); }
  function revisar() {
    var evs = CCPM_AGENDA.actividades.filter(function (e) {
      if (e.externa || e.dia !== f.value || !b.querySelector('input:checked')) return false;
      if (!e.hora) return true;
      var i = m(e.hora), fin = e.horaFin ? m(e.horaFin) : i + 120;
      return Array.from(b.querySelectorAll('input:checked')).some(function(x){ var r = R[x.value]; return i < r[1] && fin > r[0]; });
    });
    a.hidden = !evs.length;
    a.textContent = evs.length ? '⚠ Ese horario coincide con un evento de la agenda: ' + evs.map(function (e) { return e.titulo; }).join(', ') : '';
  }
  f.addEventListener('change', revisar); b.addEventListener('change', revisar);
})();
</script>
<?php pie();
