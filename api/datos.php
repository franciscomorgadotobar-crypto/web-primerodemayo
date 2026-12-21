<?php
/* Contenido PUBLICADO para el sitio público, como JavaScript:
   define window.CCPM_DATOS (exposiciones, actividades, noticias, educacion) y window.CCPM_AGENDA.
   Si esto falla, el sitio usa el contenido de respaldo escrito en app.js / datos-agenda.js. */
require dirname(__DIR__) . '/agendar/api/_comun.php';

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

try {
    $pdo = db();
    require_once __DIR__ . '/_secciones.php';
    $medios = [];
    foreach ($pdo->query("SELECT id, archivo, miniatura, alt FROM medios") as $m) $medios[(int)$m['id']] = $m;
    $foto = fn($id) => isset($medios[(int)$id]) ? ['url' => '/media/' . $medios[(int)$id]['archivo'], 'mini' => '/media/' . $medios[(int)$id]['miniatura'], 'alt' => $medios[(int)$id]['alt']] : null;

    $hoy = date('Y-m-d');
    $salida = ['exposiciones' => [], 'actividades' => [], 'noticias' => [], 'educacion' => []];
    $clave = ['exposicion' => 'exposiciones', 'evento' => 'actividades', 'noticia' => 'noticias', 'educacion' => 'educacion'];
    $filas = $pdo->query("SELECT tipo, slug, titulo, datos, cuerpo, imagen_id, galeria, publicado, creado FROM contenidos WHERE estado = 'publicado' ORDER BY tipo, CASE WHEN tipo = 'educacion' THEN COALESCE(publicado, creado) END DESC, CASE WHEN tipo = 'educacion' THEN id END DESC, orden, id")->fetchAll();
    foreach ($filas as $c) {
        $it = (json_decode($c['datos'], true) ?: []);
        $it = ['id' => $c['slug'], 'titulo' => $c['titulo']] + $it;
        if ($c['tipo'] === 'educacion' && empty($it['fecha_publicacion'])) {
            $it['fecha_publicacion'] = substr((string)($c['publicado'] ?? $c['creado']), 0, 10);
        }
        if ($c['cuerpo'] !== '') $it['cuerpo'] = $c['cuerpo'];
        $interior = $foto($c['imagen_id']);
        $miniatura = $foto($it['miniatura_id'] ?? 0);
        $portada = $foto($it['portada_id'] ?? 0);
        $franja = $foto($it['franja_id'] ?? 0);
        unset($it['miniatura_id'], $it['portada_id'], $it['franja_id']);
        if ($franja) $it['imgFranja'] = $franja;
        foreach (['franja_x', 'franja_y'] as $k) $it[$k] = max(0, min(100, (int)($it[$k] ?? 50)));
        if ($f = $interior ?: $portada ?: $miniatura) $it['img'] = $f;
        if ($miniatura) $it['imgMiniatura'] = $miniatura;
        if ($portada) $it['imgPortada'] = $portada;
        $gal = array_values(array_filter(array_map($foto, json_decode($c['galeria'], true) ?: [])));
        if ($gal) $it['galeria'] = $gal;
        if ($c['tipo'] === 'exposicion') {
            $it['futura'] = ($it['desde'] ?? '') > $hoy;
            $it['anterior'] = ($it['hasta'] ?? '9999') < $hoy;
            $it['destacada'] = !empty($it['destacada']);
        }
        if ($c['tipo'] === 'evento') {
            $it['hora'] = $it['hora'] ?? '';
            $permitidas = array_map('intval', array_merge([(int)$c['imagen_id']], (array)json_decode($c['galeria'], true)));
            $ids = array_slice(array_values(array_unique(array_intersect(array_map('intval', (array)($it['portada_fotos'] ?? [])), $permitidas))), 0, 3);
            $it['portada'] = array_values(array_filter(array_map($foto, $ids)));
            unset($it['portada_fotos']);
        }
        $salida[$clave[$c['tipo']]][] = $it;
    }
    usort($salida['noticias'], fn($a, $b) => strcmp($b['fecha'] ?? '', $a['fecha'] ?? ''));
    usort($salida['exposiciones'], fn($a, $b) => strcmp($a['hasta'] ?? '', $b['hasta'] ?? ''));

    $salida['secciones_home'] = secciones_home($pdo);
    require_once __DIR__ . '/_anden.php';
    $salida['anden'] = [];
    if ($salida['secciones_home']['el_anden']) {
        try { $salida['anden'] = anden_publicas($pdo); }
        catch (Throwable $e) { error_log('anden catálogo: '.$e->getMessage()); }
    }
    $j = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    echo "window.CCPM_DATOS = " . $j($salida) . ";\n";
    echo "window.CCPM_AGENDA = { actividades: window.CCPM_DATOS.actividades, cerrados: " . $j(CERRADOS) . " };\n";
} catch (Throwable $e) {
    error_log('api/datos: ' . $e->getMessage());
    echo "/* contenido dinámico no disponible: se usa el respaldo */\n";
}
