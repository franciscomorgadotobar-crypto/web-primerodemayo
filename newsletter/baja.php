<?php
/* Darse de baja del newsletter con el enlace personal del correo. GET muestra el botón; POST confirma. */
require dirname(__DIR__) . '/api/_newsletter.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$id = (int)($_REQUEST['s'] ?? 0);
$t = (string)($_REQUEST['t'] ?? '');
$st = db()->prepare("SELECT * FROM newsletter WHERE id = ?");
$st->execute([$id]);
$s = $st->fetch();
$valido = $s && preg_match('/^[a-f0-9]{64}$/', $t) && hash_equals($s['token'], $t);
$hecho = false;
if ($valido && $_SERVER['REQUEST_METHOD'] === 'POST') {
    db()->prepare("UPDATE newsletter SET estado = 'baja', baja = NOW() WHERE id = ?")->execute([$id]);
    $hecho = true;
}
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Newsletter · Centro Cultural Primero de Mayo</title>
<link rel="icon" href="../img/logo.webp">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../styles.css"></head><body>
<header class="cabecera"><div class="contenedor"><a href="../#/" class="marca"><img src="../img/logo.webp" alt="Logo Centro Cultural Primero de Mayo"><span>Centro Cultural<small>Primero de Mayo</small></span></a></div></header>
<main class="seccion"><div class="contenedor" style="max-width:640px">
  <div style="border:1px solid var(--gris-2);border-top:6px solid var(--rojo);padding:26px;display:grid;gap:14px">
  <?php if (!$valido): ?>
    <h1 style="font-family:var(--display);text-transform:uppercase">Enlace no válido</h1>
    <p>Si quieres darte de baja, responde cualquiera de nuestros correos con la palabra «baja».</p>
  <?php elseif ($hecho || $s['estado'] === 'baja'): ?>
    <h1 style="font-family:var(--display);text-transform:uppercase">Listo</h1>
    <p><?= e($s['email']) ?> ya no recibirá el newsletter. Si cambias de opinión, puedes volver a suscribirte en el sitio.</p>
  <?php else: ?>
    <h1 style="font-family:var(--display);text-transform:uppercase">Darse de baja</h1>
    <p>¿Quieres dejar de recibir la cartelera en <strong><?= e($s['email']) ?></strong>?</p>
    <form method="post"><input type="hidden" name="s" value="<?= $id ?>"><input type="hidden" name="t" value="<?= e($t) ?>">
      <button class="btn btn-rojo" type="submit">Sí, darme de baja</button></form>
  <?php endif; ?>
    <a class="btn btn-negro" href="../#/" style="justify-self:start">Volver al sitio</a>
  </div>
</div></main></body></html>
