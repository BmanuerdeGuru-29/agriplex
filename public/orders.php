<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer', 'buyer');
$status = query('status', 'active');
$filters = [
    'active'    => "o.status IN ('agreed', 'paid', 'in_transit', 'delivered', 'disputed')",
    'completed' => "o.status = 'settled'",
    'cancelled' => "o.status IN ('cancelled', 'refunded')",
    'all'       => '1 = 1',
];
if (!isset($filters[$status])) {
    $status = 'active';
}

$isBuyer = $me['role'] === 'buyer';
$stmt = db()->prepare(
    'SELECT o.*, l.title AS listing_title, cp.name AS counterparty, cp.organization AS counterparty_org
     FROM orders o
     JOIN listings l ON l.id = o.listing_id
     JOIN users cp ON cp.id = ' . ($isBuyer ? 'o.seller_id' : 'o.buyer_id') . '
     WHERE ' . ($isBuyer ? 'o.buyer_id' : 'o.seller_id') . ' = ? AND ' . $filters[$status] . '
     ORDER BY o.updated_at DESC'
);
$stmt->execute([$me['id']]);
$orders = $stmt->fetchAll();

$pageTitle = 'Orders';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1>Orders</h1></div>
<nav class="tabs">
    <?php foreach (array_keys($filters) as $s): ?>
        <a class="<?= $status === $s ? 'active' : '' ?>" href="<?= e(url('/orders.php', ['status' => $s])) ?>"><?= e(ucfirst($s)) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($orders): ?>
    <div class="table-wrap card">
        <table>
            <thead><tr><th>Order</th><th>Produce</th><th><?= $isBuyer ? 'Seller' : 'Buyer' ?></th><th>Quantity</th><th>Total</th><th>Status</th><th>Updated</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <?php $needsMe = (bool) array_diff(allowed_order_actions($o, $me), ['cancelled']); ?>
                <tr class="<?= $needsMe ? 'highlight' : '' ?>">
                    <td><a href="<?= e(url('/order.php', ['id' => $o['id']])) ?>">#<?= e($o['id']) ?></a></td>
                    <td><?= e($o['listing_title']) ?></td>
                    <td><?= e($o['counterparty_org'] ?: $o['counterparty']) ?></td>
                    <td><?= e(qty($o['quantity'])) ?> <?= e($o['unit']) ?></td>
                    <td><?= e(money($o['total_amount'])) ?></td>
                    <td><?= status_badge($o['status']) ?></td>
                    <td class="muted small"><?= e(fmt_datetime($o['updated_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="card empty"><p>No <?= $status === 'all' ? '' : e($status) . ' ' ?>orders yet.</p></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
