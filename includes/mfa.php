<?php
/**
 * Two-factor authentication with authenticator apps (TOTP, RFC 6238: 6 digits,
 * 30-second steps, SHA-1), as used by Google Authenticator, Microsoft
 * Authenticator, Aegis and others. Required for admins.
 *
 * Secrets are encrypted with AES-256-GCM using AGRIPLEX_APP_KEY when it is set
 * (required in production). Recovery codes are stored as password hashes.
 */

declare(strict_types=1);

const TOTP_STEP          = 30;
const TOTP_DIGITS        = 6;
const MFA_FRESH_MINUTES  = 10;  // how long a code check counts for sensitive actions
const MFA_PENDING_SECONDS = 300; // time allowed between password and code at login
const RECOVERY_CODE_COUNT = 8;

// ---------------------------------------------------------------------------
// TOTP
// ---------------------------------------------------------------------------

function base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bytes) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode(string $text): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $text = strtoupper(preg_replace('/[\s=-]/', '', $text));
    $bits = '';
    foreach (str_split($text) as $c) {
        $i = strpos($alphabet, $c);
        if ($i === false) {
            return '';
        }
        $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20)); // 160 bits, 32 characters
}

/** The code for a base32 secret at a given 30-second step (default: now). */
function totp_code(string $secret, ?int $step = null): string
{
    $step ??= intdiv(time(), TOTP_STEP);
    $hash = hash_hmac('sha1', pack('J', $step), base32_decode($secret), true);
    $offset = ord($hash[19]) & 0x0f;
    $value = ((ord($hash[$offset]) & 0x7f) << 24) | (ord($hash[$offset + 1]) << 16)
        | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
    return str_pad((string) ($value % (10 ** TOTP_DIGITS)), TOTP_DIGITS, '0', STR_PAD_LEFT);
}

/**
 * The step a code matches (allowing one step of clock drift either way), or
 * null. Steps at or before $lastStep are refused so a code works only once.
 */
function totp_match(string $secret, string $code, ?int $lastStep = null): ?int
{
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{' . TOTP_DIGITS . '}$/', $code)) {
        return null;
    }
    $now = intdiv(time(), TOTP_STEP);
    foreach ([$now, $now - 1, $now + 1] as $step) {
        if (($lastStep === null || $step > $lastStep) && hash_equals(totp_code($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

/** otpauth:// link that authenticator apps understand (tap on a phone, or type the key). */
function totp_uri(string $secret, string $account): string
{
    $issuer = (string) config('app_name');
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
        . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=' . TOTP_DIGITS . '&period=' . TOTP_STEP;
}

// ---------------------------------------------------------------------------
// Secret storage
// ---------------------------------------------------------------------------

function app_key(): string
{
    return (string) config('app_key');
}

function secret_encrypt(string $plain): string
{
    if (app_key() === '') {
        return 'plain:' . $plain; // development only; production requires AGRIPLEX_APP_KEY
    }
    $iv = random_bytes(12);
    $ct = openssl_encrypt($plain, 'aes-256-gcm', hash('sha256', app_key(), true), OPENSSL_RAW_DATA, $iv, $tag);
    return 'v1:' . base64_encode($iv . $tag . $ct);
}

function secret_decrypt(?string $stored): ?string
{
    if ($stored === null || $stored === '') {
        return null;
    }
    if (str_starts_with($stored, 'plain:')) {
        return substr($stored, 6);
    }
    if (str_starts_with($stored, 'v1:') && app_key() !== '') {
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw !== false && strlen($raw) > 28) {
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', app_key(), true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
            return $plain === false ? null : $plain;
        }
    }
    return null;
}

function totp_secret_for(array $user): ?string
{
    return secret_decrypt($user['totp_secret'] ?? null);
}

function mfa_enabled(array $user): bool
{
    return !empty($user['totp_enabled_at']) && !empty($user['totp_secret']);
}

/** Admins must use two-factor login. */
function mfa_required(array $user): bool
{
    return $user['role'] === 'admin';
}

// ---------------------------------------------------------------------------
// Checking codes
// ---------------------------------------------------------------------------

/**
 * Check an authenticator code (or, when $allowRecovery, a recovery code) for
 * this user. Returns an error message, or null when it is correct. Wrong codes
 * count towards the same database-backed limits as passwords.
 */
function mfa_check_code(array $user, string $code, bool $allowRecovery = false): ?string
{
    $key = 'mfa:' . $user['id'];
    if (login_throttled($key, client_ip())) {
        return 'Too many wrong codes. Please wait 15 minutes and try again.';
    }
    $secret = totp_secret_for($user);
    if ($secret === null) {
        return 'Two-factor login is not set up correctly for this account. Contact another admin.';
    }
    $step = totp_match($secret, $code, $user['totp_last_step'] !== null ? (int) $user['totp_last_step'] : null);
    if ($step !== null) {
        // Only one request can claim a step: blocks reuse of the same code.
        $u = db()->prepare('UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)');
        $u->execute([$step, $user['id'], $step]);
        if ($u->rowCount()) {
            record_login_attempt($key, true);
            return null;
        }
    }
    if ($allowRecovery && use_recovery_code((int) $user['id'], $code)) {
        record_login_attempt($key, true);
        return null;
    }
    record_login_attempt($key, false);
    $reused = $step !== null || totp_match($secret, $code) !== null; // right code, but its step was already used
    return $reused ? 'That code was already used. Wait for the next one.' : 'That code is not correct.';
}

function mark_mfa_fresh(): void
{
    $_SESSION['mfa_at'] = time();
}

/** True when the user entered a code within the last MFA_FRESH_MINUTES. */
function mfa_fresh(): bool
{
    return ($_SESSION['mfa_at'] ?? 0) > time() - MFA_FRESH_MINUTES * 60;
}

/**
 * For sensitive actions: passes when a code was checked recently, otherwise
 * checks the code sent with the form. Returns an error message or null.
 */
function require_fresh_mfa(array $user, string $code): ?string
{
    if (mfa_fresh()) {
        return null;
    }
    if (trim($code) === '') {
        return 'Enter the 6-digit code from your authenticator app to do this.';
    }
    $fresh = db()->prepare('SELECT * FROM users WHERE id = ?');
    $fresh->execute([$user['id']]);
    if ($err = mfa_check_code($fresh->fetch(), $code)) {
        return $err;
    }
    mark_mfa_fresh();
    return null;
}

// ---------------------------------------------------------------------------
// Recovery codes
// ---------------------------------------------------------------------------

/** Replace a user's recovery codes; returns the new codes (shown once). */
function new_recovery_codes(int $userId): array
{
    $codes = [];
    db()->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$userId]);
    $ins = db()->prepare('INSERT INTO recovery_codes (user_id, code_hash) VALUES (?, ?)');
    for ($i = 0; $i < RECOVERY_CODE_COUNT; $i++) {
        $code = strtolower(bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)));
        $ins->execute([$userId, password_hash($code, PASSWORD_DEFAULT)]);
        $codes[] = $code;
    }
    return $codes;
}

function use_recovery_code(int $userId, string $code): bool
{
    $code = strtolower(trim($code));
    if (!preg_match('/^[0-9a-f]{6}-[0-9a-f]{6}$/', $code)) {
        return false;
    }
    $rows = db()->prepare('SELECT id, code_hash FROM recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $rows->execute([$userId]);
    foreach ($rows->fetchAll() as $r) {
        if (password_verify($code, $r['code_hash'])) {
            $u = db()->prepare('UPDATE recovery_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
            $u->execute([$r['id']]);
            return $u->rowCount() === 1;
        }
    }
    return false;
}

function recovery_codes_left(int $userId): int
{
    $s = db()->prepare('SELECT COUNT(*) FROM recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $s->execute([$userId]);
    return (int) $s->fetchColumn();
}

/** Turn on two-factor login with a confirmed secret; returns the recovery codes. */
function enable_mfa(int $userId, string $secret, int $step): array
{
    db()->prepare('UPDATE users SET totp_secret = ?, totp_enabled_at = NOW(), totp_last_step = ? WHERE id = ?')
        ->execute([secret_encrypt($secret), $step, $userId]);
    return new_recovery_codes($userId);
}
