<?php
require __DIR__ . '/../includes/bootstrap.php';

if (is_post()) {
    csrf_check();
    logout();
    // Remove pages saved for offline use on this phone (it may be shared).
    header('Clear-Site-Data: "cache"');
    session_start();
    flash('info', 'You have been logged out.');
}
redirect('/');
