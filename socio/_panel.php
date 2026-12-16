<?php
/* Compatibilidad con los enlaces del panel anterior, sin duplicar sus módulos. */
function panel_destino_anterior(string $vista, bool $gestionar, bool $configurar): ?string {
    return match ($vista) {
        'actividades' => 'solicitudes.php',
        'publicaciones' => 'contenidos.php?tipo=evento',
        'comunicaciones' => $gestionar ? 'newsletter.php' : null,
        'cuenta' => 'cuenta.php',
        'ajustes' => $configurar ? 'secciones.php' : 'visitas.php',
        'ayuda' => 'inicio.php?vista=bienvenida',
        default => 'solicitudes.php',
    };
}
