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
<div class="page-head">
    <div>
        <h1>Hello, <?= e($me['name']) ?></h1>
        <p class="muted"><?= e($me['organization'] ?: ROLES[$me['role']]) ?> · <?= e($me['district']) ?>, <?= e($me['state']) ?></p>
        <p class="small"><?= reputation_html($id) ?></p>
    </div>
    <?php if ($me['role'] === 'farmer'): ?>
        <a class="btn" href="<?= e(url('/listing_edit.php')) ?>">+ New listing</a>
    <?php elseif ($me['role'] === 'buyer'): ?>
        <a class="btn" href="<?= e(url('/listings.php')) ?>">Browse produce</a>
    <?php endif; ?>
</div>

<?php if ($me['role'] === 'transporter'): ?>
    <div class="card callout">
        <h2>🚚 Transport jobs are coming soon</h2>
        <p>Your transporter account is ready. In the next release you'll be able to see delivery jobs from paid orders, bid on routes and get paid on completed deliveries.</p>
        <p class="muted">Make sure your district and province are correct so we can match you with nearby jobs.</p>
    </div>
<?php else: ?>
    <div class="stat-grid">
        <?php foreach ($cards as [$label, $value, $href]): ?>
            <a class="stat-card" href="<?= e($href) ?>"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></a>
        <?php endforeach; ?>
    </div>

    <section class="card">
        <h2>Needs your attention</h2>
        <?php if ($todo): ?>
            <ul class="todo-list">
                <?php foreach ($todo as [$label, $href]): ?>
                    <li><a href="<?= e($href) ?>"><?= e($label) ?> →</a></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="muted">You're all caught up.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
