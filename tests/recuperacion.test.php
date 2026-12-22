<?php
// Prueba con base desechable de CI, nunca producción.
require dirname(__DIR__).'/agendar/api/_comun.php';
require dirname(__DIR__).'/socio/_contenidos.php';
function ok_rec(bool $ok,string $m): void { if (!$ok) throw new RuntimeException($m); }
$u=['id'=>999,'nombre'=>'Prueba recuperación'];
$pdo=db();
ok_rec((int)$pdo->query("SELECT v FROM agenda_meta WHERE k='esquema'")->fetchColumn()>=19,'Migración');
$p=contenido_copia_campos('evento',['titulo'=>'Borrador','cuerpo'=>'Texto','d[tipo]'=>'Taller','d[externa]'=>'1','responsable_email'=>'NO','csrf'=>'NO','imagen_id'=>'4','galeria'=>'8,9']);
ok_rec(!isset($p['responsable_email']) && !isset($p['csrf']) && $p['d[tipo]']==='Taller','Lista blanca de campos');
ok_rec(contenido_copia_medios($p)===[4,8,9],'IDs de imágenes');
ok_rec(contenido_token_copia(str_repeat('a',32))&&!contenido_token_copia('otro'),'Token');
$pdo->beginTransaction();
try {
    $id=guardar_contenido_editorial($pdo,'evento','Taller temporal','Primera versión',['tipo'=>'Taller','cat'=>'actividades'],null,[],'borrador',$u);
    $q=$pdo->prepare("SELECT * FROM contenidos WHERE id=?");
    $q->execute([$id]); $original=$q->fetch();
    ok_rec(contenido_copia_permitida($original,$id,'evento',false),'Colaborador puede editar borrador');
    guardar_contenido_editorial($pdo,'evento','Título editado','Segunda versión',['tipo'=>'Taller','cat'=>'actividades'],null,[],'borrador',$u,$id);
    $q->execute([$id]); $editado=$q->fetch();
    ok_rec(contenido_version_token($original)!==contenido_version_token($editado),'Huella detecta cambios incluso en el mismo segundo');
    $v=$pdo->prepare("SELECT id FROM contenido_versiones WHERE contenido_id=? ORDER BY id");
    $v->execute([$id]); $versiones=$v->fetchAll(PDO::FETCH_COLUMN);
    ok_rec(count($versiones)===2,'Se conservan las dos versiones, sin duplicar el estado anterior');
    contenido_restaurar_version($pdo,$editado,(int)$versiones[0],$u);
    $q->execute([$id]); $restaurado=$q->fetch();
    ok_rec($restaurado['cuerpo']==='Primera versión' && $restaurado['estado']==='borrador','Restauración sin publicar');
    eliminar_contenido_editorial($pdo,$restaurado,$u);
    $q->execute([$id]); $papelera=$q->fetch();
    ok_rec($papelera && $papelera['eliminado_en'] && $papelera['estado']==='archivado','Papelera conserva el registro');
    ok_rec(!contenido_copia_permitida($papelera,$id,'evento',true),'Papelera no editable');
    ok_rec(!contenido_copia_permitida(array_replace($original,['estado'=>'publicado']),$id,'evento',false),'Colaborador no modifica publicación');
    $token=str_repeat('a',32);
    contenido_copia_consumir($pdo,$u['id'],$token,'evento');
    $st=$pdo->prepare("SELECT consumido,campos FROM contenido_autoguardados WHERE usuario_id=? AND token=?");
    $st->execute([$u['id'],$token]); $c=$st->fetch();
    ok_rec((int)$c['consumido']===1 && $c['campos']==='{}','Copia guardada deja marca sin datos');
    echo "Recuperación: migración, permisos, versiones, papelera y copia consumida OK\n";
} finally { $pdo->rollBack(); }
