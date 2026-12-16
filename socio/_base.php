<?php
/* Base del portal privado «Soy socio»: sesión, permisos, CSRF y plantilla. */
require dirname(__DIR__) . '/agendar/api/_comun.php';

const ROLES = ['admin' => 'Administrador', 'editor' => 'Editor', 'socio' => 'Socio colaborador'];
const SESION_MAX_INACTIVA = 7200; // 2 horas
const MAX_INTENTOS_LOGIN = 6;      // por IP cada 15 minutos

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');

/* Errores graves: se registran en privado/errores-socio.log (fuera de la web) y se muestran
   con detalle solo a administradores con sesión iniciada; al resto, un mensaje genérico. */
function mostrar_error_fatal(string $msg): void {
    @file_put_contents(dirname(__DIR__, 2) . '/privado/errores-socio.log', date('c') . ' ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '') . "\n  {$msg}\n", FILE_APPEND);
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    $esAdmin = false;
    try { $esAdmin = (($GLOBALS['__usuario_rol'] ?? '') === 'admin'); } catch (Throwable $e) {}
    echo '<div style="font-family:system-ui;max-width:720px;margin:40px auto;padding:20px;border-left:5px solid #e3000f;background:#fff">'
        . '<h2 style="margin-top:0">Ocurrió un error</h2><p>No se pudo completar la acción. Vuelve atrás e inténtalo de nuevo.</p>'
        . ($esAdmin ? '<pre style="white-space:pre-wrap;background:#f4f4f4;padding:12px;font-size:12px">' . htmlspecialchars($msg) . '</pre>' : '')
        . '<p><a href="solicitudes.php">Volver al panel</a></p></div>';
}
set_exception_handler(function (Throwable $e) {
    mostrar_error_fatal(get_class($e) . ': ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
});
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        mostrar_error_fatal("Error fatal: {$e['message']} en " . basename($e['file']) . ":{$e['line']}");
    }
});

session_name('ccpm_socio');
session_set_cookie_params(['lifetime' => 0, 'path' => '/socio/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
session_start();

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function usuario(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (empty($_SESSION['uid'])) return null;
    if (time() - ($_SESSION['visto'] ?? 0) > SESION_MAX_INACTIVA) { cerrar_sesion(); return null; }
    $st = db()->prepare("SELECT id, nombre, email, rol, activo, tour_modulos, tour_visto, tour_resultado FROM socio_usuarios WHERE id = ?");
    $st->execute([$_SESSION['uid']]);
    $fila = $st->fetch();
    if (!$fila || !$fila['activo']) { cerrar_sesion(); return null; }
    $_SESSION['visto'] = time();
    $GLOBALS['__usuario_rol'] = $fila['rol'];
    return $u = $fila;
}

function cerrar_sesion(): void {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}

function requiere_login(): array {
    $u = usuario();
    if (!$u) {
        $_SESSION['volver'] = $_SERVER['REQUEST_URI'] ?? '';
        header('Location: ./');
        exit;
    }
    return $u;
}

function puede(string $accion): bool {
    $rol = usuario()['rol'] ?? '';
    return match ($accion) {
        'gestionar' => in_array($rol, ['admin', 'editor'], true), // aprobar, proponer, rechazar, cancelar
        'usuarios'  => $rol === 'admin',
        'notas'     => $rol !== '',
        default     => false,
    };
}

// Permiso de configuración: no concede ni depende del acceso de lectura a estadísticas.
function puede_configurar_sitio(): bool {
    $u = usuario();
    return $u !== null && hash_equals('b6a687124073a27b3c34a4faaed986f90ee5872bad5193e030462e10cb9f66fa', hash('sha256', mb_strtolower(trim((string)$u['email']))));
}

/* Tutorial guiado: partes disponibles y qué roles las ven (el recorrido está en tour.js). */
const TOUR_PARTES = [
    'inicio'      => ['Bienvenida y menú',        ['admin', 'editor', 'socio']],
    'solicitudes' => ['Solicitudes de espacios',  ['admin', 'editor', 'socio']],
    'contenidos'  => ['Publicar contenido',       ['admin', 'editor', 'socio']],
    'fotos'       => ['Biblioteca de fotos',      ['admin', 'editor', 'socio']],
    'newsletter'  => ['Newsletter',               ['admin', 'editor']],
    'usuarios'    => ['Usuarios y tutoriales',    ['admin']],
];
function tour_partes_rol(string $rol): array {
    return array_keys(array_filter(TOUR_PARTES, fn($p) => in_array($rol, $p[1], true)));
}
/* Partes que la persona tiene asignadas y aún no ve ('auto' = todas las de su rol). */
function tour_pendiente(array $usr): array {
    $v = (string)($usr['tour_modulos'] ?? '');
    if ($v === '') return [];
    $rol = tour_partes_rol((string)$usr['rol']);
    return $v === 'auto' ? $rol : array_values(array_intersect($rol, explode(',', $v)));
}

function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function campo_csrf(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function verificar_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('La sesión expiró o el formulario no es válido. Vuelve atrás y recarga la página.');
    }
}

/* Envía por correo un enlace personal para crear (invitación) o restablecer (recuperar) la contraseña.
   En la base se guarda solo la huella SHA-256 del enlace. Devuelve si el correo salió. */
function enviar_enlace_clave(array $usr, string $tipo): bool {
    $token = bin2hex(random_bytes(32));
    $horas = $tipo === 'invitacion' ? 72 : 2;
    db()->prepare("UPDATE socio_usuarios SET enlace_hash = ?, enlace_expira = (NOW() + INTERVAL {$horas} HOUR) WHERE id = ?")
        ->execute([hash('sha256', $token), $usr['id']]);
    $link = url_base() . "/socio/activar.php?u={$usr['id']}&t={$token}";
    $rol = ROLES[$usr['rol']] ?? '';
    if ($tipo === 'invitacion') {
        $asunto = 'Te invitamos al portal «Soy socio» · Centro Cultural Primero de Mayo';
        $cuerpo = "Hola {$usr['nombre']}:\n\n"
            . "Te creamos una cuenta en «Soy socio», el portal privado del Centro Cultural Primero de Mayo.\n\n"
            . "Usuario: {$usr['email']}\nRol: {$rol}\n\n"
            . "Para activarla, crea tu contraseña en este enlace (válido por {$horas} horas):\n{$link}\n\n"
            . "Después podrás entrar siempre desde " . url_base() . "/socio/ o con el botón «Soy socio» del sitio.\n\n"
            . "Si no esperabas este correo, puedes ignorarlo.\n\nCentro Cultural Primero de Mayo\n";
    } else {
        $asunto = 'Restablecer tu contraseña · Soy socio';
        $cuerpo = "Hola {$usr['nombre']}:\n\n"
            . "Recibimos una solicitud para restablecer tu contraseña de «Soy socio».\n\n"
            . "Crea una nueva en este enlace (válido por {$horas} horas):\n{$link}\n\n"
            . "Si no fuiste tú, ignora este correo: tu contraseña actual sigue funcionando.\n\nCentro Cultural Primero de Mayo\n";
    }
    return enviar_correo($usr['email'], $asunto, $cuerpo, AVISO_EMAIL);
}

function aviso(string $texto, string $tipo = 'ok'): void { $_SESSION['aviso'] = [$tipo, $texto]; }
function redirigir(string $url): void { header("Location: {$url}"); exit; }

function cabecera(string $titulo, string $activo = ''): void {
    $u = usuario();
    $aviso = $_SESSION['aviso'] ?? null; unset($_SESSION['aviso']);
    $pend = 0;
    if ($u) $pend = (int)db()->query("SELECT COUNT(*) FROM agenda_solicitudes WHERE estado IN ('pendiente') AND jornada_de IS NULL")->fetchColumn();
    $nav = function (string $href, string $txt, string $clave, string $extra = '') use ($activo) {
        $actual = $activo === $clave;
        return '<a class="navitem' . ($actual ? ' active' : '') . '" href="' . h($href) . '"'
            . ($actual ? ' aria-current="page"' : '') . ">{$txt}{$extra}</a>";
    };
    ?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= h($titulo) ?> · Soy socio</title>
<link rel="icon" href="../img/logo.webp">
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="socio.css?v=<?= (int)@filemtime(__DIR__ . '/socio.css') ?>"><link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
<meta name="theme-color" content="#0b0b0b">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Soy socio">
<script src="/pwa.js" defer></script>
</head>
<?php if ($u): ?>
<body data-rol="<?= h($u['rol']) ?>" data-tour="<?= h(implode(',', tour_pendiente($u))) ?>" data-csrf="<?= h(csrf()) ?>">
<script>window.CCPM_TOUR_PARTES = <?= json_encode(array_map(fn($k) => ['id' => $k, 'nombre' => TOUR_PARTES[$k][0]], tour_partes_rol($u['rol'])), JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="tour.js?v=<?= (int)@filemtime(__DIR__ . '/tour.js') ?>" defer></script>
<?php else: ?><body><?php endif; ?>
<?php if ($u): ?>
<a class="panel-saltar" href="#contenido">Ir al contenido</a>
<aside class="sidebar">
  <a class="brand" href="solicitudes.php">Soy socio<b>Primero de Mayo</b></a>
  <nav aria-label="Menú del panel">
  <div class="sideLabel">Gestión</div>
  <?= $nav('solicitudes.php', 'Solicitudes de espacios', 'solicitudes', $pend ? " <span class=\"contador\">{$pend}</span>" : '') ?>
  <?= $nav('archivo.php', 'Archivo de actividades', 'archivo') ?>
  <div class="sideLabel">Contenido del sitio</div>
  <?= $nav('contenidos.php?tipo=evento', 'Agenda y actividades', 'mod-evento') ?>
  <?= $nav('contenidos.php?tipo=evento&vista=asi-fue', 'Así fue', 'mod-asi-fue') ?>
  <?= $nav('contenidos.php?tipo=exposicion', 'Exposiciones', 'mod-exposicion') ?>
  <?= $nav('contenidos.php?tipo=noticia', 'Noticias', 'mod-noticia') ?>
  <?= $nav('contenidos.php?tipo=educacion', 'Educación', 'mod-educacion') ?>
  <?= $nav('medios.php', 'Biblioteca de fotos', 'medios') ?>
  <?php if (puede_configurar_sitio() && puede('gestionar')) echo $nav('anden.php', 'El Andén · Música', 'anden'); ?>
  <?php if (in_array($u['rol'], ['admin', 'editor'], true)): ?><div class="sideLabel">Comunicación</div><?= $nav('newsletter.php', 'Newsletter', 'newsletter') ?><?php if ($u['rol'] === 'admin') echo $nav('correos.php', 'Correos automáticos', 'correos'); ?><?php endif; ?>
  <div class="sideLabel">Analítica</div><?= $nav('visitas.php', 'Estadísticas web', 'visitas') ?>
  <?php if (puede_configurar_sitio()): ?><div class="sideLabel">Configuración</div><?= $nav('secciones.php', 'Secciones del Home', 'secciones') ?><?php endif; ?>
  <div class="sideLabel">Ayuda</div>
  <button class="navitem" type="button" data-pwa-install hidden>Instalar app</button>
  <div id="menu-ayuda" data-tour="ayuda"><button class="navitem" type="button" id="abrirTour">Tutorial guiado</button><a class="navitem" href="manual.php" target="_blank" rel="noopener">Manual en PDF</a><?= $nav('inicio.php?vista=bienvenida', 'Guía rápida', 'bienvenida') ?></div>
  <div class="sideLabel">Cuenta</div>
  <?php if (puede('usuarios')) echo $nav('usuarios.php', 'Usuarios y permisos', 'usuarios'); ?>
  <?php if ($u['rol'] === 'admin' && is_file(dirname(__DIR__) . '/agendar/api/_editorial.php')) { require_once dirname(__DIR__) . '/agendar/api/_editorial.php'; if (editorial_puede_administrar($u)) echo $nav('editorial.php', 'Integración editorial', 'editorial'); } ?>
  <?= $nav('cuenta.php', 'Mi cuenta', 'cuenta') ?>
  <form method="post" action="salir.php"><?= campo_csrf() ?><button class="navitem" type="submit">Cerrar sesión</button></form>
  </nav>
  <div class="sideBottom"><?= h($u['nombre']) ?><br><?= h(ROLES[$u['rol']]) ?></div>
</aside>
<main class="main" id="contenido" tabindex="-1"><div class="top"><span class="topTitle"><?= h($titulo) ?></span><a class="btn btnline" href="../" target="_blank" rel="noopener">Ver sitio público ↗</a></div>
<div class="mainContent">
<?php else: ?>
<main class="solo"><div class="mainContent">
<?php endif; ?>
<?php if ($aviso): ?><div class="flash <?= h($aviso[0]) ?>" role="status"><?= h($aviso[1]) ?></div><?php endif;
}

function pie(): void { echo "</div></main></body></html>"; }

function estado_badge(string $e): string { return '<span class="status ' . h($e) . '">' . h(ESTADOS[$e] ?? $e) . '</span>'; }
