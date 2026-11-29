<?php
/**
 * Forgotten password: a 6-digit code is texted to the account's mobile number,
 * then the user chooses a new password. Works for accounts without email.
 *
 * The page answers the same way whether or not an account exists, so it
 * cannot be used to find out who has an account.
 */
require __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect('/profile.php');
}

$error = null;
$identifier = '';
$pending = $_SESSION['reset'] ?? null;
if ($pending && $pending['at'] < time() - RESET_PENDING_MINUTES * 60) {
    unset($_SESSION['reset']);
    $pending = null;
}

if (is_post()) {
    csrf_check();
    $action = input('action');

    if ($action === 'start') {
        $identifier = input('identifier');
        if ($identifier === '') {
            $error = t('reset.need_identifier');
        } elseif (!rate_allow('reset', rate_subjects())) {
            $error = t('reset.too_many');
        } else {
            $found = find_reset_account($identifier);
            // A code is sent only if the account exists; the reply is the same either way.
            $id = null;
            if ($found) {
                [$user, $number] = $found;
                if (send_phone_code((int) $user['id'], 'reset', $number) === null) {
                    $id = (int) $user['id'];
                }
            }
            $_SESSION['reset'] = ['id' => $id, 'at' => time()];
            redirect('/reset.php');
        }
    } elseif ($action === 'finish' && $pending) {
        $password = (string) ($_POST['password'] ?? '');
        if ($password !== (string) ($_POST['password_confirm'] ?? '')) {
            $error = t('reset.mismatch');
        } elseif ($pending['id'] === null) {
            $error = t('reset.wrong_code'); // no account: behave like a wrong code
        } elseif ($err = complete_password_reset((int) $pending['id'], input('code'), $password)) {
            $error = $err;
        } else {
            unset($_SESSION['reset']);
            flash('success', t('reset.done'));
            redirect('/login.php');
        }
    } elseif ($action === 'restart') {
        unset($_SESSION['reset']);
        redirect('/reset.php');
    }
}

$pageTitle = t('reset.title');
require __DIR__ . '/../includes/header.php';
?>
<section class="card narrow">
    <h1><?= e(t('reset.title')) ?></h1>
    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$pending): ?>
        <p><?= e(t('reset.lead')) ?></p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="start">
            <label><?= e(t('reset.identifier')) ?>
                <input type="text" name="identifier" value="<?= e($identifier) ?>" required autofocus autocomplete="username" placeholder="0771234567">
            </label>
            <button class="btn btn-block" type="submit"><?= e(t('reset.send')) ?></button>
        </form>
    <?php else: ?>
        <p><?= e(t('reset.sent')) ?></p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="finish">
            <label><?= e(t('reset.code')) ?>
                <input type="text" name="code" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code">
            </label>
            <label><?= e(t('reset.new_password')) ?>
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
            </label>
            <label><?= e(t('reset.confirm_password')) ?>
                <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
            </label>
            <button class="btn btn-block" type="submit"><?= e(t('reset.save')) ?></button>
        </form>
        <form method="post" class="center">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="restart">
            <button class="link-button" type="submit"><?= e(t('reset.again')) ?></button>
        </form>
    <?php endif; ?>
    <p class="muted small"><?= e(t('reset.help')) ?></p>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
