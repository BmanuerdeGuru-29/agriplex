<?php
/**
 * Payout queue. Paynow has no public payout API, so seller payments and buyer
 * refunds are sent manually (EcoCash/OneMoney/bank) and confirmed here with
 * the transfer reference.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('admin');

if (is_post()) {
    csrf_check();
    $id = (int) input('payout_id');
    $error = input('action') === 'paid'
        ? complete_payout($id, $me, input('reference'), input('note'))
        : fail_payout($id, $me, input('note'));
    flash($error ? 'error' : 'success', $error ?: 'Payout #' . $id . ' updated.');
    redirect('/admin/payouts.php', array_filter(['status' => query('status')]));
}

$status = query('status', 'pending');
if (!in_array($status, ['pending', 'failed', 'paid', 'all'], true)) {
    $status = 'pending';
}
$stmt = db()->prepare(
    'SELECT po.*, u.name AS recipient_name, u.phone AS recipient_phone, l.title AS listing_title, a.name AS completed_by_name
     FROM payouts po
     JOIN users u ON u.id = po.recipient_id
     JOIN orders o ON o.id = po.order_id
     JOIN listings l ON l.id = o.listing_id
     LEFT JOIN users a ON a.id = po.completed_by
     WHERE ' . ($status === 'all' ? '1 = 1' : 'po.status = ?') . '
     ORDER BY po.created_at ' . ($status === 'pending' ? 'ASC' : 'DESC') . ' LIMIT 200'
);
$stmt->execute($status === 'all' ? [] : [$status]);
$payouts = $stmt->fetchAll();

$totals = db()->query("SELECT status, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total FROM payouts GROUP BY status")->fetchAll(PDO::FETCH_UNIQUE);

$pageTitle = 'Admin · Payouts';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<div class="stat-grid">
    <?php foreach (['pending' => 'Pending', 'failed' => 'Failed', 'paid' => 'Sent'] as $s => $label): ?>
        <a class="stat-card <?= $s !== 'paid' && !empty($totals[$s]['n']) ? 'stat-alert' : '' ?>" href="<?= e(url('/admin/payouts.php', ['status' => $s])) ?>">
            <span><?= e($label) ?> (<?= (int) ($totals[$s]['n'] ?? 0) ?>)</span><strong><?= e(money($totals[$s]['total'] ?? 0)) ?></strong>
        </a>
    <?php endforeach; ?>
</div>
<p class="muted small">
    <?= config('payments.provider') === 'paynow'
        ? 'Send each pending payout from Agriplex\'s Paynow balance or bank (EcoCash, OneMoney, InnBucks or bank transfer), then record the transfer reference here.'
        : 'Sandbox mode: payouts are completed automatically.' ?>
</p>

<nav class="tabs">
    <?php foreach (['pending' => 'Pending', 'failed' => 'Failed', 'paid' => 'Sent', 'all' => 'All'] as $s => $label): ?>
        <a class="<?= $status === $s ? 'active' : '' ?>" href="<?= e(url('/admin/payouts.php', ['status' => $s])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Payout</th><th>Order</th><th>Type</th><th>Recipient</th><th>Send to</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($payouts as $p): ?>
            <tr>
                <td>#<?= e($p['id']) ?><br><span class="muted small"><?= e(fmt_datetime($p['created_at'])) ?></span></td>
                <td><a href="<?= e(url('/order.php', ['id' => $p['order_id']])) ?>">#<?= e($p['order_id']) ?></a><br><span class="muted small"><?= e($p['listing_title']) ?></span></td>
                <td><?= ['seller_payout' => 'Seller payment', 'buyer_refund' => 'Buyer refund', 'transporter_payout' => 'Transporter payment'][$p['type']] ?></td>
                <td><?= e($p['recipient_name']) ?><br><span class="muted small"><?= e($p['recipient_phone']) ?></span></td>
                <td class="small"><?= e($p['destination']) ?><?php if ($p['hold_reason'] && $p['status'] !== 'paid'): ?><br><span class="hold-reason">⚠ Held: <?= e($p['hold_reason']) ?></span><?php endif; ?><?php if ($p['note']): ?><br><span class="muted"><?= e($p['note']) ?></span><?php endif; ?></td>
                <td><strong><?= e(money($p['amount'])) ?></strong></td>
                <td><?= status_badge('payout_' . $p['status']) ?><?php if ($p['reference']): ?><br><span class="muted small">ref <?= e($p['reference']) ?></span><?php endif; ?></td>
                <td>
                    <?php if (in_array($p['status'], ['pending', 'failed'], true)): ?>
                        <form method="post" class="payout-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="payout_id" value="<?= e($p['id']) ?>">
                            <input type="text" name="reference" placeholder="Transfer reference" maxlength="100">
                            <input type="text" name="note" placeholder="Note (required if failed)" maxlength="200">
                            <button class="btn btn-small" name="action" value="paid" type="submit" data-confirm="Confirm that <?= e(money($p['amount'])) ?> was sent to <?= e($p['recipient_name']) ?>?">Mark sent</button>
                            <?php if ($p['status'] === 'pending'): ?>
                                <button class="btn btn-small btn-danger-outline" name="action" value="failed" type="submit">Failed</button>
                            <?php endif; ?>
                        </form>
                    <?php else: ?>
                        <span class="muted small"><?= e(fmt_datetime($p['completed_at'])) ?><?= $p['completed_by_name'] ? ' · ' . e($p['completed_by_name']) : '' ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$payouts): ?>
            <tr><td colspan="8" class="muted center">No payouts here.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
