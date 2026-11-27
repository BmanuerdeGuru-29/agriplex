<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
if ($me['role'] === 'admin') {
    redirect('/admin/index.php');
}

$pdo   = db();
$id    = (int) $me['id'];
$cards = [];
$todo  = [];
$active = "'" . implode("','", ORDER_ACTIVE_STATUSES) . "'";

/** Add to-do items for orders matching a condition. */
$addTodos = function (string $where, array $params, callable $label) use ($pdo, &$todo): void {
    $s = $pdo->prepare("SELECT o.id, o.status, o.total_amount, o.platform_fee FROM orders o WHERE $where ORDER BY o.updated_at");
    $s->execute($params);
    foreach ($s->fetchAll() as $o) {
        $todo[] = [$label($o), url('/order.php', ['id' => $o['id']])];
    }
};

if ($me['role'] === 'farmer') {
    $s = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM listings WHERE seller_id = ? AND status = 'active') AS active_listings,
            (SELECT COUNT(*) FROM negotiations WHERE seller_id = ? AND status = 'open') AS open_negs,
            (SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status IN ($active)) AS active_orders,
            (SELECT COALESCE(SUM(p.released_amount), 0) FROM payments p JOIN orders o ON o.id = p.order_id WHERE o.seller_id = ?) AS earned,
            (SELECT COALESCE(SUM(o.total_amount), 0) FROM orders o WHERE o.seller_id = ? AND o.status IN ('paid','in_transit','delivered','disputed')) AS in_escrow"
    );
    $s->execute(array_fill(0, 5, $id));
    $c = $s->fetch();
    $cards = [
        ['Active listings', number_format((int) $c['active_listings']), url('/my_listings.php')],
        ['Open negotiations', number_format((int) $c['open_negs']), url('/negotiations.php')],
        ['Orders in progress', number_format((int) $c['active_orders']), url('/orders.php')],
        ['Paid, awaiting delivery', money($c['in_escrow']), url('/orders.php')],
        ['Received', money($c['earned']), url('/orders.php', ['status' => 'completed'])],
    ];
    $addTodos("o.seller_id = ? AND o.status = 'paid'", [$id], fn ($o) => 'Dispatch order #' . $o['id'] . ' (' . money($o['total_amount']) . ' paid)');
    $addTodos("o.seller_id = ? AND o.status = 'in_transit'", [$id], fn ($o) => 'Mark order #' . $o['id'] . ' as delivered when it arrives');
    $addTodos("o.seller_id = ? AND o.status = 'disputed'", [$id], fn ($o) => 'Respond to the dispute on order #' . $o['id']);
} elseif ($me['role'] === 'buyer') {
    $s = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM negotiations WHERE buyer_id = ? AND status = 'open') AS open_negs,
            (SELECT COUNT(*) FROM orders WHERE buyer_id = ? AND status IN ($active)) AS active_orders,
            (SELECT COUNT(*) FROM orders WHERE buyer_id = ? AND status = 'settled') AS completed,
            (SELECT COALESCE(SUM(amount - refunded_amount), 0) FROM payments p JOIN orders o ON o.id = p.order_id
              WHERE o.buyer_id = ? AND p.status IN ('held','released','split')) AS spent"
    );
    $s->execute(array_fill(0, 4, $id));
    $c = $s->fetch();
    $cards = [
        ['Open negotiations', number_format((int) $c['open_negs']), url('/negotiations.php')],
        ['Orders in progress', number_format((int) $c['active_orders']), url('/orders.php')],
        ['Completed orders', number_format((int) $c['completed']), url('/orders.php', ['status' => 'completed'])],
        ['Total paid', money($c['spent']), url('/orders.php', ['status' => 'all'])],
    ];
    $addTodos("o.buyer_id = ? AND o.status = 'agreed'", [$id], fn ($o) => 'Pay for order #' . $o['id'] . ' (' . money((float) $o['total_amount'] + (float) $o['platform_fee']) . ')');
    $addTodos("o.buyer_id = ? AND o.status IN ('in_transit','delivered')", [$id], fn ($o) => ($o['status'] === 'delivered' ? 'Confirm delivery or raise a dispute: order #' : 'Confirm delivery when order #') . $o['id'] . ($o['status'] === 'delivered' ? '' : ' arrives'));
}

if ($me['role'] === 'agent') {
    $s = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM users WHERE agent_id = ?) AS farmers,
            (SELECT COUNT(*) FROM listings l JOIN users f ON f.id = l.seller_id WHERE f.agent_id = ? AND l.status = 'active') AS listings,
            (SELECT COUNT(*) FROM orders o JOIN users f ON f.id = o.seller_id WHERE f.agent_id = ? AND o.status IN ('agreed','paid','in_transit','delivered','disputed')) AS active_orders,
            (SELECT COALESCE(SUM(p.amount), 0) FROM payouts p JOIN users f ON f.id = p.recipient_id WHERE f.agent_id = ? AND p.type = 'seller_payout') AS paid_to_farmers"
    );
    $s->execute(array_fill(0, 4, $id));
    $c = $s->fetch();
    $cards = [
        ['Farmers registered', number_format((int) $c['farmers']), url('/agent/farmers.php')],
        ['Active listings', number_format((int) $c['listings']), url('/agent/farmers.php')],
        ['Orders in progress', number_format((int) $c['active_orders']), url('/agent/farmers.php')],
        ['Paid to your farmers', money($c['paid_to_farmers']), url('/agent/farmers.php')],
    ];
    $s = $pdo->prepare(
        "SELECT f.name,
            (SELECT COUNT(*) FROM negotiations n JOIN negotiation_offers lo ON lo.id = (SELECT MAX(id) FROM negotiation_offers WHERE negotiation_id = n.id)
              WHERE n.seller_id = f.id AND n.status = 'open' AND lo.from_user_id <> f.id) AS offers,
            (SELECT COUNT(*) FROM orders o WHERE o.seller_id = f.id AND o.status = 'paid') AS dispatch
         FROM users f WHERE f.agent_id = ? HAVING offers > 0 OR dispatch > 0"
    );
    $s->execute([$id]);
    foreach ($s->fetchAll() as $f) {
        $todo[] = [$f['name'] . ': ' . ($f['offers'] ? $f['offers'] . ' offer(s) to answer ' : '') . ($f['dispatch'] ? $f['dispatch'] . ' order(s) to dispatch' : ''), url('/agent/farmers.php')];
    }
}

if ($me['role'] === 'transporter') {
    $profile = transporter_profile($id);
    $openMatching = 0;
    if ($profile) {
        $marks = implode(',', array_fill(0, count($profile['provinces']), '?'));
        $s = $pdo->prepare("SELECT COUNT(*) FROM delivery_jobs WHERE status = 'open' AND (pickup_province IN ($marks) OR dropoff_province IN ($marks))");
        $s->execute(array_merge($profile['provinces'], $profile['provinces']));
        $openMatching = (int) $s->fetchColumn();
    }
    $s = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM delivery_bids WHERE transporter_id = ? AND status = 'active') AS active_bids,
            (SELECT COUNT(*) FROM delivery_jobs WHERE transporter_id = ? AND status IN ('assigned','picked_up','delivered')) AS active_trips,
            (SELECT COUNT(*) FROM delivery_jobs WHERE transporter_id = ? AND status = 'completed') AS completed,
            (SELECT COALESCE(SUM(amount), 0) FROM payouts WHERE recipient_id = ? AND type = 'transporter_payout') AS earned"
    );
    $s->execute(array_fill(0, 4, $id));
    $c = $s->fetch();
    $cards = [
        ['Open jobs in your provinces', number_format($openMatching), url('/jobs.php')],
        ['Active bids', number_format((int) $c['active_bids']), url('/jobs.php')],
        ['Trips in progress', number_format((int) $c['active_trips']), url('/jobs.php')],
        ['Completed trips', number_format((int) $c['completed']), url('/jobs.php')],
        ['Earned', money($c['earned']), url('/jobs.php')],
    ];
    if (!$profile) {
        $todo[] = ['Add your vehicle and the provinces you serve', url('/profile.php')];
    }
    if (empty($me['payout_method'])) {
        $todo[] = ['Add your EcoCash, OneMoney or bank details so you can be paid', url('/profile.php')];
    }
    $s = $pdo->prepare("SELECT id, status, cargo FROM delivery_jobs WHERE transporter_id = ? AND status IN ('assigned','picked_up') ORDER BY pickup_date");
    $s->execute([$id]);
    foreach ($s->fetchAll() as $j) {
        $todo[] = [($j['status'] === 'assigned' ? 'Collect: ' : 'Deliver: ') . $j['cargo'] . ' (job #' . $j['id'] . ')', url('/job.php', ['id' => $j['id']])];
    }
}

if ($me['role'] === 'buyer') {
    $s = $pdo->prepare(
        "SELECT j.id, j.status, (SELECT COUNT(*) FROM delivery_bids b WHERE b.job_id = j.id AND b.status = 'active') AS bids
         FROM delivery_jobs j WHERE j.posted_by = ? AND j.status IN ('open','awaiting_payment')"
    );
    $s->execute([$id]);
    foreach ($s->fetchAll() as $j) {
        if ($j['status'] === 'awaiting_payment') {
            $todo[] = ['Pay the transport fee for delivery job #' . $j['id'], url('/job.php', ['id' => $j['id']])];
        } elseif ((int) $j['bids']) {
            $todo[] = ['Review ' . $j['bids'] . ' transport bid' . ((int) $j['bids'] === 1 ? '' : 's') . ' on job #' . $j['id'], url('/job.php', ['id' => $j['id']])];
        }
    }
    $s = $pdo->prepare(
        "SELECT j.id FROM delivery_jobs j WHERE j.posted_by = ? AND j.status = 'completed'
         AND NOT EXISTS (SELECT 1 FROM ratings r WHERE r.order_id = j.order_id AND r.rater_id = ? AND r.ratee_id = j.transporter_id)"
    );
    $s->execute([$id, $id]);
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $jid) {
        $todo[] = ['Rate the transporter on delivery job #' . $jid, url('/job.php', ['id' => $jid])];
    }
}

if ($me['role'] === 'farmer' && empty($me['payout_method'])) {
    array_unshift($todo, ['Add your EcoCash, OneMoney or bank details so you can be paid', url('/profile.php')]);
}

if (in_array($me['role'], ['farmer', 'buyer'], true)) {
    // Offers waiting for this user's reply
    $col = $me['role'] === 'buyer' ? 'n.buyer_id' : 'n.seller_id';
    $s = $pdo->prepare(
        "SELECT n.id, l.title FROM negotiations n
         JOIN listings l ON l.id = n.listing_id
         JOIN negotiation_offers lo ON lo.id = (SELECT MAX(id) FROM negotiation_offers WHERE negotiation_id = n.id)
         WHERE $col = ? AND n.status = 'open' AND lo.from_user_id <> ?
         ORDER BY n.updated_at"
    );
    $s->execute([$id, $id]);
    foreach ($s->fetchAll() as $n) {
        $todo[] = ['Respond to offer on "' . $n['title'] . '"', url('/negotiation.php', ['id' => $n['id']])];
    }

    // Completed orders not yet rated
    $partyCol = $me['role'] === 'buyer' ? 'o.buyer_id' : 'o.seller_id';
    $addTodos(
        "$partyCol = ? AND o.status IN ('settled','refunded') AND NOT EXISTS (SELECT 1 FROM ratings r WHERE r.order_id = o.id AND r.rater_id = ?)",
        [$id, $id],
        fn ($o) => 'Rate the ' . ($me['role'] === 'buyer' ? 'seller' : 'buyer') . ' on order #' . $o['id']
    );
}

$pageTitle = 'Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head welcome">
    <div>
        <h1><?= e(t('dash.hello', ['name' => $me['name']])) ?></h1>
        <p class="muted"><?= e($me['organization'] ?: (ROLES[$me['role']] ?? 'Field agent')) ?> · <?= e($me['district']) ?>, <?= e($me['state']) ?></p>
        <p class="small"><?= reputation_html($id) ?>
            <?php if (in_array($me['role'], ['farmer', 'buyer'], true)): ?>
                <?php $myPlan = active_plan($id); ?>
                · <?= $myPlan ? '<span class="badge badge-plan">' . e($myPlan['name']) . '</span>' : '<a href="' . e(url('/plans.php')) . '">Upgrade</a>' ?>
                · <a href="<?= e(url('/finance.php')) ?>">Finance</a>
            <?php endif; ?>
        </p>
    </div>
    <?php if ($me['role'] === 'agent'): ?>
        <a class="btn btn-accent" href="<?= e(url('/agent/farmers.php')) ?>">Register a farmer</a>
    <?php elseif ($me['role'] === 'transporter'): ?>
        <a class="btn btn-accent" href="<?= e(url('/jobs.php')) ?>">Find jobs</a>
    <?php elseif ($me['role'] === 'farmer'): ?>
        <a class="btn btn-accent" href="<?= e(url('/listing_edit.php')) ?>">+ New listing</a>
    <?php elseif ($me['role'] === 'buyer'): ?>
        <a class="btn btn-accent" href="<?= e(url('/listings.php')) ?>">Browse produce</a>
    <?php endif; ?>
</div>

    <div class="stat-grid">
        <?php foreach ($cards as [$label, $value, $href]): ?>
            <a class="stat-card" href="<?= e($href) ?>"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></a>
        <?php endforeach; ?>
    </div>

    <section class="card">
        <h2><?= e(t('dash.attention')) ?></h2>
        <?php if ($todo): ?>
            <ul class="todo-list">
                <?php foreach ($todo as [$label, $href]): ?>
                    <li><a href="<?= e($href) ?>"><?= e($label) ?> →</a></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted"><?= e(t('dash.caught_up')) ?></p>
        <?php endif; ?>
    </section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
