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

/* Código compacto de 128 bits, derivado del token aleatorio de la carpeta.
   El enlace antiguo de 256 bits continúa siendo válido; no se regeneran tokens. */
function archivo_codigo_corto(string $token): string {
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return '';
    return rtrim(strtr(base64_encode(hex2bin(substr($token,0,32))), '+/', '-_'), '=');
}
function archivo_prefijo_codigo(string $codigo): ?string {
    if (!preg_match('/^[A-Za-z0-9_-]{22}$/D', $codigo)) return null;
    $bin = base64_decode(strtr($codigo, '-_', '+/') . '==', true);
    if ($bin === false || strlen($bin) !== 16) return null;
    if (!hash_equals(rtrim(strtr(base64_encode($bin), '+/', '-_'), '='), $codigo)) return null;
    return bin2hex($bin);
}
function archivo_por_codigo(string $codigo): ?array {
    $prefijo = archivo_prefijo_codigo($codigo);
    if ($prefijo === null) return null;
    $st = db()->prepare("SELECT * FROM archivo_carpetas WHERE token LIKE ? LIMIT 2");
    $st->execute([$prefijo . '%']); $filas = $st->fetchAll();
    // No resolver si hubiera una colisión, ni revelar la identidad de una carpeta.
    return count($filas) === 1 && hash_equals(archivo_codigo_corto($filas[0]['token']), $codigo) ? $filas[0] : null;
}
function archivo_enlace(array $c): string {
    $codigo = archivo_codigo_corto($c['token']);
    return $codigo !== '' ? url_base() . '/m/' . $codigo : url_base() . "/entrega/index.php?c={$c['id']}&t={$c['token']}";
}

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
    return "Tu material es muy importante para nosotros: con tu afiche difundimos la actividad en nuestras redes, y con tus fotos y videos seguimos llegando a más personas y guardamos la memoria del centro.\n\n"
        . "Súbelo en tu carpeta, sin crear un Drive:\n\n"
        . archivo_enlace($c) . "\n\n"
        . "Si quieres usar nuestro logo o etiquetarnos (" . INSTAGRAM_CENTRO . "), está todo en el kit de difusión:\n\n"
        . url_base() . "/difusion/";
}

function archivo_correo(array $c, string $asunto, string $cuerpo): bool {
    if (!filter_var($c['email'] ?? '', FILTER_VALIDATE_EMAIL)) return false;
    return enviar_correo($c['email'], $asunto . ' · Centro Cultural Primero de Mayo', $cuerpo, AVISO_EMAIL);
}

/* Un único cuerpo para el correo real y su vista previa institucional. */
function archivo_texto_enlace(array $c): string {
    $pasada = $c['fecha'] < date('Y-m-d');
    $saludo = ($c['contacto'] ?? '') === 'Organización' ? 'Hola:' : saludo_seguro((string)($c['contacto'] ?? ''));
    return $saludo . "\n\n"
        . ($pasada
            ? "Gracias por realizar tu actividad en el Centro Cultural Primero de Mayo. Nos encantaría recibir el registro de este encuentro."
            : "Queremos ayudarte a difundir tu actividad en el Centro Cultural Primero de Mayo.") . "\n\n"
        . "Actividad: " . $c['nombre'] . "\n"
        . "Fecha: " . fecha_txt($c['fecha']) . "\n"
        . "Lugar: " . NOMBRE_ESPACIO . "\n\n"
        . "COMPARTE TU MATERIAL\n\n"
        . ($pasada
            ? "Comparte las fotografías y videos de la jornada para conservar la memoria del centro y mostrar lo que hacemos juntos."
            : "Envíanos el afiche para difundir la actividad. Después podrás utilizar el mismo enlace para compartir fotografías y videos.") . "\n\n"
        . "Puedes subir los archivos directamente a tu carpeta privada, sin iniciar sesión ni crear un Drive. No se publicarán automáticamente.\n\n"
        . archivo_enlace($c) . "\n\n"
        . ($pasada ? '' : "KIT DE DIFUSIÓN\n\n"
            . "Encuentra nuestros logos, recursos de difusión y redes sociales en el kit. Recuerda etiquetarnos como " . INSTAGRAM_CENTRO . ".\n\n"
            . url_base() . "/difusion/\n\n")
        . "Si tienes alguna duda, responde este correo.\n\nSaludos,\nCentro Cultural Primero de Mayo";
}

/* Correo de bienvenida a la carpeta (al crearla o al reenviar el enlace). */
function archivo_enviar_enlace(array $c): bool {
    return archivo_correo($c, 'Comparte el material de tu actividad', archivo_texto_enlace($c));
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
