<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('transporter', 'buyer', 'farmer');
$pdo = db();

if ($me['role'] === 'transporter') {
    $profile  = transporter_profile((int) $me['id']);
    $province = query('province', 'mine');

    $where = ["j.status = 'open'"];
    $params = [];
    if ($province === 'mine' && $profile) {
        $marks = implode(',', array_fill(0, count($profile['provinces']), '?'));
        $where[] = "(j.pickup_province IN ($marks) OR j.dropoff_province IN ($marks))";
        $params = array_merge($profile['provinces'], $profile['provinces']);
    } elseif (in_array($province, ZW_PROVINCES, true)) {
        $where[] = '(j.pickup_province = ? OR j.dropoff_province = ?)';
        array_push($params, $province, $province);
    }
    $s = $pdo->prepare(
        'SELECT j.*, (SELECT COUNT(*) FROM delivery_bids b WHERE b.job_id = j.id AND b.status = "active") AS bid_count,
                (SELECT amount FROM delivery_bids b WHERE b.job_id = j.id AND b.transporter_id = ? AND b.status = "active") AS my_bid
         FROM delivery_jobs j WHERE ' . implode(' AND ', $where) . ' ORDER BY j.pickup_date, j.created_at LIMIT 100'
    );
    $s->execute(array_merge([$me['id']], $params));
    $openJobs = $s->fetchAll();

    $s = $pdo->prepare(
        "SELECT j.* FROM delivery_jobs j WHERE j.transporter_id = ? AND j.status IN ('awaiting_payment','assigned','picked_up','delivered')
         ORDER BY FIELD(j.status, 'assigned', 'picked_up', 'delivered', 'awaiting_payment'), j.pickup_date"
    );
    $s->execute([$me['id']]);
    $myJobs = $s->fetchAll();

    $s = $pdo->prepare(
        "SELECT j.*, b.amount AS bid_amount, b.status AS bid_status FROM delivery_bids b JOIN delivery_jobs j ON j.id = b.job_id
         WHERE b.transporter_id = ? AND (j.status IN ('completed') OR b.status IN ('rejected','withdrawn')) ORDER BY j.updated_at DESC LIMIT 20"
    );
    $s->execute([$me['id']]);
    $history = $s->fetchAll();
} else {
    $col = $me['role'] === 'buyer' ? 'o.buyer_id' : 'o.seller_id';
    $s = $pdo->prepare(
        "SELECT j.*, t.name AS transporter_name, (SELECT COUNT(*) FROM delivery_bids b WHERE b.job_id = j.id AND b.status = 'active') AS bid_count
         FROM delivery_jobs j JOIN orders o ON o.id = j.order_id LEFT JOIN users t ON t.id = j.transporter_id
         WHERE $col = ? ORDER BY j.updated_at DESC LIMIT 100"
    );
    $s->execute([$me['id']]);
    $partyJobs = $s->fetchAll();
}

$pageTitle = $me['role'] === 'transporter' ? 'Transport jobs' : 'Deliveries';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><h1><?= e($pageTitle) ?></h1></div>

<?php if ($me['role'] === 'transporter'): ?>
    <?php if (!$profile): ?>
        <div class="flash flash-info">Add your vehicle and the provinces you serve on your <a href="<?= e(url('/profile.php')) ?>">profile</a> to start bidding.</div>
    <?php endif; ?>

    <?php if ($myJobs): ?>
        <section class="card">
            <h2>Your trips</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Job</th><th>Route</th><th>Load</th><th>Pickup date</th><th>You receive</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($myJobs as $j): ?>
                        <tr class="<?= in_array($j['status'], ['assigned', 'picked_up'], true) ? 'highlight' : '' ?>">
                            <td><a href="<?= e(url('/job.php', ['id' => $j['id']])) ?>">#<?= e($j['id']) ?></a></td>
                            <td><?= e($j['pickup_district']) ?> → <?= e($j['dropoff_province']) ?></td>
                            <td><?= e($j['cargo']) ?></td>
                            <td><?= e(fmt_date($j['pickup_date'])) ?></td>
                            <td><?= e(money($j['transport_fee'])) ?></td>
                            <td><?= status_badge('job_' . $j['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <section class="card">
        <div class="section-head">
            <h2>Open jobs</h2>
            <form method="get" class="toolbar">
                <select name="province" onchange="this.form.submit()">
                    <option value="mine" <?= $province === 'mine' ? 'selected' : '' ?>>My provinces</option>
                    <option value="all" <?= $province === 'all' ? 'selected' : '' ?>>All provinces</option>
                    <?php foreach (ZW_PROVINCES as $p): ?>
                        <option value="<?= e($p) ?>" <?= $province === $p ? 'selected' : '' ?>><?= e($p) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-small">Filter</button></noscript>
            </form>
        </div>
        <?php if ($openJobs): ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Job</th><th>Pickup</th><th>Drop-off</th><th>Load</th><th>Pickup date</th><th>Bids</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($openJobs as $j): ?>
                        <tr>
                            <td><a href="<?= e(url('/job.php', ['id' => $j['id']])) ?>">#<?= e($j['id']) ?></a></td>
                            <td><?= e($j['pickup_district']) ?>, <?= e($j['pickup_province']) ?></td>
                            <td><?= e($j['dropoff_province']) ?></td>
                            <td><?= e($j['cargo']) ?><br><span class="muted small">~<?= e(number_format((int) $j['weight_kg'])) ?> kg<?= $j['needs_refrigeration'] ? ' · refrigerated' : '' ?></span></td>
                            <td><?= e(fmt_date($j['pickup_date'])) ?></td>
                            <td><?= (int) $j['bid_count'] ?><?= $j['my_bid'] !== null ? '<br><span class="small">yours: ' . e(money($j['my_bid'])) . '</span>' : '' ?></td>
                            <td><a class="btn btn-small btn-outline" href="<?= e(url('/job.php', ['id' => $j['id']])) ?>"><?= $j['my_bid'] !== null ? 'Update bid' : 'Bid' ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="muted">No open jobs<?= $province === 'mine' ? ' in your provinces' : '' ?> right now.</p>
        <?php endif; ?>
    </section>

    <?php if ($history): ?>
        <section class="card">
            <h2>History</h2>
            <ul class="todo-list">
                <?php foreach ($history as $h): ?>
                    <li><a href="<?= e(url('/job.php', ['id' => $h['id']])) ?>">Job #<?= e($h['id']) ?></a> · <?= e($h['cargo']) ?> · bid <?= e(money($h['bid_amount'])) ?> · <?= status_badge($h['status'] === 'completed' && (int) $h['transporter_id'] === (int) $me['id'] ? 'job_completed' : 'bid_' . $h['bid_status']) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
<?php else: ?>
    <?php if ($partyJobs): ?>
        <div class="table-wrap card">
            <table>
                <thead><tr><th>Job</th><th>Order</th><th>Load</th><th>Route</th><th>Transporter</th><th>Bids</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($partyJobs as $j): ?>
                    <tr class="<?= $me['role'] === 'buyer' && in_array($j['status'], ['open', 'awaiting_payment'], true) && ($j['status'] === 'awaiting_payment' || (int) $j['bid_count']) ? 'highlight' : '' ?>">
                        <td><a href="<?= e(url('/job.php', ['id' => $j['id']])) ?>">#<?= e($j['id']) ?></a></td>
                        <td><a href="<?= e(url('/order.php', ['id' => $j['order_id']])) ?>">#<?= e($j['order_id']) ?></a></td>
                        <td><?= e($j['cargo']) ?></td>
                        <td><?= e($j['pickup_district']) ?> → <?= e($j['dropoff_province']) ?></td>
                        <td><?= e($j['transporter_name'] ?: '—') ?></td>
                        <td><?= (int) $j['bid_count'] ?></td>
                        <td><?= status_badge('job_' . $j['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="card empty"><p>No deliveries yet. Buyers can request Agriplex transport from a paid order.</p></div>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
