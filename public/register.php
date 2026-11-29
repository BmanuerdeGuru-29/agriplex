<?php
require __DIR__ . '/../includes/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$errors = [];
$form = [
    'role'         => query('role', 'farmer'),
    'name'         => '',
    'organization' => '',
    'email'        => '',
    'phone'        => '',
    'district'     => '',
    'state'        => '',
];

if (is_post()) {
    csrf_check();
    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }
    $form['email'] = mb_strtolower($form['email']);
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if (!array_key_exists($form['role'], ROLES)) {
        $errors['role'] = 'Choose an account type.';
    }
    if (mb_strlen($form['name']) < 2 || mb_strlen($form['name']) > 120) {
        $errors['name'] = 'Enter your full name.';
    }
    // Email is optional: most farmers sign up and log in with their mobile number.
    $mobile = normalise_zw_mobile($form['phone']);
    if ($form['email'] !== '' && (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 190)) {
        $errors['email'] = t('reg.bad_email');
    }
    if ($form['email'] === '' && $mobile === null) {
        $errors['phone'] = t('reg.need_mobile');
    } elseif ($form['phone'] !== '' && !preg_match('/^\+?[0-9 ]{7,20}$/', $form['phone'])) {
        $errors['phone'] = t('reg.bad_phone');
    }
    if ($form['district'] === '' || $form['state'] === '') {
        $errors['location'] = 'Enter your district and province.';
    }
    if (!is_string($password) || strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    } elseif ($password !== $confirm) {
        $errors['password_confirm'] = 'Passwords do not match.';
    }

    if (!$errors && rate_limited('register', rate_subjects())) {
        $errors['role'] = 'Too many accounts have been created from this connection recently. Please try again later.';
    }

    if (!$errors && $form['email'] !== '') {
        $exists = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $exists->execute([$form['email']]);
        if ($exists->fetchColumn()) {
            $errors['email'] = t('reg.email_taken');
        }
    }
    if (!$errors && $mobile !== null) {
        $exists = db()->prepare('SELECT 1 FROM users WHERE login_phone = ?');
        $exists->execute([$mobile]);
        if ($exists->fetchColumn()) {
            $errors['phone'] = t('reg.phone_taken');
        }
    }

    if (!$errors) {
        // Phone login is switched on only after the number is confirmed by SMS code,
        // so nobody can claim someone else's number.
        db()->prepare(
            'INSERT INTO users (role, name, organization, email, phone, password_hash, district, state, language)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $form['role'], $form['name'], $form['organization'] ?: null, $form['email'] ?: null,
            $form['phone'] ?: null, password_hash($password, PASSWORD_DEFAULT), $form['district'], $form['state'],
            current_language(),
        ]);
        $newId = (int) db()->lastInsertId();
        rate_record('register', rate_subjects());
        $codeSent = $mobile !== null && send_phone_code($newId, 'phone', $mobile) === null;
        $u = db()->prepare('SELECT * FROM users WHERE id = ?');
        $u->execute([$newId]);
        complete_login($u->fetch(), $form['email'] !== '' ? $form['email'] : (string) $mobile);
        if ($form['email'] === '') {
            // Their number is their login, so it must be confirmed before they next log in.
            flash('success', t('reg.welcome', ['name' => $form['name']]) . ' ' . t('reg.confirm_phone_needed', ['phone' => (string) $mobile]));
            redirect('/profile.php');
        }
        flash('success', t('reg.welcome', ['name' => $form['name']])
            . ($codeSent ? ' ' . t('reg.confirm_phone_optional', ['phone' => (string) $mobile]) : ''));
        redirect('/dashboard.php');
    }
}

$pageTitle = 'Create an account';
require __DIR__ . '/../includes/header.php';
?>
<section class="card narrow">
    <h1>Create your Agriplex account</h1>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <fieldset class="role-picker">
            <legend>I am a…</legend>
            <?php foreach (ROLES as $value => $label): ?>
                <label class="role-option">
                    <input type="radio" name="role" value="<?= e($value) ?>" <?= $form['role'] === $value ? 'checked' : '' ?>>
                    <span><?= e($label) ?></span>
                </label>
            <?php endforeach; ?>
            <?php if (isset($errors['role'])): ?><p class="field-error"><?= e($errors['role']) ?></p><?php endif; ?>
        </fieldset>

        <label>Full name
            <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="120" autocomplete="name">
        </label>
        <?php if (isset($errors['name'])): ?><p class="field-error"><?= e($errors['name']) ?></p><?php endif; ?>

        <label>Co-operative / business name <span class="muted">(optional)</span>
            <input type="text" name="organization" value="<?= e($form['organization']) ?>" maxlength="160" autocomplete="organization">
        </label>

        <div class="grid-2">
            <label><?= e(t('reg.mobile')) ?>
                <input type="tel" name="phone" value="<?= e($form['phone']) ?>" autocomplete="tel" placeholder="0771234567">
            </label>
            <label><?= e(t('reg.email')) ?> <span class="muted">(<?= e(t('reg.optional')) ?>)</span>
                <input type="email" name="email" value="<?= e($form['email']) ?>" autocomplete="email">
            </label>
        </div>
        <p class="muted small"><?= e(t('reg.contact_help')) ?></p>
        <?php if (isset($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>
        <?php if (isset($errors['phone'])): ?><p class="field-error"><?= e($errors['phone']) ?></p><?php endif; ?>

        <div class="grid-2">
            <label>District
                <input type="text" name="district" value="<?= e($form['district']) ?>" required maxlength="100">
            </label>
            <label>Province
                <input type="text" name="state" value="<?= e($form['state']) ?>" required maxlength="100">
            </label>
        </div>
        <?php if (isset($errors['location'])): ?><p class="field-error"><?= e($errors['location']) ?></p><?php endif; ?>

        <div class="grid-2">
            <label>Password
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
            </label>
            <label>Confirm password
                <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
            </label>
        </div>
        <?php if (isset($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>
        <?php if (isset($errors['password_confirm'])): ?><p class="field-error"><?= e($errors['password_confirm']) ?></p><?php endif; ?>

        <button class="btn btn-block" type="submit">Create account</button>
        <p class="muted center">Already registered? <a href="<?= e(url('/login.php')) ?>">Log in</a></p>
    </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
