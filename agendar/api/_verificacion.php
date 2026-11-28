<?php
/* Desafío local de un solo uso. No depende de un servicio externo. */
function verificacion_sesion(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('ccpm_agenda_ver');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/agendar/','secure'=>!empty($_SERVER['HTTPS']),'httponly'=>true,'samesite'=>'Strict']);
    session_start();
}
function verificacion_crear(): array {
    verificacion_sesion();
    $a = random_int(2, 9); $b = random_int(2, 9); $token = bin2hex(random_bytes(24));
    $ahora = time();
    $lista = $_SESSION['desafios'] ?? [];
    foreach ($lista as $k => $v) if ($v['exp'] < $ahora) unset($lista[$k]);
    $lista = array_slice($lista, -4, null, true);
    $lista[$token] = ['respuesta'=>$a+$b,'inicio'=>$ahora,'exp'=>$ahora+1800];
    $_SESSION['desafios'] = $lista; session_write_close();
    return ['ok'=>true,'token'=>$token,'pregunta'=>"¿Cuánto es {$a} + {$b}?"];
}
function verificacion_validar(array $in): bool {
    if (($in['humano'] ?? false) !== true || !is_string($in['verificacion'] ?? null) || !preg_match('/^[a-f0-9]{48}$/D', $in['verificacion'])) return false;
    verificacion_sesion();
    $token = $in['verificacion']; $d = $_SESSION['desafios'][$token] ?? null;
    unset($_SESSION['desafios'][$token]); session_write_close();
    $r = $in['respuesta'] ?? null;
    return $d && time() <= $d['exp'] && time() >= $d['inicio'] + 2 && is_string($r) && preg_match('/^\d{1,3}$/D', $r) && (int)$r === $d['respuesta'];
}
