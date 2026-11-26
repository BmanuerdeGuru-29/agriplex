<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');

if (is_post()) {
    csrf_check();
    $id     = (int) input('listing_id');
    $status = input('status');
    if ($status === 'closed') {
        db()->prepare("UPDATE listings SET status = 'closed' WHERE id = ?")->execute([$id]);
        db()->prepare("UPDATE negotiations SET status = 'cancelled' WHERE listing_id = ? AND status = 'open'")->execute([$id]);
        flash('success', 'Listing closed and its open negotiations cancelled.');
    } elseif ($status === 'active') {
        db()->prepare("UPDATE listings SET status = IF(quantity_available > 0, 'active', 'sold_out') WHERE id = ?")->execute([$id]);
        flash('success', 'Listing reopened.');
    }
    redirect('/admin/listings.php', array_filter(['status' => query('status')]));
}

$status = query('status');
$where  = '1 = 1';
$params = [];
if (in_array($status, ['active', 'paused', 'sold_out', 'closed'], true)) {
    $where = 'l.status = ?';
    $params[] = $status;
}
$stmt = db()->prepare(
    "SELECT l.*, c.name AS crop_name, u.name AS seller_name, u.organization AS seller_org
     FROM listings l JOIN crops c ON c.id = l.crop_id JOIN users u ON u.id = l.seller_id
     WHERE $where ORDER BY l.created_at DESC LIMIT 200"
);
$stmt->execute($params);
$listings = $stmt->fetchAll();

$pageTitle = 'Admin · Listings';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<form method="get" class="toolbar">
    <select name="status">
        <option value="">All statuses</option>
        <?php foreach (['active', 'paused', 'sold_out', 'closed'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Filter</button>
</form>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Listing</th><th>Seller</th><th>Price</th><th>Available</th><th>Location</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($listings as $l): ?>
            <tr>
                <td><a href="<?= e(url('/listing.php', ['id' => $l['id']])) ?>"><?= e($l['title']) ?></a><br><span class="muted small"><?= e($l['crop_name']) ?> · <?= e(fmt_date($l['created_at'])) ?></span></td>
                <td><?= e($l['seller_org'] ?: $l['seller_name']) ?></td>
                <td><?= e(money($l['price_per_unit'])) ?> / <?= e($l['unit']) ?></td>
                <td><?= e(qty($l['quantity_available'])) ?> <?= e($l['unit']) ?></td>
                <td><?= e($l['district']) ?>, <?= e($l['state']) ?></td>
                <td><?= status_badge($l['status']) ?></td>
                <td>
                    <form method="post" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="listing_id" value="<?= e($l['id']) ?>">
                        <?php if ($l['status'] !== 'closed'): ?>
                            <button class="btn btn-small btn-danger-outline" name="status" value="closed" data-confirm="Close this listing and cancel its open negotiations?">Close</button>
                        <?php else: ?>
                            <button class="btn btn-small btn-outline" name="status" value="active">Reopen</button>
                        <?php endif; ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
