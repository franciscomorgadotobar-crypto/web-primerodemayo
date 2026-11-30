<?php
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/api/_anden.php';
$u=requiere_login();
header('Cache-Control: private, no-store');
if (!puede_ver_visitas() || !puede('gestionar')) { http_response_code(403); exit('Acceso no autorizado.'); }
$pdo=db();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verificar_csrf();
    try {
        $accion=(string)($_POST['accion']??'');
        if ($accion==='subir' || $accion==='editar') {
            $titulo=trim((string)($_POST['titulo']??'')); $artista=trim((string)($_POST['artista']??''));
            if ($titulo==='' || $artista==='' || mb_strlen($titulo)>180 || mb_strlen($artista)>180) throw new InvalidArgumentException('Indica título y artista (máximo 180 caracteres cada uno).');
            $youtube=anden_youtube((string)($_POST['youtube']??''));
            $orden=max(0,min(999999,(int)($_POST['orden']??0)));
            $publicada=isset($_POST['publicada'])?1:0;
            if ($accion==='editar') {
                $pdo->prepare("UPDATE anden_canciones SET titulo=?,artista=?,youtube_id=?,orden=?,publicada=? WHERE id=?")->execute([$titulo,$artista,$youtube,$orden,$publicada,(int)($_POST['id']??0)]);
                aviso('Canción actualizada.');
            } else {
                $f=$_FILES['audio']??[];
                if (($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']??'')) throw new InvalidArgumentException('Selecciona un MP3 válido. Revisa el límite de subida del servidor.');
                $size=filesize($f['tmp_name']); if (!$size || $size>25*1024*1024) throw new InvalidArgumentException('El MP3 debe pesar como máximo 25 MB.');
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
                if (!in_array($mime,['audio/mpeg','audio/mp3','audio/x-mpeg','audio/x-mp3'],true) || strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))!=='mp3') throw new InvalidArgumentException('Solo se admiten archivos MP3 reales.');
                if (!is_dir(anden_dir()) && !mkdir(anden_dir(),0700,true) && !is_dir(anden_dir())) throw new RuntimeException('No se pudo crear la carpeta privada.');
                $nombre=bin2hex(random_bytes(16)).'.mp3'; $ruta=anden_archivo($nombre);
                if (!move_uploaded_file($f['tmp_name'],$ruta)) throw new RuntimeException('No se pudo guardar el audio.');
                @chmod($ruta,0600);
                try { $pdo->prepare("INSERT INTO anden_canciones (titulo,artista,youtube_id,archivo,bytes,orden,publicada) VALUES (?,?,?,?,?,?,?)")->execute([$titulo,$artista,$youtube,$nombre,$size,$orden,$publicada]); }
                catch(Throwable $e) { @unlink($ruta); throw $e; }
                aviso($publicada?'Canción publicada en El Andén.':'Canción guardada como borrador.');
            }
        } elseif ($accion==='eliminar') {
            $id=(int)($_POST['id']??0); $st=$pdo->prepare("SELECT archivo FROM anden_canciones WHERE id=?"); $st->execute([$id]); $nombre=$st->fetchColumn();
            if ($nombre) { $pdo->prepare("DELETE FROM anden_canciones WHERE id=?")->execute([$id]); @unlink(anden_archivo($nombre)); aviso('Canción eliminada.'); }
        }
    } catch (InvalidArgumentException $e) { aviso($e->getMessage(),'error'); }
    catch (Throwable $e) { error_log('anden: '.$e->getMessage()); aviso('No se pudo completar la operación. Revisa la configuración del servidor.','error'); }
    redirigir('anden.php');
}
$filas=$pdo->query("SELECT * FROM anden_canciones ORDER BY orden,id")->fetchAll();
cabecera('El Andén','anden');
?>
<div class="pageHeading"><div><div class="eyebrow">Música · Cultura · Patrimonio</div><h1>El Andén</h1><p class="muted">Administra las canciones del reproductor público.</p></div><a class="btn btnline" href="/#/el-anden" target="_blank" rel="noopener">Ver El Andén ↗</a></div>
<div class="panel" style="margin-bottom:18px">
<h2>Subir canción</h2>
<p class="mini muted">MP3 autorizado, hasta 25 MB (límite actual del servidor: <?= h(ini_get('upload_max_filesize')) ?>). YouTube es una referencia opcional, no una fuente de audio.</p>
<form method="post" enctype="multipart/form-data">
<?= campo_csrf() ?><input type="hidden" name="accion" value="subir">
<div class="dos"><label class="label">Título<input class="field" name="titulo" maxlength="180" required></label><label class="label">Artista<input class="field" name="artista" maxlength="180" required></label></div>
<label class="label">Archivo MP3<input class="field" type="file" name="audio" accept=".mp3,audio/mpeg" required></label>
<div class="dos"><label class="label">Enlace de YouTube (opcional)<input class="field" name="youtube" placeholder="https://youtu.be/…"></label><label class="label">Orden de reproducción<input class="field" type="number" min="0" max="999999" name="orden" value="<?= $filas ? min(999999,max(array_column($filas,'orden'))+10) : 10 ?>"></label></div>
<label class="check"><input type="checkbox" name="publicada" checked> Publicar en El Andén</label>
<button type="submit" class="btn btnred" style="margin-top:14px">Subir canción</button>
</form></div>
<h2>Biblioteca musical · <?= count($filas) ?></h2>
<?php if(!$filas): ?><p class="note">Aún no hay MP3. Sube la primera canción para activar el reproductor.</p><?php endif; ?>
<?php foreach($filas as $r): ?><details class="panel" style="margin-bottom:8px"><summary style="cursor:pointer;overflow-wrap:anywhere"><strong><?= h($r['titulo']) ?></strong> · <?= h($r['artista']) ?> <span class="status <?= $r['publicada']?'aprobada':'pendiente' ?>"><?= $r['publicada']?'Publicada':'Oculta' ?></span> <span class="mini muted">· <?= round($r['bytes']/1048576,1) ?> MB</span></summary>
<form method="post"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="accion" value="editar">
<div class="dos"><label class="label">Título<input class="field" name="titulo" maxlength="180" required value="<?= h($r['titulo']) ?>"></label><label class="label">Artista<input class="field" name="artista" maxlength="180" required value="<?= h($r['artista']) ?>"></label></div>
<div class="dos"><label class="label">YouTube<input class="field" name="youtube" value="<?= h($r['youtube_id']?'https://youtu.be/'.$r['youtube_id']:'') ?>"></label><label class="label">Orden<input class="field" type="number" min="0" max="999999" name="orden" value="<?= (int)$r['orden'] ?>"></label></div>
<label class="check"><input type="checkbox" name="publicada" <?= $r['publicada']?'checked':'' ?>> Publicar</label><button class="btn btnblack" style="margin-top:10px">Guardar cambios</button></form>
<form method="post" style="margin-top:10px" onsubmit="return confirm('¿Eliminar definitivamente esta canción y su archivo MP3?')"><?= campo_csrf() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btnline" name="accion" value="eliminar">Eliminar canción</button></form></details><?php endforeach; ?>
<?php pie(); ?>
