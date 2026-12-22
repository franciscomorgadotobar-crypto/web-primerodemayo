<?php
/* Entrada pública de detalle. El HTML inicial contiene metadatos reales sin ejecutar JavaScript. */
declare(strict_types=1);
require __DIR__ . '/agendar/api/_comun.php';

const SITIO_PUBLICO = 'https://culturasanbernardo.cl';
const NOMBRE_PUBLICO = 'Centro Cultural Primero de Mayo';
function og_esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function og_texto(string $s, int $max): string {
    $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
}
function og_error(int $codigo): void {
    http_response_code($codigo);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $msg = $codigo === 404 ? 'Publicación no encontrada' : 'Publicación temporalmente no disponible';
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $msg . '</title><link rel="stylesheet" href="/styles.css"><main class="contenedor seccion"><h1>' . $msg . '</h1><p><a href="/">Volver al Centro Cultural</a></p></main></html>';
    exit;
}

// Dos vistas sociales independientes. La cuadrada conserva el afiche completo;
// la horizontal mantiene la portada del sitio para Twitter/X.
function og_medio(array $medio, string $url, string $titulo, bool $cuadrado): array {
    $r = ['url'=>SITIO_PUBLICO . '/img/compartir.jpg','alt'=>NOMBRE_PUBLICO,'mime'=>'image/jpeg',
          'ancho'=>1200,'alto'=>630,'archivo'=>null,'info'=>null,'lector'=>null,'convertible'=>false,
          'id'=>0];
    if (empty($medio['archivo']) || !preg_match('~^[0-9]{4}/[0-9]{2}/[a-f0-9]+\\.(?:webp|jpe?g|png)$~iD', $medio['archivo'])) return $r;
    $archivo = __DIR__ . '/media/' . $medio['archivo'];
    $info = is_file($archivo) ? @getimagesize($archivo) : false;
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP], true)) return $r;
    $funciones = [IMAGETYPE_JPEG=>'imagecreatefromjpeg',IMAGETYPE_PNG=>'imagecreatefrompng',IMAGETYPE_WEBP=>'imagecreatefromwebp'];
    $lector = $funciones[$info[2]];
    $convertible = function_exists($lector) && function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
    $id = (int)$medio['imagen_id'];
    return ['url'=>$convertible ? $url . '/imagen-' . $id . '.jpg' . ($cuadrado ? '?formato=cuadrado-v1' : '') : SITIO_PUBLICO . '/media/' . $medio['archivo'],
            'alt'=>og_texto((string)($medio['alt'] ?: $titulo),250),
            'mime'=>$convertible ? 'image/jpeg' : $info['mime'],
            'ancho'=>$convertible ? ($cuadrado ? 800 : 1200) : $info[0],
            'alto'=>$convertible ? ($cuadrado ? 800 : 630) : $info[1],
            'archivo'=>$archivo,'info'=>$info,'lector'=>$lector,'convertible'=>$convertible,'id'=>$id];
}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache, must-revalidate');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!is_string($path) || !preg_match('~^/(actividad|noticia|exposicion|educacion)/([a-z0-9-]{1,120})(?:/imagen-([1-9][0-9]{0,9})\.jpg|/?)$~D', $path, $m)) og_error(404);
$ruta = $m[1]; $slug = $m[2]; $imagenPedida = $m[3] ?? null;
$tipo = ['actividad'=>'evento','noticia'=>'noticia','exposicion'=>'exposicion','educacion'=>'educacion'][$ruta];
try {
    $st = db()->prepare("SELECT c.titulo,c.datos,c.cuerpo,c.imagen_id,m.archivo,m.alt FROM contenidos c LEFT JOIN medios m ON m.id=c.imagen_id WHERE c.tipo=? AND c.slug=? AND c.estado='publicado' LIMIT 1");
    $st->execute([$tipo,$slug]);
    $c = $st->fetch();
    if (!$c) og_error(404);
    $datos = json_decode($c['datos'], true) ?: [];
    // Portada horizontal para redes compatibles; interior para la vista cuadrada y el detalle.
    $interior = $c;
    $stMedio = db()->prepare("SELECT id AS imagen_id, archivo, alt FROM medios WHERE id = ?");
    $buscarMedio = function ($id) use ($stMedio) {
        if (!(int)$id) return null;
        $stMedio->execute([(int)$id]);
        return $stMedio->fetch() ?: null;
    };
    $portada = $buscarMedio($datos['portada_id'] ?? 0);
    $miniatura = $buscarMedio($datos['miniatura_id'] ?? 0);
    if (empty($interior['archivo'])) $interior = $portada ?: $miniatura ?: $interior;
    if ($portada || (empty($c['archivo']) && $miniatura)) $c = array_replace($c, $portada ?: $miniatura);
    $url = SITIO_PUBLICO . '/' . $ruta . '/' . $slug;
    $titulo = og_texto($c['titulo'], 200);
    $descripcion = og_texto((string)($datos['bajada'] ?? $datos['desc'] ?? $datos['sub'] ?? $c['cuerpo']), 240);
    if ($descripcion === '') $descripcion = $titulo . ' · ' . NOMBRE_PUBLICO;
    // WhatsApp y otros compactos recortan automáticamente una portada 2:1.
    // La imagen OG primaria es cuadrada y nunca recorta el afiche ni sus textos.
    $horizontal = og_medio($c, $url, $titulo, false);
    $social = og_medio($interior, $url, $titulo, true);
    if (!$social['id']) $social = og_medio($c, $url, $titulo, true);
    if ($imagenPedida !== null) {
        $cuadrado = ($_GET['formato'] ?? '') === 'cuadrado-v1';
        $medio = $cuadrado ? $social : $horizontal;
        if (!$medio['convertible'] || (string)$medio['id'] !== $imagenPedida) og_error(404);
        $lector = $medio['lector'];
        $src = @$lector($medio['archivo']);
        if (!$src) og_error(503);
        $ancho = $medio['ancho']; $alto = $medio['alto'];
        $info = $medio['info'];
        $dst = imagecreatetruecolor($ancho,$alto);
        if (!$dst) { imagedestroy($src); og_error(503); }
        imagefill($dst,0,0,imagecolorallocate($dst,245,242,235));
        // Ajuste proporcional, sin cortar texto de afiches.
        $k = min($ancho / $info[0],$alto / $info[1]);
        $w = max(1,(int)round($info[0]*$k)); $h = max(1,(int)round($info[1]*$k));
        imagecopyresampled($dst,$src,(int)(($ancho-$w)/2),(int)(($alto-$h)/2),0,0,$w,$h,$info[0],$info[1]);
        header('Content-Type: image/jpeg');
        imagejpeg($dst,null,88);
        imagedestroy($src); imagedestroy($dst);
        exit;
    }
    $meta = '<title>' . og_esc($titulo . ' | ' . NOMBRE_PUBLICO) . '</title>' . "\n"
        . '<link rel="canonical" href="' . og_esc($url) . '">' . "\n";
    $props = [
        'og:type'=>'article','og:site_name'=>NOMBRE_PUBLICO,'og:locale'=>'es_CL',
        'og:title'=>$titulo,'og:description'=>$descripcion,'og:url'=>$url,
        'og:image'=>$social['url'],'og:image:secure_url'=>$social['url'],'og:image:type'=>$social['mime'],
        'og:image:width'=>(string)$social['ancho'],'og:image:height'=>(string)$social['alto'],'og:image:alt'=>$social['alt']
    ];
    $names = ['description'=>$descripcion,'twitter:card'=>'summary_large_image','twitter:title'=>$titulo,'twitter:description'=>$descripcion,'twitter:image'=>$horizontal['url'],'twitter:image:alt'=>$horizontal['alt']];
    foreach ($props as $k=>$v) $meta .= '<meta property="' . $k . '" content="' . og_esc($v) . '">' . "\n";
    foreach ($names as $k=>$v) $meta .= '<meta name="' . $k . '" content="' . og_esc($v) . '">' . "\n";
    $html = file_get_contents(__DIR__ . '/index.html');
    if ($html === false) og_error(503);
    $html = preg_replace_callback('~<!-- META_PUBLICACION_INICIO -->.*?<!-- META_PUBLICACION_FIN -->~s',fn()=> $meta,$html,1,$n);
    if ($n !== 1 || $html === null) og_error(503);
    // Contenido básico accesible para lectores sin JS; la app existente hidrata el detalle.
    $contenido = '<section class="seccion"><div class="contenedor"><h1>' . og_esc($titulo) . '</h1><p>' . og_esc($descripcion) . '</p>';
    if (!empty($interior['archivo']) && preg_match('~^[0-9]{4}/[0-9]{2}/[a-f0-9]+\\.(?:webp|jpe?g|png)$~iD', $interior['archivo'])) $contenido .= '<img class="foto-detalle" src="' . og_esc(SITIO_PUBLICO . '/media/' . $interior['archivo']) . '" alt="' . og_esc((string)($interior['alt'] ?: $titulo)) . '">';
    $contenido .= '</div></section>';
    $html = str_replace('<main id="app" tabindex="-1"></main>','<main id="app" tabindex="-1">' . $contenido . '</main>',$html);
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
} catch (Throwable $e) {
    error_log('publicacion: ' . get_class($e));
    og_error(503);
}
