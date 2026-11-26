<?php
/** CSV trade report for plan subscribers: sales (farmers) or purchases (buyers). */
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer', 'buyer');
$plan = active_plan((int) $me['id']);
if (!$plan || !(int) $plan['reports']) {
    flash('info', 'Trade reports are part of the paid plans.');
    redirect('/plans.php');
}

$isSeller = $me['role'] === 'farmer';
$s = db()->prepare(
    'SELECT o.id, o.created_at, o.status, c.name AS crop, l.title, o.quantity, o.unit, o.price_per_unit, o.quality_grade,
            o.total_amount, o.platform_fee, cp.name AS counterparty, cp.organization AS counterparty_org,
            (SELECT COALESCE(SUM(amount), 0) FROM payouts p WHERE p.order_id = o.id AND p.recipient_id = ? AND p.status = "paid") AS paid_out
     FROM orders o
     JOIN listings l ON l.id = o.listing_id
     JOIN crops c ON c.id = l.crop_id
     JOIN users cp ON cp.id = ' . ($isSeller ? 'o.buyer_id' : 'o.seller_id') . '
     WHERE ' . ($isSeller ? 'o.seller_id' : 'o.buyer_id') . ' = ?
     ORDER BY o.created_at DESC'
);
$s->execute([$me['id'], $me['id']]);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="agriplex-' . ($isSeller ? 'sales' : 'purchases') . '-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheet apps open it correctly
fputcsv($out, ['Order', 'Date', 'Status', 'Crop', 'Listing', 'Quantity', 'Unit', 'Price per unit (USD)', 'Grade',
               'Goods value (USD)', $isSeller ? 'Paid out to you (USD)' : 'Platform fee (USD)', $isSeller ? 'Buyer' : 'Seller']);
while ($r = $s->fetch()) {
    $row = [$r['id'], substr($r['created_at'], 0, 10), $r['status'], $r['crop'], $r['title'], $r['quantity'], $r['unit'],
            $r['price_per_unit'], $r['quality_grade'], $r['total_amount'], $isSeller ? $r['paid_out'] : $r['platform_fee'],
            $r['counterparty_org'] ?: $r['counterparty']];
    // Stop spreadsheet formula injection from user-entered text.
    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $row));
}
fclose($out);
