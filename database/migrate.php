<?php
/**
 * Apply pending database migrations (command line only).
 *
 *   php database/migrate.php
 *
 * Runs every database/migrations/NNN_*.sql file that has not been applied yet,
 * in filename order, and records it in the schema_migrations table.
 * Safe to run repeatedly. Does not touch existing data except as the
 * migration itself specifies.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

$config = require __DIR__ . '/../config/config.php';
$db = $config['db'];

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
        $db['user'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    fwrite(STDERR, "Could not connect to the database: {$e->getMessage()}\n");
    fwrite(STDERR, "Run database/install.php first if the database does not exist.\n");
    exit(1);
}
// Same clock as the app: NOW() in SQL uses the configured time zone.
date_default_timezone_set($config['timezone'] ?? 'Africa/Harare');
$pdo->exec("SET time_zone = '" . date('P') . "'");

require __DIR__ . '/migrations_lib.php';

exit(run_migrations($pdo) ? 0 : 1);
