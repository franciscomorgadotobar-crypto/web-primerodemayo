<?php
/* Definición de los módulos de contenido y funciones de la biblioteca de fotos. */

const ESTADOS_CONTENIDO = ['borrador' => 'Borrador', 'revision' => 'En revisión', 'publicado' => 'Publicado', 'archivado' => 'Archivado'];

/* Campos de cada módulo. tipo: text | textarea | date | time | select | check */
const MODULOS = [
    'evento' => [
        'nombre' => 'Agenda y actividades', 'singular' => 'evento', 'nuevo' => 'Nuevo evento',
        'campos' => [
            'tipo'    => ['Etiqueta (ej.: Concierto, Taller, Conversatorio)', 'text', true],
            'cat'     => ['Categoría', 'select', true, ['actividades' => 'Actividades', 'musica' => 'Música', 'eventos' => 'Eventos']],
            'dia'     => ['Fecha', 'date', true],
            'hora'    => ['Hora de inicio (vacío = por confirmar)', 'time', false],
            'horaFin' => ['Hora de término', 'time', false],
            'lugar'   => ['Lugar o sala', 'text', false],
            'desc'    => ['Resumen (aparece en la tarjeta)', 'textarea', true],
        ],
        'orden' => "JSON_UNQUOTE(JSON_EXTRACT(datos,'$.dia')) DESC",
        'fecha' => 'dia',
    ],
    'exposicion' => [
        'nombre' => 'Exposiciones', 'singular' => 'exposición', 'nuevo' => 'Nueva exposición',
        'campos' => [
            'sub'       => ['Subtítulo', 'text', true],
            'sala'      => ['Sala', 'text', true],
            'horario'   => ['Horario (ej.: 10:00 a 19:00)', 'text', true],
            'desde'     => ['Desde', 'date', true],
            'hasta'     => ['Hasta', 'date', true],
            'entrada'   => ['Entrada (ej.: Entrada liberada)', 'text', true],
            'desc'      => ['Resumen (aparece en la tarjeta)', 'textarea', true],
            'destacada' => ['Destacar en la portada', 'check', false],
        ],
        'orden' => "JSON_UNQUOTE(JSON_EXTRACT(datos,'$.desde')) DESC",
        'fecha' => 'desde',
    ],
    'noticia' => [
        'nombre' => 'Noticias', 'singular' => 'noticia', 'nuevo' => 'Nueva noticia',
        'campos' => [
            'fecha'  => ['Fecha de la noticia', 'date', true],
            'bajada' => ['Bajada (resumen corto)', 'textarea', true],
        ],
        'orden' => "JSON_UNQUOTE(JSON_EXTRACT(datos,'$.fecha')) DESC",
        'fecha' => 'fecha',
    ],
    'educacion' => [
        'nombre' => 'Educación', 'singular' => 'programa', 'nuevo' => 'Nuevo programa o recurso',
        'campos' => [
            'tipo' => ['Etiqueta (ej.: Visitas mediadas, Material educativo)', 'text', true],
            'desc' => ['Descripción', 'textarea', true],
            'ruta' => ['Enlace «Ver más» (opcional, ej.: #/contacto o https://…)', 'text', false],
        ],
        'orden' => 'orden ASC',
        'fecha' => null,
    ],
];

function puede_publicar(): bool { return in_array(usuario()['rol'] ?? '', ['admin', 'editor'], true); }

function badge_contenido(string $e): string {
    $cls = ['borrador' => '', 'revision' => 'pendiente', 'publicado' => 'aprobada', 'archivado' => 'cancelada'][$e] ?? '';
    return '<span class="status ' . $cls . '">' . h(ESTADOS_CONTENIDO[$e] ?? $e) . '</span>';
}

function hist_contenido(int $cid, string $accion, string $detalle = ''): void {
    $u = usuario();
    db()->prepare("INSERT INTO contenido_historial (contenido_id, accion, detalle, usuario_id, autor, creada) VALUES (?, ?, ?, ?, ?, NOW())")
        ->execute([$cid, $accion, mb_substr($detalle, 0, 500), $u['id'] ?? null, $u['nombre'] ?? 'Sistema']);
}

/* ---------- Biblioteca de fotos ---------- */
const MEDIA_MAX_BYTES = 12 * 1024 * 1024;
const MEDIA_LADO_MAX = 1600;
const MEDIA_LADO_MINI = 480;

function media_dir(): string { return dirname(__DIR__) . '/media'; }
function media_url(string $archivo): string { return '/media/' . $archivo; }

function medio(int $id): ?array {
    static $cache = [];
    if (!$id) return null;
    if (!array_key_exists($id, $cache)) {
        $st = db()->prepare("SELECT * FROM medios WHERE id = ?");
        $st->execute([$id]);
        $cache[$id] = $st->fetch() ?: null;
    }
    return $cache[$id];
}

/* Guarda una imagen subida: valida que sea JPG/PNG/WEBP real, la reduce y la convierte. Devuelve el id o un mensaje de error. */
function guardar_imagen(array $f, string $alt = ''): int|string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return match ($f['error'] ?? 0) { UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'La foto es demasiado grande.', UPLOAD_ERR_NO_FILE => 'No se recibió ninguna foto.', default => 'No se pudo subir la foto.' };
    }
    if ($f['size'] > MEDIA_MAX_BYTES) return 'La foto supera los 12 MB.';
    $info = @getimagesize($f['tmp_name']);
    $tipos = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'];
    if (!$info || !isset($tipos[$info[2]])) return 'Solo se aceptan fotos JPG, PNG o WEBP.';
    if (!function_exists('imagecreatetruecolor')) return 'El servidor no tiene la librería de imágenes (GD) habilitada.';
    $src = @($tipos[$info[2]])($f['tmp_name']);
    if (!$src) return 'La foto está dañada o no se pudo leer.';

    // Corrige la orientación de fotos de celular.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
    }

    $sub = date('Y/m');
    $dir = media_dir() . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) return 'No se pudo crear la carpeta de fotos.';
    asegurar_htaccess_media();
    $base = bin2hex(random_bytes(8));
    $ext = function_exists('imagewebp') ? 'webp' : 'jpg';

    $escribir = function ($img, int $lado, string $ruta) use ($ext) {
        $w = imagesx($img); $hgt = imagesy($img);
        $k = min(1, $lado / max($w, $hgt));
        $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($hgt * $k));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $hgt);
        $ok = $ext === 'webp' ? imagewebp($dst, $ruta, 82) : imagejpeg($dst, $ruta, 84);
        imagedestroy($dst);
        return $ok ? [$nw, $nh] : null;
    };
    $grande = "{$sub}/{$base}.{$ext}";
    $mini = "{$sub}/{$base}-mini.{$ext}";
    $dim = $escribir($src, MEDIA_LADO_MAX, media_dir() . "/{$grande}");
    $okMini = $escribir($src, MEDIA_LADO_MINI, media_dir() . "/{$mini}");
    imagedestroy($src);
    if (!$dim || !$okMini) return 'No se pudo guardar la foto.';

    db()->prepare("INSERT INTO medios (archivo, miniatura, original, ancho, alto, bytes, alt, subido_por, creado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())")
        ->execute([$grande, $mini, limpiar((string)$f['name'], 200), $dim[0], $dim[1], (int)filesize(media_dir() . "/{$grande}"), limpiar($alt, 250), usuario()['id'] ?? null]);
    return (int)db()->lastInsertId();
}

function asegurar_htaccess_media(): void {
    $ht = media_dir() . '/.htaccess';
    if (is_file($ht)) return;
    @file_put_contents($ht, "# Solo imágenes: nunca ejecutar scripts en esta carpeta\nOptions -Indexes\nRemoveHandler .php .phtml .phar\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\n<IfModule mod_headers.c>\n  Header set Cache-Control \"public, max-age=2592000\"\n</IfModule>\n");
}

/* ¿Dónde se usa una foto? (para no borrar fotos en uso) */
function usos_medio(int $id): int {
    $st = db()->prepare("SELECT COUNT(*) FROM contenidos WHERE imagen_id = ? OR JSON_CONTAINS(galeria, ?)");
    $st->execute([$id, (string)$id]);
    return (int)$st->fetchColumn();
}
