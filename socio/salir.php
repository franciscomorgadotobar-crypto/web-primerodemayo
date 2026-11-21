<?php
require __DIR__ . '/_base.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();
    cerrar_sesion();
}
redirigir('./');
