<?php
/**
 * Agriplex installer (command line only).
 *
 *   php database/install.php          Create the database and tables
 *   php database/install.php --demo   ...and load demo users and listings
 *
 * WARNING: this drops and recreates all Agriplex tables. To upgrade an
 * existing database without losing data, use database/migrate.php instead.
 *
 * Demo accounts (all use the password: Agriplex@123)
 *   admin@agriplex.test        admin
 *   farmer@agriplex.test       farmer (FPO)
 *   farmer2@agriplex.test      farmer
 *   buyer@agriplex.test        buyer
 *   transporter@agriplex.test  transporter
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

$config = require __DIR__ . '/../config/config.php';
$db     = $config['db'];
$demo   = in_array('--demo', $argv, true);

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']),
        $db['user'],
        $db['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    fwrite(STDERR, "Could not connect to MySQL: {$e->getMessage()}\n");
    exit(1);
}

$name = str_replace('`', '', $db['name']);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$name`");

echo "Creating tables in '$name'...\n";
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
echo "Base schema installed.\n";

require __DIR__ . '/migrations_lib.php';
if (!run_migrations($pdo)) {
    exit(1);
}

if (!$demo) {
    echo "Done. Run with --demo to load sample data.\n";
    exit(0);
}

echo "Loading demo data...\n";
$hash = password_hash('Agriplex@123', PASSWORD_DEFAULT);

$users = [
    ['admin',       'Platform Admin', 'Agriplex',                     'admin@agriplex.test',       '9000000001', 'Pune',     'Maharashtra'],
    ['farmer',      'Ravi Patil',     'Sahyadri Farmers Producer Co', 'farmer@agriplex.test',      '9000000002', 'Nashik',   'Maharashtra'],
    ['farmer',      'Lakshmi Reddy',  null,                           'farmer2@agriplex.test',     '9000000003', 'Kolar',    'Karnataka'],
    ['buyer',       'Anil Mehta',     'FreshCart Retail Pvt Ltd',     'buyer@agriplex.test',       '9000000004', 'Mumbai',   'Maharashtra'],
    ['transporter', 'Suresh Yadav',   'Yadav Roadlines',              'transporter@agriplex.test', '9000000005', 'Nashik',   'Maharashtra'],
];
$insUser = $pdo->prepare(
    'INSERT INTO users (role, name, organization, email, phone, password_hash, district, state)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
$ids = [];
foreach ($users as $u) {
    $insUser->execute([$u[0], $u[1], $u[2], $u[3], $u[4], $hash, $u[5], $u[6]]);
    $ids[$u[3]] = (int) $pdo->lastInsertId();
}

$crop = fn (string $n): int => (int) $pdo->query('SELECT id FROM crops WHERE name = ' . $pdo->quote($n))->fetchColumn();

$listings = [
    ['farmer@agriplex.test',  'Onion',        'Red onions, Nashik — FPO aggregated lot', 'Medium-large red onions, sorted and bagged in 50 kg sacks. Aggregated from 40 member farmers.', 'quintal', 120, 5, 1850, 'A', 'Nashik', 'Maharashtra'],
    ['farmer@agriplex.test',  'Grapes',       'Thompson seedless grapes',                'Export-quality bunches, packed in 5 kg crates. Cold storage available until pickup.',            'crate',   400, 20, 340, 'A', 'Nashik', 'Maharashtra'],
    ['farmer@agriplex.test',  'Tomato',       'Hybrid tomatoes, fresh harvest',          'Firm, uniformly red tomatoes. Harvested this week.',                                             'kg',      3000, 200, 18, 'B', 'Nashik', 'Maharashtra'],
    ['farmer2@agriplex.test', 'Tomato',       'Kolar tomatoes, bulk',                    'Bulk lot suitable for processing and wholesale.',                                                'tonne',   12, 1, 14500, 'B', 'Kolar', 'Karnataka'],
    ['farmer2@agriplex.test', 'Mango',        'Totapuri mangoes',                        'Ideal for pulp processing. Naturally ripened.',                                                  'tonne',   8, 1, 22000, 'ungraded', 'Kolar', 'Karnataka'],
    ['farmer2@agriplex.test', 'Green Chilli', 'Green chilli, medium spice',              'Fresh green chillies, packed in 10 kg bags.',                                                    'kg',      800, 50, 32, 'A', 'Kolar', 'Karnataka'],
];
$insListing = $pdo->prepare(
    'INSERT INTO listings (seller_id, crop_id, title, description, unit, quantity_total, quantity_available,
                           min_order_qty, price_per_unit, quality_grade, district, state, harvest_date, available_until)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE() - INTERVAL 2 DAY, CURDATE() + INTERVAL 14 DAY)'
);
foreach ($listings as $l) {
    $insListing->execute([$ids[$l[0]], $crop($l[1]), $l[2], $l[3], $l[4], $l[5], $l[5], $l[6], $l[7], $l[8], $l[9], $l[10]]);
}

echo 'Loaded ' . count($users) . ' users and ' . count($listings) . " listings.\n";
echo "Demo password for every account: Agriplex@123\n";
