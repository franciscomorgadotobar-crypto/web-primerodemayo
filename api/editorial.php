<?php
/* API editorial (v2): crea, edita, publica y consulta contenidos de Soy socio sin sesión web.
   - Autenticación: token en «Authorization: Bearer <token>» (o «X-Editorial-Token»). Solo se compara su SHA-256
     con privado/editorial-config.php (lo genera un administrador en Soy socio → Integración editorial).
   - Alcance: SOLO contenidos (evento, exposicion, noticia, educacion) e imágenes de la biblioteca.
     No accede a solicitudes, usuarios, newsletter ni archivo de actividades: no hereda privilegios de administrador.
   - Usa el mismo motor que el panel (validar_contenido_editorial / guardar_contenido_editorial / guardar_imagen)
     y deja historial atribuido a «<usuario> (API editorial)». Cada operación queda en editorial_registro. */
declare(strict_types=1);
require dirname(__DIR__) . '/agendar/api/_editorial.php';
require dirname(__DIR__) . '/socio/_contenidos.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$REG = ['accion' => 'conexion', 'tipo' => null, 'id' => null, 'uid' => null];
function salir_editorial(array $datos, int $status): void {
    global $REG;
    $detalle = $datos['ok'] ? ($datos['estado'] ?? ($datos['slug'] ?? '')) : (string)($datos['error'] ?? implode(' ', (array)($datos['errores'] ?? [])));
    if ($REG['accion'] !== 'conexion' || !$datos['ok']) editorial_registrar($REG['accion'], (bool)$datos['ok'], $status, $detalle, $REG['tipo'], $REG['id'] ?? ($datos['id'] ?? null), $REG['uid']);
    responder($datos, $status);
}
function fallo_editorial(string $error, int $status, array $extra = []): void { salir_editorial(['ok' => false, 'error' => $error] + $extra, $status); }
function texto_editorial($v, int $max): string {
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8') || mb_strlen($v) > $max) fallo_editorial('Texto inválido o demasiado extenso.', 422);
    return limpiar($v, $max);
}
function id_editorial($v): int {
    if (!(is_int($v) || (is_string($v) && ctype_digit($v))) || (int)$v < 1 || (int)$v > 4294967295) fallo_editorial('Identificador inválido.', 422);
    return (int)$v;
}
function url_publica_editorial(string $tipo, string $slug): string {
    return url_base() . match ($tipo) { 'evento' => "/actividad/{$slug}", 'exposicion' => "/exposicion/{$slug}", 'noticia' => "/noticia/{$slug}", default => "/educacion/{$slug}" };
}
function fila_editorial(array $f, bool $completa): array {
    $d = json_decode($f['datos'], true) ?: [];
    $o = ['id' => (int)$f['id'], 'tipo' => $f['tipo'], 'slug' => $f['slug'], 'titulo' => $f['titulo'], 'estado' => $f['estado'],
          'fecha' => $d['dia'] ?? $d['desde'] ?? $d['fecha'] ?? null, 'actualizado' => $f['actualizado'],
          'url_edicion' => url_base() . '/socio/editar.php?id=' . (int)$f['id'],
          'url_publica' => $f['estado'] === 'publicado' ? url_publica_editorial($f['tipo'], $f['slug']) : null];
    if ($completa) {
        $o['datos'] = $d; $o['cuerpo'] = $f['cuerpo'];
        $o['imagen_id'] = $f['imagen_id'] ? (int)$f['imagen_id'] : null;
        $o['galeria'] = array_map('intval', json_decode($f['galeria'] ?: '[]', true) ?: []);
    }
    return $o;
}

try {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $local = getenv('EDITORIAL_HTTP_LOCAL') === '1' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true); // solo pruebas locales
    if (!$https && !$local) fallo_editorial('Se requiere HTTPS.', 403);

    $cfg = editorial_config();
    if (!editorial_activa($cfg)) fallo_editorial('Integración deshabilitada.', 503);
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $token = preg_match('/^Bearer\s+([a-f0-9]{64})$/D', $auth, $m) ? $m[1] : (string)($_SERVER['HTTP_X_EDITORIAL_TOKEN'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/D', $token) || !hash_equals($cfg['token_sha256'], hash('sha256', $token))) {
        if (limite_superado('editorial-fallos', 20, 10)) responder(['ok' => false, 'error' => 'Demasiados intentos.'], 429);
        fallo_editorial('No autorizado.', 401);
    }

    // Identidad fijada en la configuración privada (nunca por el cliente). Debe ser una cuenta activa con rol editor o administrador.
    $pdo = db();
    if (isset($cfg['usuario_id'])) { $st = $pdo->prepare("SELECT id, nombre, rol FROM socio_usuarios WHERE id = ? AND activo = 1 AND rol IN ('admin','editor')"); $st->execute([(int)$cfg['usuario_id']]); }
    else { $st = $pdo->prepare("SELECT id, nombre, rol FROM socio_usuarios WHERE email = ? AND activo = 1 AND rol IN ('admin','editor')"); $st->execute([(string)($cfg['usuario_email'] ?? '')]); }
    $actor = $st->fetch();
    if (!$actor) fallo_editorial('Cuenta editorial no habilitada.', 403);
    $REG['uid'] = (int)$actor['id'];
    $actor['nombre'] = mb_substr($actor['nombre'] . ' (API editorial)', 0, 120);
    if (limite_superado('editorial-api-' . $actor['id'], 60, 1)) fallo_editorial('Demasiadas solicitudes.', 429);
    $permitePublicar = !empty($cfg['permitir_publicar']);

    $metodo = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($metodo === 'GET') {
        // Prueba de conexión
        if (!$_GET) salir_editorial(['ok' => true, 'version' => 2, 'usuario' => $actor['nombre'], 'publicacion_habilitada' => $permitePublicar, 'tipos' => array_keys(MODULOS)], 200);
        $REG['accion'] = 'consultar';
        if (isset($_GET['id'])) {
            $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ? AND eliminado_en IS NULL"); $st->execute([id_editorial($_GET['id'])]);
        } elseif (isset($_GET['slug'])) {
            $tipo = (string)($_GET['tipo'] ?? '');
            if (!isset(MODULOS[$tipo]) || !preg_match('/^[a-z0-9-]{1,80}$/D', (string)$_GET['slug'])) fallo_editorial('Indica tipo y slug válidos.', 422);
            $REG['tipo'] = $tipo;
            $st = $pdo->prepare("SELECT * FROM contenidos WHERE tipo = ? AND slug = ? AND eliminado_en IS NULL"); $st->execute([$tipo, $_GET['slug']]);
        } else {
            // Listado: ?tipo=evento&estado=publicado&q=texto&limite=20
            $w = ['eliminado_en IS NULL']; $v = [];
            if (isset($_GET['tipo'])) { if (!isset(MODULOS[$_GET['tipo']])) fallo_editorial('Tipo inválido.', 422); $w[] = 'tipo = ?'; $v[] = $_GET['tipo']; $REG['tipo'] = $_GET['tipo']; }
            if (isset($_GET['estado'])) { if (!isset(ESTADOS_CONTENIDO[$_GET['estado']])) fallo_editorial('Estado inválido.', 422); $w[] = 'estado = ?'; $v[] = $_GET['estado']; }
            if (isset($_GET['q']) && trim((string)$_GET['q']) !== '') { $w[] = '(titulo LIKE ? OR datos LIKE ? OR cuerpo LIKE ?)'; $q = '%' . mb_substr(trim((string)$_GET['q']), 0, 80) . '%'; array_push($v, $q, $q, $q); }
            $lim = max(1, min(100, (int)($_GET['limite'] ?? 30)));
            $st = $pdo->prepare("SELECT * FROM contenidos" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY actualizado DESC, id DESC LIMIT {$lim}");
            $st->execute($v);
            $lista = array_map(fn($f) => fila_editorial($f, false), $st->fetchAll());
            salir_editorial(['ok' => true, 'total' => count($lista), 'contenidos' => $lista], 200);
        }
        $fila = $st->fetch();
        if (!$fila) fallo_editorial('Contenido no encontrado.', 404);
        $REG['tipo'] = $fila['tipo']; $REG['id'] = (int)$fila['id'];
        salir_editorial(['ok' => true, 'contenido' => fila_editorial($fila, true)], 200);
    }
    if ($metodo !== 'POST') fallo_editorial('Método no permitido.', 405);

    $multipart = str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
    $raw = $multipart ? ($_POST['contenido'] ?? '') : file_get_contents('php://input', false, null, 0, 262145);
    if (!is_string($raw) || strlen($raw) > 262144) fallo_editorial('Solicitud demasiado grande.', 413);
    $in = json_decode($raw, true);
    if (!is_array($in) || array_is_list($in)) fallo_editorial('JSON inválido.', 400);
    $accion = $in['accion'] ?? 'guardar';
    $REG['accion'] = is_string($accion) ? $accion : 'invalida';

    // Imagen a la biblioteca (mismo procesamiento que el panel: valida, reduce a 1600 px, miniatura 480 px, WEBP)
    if ($accion === 'medio') {
        if (!$multipart || !isset($_FILES['imagen'])) fallo_editorial('Adjunta una imagen en el campo «imagen».', 422);
        $r = guardar_imagen($_FILES['imagen'], texto_editorial($in['alt'] ?? '', 250), $actor);
        if (!is_int($r)) fallo_editorial($r, 422);
        $m = medio($r);
        salir_editorial(['ok' => true, 'imagen_id' => $r, 'url' => url_base() . media_url($m['archivo']), 'miniatura' => url_base() . media_url($m['miniatura'])], 201);
    }
    if ($accion === 'mover') {
        $id = id_editorial($in['id'] ?? null);
        $REG['id'] = $id;
        $tipo = $in['nuevo_tipo'] ?? '';
        if (!is_string($tipo) || !isset(MODULOS[$tipo])) fallo_editorial('Sección de destino inválida.', 422);
        $REG['tipo'] = $tipo;
        $campos = $in['datos'] ?? [];
        if (!is_array($campos)) fallo_editorial('Datos inválidos.', 422);
        foreach ($campos as $k => $v) {
            if (!isset(MODULOS[$tipo]['campos'][$k])) fallo_editorial("Campo no reconocido: {$k}.", 422);
            $def = MODULOS[$tipo]['campos'][$k];
            if ($def[1] === 'check') { if (!is_bool($v)) fallo_editorial("«{$k}» debe ser true o false.", 422); }
            else {
                texto_editorial($v, $def[1] === 'textarea' ? 3000 : 300);
                if ($def[1] === 'select' && $v !== '' && !isset($def[3][$v])) fallo_editorial("Valor inválido para «{$k}».", 422);
            }
        }
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ? FOR UPDATE");
        $st->execute([$id]); $actual = $st->fetch();
        if (!$actual) { $pdo->rollBack(); fallo_editorial('Contenido no encontrado.', 404); }
        if (($in['actualizado'] ?? null) !== $actual['actualizado']) { $pdo->rollBack(); fallo_editorial('El contenido cambió: vuelve a leerlo.', 409); }
        if ($actual['estado'] === 'archivado' || ($actual['estado'] === 'publicado' && !$permitePublicar)) { $pdo->rollBack(); fallo_editorial('Estado protegido.', 403); }
        try { mover_contenido_editorial($pdo, $actual, $tipo, $campos, $actor); }
        catch (DomainException $e) { $pdo->rollBack(); fallo_editorial($e->getMessage(), 422); }
        $st->execute([$id]); $fila = $st->fetch();
        $pdo->commit();
        salir_editorial(['ok' => true, 'operacion' => 'movido'] + fila_editorial($fila, true), 200);
    }
    if ($accion !== 'guardar') fallo_editorial('Acción inválida. Usa «guardar», «mover» o «medio».', 422);

    $tipo = $in['tipo'] ?? '';
    if (!is_string($tipo) || !isset(MODULOS[$tipo])) fallo_editorial('Tipo de contenido inválido (evento, exposicion, noticia o educacion).', 422);
    $REG['tipo'] = $tipo;
    if (isset($in['id']) && !isset($in['estado'])) fallo_editorial('Indica explícitamente el estado al editar.', 422);
    $destino = $in['estado'] ?? 'borrador';
    if (!in_array($destino, ['borrador', 'publicado'], true)) fallo_editorial('Estado inválido. Usa borrador o publicado.', 422);
    if ($destino === 'publicado' && !$permitePublicar) fallo_editorial('Publicación directa deshabilitada: se guarda solo como borrador.', 403);
    $id = isset($in['id']) ? id_editorial($in['id']) : 0;
    $REG['id'] = $id ?: null;
    $slug = $in['slug'] ?? null;
    if (!$id && (!is_string($slug) || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || strlen($slug) > 80)) fallo_editorial('Se requiere un slug estable (minúsculas, números y guiones) para crear.', 422);
    if ($id && $slug !== null) fallo_editorial('No se permite cambiar el slug de un contenido.', 422);
    $titulo = texto_editorial($in['titulo'] ?? '', 200);
    $cuerpo = texto_editorial($in['cuerpo'] ?? '', 60000);
    $campos = $in['datos'] ?? null;
    if (!is_array($campos)) fallo_editorial('Datos inválidos.', 422);
    foreach ($campos as $k => $v) {
        if (in_array($k, ['franja_x', 'franja_y'], true)) {
            if (!is_int($v) || $v < 0 || $v > 100) fallo_editorial('Posición de franja inválida.', 422);
            continue;
        }
        if (in_array($k, ['miniatura_id', 'portada_id', 'franja_id'], true)) {
            if ($v !== null && (!is_int($v) || $v <= 0)) fallo_editorial("Imagen inválida para {$k}.", 422);
            continue;
        }
        if ($tipo === 'evento' && $k === 'portada_fotos') {
            if (!is_array($v) || !array_is_list($v) || count($v) > 3 || array_filter($v, fn($id) => !is_int($id) || $id <= 0)) fallo_editorial('Fotos de portada inválidas.', 422);
            continue;
        }
        if (!isset(MODULOS[$tipo]['campos'][$k])) fallo_editorial("Campo no reconocido: {$k}.", 422);
        $def = MODULOS[$tipo]['campos'][$k];
        if ($def[1] === 'check') { if (!is_bool($v)) fallo_editorial("«{$k}» debe ser true o false.", 422); }
        else {
            texto_editorial($v, $def[1] === 'textarea' ? 3000 : 300);
            if ($def[1] === 'select' && $v !== '' && !isset($def[3][$v])) fallo_editorial("Valor inválido para «{$k}».", 422);
        }
    }
    [$datos, $errores] = validar_contenido_editorial($tipo, $titulo, $campos, $destino);
    if ($errores) salir_editorial(['ok' => false, 'errores' => $errores], 422);

    $pdo->beginTransaction();
    if ($id) {
        $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ? FOR UPDATE");
        $st->execute([$id]);
        $anterior = $st->fetch();
        if (!$anterior || $anterior['tipo'] !== $tipo) { $pdo->rollBack(); fallo_editorial('Contenido no encontrado.', 404); }
        if (!isset($in['actualizado']) || $in['actualizado'] !== $anterior['actualizado']) { $pdo->rollBack(); fallo_editorial('El contenido cambió: vuelve a leerlo antes de editar.', 409, ['actualizado' => $anterior['actualizado']]); }
        if ($anterior['estado'] === 'archivado' || ($anterior['estado'] === 'publicado' && !$permitePublicar)) { $pdo->rollBack(); fallo_editorial('Estado protegido.', 403); }
    } else {
        // Duplicados: mismo slug, o mismo título (normalizado) del mismo tipo (y misma fecha si es actividad).
        $st = $pdo->prepare("SELECT id, slug, titulo, estado, datos, eliminado_en FROM contenidos WHERE tipo = ?");
        $st->execute([$tipo]);
        foreach ($st->fetchAll() as $ex) {
            $mismoTitulo = slug_de($ex['titulo']) === slug_de($titulo);
            $exDia = (json_decode($ex['datos'], true) ?: [])['dia'] ?? null;
            if ($ex['slug'] === $slug || ($mismoTitulo && ($tipo !== 'evento' || $exDia === ($datos['dia'] ?? null)))) {
                $pdo->rollBack();
                fallo_editorial(!empty($ex['eliminado_en']) ? 'El contenido está en papelera. Recupéralo desde Trasbambalinas.' : 'Ya existe un contenido igual. No se duplicó: edítalo con su id.', 409, ['id' => (int)$ex['id'], 'slug' => $ex['slug'], 'estado' => $ex['estado']]);
            }
        }
        $anterior = null;
    }
    $imagenId = array_key_exists('imagen_id', $in) ? ($in['imagen_id'] === null ? null : id_editorial($in['imagen_id'])) : ((int)($anterior['imagen_id'] ?? 0) ?: null);
    $gal = $in['galeria'] ?? (json_decode($anterior['galeria'] ?? '[]', true) ?: []);
    if (!is_array($gal) || !array_is_list($gal) || count($gal) > 40) { $pdo->rollBack(); fallo_editorial('Galería inválida.', 422); }
    $gal = array_values(array_unique(array_map('id_editorial', $gal)));
    foreach (array_merge($gal, $imagenId ? [$imagenId] : []) as $mid) {
        if (!medio($mid)) { $pdo->rollBack(); fallo_editorial("Imagen no encontrada: {$mid}.", 422); }
    }
    if (isset($datos['portada_fotos']) && array_diff($datos['portada_fotos'], array_merge($imagenId ? [$imagenId] : [], $gal))) {
        $pdo->rollBack(); fallo_editorial('Las fotos de portada deben pertenecer a la foto principal o galería.', 422);
    }
    $id = guardar_contenido_editorial($pdo, $tipo, $titulo, $cuerpo, $datos, $imagenId, $gal, $destino, $actor, $id, $slug);
    $st = $pdo->prepare("SELECT * FROM contenidos WHERE id = ?");
    $st->execute([$id]);
    $fila = $st->fetch();
    $pdo->commit();
    $REG['id'] = $id;
    $o = fila_editorial($fila, false);
    salir_editorial(['ok' => true, 'operacion' => $anterior ? 'editado' : 'creado'] + $o, $anterior ? 200 : 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof DomainException || ($e instanceof PDOException && $e->getCode() === '23000')) fallo_editorial('Conflicto de identificador.', 409);
    error_log('editorial-api: ' . get_class($e) . ' ' . $e->getMessage());
    fallo_editorial('No se pudo completar la operación.', 500);
}
