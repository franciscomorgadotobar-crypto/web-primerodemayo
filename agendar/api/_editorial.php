<?php
/* Integración editorial (API para ChatGPT / GitHub Actions): credencial y registro de operaciones.
   La credencial vive FUERA de la web en /domains/culturasanbernardo.cl/privado/editorial-config.php
   y guarda SOLO la huella SHA-256 del token; el token original se muestra una sola vez al generarlo
   (Soy socio → Integración editorial) y se guarda como secreto EDITORIAL_TOKEN en GitHub. */
require_once __DIR__ . '/_comun.php';

function editorial_config_ruta(): string { return dirname(__DIR__, 3) . '/privado/editorial-config.php'; }

/* Configuración vigente. Compatibilidad: si no existe el archivo propio, se acepta 'editorial_api' en agenda-config.php. */
function editorial_config(): array {
    $ruta = editorial_config_ruta();
    if (is_file($ruta)) { $c = require $ruta; if (is_array($c)) return $c; }
    $c = config()['editorial_api'] ?? [];
    return is_array($c) ? $c : [];
}

/* Escribe la configuración de forma atómica, con permisos restringidos. */
function editorial_guardar_config(array $c): bool {
    $ruta = editorial_config_ruta();
    $tmp = $ruta . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $php = "<?php\n/* Integración editorial. Generado desde Soy socio. Solo contiene la huella SHA-256 del token. */\nreturn " . var_export($c, true) . ";\n";
    if (@file_put_contents($tmp, $php, LOCK_EX) === false) return false;
    @chmod($tmp, 0600);
    if (!@rename($tmp, $ruta)) { @unlink($tmp); return false; }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($ruta, true);
    return true;
}

/* Registro de cada operación (también las rechazadas). Nunca guarda el token. */
function editorial_registrar(string $accion, bool $ok, int $status, string $detalle = '', ?string $tipo = null, ?int $contenidoId = null, ?int $usuarioId = null): void {
    try {
        $origen = preg_replace('/[^a-z0-9._-]/i', '', (string)($_SERVER['HTTP_X_EDITORIAL_ORIGEN'] ?? 'api')) ?: 'api';
        db()->prepare("INSERT INTO editorial_registro (creada, accion, tipo, contenido_id, ok, status, detalle, origen, usuario_id, ip_hash) VALUES (NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([mb_substr($accion, 0, 30), $tipo ? mb_substr($tipo, 0, 20) : null, $contenidoId, $ok ? 1 : 0, $status, mb_substr($detalle, 0, 300),
                mb_substr($origen, 0, 40), $usuarioId, hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|editorial')]);
    } catch (Throwable $e) { error_log('editorial-registro: ' . get_class($e)); }
}

/* Solo la persona dueña de la integración (quien generó la primera credencial) ve y administra la página.
   Antes de la primera credencial, cualquier administrador puede activarla. */
function editorial_puede_administrar(array $u, ?array $c = null): bool {
    if (($u['rol'] ?? '') !== 'admin') return false;
    $c ??= editorial_config();
    $duenio = (int)($c['propietario_id'] ?? $c['usuario_id'] ?? 0);
    return $duenio === 0 || $duenio === (int)$u['id'];
}

/* ¿Hay una credencial activa? */
function editorial_activa(?array $c = null): bool {
    $c ??= editorial_config();
    return is_string($c['token_sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $c['token_sha256']) && empty($c['revocado']);
}
