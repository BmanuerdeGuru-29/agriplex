<?php
/**
 * Authentication and role-based access control.
 */

declare(strict_types=1);

/**
 * The field agent behind the current session when they are working on a
 * farmer's account in assisted mode, or null.
 */
function acting_agent(): ?array
{
    static $agent = false;
    if ($agent === false) {
        $agent = null;
        if (!empty($_SESSION['acting_agent_id'])) {
            $s = db()->prepare("SELECT * FROM users WHERE id = ? AND role = 'agent' AND status = 'active'");
            $s->execute([$_SESSION['acting_agent_id']]);
            $agent = $s->fetch() ?: null;
        }
    }
    return $agent;
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $row = $stmt->fetch();
            // A password change (e.g. a reset after a lost phone) ends every session
            // that started before it: each session remembers the change it began with.
            $stale = $row && $row['password_changed_at'] !== null
                && ($_SESSION['pw_changed_at'] ?? null) !== $row['password_changed_at'];
            if ($row && $row['status'] === 'active' && !$stale) {
                $user = $row;
            } else {
                unset($_SESSION['user_id']);
            }
        }
    }
    return $user;
}

function user_id(): ?int
{
    $u = current_user();
    return $u ? (int) $u['id'] : null;
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

/** Require a logged-in user, optionally with one of the given roles. */
function require_login(string ...$roles): array
{
    $u = current_user();
    if ($u === null) {
        flash('info', 'Please log in to continue.');
        redirect('/login.php', ['next' => $_SERVER['REQUEST_URI'] ?? '/']);
    }
    if ($roles && !in_array($u['role'], $roles, true)) {
        abort(403, 'You do not have access to this page.');
    }
    // Admins must set up two-factor login before doing anything else.
    if (mfa_required($u) && !mfa_enabled($u) && basename($_SERVER['SCRIPT_NAME'] ?? '') !== '2fa.php') {
        flash('info', 'Set up two-factor login to continue. Admin accounts need it.');
        redirect('/admin/2fa.php');
    }
    return $u;
}

/**
 * Attempt a login. Returns an error message, or null when the password is
 * right. For accounts with two-factor login the user is not logged in yet:
 * login_pending_mfa() is then true and the code is checked on /login_2fa.php.
 */
function attempt_login(string $email, string $password): ?string
{
    // Log in with an email address or a Zimbabwean mobile number.
    $phone = str_contains($email, '@') ? null : normalise_zw_mobile($email);
    $identifier = mb_substr($phone ?? mb_strtolower(trim($email)), 0, 190);

    // Throttling is stored in the database, so clearing cookies does not reset it.
    if (login_throttled($identifier, client_ip())) {
        return t('login.throttled');
    }

    $stmt = $phone !== null
        ? db()->prepare('SELECT * FROM users WHERE login_phone = ?')
        : db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$identifier]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        record_login_attempt($identifier, false);
        return t('login.wrong');
    }
    if ($user['status'] !== 'active') {
        return t('login.suspended');
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    if (mfa_enabled($user)) {
        session_regenerate_id(true);
        $_SESSION['mfa_pending'] = ['id' => (int) $user['id'], 'identifier' => $identifier, 'at' => time()];
        return null;
    }
    complete_login($user, $identifier);
    return null;
}

/** The account waiting for its two-factor code, or null. */
function login_pending_mfa(): ?array
{
    $p = $_SESSION['mfa_pending'] ?? null;
    if (!$p || $p['at'] < time() - MFA_PENDING_SECONDS) {
        unset($_SESSION['mfa_pending']);
        return null;
    }
    $s = db()->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
    $s->execute([$p['id']]);
    return $s->fetch() ?: null;
}

/** Check the second step of a two-factor login. Returns an error or null. */
function attempt_mfa_login(string $code): ?string
{
    $user = login_pending_mfa();
    if ($user === null) {
        return 'Your login timed out. Please enter your password again.';
    }
    if ($err = mfa_check_code($user, $code, true)) {
        return $err;
    }
    $identifier = $_SESSION['mfa_pending']['identifier'];
    unset($_SESSION['mfa_pending']);
    complete_login($user, $identifier);
    mark_mfa_fresh();
    return null;
}

function complete_login(array $user, string $identifier): void
{
    record_login_attempt($identifier, true);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['login_at'] = $_SESSION['last_seen'] = time();
    $_SESSION['pw_changed_at'] = $user['password_changed_at'] ?? null;
    unset($_SESSION['acting_agent_id'], $_SESSION['agent_session_id']);
    if (empty($_SESSION['lang']) || $user['language'] !== 'en') {
        $_SESSION['lang'] = $user['language'];
    }
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
}

/** Failed logins allowed per account, and per IP address, within LOGIN_WINDOW_MINUTES. */
const LOGIN_MAX_PER_ACCOUNT = 5;
const LOGIN_MAX_PER_IP      = 30;
const LOGIN_WINDOW_MINUTES  = 15;

/**
 * True when this account (email/phone) or this IP address has had too many
 * failed logins recently. Failures before the account's last successful
 * login do not count.
 */
function login_throttled(string $identifier, string $ip): bool
{
    $s = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE identifier = ? AND succeeded = 0 AND created_at > NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE
           AND created_at > COALESCE((SELECT MAX(created_at) FROM login_attempts WHERE identifier = ? AND succeeded = 1), \'1970-01-01\')'
    );
    $s->execute([$identifier, $identifier]);
    if ((int) $s->fetchColumn() >= LOGIN_MAX_PER_ACCOUNT) {
        return true;
    }
    $s = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND succeeded = 0 AND created_at > NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE'
    );
    $s->execute([$ip]);
    return (int) $s->fetchColumn() >= LOGIN_MAX_PER_IP;
}

function record_login_attempt(string $identifier, bool $succeeded): void
{
    db()->prepare('INSERT INTO login_attempts (identifier, ip, succeeded) VALUES (?, ?, ?)')
        ->execute([$identifier, client_ip(), $succeeded ? 1 : 0]);
}

/** Remove login records older than a day (called from cron/daily.php). */
function prune_login_attempts(): int
{
    return db()->exec('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
}

/**
 * The client's IP address. X-Forwarded-For is only trusted when the request
 * comes from a proxy listed in config 'trusted_proxies'; otherwise anyone
 * could send a fake header to dodge the per-IP limit.
 */
function client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (in_array($remote, (array) config('trusted_proxies', []), true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $hops = array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']));
        $last = end($hops);
        if (filter_var($last, FILTER_VALIDATE_IP)) {
            return $last;
        }
    }
    return mb_substr($remote, 0, 45);
}

/**
 * Sign the user out when the session has been idle too long or is older than
 * the maximum age (config 'session'; shorter for admins). Called on every web
 * request before anything reads the logged-in user.
 */
function enforce_session_limits(): void
{
    if (empty($_SESSION['user_id'])) {
        return;
    }
    $now = time();
    if (!isset($_SESSION['role'])) { // sessions from before these limits existed
        $r = db()->prepare('SELECT role FROM users WHERE id = ?');
        $r->execute([$_SESSION['user_id']]);
        $_SESSION['role'] = (string) $r->fetchColumn();
        $_SESSION['login_at'] = $_SESSION['last_seen'] = $now;
    }
    [$idle, $max] = session_limits($_SESSION['role']);
    if ($now - (int) ($_SESSION['last_seen'] ?? $now) > $idle || $now - (int) ($_SESSION['login_at'] ?? $now) > $max) {
        if (!empty($_SESSION['agent_session_id'])) {
            db()->prepare('UPDATE agent_sessions SET ended_at = NOW() WHERE id = ? AND ended_at IS NULL')->execute([$_SESSION['agent_session_id']]);
        }
        $lang = $_SESSION['lang'] ?? null;
        session_regenerate_id(true);
        $_SESSION = $lang ? ['lang' => $lang] : [];
        flash('info', 'You were signed out because you were inactive for a while. Please sign in again.');
        return;
    }
    $_SESSION['last_seen'] = $now;
}

/** [idle seconds, maximum age in seconds] for a role. */
function session_limits(string $role): array
{
    $admin = $role === 'admin';
    return [
        max(60, (int) config($admin ? 'session.admin_idle_minutes' : 'session.idle_minutes', 720) * 60),
        max(3600, (int) config($admin ? 'session.admin_max_hours' : 'session.max_hours', 168) * 3600),
    ];
}

// ---------------------------------------------------------------------------
// Password reset by SMS code
// ---------------------------------------------------------------------------
// Most farmers have no email address, so a reset code is texted to the
// account's mobile number: the confirmed login number if there is one,
// otherwise the phone number on the account. Admins need a confirmed number.

const RESET_PENDING_MINUTES = 15;

/** [user, mobile number] for an email address or mobile number, or null. */
function find_reset_account(string $identifier): ?array
{
    $identifier = trim($identifier);
    if (str_contains($identifier, '@')) {
        $s = db()->prepare("SELECT * FROM users WHERE email = ? AND status = 'active'");
        $s->execute([mb_strtolower($identifier)]);
        $user = $s->fetch() ?: null;
    } else {
        $phone = normalise_zw_mobile($identifier);
        if ($phone === null) {
            return null;
        }
        $s = db()->prepare("SELECT * FROM users WHERE login_phone = ? AND status = 'active'");
        $s->execute([$phone]);
        $user = $s->fetch() ?: null;
        if (!$user) {
            // Not confirmed yet (e.g. signed up and never entered the code):
            // only if exactly one account has this number.
            $s = db()->prepare(
                "SELECT * FROM users WHERE login_phone IS NULL AND status = 'active' AND role <> 'admin'
                   AND RIGHT(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), 9) = ?"
            );
            $s->execute([substr($phone, 1)]);
            $matches = array_values(array_filter($s->fetchAll(), fn ($u) => normalise_zw_mobile((string) $u['phone']) === $phone));
            $user = count($matches) === 1 ? $matches[0] : null;
        }
    }
    if (!$user) {
        return null;
    }
    $number = $user['login_phone'] ?: ($user['role'] === 'admin' ? null : normalise_zw_mobile((string) $user['phone']));
    return $number === null ? null : [$user, $number];
}

/**
 * Finish a reset: check the code, set the new password, confirm the number
 * (the user has just proved they have it) and end every other session.
 * Returns an error message or null.
 */
function complete_password_reset(int $userId, string $code, string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Use at least 8 characters for your new password.';
    }
    [$err, $number] = verify_phone_code($userId, 'reset', $code);
    if ($err) {
        return $err;
    }
    db()->prepare('UPDATE users SET password_hash = ?, password_changed_at = NOW() WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
    $taken = db()->prepare('SELECT 1 FROM users WHERE login_phone = ? AND id <> ?');
    $taken->execute([$number, $userId]);
    if (!$taken->fetchColumn()) {
        db()->prepare('UPDATE users SET login_phone = ?, phone_verified_at = COALESCE(phone_verified_at, NOW()) WHERE id = ? AND (login_phone IS NULL OR login_phone = ?)')
            ->execute([$number, $userId, $number]);
    }
    notify($userId, 'password_changed');
    return null;
}

function logout(): void
{
    if (!empty($_SESSION['agent_session_id'])) {
        db()->prepare('UPDATE agent_sessions SET ended_at = NOW() WHERE id = ? AND ended_at IS NULL')->execute([$_SESSION['agent_session_id']]);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Only allow redirects to local paths after login.
 * Browsers treat "\" like "/" and drop tabs and newlines from URLs, so "/\evil.com"
 * or "/<tab>/evil.com" would leave the site: reject backslashes and control characters.
 */
function safe_next(string $next): string
{
    return preg_match('#^/(?![/\\\\])[^\\\\\x00-\x20\x7f]*$#D', $next) ? $next : '';
}
