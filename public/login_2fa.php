<?php
/** Second login step for accounts with two-factor login: the authenticator code. */
require __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}
$pending = login_pending_mfa();
if ($pending === null) {
    flash('info', 'Please log in again.');
    redirect('/login.php');
}

$error = null;
$next = safe_next(query('next', input('next')));
if (is_post()) {
    csrf_check();
    $error = attempt_mfa_login(input('code'));
    if ($error === null) {
        flash('success', 'Welcome back!');
        if ($next !== '') {
            header('Location: ' . $next);
            exit;
        }
        redirect('/dashboard.php');
    }
}

$pageTitle = 'Two-factor login';
require __DIR__ . '/../includes/header.php';
?>
<section class="card narrow">
    <h1>Enter your code</h1>
    <p>Open your authenticator app and enter the 6-digit code for <strong><?= e(config('app_name')) ?></strong>.</p>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label>Authenticator code
            <input type="text" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="13" class="code-input" placeholder="123456">
        </label>
        <button class="btn btn-block" type="submit">Log in</button>
    </form>
    <p class="muted small">Lost your phone? Enter one of your recovery codes (like <code>a1b2c3-d4e5f6</code>) instead. Each works once.</p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
