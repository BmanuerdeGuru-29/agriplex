<?php
/**
 * Local sandbox that behaves like an escrow payment partner. No real money moves.
 *
 * - createPayment() issues a reference and sends the buyer to /pay/sandbox.php,
 *   a stand-in for the partner's hosted checkout page.
 * - Webhooks are signed with HMAC-SHA256 using payments.webhook_secret and sent
 *   in the X-Agriplex-Signature header, like most real providers.
 * - release() and refund() succeed immediately. Real providers usually confirm
 *   these asynchronously by webhook.
 */

declare(strict_types=1);

final class SandboxGateway implements PaymentGateway
{
    public function __construct(private string $secret)
    {
    }

    public function name(): string
    {
        return 'sandbox';
    }

    public function createPayment(int $orderId, float $amount, string $currency): array
    {
        return ['provider_ref' => 'sbx_pay_' . bin2hex(random_bytes(10))];
    }

    public function checkoutUrl(string $providerRef): string
    {
        return url('/pay/sandbox.php', ['ref' => $providerRef]);
    }

    public function parseWebhook(string $rawBody, array $headers): ?array
    {
        $sent = $headers['x-agriplex-signature'] ?? '';
        if (!is_string($sent) || !hash_equals($this->sign($rawBody), $sent)) {
            return null;
        }
        $data = json_decode($rawBody, true);
        if (!is_array($data) || !isset($data['id'], $data['type'], $data['payment_ref'], $data['amount'])) {
            return null;
        }
        return [
            'id'           => (string) $data['id'],
            'type'         => (string) $data['type'],
            'provider_ref' => (string) $data['payment_ref'],
            'amount'       => (float) $data['amount'],
            'payload'      => $rawBody,
        ];
    }

    public function release(array $payment, float $amount): array
    {
        return ['ok' => true, 'ref' => 'sbx_trf_' . bin2hex(random_bytes(8)), 'error' => null];
    }

    public function refund(array $payment, float $amount): array
    {
        return ['ok' => true, 'ref' => 'sbx_rfd_' . bin2hex(random_bytes(8)), 'error' => null];
    }

    /** Build a signed webhook body, as the partner would send it. */
    public function buildWebhook(string $type, string $providerRef, float $amount): array
    {
        $body = json_encode([
            'id'          => 'sbx_evt_' . bin2hex(random_bytes(10)),
            'type'        => $type,
            'payment_ref' => $providerRef,
            'amount'      => round($amount, 2),
            'created_at'  => date(DATE_ATOM),
        ], JSON_UNESCAPED_SLASHES);
        return [$body, $this->sign($body)];
    }

    public function sign(string $body): string
    {
        return hash_hmac('sha256', $body, $this->secret);
    }
}
