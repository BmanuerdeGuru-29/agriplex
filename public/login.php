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
        flash('success', t('login.welcome_back'));
        if ($next !== '') {
            header('Location: ' . $next); // already a full local path, including base_url
            exit;
        }
        redirect('/dashboard.php');
    }
}

$pageTitle = t('login.title');
require __DIR__ . '/../includes/header.php';
?>
<section class="card narrow">
    <h1><?= e(t('login.title')) ?></h1>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <label><?= e(t('login.identifier')) ?>
            <input type="text" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username" placeholder="you@example.com or 0771234567">
        </label>
        <label><?= e(t('login.password')) ?>
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button class="btn btn-block" type="submit"><?= e(t('login.submit')) ?></button>
        <p class="center"><a href="<?= e(url('/reset.php')) ?>"><?= e(t('reset.link')) ?></a></p>
        <p class="muted center"><?= e(t('login.new')) ?> <a href="<?= e(url('/register.php')) ?>"><?= e(t('login.create')) ?></a></p>
    </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
