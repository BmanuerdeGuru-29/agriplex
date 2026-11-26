<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');

$status = query('status');
$valid = ['open', 'awaiting_payment', 'assigned', 'picked_up', 'delivered', 'completed', 'cancelled'];
$where = in_array($status, $valid, true) ? 'j.status = ?' : '1 = 1';
$stmt = db()->prepare(
    "SELECT j.*, t.name AS transporter_name, b.name AS buyer_name,
            (SELECT COUNT(*) FROM delivery_bids x WHERE x.job_id = j.id AND x.status = 'active') AS bid_count
     FROM delivery_jobs j
     JOIN orders o ON o.id = j.order_id
     JOIN users b ON b.id = o.buyer_id
     LEFT JOIN users t ON t.id = j.transporter_id
     WHERE $where ORDER BY j.updated_at DESC LIMIT 200"
);
$stmt->execute(in_array($status, $valid, true) ? [$status] : []);
$jobs = $stmt->fetchAll();

$pageTitle = 'Admin · Deliveries';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<form method="get" class="toolbar">
    <select name="status">
        <option value="">All jobs</option>
        <?php foreach ($valid as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Filter</button>
</form>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Job</th><th>Order</th><th>Route</th><th>Load</th><th>Buyer</th><th>Transporter</th><th>Fee + margin</th><th>Bids</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($jobs as $j): ?>
            <tr>
                <td><a href="<?= e(url('/job.php', ['id' => $j['id']])) ?>">#<?= e($j['id']) ?></a><br><span class="muted small"><?= e(fmt_date($j['pickup_date'])) ?></span></td>
                <td><a href="<?= e(url('/order.php', ['id' => $j['order_id']])) ?>">#<?= e($j['order_id']) ?></a></td>
                <td><?= e($j['pickup_district']) ?> → <?= e($j['dropoff_province']) ?></td>
                <td class="small"><?= e($j['cargo']) ?><br>~<?= e(number_format((int) $j['weight_kg'])) ?> kg</td>
                <td><?= e($j['buyer_name']) ?></td>
                <td><?= e($j['transporter_name'] ?: '—') ?></td>
                <td><?= $j['transport_fee'] !== null ? e(money($j['transport_fee'])) . ' + ' . e(money($j['platform_margin'])) : '—' ?></td>
                <td><?= (int) $j['bid_count'] ?></td>
                <td><?= status_badge('job_' . $j['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$jobs): ?>
            <tr><td colspan="9" class="muted center">No delivery jobs.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
