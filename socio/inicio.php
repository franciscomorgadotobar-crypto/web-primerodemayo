<?php
/* Entrada de compatibilidad y guía rápida, opcional. */
require __DIR__ . '/_base.php';
require_once __DIR__ . '/_panel.php';
requiere_login();
$vista = is_string($_GET['vista'] ?? null) ? $_GET['vista'] : '';
if ($vista !== 'bienvenida') {
    $destino = panel_destino_anterior($vista, puede('gestionar'), puede_configurar_sitio());
    if ($destino === null) { http_response_code(403); exit('Acceso no autorizado.'); }
    redirigir($destino);
}

$pasos = [
    ['Revisa las solicitudes', 'En Gestión, «Solicitudes de espacios» muestra lo que está por resolver y lo ya aprobado. Solo las aprobadas reservan horario. «Archivo de actividades» guarda material privado, no publica fotos.'],
    ['Edita en la sección correspondiente', 'En Contenido del sitio, elige Agenda y actividades, Así fue, Exposiciones, Noticias o Educación. Revisa la vista previa: los borradores no aparecen en la web.'],
    ['Consulta solo la ayuda que necesitas', 'Abre Ayuda → Tutorial guiado para elegir un módulo o Manual en PDF para ver el recorrido completo. En Analítica → Estadísticas web puedes consultar el tráfico agregado del sitio.'],
];
$paso = max(1, min(count($pasos), is_scalar($_GET['paso'] ?? null) ? (int)$_GET['paso'] : 1));
cabecera('Guía rápida', 'bienvenida');
?>
<div class="pageHeading"><div><h1>Guía rápida</h1><p class="muted">Tres pasos opcionales para orientarte en el panel.</p></div></div>
<section class="panel" aria-labelledby="guia-paso">
    <p class="mini muted">Paso <?= $paso ?> de <?= count($pasos) ?></p>
    <h2 id="guia-paso"><?= h($pasos[$paso - 1][0]) ?></h2>
    <p><?= h($pasos[$paso - 1][1]) ?></p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px">
        <?php if ($paso > 1): ?><a class="btn btnline" href="?vista=bienvenida&amp;paso=<?= $paso - 1 ?>">Anterior</a><?php endif; ?>
        <?php if ($paso < count($pasos)): ?>
        <a class="btn btnline" href="solicitudes.php">Saltar</a>
        <a class="btn btnred" href="?vista=bienvenida&amp;paso=<?= $paso + 1 ?>">Siguiente</a>
        <?php else: ?><a class="btn btnred" href="solicitudes.php">Ir al panel</a><?php endif; ?>
    </div>
</section>
<?php pie(); ?>
