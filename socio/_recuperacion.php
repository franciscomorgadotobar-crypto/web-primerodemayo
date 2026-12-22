<?php
/* Copias privadas de edición y versiones de publicaciones. No modifican contenido público. */
function contenido_snapshot(array $c): array {
    return array_intersect_key($c, array_flip(['tipo','slug','titulo','estado','datos','cuerpo','imagen_id','galeria','eliminado_en']));
}
function contenido_version_token(array $c): string {
    return hash('sha256', json_encode(contenido_snapshot($c), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}
function contenido_snapshot_medios(array $s): array {
    $d = json_decode($s['datos'] ?? '{}', true) ?: [];
    return array_values(array_unique(array_filter(array_map('intval', array_merge(
        [$s['imagen_id'] ?? 0, $d['miniatura_id'] ?? 0, $d['portada_id'] ?? 0, $d['franja_id'] ?? 0],
        (array)json_decode($s['galeria'] ?? '[]', true), (array)($d['portada_fotos'] ?? [])
    )), fn($n) => $n > 0)));
}
function contenido_versionar(PDO $pdo, int $id, string $accion, array $actor): void {
    $q = $pdo->prepare("SELECT * FROM contenidos WHERE id=?");
    $q->execute([$id]); $c = $q->fetch();
    if (!$c) return;
    $hash = contenido_version_token($c);
    $q = $pdo->prepare("SELECT huella FROM contenido_versiones WHERE contenido_id=? ORDER BY id DESC LIMIT 1");
    $q->execute([$id]);
    if ($q->fetchColumn() === $hash) return;
    $s = contenido_snapshot($c);
    $pdo->prepare("INSERT INTO contenido_versiones (contenido_id,huella,instantanea,medios,accion,autor,creada) VALUES (?,?,?,?,?,?,NOW())")
        ->execute([$id,$hash,json_encode($s, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),json_encode(contenido_snapshot_medios($s)), $accion, $actor['nombre'] ?? 'Sistema']);
}
function contenido_restaurar_version(PDO $pdo, array $actual, int $version, array $actor): void {
    $q = $pdo->prepare("SELECT instantanea FROM contenido_versiones WHERE id=? AND contenido_id=?");
    $q->execute([$version,$actual['id']]); $s = json_decode((string)$q->fetchColumn(),true);
    if (!$s || $s['tipo'] !== $actual['tipo'] || !empty($s['eliminado_en'])) throw new DomainException('Esta versión no se puede restaurar en la sección actual.');
    contenido_versionar($pdo,(int)$actual['id'],'Antes de restaurar',$actor);
    $pdo->prepare("UPDATE contenidos SET titulo=?,datos=?,cuerpo=?,imagen_id=?,galeria=?,estado='borrador',actualizado=NOW(),actualizado_por=?,publicado=NULL WHERE id=?")
        ->execute([$s['titulo'],$s['datos'],$s['cuerpo'],$s['imagen_id'],$s['galeria'],$actor['id'],$actual['id']]);
    contenido_versionar($pdo,(int)$actual['id'],'Versión restaurada',$actor);
    hist_contenido((int)$actual['id'],'versión restaurada','Versión #'.$version,$actor);
}
function contenido_token_copia(string $token): bool { return (bool)preg_match('/^[a-f0-9]{32}$/D',$token); }
function contenido_copia_campos(string $tipo, array $in): array {
    if (!isset(MODULOS[$tipo])) throw new DomainException('Sección inválida.');
    $limites = ['titulo'=>200,'cuerpo'=>60000,'imagen_id'=>12,'miniatura_id'=>12,'portada_id'=>12,'franja_id'=>12,
        'franja_x'=>3,'franja_y'=>3,'galeria'=>800,'portada_fotos'=>80];
    foreach (MODULOS[$tipo]['campos'] as $k => $def) $limites["d[$k]"] = $def[1] === 'textarea' ? 3000 : 300;
    $out = [];
    foreach ($limites as $k => $max) {
        if (!array_key_exists($k,$in)) continue;
        if (!is_string($in[$k]) || mb_strlen($in[$k]) > $max) throw new DomainException('Un campo supera su límite.');
        $out[$k] = $in[$k];
    }
    return $out;
}
function contenido_copia_medios(array $p): array {
    return array_values(array_unique(array_filter(array_map('intval',array_merge(
        [$p['imagen_id'] ?? '',$p['miniatura_id'] ?? '',$p['portada_id'] ?? '',$p['franja_id'] ?? ''],
        explode(',',$p['galeria'] ?? ''),explode(',',$p['portada_fotos'] ?? '')
    )),fn($i)=>$i>0)));
}
function contenido_copia_permitida(?array $c, int $id, string $tipo, bool $editor): bool {
    return !$id || ($c && $c['tipo']===$tipo && empty($c['eliminado_en']) && ($c['estado']!=='publicado' || $editor));
}
function contenido_copia_consumir(PDO $pdo, int $uid, string $token, string $tipo): void {
    if (!contenido_token_copia($token)) return;
    // Mantiene una marca sin contenido: una petición atrasada no revive una copia ya guardada.
    $pdo->prepare("INSERT INTO contenido_autoguardados (usuario_id,token,tipo,contenido_id,vista,campos,medios,consumido,actualizado) VALUES (?,?,?,0,'','{}','[]',1,NOW())
        ON DUPLICATE KEY UPDATE consumido=1,campos='{}',medios='[]',actualizado=NOW()")->execute([$uid,$token,$tipo]);
}
