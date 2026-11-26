<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');

$status = query('status', 'open');
if (!in_array($status, ['open', 'resolved', 'all'], true)) {
    $status = 'open';
}
$stmt = db()->prepare(
    'SELECT d.*, o.total_amount, l.title AS listing_title, b.name AS buyer_name, s.name AS seller_name,
            (SELECT COUNT(*) FROM dispute_messages m WHERE m.dispute_id = d.id) AS message_count
     FROM disputes d
     JOIN orders o ON o.id = d.order_id
     JOIN listings l ON l.id = o.listing_id
     JOIN users b ON b.id = o.buyer_id
     JOIN users s ON s.id = o.seller_id
     WHERE ' . ($status === 'all' ? '1 = 1' : 'd.status = ?') . '
     ORDER BY d.created_at ' . ($status === 'open' ? 'ASC' : 'DESC') . ' LIMIT 200'
);
$stmt->execute($status === 'all' ? [] : [$status]);
$disputes = $stmt->fetchAll();

$pageTitle = 'Admin · Disputes';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<form method="get" class="toolbar">
    <select name="status">
        <?php foreach (['open' => 'Open (oldest first)', 'resolved' => 'Resolved', 'all' => 'All'] as $v => $label): ?>
            <option value="<?= e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Filter</button>
</form>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Dispute</th><th>Order</th><th>Reason</th><th>Buyer → Seller</th><th>Goods value</th><th>Messages</th><th>Opened</th><th>Outcome</th></tr></thead>
        <tbody>
        <?php foreach ($disputes as $d): ?>
            <tr>
                <td><a href="<?= e(url('/dispute.php', ['id' => $d['id']])) ?>">#<?= e($d['id']) ?></a></td>
                <td><a href="<?= e(url('/order.php', ['id' => $d['order_id']])) ?>">#<?= e($d['order_id']) ?></a><br><span class="muted small"><?= e($d['listing_title']) ?></span></td>
                <td><?= e(DISPUTE_REASONS[$d['reason']]) ?></td>
                <td><?= e($d['buyer_name']) ?> → <?= e($d['seller_name']) ?></td>
                <td><?= e(money($d['total_amount'])) ?></td>
                <td><?= (int) $d['message_count'] ?></td>
                <td class="small"><?= e(fmt_datetime($d['created_at'])) ?></td>
                <td><?= $d['status'] === 'open' ? status_badge('dispute_open') : e(ucfirst($d['resolution'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$disputes): ?>
            <tr><td colspan="8" class="muted center">No disputes.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
