<?php
/* API de subida por partes para la carpeta de una actividad (la usa entrega/index.php).
   Acceso solo con el enlace personal (c + t). Acciones (POST): iniciar · parte · terminar · borrar. */
require __DIR__ . '/../agendar/api/_archivo.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(['ok' => false, 'error' => 'Método no permitido.'], 405);
$c = archivo_por_enlace((int)($_POST['c'] ?? 0), (string)($_POST['t'] ?? ''));
if (!$c) responder(['ok' => false, 'error' => 'El enlace no es válido.'], 403);
if ($c['estado'] !== 'abierta') responder(['ok' => false, 'error' => 'Esta carpeta ya está cerrada. Si necesitas enviar algo más, responde nuestro correo.'], 403);
if (!$c['autoriza']) responder(['ok' => false, 'error' => 'Primero marca la autorización de uso.'], 403);

$pdo = db();
$accion = (string)($_POST['accion'] ?? '');
$tmpDir = archivo_dir() . '/_tmp';
@mkdir($tmpDir, 0750, true);

if ($accion === 'iniciar') {
    $nombre = limpiar(basename((string)($_POST['nombre'] ?? '')), 200);
    $bytes = (int)($_POST['bytes'] ?? 0);
    $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
    if (!isset(ARCHIVO_EXT[$ext])) responder(['ok' => false, 'error' => "«{$nombre}»: formato no aceptado. Sube fotos (JPG, PNG, HEIC), videos (MP4, MOV) o PDF."], 400);
    if ($bytes <= 0 || $bytes > ARCHIVO_MAX_BYTES) responder(['ok' => false, 'error' => "«{$nombre}» supera el máximo de " . archivo_tamano(ARCHIVO_MAX_BYTES) . '.'], 400);
    if (archivo_total((int)$c['id']) + $bytes > ARCHIVO_MAX_CARPETA) responder(['ok' => false, 'error' => 'La carpeta llegó a su capacidad máxima. Escríbenos para coordinar el envío.'], 400);
    $libre = @disk_free_space(archivo_dir());
    if ($libre !== false && $libre - $bytes < ARCHIVO_RESERVA_DISCO) responder(['ok' => false, 'error' => 'El servidor no tiene espacio suficiente en este momento. Escríbenos para coordinar el envío.'], 507);
    $id = bin2hex(random_bytes(16));
    $pdo->prepare("INSERT INTO archivo_subidas (id, carpeta_id, nombre, bytes, creada) VALUES (?, ?, ?, ?, NOW())")->execute([$id, $c['id'], $nombre, $bytes]);
    responder(['ok' => true, 'id' => $id, 'parte' => archivo_tam_parte()]);
}

$sub = null;
if (in_array($accion, ['parte', 'terminar'], true)) {
    $st = $pdo->prepare("SELECT * FROM archivo_subidas WHERE id = ? AND carpeta_id = ?");
    $st->execute([(string)($_POST['id'] ?? ''), $c['id']]);
    $sub = $st->fetch();
    if (!$sub) responder(['ok' => false, 'error' => 'La subida expiró. Vuelve a intentarlo.'], 400);
}

if ($accion === 'parte') {
    $offset = (int)($_POST['offset'] ?? -1);
    $f = $_FILES['parte'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) responder(['ok' => false, 'error' => 'Se cortó la conexión. Reintentando…', 'reintentar' => true], 400);
    $tmp = "{$tmpDir}/{$sub['id']}.part";
    $actual = is_file($tmp) ? filesize($tmp) : 0;
    if ($offset !== $actual) responder(['ok' => true, 'recibido' => $actual]); // la parte ya llegó (reintento): seguir desde donde va
    if ($actual + $f['size'] > $sub['bytes']) responder(['ok' => false, 'error' => 'El archivo cambió durante la subida.'], 400);
    $out = fopen($tmp, 'ab'); $in = fopen($f['tmp_name'], 'rb');
    stream_copy_to_stream($in, $out); fclose($in); fclose($out);
    clearstatcache(true, $tmp);
    $recibido = filesize($tmp);
    $pdo->prepare("UPDATE archivo_subidas SET recibido = ? WHERE id = ?")->execute([$recibido, $sub['id']]);
    responder(['ok' => true, 'recibido' => $recibido]);
}

if ($accion === 'terminar') {
    $tmp = "{$tmpDir}/{$sub['id']}.part";
    clearstatcache(true, $tmp);
    if (!is_file($tmp) || filesize($tmp) !== (int)$sub['bytes']) responder(['ok' => false, 'error' => 'El archivo llegó incompleto. Vuelve a intentarlo.'], 400);
    // Verifica que el contenido real sea foto, video o PDF (no solo la extensión).
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
    $ext = strtolower(pathinfo($sub['nombre'], PATHINFO_EXTENSION));
    $okMime = str_starts_with($mime, 'image/') || str_starts_with($mime, 'video/') || $mime === 'application/pdf'
        || ($mime === 'application/octet-stream' && in_array($ext, ['heic', 'heif', 'mov', 'm4v'], true));
    if (!$okMime || in_array($mime, ['image/svg+xml'], true)) { @unlink($tmp); $pdo->prepare("DELETE FROM archivo_subidas WHERE id = ?")->execute([$sub['id']]); responder(['ok' => false, 'error' => "«{$sub['nombre']}» no parece ser una foto, video o PDF."], 400); }

    $base = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '-' . substr(archivo_slug(pathinfo($sub['nombre'], PATHINFO_FILENAME)), 0, 50);
    $grupo = ARCHIVO_EXT[$ext] === 'imagen' ? 'imagenes' : (str_starts_with($mime, 'video/') || in_array($ext, ['mp4','mov','m4v'], true) ? 'videos' : 'documentos');
    $subcarpeta = "{$c['carpeta']}/{$grupo}";
    $rel = "{$subcarpeta}/{$base}.{$ext}";
    @mkdir(archivo_dir() . '/' . $subcarpeta, 0750, true);
    if (!rename($tmp, archivo_dir() . '/' . $rel)) responder(['ok' => false, 'error' => 'No se pudo guardar el archivo.'], 500);
    $mini = ARCHIVO_EXT[$ext] === 'imagen' ? archivo_miniatura(archivo_dir() . '/' . $rel, "{$subcarpeta}/{$base}") : null;
    $pdo->prepare("INSERT INTO archivo_archivos (carpeta_id, nombre, ruta, mini, tipo, bytes, subido) VALUES (?, ?, ?, ?, ?, ?, NOW())")
        ->execute([$c['id'], $sub['nombre'], $rel, $mini, $mime, $sub['bytes']]);
    $pdo->prepare("DELETE FROM archivo_subidas WHERE id = ?")->execute([$sub['id']]);
    $pdo->prepare("UPDATE archivo_carpetas SET ultima_subida = NOW() WHERE id = ?")->execute([$c['id']]);

    // Aviso al equipo (como máximo uno cada 6 horas por carpeta).
    if (!$c['aviso_equipo'] || strtotime($c['aviso_equipo']) < time() - 6 * 3600) {
        $pdo->prepare("UPDATE archivo_carpetas SET aviso_equipo = NOW() WHERE id = ?")->execute([$c['id']]);
        enviar_correo(AVISO_EMAIL, "Material recibido: {$c['nombre']}",
            "{$c['contacto']}" . ($c['organizacion'] ? " ({$c['organizacion']})" : '') . " está subiendo material de «{$c['nombre']}» (" . fecha_txt($c['fecha']) . ").\n\n"
            . url_base() . "/socio/carpeta.php?id={$c['id']}\n", $c['email']);
    }
    responder(['ok' => true, 'archivo' => ['nombre' => $sub['nombre'], 'bytes' => archivo_tamano((int)$sub['bytes'])]]);
}

if ($accion === 'borrar') {
    // La organización puede quitar lo que subió durante las primeras 24 horas (por si se equivocó).
    $st = $pdo->prepare("SELECT * FROM archivo_archivos WHERE id = ? AND carpeta_id = ? AND subido > (NOW() - INTERVAL 24 HOUR) AND medio_id IS NULL");
    $st->execute([(int)($_POST['archivo'] ?? 0), $c['id']]);
    $a = $st->fetch();
    if (!$a) responder(['ok' => false, 'error' => 'Ese archivo ya no se puede quitar. Escríbenos si necesitas eliminarlo.'], 400);
    @unlink(archivo_dir() . '/' . $a['ruta']);
    if ($a['mini']) @unlink(archivo_dir() . '/' . $a['mini']);
    $pdo->prepare("DELETE FROM archivo_archivos WHERE id = ?")->execute([$a['id']]);
    responder(['ok' => true]);
}

responder(['ok' => false, 'error' => 'Acción no válida.'], 400);
