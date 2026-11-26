<?php
/**
 * Sandbox checkout: stands in for the payment partner's hosted payment page.
 * Only available when payments.provider is 'sandbox'. No real money moves.
 */
require __DIR__ . '/../../includes/bootstrap.php';

if (config('payments.provider') !== 'sandbox') {
    abort(404, 'Not found.');
}

$me  = require_login('buyer', 'farmer', 'transporter');
$ref = query('ref');
$s = db()->prepare(
    "SELECT p.*, o.buyer_id, o.status AS order_status, COALESCE(l.title, 'Agriplex plan') AS title
     FROM payments p LEFT JOIN orders o ON o.id = p.order_id LEFT JOIN listings l ON l.id = o.listing_id
     WHERE p.provider = ? AND p.provider_ref = ?"
);
$s->execute(['sandbox', $ref]);
$payment = $s->fetch();
if (!$payment || (int) ($payment['payer_id'] ?? $payment['buyer_id']) !== (int) $me['id']) {
    abort(404, 'Payment not found.');
}
if ($payment['status'] !== 'created') {
    flash('info', 'This payment has already been processed.');
    redirect('/order.php', ['id' => $payment['order_id']]);
}

if (is_post()) {
    csrf_check();
    $type = input('outcome') === 'success' ? 'payment.captured' : 'payment.failed';
    /** @var SandboxGateway $gw */
    $gw = gateway();
    [$body, $signature] = $gw->buildWebhook($type, $payment['provider_ref'], (float) $payment['amount']);

    // A real partner calls /webhooks/payment.php from its servers. The sandbox
    // delivers the same signed event in-process (PHP's built-in server can only
    // handle one request at a time, so it cannot call itself over HTTP).
    [$code, $message] = handle_payment_webhook($body, ['X-Agriplex-Signature' => $signature]);

    if ($type === 'payment.captured' && $code === 200) {
        flash('success', 'Payment successful. Agriplex is holding ' . money($payment['amount']) . ' until you confirm delivery.');
    } else {
        flash('error', 'The payment did not go through. You can try again.');
    }
    if ($payment['purpose'] === 'transport') {
        redirect('/job.php', ['id' => $payment['delivery_job_id']]);
    }
    if ($payment['purpose'] === 'subscription') {
        redirect('/plans.php');
    }
    redirect('/order.php', ['id' => $payment['order_id']]);
}

$pageTitle = 'Sandbox checkout';
require __DIR__ . '/../../includes/header.php';
?>
<section class="card narrow sandbox-checkout">
    <p class="sandbox-banner">SANDBOX — no real money is charged</p>
    <h1>Paynow checkout (simulated)</h1>
    <dl class="facts">
        <dt>For</dt><dd><?= $payment['order_id'] ? '#' . e($payment['order_id']) . ' · ' : '' ?><?= e($payment['title']) ?></dd>
        <dt>Amount</dt><dd><strong><?= e(money($payment['amount'])) ?></strong></dd>
        <dt>Reference</dt><dd class="small"><?= e($payment['provider_ref']) ?></dd>
    </dl>
    <p class="muted small">In production this is Paynow's checkout page (cards, Zimswitch, mobile money). Choose an outcome to simulate Paynow's response.</p>
    <form method="post" class="inline-actions">
        <?= csrf_field() ?>
        <button class="btn" name="outcome" value="success" type="submit">Simulate successful payment</button>
        <button class="btn btn-danger-outline" name="outcome" value="fail" type="submit">Simulate failure</button>
    </form>
    <p><a href="<?= e($payment['order_id'] ? url('/order.php', ['id' => $payment['order_id']]) : url('/plans.php')) ?>">← Back</a></p>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
