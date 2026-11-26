<?php
/**
 * Local sandbox gateway. No real money moves.
 *
 * - Card/web payments send the buyer to /pay/sandbox.php, a stand-in for the
 *   gateway's hosted checkout page.
 * - Mobile money payments (EcoCash/OneMoney) go to /pay/status.php, where the
 *   sandbox lets you simulate the buyer approving or rejecting on their phone.
 * - Status updates are signed with HMAC-SHA256 (payments.webhook_secret) in the
 *   X-Agriplex-Signature header.
 * - Payouts complete immediately.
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

    public function initiate(array $payment, array $order, array $buyer): array
    {
        $mobile = $payment['method'] !== 'web';
        return [
            'ok'           => true,
            'error'        => null,
            'redirect_url' => $mobile ? null : url('/pay/sandbox.php', ['ref' => $payment['provider_ref']]),
            'poll_url'     => null,
            'instructions' => $mobile ? 'Sandbox: a payment prompt would now appear on ' . $payment['phone'] . '. Use the buttons below to simulate the buyer\'s response.' : null,
        ];
    }

    public function checkStatus(array $payment): ?array
    {
        return null; // sandbox outcomes are chosen on the sandbox pages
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
            'id'               => (string) $data['id'],
            'type'             => (string) $data['type'],
            'provider_ref'     => (string) $data['payment_ref'],
            'provider_txn_ref' => isset($data['txn_ref']) ? (string) $data['txn_ref'] : null,
            'amount'           => (float) $data['amount'],
            'raw_status'       => $data['type'] === 'payment.captured' ? 'paid' : 'failed',
            'payload'          => $rawBody,
        ];
    }

    public function disburse(array $payout): array
    {
        return ['ok' => true, 'pending' => false, 'ref' => 'sbx_payout_' . bin2hex(random_bytes(6)), 'error' => null];
    }

    /** Build a signed status update, as the gateway would send it. */
    public function buildWebhook(string $type, string $providerRef, float $amount): array
    {
        $body = json_encode([
            'id'          => 'sbx_evt_' . bin2hex(random_bytes(10)),
            'type'        => $type,
            'payment_ref' => $providerRef,
            'txn_ref'     => 'SBX' . random_int(100000, 999999),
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
