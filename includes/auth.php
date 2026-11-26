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
            if ($row && $row['status'] === 'active') {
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
    return $u;
}

/**
 * Attempt a login. Returns an error message, or null on success.
 */
function attempt_login(string $email, string $password): ?string
{
    // Basic throttling: 5 failed attempts per session lock login for 5 minutes.
    $lock = $_SESSION['login_lock_until'] ?? 0;
    if ($lock > time()) {
        return 'Too many failed attempts. Please wait a few minutes and try again.';
    }

    // Log in with an email address or a Zimbabwean mobile number.
    $phone = str_contains($email, '@') ? null : normalise_zw_mobile($email);
    $stmt = $phone !== null
        ? db()->prepare('SELECT * FROM users WHERE login_phone = ?')
        : db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$phone ?? mb_strtolower($email)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $_SESSION['login_failures'] = ($_SESSION['login_failures'] ?? 0) + 1;
        if ($_SESSION['login_failures'] >= 5) {
            $_SESSION['login_lock_until'] = time() + 300;
            $_SESSION['login_failures'] = 0;
        }
        return 'Incorrect email/phone or password.';
    }
    if ($user['status'] !== 'active') {
        return 'This account has been suspended. Please contact support.';
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    unset($_SESSION['acting_agent_id'], $_SESSION['agent_session_id']);
    if (empty($_SESSION['lang']) || $user['language'] !== 'en') {
        $_SESSION['lang'] = $user['language'];
    }
    unset($_SESSION['login_failures'], $_SESSION['login_lock_until']);
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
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

/** Only allow redirects to local paths after login. */
function safe_next(string $next): string
{
    return (str_starts_with($next, '/') && !str_starts_with($next, '//')) ? $next : '';
}
