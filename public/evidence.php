<?php
/**
 * Serves dispute evidence photos, which live outside the web root.
 * Only the buyer, the seller and admins can view them.
 */
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
$s = db()->prepare(
    'SELECT m.photo_path, o.buyer_id, o.seller_id
     FROM dispute_messages m
     JOIN disputes d ON d.id = m.dispute_id
     JOIN orders o ON o.id = d.order_id
     WHERE m.id = ?'
);
$s->execute([query_int('m')]);
$row = $s->fetch();

if (!$row || !$row['photo_path'] || !can_view_deal($row, $me)
    || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $row['photo_path'])) {
    http_response_code(404);
    exit('Not found');
}

$file = config('storage.dispute_dir') . '/' . $row['photo_path'];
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
