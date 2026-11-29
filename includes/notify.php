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
 *   'log'    - write messages to storage/logs/messages-YYYY-MM-DD.log (default, for
 *              development; refused in production). Numbers are masked and
 *              files are deleted after messaging.log_keep_days.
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

/** Today's message log file (one file per day). */
function message_log_path(?string $date = null): string
{
    return config('messaging.log_dir') . '/messages-' . ($date ?? date('Y-m-d')) . '.log';
}

/** +263771234567 -> +26377***4567, for logs and screens that do not need the full number. */
function mask_phone(string $number): string
{
    return preg_match('/^(\+?\d{5})(\d+)(\d{4})$/', $number, $m) ? $m[1] . str_repeat('*', strlen($m[2])) . $m[3] : '***';
}

/** Hide one-time codes in a message ("Agriplex code: 123456" -> "Agriplex code: ******"). */
function redact_codes(string $body): string
{
    return (string) preg_replace('/(code:?\s*)\d{6}\b/i', '$1******', $body);
}

/**
 * Remove personal data that is no longer needed: message logs older than
 * messaging.log_keep_days, the text and full numbers of sent messages after
 * messaging.keep_message_days, and used or expired SMS codes.
 * Returns a short summary.
 */
function prune_message_data(): string
{
    $keepLogs = max(1, (int) config('messaging.log_keep_days', 14));
    $files = 0;
    foreach (glob(config('messaging.log_dir') . '/messages*.log') ?: [] as $f) {
        if (filemtime($f) < time() - $keepLogs * 86400 && @unlink($f)) {
            $files++;
        }
    }
    $keepRows = max(1, (int) config('messaging.keep_message_days', 30));
    $rows = db()->exec(
        "UPDATE outbound_messages SET body = '[removed]', to_number = CONCAT(LEFT(to_number, 6), '***', RIGHT(to_number, 4))
         WHERE status <> 'queued' AND body <> '[removed]' AND created_at < NOW() - INTERVAL $keepRows DAY"
    ) ?: 0;
    $codes = db()->exec('DELETE FROM phone_codes WHERE expires_at < NOW() - INTERVAL 1 DAY') ?: 0;
    return "$files old log file(s), $rows old message(s) cleared, $codes old code(s) deleted";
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
            // One-time codes are not kept once sent.
            db()->prepare("UPDATE outbound_messages SET status = 'sent', attempts = ?, provider = ?, provider_ref = ?, sent_at = NOW(), error = NULL, body = ? WHERE id = ?")
                ->execute([$attempts, config('messaging.driver'), $ref, redact_codes($m['body']), $m['id']]);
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
            $line = sprintf("[%s] %s to %s: %s\n", date('Y-m-d H:i:s'), strtoupper($channel), mask_phone($to), str_replace(["\r", "\n"], ' ', $body));
            $ok = file_put_contents(message_log_path(), $line, FILE_APPEND | LOCK_EX) !== false;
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
