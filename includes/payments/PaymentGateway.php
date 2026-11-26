<?php
/**
 * Contract for a payment gateway (Paynow in production, a sandbox locally).
 *
 * The gateway collects the buyer's payment. Agriplex holds the order until the
 * buyer confirms delivery, then pays the seller (or refunds the buyer) through
 * a payout. Gateways that cannot send money programmatically (Paynow) report
 * payouts as pending, and an admin completes them from Admin → Payouts.
 *
 * Normalised payment events (returned by checkStatus() and parseWebhook()):
 *   [
 *     'id'               => string  unique per reference + status, for idempotency
 *     'type'             => 'payment.captured' | 'payment.failed' | 'payment.pending'
 *     'provider_ref'     => string  our merchant reference (payments.provider_ref)
 *     'provider_txn_ref' => ?string the gateway's own transaction reference
 *     'amount'           => float
 *     'raw_status'       => string  the gateway's status text
 *     'payload'          => ?string raw data, for the audit log
 *   ]
 */

declare(strict_types=1);

interface PaymentGateway
{
    /** Short identifier stored in payments.provider, e.g. 'paynow'. */
    public function name(): string;

    /**
     * Start a payment for an order.
     * $payment has provider_ref (our reference), amount, method ('web' or a
     * mobile method such as 'ecocash') and phone.
     * Returns ['ok' => bool, 'error' => ?string, 'redirect_url' => ?string,
     *          'poll_url' => ?string, 'instructions' => ?string].
     */
    public function initiate(array $payment, array $order, array $buyer): array;

    /** Ask the gateway for the payment's current status. Null if it cannot be checked. */
    public function checkStatus(array $payment): ?array;

    /** Verify and normalise an inbound status update. Null if invalid. */
    public function parseWebhook(string $rawBody, array $headers): ?array;

    /**
     * Send a payout (seller payment or buyer refund).
     * Returns ['ok' => bool, 'pending' => bool, 'ref' => ?string, 'error' => ?string].
     * 'pending' => true means an admin must send it manually and confirm it.
     */
    public function disburse(array $payout): array;
}
