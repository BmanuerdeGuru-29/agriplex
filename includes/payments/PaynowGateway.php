<?php
/**
 * Paynow Zimbabwe gateway (https://www.paynow.co.zw), over plain HTTPS.
 *
 * Protocol, as implemented by Paynow's official PHP/Node/Python SDKs:
 * - Initiate: POST form fields to /interface/initiatetransaction (web: card,
 *   EcoCash web, etc. via Paynow's page) or /interface/remotetransaction
 *   (mobile express checkout: EcoCash/OneMoney prompt on the buyer's phone).
 * - Field order: resulturl, returnurl, reference, amount, id, additionalinfo,
 *   authemail, status ("Message"), [phone, method], hash.
 * - Hash: concatenate every value except 'hash' in order, append the
 *   integration key in lower case, SHA-512, upper-case hex.
 * - Responses and status updates are URL-encoded key=value pairs; their hash is
 *   computed the same way over the received fields in the order received.
 * - Status updates: Paynow POSTs to resulturl and also exposes a pollurl.
 *
 * Paynow has no public refund or payout API, so disburse() reports payouts as
 * pending for an admin to send and confirm (Admin → Payouts).
 *
 * The currency is determined by the integration: use a USD integration ID/key.
 */

declare(strict_types=1);

final class PaynowGateway implements PaymentGateway
{
    public function __construct(
        private string $integrationId,
        private string $integrationKey,
        private string $authEmail,
        private string $initiateUrl,
        private string $mobileUrl,
        private array $paidStatuses,
        private array $failedStatuses,
    ) {
        if ($integrationId === '' || $integrationKey === '') {
            throw new RuntimeException('Paynow is selected but paynow.integration_id / integration_key are not configured.');
        }
    }

    public function name(): string
    {
        return 'paynow';
    }

    public function initiate(array $payment, array $order, array $buyer): array
    {
        $mobile = $payment['method'] !== 'web';
        $authEmail = $mobile && $this->authEmail !== '' ? $this->authEmail : (string) $buyer['email'];

        $fields = [
            'resulturl'      => absolute_url('/webhooks/payment.php'),
            'returnurl'      => absolute_url('/pay/status.php', ['ref' => $payment['provider_ref']]),
            'reference'      => $payment['provider_ref'],
            'amount'         => number_format((float) $payment['amount'], 2, '.', ''),
            'id'             => $this->integrationId,
            'additionalinfo' => match (substr((string) $payment['provider_ref'], 0, 3)) {
                'AGT'   => 'Agriplex delivery for order ' . $order['id'],
                'AGS'   => 'Agriplex subscription',
                default => 'Agriplex order ' . $order['id'],
            },
            'authemail'      => $authEmail,
            'status'         => 'Message',
        ];
        if ($mobile) {
            $fields['phone']  = (string) $payment['phone'];
            $fields['method'] = (string) $payment['method'];
        }
        $fields['hash'] = $this->hash($fields);

        [$response, $error] = $this->post($mobile ? $this->mobileUrl : $this->initiateUrl, $fields);
        if ($error !== null) {
            return $this->fail('Could not reach Paynow: ' . $error);
        }
        if (strtolower($response['status'] ?? '') !== 'ok') {
            return $this->fail('Paynow declined the request: ' . ($response['error'] ?? 'unknown error'));
        }
        if (!$this->verify($response)) {
            return $this->fail('Paynow response failed verification.');
        }

        return [
            'ok'           => true,
            'error'        => null,
            'redirect_url' => $mobile ? null : ($response['browserurl'] ?? null),
            'poll_url'     => $response['pollurl'] ?? null,
            'instructions' => $response['instructions'] ?? null,
        ];
    }

    public function checkStatus(array $payment): ?array
    {
        $pollUrl = (string) ($payment['poll_url'] ?? '');
        if (!self::isPaynowUrl($pollUrl)) {
            return null;
        }
        [$response, $error] = $this->post($pollUrl, []);
        if ($error !== null || !$this->verify($response)) {
            return null;
        }
        return $this->normalise($response, $this->encode($response));
    }

    public function parseWebhook(string $rawBody, array $headers): ?array
    {
        $fields = self::decode($rawBody);
        if (!$this->verify($fields)) {
            return null;
        }
        return $this->normalise($fields, $rawBody);
    }

    public function disburse(array $payout): array
    {
        return ['ok' => true, 'pending' => true, 'ref' => null, 'error' => null];
    }

    // -----------------------------------------------------------------------

    /** Paynow hash: values in order (excluding 'hash') + lower-case key, SHA-512, upper-case. */
    public function hash(array $fields): string
    {
        $concat = '';
        foreach ($fields as $key => $value) {
            if (strtolower((string) $key) !== 'hash') {
                $concat .= (string) $value;
            }
        }
        return strtoupper(hash('sha512', $concat . strtolower($this->integrationKey)));
    }

    /** Responses must carry a valid hash. */
    private function verify(array $fields): bool
    {
        return isset($fields['hash']) && is_string($fields['hash'])
            && hash_equals($this->hash($fields), strtoupper($fields['hash']));
    }

    private function normalise(array $f, string $payload): ?array
    {
        if (!isset($f['reference'], $f['status'])) {
            return null;
        }
        $status = strtolower(trim((string) $f['status']));
        $type = in_array($status, $this->paidStatuses, true) ? 'payment.captured'
            : (in_array($status, $this->failedStatuses, true) ? 'payment.failed' : 'payment.pending');
        return [
            'id'               => 'paynow:' . $f['reference'] . ':' . $status,
            'type'             => $type,
            'provider_ref'     => (string) $f['reference'],
            'provider_txn_ref' => isset($f['paynowreference']) ? (string) $f['paynowreference'] : null,
            'amount'           => (float) ($f['amount'] ?? 0),
            'raw_status'       => $status,
            'payload'          => $payload,
        ];
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'redirect_url' => null, 'poll_url' => null, 'instructions' => null];
    }

    /** POST form fields; returns [decoded response fields, error|null]. */
    private function post(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $this->encode($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return [[], $err ?: 'request failed'];
        }
        if ($code < 200 || $code >= 300) {
            return [[], 'HTTP ' . $code];
        }
        return [self::decode((string) $body), null];
    }

    private function encode(array $fields): string
    {
        $parts = [];
        foreach ($fields as $k => $v) {
            $parts[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        }
        return implode('&', $parts);
    }

    /** Decode key=value pairs, preserving order (needed for hash checks). */
    public static function decode(string $body): array
    {
        $out = [];
        foreach (explode('&', trim($body)) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            $out[strtolower(urldecode($k))] = urldecode($v);
        }
        return $out;
    }

    /** Only ever call poll URLs on Paynow's own HTTPS domain. */
    public static function isPaynowUrl(string $url): bool
    {
        $p = parse_url($url);
        $host = strtolower($p['host'] ?? '');
        return ($p['scheme'] ?? '') === 'https'
            && ($host === 'paynow.co.zw' || str_ends_with($host, '.paynow.co.zw'));
    }
}
