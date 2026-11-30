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
 *   farmer@agriplex.test       farmer (co-operative)
 *   farmer2@agriplex.test      farmer
 *   buyer@agriplex.test        buyer
 *   transporter@agriplex.test  transporter (5 t truck)
 *   transporter2@agriplex.test transporter (refrigerated)
 *   agent@agriplex.test        field agent
 *   0770000008 (phone login)   farmer registered by the agent, no email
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
// Same clock as the app: NOW() in SQL uses the configured time zone.
date_default_timezone_set($config['timezone'] ?? 'Africa/Harare');
$pdo->exec("SET time_zone = '" . date('P') . "'");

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
    // role, name, organisation, email, phone, district, province, payout method, payout account, payout name
    ['admin',       'Platform Admin', 'Agriplex',                         'admin@agriplex.test',       '0770000001', 'Harare',   'Harare',             null,      null,         null],
    ['farmer',      'Tendai Moyo',    'Mutoko Horticulture Co-operative', 'farmer@agriplex.test',      '0770000002', 'Mutoko',   'Mashonaland East',   'ecocash', '0770000002', 'Tendai Moyo'],
    ['farmer',      'Rudo Chikore',   null,                               'farmer2@agriplex.test',     '0710000003', 'Nyanga',   'Manicaland',         'onemoney','0710000003', 'Rudo Chikore'],
    ['buyer',       'Farai Ndlovu',   'Harare Fresh Produce Traders',     'buyer@agriplex.test',       '0770000004', 'Harare',   'Harare',             'ecocash', '0770000004', 'Farai Ndlovu'],
    ['transporter', 'Tinashe Banda',  'Banda Haulage',                    'transporter@agriplex.test', '0780000005', 'Marondera','Mashonaland East',   'ecocash', '0780000005', 'Tinashe Banda'],
    ['transporter', 'Nyasha Dube',    'ColdLink Logistics',               'transporter2@agriplex.test','0770000006', 'Mutare',   'Manicaland',         'bank',    '1234567890', 'ColdLink Logistics, CBZ Mutare'],
    ['agent',       'Kudzai Sibanda', 'Mutoko Farmers Union',             'agent@agriplex.test',       '0770000007', 'Mutoko',   'Mashonaland East',   null,      null,         null],
    // Registered by the field agent: no email, logs in with phone 0770000008.
    ['farmer',      'Chipo Mutasa',   null,                               null,                        '0770000008', 'Mutoko',   'Mashonaland East',   'ecocash', '0770000008', 'Chipo Mutasa'],
    // Second admin, so payouts can be approved by one admin and sent by another.
    ['admin',       'Ops Admin',      'Agriplex',                         'admin2@agriplex.test',      '0770000009', 'Harare',   'Harare',             null,      null,         null],
];
$insUser = $pdo->prepare(
    'INSERT INTO users (role, name, organization, email, phone, login_phone, phone_verified_at, password_hash, district, state,
                        payout_method, payout_account, payout_name, payout_verified_at, language)
     VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, IF(? IS NULL, NULL, NOW()), ?)'
);
$ids = [];
foreach ($users as $u) {
    $insUser->execute([$u[0], $u[1], $u[2], $u[3], $u[4], $u[4], $hash, $u[5], $u[6], $u[7], $u[8], $u[9], $u[8], $u[3] === null ? 'sn' : 'en']);
    $ids[$u[3] ?? $u[4]] = (int) $pdo->lastInsertId();
}

$pdo->prepare('UPDATE users SET agent_id = ? WHERE id = ?')->execute([$ids['agent@agriplex.test'], $ids['0770000008']]);

// Demo admins have two-factor login set up with these published keys (demo only:
// add one to an authenticator app to log in). Real admins set up their own.
$demoTotp = ['admin@agriplex.test' => 'AGRIPLEXDEMOADMINONEKEYAAAAAAAAA', 'admin2@agriplex.test' => 'AGRIPLEXDEMOADMINTWOKEYAAAAAAAAA'];
$setTotp = $pdo->prepare('UPDATE users SET totp_secret = ?, totp_enabled_at = NOW() WHERE id = ?');
foreach ($demoTotp as $email => $secret) {
    $setTotp->execute(['plain:' . $secret, $ids[$email]]);
}

// Transporter vehicles and the provinces they cover.
$insProfile = $pdo->prepare(
    'INSERT INTO transporter_profiles (user_id, vehicle_type, capacity_kg, refrigerated, plate_number, service_provinces) VALUES (?, ?, ?, ?, ?, ?)'
);
$insProfile->execute([$ids['transporter@agriplex.test'], 'truck_small', 5000, 0, 'AEZ 1234', 'Harare,Mashonaland East,Manicaland']);
$insProfile->execute([$ids['transporter2@agriplex.test'], 'refrigerated', 8000, 1, 'AFB 5678', 'Manicaland,Harare,Mashonaland East,Masvingo']);

$crop = fn (string $n): int => (int) $pdo->query('SELECT id FROM crops WHERE name = ' . $pdo->quote($n))->fetchColumn();

// Demo prices in USD are illustrative only.
$listings = [
    // seller, crop, title, description, unit, quantity, min order, price, grade, district, province
    ['farmer@agriplex.test',  'Tomato',      'Mutoko tomatoes, co-op aggregated lot', 'Firm, ripe tomatoes in 30 kg crates. Aggregated from 25 member farmers; collection from the co-op shed.', 'crate', 400, 10, 7.50,  'A', 'Mutoko', 'Mashonaland East'],
    ['farmer@agriplex.test',  'Butternut',   'Butternut, medium size',                'Cured butternut, 1–1.5 kg each. Stores well.',                                                         'kg',    3000, 100, 0.45, 'A', 'Mutoko', 'Mashonaland East'],
    ['farmer@agriplex.test',  'Rape (Covo)', 'Fresh rape (covo), bundled',            'Harvested to order, sold by the bucket.',                                                              'bucket', 300, 10, 2.00,  'B', 'Mutoko', 'Mashonaland East'],
    ['farmer2@agriplex.test', 'Potato',      'Nyanga potatoes, 15 kg pockets',        'Washed table potatoes packed in 15 kg pockets.',                                                       'bag',   600, 20, 9.00,  'A', 'Nyanga', 'Manicaland'],
    ['farmer2@agriplex.test', 'Sugar Beans', 'Sugar beans, sorted and cleaned',       'Dry sugar beans, machine cleaned, 50 kg bags available.',                                              'tonne', 8, 1, 1350.00,     'ungraded', 'Nyanga', 'Manicaland'],
    ['farmer2@agriplex.test', 'Avocado',     'Hass avocados',                          'Export-grade Hass avocados in 4 kg cartons, counted as crates.',                                       'crate', 500, 25, 6.00,  'A', 'Nyanga', 'Manicaland'],
];
$insListing = $pdo->prepare(
    'INSERT INTO listings (seller_id, crop_id, title, description, unit, quantity_total, quantity_available,
                           min_order_qty, price_per_unit, quality_grade, district, state, harvest_date, available_until)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE() - INTERVAL 2 DAY, CURDATE() + INTERVAL 14 DAY)'
);
foreach ($listings as $l) {
    $insListing->execute([$ids[$l[0]], $crop($l[1]), $l[2], $l[3], $l[4], $l[5], $l[5], $l[6], $l[7], $l[8], $l[9], $l[10]]);
}

// Starter farming advice articles.
$insArticle = $pdo->prepare(
    "INSERT INTO articles (slug, title, category, language, summary, body, author_id, status, published_at)
     VALUES (?, ?, ?, 'en', ?, ?, ?, 'published', NOW() - INTERVAL ? DAY)"
);
foreach (require __DIR__ . '/demo_articles.php' as $i => $a) {
    $insArticle->execute([$a['slug'], $a['title'], $a['category'], $a['summary'], $a['body'], $ids['admin@agriplex.test'], $i]);
}

// Fictional demo partners (replace with real, signed partners before launch).
$insPartner = $pdo->prepare(
    'INSERT INTO partners (name, type, description, products, website, contact_email, provinces, audience, commission_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ([
    ['Harvest Credit (demo)', 'lender', 'Seasonal input loans for smallholders and co-operatives, repaid after harvest.', 'Input loans, seasonal working capital',
     'https://example.com/harvest-credit', 'loans@example.com', null, 'farmer', '1% of approved loan value'],
    ['TradeFlow Finance (demo)', 'lender', 'Invoice and stock financing for produce traders and retailers.', 'Invoice financing, stock financing',
     'https://example.com/tradeflow', 'apply@example.com', 'Harare,Bulawayo,Manicaland,Mashonaland East', 'buyer', 'US$15 per approved application'],
    ['GreenLeaf Agro Supplies (demo)', 'input_supplier', 'Agro-dealer with certified seed, fertiliser and registered crop protection products, plus free advice at the counter.',
     'Seed, fertiliser, crop protection', 'https://example.com/greenleaf', null, 'Mashonaland East,Harare,Manicaland', 'farmer', '5% of referred sales'],
    ['Highveld Seed & Spray (demo)', 'input_supplier', 'Seed and spraying equipment, with delivery to rural service centres.',
     'Seed, sprayers, protective gear', 'https://example.com/highveld', null, null, 'farmer', 'Flat monthly sponsorship'],
] as $pr) {
    $insPartner->execute($pr);
}

echo 'Loaded ' . count($users) . ' users and ' . count($listings) . " listings.\n";
echo "Demo password for every account: Agriplex@123\n";
