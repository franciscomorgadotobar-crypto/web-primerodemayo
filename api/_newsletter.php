<?php
/* Newsletter del centro: textos (sin imágenes), cartelera automática y envío por tandas. */
require_once dirname(__DIR__) . '/agendar/api/_comun.php';

const NEWS_TANDA = 40;            // correos por llamada (respeta límites de envío del hosting)
const NEWS_DIAS_CARTELERA = 21;   // cuántos días hacia adelante muestra la cartelera

function news_fecha_corta(string $iso): string {
    $dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $f = new DateTimeImmutable($iso);
    return $dias[(int)$f->format('w')] . ' ' . (int)$f->format('j') . ' ' . $meses[(int)$f->format('n') - 1];
}

/* Texto de la cartelera con lo PUBLICADO en el panel. */
function cartelera_texto(): string {
    $pdo = db();
    $hoy = date('Y-m-d');
    $hasta = date('Y-m-d', strtotime('+' . NEWS_DIAS_CARTELERA . ' days'));
    $base = url_base();
    $filas = $pdo->query("SELECT tipo, slug, titulo, datos FROM contenidos WHERE estado = 'publicado' AND tipo IN ('evento','exposicion')")->fetchAll();
    $eventos = []; $expos = []; $proximas = [];
    foreach ($filas as $c) {
        $d = json_decode($c['datos'], true) ?: [];
        if ($c['tipo'] === 'evento' && ($d['dia'] ?? '') >= $hoy && ($d['dia'] ?? '') <= $hasta) $eventos[] = $c + ['d' => $d];
        if ($c['tipo'] === 'exposicion') {
            if (($d['desde'] ?? '') <= $hoy && ($d['hasta'] ?? '') >= $hoy) $expos[] = $c + ['d' => $d];
            elseif (($d['desde'] ?? '') > $hoy && ($d['desde'] ?? '') <= $hasta) $proximas[] = $c + ['d' => $d];
        }
    }
    usort($eventos, fn($a, $b) => strcmp($a['d']['dia'] . ($a['d']['hora'] ?? ''), $b['d']['dia'] . ($b['d']['hora'] ?? '')));
    $t = "CARTELERA · PRÓXIMAS " . (int)(NEWS_DIAS_CARTELERA / 7) . " SEMANAS\n" . str_repeat('=', 34) . "\n\n";
    if ($eventos) {
        $t .= "ACTIVIDADES\n\n";
        foreach ($eventos as $e) {
            $h = !empty($e['d']['hora']) ? $e['d']['hora'] . (!empty($e['d']['horaFin']) ? '–' . $e['d']['horaFin'] : '') . ' h' : 'hora por confirmar';
            $t .= "• " . mb_strtoupper(news_fecha_corta($e['d']['dia'])) . " · {$h}\n  {$e['titulo']}" . (!empty($e['d']['tipo']) ? " ({$e['d']['tipo']})" : '') . "\n";
            if (!empty($e['d']['lugar'])) $t .= "  {$e['d']['lugar']}\n";
            $t .= "  {$base}/#/actividad/{$e['slug']}\n\n";
        }
    } else {
        $t .= "Por ahora no hay actividades publicadas para estas semanas. Pronto anunciaremos nuevas fechas.\n\n";
    }
    if ($expos) {
        $t .= "EXPOSICIONES ABIERTAS\n\n";
        foreach ($expos as $x) $t .= "• {$x['titulo']}" . (!empty($x['d']['sala']) ? " · {$x['d']['sala']}" : '') . "\n  Hasta el " . fecha_txt($x['d']['hasta']) . "\n  {$base}/#/exposicion/{$x['slug']}\n\n";
    }
    if ($proximas) {
        $t .= "PRÓXIMAMENTE\n\n";
        foreach ($proximas as $x) $t .= "• {$x['titulo']} · desde el " . fecha_txt($x['d']['desde']) . "\n  {$base}/#/exposicion/{$x['slug']}\n\n";
    }
    $t .= "¿Quieres usar un espacio del centro? Revisa la disponibilidad y envía tu solicitud:\n{$base}/agendar/\n";
    return $t;
}

function news_pie(array $s): string {
    $baja = url_base() . "/newsletter/baja.php?s={$s['id']}&t={$s['token']}";
    return "\n\n--\nCentro Cultural Primero de Mayo\n1º de Mayo 147, San Bernardo · " . url_base() . "\nInstagram: https://www.instagram.com/centroculturalprimerodemayo/\n\n"
        . "Recibes este correo porque te suscribiste en nuestro sitio. Para no recibir más:\n{$baja}\n";
}

function news_enviar(array $s, string $asunto, string $cuerpo): bool {
    $baja = url_base() . "/newsletter/baja.php?s={$s['id']}&t={$s['token']}";
    $saludo = "Hola" . ($s['nombre'] !== '' ? " {$s['nombre']}" : '') . ":\n\n";
    return enviar_correo($s['email'], $asunto, $saludo . $cuerpo . news_pie($s), REMITENTE,
        ["List-Unsubscribe: <{$baja}>, <mailto:" . REMITENTE . "?subject=baja%20newsletter>"]);
}

function news_bienvenida(array $s): bool {
    $cuerpo = "¡Gracias por suscribirte al newsletter del Centro Cultural Primero de Mayo!\n\n"
        . "Dos veces al mes (los días 1 y 15) te enviaremos la cartelera con las actividades y exposiciones. Esta es la de ahora:\n\n"
        . cartelera_texto();
    return news_enviar($s, 'Bienvenida · Cartelera del Centro Cultural Primero de Mayo', $cuerpo);
}

/* Crea un envío para todos los suscriptores activos (si no existe ya esa clave). */
function news_crear_envio(string $clave, string $asunto, string $cuerpo): ?int {
    $pdo = db();
    $ex = $pdo->prepare("SELECT id FROM newsletter_envios WHERE clave = ?");
    $ex->execute([$clave]);
    if ($id = $ex->fetchColumn()) return (int)$id;
    $pdo->prepare("INSERT INTO newsletter_envios (clave, asunto, cuerpo, creado) VALUES (?, ?, ?, NOW())")->execute([$clave, $asunto, $cuerpo]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO newsletter_cola (envio_id, suscriptor_id) SELECT ?, id FROM newsletter WHERE estado = 'activo'")->execute([$id]);
    $pdo->prepare("UPDATE newsletter_envios SET total = (SELECT COUNT(*) FROM newsletter_cola WHERE envio_id = ?) WHERE id = ?")->execute([$id, $id]);
    return $id;
}

/* Envía la siguiente tanda pendiente. Devuelve cuántos quedan. */
function news_procesar_cola(int $max = NEWS_TANDA): int {
    $pdo = db();
    $q = $pdo->query("SELECT c.envio_id, n.*, e.asunto, e.cuerpo FROM newsletter_cola c
        JOIN newsletter n ON n.id = c.suscriptor_id JOIN newsletter_envios e ON e.id = c.envio_id
        WHERE c.enviado IS NULL ORDER BY c.envio_id, n.id LIMIT " . (int)$max);
    foreach ($q->fetchAll() as $r) {
        $ok = $r['estado'] === 'activo' ? news_enviar($r, $r['asunto'], $r['cuerpo']) : false;
        $pdo->prepare("UPDATE newsletter_cola SET enviado = NOW(), ok = ? WHERE envio_id = ? AND suscriptor_id = ?")->execute([$ok ? 1 : 0, $r['envio_id'], $r['id']]);
        $pdo->prepare("UPDATE newsletter_envios SET " . ($ok ? 'enviados = enviados + 1' : 'fallidos = fallidos + 1') . " WHERE id = ?")->execute([$r['envio_id']]);
        usleep(300000);
    }
    $pdo->exec("UPDATE newsletter_envios e SET estado = 'terminado', terminado = NOW()
        WHERE estado = 'enviando' AND NOT EXISTS (SELECT 1 FROM newsletter_cola c WHERE c.envio_id = e.id AND c.enviado IS NULL)");
    return (int)$pdo->query("SELECT COUNT(*) FROM newsletter_cola WHERE enviado IS NULL")->fetchColumn();
}

function news_asunto_cartelera(): string {
    $meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    return 'Cartelera ' . ((int)date('j') < 15 ? 'primera' : 'segunda') . ' quincena de ' . $meses[(int)date('n') - 1] . ' · Centro Cultural Primero de Mayo';
}
