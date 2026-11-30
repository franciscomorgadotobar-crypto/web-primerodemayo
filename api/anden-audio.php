<?php
require dirname(__DIR__) . '/agendar/api/_comun.php';
require __DIR__ . '/_anden.php';
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) { http_response_code(405); header('Allow: GET, HEAD'); exit; }
$id = filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(404); exit; }
$pdo=db();
require_once __DIR__ . '/_secciones.php';
if (!secciones_home($pdo)['el_anden']) { http_response_code(404); exit; }
$st=$pdo->prepare("SELECT archivo FROM anden_canciones WHERE id=? AND publicada=1 AND tipo='mp3'");
$st->execute([$id]); $nombre=$st->fetchColumn();
if (!$nombre) { http_response_code(404); exit; }
$ruta=anden_archivo($nombre);
if (!is_file($ruta) || !is_readable($ruta)) { http_response_code(404); exit; }
$size=filesize($ruta); if (!$size) { http_response_code(404); exit; }
$fp=fopen($ruta,'rb'); if (!$fp) { http_response_code(404); exit; }
$start=0; $end=$size-1; $range=$_SERVER['HTTP_RANGE'] ?? '';
header('Content-Type: audio/mpeg'); header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes'); header('Cache-Control: private, no-cache, must-revalidate');
if ($range !== '') {
    if (!preg_match('/^bytes=([0-9]*)-([0-9]*)$/D',$range,$m) || ($m[1]==='' && $m[2]==='')) { http_response_code(416); header("Content-Range: bytes */$size"); fclose($fp); exit; }
    if ($m[1]==='') { $suffix=(int)$m[2]; $start=max(0,$size-$suffix); }
    else { $start=(int)$m[1]; if ($m[2]!=='') $end=min($end,(int)$m[2]); }
    if ($start>$end || $start>=$size) { http_response_code(416); header("Content-Range: bytes */$size"); fclose($fp); exit; }
    http_response_code(206); header("Content-Range: bytes $start-$end/$size");
}
$remaining=$end-$start+1; header('Content-Length: '.$remaining);
if ($_SERVER['REQUEST_METHOD']==='HEAD') { fclose($fp); exit; }
while(ob_get_level()>0) ob_end_clean();
fseek($fp,$start);
while($remaining>0 && !feof($fp) && !connection_aborted()) {
    $chunk=fread($fp,min(65536,$remaining)); if ($chunk===false || $chunk==='') break;
    echo $chunk; $remaining-=strlen($chunk); flush();
}
fclose($fp);
