<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
$assisted = acting_agent() !== null;
$errors = [];
$form = [
    'name'           => (string) $me['name'],
    'organization'   => (string) $me['organization'],
    'phone'          => (string) $me['phone'],
    'district'       => (string) $me['district'],
    'state'          => (string) $me['state'],
    'payout_method'  => (string) $me['payout_method'],
    'payout_account' => (string) $me['payout_account'],
    'payout_name'    => (string) $me['payout_name'],
];
$tprof = $me['role'] === 'transporter' ? transporter_profile((int) $me['id']) : null;
$vehicle = [
    'vehicle_type' => $tprof['vehicle_type'] ?? '',
    'capacity_kg'  => (string) ($tprof['capacity_kg'] ?? ''),
    'refrigerated' => (bool) ($tprof['refrigerated'] ?? false),
    'plate_number' => $tprof['plate_number'] ?? '',
    'provinces'    => $tprof['provinces'] ?? [],
];

if (is_post() && input('action') === 'password') {
    csrf_check();
    if ($assisted) {
        $errors[] = 'Passwords cannot be changed in assisted mode. Ask the farmer to change it on their own phone.';
    } elseif (!password_verify((string) ($_POST['current_password'] ?? ''), $me['password_hash'])) {
        $errors[] = 'Your current password is not correct.';
    } elseif (strlen((string) ($_POST['new_password'] ?? '')) < 8) {
        $errors[] = 'Use at least 8 characters for the new password.';
    } elseif ($_POST['new_password'] !== ($_POST['confirm_password'] ?? '')) {
        $errors[] = 'The new passwords do not match.';
    } else {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash((string) $_POST['new_password'], PASSWORD_DEFAULT), $me['id']]);
        session_regenerate_id(true);
        flash('success', 'Password changed.');
        redirect('/profile.php');
    }
} elseif (is_post() && in_array(input('action'), ['verify_phone', 'verify_payout', 'resend_phone', 'resend_payout'], true)) {
    csrf_check();
    $purpose = str_ends_with(input('action'), 'payout') ? 'payout' : 'phone';
    if ($purpose === 'payout' && $assisted) {
        $errors[] = 'Only the account owner can confirm payout details.';
    } elseif (str_starts_with(input('action'), 'resend')) {
        $target = $purpose === 'payout' ? (string) $me['payout_account'] : (string) $me['phone'];
        if ($err = send_phone_code((int) $me['id'], $purpose, $target)) {
            $errors[] = $err;
        } else {
            flash('success', 'We sent a 6-digit code by SMS to ' . normalise_zw_mobile($target) . '.');
            redirect('/profile.php');
        }
    } else {
        [$err, $number] = verify_phone_code((int) $me['id'], $purpose, input('code'));
        if ($err) {
            $errors[] = $err;
        } else {
            flash('success', $purpose === 'payout'
                ? "Payout number $number confirmed."
                : "Phone number $number confirmed. You can now log in with it.");
            redirect('/profile.php');
        }
    }
} elseif (is_post()) {
    csrf_check();
    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }
    if ($assisted) {
        // Payout details are sensitive: only the account owner can change them.
        $form['payout_method']  = (string) $me['payout_method'];
        $form['payout_account'] = (string) $me['payout_account'];
        $form['payout_name']    = (string) $me['payout_name'];
    }
    $language = array_key_exists(input('language'), LANGUAGES) ? input('language') : $me['language'];
    $notifySms = !empty($_POST['notify_sms']) ? 1 : 0;
    $notifyWa  = !empty($_POST['notify_whatsapp']) ? 1 : 0;
    if (mb_strlen($form['name']) < 2 || mb_strlen($form['name']) > 120) {
        $errors[] = 'Enter your full name.';
    }
    if ($form['phone'] !== '' && !preg_match('/^\+?[0-9 ]{7,20}$/', $form['phone'])) {
        $errors[] = 'Enter a valid phone number.';
    }
    if ($form['district'] === '' || $form['state'] === '') {
        $errors[] = 'Enter your district and province.';
    }

    if ($form['payout_method'] === '') {
        $form['payout_account'] = $form['payout_name'] = '';
    } elseif (!array_key_exists($form['payout_method'], PAYOUT_METHODS)) {
        $errors[] = 'Choose a payout method.';
    } elseif ($form['payout_method'] === 'bank') {
        if (!preg_match('/^[0-9 ]{6,30}$/', $form['payout_account'])) {
            $errors[] = 'Enter a valid bank account number.';
        }
        if (mb_strlen($form['payout_name']) < 3) {
            $errors[] = 'For bank payouts, enter the account holder name, bank and branch.';
        }
    } else {
        $mobile = normalise_zw_mobile($form['payout_account']);
        if ($mobile === null) {
            $errors[] = 'Enter the ' . PAYOUT_METHODS[$form['payout_method']] . ' number, e.g. 0771234567.';
        } else {
            $form['payout_account'] = $mobile;
        }
        if (mb_strlen($form['payout_name']) < 2) {
            $errors[] = 'Enter the name the wallet is registered to, so payouts can be checked before sending.';
        }
    }

    if ($me['role'] === 'transporter') {
        $vehicle = [
            'vehicle_type' => input('vehicle_type'),
            'capacity_kg'  => input('capacity_kg'),
            'refrigerated' => !empty($_POST['refrigerated']),
            'plate_number' => input('plate_number'),
            'provinces'    => array_values(array_filter((array) ($_POST['provinces'] ?? []), 'is_string')),
        ];
        $cap = filter_var($vehicle['capacity_kg'], FILTER_VALIDATE_INT);
        if ($err = save_transporter_profile((int) $me['id'], $vehicle['vehicle_type'], $cap === false ? null : $cap,
                $vehicle['refrigerated'], $vehicle['plate_number'], $vehicle['provinces'])) {
            $errors[] = $err;
        }
    }

    // Changing where money is sent needs the account password, so a stolen
    // session alone cannot redirect payouts.
    $payoutChanged = $form['payout_method'] !== (string) $me['payout_method']
        || $form['payout_account'] !== (string) $me['payout_account']
        || $form['payout_name'] !== (string) $me['payout_name'];
    if ($payoutChanged && !$errors && !password_verify((string) ($_POST['payout_password'] ?? ''), $me['password_hash'])) {
        $errors[] = 'Enter your password to change your payout details.';
    }

    // A new mobile number only becomes the login number once it is confirmed by SMS code.
    $newPhone = normalise_zw_mobile($form['phone']);
    $phoneNeedsCode = $newPhone !== null && $newPhone !== (string) $me['login_phone'];
    if ($phoneNeedsCode) {
        $taken = db()->prepare('SELECT 1 FROM users WHERE login_phone = ? AND id <> ?');
        $taken->execute([$newPhone, $me['id']]);
        if ($taken->fetchColumn()) {
            $errors[] = 'That mobile number is already used to log in to another account.';
        }
    }

    if (!$errors) {
        if ($payoutChanged) {
            // Warn the owner on the phone already on file, before it can change.
            notify((int) $me['id'], 'payout_changed', ['destination' => $form['payout_method']
                ? (PAYOUT_METHODS[$form['payout_method']] ?? $form['payout_method']) . ' ' . $form['payout_account'] : 'none'], '/profile.php');
        }
        db()->prepare(
            'UPDATE users SET name = ?, organization = ?, phone = ?, district = ?, state = ?,
                              payout_method = ?, payout_account = ?, payout_name = ?, language = ?, notify_sms = ?, notify_whatsapp = ?
             WHERE id = ?'
        )->execute([
            $form['name'], $form['organization'] ?: null, $form['phone'] ?: null, $form['district'], $form['state'],
            $form['payout_method'] ?: null, $form['payout_account'] ?: null, $form['payout_name'] ?: null,
            $language, $notifySms, $notifyWa, $me['id'],
        ]);
        if ($payoutChanged) {
            db()->prepare('UPDATE users SET payout_changed_at = NOW(), payout_verified_at = NULL WHERE id = ?')->execute([$me['id']]);
        }
        $_SESSION['lang'] = $language;
        $notes = [];
        if ($payoutChanged && $form['payout_method'] !== '' && $form['payout_method'] !== 'bank'
            && !send_phone_code((int) $me['id'], 'payout', $form['payout_account'])) {
            $notes[] = 'We sent a code to ' . $form['payout_account'] . ' to confirm your payout number.';
        }
        if ($payoutChanged && $form['payout_method'] !== '') {
            $notes[] = 'For your safety, payouts in the next ' . PAYOUT_CHANGE_HOLD_HOURS . ' hours are checked by Agriplex before they are sent.';
        }
        if ($phoneNeedsCode && !send_phone_code((int) $me['id'], 'phone', $newPhone)) {
            $notes[] = "We sent a code to $newPhone. Enter it below to log in with this number.";
        }
        flash('success', trim('Profile saved. ' . implode(' ', $notes)));
        redirect('/profile.php');
    }
}

$phoneCodeFor  = pending_phone_code_target((int) $me['id'], 'phone');
$payoutCodeFor = $assisted ? null : pending_phone_code_target((int) $me['id'], 'payout');
$myMobile      = normalise_zw_mobile((string) $me['phone']);
$phoneUnconfirmed  = $myMobile !== null && $myMobile !== (string) $me['login_phone'];
$payoutUnconfirmed = !$assisted && $me['payout_account'] && !$me['payout_verified_at'] && $me['payout_method'] !== 'bank';

$pageTitle = 'Your profile';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($phoneUnconfirmed || $payoutUnconfirmed): ?>
<section class="card medium">
    <h2>Confirm your numbers</h2>
    <?php if ($phoneUnconfirmed): ?>
        <p>Your phone <strong><?= e($myMobile) ?></strong> is not confirmed yet<?= $me['login_phone'] ? ', so you still log in with ' . e($me['login_phone']) : '' ?>.</p>
        <?php if ($phoneCodeFor === $myMobile): ?>
            <form method="post" class="code-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify_phone">
                <label>Code sent by SMS <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label>
                <button class="btn" type="submit">Confirm phone</button>
            </form>
        <?php endif; ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="resend_phone">
            <button class="link-button" type="submit"><?= $phoneCodeFor === $myMobile ? 'Send a new code' : 'Send me a code' ?></button></form>
    <?php endif; ?>
    <?php if ($payoutUnconfirmed): ?>
        <p>Your payout number <strong><?= e($me['payout_account']) ?></strong> is not confirmed. Payouts wait for an Agriplex check until it is.</p>
        <?php if ($payoutCodeFor === (string) $me['payout_account']): ?>
            <form method="post" class="code-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify_payout">
                <label>Code sent by SMS <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label>
                <button class="btn" type="submit">Confirm payout number</button>
            </form>
        <?php endif; ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="resend_payout">
            <button class="link-button" type="submit"><?= $payoutCodeFor === (string) $me['payout_account'] ? 'Send a new code' : 'Send me a code' ?></button></form>
    <?php endif; ?>
</section>
<?php endif; ?>
<section class="card medium">
    <h1>Your profile</h1>
    <?php if ($errors): ?>
        <div class="flash flash-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="grid-2">
            <label>Full name
                <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="120">
            </label>
            <label>Co-operative / business name <span class="muted">(optional)</span>
                <input type="text" name="organization" value="<?= e($form['organization']) ?>" maxlength="160">
            </label>
        </div>
        <div class="grid-3">
            <label>Phone
                <input type="tel" name="phone" value="<?= e($form['phone']) ?>" placeholder="0771234567">
            </label>
            <label>District
                <input type="text" name="district" value="<?= e($form['district']) ?>" required maxlength="100">
            </label>
            <label>Province
                <input type="text" name="state" value="<?= e($form['state']) ?>" required maxlength="100">
            </label>
        </div>

        <?php if ($me['role'] === 'transporter'): ?>
            <h2>Vehicle and coverage</h2>
            <div class="grid-3">
                <label>Vehicle type
                    <select name="vehicle_type" required>
                        <option value="">Choose…</option>
                        <?php foreach (VEHICLE_TYPES as $v => $label): ?>
                            <option value="<?= e($v) ?>" <?= $vehicle['vehicle_type'] === $v ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Load capacity (kg)
                    <input type="number" name="capacity_kg" min="100" max="60000" step="1" value="<?= e($vehicle['capacity_kg']) ?>" required>
                </label>
                <label>Plate number <span class="muted">(optional)</span>
                    <input type="text" name="plate_number" maxlength="20" value="<?= e($vehicle['plate_number']) ?>">
                </label>
            </div>
            <label class="radio-row"><input type="checkbox" name="refrigerated" value="1" <?= $vehicle['refrigerated'] ? 'checked' : '' ?>> Refrigerated / cold-chain vehicle</label>
            <fieldset>
                <legend>Provinces you serve</legend>
                <div class="province-grid">
                    <?php foreach (ZW_PROVINCES as $p): ?>
                        <label class="radio-row"><input type="checkbox" name="provinces[]" value="<?= e($p) ?>" <?= in_array($p, $vehicle['provinces'], true) ? 'checked' : '' ?>> <?= e($p) ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endif; ?>

        <h2>Language and alerts</h2>
        <div class="grid-3">
            <label><?= e(t('nav.language')) ?>
                <select name="language">
                    <?php foreach (LANGUAGES as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $me['language'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="radio-row"><input type="checkbox" name="notify_sms" value="1" <?= (int) $me['notify_sms'] ? 'checked' : '' ?>> SMS alerts</label>
            <label class="radio-row"><input type="checkbox" name="notify_whatsapp" value="1" <?= (int) $me['notify_whatsapp'] ? 'checked' : '' ?>> WhatsApp alerts</label>
        </div>
        <p class="muted small">Alerts go to your mobile number for offers, payments, deliveries and payouts. Shona and Ndebele translations are being reviewed and some pages are still in English.</p>

        <?php if ($me['role'] !== 'admin' && $assisted): ?>
            <h2>Payout details</h2>
            <p class="flash flash-info">Payout details can only be changed by the farmer, not in assisted mode.
                Current: <?= e($me['payout_method'] ? (PAYOUT_METHODS[$me['payout_method']] ?? $me['payout_method']) . ' ' . $me['payout_account'] : 'not set') ?></p>
        <?php elseif ($me['role'] !== 'admin'): ?>
            <h2>Payout details</h2>
            <p class="muted small">
                <?= $me['role'] === 'buyer'
                    ? 'Used for refunds when you paid by card or Paynow checkout. Mobile money payments are refunded to the number that paid.'
                    : ($me['role'] === 'transporter' ? 'Where Agriplex sends your trip payments once the buyer confirms delivery.' : 'Where Agriplex sends your money once a buyer confirms delivery.') ?>
            </p>
            <div class="grid-3">
                <label>Method
                    <select name="payout_method">
                        <option value="">Not set</option>
                        <?php foreach (PAYOUT_METHODS as $v => $label): ?>
                            <option value="<?= e($v) ?>" <?= $form['payout_method'] === $v ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Mobile number or account number
                    <input type="text" name="payout_account" value="<?= e($form['payout_account']) ?>" maxlength="100">
                </label>
                <label>Registered name <span class="muted">(bank: name, bank, branch)</span>
                    <input type="text" name="payout_name" value="<?= e($form['payout_name']) ?>" maxlength="160">
                </label>
            </div>
            <label class="narrow-field">Your password <span class="muted">(only needed if you change payout details)</span>
                <input type="password" name="payout_password" autocomplete="current-password">
            </label>
            <p class="muted small">When payout details change we text your current number, and payouts in the next 24 hours are checked by Agriplex before they are sent.</p>
        <?php endif; ?>
        <button class="btn" type="submit">Save profile</button>
    </form>
</section>

<?php if (!$assisted): ?>
<section class="card medium">
    <h2>Change password</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="grid-3">
            <label>Current password <input type="password" name="current_password" required autocomplete="current-password"></label>
            <label>New password <input type="password" name="new_password" required minlength="8" autocomplete="new-password"></label>
            <label>Confirm new password <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></label>
        </div>
        <button class="btn btn-outline" type="submit">Change password</button>
    </form>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
