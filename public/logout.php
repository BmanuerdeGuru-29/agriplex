<?php
require __DIR__ . '/../includes/bootstrap.php';

if (is_post()) {
    csrf_check();
    logout();
    session_start();
    flash('info', 'You have been logged out.');
}
redirect('/');
