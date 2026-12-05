<?php
/* Descarga privada del correo de contenidos en PDF; no envía mensajes ni altera la carpeta. */
require __DIR__ . '/_base.php';
require_once dirname(__DIR__) . '/agendar/api/_archivo.php';
require_once __DIR__ . '/_material_pdf.php';
requiere_login();
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
if (!puede('gestionar')) { http_response_code(403); exit('Acceso no autorizado.'); }
$id=(int)($_GET['evento'] ?? 0); $cid=(int)($_GET['carpeta'] ?? 0);
$st=db()->prepare("SELECT a.*, co.titulo evento_titulo, co.datos evento_datos, r.nombre responsable_nombre FROM evento_material em JOIN contenidos co ON co.id=em.contenido_id AND co.tipo='evento' JOIN archivo_carpetas a ON a.id=em.carpeta_id LEFT JOIN evento_responsable r ON r.contenido_id=co.id WHERE em.contenido_id=? AND em.carpeta_id=? AND a.estado='abierta'");
$st->execute([$id,$cid]); $c=$st->fetch();
if (!$c) { http_response_code(404); exit('Carpeta no disponible.'); }
$d=json_decode($c['evento_datos'],true) ?: [];
$c['nombre']=$c['evento_titulo'];
if (fecha_valida((string)($d['dia'] ?? ''))) $c['fecha']=$d['dia'];
if (!empty($c['responsable_nombre'])) $c['contacto']=$c['responsable_nombre'];
$pdf=material_pdf(archivo_texto_enlace($c),url_base(),dirname(__DIR__).'/img/logo-correo.png');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="material-'.substr(archivo_slug($c['nombre']),0,90).'.pdf"');
header('Content-Length: '.strlen($pdf));
echo $pdf;
