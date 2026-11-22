<?php
/* Newsletter del centro: cartelera automática (HTML visual + texto), sin fotos de eventos, envío por tandas.
   Marcadores por suscriptor en los cuerpos guardados: {{SALUDO}} y {{BAJA}}. */
require_once dirname(__DIR__) . '/agendar/api/_comun.php';

const NEWS_TANDA = 40;            // correos por llamada (respeta límites de envío del hosting)
const NEWS_DIAS_CARTELERA = 21;   // cuántos días hacia adelante muestra la cartelera
const NEWS_IG = 'https://www.instagram.com/centroculturalprimerodemayo/';

function news_fecha_corta(string $iso): string {
    $dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $f = new DateTimeImmutable($iso);
    return $dias[(int)$f->format('w')] . ' ' . (int)$f->format('j') . ' ' . $meses[(int)$f->format('n') - 1];
}

function news_hora(array $d): string {
    return !empty($d['hora']) ? $d['hora'] . (!empty($d['horaFin']) ? '–' . $d['horaFin'] : '') . ' h' : 'Hora por confirmar';
}

function news_quincena(): string {
    $meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    return ((int)date('j') < 15 ? 'Primera' : 'Segunda') . ' quincena de ' . $meses[(int)date('n') - 1];
}

function news_asunto_cartelera(): string {
    return 'Cartelera · ' . news_quincena() . ' · Centro Cultural Primero de Mayo';
}

/* Contenido PUBLICADO para la cartelera: actividades de las próximas semanas y exposiciones. */
function cartelera_datos(): array {
    $hoy = date('Y-m-d');
    $hasta = date('Y-m-d', strtotime('+' . NEWS_DIAS_CARTELERA . ' days'));
    $filas = db()->query("SELECT tipo, slug, titulo, datos FROM contenidos WHERE estado = 'publicado' AND tipo IN ('evento','exposicion')")->fetchAll();
    $r = ['eventos' => [], 'expos' => [], 'proximas' => []];
    foreach ($filas as $c) {
        $d = json_decode($c['datos'], true) ?: [];
        $it = ['titulo' => $c['titulo'], 'slug' => $c['slug'], 'd' => $d];
        if ($c['tipo'] === 'evento' && ($d['dia'] ?? '') >= $hoy && ($d['dia'] ?? '') <= $hasta) $r['eventos'][] = $it;
        if ($c['tipo'] === 'exposicion') {
            if (($d['desde'] ?? '') <= $hoy && ($d['hasta'] ?? '') >= $hoy) $r['expos'][] = $it;
            elseif (($d['desde'] ?? '') > $hoy && ($d['desde'] ?? '') <= $hasta) $r['proximas'][] = $it;
        }
    }
    usort($r['eventos'], fn($a, $b) => strcmp($a['d']['dia'] . ($a['d']['hora'] ?? ''), $b['d']['dia'] . ($b['d']['hora'] ?? '')));
    usort($r['expos'], fn($a, $b) => strcmp($a['d']['hasta'], $b['d']['hasta']));
    return $r;
}

/* ---------- Versión texto ---------- */
function cartelera_texto(?array $c = null): string {
    $c ??= cartelera_datos();
    $base = url_base();
    $t = "CARTELERA · " . mb_strtoupper(news_quincena()) . "\n" . str_repeat('=', 34) . "\n\n";
    if ($c['eventos']) {
        $t .= "ACTIVIDADES\n\n";
        foreach ($c['eventos'] as $e) {
            $t .= "• " . mb_strtoupper(news_fecha_corta($e['d']['dia'])) . " · " . news_hora($e['d']) . "\n  {$e['titulo']}" . (!empty($e['d']['tipo']) ? " ({$e['d']['tipo']})" : '') . "\n";
            if (!empty($e['d']['lugar'])) $t .= "  {$e['d']['lugar']}\n";
            $t .= "  {$base}/#/actividad/{$e['slug']}\n\n";
        }
    } else {
        $t .= "Por ahora no hay actividades publicadas para estas semanas. Pronto anunciaremos nuevas fechas.\n\n";
    }
    if ($c['expos']) {
        $t .= "EXPOSICIONES ABIERTAS\n\n";
        foreach ($c['expos'] as $x) $t .= "• {$x['titulo']}" . (!empty($x['d']['sala']) ? " · {$x['d']['sala']}" : '') . "\n  Hasta el " . fecha_txt($x['d']['hasta']) . "\n  {$base}/#/exposicion/{$x['slug']}\n\n";
    }
    if ($c['proximas']) {
        $t .= "PRÓXIMAMENTE\n\n";
        foreach ($c['proximas'] as $x) $t .= "• {$x['titulo']} · desde el " . fecha_txt($x['d']['desde']) . "\n  {$base}/#/exposicion/{$x['slug']}\n\n";
    }
    $t .= "¿Quieres usar un espacio del centro? Revisa la disponibilidad y envía tu solicitud:\n{$base}/agendar/\n";
    return $t;
}

/* ---------- Versión HTML (tablas y estilos en línea: compatible con Gmail, Outlook y celulares) ---------- */
function nh(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

const NF = "font-family:Arial,Helvetica,sans-serif;";
const NT = "font-family:'Arial Narrow','Helvetica Neue',Arial,sans-serif;";

function news_titulo_seccion(string $t): string {
    return '<tr><td style="padding:30px 32px 12px;' . NT . 'font-size:13px;font-weight:bold;letter-spacing:3px;text-transform:uppercase;color:#e3000f">★&nbsp;&nbsp;' . nh($t) . '</td></tr>';
}

function cartelera_html(?array $c = null): string {
    $c ??= cartelera_datos();
    $base = url_base();
    $meses = ['ENE','FEB','MAR','ABR','MAY','JUN','JUL','AGO','SEP','OCT','NOV','DIC'];
    $dias = ['DOM','LUN','MAR','MIÉ','JUE','VIE','SÁB'];
    $h = '';

    $h .= news_titulo_seccion('Actividades');
    if ($c['eventos']) {
        foreach ($c['eventos'] as $e) {
            $f = new DateTimeImmutable($e['d']['dia']);
            $url = nh("{$base}/#/actividad/{$e['slug']}");
            $h .= '<tr><td style="padding:0 32px 12px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;border:1px solid #e5e5e5">'
                . '<tr><td width="78" valign="top" style="background:#e3000f;color:#ffffff;text-align:center;padding:14px 6px;' . NT . '">'
                . '<div style="font-size:11px;letter-spacing:2px;font-weight:bold">' . $dias[(int)$f->format('w')] . '</div>'
                . '<div style="font-size:34px;line-height:36px;font-weight:bold">' . (int)$f->format('j') . '</div>'
                . '<div style="font-size:12px;letter-spacing:2px;font-weight:bold">' . $meses[(int)$f->format('n') - 1] . '</div></td>'
                . '<td valign="top" style="padding:14px 18px;' . NF . '">'
                . (!empty($e['d']['tipo']) ? '<div style="font-size:11px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:#e3000f">' . nh($e['d']['tipo']) . '</div>' : '')
                . '<div style="' . NT . 'font-size:20px;line-height:24px;font-weight:bold;text-transform:uppercase;color:#111111;margin:4px 0 6px"><a href="' . $url . '" style="color:#111111;text-decoration:none">' . nh($e['titulo']) . '</a></div>'
                . '<div style="font-size:13px;color:#555555">' . nh(news_hora($e['d'])) . (!empty($e['d']['lugar']) ? ' · ' . nh($e['d']['lugar']) : '') . '</div>'
                . '<div style="margin-top:8px"><a href="' . $url . '" style="font-size:13px;font-weight:bold;color:#e3000f;text-decoration:none">Ver más →</a></div>'
                . '</td></tr></table></td></tr>';
        }
    } else {
        $h .= '<tr><td style="padding:0 32px 8px;' . NF . 'font-size:15px;color:#555555">Por ahora no hay actividades publicadas para estas semanas. Pronto anunciaremos nuevas fechas.</td></tr>';
    }

    $lista = function (array $items, string $etiqueta) use ($base) {
        $o = news_titulo_seccion($etiqueta);
        foreach ($items as $x) {
            $url = nh("{$base}/#/exposicion/{$x['slug']}");
            $cuando = $etiqueta === 'Próximamente' ? 'Desde el ' . fecha_txt($x['d']['desde']) : 'Hasta el ' . fecha_txt($x['d']['hasta']);
            $o .= '<tr><td style="padding:0 32px 10px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
                . '<td style="border-left:4px solid #0b0b0b;padding:6px 0 6px 14px;' . NF . '">'
                . '<a href="' . $url . '" style="' . NT . 'font-size:18px;font-weight:bold;text-transform:uppercase;color:#111111;text-decoration:none">' . nh($x['titulo']) . '</a>'
                . '<div style="font-size:13px;color:#555555;margin-top:3px">' . nh(trim(($x['d']['sala'] ?? '') . ' · ' . $cuando, ' ·')) . '</div>'
                . '</td></tr></table></td></tr>';
        }
        return $o;
    };
    if ($c['expos']) $h .= $lista($c['expos'], 'Exposiciones abiertas');
    if ($c['proximas']) $h .= $lista($c['proximas'], 'Próximamente');

    // Llamado a solicitar un espacio
    $h .= '<tr><td style="padding:26px 32px 6px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0b0b0b"><tr>'
        . '<td style="padding:22px 24px;' . NF . 'color:#ffffff">'
        . '<div style="' . NT . 'font-size:20px;font-weight:bold;text-transform:uppercase;line-height:24px">¿Quieres usar un espacio del centro?</div>'
        . '<div style="font-size:14px;color:#cccccc;margin:6px 0 16px">Revisa la disponibilidad en línea y envía tu solicitud.</div>'
        . '<a href="' . nh($base . '/agendar/') . '" style="display:inline-block;background:#e3000f;color:#ffffff;' . NT . 'font-size:14px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;text-decoration:none;padding:12px 22px">Solicitar un espacio</a>'
        . '</td></tr></table></td></tr>';
    return $h;
}

/* Plantilla completa. $intro es HTML ya escapado. */
function news_plantilla(string $titulo, string $subtitulo, string $intro, string $contenido, string $preheader): string {
    $base = url_base();
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><title>' . nh($titulo) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#ececec">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . nh($preheader) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ececec"><tr><td align="center" style="padding:24px 10px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-collapse:collapse">'
        // Cabecera
        . '<tr><td style="background:#0b0b0b;padding:26px 32px"><table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . '<td width="64" valign="middle"><img src="' . nh($base) . '/img/logo-correo.png" width="56" height="56" alt="Centro Cultural Primero de Mayo" style="display:block;border:0"></td>'
        . '<td valign="middle" style="padding-left:14px;' . NT . 'font-weight:bold;text-transform:uppercase;line-height:20px">'
        . '<div style="color:#ffffff;font-size:18px;letter-spacing:1px">Centro Cultural</div><div style="color:#e3000f;font-size:15px;letter-spacing:3px">Primero de Mayo</div></td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="background:#e3000f;height:6px;line-height:6px;font-size:6px">&nbsp;</td></tr>'
        // Título
        . '<tr><td style="padding:34px 32px 6px;' . NT . 'font-size:44px;line-height:44px;font-weight:bold;text-transform:uppercase;color:#111111">' . nh($titulo) . '</td></tr>'
        . '<tr><td style="padding:0 32px;' . NT . 'font-size:15px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:#e3000f">' . nh($subtitulo) . '</td></tr>'
        . '<tr><td style="padding:22px 32px 0;' . NF . 'font-size:16px;line-height:24px;color:#222222">{{SALUDO}}<br><br>' . $intro . '</td></tr>'
        . $contenido
        // Pie
        . '<tr><td style="padding:30px 0 0"></td></tr>'
        . '<tr><td style="background:#0b0b0b;padding:26px 32px;' . NF . 'font-size:13px;line-height:20px;color:#bbbbbb">'
        . '<div style="' . NT . 'color:#ffffff;font-weight:bold;text-transform:uppercase;letter-spacing:1px">Centro Cultural <span style="color:#e3000f">Primero de Mayo</span></div>'
        . '1º de Mayo 147, San Bernardo<br>'
        . '<a href="' . nh($base) . '" style="color:#ffffff">culturasanbernardo.cl</a> · <a href="' . NEWS_IG . '" style="color:#ffffff">Instagram</a> · <a href="mailto:' . REMITENTE . '" style="color:#ffffff">' . REMITENTE . '</a>'
        . '<div style="margin-top:16px;font-size:11px;color:#888888">Recibes este correo porque te suscribiste en nuestro sitio. <a href="{{BAJA}}" style="color:#bbbbbb">Darse de baja</a>.</div>'
        . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function news_html_cartelera(?array $c = null): string {
    $c ??= cartelera_datos();
    $n = count($c['eventos']);
    return news_plantilla('Cartelera', news_quincena(),
        'Esto es lo que viene en el centro' . ($n ? " — {$n} actividad" . ($n > 1 ? 'es' : '') . ' en las próximas semanas' : '') . '. ¡Te esperamos!',
        cartelera_html($c), $n ? "{$n} actividades y exposiciones de la " . mb_strtolower(news_quincena()) : 'Exposiciones y novedades del centro');
}

function news_html_bienvenida(): string {
    $c = cartelera_datos();
    return news_plantilla('Bienvenida', 'Ya eres parte de la cartelera',
        '¡Gracias por suscribirte! Los días <strong>1 y 15 de cada mes</strong> te llegará la cartelera con las actividades y exposiciones del centro. Esta es la de ahora:',
        cartelera_html($c), 'Gracias por suscribirte. Esta es la cartelera actual del centro.');
}

/* ---------- Envío ---------- */
function news_pie_texto(): string {
    return "\n\n--\nCentro Cultural Primero de Mayo\n1º de Mayo 147, San Bernardo · " . url_base() . "\nInstagram: " . NEWS_IG . "\n\n"
        . "Recibes este correo porque te suscribiste en nuestro sitio. Para no recibir más:\n{{BAJA}}\n";
}

function news_enviar(array $s, string $asunto, string $texto, ?string $html = null): bool {
    $baja = url_base() . "/newsletter/baja.php?s={$s['id']}&t={$s['token']}";
    $nombre = trim((string)($s['nombre'] ?? ''));
    $saludoTxt = 'Hola' . ($nombre !== '' ? " {$nombre}" : '') . ':';
    $texto = str_replace(['{{SALUDO}}', '{{BAJA}}'], [$saludoTxt, $baja], "{{SALUDO}}\n\n" . $texto . news_pie_texto());
    if ($html !== null) $html = str_replace(['{{SALUDO}}', '{{BAJA}}'], [nh($saludoTxt), nh($baja)], $html);
    return enviar_correo($s['email'], $asunto, $texto, REMITENTE,
        ["List-Unsubscribe: <{$baja}>, <mailto:" . REMITENTE . "?subject=baja%20newsletter>"], $html);
}

function news_bienvenida(array $s): bool {
    $texto = "¡Gracias por suscribirte al newsletter del Centro Cultural Primero de Mayo!\n\n"
        . "Dos veces al mes (los días 1 y 15) te enviaremos la cartelera con las actividades y exposiciones. Esta es la de ahora:\n\n"
        . cartelera_texto();
    return news_enviar($s, 'Bienvenida · Cartelera del Centro Cultural Primero de Mayo', $texto, news_html_bienvenida());
}

/* Crea un envío para todos los suscriptores activos (si no existe ya esa clave). */
function news_crear_envio(string $clave, string $asunto, string $texto, ?string $html = null): ?int {
    $pdo = db();
    $ex = $pdo->prepare("SELECT id FROM newsletter_envios WHERE clave = ?");
    $ex->execute([$clave]);
    if ($id = $ex->fetchColumn()) return (int)$id;
    $pdo->prepare("INSERT INTO newsletter_envios (clave, asunto, cuerpo, html, creado) VALUES (?, ?, ?, ?, NOW())")->execute([$clave, $asunto, $texto, $html]);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO newsletter_cola (envio_id, suscriptor_id) SELECT ?, id FROM newsletter WHERE estado = 'activo'")->execute([$id]);
    $pdo->prepare("UPDATE newsletter_envios SET total = (SELECT COUNT(*) FROM newsletter_cola WHERE envio_id = ?) WHERE id = ?")->execute([$id, $id]);
    return $id;
}

function news_crear_cartelera(string $clave): ?int {
    $c = cartelera_datos();
    return news_crear_envio($clave, news_asunto_cartelera(), cartelera_texto($c), news_html_cartelera($c));
}

/* Envía la siguiente tanda pendiente. Devuelve cuántos quedan. */
function news_procesar_cola(int $max = NEWS_TANDA): int {
    $pdo = db();
    $q = $pdo->query("SELECT c.envio_id, n.*, e.asunto, e.cuerpo, e.html FROM newsletter_cola c
        JOIN newsletter n ON n.id = c.suscriptor_id JOIN newsletter_envios e ON e.id = c.envio_id
        WHERE c.enviado IS NULL ORDER BY c.envio_id, n.id LIMIT " . (int)$max);
    foreach ($q->fetchAll() as $r) {
        $ok = $r['estado'] === 'activo' ? news_enviar($r, $r['asunto'], $r['cuerpo'], $r['html']) : false;
        $pdo->prepare("UPDATE newsletter_cola SET enviado = NOW(), ok = ? WHERE envio_id = ? AND suscriptor_id = ?")->execute([$ok ? 1 : 0, $r['envio_id'], $r['id']]);
        $pdo->prepare("UPDATE newsletter_envios SET " . ($ok ? 'enviados = enviados + 1' : 'fallidos = fallidos + 1') . " WHERE id = ?")->execute([$r['envio_id']]);
        usleep(300000);
    }
    $pdo->exec("UPDATE newsletter_envios e SET estado = 'terminado', terminado = NOW()
        WHERE estado = 'enviando' AND NOT EXISTS (SELECT 1 FROM newsletter_cola c WHERE c.envio_id = e.id AND c.enviado IS NULL)");
    return (int)$pdo->query("SELECT COUNT(*) FROM newsletter_cola WHERE enviado IS NULL")->fetchColumn();
}
