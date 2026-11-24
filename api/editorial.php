<?php
/* API de edición: sin sesión web, sin CORS y sin acceso a solicitudes o usuarios. */
declare(strict_types=1);
require dirname(__DIR__) . '/agendar/api/_comun.php';
require dirname(__DIR__) . '/socio/_contenidos.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
function fallo_editorial(string $error, int $status): void {
    responder(['ok' => false, 'error' => $error], $status);
}
function texto_editorial($v, int $max): string {
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8') || mb_strlen($v) > $max) fallo_editorial('Texto inválido o demasiado extenso.', 422);
    return limpiar($v, $max);
}
function id_editorial($v): int {
    if (!(is_int($v) || (is_string($v) && ctype_digit($v))) || (int)$v < 1 || (int)$v > 4294967295) fallo_editorial('Identificador inválido.', 422);
    return (int)$v;
}
try {
    if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') fallo_editorial('Se requiere HTTPS.', 403);
    $cfg = config()['editorial_api'] ?? [];
    $hash = $cfg['token_sha256'] ?? '';
    $email = $cfg['usuario_email'] ?? null;
    $uid = $cfg['usuario_id'] ?? null;
    // Identidad fijada en la configuración privada, nunca por el cliente.
    $porEmail = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL);
    $porId = is_int($uid) && $uid > 0;
    if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash) || ($porEmail === $porId) || ($email !== null && !$porEmail) || ($uid !== null && !$porId)) fallo_editorial('Integración deshabilitada.', 503);
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer ([a-f0-9]{64})$/D', $auth, $m) || !hash_equals($hash, hash('sha256', $m[1]))) fallo_editorial('No autorizado.', 401);
    $pdo = db();
    // Un administrador puede ser autor; el token no hereda privilegios administrativos.
    $campo = $porEmail ? 'email' : 'id';
    $st = $pdo->prepare("SELECT id, nombre, rol FROM socio_usuarios WHERE {$campo} = ? AND activo = 1 AND rol IN ('admin','editor')");
    $st->execute([$porEmail ? $email : $uid]);
    $actor = $st->fetch();
    if (!$actor) fallo_editorial('Cuenta editorial no habilitada.', 403);
    $actor['nombre'] = mb_substr($actor['nombre'] . ' (API editorial)', 0, 120);
    if (limite_superado('editorial-api-' . $actor['id'], 60, 1)) fallo_editorial('Demasiadas solicitudes.', 429);
    $metodo = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($metodo === 'GET') {
        if (!isset($_GET['id'])) responder(['ok' => true, 'version' => 1, 'publicacion_habilitada' => !empty($cfg['permitir_publicar'])]);
        $st = $pdo->prepare("SELECT id, tipo, slug, titulo, estado, datos, cuerpo, imagen_id, galeria, actualizado FROM contenidos WHERE id = ?");
        $st->execute([id_editorial($_GET['id'])]);
        $fila = $st->fetch();
        if (!$fila) fallo_editorial('Contenido no encontrado.', 404);
        $fila['datos'] = json_decode($fila['datos'], true);
        $fila['galeria'] = json_decode($fila['galeria'], true);
        responder(['ok' => true, 'contenido' => $fila]);
    }
    if ($metodo !== 'POST') fallo_editorial('Método no permitido.', 405);
    $multipart = str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
    $raw = $multipart ? ($_POST['contenido'] ?? '') : file_get_contents('php://input', false, null, 0, 262145);
    if (!is_string($raw) || strlen($raw) > 262144) fallo_editorial('Solicitud demasiado grande.', 413);
    $in = json_decode($raw, true);
    if (!is_array($in) || array_is_list($in)) fallo_editorial('JSON inválido.', 400);
    $accion = $in['accion'] ?? 'guardar';
    if ($accion === 'medio') {
        if (!$multipart || !isset($_FILES['imagen'])) fallo_editorial('Adjunta una imagen.', 422);
        $r = guardar_imagen($_FILES['imagen'], texto_editorial($in['alt'] ?? '', 250), $actor);
        if (!is_int($r)) fallo_editorial($r, 422);
        responder(['ok' => true, 'imagen_id' => $r], 201);
    }
    if ($accion !== 'guardar') fallo_editorial('Acción inválida.', 422);
    $tipo = $in['tipo'] ?? '';
    if (!is_string($tipo) || !isset(MODULOS[$tipo])) fallo_editorial('Tipo de contenido inválido.', 422);
    if (isset($in['id']) && !isset($in['estado'])) fallo_editorial('Indica explícitamente el estado al editar.', 422);
    $destino = $in['estado'] ?? 'borrador';
    if (!in_array($destino, ['borrador', 'publicado'], true)) fallo_editorial('Estado inválido. Usa borrador o publicado.', 422);
    if ($destino === 'publicado' && empty($cfg['permitir_publicar'])) fallo_editorial('Publicación directa deshabilitada.', 403);
    $id = isset($in['id']) ? id_editorial($in['id']) : 0;
    $slug = $in['slug'] ?? null;
    if (!$id && (!is_string($slug) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || strlen($slug) > 80)) fallo_editorial('Se requiere slug estable para crear.', 422);
    if ($id && $slug !== null) fallo_editorial('No se permite cambiar el slug de un contenido.', 422);
    $titulo = texto_editorial($in['titulo'] ?? '', 200);
    $cuerpo = texto_editorial($in['cuerpo'] ?? '', 60000);
    $campos = $in['datos'] ?? null;
    if (!is_array($campos)) fallo_editorial('Datos inválidos.', 422);
    foreach ($campos as $k => $v) {
        if (!isset(MODULOS[$tipo]['campos'][$k])) fallo_editorial('Campo no reconocido.', 422);
        $def = MODULOS[$tipo]['campos'][$k];
        if ($def[1] === 'check') {
            if (!is_bool($v)) fallo_editorial('La casilla debe ser booleana.', 422);
        } else {
            texto_editorial($v, $def[1] === 'textarea' ? 3000 : 300);
            if ($def[1] === 'select' && $v !== '' && !isset($def[3][$v])) fallo_editorial('Selección inválida.', 422);
        }
    }
    [$datos, $errores] = validar_contenido_editorial($tipo, $titulo, $campos, $destino);
    if ($errores) responder(['ok' => false, 'errores' => $errores], 422);
    $pdo->beginTransaction();
    if ($id) {
        $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ? FOR UPDATE");
        $st->execute([$id]);
        $anterior = $st->fetch();
        if (!$anterior || $anterior['tipo'] !== $tipo) { $pdo->rollBack(); fallo_editorial('Contenido no encontrado.', 404); }
        if (!isset($in['actualizado']) || $in['actualizado'] !== $anterior['actualizado']) { $pdo->rollBack(); fallo_editorial('El contenido cambió: vuelve a leerlo antes de editar.', 409); }
        if ($anterior['estado'] === 'archivado' || ($anterior['estado'] === 'publicado' && empty($cfg['permitir_publicar']))) { $pdo->rollBack(); fallo_editorial('Estado protegido.', 403); }
    } else {
        $st = $pdo->prepare("SELECT id, estado FROM contenidos WHERE tipo = ? AND slug = ?");
        $st->execute([$tipo, $slug]);
        if ($ex = $st->fetch()) { $pdo->rollBack(); responder(['ok' => false, 'error' => 'El identificador ya existe. No se duplicó.', 'id' => (int)$ex['id']], 409); }
        $anterior = null;
    }
    $imagenId = array_key_exists('imagen_id', $in) ? ($in['imagen_id'] === null ? null : id_editorial($in['imagen_id'])) : ((int)($anterior['imagen_id'] ?? 0) ?: null);
    $gal = $in['galeria'] ?? (json_decode($anterior['galeria'] ?? '[]', true) ?: []);
    if (!is_array($gal) || !array_is_list($gal) || count($gal) > 40) { $pdo->rollBack(); fallo_editorial('Galería inválida.', 422); }
    $gal = array_values(array_unique(array_map('id_editorial', $gal)));
    foreach (array_merge($gal, $imagenId ? [$imagenId] : []) as $mid) {
        if (!medio($mid)) { $pdo->rollBack(); fallo_editorial('Imagen no encontrada.', 422); }
    }
    $id = guardar_contenido_editorial($pdo, $tipo, $titulo, $cuerpo, $datos, $imagenId, $gal, $destino, $actor, $id, $slug);
    $st = $pdo->prepare("SELECT slug, actualizado FROM contenidos WHERE id = ?");
    $st->execute([$id]);
    $fila = $st->fetch();
    $pdo->commit();
    $ruta = match($tipo) { 'evento' => 'actividad/', 'exposicion' => 'exposicion/', 'noticia' => 'noticia/', default => 'educacion' };
    responder(['ok' => true, 'id' => $id, 'slug' => $fila['slug'], 'estado' => $destino, 'actualizado' => $fila['actualizado'],
        'url_edicion' => '/socio/editar.php?id=' . $id,
        'url_publica' => $destino === 'publicado' ? ($tipo === 'educacion' ? '/#/educacion' : '/' . $ruta . $fila['slug']) : null], $anterior ? 200 : 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof DomainException || ($e instanceof PDOException && $e->getCode() === '23000')) fallo_editorial('Conflicto de identificador.', 409);
    error_log('editorial-api: ' . get_class($e));
    fallo_editorial('No se pudo completar la operación.', 500);
}
