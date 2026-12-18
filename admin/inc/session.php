<?php
declare(strict_types=1);

// Deve rodar antes de qualquer output!
if (session_status() === PHP_SESSION_NONE) {
  session_name('RANGO_ADMINSESSID');
  session_set_cookie_params([
    'lifetime' => 0,
    'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/',
    'secure'   => !empty($_SERVER['HTTPS']),
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_start();
}