<?php
/* Archivo de actividades: carpetas privadas donde cada organización sube su material (afiche, fotos, videos)
   con un enlace personal. Lo usan entrega/ (público, con enlace), socio/ (panel) y api/tareas-cron.php.
   Los archivos se guardan FUERA de la web: /domains/culturasanbernardo.cl/privado/archivo/AAAA/<carpeta>/ */
require_once __DIR__ . '/_comun.php';

const ARCHIVO_MAX_BYTES = 2 * 1024 * 1024 * 1024;        // 2 GB por archivo (videos)
const ARCHIVO_MAX_CARPETA = 15 * 1024 * 1024 * 1024;     // 15 GB por carpeta
const ARCHIVO_RESERVA_DISCO = 2 * 1024 * 1024 * 1024;    // deja siempre 2 GB libres en el servidor
const ARCHIVO_EXT = [
    'jpg' => 'imagen', 'jpeg' => 'imagen', 'png' => 'imagen', 'webp' => 'imagen', 'gif' => 'imagen', 'heic' => 'imagen', 'heif' => 'imagen',
    'mp4' => 'video', 'mov' => 'video', 'm4v' => 'video', 'webm' => 'video', 'avi' => 'video',
    'pdf' => 'documento',
];
const INSTAGRAM_CENTRO = '@centroculturalprimerodemayo';
const NOMBRE_ESPACIO = 'Centro Cultural Primero de Mayo, 1º de Mayo 147, San Bernardo';

function archivo_dir(): string { return dirname(__DIR__, 3) . '/privado/archivo'; }

function archivo_slug(string $t): string {
    $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($t)) ?: 'actividad';
    return trim(preg_replace('/[^a-z0-9]+/', '-', $t), '-') ?: 'actividad';
}

function archivo_carpeta(int $id): ?array {
    $st = db()->prepare("SELECT * FROM archivo_carpetas WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* Valida el enlace personal (?c=ID&t=TOKEN). */
function archivo_por_enlace(int $id, string $token): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $c = archivo_carpeta($id);
    return $c && hash_equals($c['token'], $token) ? $c : null;
}

function archivo_enlace(array $c): string { return url_base() . "/entrega/?c={$c['id']}&t={$c['token']}"; }

/* Crea la carpeta (registro + directorio). Devuelve la fila. */
function archivo_crear(string $nombre, string $fecha, string $contacto, string $email, string $organizacion = '', ?int $solicitudId = null, ?int $usuarioId = null): array {
    $pdo = db();
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO archivo_carpetas (nombre, fecha, organizacion, contacto, email, solicitud_id, token, carpeta, creada, creada_por) VALUES (?, ?, ?, ?, ?, ?, ?, '', NOW(), ?)")
        ->execute([$nombre, $fecha, $organizacion, $contacto, $email, $solicitudId, $token, $usuarioId]);
    $id = (int)$pdo->lastInsertId();
    $rel = substr($fecha, 0, 4) . '/' . $fecha . '-' . substr(archivo_slug($nombre), 0, 60) . '-' . $id;
    $pdo->prepare("UPDATE archivo_carpetas SET carpeta = ? WHERE id = ?")->execute([$rel, $id]);
    @mkdir(archivo_dir() . '/' . $rel, 0750, true);
    return archivo_carpeta($id);
}

function archivo_lista(int $carpetaId): array {
    $st = db()->prepare("SELECT * FROM archivo_archivos WHERE carpeta_id = ? ORDER BY subido, id");
    $st->execute([$carpetaId]);
    return $st->fetchAll();
}

function archivo_total(int $carpetaId): int {
    $st = db()->prepare("SELECT COALESCE(SUM(bytes),0) FROM archivo_archivos WHERE carpeta_id = ?");
    $st->execute([$carpetaId]);
    return (int)$st->fetchColumn();
}

function archivo_tamano(int|float $b): string {
    foreach (['B', 'KB', 'MB', 'GB'] as $i => $u) { if ($b < 1024 || $u === 'GB') return ($i ? number_format($b, $b < 10 ? 1 : 0, ',', '.') : (int)$b) . " {$u}"; $b /= 1024; }
    return '';
}

/* Tamaño de cada parte al subir: cabe en los límites de PHP del servidor (máx. 8 MB). */
function archivo_tam_parte(): int {
    $aBytes = function (string $v): int { $n = (int)$v; return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n }; };
    $lim = min($aBytes(ini_get('upload_max_filesize') ?: '2M'), $aBytes(ini_get('post_max_size') ?: '8M'));
    return max(256 * 1024, min(8 << 20, (int)($lim * 0.8)));
}

/* Miniatura WEBP de una imagen (para el panel). Devuelve la ruta relativa o null. */
function archivo_miniatura(string $abs, string $relBase): ?string {
    if (!function_exists('imagecreatetruecolor')) return null;
    $info = @getimagesize($abs);
    $tipos = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp', IMAGETYPE_GIF => 'imagecreatefromgif'];
    if (!$info || !isset($tipos[$info[2]]) || $info[0] * $info[1] > 60_000_000) return null;
    $src = @($tipos[$info[2]])($abs);
    if (!$src) return null;
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $rot = [3 => 180, 6 => -90, 8 => 90][(int)(@exif_read_data($abs)['Orientation'] ?? 1)] ?? 0;
        if ($rot && ($r = imagerotate($src, $rot, 0))) { imagedestroy($src); $src = $r; }
    }
    $w = imagesx($src); $h = imagesy($src); $k = min(1, 480 / max($w, $h));
    $dst = imagecreatetruecolor(max(1, (int)($w * $k)), max(1, (int)($h * $k)));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
    $rel = $relBase . '.mini.' . (function_exists('imagewebp') ? 'webp' : 'jpg');
    $ok = function_exists('imagewebp') ? imagewebp($dst, archivo_dir() . '/' . $rel, 78) : imagejpeg($dst, archivo_dir() . '/' . $rel, 80);
    imagedestroy($src); imagedestroy($dst);
    return $ok ? $rel : null;
}

/* Texto común del kit de difusión (va en los correos). */
function archivo_kit_texto(array $c): string {
    $limite = (new DateTimeImmutable($c['fecha']))->modify('-7 days');
    $hoy = new DateTimeImmutable('today');
    $plazo = $limite > $hoy ? 'Envíanos el afiche idealmente antes del ' . fecha_txt($limite->format('Y-m-d')) . ' (7 días antes).' : 'Envíanos el afiche lo antes posible.';
    return "Para la difusión, según nuestro manual:\n\n"
        . "Instagram: " . INSTAGRAM_CENTRO . " (etiquétanos e invítanos como colaborador)\n"
        . "Lugar: " . NOMBRE_ESPACIO . "\n"
        . "Logo: descárgalo en el kit de difusión\n\n"
        . "{$plazo} Te pedimos al menos una publicación principal y dos historias antes del evento.\n\n"
        . url_base() . "/difusion/\n\n"
        . "Sube el afiche y, después de la actividad, las fotos y videos en tu carpeta personal (no necesitas crear un Drive):\n\n"
        . archivo_enlace($c);
}

function archivo_correo(array $c, string $asunto, string $cuerpo): bool {
    return enviar_correo($c['email'], $asunto . ' · Centro Cultural Primero de Mayo', $cuerpo, AVISO_EMAIL);
}

/* Correo de bienvenida a la carpeta (al crearla o al reenviar el enlace). */
function archivo_enviar_enlace(array $c): bool {
    $cuerpo = "Hola {$c['contacto']}:\n\n"
        . "Preparamos una carpeta para el material de «{$c['nombre']}» (" . fecha_txt($c['fecha']) . ").\n\n"
        . archivo_kit_texto($c) . "\n\n"
        . "Centro Cultural Primero de Mayo\n" . url_base() . "\n";
    return archivo_correo($c, 'Tu carpeta para el material de la actividad', $cuerpo);
}

function archivo_borrar_carpeta_fisica(string $rel): void {
    $dir = realpath(archivo_dir() . '/' . $rel);
    $base = realpath(archivo_dir());
    if (!$dir || !$base || !str_starts_with($dir, $base . '/') || $dir === $base) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/* Carpeta de una solicitud aprobada (la crea si no existe). La fecha es la de la reserva. */
function archivo_para_solicitud(array $s): array {
    $st = db()->prepare("SELECT id FROM archivo_carpetas WHERE solicitud_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$s['id']]);
    if ($id = (int)$st->fetchColumn()) {
        db()->prepare("UPDATE archivo_carpetas SET fecha = ?, estado = 'abierta' WHERE id = ?")->execute([$s['fecha'], $id]);
        return archivo_carpeta($id);
    }
    return archivo_crear(mb_substr("{$s['tipo']} · {$s['nombre']}", 0, 200), $s['fecha'], $s['nombre'], $s['email'], '', (int)$s['id']);
}
