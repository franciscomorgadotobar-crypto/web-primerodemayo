<?php
/* Registra que la persona terminó u omitió el tutorial guiado (lo llama tour.js). */
require __DIR__ . '/_base.php';
header('Content-Type: application/json; charset=utf-8');
$u = usuario();
if (!$u || $_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(403); exit('{"ok":false}'); }
verificar_csrf();

$resultado = ($_POST['resultado'] ?? '') === 'completo' ? 'completo' : 'omitido';
// Quita de lo pendiente las partes que se recorrieron; si no queda nada, queda en NULL.
$vistas = array_intersect(tour_partes_rol($u['rol']), explode(',', (string)($_POST['partes'] ?? '')));
$quedan = array_values(array_diff(tour_pendiente($u), $vistas));
if ($resultado === 'omitido') $quedan = []; // «Saltar tutorial» descarta lo asignado; se puede volver a ver desde el menú.

db()->prepare("UPDATE socio_usuarios SET tour_modulos = ?, tour_visto = NOW(), tour_resultado = ? WHERE id = ?")
    ->execute([$quedan ? implode(',', $quedan) : null, $resultado, $u['id']]);
echo json_encode(['ok' => true, 'quedan' => $quedan]);
