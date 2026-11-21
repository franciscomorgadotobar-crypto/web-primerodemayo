<?php
/* Página para que el centro apruebe o rechace una solicitud desde el enlace del correo.
   GET muestra la solicitud; la acción solo se ejecuta con POST (evita aprobaciones por vistas previas de enlaces). */
require __DIR__ . '/_comun.php';

function pagina(string $titulo, string $html): void {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $t = htmlspecialchars($titulo);
    echo "<!doctype html><html lang='es'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width, initial-scale=1'>
<meta name='robots' content='noindex'><title>{$t}</title>
<link href='https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Inter:wght@400;600&display=swap' rel='stylesheet'>
<style>
body{margin:0;font-family:Inter,system-ui,sans-serif;background:#f2f2f2;color:#111}
header{background:#0b0b0b;color:#fff;padding:18px 20px;border-bottom:4px solid #e3000f;font-family:'Barlow Condensed',sans-serif;font-weight:800;text-transform:uppercase;font-size:1.3rem}
main{max-width:640px;margin:28px auto;padding:0 16px}
.caja{background:#fff;border-top:6px solid #e3000f;padding:24px;border-radius:4px}
h1{font-family:'Barlow Condensed',sans-serif;text-transform:uppercase;margin:0 0 14px;font-size:2rem;line-height:1}
dl{display:grid;grid-template-columns:110px 1fr;gap:8px 12px;margin:0 0 18px}dt{font-weight:600;color:#555}dd{margin:0;white-space:pre-wrap;word-break:break-word}
.estado{display:inline-block;padding:4px 10px;font-weight:700;text-transform:uppercase;font-size:.8rem;border-radius:3px;background:#fff3d6}
.estado.aprobada{background:#eaf6ee;color:#0f7a3a}.estado.rechazada{background:#fde2e3;color:#a4000b}
form{display:flex;gap:10px;flex-wrap:wrap}button{font:inherit;font-weight:700;text-transform:uppercase;padding:12px 20px;border:0;border-radius:4px;cursor:pointer}
.si{background:#e3000f;color:#fff}.no{background:#0b0b0b;color:#fff}
.aviso{padding:12px 14px;border-left:4px solid #e3000f;background:rgba(227,0,15,.08);margin-bottom:16px}
</style></head><body><header>Centro Cultural Primero de Mayo · Agendamientos</header><main><div class='caja'>{$html}</div></main></body></html>";
    exit;
}

$id = (int)($_REQUEST['id'] ?? 0);
$t  = (string)($_REQUEST['t'] ?? '');
$pdo = db();
$st = $pdo->prepare("SELECT * FROM agenda_solicitudes WHERE id = ?");
$st->execute([$id]);
$s = $st->fetch();
if (!$s || !preg_match('/^[a-f0-9]{64}$/', $t) || !hash_equals($s['token'], $t)) {
    http_response_code(404);
    pagina('Enlace no válido', '<h1>Enlace no válido</h1><p>La solicitud no existe o el enlace está incompleto.</p>');
}

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$aviso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $s['estado'] === 'pendiente') {
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'aprobar') {
        try {
            $u = $pdo->prepare("UPDATE agenda_solicitudes SET estado = 'aprobada', clave_aprobada = ?, gestionada = NOW() WHERE id = ? AND estado = 'pendiente'");
            $u->execute([$s['fecha'] . '|' . $s['bloque'], $id]);
            $s['estado'] = 'aprobada';
            enviar_correo($s['email'], 'Tu solicitud fue aprobada · Centro Cultural Primero de Mayo',
                "Hola {$s['nombre']}:\n\nTu solicitud N° {$id} fue APROBADA.\n\n"
                . "Fecha:   " . fecha_txt($s['fecha']) . "\nHorario: " . bloque_txt($s['bloque']) . "\n\n"
                . "Si necesitas coordinar detalles, responde este correo.\n\nCentro Cultural Primero de Mayo\n",
                config()['aviso_email']);
            $aviso = 'Solicitud aprobada. El horario quedó ocupado en la web y se avisó a la persona por correo.';
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') $aviso = 'No se pudo aprobar: ese horario ya fue aprobado para otra solicitud. Puedes rechazar esta.';
            else { error_log('agenda aprobar: ' . $e->getMessage()); $aviso = 'Ocurrió un error al aprobar. Intenta de nuevo.'; }
        }
    } elseif ($accion === 'rechazar') {
        $u = $pdo->prepare("UPDATE agenda_solicitudes SET estado = 'rechazada', gestionada = NOW() WHERE id = ? AND estado = 'pendiente'");
        $u->execute([$id]);
        $s['estado'] = 'rechazada';
        enviar_correo($s['email'], 'Respuesta a tu solicitud · Centro Cultural Primero de Mayo',
            "Hola {$s['nombre']}:\n\nLamentablemente no podemos acoger tu solicitud N° {$id} para el "
            . fecha_txt($s['fecha']) . ", " . bloque_txt($s['bloque']) . ".\n\n"
            . "Puedes revisar otras fechas disponibles en https://culturasanbernardo.cl/agendar/ o responder este correo.\n\nCentro Cultural Primero de Mayo\n",
            config()['aviso_email']);
        $aviso = 'Solicitud rechazada. Se avisó a la persona por correo.';
    }
}

$html = '<h1>Solicitud N° ' . $id . '</h1>'
    . ($aviso ? '<p class="aviso">' . $h($aviso) . '</p>' : '')
    . '<dl>'
    . '<dt>Estado</dt><dd><span class="estado ' . $h($s['estado']) . '">' . $h($s['estado']) . '</span></dd>'
    . '<dt>Fecha</dt><dd>' . $h(fecha_txt($s['fecha'])) . '</dd>'
    . '<dt>Horario</dt><dd>' . $h(bloque_txt($s['bloque'])) . '</dd>'
    . '<dt>Tipo</dt><dd>' . $h($s['tipo']) . '</dd>'
    . '<dt>Nombre</dt><dd>' . $h($s['nombre']) . '</dd>'
    . '<dt>Correo</dt><dd><a href="mailto:' . $h($s['email']) . '">' . $h($s['email']) . '</a></dd>'
    . '<dt>Teléfono</dt><dd><a href="tel:' . $h(preg_replace('/[^\d+]/', '', $s['telefono'])) . '">' . $h($s['telefono']) . '</a></dd>'
    . '<dt>Motivo</dt><dd>' . $h($s['motivo']) . '</dd>'
    . '<dt>Recibida</dt><dd>' . $h($s['creada']) . '</dd>'
    . '</dl>';
if ($s['estado'] === 'pendiente') {
    $html .= '<form method="post"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="t" value="' . $h($t) . '">'
        . '<button class="si" name="accion" value="aprobar">Aprobar y reservar</button>'
        . '<button class="no" name="accion" value="rechazar" onclick="return confirm(\'¿Rechazar esta solicitud?\')">Rechazar</button></form>';
}
pagina("Solicitud N° {$id}", $html);
