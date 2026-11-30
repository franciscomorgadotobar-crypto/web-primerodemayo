<?php
/* Exportación ZIP de imágenes almacenadas en media/. No accede al archivo privado. */
function galeria_zip_error(int $codigo, string $mensaje): void {
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    exit($mensaje);
}
function galeria_zip_nombre(string $texto, string $respaldo): string {
    $texto = preg_replace('/[^\p{L}\p{N} ._-]+/u', '-', $texto) ?? '';
    $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? '', " .-_\t\n\r");
    return $texto === '' ? $respaldo : mb_substr($texto, 0, 70, 'UTF-8');
}
function galeria_zip(PDO $pdo, bool $privada, string $modo, string $alcance): void {
    $tipos = ['evento' => 'Actividades', 'exposicion' => 'Exposiciones', 'noticia' => 'Noticias'];
    if ($privada) $tipos['educacion'] = 'Educación';
    if (!in_array($modo, ['carpetas', 'plano'], true) ||
        !in_array($alcance, array_merge(['todas'], array_keys($tipos), $privada ? ['sin-usar'] : []), true)) {
        galeria_zip_error(400, 'Selecciona un formato y un alcance válidos.');
    }
    if (!class_exists('ZipArchive')) galeria_zip_error(503, 'El servidor no tiene habilitada la exportación ZIP.');
    $medios = [];
    foreach ($pdo->query('SELECT id, archivo, original FROM medios ORDER BY id') as $m) $medios[(int)$m['id']] = $m;
    $sql = 'SELECT id, tipo, titulo, datos, imagen_id, galeria FROM contenidos';
    if (!$privada) $sql .= " WHERE estado = 'publicado' AND tipo IN ('evento','exposicion','noticia')";
    $sql .= ' ORDER BY id';
    $usados = []; $entradas = []; $planos = [];
    $agregar = function (int $id, string $carpeta, string $titulo) use (&$entradas, &$planos, $medios, $modo, $privada) {
        if (!isset($medios[$id])) return;
        $m = $medios[$id];
        if ($modo === 'plano' && isset($planos[$id])) return;
        $ext = strtolower(pathinfo($m['archivo'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['webp', 'jpg', 'jpeg', 'png'], true)) return;
        // En el ZIP público no se divulga el nombre original de la subida.
        $base = $privada ? pathinfo((string)$m['original'], PATHINFO_FILENAME) : $titulo;
        $nombre = galeria_zip_nombre($base, 'Foto') . '-' . $id . '.' . $ext;
        $entrada = $modo === 'carpetas' ? $carpeta . '/' . $nombre : $nombre;
        $entradas[$entrada] = $m['archivo'];
        $planos[$id] = true;
    };
    foreach ($pdo->query($sql) as $c) {
        $d = json_decode($c['datos'] ?? '{}', true) ?: [];
        $variantes = $privada ? [$d['miniatura_id'] ?? 0, $d['portada_id'] ?? 0] : [];
        $ids = array_unique(array_filter(array_map('intval', array_merge([(int)$c['imagen_id']], $variantes, (array)json_decode($c['galeria'] ?? '[]', true)))));
        foreach ($ids as $id) $usados[$id] = true;
        if (!isset($tipos[$c['tipo']]) || ($alcance !== 'todas' && $alcance !== $c['tipo'])) continue;
        $d = json_decode($c['datos'] ?? '{}', true) ?: [];
        $fecha = (string)($d['dia'] ?? $d['desde'] ?? $d['fecha'] ?? '');
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha) ? $fecha . ' ' : '';
        $carpeta = $tipos[$c['tipo']] . '/' . $fecha . galeria_zip_nombre($c['titulo'], 'Publicación') . ' (' . (int)$c['id'] . ')';
        foreach ($ids as $id) $agregar($id, $carpeta, $c['titulo']);
    }
    if ($privada && in_array($alcance, ['todas', 'sin-usar'], true)) {
        foreach ($medios as $id => $m) if (!isset($usados[$id])) $agregar($id, 'Sin asignar', 'Foto');
    }
    if (!$entradas) galeria_zip_error(404, 'No hay imágenes disponibles para esta selección.');
    $raiz = realpath(dirname(__DIR__) . '/media');
    if ($raiz === false) galeria_zip_error(404, 'No se encontró la biblioteca de imágenes.');
    $archivos = []; $peso = 0;
    $limite = $privada ? 1024 * 1024 * 1024 : 200 * 1024 * 1024;
    foreach ($entradas as $nombre => $ruta) {
        $abs = realpath($raiz . '/' . $ruta);
        if ($abs === false || !str_starts_with($abs, $raiz . DIRECTORY_SEPARATOR) || !is_file($abs) || !is_readable($abs)) {
            galeria_zip_error(409, 'Una imagen ya no está disponible. Actualiza la galería y vuelve a intentar.');
        }
        $bytes = filesize($abs);
        if ($bytes === false) galeria_zip_error(409, 'No se pudo leer una imagen.');
        $peso += $bytes;
        if ($peso > $limite) galeria_zip_error(413, 'La selección es demasiado grande para un ZIP. Descarga por categoría o usa el formato sin carpetas.');
        $archivos[$nombre] = $abs;
    }
    if (count($archivos) > 10000) galeria_zip_error(413, 'Hay demasiadas imágenes. Descarga por categoría.');
    @set_time_limit(120);
    $tmp = tempnam(sys_get_temp_dir(), 'ccpm-galeria-');
    if ($tmp === false) galeria_zip_error(503, 'No se pudo preparar la descarga.');
    register_shutdown_function(static function () use ($tmp) { @unlink($tmp); });
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) galeria_zip_error(503, 'No se pudo crear el ZIP.');
    foreach ($archivos as $nombre => $abs) {
        if (!$zip->addFile($abs, $nombre) || !$zip->setCompressionName($nombre, ZipArchive::CM_STORE)) {
            $zip->close();
            galeria_zip_error(503, 'No se pudo añadir una imagen al ZIP.');
        }
    }
    if (!$zip->close()) galeria_zip_error(503, 'No se pudo finalizar el ZIP.');
    clearstatcache(true, $tmp);
    $nombre = 'CC1M-fotos-' . $alcance . '-' . $modo . '-' . date('Y-m-d') . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Content-Length: ' . filesize($tmp));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($tmp);
    exit;
}
