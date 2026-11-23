<?php
/* Tareas diarias del centro (lo llama GitHub Actions: .github/workflows/tareas.yml).
   Recordatorios del «Manual de difusión y registro de actividades» a cada organización:
   - 7 a 9 días antes: si aún no sube nada, recordar enviar el afiche y difundir.
   - Desde el día siguiente: si no subió nada después de la actividad, pedir fotos y videos.
   - 7 días después, si sigue sin material: último recordatorio.
   Usa la misma clave que el newsletter (secreto NEWSLETTER_CLAVE; aquí solo su huella SHA-256). */
require __DIR__ . '/../agendar/api/_archivo.php';

const CLAVE_CRON_SHA256 = 'f8597bb64e2a13e1bb1a0463e1acd971abc7462171324ae989031c164a836424';
$clave = (string)($_SERVER['HTTP_X_CLAVE'] ?? '');
if ($clave === '' || !hash_equals(CLAVE_CRON_SHA256, hash('sha256', $clave))) responder(['ok' => false, 'error' => 'No autorizado'], 403);

$pdo = db();
$hecho = ['previo' => 0, 'registro' => 0, 'ultimo' => 0, 'tmp_borrados' => 0];
$marcar = fn(string $col, int $id) => $pdo->prepare("UPDATE archivo_carpetas SET {$col} = NOW() WHERE id = ?")->execute([$id]);
$firma = "\n\nGracias por ser parte del centro.\nCentro Cultural Primero de Mayo\n" . url_base() . "\n";

// 1) Antes: faltan entre 6 y 9 días y la carpeta está vacía.
$st = $pdo->query("SELECT c.* FROM archivo_carpetas c WHERE c.estado = 'abierta' AND c.rec_previo IS NULL
    AND c.fecha BETWEEN (CURDATE() + INTERVAL 6 DAY) AND (CURDATE() + INTERVAL 9 DAY)
    AND NOT EXISTS (SELECT 1 FROM archivo_archivos a WHERE a.carpeta_id = c.id)");
foreach ($st->fetchAll() as $c) {
    $ok = archivo_correo($c, "Falta una semana: «{$c['nombre']}»", "Hola {$c['contacto']}:\n\n"
        . "Se acerca «{$c['nombre']}» (" . fecha_txt($c['fecha']) . "). Para ayudarte con la difusión, sube tu afiche en tu carpeta:\n\n"
        . archivo_enlace($c) . "\n\nRecuerda etiquetar a " . INSTAGRAM_CENTRO . ", incluir nuestro logo y hacer al menos una publicación principal y dos historias.\n\n"
        . url_base() . "/difusion/" . $firma);
    if ($ok) { $marcar('rec_previo', (int)$c['id']); $hecho['previo']++; }
}

// 2) Después: la actividad ya pasó y no hay archivos subidos desde ese día.
$st = $pdo->query("SELECT c.* FROM archivo_carpetas c WHERE c.estado = 'abierta' AND c.rec_post IS NULL
    AND c.fecha < CURDATE() AND c.fecha >= (CURDATE() - INTERVAL 30 DAY)
    AND NOT EXISTS (SELECT 1 FROM archivo_archivos a WHERE a.carpeta_id = c.id AND DATE(a.subido) >= c.fecha)");
foreach ($st->fetchAll() as $c) {
    $ok = archivo_correo($c, "¿Cómo te fue? Comparte el registro de «{$c['nombre']}»", "Hola {$c['contacto']}:\n\n"
        . "Gracias por realizar «{$c['nombre']}» en el centro. Sube las fotos y videos de la actividad en tu carpeta (no necesitas crear un Drive):\n\n"
        . archivo_enlace($c) . "\n\nTambién te pedimos una publicación de cierre o agradecimiento etiquetando a " . INSTAGRAM_CENTRO . ".\n\n"
        . "Con tu autorización, el material pasa a formar parte del archivo cultural del centro, siempre con los créditos de autoría." . $firma);
    if ($ok) { $marcar('rec_post', (int)$c['id']); $hecho['registro']++; }
}

// 3) Último recordatorio: 7 días después del anterior y aún sin material posterior.
$st = $pdo->query("SELECT c.* FROM archivo_carpetas c WHERE c.estado = 'abierta' AND c.rec_post IS NOT NULL AND c.rec_post2 IS NULL
    AND c.rec_post < (NOW() - INTERVAL 7 DAY)
    AND NOT EXISTS (SELECT 1 FROM archivo_archivos a WHERE a.carpeta_id = c.id AND DATE(a.subido) >= c.fecha)");
foreach ($st->fetchAll() as $c) {
    $ok = archivo_correo($c, "Último recordatorio: registro de «{$c['nombre']}»", "Hola {$c['contacto']}:\n\n"
        . "Aún no recibimos fotos ni videos de «{$c['nombre']}» (" . fecha_txt($c['fecha']) . "). Nos ayudan a construir la memoria del centro. Puedes subirlos aquí:\n\n"
        . archivo_enlace($c) . "\n\nSi no tienes registro, no te preocupes: puedes ignorar este correo." . $firma);
    if ($ok) { $marcar('rec_post2', (int)$c['id']); $hecho['ultimo']++; }
}

// 4) Limpieza: subidas incompletas de más de 2 días.
$viejas = $pdo->query("SELECT id FROM archivo_subidas WHERE creada < (NOW() - INTERVAL 2 DAY)")->fetchAll(PDO::FETCH_COLUMN);
foreach ($viejas as $sid) {
    if (preg_match('/^[a-f0-9]{32}$/', $sid)) @unlink(archivo_dir() . "/_tmp/{$sid}.part");
    $pdo->prepare("DELETE FROM archivo_subidas WHERE id = ?")->execute([$sid]);
    $hecho['tmp_borrados']++;
}

responder(['ok' => true, 'hecho' => $hecho, 'hora' => date('Y-m-d H:i')]);
