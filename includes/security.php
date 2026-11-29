<?php
/**
 * Security helpers: production configuration checks, response headers,
 * one-time SMS codes, payout holds and the admin audit log.
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Production configuration and headers
// ---------------------------------------------------------------------------

function is_production(): bool
{
    return config('env') === 'production';
}

/** Settings that are fine on a laptop but unsafe on a live server. */
function production_config_problems(): array
{
    $problems = [];
    if (config('debug')) {
        $problems[] = 'debug is on (error details would be shown to visitors)';
    }
    if (config('db.user') === 'root' || (string) config('db.password') === '') {
        $problems[] = 'the database uses the root user or an empty password (set AGRIPLEX_DB_USER / AGRIPLEX_DB_PASS)';
    }
    if (config('payments.provider') === 'sandbox') {
        $problems[] = 'payments are in sandbox mode, so no real money would be collected (set AGRIPLEX_PAYMENT_PROVIDER=paynow)';
    }
    if (config('ai.enabled') && (config('ai.token') === 'dev-ai-token-change-me' || strlen((string) config('ai.token')) < 24)) {
        $problems[] = 'the AI service token is the default or too short (set AGRIPLEX_AI_TOKEN to 24+ random characters)';
    }
    if (!str_starts_with((string) config('app_url'), 'https://')) {
        $problems[] = 'app_url is not https:// (set AGRIPLEX_APP_URL)';
    }
    if (strlen((string) config('app_key')) < 32) {
        $problems[] = 'AGRIPLEX_APP_KEY is missing or shorter than 32 characters (it encrypts two-factor secrets)';
    }
    if (!config('messaging.enabled') || config('messaging.driver') === 'log') {
        $problems[] = 'SMS/WhatsApp messaging only writes to a log file, so buyers would not be warned before payments are released (set AGRIPLEX_MESSAGING_DRIVER)';
    }
    return $problems;
}

/** Refuse to run a production site with unsafe settings. */
function enforce_production_config(): void
{
    if (!is_production() || !($problems = production_config_problems())) {
        return;
    }
    error_log('Agriplex refused to start: ' . implode('; ', $problems));
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Agriplex is not configured safely for production:\n - " . implode("\n - ", $problems) . "\n");
        exit(1);
    }
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Agriplex is temporarily unavailable. (Server configuration problem: see the error log.)\n");
}

/** True when the request arrived over HTTPS (directly, or via a trusted proxy). */
function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), (array) config('trusted_proxies', []), true)
        && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function send_security_headers(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(self)');
    // No inline scripts anywhere: every script is a file under /assets/js.
    // form-action allows Paynow because checkout forms redirect there.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
        . "font-src 'self'; connect-src 'self'; form-action 'self' https://www.paynow.co.zw; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    if (is_production() || request_is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// ---------------------------------------------------------------------------
// One-time SMS codes (phone numbers and payout wallets)
// ---------------------------------------------------------------------------

const PHONE_CODE_MINUTES      = 10;
const PHONE_CODE_MAX_PER_HOUR = 3;
const PHONE_CODE_MAX_ATTEMPTS = 5;

/**
 * Text a 6-digit code to $target (a Zimbabwean mobile number).
 * $purpose: 'phone' (login number) or 'payout' (mobile money wallet).
 * Returns an error message, or null when the code was queued.
 */
function send_phone_code(int $userId, string $purpose, string $target): ?string
{
    $local = normalise_zw_mobile($target);
    if ($local === null) {
        return 'Enter a valid Zimbabwean mobile number, e.g. 0771234567.';
    }
    $recent = db()->prepare('SELECT COUNT(*) FROM phone_codes WHERE user_id = ? AND purpose = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    $recent->execute([$userId, $purpose]);
    if ((int) $recent->fetchColumn() >= PHONE_CODE_MAX_PER_HOUR) {
        return 'Too many codes sent. Please wait an hour and try again.';
    }
    if (!rate_allow('sms', ['global' => 'all'])) {
        return 'We cannot send codes right now. Please try again later.';
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare(
        'INSERT INTO phone_codes (user_id, purpose, target, code_hash, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . PHONE_CODE_MINUTES . ' MINUTE)'
    )->execute([$userId, $purpose, $local, password_hash($code, PASSWORD_DEFAULT)]);

    $what = match ($purpose) {
        'payout' => 'confirm this number for Agriplex payouts',
        'reset'  => 'reset your Agriplex password',
        default  => 'confirm your Agriplex phone number',
    };
    // Codes always go by SMS to the number being checked, whatever the user's alert settings.
    db()->prepare("INSERT INTO outbound_messages (user_id, channel, to_number, body) VALUES (?, 'sms', ?, ?)")
        ->execute([$userId, e164_zw($local), "Agriplex code: $code. Use it to $what. It expires in " . PHONE_CODE_MINUTES . ' minutes. Never share it with anyone.']);
    return null;
}

/**
 * Check a code. Returns [error|null, verified number|null].
 * On success the code is used up and the account is updated.
 */
function verify_phone_code(int $userId, string $purpose, string $code): array
{
    $s = db()->prepare(
        'SELECT * FROM phone_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1'
    );
    $s->execute([$userId, $purpose]);
    $row = $s->fetch();
    if (!$row) {
        return ['That code has expired. Ask for a new one.', null];
    }
    if ((int) $row['attempts'] >= PHONE_CODE_MAX_ATTEMPTS) {
        return ['Too many wrong codes. Ask for a new one.', null];
    }
    if (!preg_match('/^\d{6}$/', trim($code)) || !password_verify(trim($code), $row['code_hash'])) {
        db()->prepare('UPDATE phone_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        return ['That code is not correct.', null];
    }

    if ($purpose === 'phone') {
        $taken = db()->prepare('SELECT 1 FROM users WHERE login_phone = ? AND id <> ?');
        $taken->execute([$row['target'], $userId]);
        if ($taken->fetchColumn()) {
            return ['That mobile number is already used to log in to another account.', null];
        }
        db()->prepare('UPDATE users SET login_phone = ?, phone_verified_at = NOW() WHERE id = ?')->execute([$row['target'], $userId]);
    } elseif ($purpose === 'payout') {
        // Only verifies the wallet if it is still the payout number on file.
        $u = db()->prepare("UPDATE users SET payout_verified_at = NOW() WHERE id = ? AND payout_account = ? AND payout_method IN ('ecocash', 'onemoney', 'innbucks')");
        $u->execute([$userId, $row['target']]);
        if (!$u->rowCount()) {
            return ['Your payout number has changed since this code was sent. Ask for a new one.', null];
        }
    }
    db()->prepare('UPDATE phone_codes SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);
    return [null, $row['target']];
}

/** The number awaiting a code for this purpose, if a live code exists. */
function pending_phone_code_target(int $userId, string $purpose): ?string
{
    $s = db()->prepare(
        'SELECT target FROM phone_codes WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() AND attempts < ? ORDER BY id DESC LIMIT 1'
    );
    $s->execute([$userId, $purpose, PHONE_CODE_MAX_ATTEMPTS]);
    $t = $s->fetchColumn();
    return $t === false ? null : (string) $t;
}

// ---------------------------------------------------------------------------
// Payout safety
// ---------------------------------------------------------------------------

const PAYOUT_CHANGE_HOLD_HOURS = 24;

/**
 * Why a payout to this user's saved payout details must wait for an admin,
 * or null when it can be sent automatically.
 */
function payout_hold_reason(array $user): ?string
{
    if (!empty($user['payout_changed_at']) && strtotime((string) $user['payout_changed_at']) > time() - PAYOUT_CHANGE_HOLD_HOURS * 3600) {
        return 'Payout details changed less than ' . PAYOUT_CHANGE_HOLD_HOURS . ' hours ago: call the user on their old number to confirm before sending.';
    }
    if (empty($user['payout_verified_at'])) {
        return ($user['payout_method'] ?? '') === 'bank'
            ? 'Bank details have not been checked by staff yet.'
            : 'The mobile money number has not been confirmed with an SMS code yet.';
    }
    return null;
}

// ---------------------------------------------------------------------------
// Admin audit log
// ---------------------------------------------------------------------------

function log_admin_action(array $admin, string $action, string $targetType, ?int $targetId, string $detail = ''): void
{
    db()->prepare('INSERT INTO admin_actions (admin_id, action, target_type, target_id, detail, ip) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$admin['id'], $action, $targetType, $targetId, mb_substr($detail, 0, 500), client_ip()]);
}

function recent_admin_actions(int $limit = 100): array
{
    return db()->query(
        'SELECT a.*, u.name AS admin_name FROM admin_actions a JOIN users u ON u.id = a.admin_id ORDER BY a.id DESC LIMIT ' . max(1, min(500, $limit))
    )->fetchAll();
}

// ---------------------------------------------------------------------------
// Rate limits on actions
// ---------------------------------------------------------------------------
// Limits per action are set in config('limits'): for each kind of subject
// ('user', 'ip' or 'global'), [maximum, window in minutes]. They stop one
// person (or a batch of fake accounts on one connection) from flooding the
// site, burning AI credits or running up SMS costs.

/** The subjects an action is counted against: this user, this IP address, and everyone. */
function rate_subjects(?array $user = null): array
{
    $s = ['ip' => PHP_SAPI === 'cli' ? 'cli' : client_ip(), 'global' => 'all'];
    if ($user) {
        $s['user'] = (int) $user['id'];
    }
    return $s;
}

/** True when any of this action's limits has been reached for these subjects (does not count). */
function rate_limited(string $action, array $subjects): bool
{
    foreach ((array) config('limits.' . $action, []) as $type => $rule) {
        if (!isset($subjects[$type]) || !is_array($rule) || count($rule) !== 2) {
            continue;
        }
        [$max, $minutes] = array_map('intval', $rule);
        $s = db()->prepare('SELECT COUNT(*) FROM rate_events WHERE action = ? AND subject = ? AND created_at > NOW() - INTERVAL ? MINUTE');
        $s->execute([$action, $type . ':' . $subjects[$type], $minutes]);
        if ((int) $s->fetchColumn() >= $max) {
            return true;
        }
    }
    return false;
}

/** Count one occurrence of an action against each subject that has a limit. */
function rate_record(string $action, array $subjects): void
{
    $ins = db()->prepare('INSERT INTO rate_events (action, subject) VALUES (?, ?)');
    foreach ((array) config('limits.' . $action, []) as $type => $rule) {
        if (isset($subjects[$type])) {
            $ins->execute([$action, $type . ':' . $subjects[$type]]);
        }
    }
}

/** Check and count in one go. Returns true when the action may go ahead. */
function rate_allow(string $action, array $subjects): bool
{
    if (rate_limited($action, $subjects)) {
        return false;
    }
    rate_record($action, $subjects);
    return true;
}

/** Remove counters older than the longest window (one week). */
function prune_rate_events(): int
{
    return db()->exec('DELETE FROM rate_events WHERE created_at < NOW() - INTERVAL 7 DAY') ?: 0;
}

/** Stop the request with "429 Too Many Requests". */
function rate_limit_exit(string $message = 'You are doing that too often. Please wait a while and try again.'): never
{
    http_response_code(429);
    header('Retry-After: 600');
    exit($message);
}
