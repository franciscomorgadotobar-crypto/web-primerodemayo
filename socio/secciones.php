<?php
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/api/_secciones.php';
requiere_login();
header('Cache-Control: private, no-store');
if (!puede_configurar_sitio()) { http_response_code(403); exit('Acceso no autorizado.'); }
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    if (($_POST['accion'] ?? '') === 'guardar') {
        $visibles = $_POST['visible'] ?? [];
        secciones_home_guardar($pdo, is_array($visibles) ? $visibles : []);
        aviso('Visibilidad del Home actualizada.');
        redirigir('secciones.php');
    }
}
$estado = secciones_home($pdo);
cabecera('Secciones del Home', 'secciones');
?>
<div class="pageHeading"><div><div class="eyebrow">Configuración · acceso privado</div><h1>Secciones del Home</h1><p class="muted">Elige qué bloques aparecen en la portada pública y si se muestra El Andén.</p></div></div>
<div class="panel">
  <p class="muted">Al ocultar una categoría, sus publicaciones dejan de aparecer tanto en su sección del Home como en el carrusel principal. Esto no elimina ni archiva sus publicaciones. El menú, las páginas de detalle y los accesos directos siguen disponibles. Los bloques sin publicaciones no se muestran aunque estén habilitados. Al ocultar El Andén también se desactiva su apartado musical.</p>
  <form method="post" style="margin-top:20px">
    <?= campo_csrf() ?>
    <input type="hidden" name="accion" value="guardar">
    <?php foreach (SECCIONES_HOME as $clave => $nombre): ?>
      <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;padding:16px 0;border-bottom:1px solid #ddd;cursor:pointer">
        <strong><?= h($nombre) ?></strong>
        <span style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="visible[]" value="<?= h($clave) ?>" <?= $estado[$clave] ? 'checked' : '' ?> style="width:22px;height:22px;accent-color:#e3000f"> Mostrar</span>
      </label>
    <?php endforeach; ?>
    <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:20px"><button class="btn btnred" type="submit">Guardar cambios</button><a class="btn btnline" href="../" target="_blank" rel="noopener">Ver sitio público ↗</a></div>
  </form>
</div>
<?php pie(); ?>
