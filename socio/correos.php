<?php
/* Vista previa de los correos automáticos (solo administradores). Todos usan la misma plantilla. */
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
$u = requiere_login();
if ($u['rol'] !== 'admin') { aviso('Solo administradores.', 'error'); redirigir('solicitudes.php'); }

$b = url_base();
$ejemplos = [
    'Solicitud recibida (a la persona)' => ['Recibimos tu solicitud N° 12 · Centro Cultural Primero de Mayo',
        "Hola Ana Pérez:\n\nRecibimos tu solicitud para usar un espacio del Centro Cultural Primero de Mayo. El equipo la revisará y te responderemos por correo.\n\nSolicitud: N° 12\nFecha: sábado 12 de diciembre de 2026\nHorario: Tarde (14:00 a 18:00 h)\nActividad: Ensayo\nEstado: Pendiente de revisión\n\nImportante: la fecha queda reservada solo cuando te confirmemos la aprobación.\n\nSi necesitas agregar algo, responde este correo.\n"],
    'Solicitud aprobada (a la persona)' => ['Tu solicitud fue aprobada · Centro Cultural Primero de Mayo',
        "Hola Ana Pérez:\n\nTu solicitud N° 12 fue APROBADA.\n\nFecha y horario: sábado 12 de diciembre de 2026, Tarde (14:00 a 18:00 h)\n\nSi necesitas coordinar detalles, responde este correo.\n\nCentro Cultural Primero de Mayo\n{$b}\n"],
    'Otra fecha propuesta (a la persona)' => ['Te proponemos otra fecha · Centro Cultural Primero de Mayo',
        "Hola Ana Pérez:\n\nRecibimos tu solicitud N° 12 para el sábado 12 de diciembre de 2026, Tarde (14:00 a 18:00 h).\n\nTe proponemos esta alternativa:\n  domingo 13 de diciembre de 2026, Mañana (09:00 a 13:00 h)\n\nPara ACEPTAR o RECHAZAR la propuesta abre:\n{$b}/agendar/respuesta.php?id=12&t=ejemplo\n\nEl horario propuesto se reserva solo cuando lo aceptes y siga disponible.\n"],
    'Nueva solicitud (aviso al centro)' => ['Solicitud de agendamiento N° 12 · sábado 12 de diciembre de 2026',
        "Nueva solicitud de agendamiento N° 12\n\nFecha:    sábado 12 de diciembre de 2026\nHorario:  Tarde (14:00 a 18:00 h)\nTipo:     Ensayo\n\nNombre:   Ana Pérez\nCorreo:   ana@ejemplo.cl\nTeléfono: +56 9 0000 0000\n\nMotivo:\nEnsayo de la banda para el aniversario.\n\nRevísala en el panel «Soy socio» (aprobar, proponer otra fecha, pedir información o rechazar):\n{$b}/socio/solicitud.php?id=12\n"],
    'Invitación a Soy socio' => ['Te invitamos al portal «Soy socio» · Centro Cultural Primero de Mayo',
        "Hola Ana Pérez:\n\nTe creamos una cuenta en «Soy socio», el portal privado del Centro Cultural Primero de Mayo.\n\nUsuario: ana@ejemplo.cl\nRol: Editor\n\nPara activarla, crea tu contraseña en este enlace (válido por 72 horas):\n{$b}/socio/activar.php?u=1&t=ejemplo\n\nSi no esperabas este correo, puedes ignorarlo.\n"],
    'Carpeta y kit de difusión (actividad próxima)' => ['Comparte el material de tu actividad · Centro Cultural Primero de Mayo',
        archivo_texto_enlace(['id' => 12, 'token' => str_repeat('0', 64), 'contacto' => 'Ana Pérez', 'nombre' => 'Tocata solidaria', 'fecha' => date('Y-m-d', strtotime('+20 days'))])],
    'Carpeta y kit de difusión (actividad realizada)' => ['Comparte el material de tu actividad · Centro Cultural Primero de Mayo',
        archivo_texto_enlace(['id' => 12, 'token' => str_repeat('0', 64), 'contacto' => 'Ana Pérez', 'nombre' => 'Tocata solidaria', 'fecha' => date('Y-m-d', strtotime('-2 days'))])],
    'Después de la actividad (a la organización)' => ['Gracias por «Tocata solidaria» · Centro Cultural Primero de Mayo',
        "Hola Ana Pérez:\n\nGracias por realizar «Tocata solidaria» en el centro. Si tienes fotos o videos, nos encantaría guardarlos en el archivo del centro. Puedes subirlos aquí:\n\n{$b}/m/AAAAAAAAAAAAAAAAAAAAAA\n\nSiempre mencionaremos a quien tomó las fotos.\n"],
    'Mensaje de contacto recibido (a la persona)' => ['Recibimos tu mensaje · Centro Cultural Primero de Mayo',
        "Hola Ana Pérez:\n\nGracias por escribirnos. Recibimos tu mensaje y te responderemos a este correo a la brevedad.\n\nMientras tanto, revisa la agenda del centro:\n{$b}/#/actividades\n"],
];
$sel = (string)($_GET['c'] ?? array_key_first($ejemplos));
if (!isset($ejemplos[$sel])) $sel = array_key_first($ejemplos);
[$asunto, $texto] = $ejemplos[$sel];

cabecera('Correos automáticos', 'correos');
?>
<div class="pageHeading"><div><div class="eyebrow">Comunicación</div><h1>Correos automáticos</h1>
<p class="muted">Todos los correos del sitio salen con la misma plantilla. Aquí puedes ver cómo se ven (datos de ejemplo).</p></div></div>
<nav class="filtros"><?php foreach ($ejemplos as $k => $_): ?><a href="?c=<?= urlencode($k) ?>" class="<?= $k === $sel ? 'on' : '' ?>"><?= h($k) ?></a><?php endforeach; ?></nav>
<div class="panel">
  <p class="mini muted">Asunto: «<?= h($asunto) ?>»</p>
  <iframe title="Vista previa" srcdoc="<?= h(correo_desde_texto($asunto, $texto)) ?>" style="width:100%;height:720px;border:1px solid #ddd;border-radius:7px" sandbox></iframe>
</div>
<?php pie();
