<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');
$pdo = db();

if (is_post()) {
    csrf_check();
    if (input('action') === 'auto_confirm') {
        $n = auto_confirm_due_orders();
        flash('success', "Auto-confirm ran: $n order(s) settled.");
    }
    redirect('/admin/index.php');
}

$users = $pdo->query('SELECT role, COUNT(*) AS n FROM users GROUP BY role')->fetchAll(PDO::FETCH_KEY_PAIR);

$ops = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM listings WHERE status = 'active') AS active_listings,
        (SELECT COUNT(*) FROM negotiations WHERE status = 'open') AS open_negs,
        (SELECT COUNT(*) FROM orders WHERE status IN ('agreed','paid','in_transit','delivered','disputed')) AS active_orders,
        (SELECT COUNT(*) FROM disputes WHERE status = 'open') AS open_disputes,
        (SELECT COUNT(*) FROM orders WHERE status = 'delivered' AND auto_confirm_at <= NOW()) AS due_auto_confirm"
)->fetch();

// Every money figure below comes from payment records, not from order statuses.
$money = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN p.purpose = 'order' AND p.status IN ('held','released','split') THEN o.total_amount END), 0) AS gmv,
        COALESCE(SUM(CASE WHEN p.purpose = 'transport' AND p.status = 'released' THEN p.fee_amount END), 0) AS transport_revenue,
        COALESCE(SUM(CASE WHEN p.status = 'held' THEN p.amount END), 0) AS in_escrow,
        COALESCE(SUM(p.released_amount), 0) AS released,
        COALESCE(SUM(p.refunded_amount), 0) AS refunded,
        COALESCE(SUM(CASE WHEN p.purpose = 'order' AND p.status IN ('released','split') THEN p.fee_amount END), 0) AS fee_revenue,
        COUNT(CASE WHEN p.purpose = 'order' AND p.status IN ('held','released','refunded','split') THEN 1 END) AS paid_orders
     FROM payments p JOIN orders o ON o.id = p.order_id"
)->fetch();

// Pilot metrics from the roadmap: repeat transactions and dispute rate.
$repeat = $pdo->query(
    "SELECT COUNT(*) AS buyers, COALESCE(SUM(n >= 2), 0) AS repeaters
     FROM (SELECT o.buyer_id, COUNT(*) AS n FROM orders o JOIN payments p ON p.order_id = o.id
           WHERE p.purpose = 'order' AND p.status IN ('held','released','split') GROUP BY o.buyer_id) t"
)->fetch();
$repeatRate  = $repeat['buyers'] ? round(100 * $repeat['repeaters'] / $repeat['buyers']) . '%' : '—';
$disputed    = (int) $pdo->query('SELECT COUNT(DISTINCT order_id) FROM disputes')->fetchColumn();
$disputeRate = (int) $money['paid_orders'] ? round(100 * $disputed / (int) $money['paid_orders'], 1) . '%' : '—';
$avgRating   = $pdo->query('SELECT ROUND(AVG(score), 1) FROM ratings')->fetchColumn();

$recent = $pdo->query(
    "SELECT o.id, o.status, o.total_amount, o.updated_at, l.title
     FROM orders o JOIN listings l ON l.id = o.listing_id ORDER BY o.updated_at DESC LIMIT 8"
)->fetchAll();

$pageTitle = 'Admin';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<h2>Money (from payment records)</h2>
<div class="stat-grid">
    <div class="stat-card"><span>GMV (paid orders, goods value)</span><strong><?= e(money($money['gmv'])) ?></strong></div>
    <div class="stat-card"><span>Held until delivery</span><strong><?= e(money($money['in_escrow'])) ?></strong></div>
    <div class="stat-card"><span>Released to sellers (incl. pending payout)</span><strong><?= e(money($money['released'])) ?></strong></div>
    <div class="stat-card"><span>Refunded to buyers</span><strong><?= e(money($money['refunded'])) ?></strong></div>
    <?php $pendingPayout = db()->query("SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS t FROM payouts WHERE status IN ('pending','failed')")->fetch(); ?>
    <a class="stat-card <?= (int) $pendingPayout['n'] ? 'stat-alert' : '' ?>" href="<?= e(url('/admin/payouts.php')) ?>"><span>Payouts to send (<?= (int) $pendingPayout['n'] ?>)</span><strong><?= e(money($pendingPayout['t'])) ?></strong></a>
    <div class="stat-card"><span>Platform fee revenue</span><strong><?= e(money($money['fee_revenue'])) ?></strong></div>
    <div class="stat-card"><span>Transport margin revenue</span><strong><?= e(money($money['transport_revenue'])) ?></strong></div>
</div>

<?php
$rev = db()->query(
    "SELECT
        (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE purpose = 'subscription' AND status = 'released') AS subscriptions_total,
        (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE purpose = 'subscription' AND status = 'released' AND closed_at >= NOW() - INTERVAL 30 DAY) AS subscriptions_30d,
        (SELECT COUNT(DISTINCT user_id) FROM subscriptions WHERE status = 'active' AND starts_at <= NOW() AND ends_at > NOW()) AS subscribers,
        (SELECT COALESCE(SUM(commission), 0) FROM referrals) AS commissions,
        (SELECT COUNT(*) FROM referrals WHERE kind = 'finance_application') AS applications,
        (SELECT COUNT(*) FROM referrals WHERE kind = 'supplier_click' AND created_at >= NOW() - INTERVAL 30 DAY) AS clicks_30d,
        (SELECT COUNT(*) FROM articles WHERE sponsor_partner_id IS NOT NULL AND status = 'published') AS sponsored"
)->fetch();
$totalRevenue = (float) $money['fee_revenue'] + (float) $money['transport_revenue'] + (float) $rev['subscriptions_total'] + (float) $rev['commissions'];
?>
<h2>Revenue</h2>
<div class="stat-grid">
    <div class="stat-card"><span>Total revenue (all lines)</span><strong><?= e(money($totalRevenue)) ?></strong></div>
    <div class="stat-card"><span>Buyer fees</span><strong><?= e(money($money['fee_revenue'])) ?></strong></div>
    <div class="stat-card"><span>Transport margin</span><strong><?= e(money($money['transport_revenue'])) ?></strong></div>
    <div class="stat-card"><span>Plans (<?= (int) $rev['subscribers'] ?> active subscribers)</span><strong><?= e(money($rev['subscriptions_total'])) ?></strong><span class="small">last 30 days <?= e(money($rev['subscriptions_30d'])) ?></span></div>
    <a class="stat-card" href="<?= e(url('/admin/referrals.php')) ?>"><span>Referral fees (<?= (int) $rev['applications'] ?> finance applications)</span><strong><?= e(money($rev['commissions'])) ?></strong><span class="small"><?= (int) $rev['clicks_30d'] ?> supplier clicks in 30 days</span></a>
    <div class="stat-card"><span>Sponsored articles</span><strong><?= (int) $rev['sponsored'] ?></strong></div>
</div>

<h2>Pilot metrics</h2>
<div class="stat-grid">
    <div class="stat-card"><span>Repeat buyer rate</span><strong><?= e($repeatRate) ?></strong></div>
    <div class="stat-card"><span>Dispute rate (of paid orders)</span><strong><?= e($disputeRate) ?></strong></div>
    <div class="stat-card"><span>Average rating</span><strong><?= $avgRating !== null && $avgRating !== false ? '★ ' . e($avgRating) : '—' ?></strong></div>
    <div class="stat-card"><span>Paid orders</span><strong><?= e(number_format((int) $money['paid_orders'])) ?></strong></div>
</div>

<h2>Operations</h2>
<div class="stat-grid">
    <?php $jobStats = db()->query("SELECT SUM(status = 'open') AS open_jobs, SUM(status IN ('assigned','picked_up','delivered')) AS active_jobs, SUM(status = 'completed') AS done FROM delivery_jobs")->fetch(); ?>
    <a class="stat-card" href="<?= e(url('/admin/deliveries.php')) ?>"><span>Delivery jobs: open / active / done</span><strong><?= (int) $jobStats['open_jobs'] ?> / <?= (int) $jobStats['active_jobs'] ?> / <?= (int) $jobStats['done'] ?></strong></a>
    <div class="stat-card"><span>Farmers / buyers / transporters</span><strong><?= (int) ($users['farmer'] ?? 0) ?> / <?= (int) ($users['buyer'] ?? 0) ?> / <?= (int) ($users['transporter'] ?? 0) ?></strong></div>
    <div class="stat-card"><span>Active listings</span><strong><?= e(number_format((int) $ops['active_listings'])) ?></strong></div>
    <div class="stat-card"><span>Open negotiations</span><strong><?= e(number_format((int) $ops['open_negs'])) ?></strong></div>
    <div class="stat-card"><span>Orders in progress</span><strong><?= e(number_format((int) $ops['active_orders'])) ?></strong></div>
    <a class="stat-card <?= (int) $ops['open_disputes'] ? 'stat-alert' : '' ?>" href="<?= e(url('/admin/disputes.php')) ?>"><span>Open disputes</span><strong><?= e(number_format((int) $ops['open_disputes'])) ?></strong></a>
    <div class="stat-card <?= (int) $ops['due_auto_confirm'] ? 'stat-alert' : '' ?>">
        <span>Due for auto-confirm</span><strong><?= e(number_format((int) $ops['due_auto_confirm'])) ?></strong>
        <form method="post">
            <?= csrf_field() ?>
            <button class="btn btn-small btn-outline" name="action" value="auto_confirm" type="submit">Run now</button>
        </form>
    </div>
</div>
<?php $aiStatus = ai_health(); $aiCount = db()->query("SELECT kind, COUNT(*) FROM ai_assessments GROUP BY kind")->fetchAll(PDO::FETCH_KEY_PAIR); ?>
<div class="stat-grid">
    <div class="stat-card <?= $aiStatus ? '' : 'stat-alert' ?>"><span>AI service</span><strong><?= $aiStatus ? e($aiStatus['backend'] === 'claude' ? 'AI vision (' . $aiStatus['model'] . ')' : 'Offline colour checks') : 'Not running' ?></strong></div>
    <div class="stat-card"><span>Photo grades: listings / deliveries / disputes</span><strong><?= (int) ($aiCount['listing'] ?? 0) ?> / <?= (int) ($aiCount['delivery'] ?? 0) ?> / <?= (int) ($aiCount['dispute'] ?? 0) ?></strong></div>
    <div class="stat-card"><span>Crop doctor checks</span><strong><?= (int) ($aiCount['diagnosis'] ?? 0) ?></strong></div>
</div>
<p class="muted small">Schedule <code>php cron/auto_confirm.php</code> to run every 15 minutes in production. "Run now" does the same thing on demand.</p>

<section class="card">
    <h2>Recent order activity</h2>
    <?php if ($recent): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Order</th><th>Produce</th><th>Goods value</th><th>Status</th><th>Updated</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $o): ?>
                    <tr>
                        <td><a href="<?= e(url('/order.php', ['id' => $o['id']])) ?>">#<?= e($o['id']) ?></a></td>
                        <td><?= e($o['title']) ?></td>
                        <td><?= e(money($o['total_amount'])) ?></td>
                        <td><?= status_badge($o['status']) ?></td>
                        <td class="muted small"><?= e(fmt_datetime($o['updated_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="muted">No orders yet.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
