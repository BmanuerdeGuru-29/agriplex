<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer', 'buyer');
$status = query('status', 'open');
$validStatuses = ['open', 'accepted', 'rejected', 'cancelled', 'all'];
if (!in_array($status, $validStatuses, true)) {
    $status = 'open';
}

$col = $me['role'] === 'buyer' ? 'n.buyer_id' : 'n.seller_id';
$sql = "SELECT n.*, l.title AS listing_title, l.unit,
               cp.name AS counterparty, cp.organization AS counterparty_org,
               lo.price_per_unit, lo.quantity, lo.from_user_id AS last_from
        FROM negotiations n
        JOIN listings l ON l.id = n.listing_id
        JOIN users cp ON cp.id = " . ($me['role'] === 'buyer' ? 'n.seller_id' : 'n.buyer_id') . "
        JOIN negotiation_offers lo ON lo.id = (SELECT MAX(id) FROM negotiation_offers WHERE negotiation_id = n.id)
        WHERE $col = ?" . ($status !== 'all' ? ' AND n.status = ?' : '') . '
        ORDER BY n.updated_at DESC';
$stmt = db()->prepare($sql);
$stmt->execute($status !== 'all' ? [$me['id'], $status] : [$me['id']]);
$rows = $stmt->fetchAll();

$pageTitle = 'Negotiations';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <h1>Negotiations</h1>
</div>
<nav class="tabs">
    <?php foreach ($validStatuses as $s): ?>
        <a class="<?= $status === $s ? 'active' : '' ?>" href="<?= e(url('/negotiations.php', ['status' => $s])) ?>"><?= e(ucfirst($s)) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($rows): ?>
    <div class="table-wrap card">
        <table>
            <thead><tr><th>Listing</th><th><?= $me['role'] === 'buyer' ? 'Seller' : 'Buyer' ?></th><th>Latest offer</th><th>Status</th><th>Updated</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php $yourTurn = $r['status'] === 'open' && (int) $r['last_from'] !== (int) $me['id']; ?>
                <tr class="<?= $yourTurn ? 'highlight' : '' ?>">
                    <td><a href="<?= e(url('/negotiation.php', ['id' => $r['id']])) ?>"><?= e($r['listing_title']) ?></a></td>
                    <td><?= e($r['counterparty_org'] ?: $r['counterparty']) ?></td>
                    <td><?= e(qty($r['quantity'])) ?> <?= e($r['unit']) ?> @ <?= e(money($r['price_per_unit'])) ?></td>
                    <td><?= status_badge($r['status']) ?><?= $yourTurn ? ' <span class="badge badge-action">Your turn</span>' : '' ?></td>
                    <td class="muted small"><?= e(fmt_datetime($r['updated_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="card empty">
        <p>No <?= $status === 'all' ? '' : e($status) . ' ' ?>negotiations.</p>
        <?php if ($me['role'] === 'buyer'): ?><a class="btn" href="<?= e(url('/listings.php')) ?>">Browse the marketplace</a><?php endif; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
