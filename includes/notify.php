<?php
/**
 * Notifications: always shown in the app (bell), and optionally sent by SMS
 * or WhatsApp according to each user's preferences.
 *
 * notify() only writes rows; it is safe to call inside a transaction (a
 * rollback removes the notification too). Messages are sent afterwards by
 * cron/send_messages.php, so a slow SMS provider never slows down a page.
 *
 * Drivers (messaging.driver):
 *   'log'    - write messages to storage/logs/messages.log (default, for development)
 *   'twilio' - Twilio Programmable Messaging (SMS, and WhatsApp via "whatsapp:" numbers)
 */

declare(strict_types=1);

function notify(int $userId, string $event, array $vars = [], ?string $link = null): void
{
    $u = db()->prepare('SELECT id, language, phone, notify_sms, notify_whatsapp, status FROM users WHERE id = ?');
    $u->execute([$userId]);
    $user = $u->fetch();
    if (!$user || $user['status'] !== 'active') {
        return;
    }
    $message = mb_substr(t_for($user['language'], 'n.' . $event, $vars), 0, 500);
    db()->prepare('INSERT INTO notifications (user_id, event, message, link) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $event, $message, $link]);
    $notificationId = (int) db()->lastInsertId();

    $to = e164_zw((string) $user['phone']);
    if ($to === null || !config('messaging.enabled') || (!(int) $user['notify_sms'] && !(int) $user['notify_whatsapp'])) {
        return;
    }
    // SMS costs money: past the daily cap the alert is in the app only.
    if (!rate_allow('sms', ['user' => $userId, 'global' => 'all'])) {
        return;
    }
    $body = mb_substr($message . ($link ? ' ' . absolute_url($link) : '') . ' - Agriplex', 0, 500);
    foreach (['sms' => 'notify_sms', 'whatsapp' => 'notify_whatsapp'] as $channel => $pref) {
        if ((int) $user[$pref]) {
            db()->prepare('INSERT INTO outbound_messages (notification_id, user_id, channel, to_number, body) VALUES (?, ?, ?, ?, ?)')
                ->execute([$notificationId, $userId, $channel, $to, $body]);
        }
    }
}

/** Zimbabwean mobile number in E.164 (+2637XXXXXXXX), or null. */
function e164_zw(string $phone): ?string
{
    $local = normalise_zw_mobile($phone);
    return $local === null ? null : '+263' . substr($local, 1);
}

function unread_notification_count(int $userId): int
{
    $s = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
    $s->execute([$userId]);
    return (int) $s->fetchColumn();
}

// ---------------------------------------------------------------------------
// Sending queued SMS / WhatsApp messages
// ---------------------------------------------------------------------------

/** Send up to $limit queued messages. Returns [sent, failed]. */
function send_queued_messages(int $limit = 50): array
{
    $rows = db()->query("SELECT * FROM outbound_messages WHERE status = 'queued' ORDER BY id LIMIT " . (int) $limit)->fetchAll();
    $sent = $failed = 0;
    foreach ($rows as $m) {
        [$ok, $ref, $error] = message_driver_send($m['channel'], $m['to_number'], $m['body']);
        $attempts = (int) $m['attempts'] + 1;
        if ($ok) {
            db()->prepare("UPDATE outbound_messages SET status = 'sent', attempts = ?, provider = ?, provider_ref = ?, sent_at = NOW(), error = NULL WHERE id = ?")
                ->execute([$attempts, config('messaging.driver'), $ref, $m['id']]);
            $sent++;
        } else {
            // Retry later, up to 3 attempts in total.
            db()->prepare('UPDATE outbound_messages SET status = ?, attempts = ?, provider = ?, error = ? WHERE id = ?')
                ->execute([$attempts >= 3 ? 'failed' : 'queued', $attempts, config('messaging.driver'), mb_substr((string) $error, 0, 255), $m['id']]);
            $failed++;
        }
    }
    return [$sent, $failed];
}

/** Returns [ok, providerRef|null, error|null]. */
function message_driver_send(string $channel, string $to, string $body): array
{
    switch (config('messaging.driver')) {
        case 'log':
            $dir = (string) config('messaging.log_dir');
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
                return [false, null, 'log folder not writable'];
            }
            $line = sprintf("[%s] %s to %s: %s\n", date('Y-m-d H:i:s'), strtoupper($channel), $to, $body);
            $ok = file_put_contents($dir . '/messages.log', $line, FILE_APPEND | LOCK_EX) !== false;
            return [$ok, $ok ? 'log-' . bin2hex(random_bytes(4)) : null, $ok ? null : 'could not write log'];

        case 'twilio':
            return twilio_send($channel, $to, $body);

        default:
            return [false, null, 'unknown messaging driver'];
    }
}

/**
 * Twilio Programmable Messaging: POST /2010-04-01/Accounts/{SID}/Messages.json
 * with To, From and Body, using the account SID and auth token (HTTP basic auth).
 * WhatsApp uses the same endpoint with "whatsapp:" prefixed numbers.
 */
function twilio_send(string $channel, string $to, string $body): array
{
    $sid   = (string) config('messaging.twilio.account_sid');
    $token = (string) config('messaging.twilio.auth_token');
    $from  = (string) config($channel === 'whatsapp' ? 'messaging.twilio.whatsapp_from' : 'messaging.twilio.sms_from');
    if ($sid === '' || $token === '' || $from === '') {
        return [false, null, 'Twilio is not configured for ' . $channel];
    }
    if ($channel === 'whatsapp') {
        $to = 'whatsapp:' . $to;
        $from = str_starts_with($from, 'whatsapp:') ? $from : 'whatsapp:' . $from;
    }
    $ch = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['To' => $to, 'From' => $from, 'Body' => $body]),
        CURLOPT_USERPWD        => $sid . ':' . $token,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = is_string($resp) ? json_decode($resp, true) : null;
    if ($code >= 200 && $code < 300 && isset($data['sid'])) {
        return [true, (string) $data['sid'], null];
    }
    return [false, null, 'Twilio HTTP ' . $code . ': ' . (string) ($data['message'] ?? 'request failed')];
}
