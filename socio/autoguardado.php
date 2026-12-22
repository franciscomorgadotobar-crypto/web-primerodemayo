<?php
require __DIR__ . '/_base.php';
require __DIR__ . '/_contenidos.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
function respuesta_copia(int $status, array $mensaje): never {
    http_response_code($status); echo json_encode($mensaje,JSON_UNESCAPED_UNICODE); exit;
}
$u = usuario();
if (!$u) respuesta_copia(401,['ok'=>false]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respuesta_copia(405,['ok'=>false]);
verificar_csrf();
$token = (string)($_POST['token'] ?? '');
$tipo = (string)($_POST['tipo'] ?? '');
$id = max(0,(int)($_POST['id'] ?? 0));
$vista = ($_POST['vista'] ?? '') === 'asi-fue' ? 'asi-fue' : '';
$raw = (string)($_POST['campos'] ?? '');
if (!contenido_token_copia($token) || !isset(MODULOS[$tipo]) || strlen($raw)>400000) respuesta_copia(422,['ok'=>false]);
$pdo = db();
try {
    $pdo->beginTransaction();
    $c = null;
    if ($id) {
        $q=$pdo->prepare("SELECT * FROM contenidos WHERE id=? FOR UPDATE");
        $q->execute([$id]); $c=$q->fetch() ?: null;
    }
    if (!contenido_copia_permitida($c,$id,$tipo,puede_publicar())) { $pdo->rollBack(); respuesta_copia(403,['ok'=>false]); }
    $p = contenido_copia_campos($tipo,json_decode($raw,true,512,JSON_THROW_ON_ERROR));
    $q=$pdo->prepare("INSERT INTO contenido_autoguardados (usuario_id,token,tipo,contenido_id,vista,campos,medios,actualizado) VALUES (?,?,?,?,?,?,?,NOW())
        ON DUPLICATE KEY UPDATE campos=IF(consumido=0 AND tipo=VALUES(tipo) AND contenido_id=VALUES(contenido_id),VALUES(campos),campos),
        medios=IF(consumido=0 AND tipo=VALUES(tipo) AND contenido_id=VALUES(contenido_id),VALUES(medios),medios),
        actualizado=IF(consumido=0 AND tipo=VALUES(tipo) AND contenido_id=VALUES(contenido_id),NOW(),actualizado)");
    $q->execute([$u['id'],$token,$tipo,$id,$vista,json_encode($p,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode(contenido_copia_medios($p))]);
    $q=$pdo->prepare("SELECT consumido,tipo,contenido_id FROM contenido_autoguardados WHERE usuario_id=? AND token=?");
    $q->execute([$u['id'],$token]); $r=$q->fetch();
    $pdo->commit();
    if (!$r || $r['consumido'] || $r['tipo']!==$tipo || (int)$r['contenido_id']!==$id) respuesta_copia(409,['ok'=>false]);
    respuesta_copia(200,['ok'=>true]);
} catch (DomainException|JsonException|TypeError $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    respuesta_copia(422,['ok'=>false]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('autoguardado: '.get_class($e));
    respuesta_copia(500,['ok'=>false]);
}
