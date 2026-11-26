<?php
/**
 * Contract for an escrow payment partner (an RBI-authorised payment aggregator
 * in India, or a licensed provider elsewhere).
 *
 * Agriplex never holds buyer money itself. The partner collects the buyer's
 * payment into escrow / a nodal account, and Agriplex instructs it to release
 * funds to the seller or refund the buyer.
 *
 * To add a real provider, implement this interface (e.g. RazorpayGateway,
 * CashfreeGateway) and register it in gateway() in includes/escrow.php.
 */

declare(strict_types=1);

interface PaymentGateway
{
    /** Short identifier stored in payments.provider, e.g. 'sandbox'. */
    public function name(): string;

    /**
     * Create a payment at the partner for an order.
     * Returns ['provider_ref' => string] or throws on failure.
     */
    public function createPayment(int $orderId, float $amount, string $currency): array;

    /** URL the buyer is sent to in order to pay. */
    public function checkoutUrl(string $providerRef): string;

    /**
     * Verify and normalise an inbound webhook.
     * Returns null when the signature is invalid, otherwise:
     *   ['id' => event id, 'type' => 'payment.captured'|'payment.failed',
     *    'provider_ref' => string, 'amount' => float, 'payload' => raw body]
     */
    public function parseWebhook(string $rawBody, array $headers): ?array;

    /**
     * Release escrowed funds to the seller.
     * Returns ['ok' => bool, 'ref' => transfer id, 'error' => ?string].
     */
    public function release(array $payment, float $amount): array;

    /**
     * Refund escrowed funds to the buyer.
     * Returns ['ok' => bool, 'ref' => refund id, 'error' => ?string].
     */
    public function refund(array $payment, float $amount): array;
}
