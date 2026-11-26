<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer');

$stmt = db()->prepare(
    "SELECT l.*, c.name AS crop_name,
            (SELECT COUNT(*) FROM negotiations n WHERE n.listing_id = l.id AND n.status = 'open') AS open_offers,
            (SELECT COUNT(*) FROM orders o WHERE o.listing_id = l.id AND o.status <> 'cancelled') AS order_count
     FROM listings l JOIN crops c ON c.id = l.crop_id
     WHERE l.seller_id = ? ORDER BY l.created_at DESC"
);
$stmt->execute([$me['id']]);
$listings = $stmt->fetchAll();

$pageTitle = 'My listings';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <h1>My listings</h1>
    <a class="btn" href="<?= e(url('/listing_edit.php')) ?>">+ New listing</a>
</div>

<?php if ($listings): ?>
    <div class="table-wrap card">
        <table>
            <thead>
            <tr><th>Listing</th><th>Price</th><th>Available</th><th>Open offers</th><th>Orders</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($listings as $l): ?>
                <tr>
                    <td><a href="<?= e(url('/listing.php', ['id' => $l['id']])) ?>"><?= e($l['title']) ?></a><br><span class="muted small"><?= e($l['crop_name']) ?> · <?= e(grade_label($l['quality_grade'])) ?></span></td>
                    <td><?= e(money($l['price_per_unit'])) ?> / <?= e($l['unit']) ?></td>
                    <td><?= e(qty($l['quantity_available'])) ?> / <?= e(qty($l['quantity_total'])) ?> <?= e($l['unit']) ?></td>
                    <td><?= (int) $l['open_offers'] ? '<a href="' . e(url('/negotiations.php')) . '">' . (int) $l['open_offers'] . '</a>' : '0' ?></td>
                    <td><?= (int) $l['order_count'] ?></td>
                    <td><?= status_badge($l['status']) ?></td>
                    <td><a class="btn btn-small btn-outline" href="<?= e(url('/listing_edit.php', ['id' => $l['id']])) ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="card empty">
        <p>You haven't listed any produce yet.</p>
        <a class="btn" href="<?= e(url('/listing_edit.php')) ?>">Create your first listing</a>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
