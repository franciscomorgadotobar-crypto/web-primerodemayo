<?php
/* Entrega los archivos privados del archivo de actividades (solo con sesión del panel):
   ?id=N (ver) · &descargar=1 · &mini=1 (miniatura) · ?carpeta=N&zip=1 (toda la carpeta en ZIP). */
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
requiere_login();
session_write_close(); // no bloquear el panel mientras se descarga

function enviar_archivo(string $abs, string $nombre, string $tipo, bool $descargar): void {
    if (!is_file($abs)) { http_response_code(404); exit('Archivo no encontrado.'); }
    $tam = filesize($abs);
    header('Content-Type: ' . ($tipo ?: 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: " . ($descargar ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode($nombre));
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=3600');
    // Soporte de rangos para poder ver videos en el navegador.
    $ini = 0; $fin = $tam - 1;
    if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'] ?? '', $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') { $ini = max(0, $tam - (int)$m[2]); } else { $ini = (int)$m[1]; if ($m[2] !== '') $fin = min($fin, (int)$m[2]); }
        if ($ini > $fin) { http_response_code(416); header("Content-Range: bytes */{$tam}"); exit; }
        http_response_code(206);
        header("Content-Range: bytes {$ini}-{$fin}/{$tam}");
    }
    header('Content-Length: ' . ($fin - $ini + 1));
    $f = fopen($abs, 'rb'); fseek($f, $ini);
    $quedan = $fin - $ini + 1;
    while ($quedan > 0 && !feof($f)) { $b = fread($f, min(1 << 20, $quedan)); echo $b; $quedan -= strlen($b); flush(); }
    fclose($f);
    exit;
}

if (isset($_GET['carpeta'])) {
    $c = archivo_carpeta((int)$_GET['carpeta']);
    if (!$c) { http_response_code(404); exit('Carpeta no encontrada.'); }
    if (!class_exists('ZipArchive')) exit('El servidor no permite crear ZIP. Descarga los archivos uno por uno.');
    @set_time_limit(0);
    $tmp = tempnam(sys_get_temp_dir(), 'ccpm');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $usados = [];
    foreach (archivo_lista((int)$c['id']) as $a) {
        $n = $a['nombre']; $k = 2;
        while (isset($usados[$n])) { $n = pathinfo($a['nombre'], PATHINFO_FILENAME) . "-{$k}." . pathinfo($a['nombre'], PATHINFO_EXTENSION); $k++; }
        $usados[$n] = true;
        $zip->addFile(archivo_dir() . '/' . $a['ruta'], $n);
        $zip->setCompressionName($n, ZipArchive::CM_STORE); // fotos y videos ya vienen comprimidos
    }
    if ($c['creditos'] || $c['autoriza']) $zip->addFromString('LEEME.txt', "{$c['nombre']} · {$c['fecha']}\nOrganización: {$c['organizacion']} {$c['contacto']}\nAutorización de uso: " . ($c['autoriza'] ? "sí ({$c['autoriza_fecha']})" : 'no') . "\nCréditos: {$c['creditos']}\n");
    $zip->close();
    register_shutdown_function(fn() => @unlink($tmp));
    enviar_archivo($tmp, "{$c['fecha']} " . archivo_slug($c['nombre']) . '.zip', 'application/zip', true);
}

$st = db()->prepare("SELECT * FROM archivo_archivos WHERE id = ?");
$st->execute([(int)($_GET['id'] ?? 0)]);
$a = $st->fetch();
if (!$a) { http_response_code(404); exit('Archivo no encontrado.'); }
if (!empty($_GET['mini']) && $a['mini']) enviar_archivo(archivo_dir() . '/' . $a['mini'], 'mini.webp', str_ends_with($a['mini'], '.webp') ? 'image/webp' : 'image/jpeg', false);
// Por seguridad, solo fotos, videos y PDF se muestran en el navegador; lo demás se descarga.
$enLinea = empty($_GET['descargar']) && preg_match('~^(image/(jpeg|png|webp|gif)|video/|application/pdf)~', $a['tipo']);
enviar_archivo(archivo_dir() . '/' . $a['ruta'], $a['nombre'], $enLinea ? $a['tipo'] : 'application/octet-stream', !$enLinea);
