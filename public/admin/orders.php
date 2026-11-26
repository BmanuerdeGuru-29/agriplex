<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');

$status = query('status');
$where  = '1 = 1';
$params = [];
if (in_array($status, ORDER_STATUSES, true)) {
    $where = 'o.status = ?';
    $params[] = $status;
}
$stmt = db()->prepare(
    "SELECT o.*, l.title AS listing_title,
            b.name AS buyer_name, b.organization AS buyer_org,
            s.name AS seller_name, s.organization AS seller_org
     FROM orders o
     JOIN listings l ON l.id = o.listing_id
     JOIN users b ON b.id = o.buyer_id
     JOIN users s ON s.id = o.seller_id
     WHERE $where ORDER BY o.updated_at DESC LIMIT 200"
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$pageTitle = 'Admin · Orders';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<form method="get" class="toolbar">
    <select name="status">
        <option value="">All statuses</option>
        <?php foreach (ORDER_STATUSES as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Filter</button>
</form>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Order</th><th>Produce</th><th>Seller</th><th>Buyer</th><th>Total</th><th>Status</th><th>Updated</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): ?>
            <tr class="<?= $o['status'] === 'delivered' ? 'highlight' : '' ?>">
                <td><a href="<?= e(url('/order.php', ['id' => $o['id']])) ?>">#<?= e($o['id']) ?></a></td>
                <td><?= e($o['listing_title']) ?><br><span class="muted small"><?= e(qty($o['quantity'])) ?> <?= e($o['unit']) ?></span></td>
                <td><?= e($o['seller_org'] ?: $o['seller_name']) ?></td>
                <td><?= e($o['buyer_org'] ?: $o['buyer_name']) ?></td>
                <td><?= e(money($o['total_amount'])) ?></td>
                <td><?= status_badge($o['status']) ?></td>
                <td class="muted small"><?= e(fmt_datetime($o['updated_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?>
            <tr><td colspan="7" class="muted center">No orders found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
