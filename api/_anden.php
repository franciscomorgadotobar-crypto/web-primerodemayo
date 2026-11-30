<?php
/* Biblioteca musical: archivos privados, metadatos públicos solo al publicar. */
function anden_dir(): string { return dirname(__DIR__, 2) . '/privado/anden'; }
function anden_archivo(string $nombre): string {
    if (!preg_match('/^[a-f0-9]{32}\.mp3$/D', $nombre)) throw new RuntimeException('Archivo inválido.');
    return anden_dir() . '/' . $nombre;
}
function anden_publicas(PDO $pdo): array {
    $out = [];
    foreach ($pdo->query("SELECT id,titulo,artista,youtube_id FROM anden_canciones WHERE publicada=1 ORDER BY orden,id") as $r) {
        $out[] = ['id'=>$r['youtube_id'] ?: 'mp3-'.$r['id'], 'titulo'=>$r['titulo'], 'artista'=>$r['artista'],
                  'youtube'=>$r['youtube_id'] ?: null, 'audio'=>'/api/anden-audio.php?id='.(int)$r['id']];
    }
    return $out;
}
function anden_youtube(string $s): ?string {
    $s = trim($s);
    if ($s === '') return null;
    if (preg_match('/^[A-Za-z0-9_-]{11}$/D',$s)) return $s;
    $u = parse_url($s);
    if (!is_array($u) || !in_array(strtolower($u['scheme'] ?? ''),['http','https'],true)) throw new InvalidArgumentException('Enlace de YouTube inválido.');
    $host = strtolower($u['host'] ?? ''); $path = trim($u['path'] ?? '', '/'); $id = '';
    if ($host === 'youtu.be') $id = $path;
    elseif (in_array($host,['youtube.com','www.youtube.com','m.youtube.com','music.youtube.com'],true)) {
        if ($path === 'watch') { parse_str($u['query'] ?? '',$q); $id = is_string($q['v'] ?? null) ? $q['v'] : ''; }
        elseif (preg_match('~^(?:shorts|embed)/([A-Za-z0-9_-]{11})$~D',$path,$m)) $id = $m[1];
    }
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/D',$id)) throw new InvalidArgumentException('Enlace de YouTube inválido.');
    return $id;
}
