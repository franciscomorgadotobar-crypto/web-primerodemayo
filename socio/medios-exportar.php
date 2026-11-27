<?php
require __DIR__ . '/_base.php';
require dirname(__DIR__) . '/api/_galeria_zip.php';
requiere_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') galeria_zip_error(405, 'Método no permitido.');
verificar_csrf();
session_write_close();
galeria_zip(db(), true, (string)($_POST['modo'] ?? 'carpetas'), (string)($_POST['alcance'] ?? 'todas'));
