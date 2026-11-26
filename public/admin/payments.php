<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');

$status = query('status');
$valid  = ['created', 'held', 'released', 'refunded', 'split', 'failed'];
$where  = in_array($status, $valid, true) ? 'p.status = ?' : '1 = 1';
$stmt = db()->prepare(
    "SELECT p.*, COALESCE(l.title, CONCAT('Subscription #', p.subscription_id)) AS listing_title
     FROM payments p LEFT JOIN orders o ON o.id = p.order_id LEFT JOIN listings l ON l.id = o.listing_id
     WHERE $where ORDER BY p.id DESC LIMIT 200"
);
$stmt->execute(in_array($status, $valid, true) ? [$status] : []);
$payments = $stmt->fetchAll();

$events = db()->query(
    'SELECT e.*, p.order_id FROM payment_events e LEFT JOIN payments p ON p.id = e.payment_id ORDER BY e.id DESC LIMIT 50'
)->fetchAll();

$pageTitle = 'Admin · Payments';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<p class="muted small">Provider: <strong><?= e(config('payments.provider')) ?></strong><?= config('payments.provider') === 'sandbox' ? ' (simulated, no real money)' : '' ?>. These records mirror the payment partner's ledger.</p>

<form method="get" class="toolbar">
    <select name="status">
        <option value="">All payments</option>
        <?php foreach ($valid as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Filter</button>
</form>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Payment</th><th>Order</th><th>Amount</th><th>Fee</th><th>Released</th><th>Refunded</th><th>Status</th><th>Held</th><th>Closed</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $p): ?>
            <tr>
                <td class="small"><?= e($p['provider_ref']) ?></td>
                <td><?php if ($p['order_id']): ?><a href="<?= e(url('/order.php', ['id' => $p['order_id']])) ?>">#<?= e($p['order_id']) ?></a><br><?php endif; ?><span class="muted small"><?= e($p['listing_title']) ?></span></td>
                <td><?= e(money($p['amount'])) ?></td>
                <td><?= e(money($p['fee_amount'])) ?></td>
                <td><?= e(money($p['released_amount'])) ?></td>
                <td><?= e(money($p['refunded_amount'])) ?></td>
                <td><?= status_badge('pay_' . $p['status']) ?></td>
                <td class="small"><?= e(fmt_datetime($p['held_at'])) ?></td>
                <td class="small"><?= e(fmt_datetime($p['closed_at'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$payments): ?>
            <tr><td colspan="9" class="muted center">No payments yet.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<section class="card">
    <h2>Recent payment events</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Time</th><th>Direction</th><th>Type</th><th>Event id</th><th>Order</th><th>Note</th></tr></thead>
            <tbody>
            <?php foreach ($events as $ev): ?>
                <tr>
                    <td class="small"><?= e(fmt_datetime($ev['received_at'])) ?></td>
                    <td><?= e($ev['direction']) ?></td>
                    <td><?= e($ev['event_type']) ?></td>
                    <td class="small"><?= e($ev['provider_event_id']) ?></td>
                    <td><?= $ev['order_id'] ? '<a href="' . e(url('/order.php', ['id' => $ev['order_id']])) . '">#' . e($ev['order_id']) . '</a>' : '—' ?></td>
                    <td class="small"><?= e($ev['note']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$events): ?>
                <tr><td colspan="6" class="muted center">No events yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
