<?php
require __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$error = null;
$email = '';
$next  = safe_next(query('next', input('next')));

if (is_post()) {
    csrf_check();
    $email = input('email');
    $error = attempt_login($email, (string) ($_POST['password'] ?? ''));
    if ($error === null && login_pending_mfa()) {
        redirect('/login_2fa.php', array_filter(['next' => $next]));
    }
    if ($error === null) {
        flash('success', 'Welcome back!');
        if ($next !== '') {
            header('Location: ' . $next); // already a full local path, including base_url
            exit;
        }
        redirect('/dashboard.php');
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/../includes/header.php';
?>
<section class="card narrow">
    <h1>Log in</h1>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label>Email or mobile number
            <input type="text" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username" placeholder="you@example.com or 0771234567">
        </label>
        <label>Password
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button class="btn btn-block" type="submit">Log in</button>
        <p class="muted center">New to Agriplex? <a href="<?= e(url('/register.php')) ?>">Create an account</a></p>
    </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
