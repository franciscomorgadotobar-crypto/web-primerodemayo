<?php
/* Rutas PHP reales con sesiones y tráfico sintéticos: sin MySQL ni red externa. */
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
mkdir($tmp . '/api', 0700, true);
$server = null;
try {
    foreach (['_base.php', '_panel.php', 'inicio.php', 'index.php', 'visitas.php', 'anden.php', 'secciones.php', 'contenidos.php', '_contenidos.php', '_recuperacion.php'] as $archivo) {
        copy(dirname(__DIR__) . '/socio/' . $archivo, $tmp . '/socio/' . $archivo);
    }
    foreach (['_archivo.php','_jornadas.php'] as $archivo) copy(dirname(__DIR__) . '/agendar/api/' . $archivo, $tmp . '/agendar/api/' . $archivo);
    foreach (['_anden.php','_secciones.php'] as $archivo) file_put_contents($tmp . '/api/' . $archivo, '<?php // entorno de prueba');
    file_put_contents($tmp . '/agendar/api/_comun.php', <<<'PHP_COMUN'
<?php
class DatosFicticiosPanel implements IteratorAggregate {
    private string $sql = '';
    function prepare(string $sql): self { $this->sql = $sql; return $this; }
    function fetchAll(int $mode = 0): array {
        if (str_contains($this->sql, 'FROM agenda_solicitudes s WHERE')) {
            if (!str_contains($this->sql, "s.estado='aprobada'") || !str_contains($this->sql,'s.interna=0') || !str_contains($this->sql,'NOT EXISTS')) throw new RuntimeException('Filtro de difusión incompleto');
            return [['id'=>12,'tipo'=>'Taller','motivo'=>'Taller de prueba <privado>','fecha'=>'2027-01-04','proxima'=>'2027-01-04','n'=>5]];
        }
        return [];
    }
    function execute(array $params): bool { return true; }
    function fetch(): array {
        return ['id'=>1, 'nombre'=>'Prueba <Equipo>', 'email'=>'prueba@example.invalid',
                'activo'=>(int)($GLOBALS['rol'] !== 'inactivo'),
                'rol'=>$GLOBALS['rol'], 'tour_modulos'=>'auto', 'tour_visto'=>null, 'tour_resultado'=>null];
    }
    function query(string $sql): self {
        if (!str_contains($sql, 'SELECT COUNT(*)') && !str_contains($sql, 'SELECT MIN(fecha)')) {
            throw new RuntimeException('Consulta ajena a la prueba');
        }
        return $this;
    }
    function fetchColumn(): int { return 3; }
    function getIterator(): Traversable {
        yield ['fecha'=>date('Y-m-d'),'ruta'=>'/enlaces','origen'=>'Instagram','evento'=>'vista','cantidad'=>42];
    }
}
function db(): DatosFicticiosPanel { return new DatosFicticiosPanel(); }
PHP_COMUN);
    file_put_contents($tmp . '/socio/portada-prueba.php', <<<'PHP_PORTADA'
<?php
require __DIR__ . '/_base.php';
requiere_login();
cabecera('Solicitudes de espacios', 'solicitudes');
echo '<div class="pageHeading"><h1>Solicitudes de espacios</h1></div>';
pie();
PHP_PORTADA);
    file_put_contents($tmp . '/ruta.php', <<<'PHP_RUTA'
<?php
$rol = $_SERVER['HTTP_X_FIXTURE_ROLE'] ?? 'anon';
session_save_path(__DIR__);
session_name('ccpm_socio');
session_id(bin2hex(random_bytes(8)));
if ($rol !== 'anon') {
    session_start();
    $_SESSION = ['uid'=>1, 'visto'=>time()];
    session_write_close();
}
$pagina = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (!preg_match('#^/socio/[a-z-]+\.php$#', $pagina)) { http_response_code(404); exit; }
require __DIR__ . $pagina;
PHP_RUTA);
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $addr = stream_socket_get_name($sock, false);
    fclose($sock);
    $server = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-S', $addr, "$tmp/ruta.php"],
        [0=>['pipe','r'], 1=>['file', "$tmp/php.log", 'a'], 2=>['file', "$tmp/php.log", 'a']], $pipes, $tmp);
    if (!is_resource($server)) throw new RuntimeException('No se pudo iniciar PHP de pruebas.');
    fclose($pipes[0]);
    for ($i=0; $i<100; $i++) {
        $ready = @stream_socket_client("tcp://$addr", $errno, $errstr, 0.2);
        if ($ready) { fclose($ready); break; }
        usleep(20000);
    }
    $ruta = static function(string $rol, string $ruta) use ($addr): array {
        $context = stream_context_create(['http'=>[
            'header'=>"X-Fixture-Role: $rol\r\n",
            'ignore_errors'=>true, 'follow_location'=>0, 'timeout'=>3,
        ]]);
        $html = file_get_contents("http://$addr/socio/$ruta", false, $context);
        $http = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
        comprobar(is_string($html) && !preg_match('/Fatal error|Parse error|Ocurrió un error|Warning:/i', $html), 'Respuesta PHP inválida: '.$html);
        return [(int)explode(' ', $http[0])[1], $html, implode("\n", $http)];
    };
    [$code, $login] = $ruta('anon', 'index.php');
    comprobar($code === 200 && str_contains($login, '<h1>Soy socio</h1>') && str_contains($login, 'name="csrf"'), 'Acceso original con CSRF.');
    foreach (['visitas.php', 'inicio.php?vista=bienvenida', 'contenidos.php?tipo=evento'] as $page) {
        [$code, $html, $headers] = $ruta('anon', $page);
        comprobar($code === 302 && $html === '' && str_contains($headers, 'Location: ./'), 'Anónimo no recibe contenido privado: '.$page);
    }
    comprobar($ruta('inactivo', 'visitas.php')[0] === 302, 'Una cuenta desactivada no puede ver tráfico.');
    comprobar(str_contains($ruta('socio', 'index.php')[2], 'Location: solicitudes.php'), 'Entrada conectada vuelve a solicitudes.');
    foreach (['socio', 'editor', 'admin'] as $rol) {
        [$code, $html, $headers] = $ruta($rol, 'visitas.php?dias=90');
        comprobar($code === 200 && str_contains($html, '<strong>42</strong>') && str_contains($html, 'value="90" selected'), 'Tráfico y filtro para '.$rol);
        comprobar(str_contains($headers, 'Cache-Control: private, no-store'), 'El tráfico no se almacena en caché.');
        comprobar(str_contains($html, 'Prueba &lt;Equipo&gt;'), 'El nombre de la cuenta se muestra escapado.');
        comprobar((bool)preg_match('#<nav aria-label="Menú del panel">(.*?)</nav>#s', $html, $menu), 'Existe un menú único.');
        preg_match_all('/href="([^"]+)"/', $menu[1], $enlaces);
        comprobar(count($enlaces[1]) === count(array_unique($enlaces[1])), 'No hay enlaces duplicados.');
        foreach (['solicitudes.php','archivo.php','contenidos.php?tipo=evento','contenidos.php?tipo=evento&amp;vista=asi-fue',
            'contenidos.php?tipo=exposicion','contenidos.php?tipo=noticia','contenidos.php?tipo=educacion','medios.php','visitas.php',
            'manual.php','cuenta.php'] as $link) {
            comprobar(in_array($link, $enlaces[1], true), 'Acceso directo del manual: '.$link);
        }
        foreach (['newsletter.php' => $rol !== 'socio', 'correos.php' => $rol === 'admin', 'usuarios.php' => $rol === 'admin', 'anden.php' => false,
            'secciones.php' => false] as $link => $visible) {
            comprobar(in_array($link, $enlaces[1], true) === $visible, 'Permiso de menú: '.$rol.' '.$link);
        }
        foreach (['anden.php','secciones.php'] as $ajuste) comprobar($ruta($rol, $ajuste)[0] === 403, 'El permiso nuevo no se extiende a '.$ajuste);
        comprobar(str_contains($ruta($rol, 'inicio.php?vista=ajustes')[2], 'Location: visitas.php'), 'Compatibilidad sin abrir configuración.');
        [$code, $agenda, $headers] = $ruta($rol, 'contenidos.php?tipo=evento');
        comprobar($code === 200 && str_contains($agenda, 'Reservas aprobadas sin publicación (1)') && str_contains($agenda, 'Taller de prueba &lt;privado&gt;') && str_contains($agenda, '5 jornada(s)'), 'Reserva pendiente visible en agenda: '.$rol);
        comprobar(str_contains($agenda, 'Preparar publicación') === ($rol !== 'socio'), 'Permiso para preparar publicación: '.$rol);
        comprobar(str_contains($headers, 'Cache-Control: private, no-store'), 'Agenda privada sin caché.');
        comprobar(!str_contains($ruta($rol, 'contenidos.php?tipo=evento&vista=asi-fue')[1], 'Reservas aprobadas sin publicación'), 'No mezcla aprobadas con Así fue.');
        comprobar(!str_contains($ruta($rol, 'contenidos.php?tipo=evento&estado=publicado')[1], 'Reservas aprobadas sin publicación'), 'No mezcla reservas con publicados.');
        $s = $ruta($rol, 'portada-prueba.php')[1];
        if (($argv[1] ?? '') === '--exportar-ui') {
            $out = $argv[2] ?? '';
            if (!is_dir($out)) throw new RuntimeException('Falta el directorio de salida sintético.');
            file_put_contents("$out/$rol-solicitudes.html", $s);
            file_put_contents("$out/$rol-visitas.html", $html);
            file_put_contents("$out/anon-login.html", $login);
        }
        foreach ([1,2,3] as $paso) {
            [$code, $guia] = $ruta($rol, "inicio.php?vista=bienvenida&paso=$paso");
            comprobar($code === 200 && str_contains($guia, "Paso $paso de 3") && !str_contains($guia, 'action="tour.php"'), 'Guía rápida no altera asignaciones.');
            if (($argv[1] ?? '') === '--exportar-ui') file_put_contents("$out/$rol-guia-$paso.html", $guia);
        }
    }
    foreach (['actividades'=>'solicitudes.php','publicaciones'=>'contenidos.php?tipo=evento','cuenta'=>'cuenta.php','ayuda'=>'inicio.php?vista=bienvenida'] as $vista=>$destino) {
        comprobar(str_contains($ruta('socio', "inicio.php?vista=$vista")[2], "Location: $destino"), 'Enlace anterior: '.$vista);
    }
    comprobar($ruta('socio', 'inicio.php?vista=comunicaciones')[0] === 403, 'Comunicación sigue restringida.');
    comprobar(str_contains($ruta('editor', 'inicio.php?vista=comunicaciones')[2], 'Location: newsletter.php'), 'Editor abre Newsletter.');
    fwrite(STDOUT, "Trasbambalinas: navegación, compatibilidad y tráfico validados con tres roles.\n");
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    limpiar($tmp);
}
