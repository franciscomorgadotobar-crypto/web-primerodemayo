<?php
/* Prueba de rutas en PHP con sesión y datos ficticios. Nunca contacta MySQL. */
function comprobar(bool $ok, string $mensaje): void {
    if (!$ok) throw new RuntimeException($mensaje);
}
function limpiar(string $dir): void {
    foreach (array_diff(scandir($dir), ['.','..']) as $nombre) {
        $hijo = $dir . '/' . $nombre;
        if (is_dir($hijo)) limpiar($hijo); else unlink($hijo);
    }
    rmdir($dir);
}
$tmp = sys_get_temp_dir() . '/ccpm-panel-' . bin2hex(random_bytes(6));
mkdir($tmp . '/socio', 0700, true);
mkdir($tmp . '/agendar/api', 0700, true);
try {
    foreach (['_base.php', '_panel.php', 'inicio.php', 'index.php', 'socio.css', 'tour.js'] as $archivo) {
        copy(dirname(__DIR__) . '/socio/' . $archivo, $tmp . '/socio/' . $archivo);
    }
    file_put_contents($tmp . '/agendar/api/_comun.php', <<<'PHP_COMUN'
<?php
class DatosFicticiosPanel {
    function prepare(string $sql): self { return $this; }
    function execute(array $params): bool { return $params === [1]; }
    function fetch(): array {
        return ['id'=>1, 'nombre'=>'Prueba <Equipo>', 'email'=>'prueba@example.invalid', 'activo'=>1,
                'rol'=>$GLOBALS['rol'], 'tour_modulos'=>'auto', 'tour_visto'=>null, 'tour_resultado'=>null];
    }
    function query(string $sql): self {
        if (!str_contains($sql, 'SELECT COUNT(*)')) throw new RuntimeException('Consulta ajena a la prueba');
        return $this;
    }
    function fetchColumn(): int { return 3; }
}
function db(): DatosFicticiosPanel { return new DatosFicticiosPanel(); }
PHP_COMUN);
    file_put_contents($tmp . '/ruta.php', <<<'PHP_RUTA'
<?php
[$script, $rol, $pagina, $query] = $argv;
session_save_path(__DIR__);
session_name('ccpm_socio');
session_id(bin2hex(random_bytes(8)));
if ($rol !== 'anon') {
    session_start();
    $_SESSION = ['uid'=>1, 'visto'=>time()];
    session_write_close();
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/socio/' . $pagina;
$_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'] . '?' . $query;
parse_str($query, $_GET);
require __DIR__ . '/socio/' . $pagina;
PHP_RUTA);
    $ruta = static function(string $rol, string $query = '', string $archivo = 'inicio.php') use ($tmp): string {
        $cmd = implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-d', 'display_errors=1', "$tmp/ruta.php", $rol, $archivo, $query]));
        exec($cmd . ' 2>&1', $lineas, $status);
        $salida = implode("\n", $lineas);
        comprobar($status === 0 && !preg_match('/Fatal error|Parse error|Ocurrió un error|Warning:/i', $salida), $salida);
        return $salida;
    };
    $ids = static fn(string $html): string => substr($html, strpos($html, '<nav class="tb-nav"'), strpos($html, '</nav>') - strpos($html, '<nav class="tb-nav"'));
    comprobar($ruta('anon') === '', 'La entrada no autenticada no debe mostrar el panel.');
    $login = $ruta('anon', '', 'index.php');
    comprobar(str_contains($login, 'Trasbambalinas') && str_contains($login, 'type="password"') && str_contains($login, 'name="csrf"'), 'La entrada conserva contraseña y CSRF.');
    $socio = $ruta('socio');
    comprobar(str_contains($socio, 'Tu trabajo de hoy') && str_contains($socio, 'Prueba &lt;Equipo&gt;'), 'Inicio autenticado escapa el nombre.');
    comprobar(substr_count($ids($socio), '<a class="navitem') === 5, 'Socio: cinco destinos principales.');
    comprobar($ruta('socio', 'vista=comunicaciones') === 'Acceso no autorizado.', 'Socio no puede abrir Comunicaciones.');
    comprobar($ruta('socio', 'vista=ajustes') === 'Acceso no autorizado.', 'Socio no puede abrir ajustes.');
    $editor = $ruta('editor', 'vista=comunicaciones');
    comprobar(substr_count($ids($editor), '<a class="navitem') === 6, 'Editor: seis destinos principales.');
    comprobar(str_contains($editor, 'newsletter.php') && !str_contains($editor, 'correos.php') && !str_contains($editor, 'anden.php'), 'Editor sin acceso ampliado solo ve Cartelera.');
    comprobar(str_contains($ruta('admin', 'vista=comunicaciones'), 'correos.php'), 'Admin ve plantillas institucionales.');
    comprobar(!str_contains($ruta('editor', 'vista=cuenta'), 'usuarios.php') && str_contains($ruta('admin', 'vista=cuenta'), 'usuarios.php'), 'Usuarios y permisos solo aparece para Admin.');
    comprobar(str_contains($ruta('admin'), '3 pendientes'), 'Inicio muestra el conteo de la agenda.');
    comprobar(str_contains($ruta('socio', 'vista=actividades'), 'contenidos.php?tipo=evento&amp;vista=asi-fue'), 'Así fue conserva su ruta real.');
    $publicaciones = $ruta('socio', 'vista=publicaciones&accion=nueva');
    comprobar(substr_count($publicaciones, 'href="editar.php?tipo=') === 5, 'Creación permite elegir cinco secciones.');
    for ($paso = 1; $paso <= 3; $paso++) {
        $bienvenida = $ruta('socio', "vista=bienvenida&paso=$paso");
        comprobar(str_contains($bienvenida, "Paso $paso de 3") && !str_contains($bienvenida, 'method="get" action="tour.php"'), 'La bienvenida usa enlaces, no toca asignaciones.');
        comprobar(str_contains($bienvenida, 'data-tour="inicio,solicitudes,contenidos,fotos"'), 'Las asignaciones previas permanecen durante la bienvenida.');
    }
    $ayuda = $ruta('socio', 'vista=ayuda');
    comprobar(str_contains($ayuda, 'id="abrirTour"') && str_contains($ayuda, 'href="manual.php"'), 'Hay tutorial y manual bajo demanda.');
    comprobar(str_contains($ruta('socio', 'vista[]=invalida'), 'Tu trabajo de hoy'), 'Query inválida cae de forma segura en Inicio.');
    if (($argv[1] ?? '') === '--exportar-ui') {
        $salida = $argv[2] ?? '';
        if (!is_dir($salida)) throw new RuntimeException('Falta el directorio de salida sintético.');
        foreach (['socio', 'editor', 'admin'] as $rol) {
            foreach (['inicio', 'actividades', 'publicaciones', 'comunicaciones', 'cuenta', 'ayuda'] as $vista) {
                file_put_contents("$salida/$rol-$vista.html", $ruta($rol, $vista === 'inicio' ? '' : "vista=$vista"));
            }
            foreach ([1,2,3] as $p) file_put_contents("$salida/$rol-bienvenida-$p.html", $ruta($rol, "vista=bienvenida&paso=$p"));
        }
        file_put_contents("$salida/socio-publicaciones-nueva.html", $publicaciones);
        file_put_contents("$salida/anon-login.html", $login);
    }
    fwrite(STDOUT, "Trasbambalinas: rutas sintéticas y permisos verificados.\n");
} finally {
    limpiar($tmp);
}
