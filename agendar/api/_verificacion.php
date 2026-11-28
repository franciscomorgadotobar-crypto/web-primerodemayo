<?php
/* Confirmación local de un solo uso, con sesión y tiempo mínimo. No es un CAPTCHA. */
function verificacion_sesion(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('ccpm_agenda_ver');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/agendar/','secure'=>!empty($_SERVER['HTTPS']),'httponly'=>true,'samesite'=>'Strict']);
    session_start();
}
function verificacion_crear(): array {
    verificacion_sesion();
    $token = bin2hex(random_bytes(24));
    $ahora = time();
    $lista = $_SESSION['desafios'] ?? [];
    foreach ($lista as $k => $v) if ($v['exp'] < $ahora) unset($lista[$k]);
    $lista = array_slice($lista, -4, null, true);
    $lista[$token] = ['inicio'=>$ahora,'exp'=>$ahora+1800];
    $_SESSION['desafios'] = $lista; session_write_close();
    return ['ok'=>true,'token'=>$token];
}
function verificacion_validar(array $in): bool {
    if (($in['humano'] ?? false) !== true || !is_string($in['verificacion'] ?? null) || !preg_match('/^[a-f0-9]{48}$/D', $in['verificacion'])) return false;
    verificacion_sesion();
    $token = $in['verificacion']; $d = $_SESSION['desafios'][$token] ?? null;
    unset($_SESSION['desafios'][$token]); session_write_close();
    return $d && time() <= $d['exp'] && time() >= $d['inicio'] + 2;
}
