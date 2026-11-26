<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer');

if (is_post()) {
    csrf_check();
    $listing = find_listing((int) input('listing_id'));
    $err = $listing ? set_listing_featured($listing, $me, input('action') === 'feature') : 'Listing not found.';
    flash($err ? 'error' : 'success', $err ?: (input('action') === 'feature' ? 'Listing featured at the top of the marketplace.' : 'Listing no longer featured.'));
    redirect('/my_listings.php');
}
$plan = active_plan((int) $me['id']);
$canFeature = $plan && (int) $plan['featured_listings'] > 0;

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
<?php if (!$canFeature): ?>
    <p class="muted small">Want more buyers to see your produce? <a href="<?= e(url('/plans.php')) ?>">Co-op Pro</a> lets you feature listings at the top of the marketplace.</p>
<?php endif; ?>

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
                    <td>
                        <a class="btn btn-small btn-outline" href="<?= e(url('/listing_edit.php', ['id' => $l['id']])) ?>">Edit</a>
                        <?php $isFeatured = $l['featured_until'] && strtotime($l['featured_until']) > time(); ?>
                        <?php if ($canFeature && $l['status'] === 'active' || $isFeatured): ?>
                            <form method="post" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="listing_id" value="<?= e($l['id']) ?>">
                                <button class="btn btn-small <?= $isFeatured ? '' : 'btn-outline' ?>" name="action" value="<?= $isFeatured ? 'unfeature' : 'feature' ?>"><?= $isFeatured ? '★ Featured' : '☆ Feature' ?></button>
                            </form>
                        <?php endif; ?>
                    </td>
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
