<?php
/* Página para la PERSONA que solicitó: aceptar/rechazar una fecha propuesta o responder una pregunta del centro.
   Acceso con el enlace personal del correo (token_persona). Las acciones solo se ejecutan con POST. */
require __DIR__ . '/api/_archivo.php';
require __DIR__ . '/api/_jornadas.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$pdo = db();
$id = (int)($_REQUEST['id'] ?? 0);
$t  = (string)($_REQUEST['t'] ?? '');
$st = $pdo->prepare("SELECT * FROM agenda_solicitudes WHERE id = ?");
$st->execute([$id]);
$s = $st->fetch();
$valido = $s && empty($s['jornada_de']) && $s['token_persona'] && preg_match('/^[a-f0-9]{64}$/', $t) && hash_equals($s['token_persona'], $t);

$jornadas = $valido ? jornadas_de($pdo, $s) : [];
$propuestas = $jornadas && $s['jornadas_propuestas'] ? json_decode($s['jornadas_propuestas'], true, 512, JSON_THROW_ON_ERROR) : [];
$revisionSerie = $propuestas ? hash_hmac('sha256', $s['jornadas_propuestas'], $t) : '';
$detalleSolicitud = $valido ? ($jornadas ? jornadas_texto($jornadas) : fecha_txt($s['fecha']) . ', ' . bloque_txt($s['bloque'])) : '';
$mensaje = '';
$tipoMsg = 'ok';
if ($valido && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string)($_POST['accion'] ?? '');
    $texto = limpiar((string)($_POST['texto'] ?? ''), 2000);
    $quien = $s['nombre'];

    if ($jornadas) {
        try {
            if ($s['estado'] === 'propuesta' && in_array($accion, ['aceptar', 'rechazar'], true)) {
                if (!$revisionSerie || !hash_equals($revisionSerie, (string)($_POST['revision_serie'] ?? ''))) {
                    throw new DomainException('La propuesta cambió. Revisa las fechas que aparecen en esta página.');
                }
                if ($accion === 'aceptar') {
                    $alternativas = jornadas_validar($propuestas, new DateTimeImmutable('today'));
                    jornadas_cambiar($pdo, $s, 'aprobada', [], $alternativas);
                    $horarios = jornadas_texto($alternativas);
                    historial($id, 'respuesta', "Aceptó las jornadas propuestas:\n{$horarios}" . ($texto ? "\n{$texto}" : ''), $quien);
                    $st->execute([$id]); $s = $st->fetch();
                    archivo_enviar_enlace(archivo_para_solicitud($s));
                    enviar_correo(AVISO_EMAIL, "Solicitud N° {$id}: aceptó las jornadas propuestas",
                        "Se confirmaron todas las jornadas:\n{$horarios}\n\n" . ($texto ? "Comentario: {$texto}\n\n" : '')
                        . url_base() . "/socio/solicitud.php?id={$id}\n", $s['email']);
                    $mensaje = 'Quedaron confirmadas todas las jornadas. Revisa tu correo para ver el kit de difusión y el enlace para tu material.';
                    $detalleSolicitud = $horarios;
                } else {
                    jornadas_cambiar($pdo, $s, 'pendiente');
                    historial($id, 'respuesta', 'No aceptó las jornadas propuestas.' . ($texto ? "\n{$texto}" : ''), $quien);
                    enviar_correo(AVISO_EMAIL, "Solicitud N° {$id}: rechazó la propuesta",
                        "Volvió a pendiente.\n\n" . ($texto ? "Comentario: {$texto}\n\n" : '')
                        . url_base() . "/socio/solicitud.php?id={$id}\n", $s['email']);
                    $mensaje = 'Gracias por responder. El equipo revisará la alternativa contigo.';
                }
            } elseif ($s['estado'] === 'info' && $accion === 'responder') {
                if (mb_strlen($texto) < 2) throw new InvalidArgumentException('Escribe tu respuesta.');
                jornadas_cambiar($pdo, $s, 'pendiente');
                historial($id, 'respuesta', $texto, $quien);
                enviar_correo(AVISO_EMAIL, "Solicitud N° {$id}: respondió tu pregunta",
                    "Respuesta:\n\n{$texto}\n\n" . url_base() . "/socio/solicitud.php?id={$id}\n", $s['email']);
                $mensaje = 'Gracias, recibimos tu respuesta. Te escribiremos cuando revisemos tu solicitud.';
            }
        } catch (DomainException | InvalidArgumentException $e) {
            $mensaje = $e->getMessage();
            $tipoMsg = 'error';
        }
    } elseif ($s['estado'] === 'propuesta' && $accion === 'aceptar') {
        try {
            // Los índices únicos por bloque impiden aceptar una propuesta que se solape.
            if (horario_ocupado($s['prop_fecha'], $s['prop_bloque'], $id)) throw new PDOException('Horario ocupado', 23000);
            $aceptar = $pdo->prepare("UPDATE agenda_solicitudes SET clave_aprobada = NULL, fecha = prop_fecha, bloque = prop_bloque,
                           estado = 'aprobada', prop_fecha = NULL, prop_bloque = NULL, actualizada = NOW()
                           WHERE id = ? AND estado = 'propuesta' AND prop_fecha = ? AND prop_bloque = ?");
            $aceptar->execute([$id, $s['prop_fecha'], $s['prop_bloque']]);
            if (!$aceptar->rowCount()) { header('Location: respuesta.php?id=' . $id . '&t=' . rawurlencode($t), true, 303); exit; }
            historial($id, 'respuesta', 'Aceptó la fecha propuesta. Quedó aprobada para ' . fecha_txt($s['prop_fecha']) . ', ' . bloque_txt($s['prop_bloque']) . '.' . ($texto ? "\n{$texto}" : ''), $quien);
            enviar_correo(AVISO_EMAIL, "Solicitud N° {$id}: aceptó la fecha propuesta",
                "{$quien} aceptó la propuesta para la solicitud N° {$id}.\nQuedó APROBADA: " . fecha_txt($s['prop_fecha']) . ', ' . bloque_txt($s['prop_bloque']) . "\n"
                . ($texto ? "\nComentario: {$texto}\n" : '') . "\nVer en el panel: " . url_base() . "/socio/solicitud.php?id={$id}\n", $s['email']);
            // Carpeta de material + kit de difusión (Manual de difusión).
            $st->execute([$id]);
            archivo_enviar_enlace(archivo_para_solicitud($st->fetch()));
            $mensaje = '¡Listo! Tu reserva quedó confirmada para el ' . fecha_txt($s['prop_fecha']) . ', ' . bloque_txt($s['prop_bloque']) . '. Te enviamos por correo el kit de difusión y el enlace para subir tu material.';
        } catch (PDOException $ex) {
            if ((string)$ex->getCode() !== '23000') throw $ex;
            $pdo->prepare("UPDATE agenda_solicitudes SET estado = 'pendiente', prop_fecha = NULL, prop_bloque = NULL, actualizada = NOW() WHERE id = ? AND estado = 'propuesta'")->execute([$id]);
            historial($id, 'respuesta', 'Quiso aceptar la propuesta, pero ese horario ya había sido reservado. La solicitud volvió a pendiente.', $quien);
            enviar_correo(AVISO_EMAIL, "Solicitud N° {$id}: la fecha propuesta ya no estaba libre",
                "{$quien} intentó aceptar la propuesta de la solicitud N° {$id}, pero el horario ya estaba reservado.\nLa solicitud volvió a «pendiente».\n\n"
                . url_base() . "/socio/solicitud.php?id={$id}\n", $s['email']);
            $mensaje = 'Lo sentimos: ese horario acaba de ser reservado. Avisamos al equipo del centro para que te proponga otra alternativa.';
            $tipoMsg = 'error';
        }
    } elseif ($s['estado'] === 'propuesta' && $accion === 'rechazar') {
        $pdo->prepare("UPDATE agenda_solicitudes SET estado = 'pendiente', prop_fecha = NULL, prop_bloque = NULL, actualizada = NOW() WHERE id = ?")->execute([$id]);
        historial($id, 'respuesta', 'No aceptó la fecha propuesta.' . ($texto ? "\n{$texto}" : ''), $quien);
        enviar_correo(AVISO_EMAIL, "Solicitud N° {$id}: no aceptó la fecha propuesta",
            "{$quien} no aceptó la fecha propuesta para la solicitud N° {$id}. Volvió a «pendiente».\n" . ($texto ? "\nComentario: {$texto}\n" : '')
            . "\n" . url_base() . "/socio/solicitud.php?id={$id}\n", $s['email']);
        $mensaje = 'Gracias por responder. El equipo del centro revisará otra alternativa contigo.';
    } elseif ($s['estado'] === 'info' && $accion === 'responder') {
        if (mb_strlen($texto) < 2) { $mensaje = 'Escribe tu respuesta.'; $tipoMsg = 'error'; }
        else {
            $pdo->prepare("UPDATE agenda_solicitudes SET estado = 'pendiente', actualizada = NOW() WHERE id = ?")->execute([$id]);
            historial($id, 'respuesta', $texto, $quien);
            enviar_correo(AVISO_EMAIL, "Solicitud N° {$id}: respondió tu pregunta",
                "{$quien} respondió sobre la solicitud N° {$id}:\n\n{$texto}\n\n" . url_base() . "/socio/solicitud.php?id={$id}\n", $s['email']);
            $mensaje = 'Gracias, recibimos tu respuesta. Te escribiremos cuando revisemos tu solicitud.';
        }
    }
    $st->execute([$id]);
    $s = $st->fetch();
    if ($jornadas) {
        $detalleSolicitud = jornadas_texto(jornadas_de($pdo, $s));
        $propuestas = $s['jornadas_propuestas'] ? json_decode($s['jornadas_propuestas'], true, 512, JSON_THROW_ON_ERROR) : [];
        $revisionSerie = $propuestas ? hash_hmac('sha256', $s['jornadas_propuestas'], $t) : '';
    } else {
        $detalleSolicitud = fecha_txt($s['fecha']) . ', ' . bloque_txt($s['bloque']);
    }
}

// Última pregunta del centro (para mostrarla)
$pregunta = '';
if ($valido && $s['estado'] === 'info') {
    $q = $pdo->prepare("SELECT texto FROM agenda_historial WHERE solicitud_id = ? AND tipo = 'mensaje' ORDER BY creada DESC, id DESC LIMIT 1");
    $q->execute([$id]);
    $pregunta = (string)$q->fetchColumn();
}
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Tu solicitud · Centro Cultural Primero de Mayo</title>
<link rel="icon" href="../img/logo.webp">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../styles.css"><link rel="stylesheet" href="agendar.css">
<style>.resp{max-width:680px}.resp .panel-r{border:1px solid var(--gris-2);border-top:6px solid var(--rojo);border-radius:var(--radio);padding:26px;display:grid;gap:14px}
.resp h2{font-family:var(--display);text-transform:uppercase;font-size:2rem;line-height:1}.resp .btns{display:flex;gap:10px;flex-wrap:wrap}
.resp .ok{padding:14px 16px;background:#eaf6ee;border-left:5px solid #0f7a3a;font-weight:600}.resp .err{padding:14px 16px;background:#fde2e3;border-left:5px solid var(--rojo);font-weight:600}
.resp .cita{padding:14px 16px;background:var(--gris);border-left:5px solid var(--negro);white-space:pre-wrap}</style>
</head><body>
<header class="cabecera"><div class="contenedor"><a href="../#/" class="marca"><img src="../img/logo.webp" alt="Logo Centro Cultural Primero de Mayo"><span>Centro Cultural<small>Primero de Mayo</small></span></a></div></header>
<main class="seccion"><div class="contenedor resp">
<?php if (!$valido): ?>
  <div class="panel-r"><h2>Enlace no válido</h2><p>El enlace está incompleto o ya no corresponde a una solicitud. Si necesitas ayuda, responde el último correo que te enviamos.</p></div>
<?php else: ?>
  <div class="panel-r">
    <p class="migas" style="color:var(--texto-suave)">Solicitud N° <?= (int)$s['id'] ?> · <?= e($s['nombre']) ?></p>
    <?php if ($mensaje): ?><div class="<?= $tipoMsg === 'ok' ? 'ok' : 'err' ?>" role="status"><?= e($mensaje) ?></div><?php endif; ?>

    <?php if ($s['estado'] === 'propuesta'): ?>
      <h2><?= $jornadas ? 'Te proponemos estas jornadas' : 'Te proponemos otra fecha' ?></h2>
      <p>Pediste: <?= nl2br(e($detalleSolicitud)) ?>.</p>
      <div class="cita"><strong>Propuesta del centro:</strong><br><?= $jornadas ? e(jornadas_texto($propuestas)) : e(fecha_txt($s['prop_fecha']) . ', ' . bloque_txt($s['prop_bloque'])) ?></div>
      <form method="post" class="campo">
        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="t" value="<?= e($t) ?>">
        <?php if ($jornadas): ?><input type="hidden" name="revision_serie" value="<?= e($revisionSerie) ?>"><?php endif; ?>
        <label for="tx">Comentario (opcional)</label><textarea id="tx" name="texto" rows="3" maxlength="2000"></textarea>
        <div class="btns" style="margin-top:12px">
          <button class="btn btn-rojo" name="accion" value="aceptar"><?= $jornadas ? 'Acepto todas las jornadas' : 'Acepto esta fecha' ?></button>
          <button class="btn btn-borde" name="accion" value="rechazar">No me acomoda</button>
        </div>
      </form>
    <?php elseif ($s['estado'] === 'info'): ?>
      <h2>Necesitamos más información</h2>
      <p>Sobre tu solicitud para el <?= nl2br(e($detalleSolicitud)) ?>:</p>
      <?php if ($pregunta): ?><div class="cita"><?= e($pregunta) ?></div><?php endif; ?>
      <form method="post" class="campo">
        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="t" value="<?= e($t) ?>"><input type="hidden" name="accion" value="responder">
        <label for="tx">Tu respuesta</label><textarea id="tx" name="texto" rows="5" maxlength="2000" required></textarea>
        <div class="btns" style="margin-top:12px"><button class="btn btn-rojo">Enviar respuesta</button></div>
      </form>
    <?php else: ?>
      <h2>Estado: <?= e(mb_strtolower(ESTADOS[$s['estado']])) ?></h2>
      <p><?= nl2br(e($detalleSolicitud)) ?>.</p>
      <p>No hay nada pendiente de tu parte. Si necesitas algo, responde el último correo que te enviamos.</p>
    <?php endif; ?>
    <a href="../#/" class="btn btn-negro" style="justify-self:start">Volver al sitio</a>
  </div>
<?php endif; ?>
</div></main>
</body></html>
