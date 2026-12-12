<?php
/* Trasbambalinas: navegación y accesos sin modificar permisos de módulos. */
function panel_menu(bool $gestionar): array {
    return [
        'inicio' => ['inicio.php', 'Inicio'],
        'actividades' => ['inicio.php?vista=actividades', 'Actividades'],
        'publicaciones' => ['inicio.php?vista=publicaciones', 'Publicaciones'],
        ...($gestionar ? ['comunicaciones' => ['inicio.php?vista=comunicaciones', 'Comunicaciones']] : []),
        'medios' => ['medios.php', 'Biblioteca de fotos'],
        'cuenta' => ['inicio.php?vista=cuenta', 'Mi cuenta'],
    ];
}

function panel_categoria(string $activo): string {
    return match ($activo) {
        'solicitudes', 'actividades', 'archivo' => 'actividades',
        'mod-evento', 'mod-asi-fue', 'mod-exposicion', 'mod-noticia', 'mod-educacion' => 'publicaciones',
        'comunicaciones', 'newsletter', 'correos', 'anden' => 'comunicaciones',
        'cuenta', 'usuarios', 'visitas', 'secciones', 'editorial', 'ajustes' => 'cuenta',
        'ayuda', 'bienvenida' => 'ayuda',
        default => $activo,
    };
}

function panel_regreso(string $activo, string $ruta): array {
    if ($ruta === 'solicitud.php') return ['solicitudes.php', 'Solicitudes de espacios'];
    if ($ruta === 'editar.php') return ['inicio.php?vista=publicaciones', 'Publicaciones'];
    if ($activo === 'bienvenida') return ['inicio.php?vista=ayuda', 'Ayuda'];
    if (in_array($activo, ['visitas', 'secciones', 'editorial'], true)) return ['inicio.php?vista=ajustes', 'Configuración'];
    $padres = panel_menu(true);
    $grupo = panel_categoria($activo);
    return ($activo !== $grupo && isset($padres[$grupo])) || ($ruta === 'cuenta.php')
        ? $padres[$grupo]
        : ['inicio.php', 'Inicio'];
}

function panel_vista(string $vista): string {
    $permitidas = ['inicio', 'actividades', 'publicaciones', 'comunicaciones', 'cuenta', 'ajustes', 'ayuda', 'bienvenida'];
    return in_array($vista, $permitidas, true) ? $vista : 'inicio';
}

function panel_secciones(bool $crear = false): array {
    $secciones = [
        ['Agenda y actividades', 'Próximas actividades y borradores sin fecha.', 'evento', ''],
        ['Así fue', 'Reseñas de actividades anteriores.', 'evento', '&vista=asi-fue'],
        ['Exposiciones', 'Fichas de exposiciones del centro cultural.', 'exposicion', ''],
        ['Noticias', 'Avisos y noticias institucionales.', 'noticia', ''],
        ['Educación', 'Programas y contenidos formativos.', 'educacion', ''],
    ];
    return array_map(static function (array $s) use ($crear): array {
        [$nombre, $detalle, $tipo, $vista] = $s;
        return [$nombre, $detalle, ($crear ? 'editar' : 'contenidos') . ".php?tipo={$tipo}{$vista}", $crear ? 'Crear borrador' : 'Ver publicaciones'];
    }, $secciones);
}

function panel_ayuda(string $activo, bool $gestionar): ?string {
    return match ($activo) {
        'solicitudes' => $gestionar
            ? 'Solo las solicitudes aprobadas reservan el horario. Antes de decidir, revisa la ficha y su historial. Las notas son internas.'
            : 'Puedes consultar los antecedentes y agregar notas internas. Solo un editor o administrador puede reservar o responder.',
        'mod-evento', 'mod-asi-fue', 'mod-exposicion', 'mod-noticia', 'mod-educacion' => $gestionar
            ? 'Un borrador no aparece en la web. Revisa la vista previa y publica solo cuando la ficha esté lista. El material recibido sigue siendo interno.'
            : 'Guarda el borrador para continuarlo después o envíalo a revisión. Solo un editor o administrador publica.',
        'medios' => 'Busca por título de la publicación o abre Sin asignar. Subir una foto a la biblioteca no la publica automáticamente.',
        'newsletter' => 'La cartelera usa actividades y exposiciones publicadas. El envío de prueba no se envía a los suscriptores.',
        'anden' => 'MP3 reproduce solo audio; YouTube conserva el video. Comprueba título y artista antes de guardar.',
        default => null,
    };
}
