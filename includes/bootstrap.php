<?php
/**
 * Loaded at the top of every page: config, session, database and helpers.
 */

declare(strict_types=1);

$GLOBALS['config'] = require __DIR__ . '/../config/config.php';

date_default_timezone_set(config('timezone'));

if (config('debug')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/ops.php';
install_error_handlers();
require __DIR__ . '/i18n.php';
require __DIR__ . '/notify.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/security.php';
require __DIR__ . '/mfa.php';

enforce_production_config();

session_name('agriplex_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    // Always secure in production, even when TLS ends at a proxy.
    'secure'   => is_production() || request_is_https(),
]);
// Keep session files at least as long as the longest idle limit; the limits
// themselves are enforced in enforce_session_limits().
ini_set('session.gc_maxlifetime', (string) max(session_limits('buyer')[0], session_limits('admin')[0]));
if (PHP_SAPI !== 'cli') {
    session_start();
    enforce_session_limits();
    send_security_headers();
    header('Vary: Save-Data');
} else {
    $_SESSION = []; // cron scripts: no browser session
}
require __DIR__ . '/marketplace.php';
require __DIR__ . '/escrow.php';
require __DIR__ . '/trust.php';
require __DIR__ . '/transport.php';
require __DIR__ . '/ai.php';
require __DIR__ . '/content.php';
require __DIR__ . '/plans.php';
require __DIR__ . '/partners.php';
require __DIR__ . '/channels.php';

function config(string $key, $default = null)
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['name']),
            $c['user'],
            $c['password'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        // Make NOW() in SQL agree with PHP's clock (config 'timezone'), whatever
        // time zone the database server itself runs in (often UTC).
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}
