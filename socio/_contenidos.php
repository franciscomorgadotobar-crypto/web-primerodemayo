<?php
/* Definición de los módulos de contenido y funciones de la biblioteca de fotos. */

require_once __DIR__ . '/_recuperacion.php';

const ESTADOS_CONTENIDO = ['borrador' => 'Borrador', 'revision' => 'En revisión', 'publicado' => 'Publicado', 'archivado' => 'Archivado'];

/* Campos de cada módulo. tipo: text | textarea | date | time | select | check */
const MODULOS = [
    'evento' => [
        'nombre' => 'Agenda y actividades', 'singular' => 'evento', 'nuevo' => 'Nuevo evento',
        'campos' => [
            'subtitulo' => ['Subtítulo editorial (opcional)', 'text', false],
            'tipo'    => ['Etiqueta (ej.: Concierto, Taller, Conversatorio)', 'text', true],
            'cat'     => ['Categoría', 'select', true, ['actividades' => 'Actividades', 'musica' => 'Música', 'eventos' => 'Eventos']],
            'dia'     => ['Fecha', 'date', true],
            'hora'    => ['Hora de inicio (vacío = por confirmar)', 'time', false],
            'horaFin' => ['Hora de término', 'time', false],
            'externa' => ['Actividad externa (no reserva espacios del centro)', 'check', false],
            'ocultar_asifue' => ['Ocultar de «Así fue» en la portada (mantener en el historial público)', 'check', false],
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
            'subtitulo' => ['Subtítulo editorial (opcional)', 'text', false],
            'fecha'  => ['Fecha de la noticia', 'date', true],
            'bajada' => ['Bajada (resumen corto)', 'textarea', true],
        ],
        'orden' => "JSON_UNQUOTE(JSON_EXTRACT(datos,'$.fecha')) DESC",
        'fecha' => 'fecha',
    ],
    'educacion' => [
        'nombre' => 'Educación', 'singular' => 'programa', 'nuevo' => 'Nuevo programa o recurso',
        'campos' => [
            'subtitulo' => ['Subtítulo editorial (opcional)', 'text', false],
            'tipo' => ['Etiqueta (ej.: Visitas mediadas, Material educativo)', 'text', true],
            'desc' => ['Descripción', 'textarea', true],
            'ruta' => ['Enlace «Ver más» (opcional, ej.: #/contacto o https://…)', 'text', false],
            'autor' => ['Autor (firma pública)', 'text', false],
            'fecha_publicacion' => ['Fecha de publicación (automática si se deja en blanco)', 'date', false],
            'fuente' => ['Fuentes', 'textarea', false],
        ],
        'orden' => 'COALESCE(publicado, creado) DESC, id DESC',
        'fecha' => null,
    ],
];

function puede_publicar(): bool { return in_array(usuario()['rol'] ?? '', ['admin', 'editor'], true); }

function badge_contenido(string $e): string {
    $cls = ['borrador' => '', 'revision' => 'pendiente', 'publicado' => 'aprobada', 'archivado' => 'cancelada'][$e] ?? '';
    return '<span class="status ' . $cls . '">' . h(ESTADOS_CONTENIDO[$e] ?? $e) . '</span>';
}

function hist_contenido(int $cid, string $accion, string $detalle = '', ?array $actor = null): void {
    $u = $actor ?? usuario();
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
function guardar_imagen(array $f, string $alt = '', ?array $actor = null): int|string {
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
        ->execute([$grande, $mini, limpiar((string)$f['name'], 200), $dim[0], $dim[1], (int)filesize(media_dir() . "/{$grande}"), limpiar($alt, 250), ($actor ?? usuario())['id'] ?? null]);
    return (int)db()->lastInsertId();
}

function asegurar_htaccess_media(): void {
    $ht = media_dir() . '/.htaccess';
    if (is_file($ht)) return;
    @file_put_contents($ht, "# Solo imágenes: nunca ejecutar scripts en esta carpeta\nOptions -Indexes\nRemoveHandler .php .phtml .phar\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\n<IfModule mod_headers.c>\n  Header set Cache-Control \"public, max-age=2592000\"\n</IfModule>\n");
}

/* ¿Dónde se usa una foto? (para no borrar fotos en uso) */
function usos_medio(int $id): int {
    $st = db()->prepare("SELECT COUNT(*) FROM contenidos WHERE imagen_id = ? OR JSON_CONTAINS(galeria, ?) OR JSON_CONTAINS(datos, ?, '$.miniatura_id') OR JSON_CONTAINS(datos, ?, '$.portada_id') OR JSON_CONTAINS(datos, ?, '$.franja_id')");
    $st->execute([$id, (string)$id, (string)$id, (string)$id, (string)$id]);
    $n = (int)$st->fetchColumn();
    $st = db()->prepare("SELECT (SELECT COUNT(*) FROM contenido_versiones WHERE JSON_CONTAINS(medios, ?)) + (SELECT COUNT(*) FROM contenido_autoguardados WHERE consumido=0 AND JSON_CONTAINS(medios, ?))");
    $st->execute([(string)$id,(string)$id]);
    return $n + (int)$st->fetchColumn();
}

/* Motor editorial compartido por Soy socio y la API autenticada. */
function validar_contenido_editorial(string $tipo, string $titulo, array $campos, string $destino): array {
    $mod = MODULOS[$tipo];
    $errores = [];
    $nuevos = [];
    foreach ($mod['campos'] as $k => [$label, $t]) {
        $v = $campos[$k] ?? '';
        if ($t === 'check') { $nuevos[$k] = in_array($v, [true, 1, '1', 'on'], true); continue; }
        $v = limpiar((string)$v, $t === 'textarea' ? 3000 : 300);
        if ($t === 'date' && $v !== '' && !fecha_valida($v)) { $errores[] = "«{$label}» no es una fecha válida."; $v = ''; }
        if ($t === 'time' && $v !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) { $errores[] = "«{$label}» no es una hora válida."; $v = ''; }
        if ($t === 'select' && $v !== '' && !isset($mod['campos'][$k][3][$v])) $v = '';
        $nuevos[$k] = $v;
    }
    foreach (['miniatura_id', 'portada_id', 'franja_id'] as $k) {
        if (!array_key_exists($k, $campos)) continue;
        $v = $campos[$k];
        if ($v !== null && (!is_int($v) || $v <= 0 || !medio($v))) $errores[] = "Imagen no válida para {$k}.";
        else $nuevos[$k] = $v;
    }
    foreach (['franja_x', 'franja_y'] as $k) {
        if (!array_key_exists($k, $campos)) continue;
        $v = $campos[$k];
        if (!is_int($v) || $v < 0 || $v > 100) $errores[] = 'La posición de la franja debe estar entre 0 y 100.';
        else $nuevos[$k] = $v;
    }
    if ($tipo === 'evento' && array_key_exists('portada_fotos', $campos)) {
        $ids = $campos['portada_fotos'];
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > 3 || array_filter($ids, fn($v) => !is_int($v) || $v <= 0)) {
            $errores[] = 'Fotos de portada inválidas: selecciona hasta tres identificadores.';
        } else $nuevos['portada_fotos'] = array_values(array_unique($ids));
    }
    if ($tipo === 'educacion' && $nuevos['ruta'] !== '' && !preg_match('~^(#/[\w-]*|https?://\S+)$~', $nuevos['ruta'])) { $errores[] = 'El enlace debe empezar con #/ o https://'; }
    if ($tipo === 'exposicion' && $nuevos['desde'] && $nuevos['hasta'] && $nuevos['hasta'] < $nuevos['desde']) $errores[] = '«Hasta» no puede ser anterior a «Desde».';
    if ($tipo === 'evento' && $nuevos['hora'] && $nuevos['horaFin'] && $nuevos['horaFin'] <= $nuevos['hora']) $errores[] = 'La hora de término debe ser posterior a la de inicio.';
    if (mb_strlen($titulo) < 3) $errores[] = 'Escribe un título.';

    if ($destino !== 'borrador') {
        foreach ($mod['campos'] as $k => [$label, $t, $req]) if ($req && $t !== 'check' && ($nuevos[$k] ?? '') === '') $errores[] = "Completa «{$label}».";
    }

    return [$nuevos, $errores];
}

function evento_vinculado_interno(PDO $pdo, int $id): bool {
    if (!$id) return false;
    $st = $pdo->prepare("SELECT 1 FROM evento_material em JOIN archivo_carpetas a ON a.id=em.carpeta_id JOIN agenda_solicitudes s ON s.id=a.solicitud_id WHERE em.contenido_id=? AND s.interna=1 LIMIT 1");
    $st->execute([$id]);
    return (bool)$st->fetchColumn();
}

function guardar_contenido_editorial(PDO $pdo, string $tipo, string $titulo, string $cuerpo, array $nuevos, ?int $imagenId, array $gal, string $destino, array $u, int $id = 0, ?string $slugSolicitado = null): int {
        if ($id) contenido_versionar($pdo,$id,'Antes de guardar',$u);
        if ($destino === 'publicado' && evento_vinculado_interno($pdo, $id)) {
            throw new DomainException('Esta publicación está vinculada a una solicitud interna. Desmarca Evento interno antes de publicarla.');
        }
        if ($tipo === 'exposicion' && !empty($nuevos['destacada']) && $destino === 'publicado') {
            // Solo una exposición destacada en la portada
            $q=$pdo->prepare("SELECT id FROM contenidos WHERE tipo='exposicion' AND id<>? AND eliminado_en IS NULL AND JSON_UNQUOTE(JSON_EXTRACT(datos,'$.destacada'))='true' FOR UPDATE");
            $q->execute([$id]); $otros=$q->fetchAll(PDO::FETCH_COLUMN);
            foreach ($otros as $otro) {
                contenido_versionar($pdo,(int)$otro,'Antes de cambiar portada',$u);
                $pdo->prepare("UPDATE contenidos SET datos=JSON_SET(datos,'$.destacada',false),actualizado=NOW(),actualizado_por=? WHERE id=?")->execute([$u['id'],$otro]);
                contenido_versionar($pdo,(int)$otro,'Cambio de portada',$u);
            }
        }
        if ($tipo === 'evento') {
            // Una edición vía API que no modifica la selección conserva las portadas existentes.
            if (!array_key_exists('portada_fotos', $nuevos) && $id) {
                $st = $pdo->prepare("SELECT datos FROM contenidos WHERE id = ?");
                $st->execute([$id]);
                $previos = json_decode((string)$st->fetchColumn(), true) ?: [];
                $nuevos['portada_fotos'] = $previos['portada_fotos'] ?? [];
            }
            $permitidas = array_map('intval', array_merge($imagenId ? [$imagenId] : [], $gal));
            $nuevos['portada_fotos'] = array_slice(array_values(array_unique(array_intersect(array_map('intval', (array)($nuevos['portada_fotos'] ?? [])), $permitidas))), 0, 3);
        }
        // Las ediciones de texto mediante API no deben borrar las variantes.
        if ($id && array_diff(['miniatura_id', 'portada_id', 'franja_id', 'franja_x', 'franja_y'], array_keys($nuevos))) {
            $st = $pdo->prepare("SELECT datos FROM contenidos WHERE id = ?");
            $st->execute([$id]);
            $previos = json_decode((string)$st->fetchColumn(), true) ?: [];
            foreach (['miniatura_id', 'portada_id', 'franja_id', 'franja_x', 'franja_y'] as $k) if (!array_key_exists($k, $nuevos) && isset($previos[$k])) $nuevos[$k] = $previos[$k];
        }
        $json = json_encode($nuevos, JSON_UNESCAPED_UNICODE);
        $galJson = json_encode($gal);
        if ($id) {
            $pdo->prepare("UPDATE contenidos SET titulo = ?, datos = ?, cuerpo = ?, imagen_id = ?, galeria = ?, estado = ?, actualizado = NOW(), actualizado_por = ?,
                           publicado = IF(? = 1 AND publicado IS NULL, NOW(), publicado) WHERE id = ?")
                ->execute([$titulo, $json, $cuerpo, $imagenId, $galJson, $destino, $u['id'], (int)($destino === 'publicado'), $id]);
        } else {
            $base = $slugSolicitado ?? slug_de($titulo); $slug = $base; $n = 2;
            $ex = $pdo->prepare("SELECT COUNT(*) FROM contenidos WHERE tipo = ? AND slug = ?");
            while (true) { $ex->execute([$tipo, $slug]); if (!(int)$ex->fetchColumn()) break; if ($slugSolicitado !== null) throw new DomainException('El identificador ya existe.'); $slug = "{$base}-" . $n++; }
            $orden = (int)$pdo->query("SELECT COALESCE(MAX(orden),0)+1 FROM contenidos WHERE tipo = " . $pdo->quote($tipo))->fetchColumn();
            $pdo->prepare("INSERT INTO contenidos (tipo, slug, titulo, estado, datos, cuerpo, imagen_id, galeria, orden, creado, creado_por, actualizado, actualizado_por, publicado)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW(), ?, IF(? = 1, NOW(), NULL))")
                ->execute([$tipo, $slug, $titulo, $destino, $json, $cuerpo, $imagenId, $galJson, $orden, $u['id'], $u['id'], (int)($destino === 'publicado')]);
            $id = (int)$pdo->lastInsertId();
        }
        contenido_versionar($pdo,$id,'Guardado',$u);
        hist_contenido($id, $destino === 'publicado' ? 'publicado' : ($destino === 'revision' ? 'enviado a revisión' : 'guardado como borrador'), '', $u);
    return $id;
}


/* Reasignación de módulo: conserva ID, slug, texto, imágenes, autoría e historial.
   Siempre queda como borrador para completar los campos propios de la nueva sección.
   El llamador debe validar permisos y abrir la transacción antes de invocar. */
function mover_contenido_editorial(PDO $pdo, array $c, string $nuevoTipo, array $campos, array $actor, string $vistaDestino = ''): int {
    $id = (int)$c['id'];
    $d = json_decode($c['datos'], true) ?: [];
    $vistaOrigen = $c['tipo'] === 'evento' ? (!empty($d['dia']) && $d['dia'] < date('Y-m-d') ? 'asi-fue' : 'agenda') : '';
    if ($vistaDestino !== '' && ($nuevoTipo !== 'evento' || !in_array($vistaDestino, ['asi-fue', 'agenda'], true))) throw new DomainException('Destino inválido.');
    if (!isset(MODULOS[$nuevoTipo]) || ($nuevoTipo === $c['tipo'] && ($vistaDestino === '' || $vistaDestino === $vistaOrigen))) throw new DomainException('Selecciona una sección diferente.');
    if ($vistaDestino !== '') {
        $dia = $campos['dia'] ?? '';
        if (!is_string($dia) || !fecha_valida($dia) || ($vistaDestino === 'asi-fue' ? $dia >= date('Y-m-d') : $dia < date('Y-m-d'))) {
            throw new DomainException($vistaDestino === 'asi-fue' ? 'Para «Así fue», indica una fecha de realización anterior a hoy.' : 'Para Agenda, indica una fecha de hoy o posterior.');
        }
    }
    $base = array_intersect_key($d, MODULOS[$nuevoTipo]['campos'] + ['miniatura_id' => true, 'portada_id' => true, 'franja_id' => true, 'franja_x' => true, 'franja_y' => true]);
    // Conserva el subtítulo editorial al cambiar de sección.
    if ($nuevoTipo === 'exposicion' && empty($base['sub'])) $base['sub'] = $d['subtitulo'] ?? '';
    if ($nuevoTipo !== 'exposicion' && empty($base['subtitulo'])) $base['subtitulo'] = $d['sub'] ?? '';
    // La etiqueta de actividad/recurso y el resumen pueden tener distintos nombres.
    if (isset(MODULOS[$nuevoTipo]['campos']['desc']) && empty($base['desc'])) $base['desc'] = $d['bajada'] ?? $d['sub'] ?? '';
    if ($nuevoTipo === 'noticia') {
        $base['bajada'] = $d['desc'] ?? $d['sub'] ?? '';
        $base['fecha'] = $d['dia'] ?? $d['desde'] ?? date('Y-m-d');
    }
    if ($nuevoTipo === 'evento') {
        if ($c['tipo'] !== 'evento') {
            $base['dia'] = $d['fecha'] ?? $d['desde'] ?? '';
            $base['cat'] = 'actividades';
            if (empty($base['tipo'])) $base['tipo'] = 'Actividad';
        } else {
            if (array_key_exists('portada_fotos', $d)) $base['portada_fotos'] = $d['portada_fotos'];
        }
    }
    if ($nuevoTipo === 'exposicion') $base['desde'] = $d['dia'] ?? $d['fecha'] ?? '';
    if ($nuevoTipo === 'educacion' && empty($base['tipo'])) $base['tipo'] = 'Recurso educativo';
    $base = array_replace($base, $campos);
    [$datos, $errores] = validar_contenido_editorial($nuevoTipo, $c['titulo'], $base, 'borrador');
    if ($errores) throw new DomainException(implode(' ', $errores));
    $st = $pdo->prepare("SELECT id FROM contenidos WHERE tipo = ? AND slug = ? AND id <> ?");
    $st->execute([$nuevoTipo, $c['slug'], $id]);
    if ($st->fetchColumn()) throw new DomainException('Ya existe ese identificador en la sección de destino.');
    $st = $pdo->prepare("SELECT COALESCE(MAX(orden),0)+1 FROM contenidos WHERE tipo = ?");
    $st->execute([$nuevoTipo]); $orden = (int)$st->fetchColumn();
    contenido_versionar($pdo,$id,'Antes de mover',$actor);
    $pdo->prepare("UPDATE contenidos SET tipo = ?, datos = ?, estado = 'borrador', orden = ?, actualizado = NOW(), actualizado_por = ?, publicado = NULL WHERE id = ?")
        ->execute([$nuevoTipo, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $orden, $actor['id'], $id]);
    $origen = $vistaOrigen === 'asi-fue' ? 'Así fue' : ($vistaOrigen === 'agenda' ? 'Agenda y próximas actividades' : MODULOS[$c['tipo']]['nombre']);
    $destino = $vistaDestino === 'asi-fue' ? 'Así fue' : ($vistaDestino === 'agenda' ? 'Agenda y próximas actividades' : MODULOS[$nuevoTipo]['nombre']);
    contenido_versionar($pdo,$id,'Cambio de sección',$actor);
    hist_contenido($id, 'cambio de sección', $origen . ' → ' . $destino, $actor);
    return $id;
}

/* Envía a la papelera sin borrar el registro, sus imágenes ni asociaciones.
   No se expone por el token editorial: solo la sesión autorizada del portal. */
function eliminar_contenido_editorial(PDO $pdo, array $c, array $actor): void {
    $id = (int)$c['id'];
    contenido_versionar($pdo,$id,'Antes de eliminar',$actor);
    hist_contenido($id, 'enviado a papelera', MODULOS[$c['tipo']]['nombre'] . ': ' . $c['titulo'] . ' [' . $c['slug'] . ']', $actor);
    $pdo->prepare("UPDATE contenidos SET estado='archivado',eliminado_en=NOW(),eliminado_por=?,actualizado=NOW(),actualizado_por=? WHERE id=?")->execute([$actor['id'],$actor['id'],$id]);
    contenido_versionar($pdo,$id,'Papelera',$actor);
}
