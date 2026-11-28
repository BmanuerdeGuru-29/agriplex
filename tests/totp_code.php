<?php
/**
 * Test helper: print a current authenticator code for a user (by email or phone),
 * as their phone app would show it. If that user already used this 30-second
 * step, waits for the next one (codes work only once).
 *
 *   php tests/totp_code.php admin@agriplex.test
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';

$s = db()->prepare('SELECT * FROM users WHERE email = ? OR login_phone = ?');
$s->execute([$argv[1] ?? '', $argv[1] ?? '']);
$user = $s->fetch();
$secret = $user ? totp_secret_for($user) : null;
if ($secret === null) {
    fwrite(STDERR, "No two-factor secret for {$argv[1]}\n");
    exit(1);
}
while ($user['totp_last_step'] !== null && intdiv(time(), TOTP_STEP) <= (int) $user['totp_last_step']) {
    usleep(250000);
}
echo totp_code($secret);
