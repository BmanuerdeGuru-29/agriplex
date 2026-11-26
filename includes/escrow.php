<?php
/**
 * Escrow payments: starting a payment, processing partner webhooks, and
 * releasing or refunding held funds.
 *
 * Money rules:
 *   buyer pays   = order goods value (total_amount) + platform_fee
 *   release      → seller receives the goods value; Agriplex keeps the fee
 *   full refund  → buyer receives everything back, including the fee
 *   partial      → buyer receives part of the goods value; seller the rest;
 *                  Agriplex keeps the fee
 */

declare(strict_types=1);

require_once __DIR__ . '/payments/PaymentGateway.php';
require_once __DIR__ . '/payments/SandboxGateway.php';

function gateway(): PaymentGateway
{
    static $gw = null;
    if ($gw === null) {
        $gw = match (config('payments.provider')) {
            'sandbox' => new SandboxGateway((string) config('payments.webhook_secret')),
            default   => throw new RuntimeException('Unknown payment provider: ' . config('payments.provider')),
        };
    }
    return $gw;
}

function platform_fee_for(float $goodsTotal): float
{
    return round($goodsTotal * (float) config('payments.buyer_fee_percent') / 100, 2);
}

function amounts_equal(float $a, float $b): bool
{
    return abs($a - $b) < 0.005;
}

function find_payment_for_order(int $orderId): ?array
{
    $s = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND status <> 'failed' ORDER BY id DESC LIMIT 1");
    $s->execute([$orderId]);
    return $s->fetch() ?: null;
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
// Paying into escrow
// ---------------------------------------------------------------------------

/**
 * Buyer starts paying for an agreed order. Saves the delivery address and
 * returns [error|null, checkoutUrl|null].
 */
function start_escrow_payment(array $order, array $buyer, string $deliveryAddress): array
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

    // Reuse an unfinished payment so a buyer who goes back does not create duplicates.
    $s = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND status IN ('created', 'held') ORDER BY id DESC LIMIT 1");
    $s->execute([$order['id']]);
    $existing = $s->fetch() ?: null;
    if ($existing && $existing['status'] === 'created') {
        return [null, gateway()->checkoutUrl($existing['provider_ref'])];
    }
    if ($existing) {
        return ['This order already has a payment in progress.', null];
    }

    $amount = round((float) $order['total_amount'] + (float) $order['platform_fee'], 2);
    $gw = gateway();
    $created = $gw->createPayment((int) $order['id'], $amount, (string) config('payments.currency_code'));
    db()->prepare(
        'INSERT INTO payments (order_id, provider, provider_ref, amount, fee_amount, currency) VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$order['id'], $gw->name(), $created['provider_ref'], $amount, $order['platform_fee'], config('payments.currency_code')]);

    return [null, $gw->checkoutUrl($created['provider_ref'])];
}

/**
 * Verify and apply an inbound webhook. Returns [httpStatus, message].
 */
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
 * Apply a verified, normalised payment event. Idempotent: replaying the same
 * event id does nothing. Returns a short status message.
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

        $note = '';
        if ($event['type'] === 'payment.failed') {
            if ($payment['status'] === 'created') {
                $pdo->prepare("UPDATE payments SET status = 'failed', closed_at = NOW() WHERE id = ?")->execute([$payment['id']]);
                $note = 'payment marked failed';
            }
        } elseif ($event['type'] === 'payment.captured') {
            // Money has been taken from the buyer. It must end up either held
            // for this order or refunded; it is never silently ignored.
            if (!in_array($payment['status'], ['created', 'failed'], true)) {
                $note = 'payment already ' . $payment['status'];
            } elseif (!amounts_equal((float) $event['amount'], (float) $payment['amount'])) {
                $payment['status'] = 'held';
                refund_payment_locked($payment, (float) $event['amount'], 'refunded');
                $note = 'amount mismatch (expected ' . $payment['amount'] . ', got ' . $event['amount'] . '); captured amount refunded';
            } else {
                $o = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
                $o->execute([$payment['order_id']]);
                $order = $o->fetch();
                $otherHeld = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'held' AND id <> ?");
                $otherHeld->execute([$order['id'], $payment['id']]);

                if ($order['status'] === 'agreed' && !(int) $otherHeld->fetchColumn()) {
                    $pdo->prepare("UPDATE payments SET status = 'held', held_at = NOW() WHERE id = ?")->execute([$payment['id']]);
                    $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?")->execute([$order['id']]);
                    log_order_status((int) $order['id'], 'agreed', 'paid', null, 'Payment of ' . money($payment['amount']) . ' held in escrow (' . $payment['provider_ref'] . ')');
                    $note = 'funds held, order paid';
                } else {
                    // Order cancelled or already paid while the buyer was paying: return the money.
                    $pdo->prepare('UPDATE payments SET held_at = NOW() WHERE id = ?')->execute([$payment['id']]);
                    $payment['status'] = 'held';
                    refund_payment_locked($payment, (float) $payment['amount'], 'refunded');
                    $note = 'order no longer payable (' . $order['status'] . '); refunded';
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

// ---------------------------------------------------------------------------
// Releasing and refunding
// ---------------------------------------------------------------------------

/**
 * Close the escrow for an order. Must be called inside a transaction, with the
 * order row already locked by the caller.
 *
 * $mode: 'release' (seller gets goods value), 'refund' (buyer gets everything),
 *        'partial' (buyer gets $refundAmount of the goods value, seller the rest).
 * Returns an error message or null.
 */
function settle_escrow_locked(array $order, string $mode, float $refundAmount = 0.0): ?string
{
    $p = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND status = 'held' FOR UPDATE");
    $p->execute([$order['id']]);
    $payment = $p->fetch();
    if (!$payment) {
        return 'No escrowed payment was found for this order.';
    }

    $goods = (float) $order['total_amount'];
    $gw = gateway();

    if ($mode === 'refund') {
        return refund_payment_locked($payment, (float) $payment['amount'], 'refunded');
    }

    if ($mode === 'partial') {
        $refundAmount = round($refundAmount, 2);
        if ($refundAmount <= 0 || $refundAmount >= $goods) {
            return 'A partial refund must be more than zero and less than the goods value of ' . money($goods) . '.';
        }
        $r = $gw->refund($payment, $refundAmount);
        if (!$r['ok']) {
            return 'Refund failed at the payment partner: ' . $r['error'];
        }
        record_payment_event((int) $payment['id'], $r['ref'], 'refund.processed', 'outbound', null, 'Partial refund ' . money($refundAmount));
    }

    $release = round($goods - ($mode === 'partial' ? $refundAmount : 0), 2);
    $t = $gw->release($payment, $release);
    if (!$t['ok']) {
        return 'Release failed at the payment partner: ' . $t['error'];
    }
    record_payment_event((int) $payment['id'], $t['ref'], 'transfer.processed', 'outbound', null, 'Released ' . money($release) . ' to seller');

    db()->prepare(
        'UPDATE payments SET status = ?, released_amount = ?, refunded_amount = ?, closed_at = NOW() WHERE id = ?'
    )->execute([$mode === 'partial' ? 'split' : 'released', $release, $mode === 'partial' ? $refundAmount : 0, $payment['id']]);
    return null;
}

/** Refund a held payment in full or in part and close it. Caller holds the lock. */
function refund_payment_locked(array $payment, float $amount, string $status): ?string
{
    $r = gateway()->refund($payment, $amount);
    if (!$r['ok']) {
        return 'Refund failed at the payment partner: ' . $r['error'];
    }
    record_payment_event((int) $payment['id'], $r['ref'], 'refund.processed', 'outbound', null, 'Refunded ' . money($amount) . ' to buyer');
    db()->prepare("UPDATE payments SET status = ?, refunded_amount = ?, closed_at = NOW() WHERE id = ?")
        ->execute([$status, round($amount, 2), $payment['id']]);
    return null;
}

/**
 * Release funds for delivered orders whose buyer confirmation window has passed
 * without a dispute. Returns the number of orders settled.
 */
function auto_confirm_due_orders(): int
{
    $ids = db()->query(
        "SELECT id FROM orders WHERE status = 'delivered' AND auto_confirm_at IS NOT NULL AND auto_confirm_at <= NOW()"
    )->fetchAll(PDO::FETCH_COLUMN);

    $done = 0;
    foreach ($ids as $id) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $o = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $o->execute([$id]);
            $order = $o->fetch();
            if ($order['status'] !== 'delivered') {
                $pdo->rollBack();
                continue;
            }
            if (settle_escrow_locked($order, 'release') !== null) {
                $pdo->rollBack();
                continue;
            }
            $pdo->prepare("UPDATE orders SET status = 'settled' WHERE id = ?")->execute([$id]);
            log_order_status((int) $id, 'delivered', 'settled', null, 'Confirmation window ended with no dispute; funds released to seller');
            $pdo->commit();
            $done++;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    return $done;
}
