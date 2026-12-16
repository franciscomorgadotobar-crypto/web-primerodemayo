<?php
/* Las jornadas adicionales usan los mismos índices de reserva que una solicitud de un día.
   Solo la primera fila es una solicitud gestionable; el resto no tiene enlaces propios. */
function jornadas_validar($datos, DateTimeImmutable $hoy): array {
    if (!is_array($datos) || count($datos) < 2 || count($datos) > 20) {
        throw new InvalidArgumentException('Agrega entre 2 y 20 jornadas.');
    }
    $resultado = [];
    foreach ($datos as $j) {
        if (!is_array($j) || !is_string($j['fecha'] ?? null) || !is_string($j['inicio'] ?? null) || !is_string($j['fin'] ?? null)) {
            throw new InvalidArgumentException('Completa la fecha y el horario de cada jornada.');
        }
        $fecha = fecha_valida($j['fecha']);
        $inicio = $j['inicio'];
        $fin = $j['fin'];
        if (!$fecha || $fecha <= $hoy || $fecha > $hoy->modify('+6 months') || in_array($fecha->format('m-d'), CERRADOS, true)) {
            throw new InvalidArgumentException('Fecha fuera del periodo disponible: ' . $j['fecha']);
        }
        $iso = $fecha->format('Y-m-d');
        if (isset($resultado[$iso])) throw new InvalidArgumentException('Cada fecha puede aparecer solo una vez.');
        $patron = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
        if (!preg_match($patron, $inicio) || !preg_match($patron, $fin) || $inicio >= $fin) {
            throw new InvalidArgumentException('Indica un horario de inicio y término válido para ' . fecha_txt($iso) . '.');
        }
        $bloques = [];
        $inicioValido = $finValido = false;
        foreach (BLOQUES as $id => $b) {
            if ($inicio < $b['hasta'] && $fin > $b['desde']) $bloques[] = $id;
            if ($inicio >= $b['desde'] && $inicio < $b['hasta']) $inicioValido = true;
            if ($fin > $b['desde'] && $fin <= $b['hasta']) $finValido = true;
        }
        if (!$inicioValido || !$finValido) throw new InvalidArgumentException('El inicio y el término deben estar dentro de los bloques del centro (' . fecha_txt($iso) . ').');
        $resultado[$iso] = ['fecha' => $iso, 'inicio' => $inicio, 'fin' => $fin, 'bloque' => implode(',', $bloques)];
    }
    ksort($resultado);
    return array_values($resultado);
}
function jornadas_de(PDO $pdo, array $s): array {
    if (empty($s['hora_inicio'])) return [];
    $st = $pdo->prepare('SELECT id, fecha, bloque, hora_inicio AS inicio, hora_fin AS fin FROM agenda_solicitudes WHERE id = ? OR jornada_de = ? ORDER BY fecha, id');
    $st->execute([$s['id'], $s['id']]);
    return $st->fetchAll();
}
function jornadas_texto(array $jornadas): string {
    return implode("\n", array_map(static fn($j) => fecha_txt($j['fecha']) . ', ' . substr($j['inicio'], 0, 5) . ' a ' . substr($j['fin'], 0, 5) . ' h', $jornadas));
}
function jornadas_cruce(array $jornadas): ?array {
    foreach ($jornadas as $j) {
        if (horario_ocupado($j['fecha'], $j['bloque'], (int)($j['id'] ?? 0))) return $j;
    }
    return null;
}

/* El padre serializa las decisiones concurrentes de un grupo. La restricción única
   por bloque de agenda_solicitudes evita que una ruta antigua apruebe un cruce. */
function jornadas_cambiar(PDO $pdo, array $s, string $nuevo, array $extra = [], ?array $cambiarFechas = null): void {
    $id = (int)$s['id'];
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT estado, jornadas_propuestas FROM agenda_solicitudes WHERE id = ? AND jornada_de IS NULL FOR UPDATE');
        $st->execute([$id]);
        $actual = $st->fetch();
        if (!$actual || $actual['estado'] !== $s['estado'] || $actual['jornadas_propuestas'] !== $s['jornadas_propuestas']) {
            throw new DomainException('La solicitud cambió. Revisa su estado y vuelve a intentarlo.');
        }
        $filas = jornadas_de($pdo, $s);
        if (count($filas) < 2 || ($cambiarFechas !== null && count($filas) !== count($cambiarFechas))) throw new DomainException('La serie de fechas está incompleta.');
        // Se conserva como primera fila el primer día, igual que al guardar la solicitud.
        foreach ($filas as $i => &$j) {
            if ($cambiarFechas !== null) $j = array_merge($j, $cambiarFechas[$i]);
        }
        unset($j);
        if ($nuevo === 'aprobada') {
            $hoy = (new DateTimeImmutable('today'))->format('Y-m-d');
            foreach ($filas as $j) if ($j['fecha'] <= $hoy) throw new DomainException('La serie incluye una fecha que ya no se puede reservar. Propón fechas futuras.');
            // Antes de aprobar una propuesta no hay filas aprobadas de la propia serie.
            if ($cruce = jornadas_cruce($filas)) throw new DomainException('Horario no disponible: ' . fecha_txt($cruce['fecha']) . '. No se reservó ninguna jornada.');
        }
        $sets = ['estado = ?', 'actualizada = NOW()', 'gestionada = NOW()', 'clave_aprobada = NULL', 'prop_fecha = NULL', 'prop_bloque = NULL', 'jornadas_propuestas = ?'];
        $prop = $extra['jornadas_propuestas'] ?? null;
        // Actualizar cada fila en orden de fecha y usar una sola transacción. Si una falla, ninguna se reserva.
        $st = $pdo->prepare('UPDATE agenda_solicitudes SET ' . implode(', ', $sets) . ', fecha=?, bloque=?, hora_inicio=?, hora_fin=? WHERE id=?');
        foreach ($filas as $j) {
            $st->execute([$nuevo, (int)$j['id'] === $id ? $prop : null, $j['fecha'], $j['bloque'], $j['inicio'], $j['fin'], $j['id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
            throw new DomainException('Uno de los horarios se acaba de ocupar. No se reservó ninguna jornada.');
        }
        throw $e;
    }
}
