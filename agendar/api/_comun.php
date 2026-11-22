<?php
/* Funciones comunes del sistema de agendamiento.
   La configuración (credenciales MySQL) vive FUERA de public_html:
   /domains/culturasanbernardo.cl/privado/agenda-config.php  (ver docs/agenda-config.ejemplo.php) */

declare(strict_types=1);
date_default_timezone_set('America/Santiago');
mb_internal_encoding('UTF-8');

const BLOQUES = [
    'manana' => ['nombre' => 'Mañana', 'desde' => '09:00', 'hasta' => '13:00'],
    'tarde'  => ['nombre' => 'Tarde',  'desde' => '14:00', 'hasta' => '18:00'],
    'noche'  => ['nombre' => 'Noche',  'desde' => '19:00', 'hasta' => '22:00'],
];
const CERRADOS = ['01-01', '09-18', '09-19', '12-25'];
const MAX_SOLICITUDES_POR_HORA = 5;
// Casilla del centro que recibe las solicitudes y a la que responden las personas.
const AVISO_EMAIL = 'culturasanbdo@gmail.com';
// Casilla del dominio desde la que salen todos los correos (debe existir en Hostinger).
const REMITENTE = 'contactocc1m@culturasanbernardo.cl';

function config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $ruta = dirname(__DIR__, 3) . '/privado/agenda-config.php';
    if (!is_file($ruta)) {
        responder(['ok' => false, 'error' => 'El sistema de agendamiento aún no está configurado.'], 503);
    }
    $cfg = require $ruta;
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = config();
    try {
        $pdo = new PDO(
            "mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4",
            $c['db_user'], $c['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
    } catch (Throwable $e) {
        error_log('agenda db: ' . $e->getMessage());
        responder(['ok' => false, 'error' => 'No pudimos conectar con la base de datos.'], 503);
    }
    // Misma intercalación que las tablas, para que las comparaciones de texto no fallen.
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS agenda_solicitudes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        fecha DATE NOT NULL,
        bloque ENUM('manana','tarde','noche') NOT NULL,
        tipo VARCHAR(60) NOT NULL,
        motivo TEXT NOT NULL,
        nombre VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL,
        telefono VARCHAR(40) NOT NULL,
        estado ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
        clave_aprobada VARCHAR(20) NULL,
        token CHAR(64) NOT NULL,
        ip_hash CHAR(64) NOT NULL,
        creada DATETIME NOT NULL,
        gestionada DATETIME NULL,
        UNIQUE KEY uq_aprobada (clave_aprobada),
        KEY ix_fecha (fecha, estado),
        KEY ix_ip (ip_hash, creada)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    migrar($pdo);
    return $pdo;
}

/* Cambios de estructura versionados (se aplican una sola vez). */
const ESQUEMA_VERSION = 6;
function migrar(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS agenda_meta (k VARCHAR(40) PRIMARY KEY, v VARCHAR(100) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $v = (int)($pdo->query("SELECT v FROM agenda_meta WHERE k = 'esquema'")->fetchColumn() ?: 1);
    if ($v >= ESQUEMA_VERSION) return;

    if ($v < 2) {
        // Estados intermedios, propuesta de otra fecha y enlace de respuesta para la persona.
        $pdo->exec("ALTER TABLE agenda_solicitudes
            MODIFY estado ENUM('pendiente','info','propuesta','aprobada','rechazada','cancelada') NOT NULL DEFAULT 'pendiente',
            ADD COLUMN prop_fecha DATE NULL AFTER bloque,
            ADD COLUMN prop_bloque ENUM('manana','tarde','noche') NULL AFTER prop_fecha,
            ADD COLUMN token_persona CHAR(64) NULL AFTER token,
            ADD COLUMN actualizada DATETIME NULL AFTER gestionada");
        $pdo->exec("CREATE TABLE IF NOT EXISTS agenda_historial (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            solicitud_id INT UNSIGNED NOT NULL,
            tipo ENUM('creada','estado','nota','mensaje','respuesta','propuesta') NOT NULL,
            texto TEXT NOT NULL,
            usuario_id INT UNSIGNED NULL,
            autor VARCHAR(120) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix_sol (solicitud_id, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS socio_usuarios (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(120) NOT NULL,
            email VARCHAR(160) NOT NULL,
            pass_hash VARCHAR(255) NOT NULL,
            rol ENUM('admin','editor','socio') NOT NULL DEFAULT 'socio',
            activo TINYINT(1) NOT NULL DEFAULT 1,
            creado DATETIME NOT NULL,
            ultimo_acceso DATETIME NULL,
            UNIQUE KEY uq_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS socio_intentos (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip_hash CHAR(64) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix_ip (ip_hash, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Historial inicial para solicitudes existentes.
        $pdo->exec("INSERT INTO agenda_historial (solicitud_id, tipo, texto, autor, creada)
                    SELECT id, 'creada', 'Solicitud recibida desde la web.', nombre, creada FROM agenda_solicitudes");
    }
    if ($v < 3) {
        // Invitaciones y recuperación de contraseña por enlace (se guarda solo la huella del enlace).
        $pdo->exec("ALTER TABLE socio_usuarios
            ADD COLUMN enlace_hash CHAR(64) NULL AFTER pass_hash,
            ADD COLUMN enlace_expira DATETIME NULL AFTER enlace_hash,
            ADD COLUMN activada TINYINT(1) NOT NULL DEFAULT 1 AFTER activo");
    }
    if ($v < 4) {
        // Gestor de contenidos: exposiciones, eventos, noticias y educación + biblioteca de fotos.
        $pdo->exec("CREATE TABLE IF NOT EXISTS medios (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            archivo VARCHAR(200) NOT NULL,
            miniatura VARCHAR(200) NOT NULL,
            original VARCHAR(200) NOT NULL,
            ancho INT UNSIGNED NOT NULL, alto INT UNSIGNED NOT NULL, bytes INT UNSIGNED NOT NULL,
            alt VARCHAR(250) NOT NULL DEFAULT '',
            subido_por INT UNSIGNED NULL,
            creado DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS contenidos (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            tipo ENUM('evento','exposicion','noticia','educacion') NOT NULL,
            slug VARCHAR(120) NOT NULL,
            titulo VARCHAR(200) NOT NULL,
            estado ENUM('borrador','revision','publicado','archivado') NOT NULL DEFAULT 'borrador',
            datos MEDIUMTEXT NOT NULL,
            cuerpo MEDIUMTEXT NOT NULL,
            imagen_id INT UNSIGNED NULL,
            galeria TEXT NOT NULL,
            orden INT NOT NULL DEFAULT 0,
            creado DATETIME NOT NULL, creado_por INT UNSIGNED NULL,
            actualizado DATETIME NOT NULL, actualizado_por INT UNSIGNED NULL,
            publicado DATETIME NULL,
            UNIQUE KEY uq_slug (tipo, slug),
            KEY ix_tipo (tipo, estado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS contenido_historial (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            contenido_id INT UNSIGNED NOT NULL,
            accion VARCHAR(40) NOT NULL,
            detalle VARCHAR(500) NOT NULL DEFAULT '',
            usuario_id INT UNSIGNED NULL,
            autor VARCHAR(120) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix_c (contenido_id, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Carga inicial: el contenido que estaba escrito en app.js / datos-agenda.js, ya publicado.
        $semilla = dirname(__DIR__, 2) . '/socio/_semilla.json';
        if (is_file($semilla) && !(int)$pdo->query("SELECT COUNT(*) FROM contenidos")->fetchColumn()) {
            $ins = $pdo->prepare("INSERT INTO contenidos (tipo, slug, titulo, estado, datos, cuerpo, galeria, orden, creado, actualizado, publicado)
                                  VALUES (?, ?, ?, 'publicado', ?, ?, '[]', ?, NOW(), NOW(), NOW())");
            foreach (json_decode((string)file_get_contents($semilla), true) ?: [] as $tipo => $items) {
                foreach ($items as $i => $it) {
                    $slug = $it['id'] ?? slug_de($it['titulo']);
                    $titulo = $it['titulo'];
                    unset($it['id'], $it['titulo'], $it['futura'], $it['anterior']);
                    $ins->execute([$tipo, $slug, $titulo, json_encode($it, JSON_UNESCAPED_UNICODE), '', $i]);
                }
            }
        }
    }
    if ($v < 5) {
        // Newsletter: suscriptores, envíos y cola (para mandar por tandas).
        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(160) NOT NULL,
            nombre VARCHAR(120) NOT NULL,
            token CHAR(64) NOT NULL,
            estado ENUM('activo','baja') NOT NULL DEFAULT 'activo',
            ip_hash CHAR(64) NOT NULL DEFAULT '',
            creado DATETIME NOT NULL,
            baja DATETIME NULL,
            UNIQUE KEY uq_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_envios (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clave VARCHAR(30) NOT NULL,
            asunto VARCHAR(200) NOT NULL,
            cuerpo MEDIUMTEXT NOT NULL,
            total INT UNSIGNED NOT NULL DEFAULT 0,
            enviados INT UNSIGNED NOT NULL DEFAULT 0,
            fallidos INT UNSIGNED NOT NULL DEFAULT 0,
            estado ENUM('enviando','terminado') NOT NULL DEFAULT 'enviando',
            creado DATETIME NOT NULL,
            terminado DATETIME NULL,
            UNIQUE KEY uq_clave (clave)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_cola (
            envio_id INT UNSIGNED NOT NULL,
            suscriptor_id INT UNSIGNED NOT NULL,
            enviado DATETIME NULL,
            ok TINYINT(1) NULL,
            PRIMARY KEY (envio_id, suscriptor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS limites (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clave CHAR(64) NOT NULL,
            creada DATETIME NOT NULL,
            KEY ix (clave, creada)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($v < 6) {
        $pdo->exec("ALTER TABLE newsletter_envios ADD COLUMN html MEDIUMTEXT NULL AFTER cuerpo");
    }
    $pdo->prepare("REPLACE INTO agenda_meta (k, v) VALUES ('esquema', ?)")->execute([(string)ESQUEMA_VERSION]);
}

const ESTADOS = [
    'pendiente' => 'Pendiente',
    'info'      => 'Esperando respuesta',
    'propuesta' => 'Otra fecha propuesta',
    'aprobada'  => 'Aprobada',
    'rechazada' => 'Rechazada',
    'cancelada' => 'Cancelada',
];

function historial(int $solicitudId, string $tipo, string $texto, string $autor, ?int $usuarioId = null): void {
    db()->prepare("INSERT INTO agenda_historial (solicitud_id, tipo, texto, usuario_id, autor, creada) VALUES (?, ?, ?, ?, ?, NOW())")
        ->execute([$solicitudId, $tipo, $texto, $usuarioId, $autor]);
}

function url_base(): string {
    return rtrim(config()['url_base'] ?? 'https://culturasanbernardo.cl', '/');
}

/* Enlace para que la persona responda (propuesta o pedido de información). */
function enlace_persona(array $s): string {
    $t = $s['token_persona'];
    if (!$t) {
        $t = bin2hex(random_bytes(32));
        db()->prepare("UPDATE agenda_solicitudes SET token_persona = ? WHERE id = ?")->execute([$t, $s['id']]);
    }
    return url_base() . "/agendar/respuesta.php?id={$s['id']}&t={$t}";
}

/* ¿Hay otra solicitud aprobada en ese bloque? */
function bloque_aprobado(string $fecha, string $bloque, int $excluirId = 0): bool {
    $st = db()->prepare("SELECT COUNT(*) FROM agenda_solicitudes WHERE clave_aprobada = ? AND id <> ?");
    $st->execute([$fecha . '|' . $bloque, $excluirId]);
    return (int)$st->fetchColumn() > 0;
}

function responder(array $datos, int $codigo = 200): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function fecha_valida(string $s): ?DateTimeImmutable {
    $f = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    return ($f && $f->format('Y-m-d') === $s) ? $f : null;
}

function fecha_txt(string $iso): string {
    $dias = ['domingo','lunes','martes','miércoles','jueves','viernes','sábado'];
    $meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $f = new DateTimeImmutable($iso);
    return $dias[(int)$f->format('w')] . ' ' . (int)$f->format('j') . ' de ' . $meses[(int)$f->format('n') - 1] . ' de ' . $f->format('Y');
}

function bloque_txt(string $b): string {
    $x = BLOQUES[$b];
    return "{$x['nombre']} ({$x['desde']} a {$x['hasta']} h)";
}

/* Envía un correo. Si se entrega $html, va como multipart/alternative (HTML + texto). */
function enviar_correo(string $para, string $asunto, string $cuerpo, ?string $responderA = null, array $extra = [], ?string $html = null): bool {
    $remitente = REMITENTE;
    $cab = [
        'From: =?UTF-8?B?' . base64_encode('Centro Cultural Primero de Mayo') . "?= <{$remitente}>",
        'MIME-Version: 1.0',
    ];
    if ($html !== null) {
        $b = 'ccpm-' . bin2hex(random_bytes(12));
        $cab[] = "Content-Type: multipart/alternative; boundary=\"{$b}\"";
        $cuerpo = "--{$b}
Content-Type: text/plain; charset=UTF-8
Content-Transfer-Encoding: quoted-printable

" . quoted_printable_encode($cuerpo)
            . "
--{$b}
Content-Type: text/html; charset=UTF-8
Content-Transfer-Encoding: quoted-printable

" . quoted_printable_encode($html)
            . "
--{$b}--
";
    } else {
        $cab[] = 'Content-Type: text/plain; charset=UTF-8';
        $cab[] = 'Content-Transfer-Encoding: 8bit';
    }
    if ($responderA && filter_var($responderA, FILTER_VALIDATE_EMAIL)) $cab[] = "Reply-To: {$responderA}";
    foreach ($extra as $linea) if (!preg_match('/[
]/', $linea)) $cab[] = $linea;
    $ok = @mail($para, '=?UTF-8?B?' . base64_encode($asunto) . '?=', $cuerpo, implode("\r\n", $cab), "-f{$remitente}");
    if (!$ok) error_log("agenda: fallo enviando correo a {$para}");
    return $ok;
}

function limpiar(string $s, int $max): string {
    $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '');
    return mb_substr($s, 0, $max);
}

/* Convierte un título en identificador para la URL: «Afiches de lucha» → afiches-de-lucha */
function slug_de(string $t): string {
    $t = mb_strtolower(trim($t));
    $t = strtr($t, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','º'=>'','°'=>'']);
    $t = preg_replace('/[^a-z0-9]+/', '-', $t) ?? '';
    return trim(mb_substr($t, 0, 80), '-') ?: 'item';
}

/* Límite simple de uso por IP y acción (anti-abuso de formularios públicos). */
function limite_superado(string $accion, int $max, int $minutos): bool {
    $pdo = db();
    $clave = hash('sha256', $accion . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (random_int(1, 50) === 1) $pdo->exec("DELETE FROM limites WHERE creada < (NOW() - INTERVAL 2 DAY)");
    $st = $pdo->prepare("SELECT COUNT(*) FROM limites WHERE clave = ? AND creada > (NOW() - INTERVAL {$minutos} MINUTE)");
    $st->execute([$clave]);
    if ((int)$st->fetchColumn() >= $max) return true;
    $pdo->prepare("INSERT INTO limites (clave, creada) VALUES (?, NOW())")->execute([$clave]);
    return false;
}
