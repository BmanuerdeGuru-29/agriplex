<?php
/**
 * Serves proof-of-pickup/delivery photos, stored outside the web root.
 * Visible to the buyer, the seller, the assigned transporter and admins.
 */
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
$s = db()->prepare(
    'SELECT e.photo_path, o.buyer_id, o.seller_id, j.transporter_id
     FROM delivery_events e
     JOIN delivery_jobs j ON j.id = e.job_id
     JOIN orders o ON o.id = j.order_id
     WHERE e.id = ?'
);
$s->execute([query_int('e')]);
$row = $s->fetch();

$allowed = $row && ($me['role'] === 'admin' || in_array((int) $me['id'], [(int) $row['buyer_id'], (int) $row['seller_id'], (int) $row['transporter_id']], true));
if (!$allowed || !$row['photo_path'] || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $row['photo_path'])) {
    http_response_code(404);
    exit('Not found');
}
$file = config('transport.photo_dir') . '/' . $row['photo_path'];
if (!is_file($file)) {
    http_response_code(404);
    exit('Not found');
}
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $types[pathinfo($file, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=3600');
header("Content-Security-Policy: default-src 'none'");
readfile($file);
