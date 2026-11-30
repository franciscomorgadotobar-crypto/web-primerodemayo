<?php
/* Configuración pública del Home. Usa la tabla agenda_meta existente. */
const SECCIONES_HOME = [
    'portada' => 'Carrusel principal',
    'exposiciones' => 'Exposiciones',
    'actividades' => 'Actividades y talleres',
    'asi_fue' => 'Así fue',
    'educacion' => 'Educación',
    'noticias' => 'Noticias',
    'el_anden' => 'El Andén (reproductor de la barra superior)',
];

function secciones_home(PDO $pdo): array {
    $out = array_fill_keys(array_keys(SECCIONES_HOME), true);
    $st = $pdo->query("SELECT k, v FROM agenda_meta WHERE k LIKE 'home:%'");
    foreach ($st as $fila) {
        $clave = substr($fila['k'], 5);
        if (array_key_exists($clave, $out)) $out[$clave] = $fila['v'] !== '0';
    }
    return $out;
}

function secciones_home_guardar(PDO $pdo, array $visibles): void {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("REPLACE INTO agenda_meta (k,v) VALUES (?,?)");
        foreach (SECCIONES_HOME as $clave => $nombre) {
            $st->execute(['home:' . $clave, in_array($clave, $visibles, true) ? '1' : '0']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
