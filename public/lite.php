<?php
/** Turn lite mode on or off (remembered for a year in a cookie). */
require __DIR__ . '/../includes/bootstrap.php';

if (is_post()) {
    csrf_check();
    $on = input('lite') === '1';
    setcookie('lite', $on ? '1' : '0', [
        'expires'  => time() + 365 * 86400,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    flash('info', $on ? 'Lite mode is on: animations and decorative effects are off to save data and battery.' : 'Full design is back on.');
    $back = safe_next(input('back'));
    header('Location: ' . ($back !== '' ? $back : url('/')));
    exit;
}
redirect('/');
