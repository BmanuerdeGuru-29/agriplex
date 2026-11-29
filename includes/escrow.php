<?php
/**
 * Payments held until delivery: starting a payment (Paynow or sandbox),
 * processing status updates, and paying out to sellers or refunding buyers.
 *
 * Money rules:
 *   buyer pays   = order goods value (total_amount) + platform_fee
 *   release      → seller receives the goods value; Agriplex keeps the fee
 *   full refund  → buyer receives everything back, including the fee
 *   partial      → buyer receives part of the goods value; seller the rest;
 *                  Agriplex keeps the fee
 *
 * Releases and refunds create payout records. With Paynow these are queued for
 * an admin to send (EcoCash/OneMoney/bank) and confirm; the sandbox completes
 * them immediately.
 */

declare(strict_types=1);

require_once __DIR__ . '/payments/PaymentGateway.php';
require_once __DIR__ . '/payments/SandboxGateway.php';
require_once __DIR__ . '/payments/PaynowGateway.php';

const PAYOUT_METHODS = ['ecocash' => 'EcoCash', 'onemoney' => 'OneMoney', 'innbucks' => 'InnBucks', 'bank' => 'Bank transfer'];

function gateway(): PaymentGateway
{
    static $gw = null;
    if ($gw === null) {
        $gw = match (config('payments.provider')) {
            'sandbox' => new SandboxGateway((string) config('payments.webhook_secret')),
            'paynow'  => new PaynowGateway(
                (string) config('paynow.integration_id'),
                (string) config('paynow.integration_key'),
                (string) config('paynow.auth_email'),
                (string) config('paynow.initiate_url'),
                (string) config('paynow.mobile_url'),
                (array) config('paynow.paid_statuses'),
                (array) config('paynow.failed_statuses'),
            ),
            default   => throw new RuntimeException('Unknown payment provider: ' . config('payments.provider')),
        };
    }
    return $gw;
}

/** Payment methods offered at checkout: 'web' plus mobile money methods. */
function payment_methods(): array
{
    return ['web' => 'Paynow checkout (card, Zimswitch, mobile money)'] + (array) config('payments.mobile_methods');
}

/** Buyer-side platform fee; subscribed buyers may have a lower rate (see plans). */
function platform_fee_for(string|int|float $goodsTotal, ?int $buyerId = null): string
{
    return cents_to_decimal(cents_percent(to_cents($goodsTotal), buyer_fee_percent_for($buyerId)));
}

/** Same amount to the cent. */
function amounts_equal(string|int|float $a, string|int|float $b): bool
{
    return to_cents($a) === to_cents($b);
}

function find_payment_for_order(int $orderId): ?array
{
    $s = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND purpose = 'order' AND status <> 'failed' ORDER BY id DESC LIMIT 1");
    $s->execute([$orderId]);
    return $s->fetch() ?: null;
}

function find_payment_by_ref(string $ref): ?array
{
    $s = db()->prepare('SELECT * FROM payments WHERE provider = ? AND provider_ref = ?');
    $s->execute([gateway()->name(), $ref]);
    return $s->fetch() ?: null;
}

function payouts_for_order(int $orderId): array
{
    $s = db()->prepare('SELECT p.*, u.name AS recipient_name FROM payouts p JOIN users u ON u.id = p.recipient_id WHERE p.order_id = ? ORDER BY p.id');
    $s->execute([$orderId]);
    return $s->fetchAll();
}

function record_payment_event(?int $paymentId, string $eventId, string $type, string $direction, ?string $payload, string $note = ''): bool
{
    try {
        db()->prepare(
            'INSERT INTO payment_events (payment_id, provider, provider_event_id, event_type, direction, payload, processed, note)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
        )->execute([$paymentId, gateway()->name(), $eventId, $type, $direction, $payload, $note !== '' ? mb_substr($note, 0, 255) : null]);
        return true;
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return false; // duplicate event id: already processed
        }
        throw $e;
    }
}

// ---------------------------------------------------------------------------
// Paying
// ---------------------------------------------------------------------------

/**
 * Buyer starts paying for an agreed order.
 * Returns [error|null, redirectUrl|null]. For mobile money the redirect is our
 * status page, which waits for the buyer to approve the prompt on their phone.
 */
function start_escrow_payment(array $order, array $buyer, string $deliveryAddress, string $method = 'web', string $phone = ''): array
{
    if ($order['status'] !== 'agreed' || (int) $order['buyer_id'] !== (int) $buyer['id']) {
        return ['This order cannot be paid right now.', null];
    }
    $deliveryAddress = trim($deliveryAddress) !== '' ? trim($deliveryAddress) : (string) $order['delivery_address'];
    if ($deliveryAddress === '') {
        return ['Enter a delivery address before paying.', null];
    }
    db()->prepare('UPDATE orders SET delivery_address = ? WHERE id = ?')
        ->execute([mb_substr($deliveryAddress, 0, 500), $order['id']]);

    return begin_payment($order, $buyer, 'order', null,
        money_sum($order['total_amount'], $order['platform_fee']), (string) $order['platform_fee'], $method, $phone);
}

/**
 * Create a payment record and start it at the gateway. Shared by goods
 * payments ('order') and delivery payments ('transport', with $jobId).
 * Returns [error|null, redirectUrl|null].
 */
function begin_payment(array $order, array $buyer, string $purpose, ?int $jobId, string|float $amount, string|float $fee, string $method, string $phone, ?int $subscriptionId = null): array
{
    if (!array_key_exists($method, payment_methods())) {
        return ['Choose a payment method.', null];
    }
    $phoneNorm = null;
    if ($method !== 'web') {
        $phoneNorm = normalise_zw_mobile($phone);
        if ($phoneNorm === null) {
            return ['Enter the ' . payment_methods()[$method] . ' number to charge, e.g. 0771234567.', null];
        }
    }

    $s = db()->prepare(
        "SELECT * FROM payments WHERE order_id <=> ? AND purpose = ? AND delivery_job_id <=> ? AND subscription_id <=> ?
           AND status IN ('created', 'held') ORDER BY id DESC LIMIT 1"
    );
    $s->execute([$order['id'] ?? null, $purpose, $jobId, $subscriptionId]);
    $existing = $s->fetch() ?: null;
    if ($existing && $existing['status'] === 'held') {
        return ['This is already paid.', null];
    }
    if ($existing) {
        // Check whether the earlier attempt went through before starting another.
        refresh_payment_status($existing);
        $existing = find_payment_by_ref($existing['provider_ref']);
        if ($existing['status'] === 'held') {
            return ['This is already paid.', null];
        }
        if ($existing['status'] === 'created') {
            // Abandon the unfinished attempt locally. If it still completes, the
            // money is refunded automatically (see apply_payment_event()).
            db()->prepare("UPDATE payments SET status = 'failed', closed_at = NOW(), last_status = 'superseded' WHERE id = ? AND status = 'created'")
                ->execute([$existing['id']]);
        }
    }

    $gw = gateway();
    $payment = [
        'provider_ref' => match ($purpose) {
            'transport'    => 'AGT' . $jobId,
            'subscription' => 'AGS' . $subscriptionId,
            default        => 'AGX' . $order['id'],
        } . '-' . strtoupper(bin2hex(random_bytes(3))),
        'amount'       => money_sum($amount),
        'method'       => $method,
        'phone'        => $phoneNorm,
    ];
    db()->prepare(
        'INSERT INTO payments (order_id, purpose, delivery_job_id, subscription_id, payer_id, provider, provider_ref, method, phone, amount, fee_amount, currency)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$order['id'] ?? null, $purpose, $jobId, $subscriptionId, $buyer['id'], $gw->name(), $payment['provider_ref'], $method, $phoneNorm, $payment['amount'], money_sum($fee), config('payments.currency_code')]);
    $paymentId = (int) db()->lastInsertId();

    $result = $gw->initiate($payment, $order, $buyer);
    if (!$result['ok']) {
        db()->prepare("UPDATE payments SET status = 'failed', closed_at = NOW(), last_status = 'initiate_error' WHERE id = ?")->execute([$paymentId]);
        return [$result['error'], null];
    }
    db()->prepare('UPDATE payments SET poll_url = ? WHERE id = ?')->execute([$result['poll_url'], $paymentId]);
    if (!empty($result['instructions'])) {
        $_SESSION['pay_instructions'][$payment['provider_ref']] = (string) $result['instructions'];
    }

    return [null, $result['redirect_url'] ?: url('/pay/status.php', ['ref' => $payment['provider_ref']])];
}

/** Ask the gateway for the latest status of an unfinished payment and apply it. */
function refresh_payment_status(array $payment): void
{
    if (!in_array($payment['status'], ['created', 'failed'], true)) {
        return;
    }
    $event = gateway()->checkStatus($payment);
    if ($event !== null && $event['provider_ref'] === $payment['provider_ref']) {
        apply_payment_event($event);
    }
}

/** Verify and apply an inbound status update. Returns [httpStatus, message]. */
function handle_payment_webhook(string $rawBody, array $headers): array
{
    $headers = array_change_key_case($headers, CASE_LOWER);
    $event = gateway()->parseWebhook($rawBody, $headers);
    if ($event === null) {
        return [400, 'invalid signature or payload'];
    }
    return [200, apply_payment_event($event)];
}

/**
 * Apply a verified, normalised payment event. Idempotent: the same event id is
 * processed once. Returns a short status message.
 */
function apply_payment_event(array $event): string
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = $pdo->prepare('SELECT * FROM payments WHERE provider = ? AND provider_ref = ? FOR UPDATE');
        $p->execute([gateway()->name(), $event['provider_ref']]);
        $payment = $p->fetch() ?: null;

        if (!record_payment_event($payment ? (int) $payment['id'] : null, $event['id'], $event['type'], 'inbound', $event['payload'] ?? null)) {
            $pdo->rollBack();
            return 'duplicate event ignored';
        }
        if (!$payment) {
            $pdo->commit();
            return 'unknown payment reference';
        }

        $pdo->prepare('UPDATE payments SET last_status = ?, provider_txn_ref = COALESCE(?, provider_txn_ref) WHERE id = ?')
            ->execute([mb_substr((string) ($event['raw_status'] ?? ''), 0, 40), $event['provider_txn_ref'] ?? null, $payment['id']]);

        $note = '';
        if ($event['type'] === 'payment.pending') {
            $note = 'still pending (' . ($event['raw_status'] ?? '') . ')';
        } elseif ($event['type'] === 'payment.failed') {
            if ($payment['status'] === 'created') {
                $pdo->prepare("UPDATE payments SET status = 'failed', closed_at = NOW() WHERE id = ?")->execute([$payment['id']]);
                $note = 'payment marked failed';
            } elseif ($payment['status'] === 'held') {
                $note = 'gateway reported ' . ($event['raw_status'] ?? 'failure') . ' on a held payment; needs admin review';
            }
        } elseif ($event['type'] === 'payment.captured') {
            // Money has been taken from the buyer. It must end up either held
            // for this order or refunded; it is never silently ignored.
            if (!in_array($payment['status'], ['created', 'failed'], true)) {
                $note = 'payment already ' . $payment['status'];
            } elseif ($payment['purpose'] === 'subscription') {
                $note = apply_subscription_payment_locked($payment, (string) $event['amount']);
            } elseif (!amounts_equal((string) $event['amount'], (string) $payment['amount'])) {
                $order = lock_order((int) $payment['order_id']);
                $payment['status'] = 'held';
                refund_payment_locked($payment, $order, (string) $event['amount'], 'Captured amount did not match the order');
                $note = 'amount mismatch (expected ' . $payment['amount'] . ', got ' . $event['amount'] . '); refund queued';
            } elseif ($payment['purpose'] === 'transport') {
                $order = lock_order((int) $payment['order_id']);
                $note = apply_transport_payment_locked($payment, $order);
            } else {
                $order = lock_order((int) $payment['order_id']);
                $otherHeld = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = ? AND purpose = 'order' AND status = 'held' AND id <> ?");
                $otherHeld->execute([$order['id'], $payment['id']]);

                if ($order['status'] === 'agreed' && !(int) $otherHeld->fetchColumn()) {
                    $pdo->prepare("UPDATE payments SET status = 'held', held_at = NOW() WHERE id = ?")->execute([$payment['id']]);
                    $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?")->execute([$order['id']]);
                    log_order_status((int) $order['id'], 'agreed', 'paid', null,
                        'Payment of ' . money($payment['amount']) . ' received via ' . method_label($payment['method']) . ' (' . $payment['provider_ref'] . ')');
                    notify((int) $order['seller_id'], 'order_paid', ['order' => $order['id'], 'amount' => money($order['total_amount'])], '/order.php?id=' . $order['id']);
                    $note = 'funds held, order paid';
                } else {
                    // Order cancelled or already paid while the buyer was paying: return the money.
                    $pdo->prepare('UPDATE payments SET held_at = NOW() WHERE id = ?')->execute([$payment['id']]);
                    $payment['status'] = 'held';
                    refund_payment_locked($payment, $order, (string) $payment['amount'], 'Order was no longer payable (' . $order['status'] . ')');
                    $note = 'order no longer payable (' . $order['status'] . '); refund queued';
                }
            }
        } else {
            $note = 'event type ignored';
        }

        if ($note !== '') {
            $pdo->prepare('UPDATE payment_events SET note = ? WHERE provider = ? AND provider_event_id = ?')
                ->execute([mb_substr($note, 0, 255), gateway()->name(), $event['id']]);
        }
        $pdo->commit();
        return $note ?: 'ok';
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function lock_order(int $orderId): array
{
    $o = db()->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
    $o->execute([$orderId]);
    return $o->fetch();
}

function method_label(string $method): string
{
    return payment_methods()[$method] ?? ucfirst($method);
}

// ---------------------------------------------------------------------------
// Releasing and refunding
// ---------------------------------------------------------------------------

/**
 * Close the held payment for an order. Call inside a transaction with the order
 * row already locked.
 *
 * $mode: 'release' (seller gets goods value), 'refund' (buyer gets everything),
 *        'partial' (buyer gets $refundAmount of the goods value, seller the rest).
 * Returns an error message or null.
 */
function settle_escrow_locked(array $order, string $mode, string|float $refundAmount = '0'): ?string
{
    $p = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND purpose = 'order' AND status = 'held' FOR UPDATE");
    $p->execute([$order['id']]);
    $payment = $p->fetch();
    if (!$payment) {
        return 'No held payment was found for this order.';
    }
    $goods = to_cents($order['total_amount']);

    if ($mode === 'refund') {
        return refund_payment_locked($payment, $order, (string) $payment['amount'], 'Full refund');
    }

    $refund = $mode === 'partial' ? to_cents($refundAmount) : 0;
    if ($mode === 'partial') {
        if ($refund <= 0 || $refund >= $goods) {
            return 'A partial refund must be more than zero and less than the goods value of ' . money($order['total_amount']) . '.';
        }
        if ($err = create_payout($payment, $order, 'buyer_refund', cents_to_decimal($refund), 'Partial refund after dispute')) {
            return $err;
        }
    }

    $release = cents_to_decimal($goods - $refund);
    if ($err = create_payout($payment, $order, 'seller_payout', $release, 'Payment for order #' . $order['id'])) {
        return $err;
    }

    db()->prepare(
        'UPDATE payments SET status = ?, released_amount = ?, refunded_amount = ?, closed_at = NOW() WHERE id = ?'
    )->execute([$mode === 'partial' ? 'split' : 'released', $release, cents_to_decimal($refund), $payment['id']]);
    return null;
}

/** Refund a held payment (full or a set amount) and close it. Caller holds the lock. */
function refund_payment_locked(array $payment, array $order, string|float $amount, string $note): ?string
{
    if ($err = create_payout($payment, $order, 'buyer_refund', $amount, $note)) {
        return $err;
    }
    db()->prepare("UPDATE payments SET status = 'refunded', refunded_amount = ?, closed_at = NOW() WHERE id = ?")
        ->execute([money_sum($amount), $payment['id']]);
    return null;
}

/**
 * Record money owed to a seller or buyer and hand it to the gateway. Paynow
 * leaves it pending for an admin; the sandbox completes it at once.
 */
function create_payout(array $payment, array $order, string $type, string|float $amount, string $note): ?string
{
    $amount = money_sum($amount);
    $recipientId = (int) match ($type) {
        'seller_payout'      => $order['seller_id'],
        'transporter_payout' => $order['transporter_id'],
        default              => $order['buyer_id'],
    };
    $u = db()->prepare('SELECT name, payout_method, payout_account, payout_name, payout_verified_at, payout_changed_at FROM users WHERE id = ?');
    $u->execute([$recipientId]);
    $user = $u->fetch();

    // Refunds go back to the mobile wallet that paid, if there was one.
    $hold = null;
    if ($type === 'buyer_refund' && $payment['method'] !== 'web' && !empty($payment['phone'])) {
        $method = $payment['method'];
        $destination = method_label($method) . ' ' . $payment['phone'] . ' (number that paid)';
    } elseif (!empty($user['payout_method']) && !empty($user['payout_account'])) {
        $method = $user['payout_method'];
        $destination = (PAYOUT_METHODS[$method] ?? $method) . ' ' . $user['payout_account']
            . ($user['payout_name'] ? ' · ' . $user['payout_name'] : '');
        // Recently changed or unconfirmed details: an admin checks before sending.
        $hold = payout_hold_reason($user);
    } else {
        $method = null;
        $destination = 'No payout details on file — contact ' . $user['name'];
    }

    db()->prepare(
        'INSERT INTO payouts (payment_id, order_id, recipient_id, type, amount, currency, method, destination, note, hold_reason)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$payment['id'], $order['id'], $recipientId, $type, $amount, $payment['currency'], $method, mb_substr($destination, 0, 255), mb_substr($note, 0, 500), $hold]);
    $payoutId = (int) db()->lastInsertId();
    if ($hold !== null) {
        return null; // stays pending in Admin → Payouts
    }

    $result = gateway()->disburse(['id' => $payoutId, 'type' => $type, 'amount' => $amount, 'method' => $method, 'destination' => $destination]);
    if (!$result['ok']) {
        return 'Payout failed: ' . ($result['error'] ?? 'unknown error');
    }
    if (!$result['pending']) {
        db()->prepare("UPDATE payouts SET status = 'paid', reference = ?, completed_at = NOW() WHERE id = ?")->execute([$result['ref'], $payoutId]);
        notify($recipientId, 'payout_sent', ['amount' => money($amount), 'destination' => $destination, 'ref' => $result['ref']], '/order.php?id=' . $order['id']);
        record_payment_event((int) $payment['id'], (string) $result['ref'], $type . '.sent', 'outbound', null, money($amount) . ' to ' . $destination);
    }
    return null;
}

function payouts_need_two_admins(): bool
{
    return (bool) config('payouts.two_admin_approval', true);
}

/**
 * First admin checks a manual payout (recipient, amount, destination, any hold
 * reason) and approves it. A different admin then sends it.
 */
function approve_payout(int $payoutId, array $admin, string $code): ?string
{
    if ($admin['role'] !== 'admin') {
        return 'Only admins can approve payouts.';
    }
    if ($err = require_fresh_mfa($admin, $code)) {
        return $err;
    }
    $s = db()->prepare("UPDATE payouts SET approved_by = ?, approved_at = NOW() WHERE id = ? AND status IN ('pending', 'failed') AND approved_by IS NULL");
    $s->execute([$admin['id'], $payoutId]);
    if (!$s->rowCount()) {
        return 'This payout is not waiting for approval.';
    }
    $p = db()->prepare('SELECT amount, destination FROM payouts WHERE id = ?');
    $p->execute([$payoutId]);
    $po = $p->fetch();
    log_admin_action($admin, 'payout.approve', 'payout', $payoutId, money($po['amount']) . ' to ' . $po['destination']);
    return null;
}

/** Admin confirms a manual payout was sent (after another admin approved it). */
function complete_payout(int $payoutId, array $admin, string $reference, string $note, string $code = ''): ?string
{
    if ($admin['role'] !== 'admin') {
        return 'Only admins can confirm payouts.';
    }
    if (mb_strlen($reference) < 3) {
        return 'Enter the transfer reference (EcoCash/OneMoney transaction ID or bank reference).';
    }
    $p = db()->prepare('SELECT * FROM payouts WHERE id = ?');
    $p->execute([$payoutId]);
    $current = $p->fetch();
    if (!$current || !in_array($current['status'], ['pending', 'failed'], true)) {
        return 'This payout is not pending.';
    }
    if (payouts_need_two_admins()) {
        if ($current['approved_by'] === null) {
            return 'This payout needs approval from another admin before it is sent.';
        }
        if ((int) $current['approved_by'] === (int) $admin['id']) {
            return 'You approved this payout, so a different admin must send it.';
        }
    }
    if ($err = require_fresh_mfa($admin, $code)) {
        return $err;
    }
    $s = db()->prepare("UPDATE payouts SET status = 'paid', reference = ?, note = CONCAT_WS(' | ', note, NULLIF(?, '')), completed_at = NOW(), completed_by = ?
                        WHERE id = ? AND status IN ('pending', 'failed')" . (payouts_need_two_admins() ? ' AND approved_by IS NOT NULL AND approved_by <> ?' : ''));
    $s->execute(array_merge([mb_substr($reference, 0, 100), mb_substr($note, 0, 200), $admin['id'], $payoutId], payouts_need_two_admins() ? [$admin['id']] : []));
    if (!$s->rowCount()) {
        return 'This payout is not pending.';
    }
    $p = db()->prepare('SELECT * FROM payouts WHERE id = ?');
    $p->execute([$payoutId]);
    $po = $p->fetch();
    log_admin_action($admin, 'payout.confirm_sent', 'payout', $payoutId,
        money($po['amount']) . ' to ' . $po['destination'] . ' ref ' . $po['reference'] . ($po['hold_reason'] ? ' (was held: ' . $po['hold_reason'] . ')' : ''));
    notify((int) $po['recipient_id'], 'payout_sent', ['amount' => money($po['amount']), 'destination' => $po['destination'], 'ref' => $po['reference']], '/order.php?id=' . $po['order_id']);
    return null;
}

/** Admin marks a manual payout as failed (e.g. wrong number); it can be retried later. */
function fail_payout(int $payoutId, array $admin, string $note): ?string
{
    if ($admin['role'] !== 'admin') {
        return 'Only admins can update payouts.';
    }
    if (mb_strlen($note) < 3) {
        return 'Say why the payout failed.';
    }
    // A failed payout must be approved again before it is retried.
    $s = db()->prepare("UPDATE payouts SET status = 'failed', note = CONCAT_WS(' | ', note, ?), completed_by = ?, approved_by = NULL, approved_at = NULL, batch_id = NULL
                        WHERE id = ? AND status = 'pending'");
    $s->execute([mb_substr($note, 0, 200), $admin['id'], $payoutId]);
    if (!$s->rowCount()) {
        return 'This payout is not pending.';
    }
    log_admin_action($admin, 'payout.mark_failed', 'payout', $payoutId, $note);
    return null;
}

// ---------------------------------------------------------------------------
// Payout batches
// ---------------------------------------------------------------------------
// Sending payouts one at a time does not scale. Approved payouts can instead be
// grouped by method into a batch, downloaded as a CSV for the mobile-money
// bulk payment portal or the bank, and then confirmed together: either with a
// results file from the portal, or all at once with the batch reference.
// Two-admin rule: whoever creates and confirms a batch must not have approved
// any payout in it.

/** Approve several payouts with one authenticator check. Returns [error|null, approved count]. */
function approve_payouts(array $ids, array $admin, string $code): array
{
    if ($err = require_fresh_mfa($admin, $code)) {
        return [$err, 0];
    }
    $n = 0;
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        if ($id > 0 && approve_payout($id, $admin, '') === null) {
            $n++;
        }
    }
    return [$n ? null : 'None of the selected payouts were waiting for approval.', $n];
}

/** Payouts ready to go into a batch for this admin, grouped by method: [method => [count, total]]. */
function batchable_payouts(array $admin): array
{
    $sql = "SELECT method, COUNT(*) AS n, SUM(amount) AS total FROM payouts
            WHERE status = 'pending' AND batch_id IS NULL AND method IS NOT NULL"
        . (payouts_need_two_admins() ? ' AND approved_by IS NOT NULL AND approved_by <> ?' : '') . ' GROUP BY method';
    $s = db()->prepare($sql);
    $s->execute(payouts_need_two_admins() ? [$admin['id']] : []);
    $out = [];
    foreach ($s->fetchAll() as $r) {
        $out[$r['method']] = [(int) $r['n'], (string) $r['total']];
    }
    return $out;
}

/** Put every ready payout for one method into a new batch. Returns [error|null, batch id|null]. */
function create_payout_batch(string $method, array $admin, string $code): array
{
    if ($admin['role'] !== 'admin' || !isset(PAYOUT_METHODS[$method])) {
        return ['Choose a payout method.', null];
    }
    if ($err = require_fresh_mfa($admin, $code)) {
        return [$err, null];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO payout_batches (method, created_by) VALUES (?, ?)')->execute([$method, $admin['id']]);
        $batchId = (int) $pdo->lastInsertId();
        $u = $pdo->prepare(
            "UPDATE payouts SET batch_id = ? WHERE status = 'pending' AND batch_id IS NULL AND method = ?"
            . (payouts_need_two_admins() ? ' AND approved_by IS NOT NULL AND approved_by <> ?' : '')
        );
        $u->execute(array_merge([$batchId, $method], payouts_need_two_admins() ? [$admin['id']] : []));
        if (!$u->rowCount()) {
            $pdo->rollBack();
            return ['There are no approved payouts for ' . PAYOUT_METHODS[$method] . ' that you can send.', null];
        }
        $pdo->prepare('UPDATE payout_batches b SET payout_count = (SELECT COUNT(*) FROM payouts WHERE batch_id = b.id),
                         total_amount = (SELECT SUM(amount) FROM payouts WHERE batch_id = b.id) WHERE id = ?')->execute([$batchId]);
        log_admin_action($admin, 'payout.batch_create', 'payout_batch', $batchId, PAYOUT_METHODS[$method] . ', ' . $u->rowCount() . ' payouts');
        $pdo->commit();
        return [null, $batchId];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function find_payout_batch(int $id): ?array
{
    $s = db()->prepare('SELECT b.*, u.name AS created_by_name FROM payout_batches b JOIN users u ON u.id = b.created_by WHERE b.id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function payout_batch_rows(int $batchId): array
{
    $s = db()->prepare('SELECT p.*, u.name AS recipient_name, u.payout_name FROM payouts p JOIN users u ON u.id = p.recipient_id WHERE p.batch_id = ? ORDER BY p.id');
    $s->execute([$batchId]);
    return $s->fetchAll();
}

/** Reference that identifies one payout in bulk files: AGP<payout id>. */
function payout_ref(int $payoutId): string
{
    return 'AGP' . $payoutId;
}

/** Spreadsheet-safe CSV cell (a leading = + - @ would be run as a formula). */
function csv_cell(string $v): string
{
    if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) {
        $v = "'" . $v;
    }
    return '"' . str_replace('"', '""', $v) . '"';
}

/**
 * CSV for the bulk payment portal or bank: Reference, Name, Account (mobile
 * number or bank details), Amount, Currency. Only payouts still pending.
 */
function payout_batch_csv(int $batchId): string
{
    $lines = ['Reference,Name,Account,Amount,Currency'];
    foreach (payout_batch_rows($batchId) as $p) {
        if ($p['status'] !== 'pending') {
            continue;
        }
        preg_match('/\b07\d{8}\b/', (string) $p['destination'], $m);
        $account = $p['method'] === 'bank' ? preg_replace('/^Bank transfer\s*/', '', (string) $p['destination']) : ($m[0] ?? (string) $p['destination']);
        $lines[] = implode(',', [csv_cell(payout_ref((int) $p['id'])), csv_cell((string) ($p['payout_name'] ?: $p['recipient_name'])),
            csv_cell((string) $account), money_sum($p['amount']), csv_cell((string) $p['currency'])]);
    }
    return implode("\r\n", $lines) . "\r\n";
}

/**
 * Confirm a batch from the portal's results: a CSV with columns Reference,
 * Status (paid/sent/success or failed) and Transaction ID (and an optional
 * Note). Lines for other batches or unknown references are skipped.
 * Returns [error|null, sent, failed, skipped].
 */
function apply_payout_results(int $batchId, array $admin, string $csv, string $code): array
{
    if ($err = require_fresh_mfa($admin, $code)) {
        return [$err, 0, 0, 0];
    }
    $sent = $failed = $skipped = 0;
    $rows = array_map('str_getcsv', preg_split('/\r\n|\n|\r/', trim($csv)) ?: []);
    foreach ($rows as $i => $r) {
        $ref = strtoupper(trim((string) ($r[0] ?? '')));
        if ($i === 0 && !preg_match('/^AGP\d+$/', $ref)) {
            continue; // header line
        }
        $status = strtolower(trim((string) ($r[1] ?? '')));
        $txn = trim((string) ($r[2] ?? ''));
        $note = trim((string) ($r[3] ?? ''));
        $p = db()->prepare("SELECT id FROM payouts WHERE id = ? AND batch_id = ? AND status = 'pending'");
        $p->execute([(int) substr($ref, 3), $batchId]);
        $id = $p->fetchColumn();
        if (!preg_match('/^AGP\d+$/', $ref) || !$id) {
            $skipped++;
        } elseif (in_array($status, ['paid', 'sent', 'success', 'successful', 'completed'], true)) {
            complete_payout((int) $id, $admin, $txn !== '' ? $txn : 'batch ' . $batchId, 'Batch #' . $batchId) === null ? $sent++ : $skipped++;
        } elseif (in_array($status, ['failed', 'fail', 'rejected', 'error'], true)) {
            fail_payout((int) $id, $admin, $note !== '' ? $note : 'Failed in bulk payment (batch #' . $batchId . ')') === null ? $failed++ : $skipped++;
        } else {
            $skipped++;
        }
    }
    close_payout_batch_if_done($batchId, $admin);
    return [null, $sent, $failed, $skipped];
}

/** Mark every payout still pending in the batch as sent, with one reference. Returns [error|null, sent]. */
function complete_payout_batch(int $batchId, array $admin, string $reference, string $code): array
{
    if (mb_strlen($reference) < 3) {
        return ['Enter the bulk payment or bank batch reference.', 0];
    }
    if ($err = require_fresh_mfa($admin, $code)) {
        return [$err, 0];
    }
    $sent = 0;
    foreach (payout_batch_rows($batchId) as $p) {
        if ($p['status'] === 'pending' && complete_payout((int) $p['id'], $admin, $reference . '/' . payout_ref((int) $p['id']), 'Batch #' . $batchId) === null) {
            $sent++;
        }
    }
    close_payout_batch_if_done($batchId, $admin);
    return [$sent ? null : 'Nothing in this batch could be marked as sent.', $sent];
}

function close_payout_batch_if_done(int $batchId, array $admin): void
{
    $s = db()->prepare("SELECT COUNT(*) FROM payouts WHERE batch_id = ? AND status = 'pending'");
    $s->execute([$batchId]);
    if (!(int) $s->fetchColumn()) {
        db()->prepare("UPDATE payout_batches SET status = 'completed', completed_at = NOW(), completed_by = ? WHERE id = ? AND status = 'exported'")
            ->execute([$admin['id'], $batchId]);
    }
}

/**
 * Release funds for delivered orders whose buyer confirmation window has passed
 * without a dispute. Returns the number of orders settled.
 */
const AUTO_CONFIRM_REMINDER_HOURS = 12;

function auto_confirm_due_orders(): int
{
    send_confirm_reminders();

    // Release only after the buyer has had a reminder for the full notice period.
    $ids = db()->query(
        "SELECT id FROM orders WHERE status = 'delivered' AND auto_confirm_at IS NOT NULL AND auto_confirm_at <= NOW()
           AND confirm_reminded_at IS NOT NULL AND confirm_reminded_at <= NOW() - INTERVAL " . AUTO_CONFIRM_REMINDER_HOURS . ' HOUR'
    )->fetchAll(PDO::FETCH_COLUMN);

    $done = 0;
    foreach ($ids as $id) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $order = lock_order((int) $id);
            if ($order['status'] !== 'delivered' || settle_escrow_locked($order, 'release') !== null
                || settle_transport_locked($order, 'release') !== null) {
                $pdo->rollBack();
                continue;
            }
            $pdo->prepare("UPDATE orders SET status = 'settled' WHERE id = ?")->execute([$id]);
            log_order_status((int) $id, 'delivered', 'settled', null, 'Confirmation window ended with no dispute; payment released to seller');
            notify((int) $order['seller_id'], 'payment_released', ['order' => $id, 'amount' => money($order['total_amount'])], '/order.php?id=' . $id);
            $pdo->commit();
            $done++;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    return $done;
}

/**
 * Remind buyers before their confirmation window closes. Every buyer gets a
 * reminder at least AUTO_CONFIRM_REMINDER_HOURS before money is released: if
 * the cron job runs late, the release date moves back instead of the buyer
 * losing notice. Returns the number of reminders sent.
 */
function send_confirm_reminders(): int
{
    $hours = AUTO_CONFIRM_REMINDER_HOURS;
    $rows = db()->query(
        "SELECT id, buyer_id FROM orders WHERE status = 'delivered' AND auto_confirm_at IS NOT NULL
           AND confirm_reminded_at IS NULL AND auto_confirm_at <= NOW() + INTERVAL $hours HOUR"
    )->fetchAll();
    foreach ($rows as $o) {
        $u = db()->prepare(
            "UPDATE orders SET confirm_reminded_at = NOW(), auto_confirm_at = GREATEST(auto_confirm_at, NOW() + INTERVAL $hours HOUR)
             WHERE id = ? AND confirm_reminded_at IS NULL AND status = 'delivered'"
        );
        $u->execute([$o['id']]);
        if ($u->rowCount()) {
            notify((int) $o['buyer_id'], 'confirm_reminder', ['order' => $o['id'], 'hours' => $hours], '/order.php?id=' . $o['id']);
        }
    }
    return count($rows);
}
