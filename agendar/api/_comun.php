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
        $cod = ($e instanceof PDOException && isset($e->errorInfo[1])) ? (int)$e->errorInfo[1] : (int)$e->getCode();
        responder(['ok' => false, 'error' => 'No pudimos conectar con la base de datos.', 'diag' => $cod], 503);
    }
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
    return $pdo;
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

function enviar_correo(string $para, string $asunto, string $cuerpo, ?string $responderA = null): bool {
    $c = config();
    $remitente = $c['remitente'] ?? 'no-reply@culturasanbernardo.cl';
    $cab = [
        'From: =?UTF-8?B?' . base64_encode('Centro Cultural Primero de Mayo') . "?= <{$remitente}>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    if ($responderA && filter_var($responderA, FILTER_VALIDATE_EMAIL)) $cab[] = "Reply-To: {$responderA}";
    $ok = @mail($para, '=?UTF-8?B?' . base64_encode($asunto) . '?=', $cuerpo, implode("\r\n", $cab), "-f{$remitente}");
    if (!$ok) error_log("agenda: fallo enviando correo a {$para}");
    return $ok;
}

function limpiar(string $s, int $max): string {
    $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '');
    return mb_substr($s, 0, $max);
}
