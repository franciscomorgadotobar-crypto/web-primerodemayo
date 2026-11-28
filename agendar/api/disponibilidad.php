<?php
/* GET ?desde=AAAA-MM-DD&hasta=AAAA-MM-DD
   Devuelve solo los bloques APROBADOS (sin datos personales). */
require __DIR__ . '/_comun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') responder(['ok' => false, 'error' => 'Método no permitido'], 405);

$desde = fecha_valida((string)($_GET['desde'] ?? ''));
$hasta = fecha_valida((string)($_GET['hasta'] ?? ''));
if (!$desde || !$hasta || $hasta < $desde || $desde->diff($hasta)->days > 62) {
    responder(['ok' => false, 'error' => 'Rango de fechas inválido'], 400);
}

$st = db()->prepare("SELECT DATE_FORMAT(fecha, '%Y-%m-%d') AS fecha, bloque
                     FROM agenda_solicitudes
                     WHERE estado = 'aprobada' AND fecha BETWEEN ? AND ?
                     ORDER BY fecha, bloque");
$st->execute([$desde->format('Y-m-d'), $hasta->format('Y-m-d')]);
$ocupados = [];
foreach ($st->fetchAll() as $fila) foreach (bloques_validos($fila['bloque']) as $b) $ocupados[] = ['fecha' => $fila['fecha'], 'bloque' => $b];
responder(['ok' => true, 'ocupados' => $ocupados]);
