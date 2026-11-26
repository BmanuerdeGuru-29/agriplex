<?php
require __DIR__ . '/../includes/bootstrap.php';

if (is_post()) {
    csrf_check();
    $lang = input('lang');
    if (array_key_exists($lang, LANGUAGES)) {
        $_SESSION['lang'] = $lang;
        if ($me = current_user()) {
            db()->prepare('UPDATE users SET language = ? WHERE id = ?')->execute([$lang, $me['id']]);
        }
    }
    $back = safe_next(input('back'));
    header('Location: ' . ($back !== '' ? $back : url('/')));
    exit;
}
redirect('/');
