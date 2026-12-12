<?php
/* Inicio del área privada y accesos a los módulos existentes. */
require __DIR__ . '/_base.php';
$u = requiere_login();
$gestionar = puede('gestionar');
$admin = puede('usuarios');
$extra = puede_ver_visitas();
$integracion = false;
if ($admin && is_file(dirname(__DIR__) . '/agendar/api/_editorial.php')) {
    require_once dirname(__DIR__) . '/agendar/api/_editorial.php';
    $integracion = editorial_puede_administrar($u);
}
$vista = panel_vista(is_string($_GET['vista'] ?? null) ? $_GET['vista'] : '');
if (($vista === 'comunicaciones' && !$gestionar) || ($vista === 'ajustes' && !$extra && !$integracion)) {
    http_response_code(403);
    exit('Acceso no autorizado.');
}
$creando = $vista === 'publicaciones' && ($_GET['accion'] ?? '') === 'nueva';
$titulos = [
    'inicio' => 'Tu trabajo de hoy', 'actividades' => 'Actividades',
    'publicaciones' => $creando ? 'Nueva publicación' : 'Publicaciones',
    'comunicaciones' => 'Comunicaciones', 'cuenta' => 'Mi cuenta',
    'ajustes' => 'Configuración y estadísticas', 'ayuda' => 'Ayuda',
    'bienvenida' => 'Bienvenida breve',
];
$descripciones = [
    'inicio' => 'Ten a mano lo que haces seguido.',
    'actividades' => 'Gestiona las solicitudes de espacios por separado de la agenda pública.',
    'publicaciones' => $creando ? 'Elige dónde preparar el borrador.' : 'Elige una sección para ver sus borradores, revisiones y publicaciones.',
    'comunicaciones' => 'Revisa lo que verá o recibirá el público.',
    'cuenta' => 'Administra el acceso y la seguridad de tu cuenta.',
    'ajustes' => 'Opciones disponibles según tus permisos.',
    'ayuda' => 'Abre solo lo que necesitas para tu tarea.',
    'bienvenida' => 'Tres pasos opcionales. Puedes volver a ellos desde Ayuda.',
];
$cards = match ($vista) {
    'inicio' => [
        ['Nueva publicación', 'Empieza con un borrador.', 'inicio.php?vista=publicaciones&accion=nueva', 'Crear borrador'],
        ['Solicitudes de espacios', $gestionar ? 'Revisa qué solicitudes necesitan respuesta.' : 'Consulta solicitudes y agrega notas internas.', 'solicitudes.php', 'Ver solicitudes'],
        ['Fotos y galerías', 'Busca imágenes por actividad o publicación.', 'medios.php', 'Abrir biblioteca'],
    ],
    'actividades' => [
        ['Solicitudes de espacios', 'Reservas, respuestas y notas del equipo.', 'solicitudes.php', 'Ver solicitudes'],
        ['Agenda y actividades', 'Edita las fichas que aparecen en el sitio.', 'contenidos.php?tipo=evento', 'Ver agenda'],
        ['Así fue', 'Publicaciones sobre actividades anteriores.', 'contenidos.php?tipo=evento&vista=asi-fue', 'Ver historial editorial'],
    ],
    'publicaciones' => panel_secciones($creando),
    'comunicaciones' => [
        ['Cartelera por correo', 'Vista previa y prueba de la próxima edición.', 'newsletter.php', 'Abrir cartelera'],
        ...($gestionar && $extra ? [['El Andén', 'Biblioteca musical del sitio público.', 'anden.php', 'Abrir El Andén']] : []),
        ...($admin ? [['Correos automáticos', 'Revisa las plantillas institucionales.', 'correos.php', 'Ver plantillas']] : []),
    ],
    'cuenta' => [
        ['Mi perfil', 'Cambia la contraseña de tu cuenta.', 'cuenta.php', 'Ver opciones'],
        ...($admin ? [['Usuarios y permisos', 'Cuentas, roles y acompañamiento.', 'usuarios.php', 'Gestionar cuentas']] : []),
        ...($extra || $integracion ? [['Configuración y estadísticas', 'Ajustes disponibles para tu cuenta.', 'inicio.php?vista=ajustes', 'Abrir configuración']] : []),
    ],
    'ajustes' => [
        ...($extra ? [
            ['Secciones del Home', 'Configura qué secciones aparecen en el inicio público.', 'secciones.php', 'Abrir secciones'],
            ['Estadísticas web', 'Consulta vistas y clics del sitio.', 'visitas.php', 'Ver estadísticas'],
        ] : []),
        ...($integracion ? [['Integración editorial', 'Configura la integración autorizada.', 'editorial.php', 'Abrir integración']] : []),
    ],
    'ayuda' => [
        ['Bienvenida breve', 'Tres pasos opcionales para orientarte.', 'inicio.php?vista=bienvenida', 'Ver los 3 pasos'],
        ['Reservas y solicitudes', 'Revisa qué ocupa un horario y cómo se responde.', 'solicitudes.php', 'Ir a solicitudes'],
        ['Publicar sin errores', 'Borradores, revisión y vista previa.', 'inicio.php?vista=publicaciones', 'Ir a publicaciones'],
    ],
    default => [],
};
$paso = max(1, min(3, is_scalar($_GET['paso'] ?? null) ? (int)$_GET['paso'] : 1));
$pasos = [
    ['Empieza en Inicio', 'Aquí encuentras tareas pendientes y atajos para tu perfil.'],
    ['Haz una tarea', 'Consulta una solicitud o prepara una publicación. Verás las acciones que correspondan a tu acceso.'],
    ['Vuelve a Ayuda cuando la necesites', 'La bienvenida, el recorrido por módulos y el manual quedan disponibles aquí.'],
];
cabecera($titulos[$vista], $vista);
?>
<div class="pageHeading"><div><h1><?= h($titulos[$vista]) ?></h1><p class="muted"><?= h($descripciones[$vista]) ?></p></div></div>
<?php if ($cards): ?>
<div class="tb-grid">
    <?php foreach ($cards as $i => [$titulo, $detalle, $href, $accion]): ?>
    <article class="tb-card">
        <h2><?= h($titulo) ?></h2><p><?= h($detalle) ?></p>
        <a class="btn <?= $i === 0 ? 'btnred' : 'btnline' ?>" href="<?= h($href) ?>"><?= h($accion) ?><span class="tb-sr">: <?= h($titulo) ?></span></a>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($vista === 'inicio'): ?>
<section class="tb-pendientes" aria-labelledby="tb-pendientes">
    <h2 id="tb-pendientes">Pendientes</h2>
    <div class="tb-lista">
        <?php if ($gestionar): ?>
        <div><a href="solicitudes.php?estado=pendiente">Solicitudes por revisar</a><strong aria-label="<?= panel_pendientes_solicitudes() ?> pendientes"><?= panel_pendientes_solicitudes() ?></strong></div>
        <div><a href="inicio.php?vista=publicaciones">Publicaciones en revisión</a><small>Consulta el estado en cada sección.</small></div>
        <?php else: ?>
        <div><a href="inicio.php?vista=publicaciones">Borradores y publicaciones</a><small>Continúa desde la sección correspondiente.</small></div>
        <?php endif; ?>
    </div>
</section>
<?php elseif ($vista === 'ayuda'): ?>
<section class="tb-card tb-recurso"><h2>Guías completas</h2>
    <p>Si necesitas algo más específico, elige solo el módulo que quieres repasar.</p>
    <?php if (tour_pendiente($u)): ?><p>Hay un recorrido asignado a tu cuenta. Puedes abrirlo cuando te acomode.</p><?php endif; ?>
    <div class="tb-acciones" data-tour="ayuda"><button id="abrirTour" class="btn btnline" type="button">Tutorial por módulos</button><a class="btn btnline" href="manual.php" target="_blank" rel="noopener">Manual en PDF</a></div>
</section>
<?php elseif ($vista === 'bienvenida'): ?>
<section class="tb-card tb-recurso" aria-labelledby="tb-paso">
    <p>Paso <?= $paso ?> de 3</p>
    <h2 id="tb-paso"><?= h($pasos[$paso - 1][0]) ?></h2>
    <p><?= h($pasos[$paso - 1][1]) ?></p>
    <div class="tb-acciones">
        <?php if ($paso > 1): ?><a class="btn btnline" href="?vista=bienvenida&amp;paso=<?= $paso - 1 ?>">Anterior</a><?php endif; ?>
        <?php if ($paso < 3): ?>
        <a class="btn btnline" href="inicio.php">Saltar</a>
        <a class="btn btnred" href="?vista=bienvenida&amp;paso=<?= $paso + 1 ?>">Siguiente</a>
        <?php else: ?><a class="btn btnred" href="inicio.php">Ir a Inicio</a><?php endif; ?>
    </div>
</section>
<?php elseif ($vista === 'cuenta'): ?>
<section class="tb-card tb-recurso"><h2>Sesión</h2><p><strong><?= h($u['nombre']) ?></strong> · <?= h(ROLES[$u['rol']]) ?></p><p>Cierra la sesión al terminar, sobre todo si usas un computador compartido.</p>
    <form action="salir.php" method="post"><?= campo_csrf() ?><button class="btn btnline" type="submit">Cerrar sesión</button></form>
</section>
<?php endif; ?>
<?php pie(); ?>
