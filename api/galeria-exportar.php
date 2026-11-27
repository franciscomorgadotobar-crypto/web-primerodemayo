<?php
require dirname(__DIR__) . '/agendar/api/_comun.php';
require __DIR__ . '/_galeria_zip.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') galeria_zip_error(405, 'Método no permitido.');
if (limite_superado('galeria-zip-publica', 6, 10)) galeria_zip_error(429, 'Demasiadas descargas. Vuelve a intentarlo en unos minutos.');
galeria_zip(db(), false, (string)($_GET['modo'] ?? 'carpetas'), (string)($_GET['alcance'] ?? 'todas'));
