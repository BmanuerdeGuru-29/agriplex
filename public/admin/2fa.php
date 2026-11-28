<?php
/**
 * Two-factor login setup for admins. Admin accounts are sent here until it is
 * set up, and cannot turn it off.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('admin');
$enabled = mfa_enabled($me);
$errors = [];
$newCodes = $_SESSION['new_recovery_codes'] ?? null;
unset($_SESSION['new_recovery_codes']);

if (!$enabled && empty($_SESSION['totp_setup_secret'])) {
    $_SESSION['totp_setup_secret'] = totp_new_secret();
}

if (is_post()) {
    csrf_check();
    if (!$enabled && input('action') === 'enable') {
        $secret = (string) $_SESSION['totp_setup_secret'];
        $step = totp_match($secret, input('code'));
        if ($step === null) {
            $errors[] = 'That code does not match. Check the key was typed exactly and that your phone clock is set automatically.';
        } else {
            $_SESSION['new_recovery_codes'] = enable_mfa((int) $me['id'], $secret, $step);
            unset($_SESSION['totp_setup_secret']);
            mark_mfa_fresh();
            log_admin_action($me, 'mfa.enable', 'user', (int) $me['id']);
            flash('success', 'Two-factor login is on.');
            redirect('/admin/2fa.php');
        }
    } elseif ($enabled && input('action') === 'new_codes') {
        if ($err = mfa_check_code($me, input('code'))) {
            $errors[] = $err;
        } else {
            mark_mfa_fresh();
            $_SESSION['new_recovery_codes'] = new_recovery_codes((int) $me['id']);
            log_admin_action($me, 'mfa.new_recovery_codes', 'user', (int) $me['id']);
            flash('success', 'New recovery codes created. The old ones no longer work.');
            redirect('/admin/2fa.php');
        }
    }
}

$pageTitle = 'Two-factor login';
require __DIR__ . '/../../includes/header.php';
if ($enabled) {
    require __DIR__ . '/nav.php';
}
?>
<section class="card medium">
    <h1>Two-factor login</h1>
    <?php if ($errors): ?>
        <div class="flash flash-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <?php if ($newCodes): ?>
        <div class="callout card recovery-codes">
            <h2>Save your recovery codes now</h2>
            <p>If you lose your phone, each of these logs you in once. They will not be shown again. Write them down or print this page and keep it somewhere safe.</p>
            <ul><?php foreach ($newCodes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if (!$enabled): ?>
        <p>Admin accounts can move money, so they need a code from an authenticator app as well as the password. Use any authenticator app, for example Google Authenticator, Microsoft Authenticator or Aegis.</p>
        <ol class="setup-steps">
            <li>In the app, add an account and choose <strong>Enter a setup key</strong>. On this phone you can also tap
                <a href="<?= e(totp_uri($_SESSION['totp_setup_secret'], (string) ($me['email'] ?? $me['login_phone']))) ?>">open in authenticator app</a>.</li>
            <li>Account name: <strong><?= e(config('app_name')) ?></strong>. Key:
                <code class="setup-key"><?= e(implode(' ', str_split($_SESSION['totp_setup_secret'], 4))) ?></code>
                (time-based).</li>
            <li>Enter the 6-digit code the app shows.</li>
        </ol>
        <form method="post" class="code-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="enable">
            <label>Code from the app <input type="text" name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code"></label>
            <button class="btn" type="submit">Turn on two-factor login</button>
        </form>
    <?php else: ?>
        <p>✓ Two-factor login is on since <?= e(fmt_datetime($me['totp_enabled_at'])) ?>.
            Recovery codes left: <strong><?= recovery_codes_left((int) $me['id']) ?></strong> of <?= RECOVERY_CODE_COUNT ?>.</p>
        <?php if (recovery_codes_left((int) $me['id']) < 3): ?>
            <p class="flash flash-error">You have few or no recovery codes. Create new ones now, or you could be locked out if you lose your phone.</p>
        <?php endif; ?>
        <p class="muted small">Lost your phone and used a recovery code? Set up the app again by asking another admin to reset your two-factor login, or create new recovery codes below while you still have the app.</p>
        <form method="post" class="code-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="new_codes">
            <label>Code from the app <input type="text" name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code"></label>
            <button class="btn btn-outline" type="submit">Create new recovery codes</button>
        </form>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
