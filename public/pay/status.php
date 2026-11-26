<?php
/**
 * Payment status page.
 * - Paynow's returnurl points here after web checkout.
 * - Mobile money (EcoCash/OneMoney) payments wait here while the buyer approves
 *   the prompt on their phone. The page checks Paynow's poll URL and refreshes
 *   itself until the payment is paid or fails.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('buyer', 'admin');
$payment = find_payment_by_ref(query('ref'));
if (!$payment) {
    abort(404, 'Payment not found.');
}
$order = $payment['order_id'] ? find_order((int) $payment['order_id']) : null;
$ownerId = (int) ($payment['payer_id'] ?? ($order['buyer_id'] ?? 0));
if ($me['role'] !== 'admin' && $ownerId !== (int) $me['id']) {
    abort(404, 'Payment not found.');
}
$isSubscription = $payment['purpose'] === 'subscription';

// Ask the gateway for the latest status (covers localhost, where Paynow cannot
// reach our result URL, and buyers returning before the result URL arrives).
if ($payment['status'] === 'created') {
    try {
        refresh_payment_status($payment);
    } catch (Throwable $e) {
        error_log('Payment status check failed: ' . $e->getMessage());
    }
    $payment = find_payment_by_ref($payment['provider_ref']);
}

if ($isSubscription && $payment['status'] === 'released') {
    flash('success', 'Payment received. Your plan is active.');
    redirect('/plans.php');
}
if ($payment['status'] === 'held') {
    if ($payment['purpose'] === 'transport') {
        flash('success', 'Transport fee received: ' . money($payment['amount']) . '. Your transporter is booked and is paid after delivery.');
        redirect('/job.php', ['id' => $payment['delivery_job_id']]);
    }
    flash('success', 'Payment received: ' . money($payment['amount']) . '. Agriplex is holding it until you confirm delivery.');
    redirect('/order.php', ['id' => $order['id']]);
}

$pending      = $payment['status'] === 'created';
$instructions = $_SESSION['pay_instructions'][$payment['provider_ref']] ?? null;
$mobile       = $payment['method'] !== 'web';
$isSandbox    = config('payments.provider') === 'sandbox';
$checks       = $_SESSION['pay_checks'][$payment['provider_ref']] = ($_SESSION['pay_checks'][$payment['provider_ref']] ?? 0) + 1;
$autoRefresh  = $pending && !$isSandbox && $checks < 60; // stop after ~5 minutes

$pageTitle = 'Payment status';
require __DIR__ . '/../../includes/header.php';
?>
<?php if ($autoRefresh): ?><meta http-equiv="refresh" content="5"><?php endif; ?>
<section class="card narrow">
    <?php if ($isSandbox): ?><p class="sandbox-banner">SANDBOX — no real money is charged</p><?php endif; ?>
    <h1><?= $pending ? 'Waiting for payment' : 'Payment ' . e($payment['status'] === 'failed' ? 'not completed' : $payment['status']) ?></h1>
    <dl class="facts">
        <dt><?= $isSubscription ? 'For' : 'Order' ?></dt><dd><?= $isSubscription ? 'Agriplex plan' : '#' . e($order['id']) . ' · ' . e($order['listing_title']) ?></dd>
        <dt>Amount</dt><dd><strong><?= e(money($payment['amount'])) ?></strong></dd>
        <dt>Method</dt><dd><?= e(method_label($payment['method'])) ?><?= $payment['phone'] ? ' · ' . e($payment['phone']) : '' ?></dd>
        <dt>Reference</dt><dd class="small"><?= e($payment['provider_ref']) ?></dd>
        <?php if ($payment['last_status']): ?><dt>Gateway status</dt><dd><?= e(ucfirst($payment['last_status'])) ?></dd><?php endif; ?>
    </dl>

    <?php if ($pending): ?>
        <?php if ($mobile): ?>
            <div class="callout card">
                <p><strong>Check your phone.</strong> Approve the <?= e(method_label($payment['method'])) ?> prompt on <?= e($payment['phone']) ?> and enter your PIN.</p>
                <?php if ($instructions): ?><p class="small"><?= nl2br(e($instructions)) ?></p><?php endif; ?>
            </div>
        <?php else: ?>
            <p>We're waiting for confirmation from Paynow. This usually takes a few seconds.</p>
        <?php endif; ?>

        <?php if ($isSandbox): ?>
            <form method="post" action="<?= e(url('/pay/sandbox.php', ['ref' => $payment['provider_ref']])) ?>" class="inline-actions">
                <?= csrf_field() ?>
                <button class="btn" name="outcome" value="success" type="submit">Simulate: buyer approves</button>
                <button class="btn btn-danger-outline" name="outcome" value="fail" type="submit">Simulate: buyer declines</button>
            </form>
        <?php elseif ($autoRefresh): ?>
            <p class="muted small">This page checks again every 5 seconds.</p>
        <?php else: ?>
            <p class="muted small">Still no confirmation. <a href="<?= e(url('/pay/status.php', ['ref' => $payment['provider_ref']])) ?>">Check again</a> or go back and try another method.</p>
        <?php endif; ?>
    <?php else: ?>
        <div class="flash flash-error">The payment did not go through. No money has been taken. You can try again from the order page.</div>
    <?php endif; ?>

    <p><a href="<?= e($isSubscription ? url('/plans.php') : ($payment['purpose'] === 'transport' ? url('/job.php', ['id' => $payment['delivery_job_id']]) : url('/order.php', ['id' => $order['id']]))) ?>">← Back</a></p>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
