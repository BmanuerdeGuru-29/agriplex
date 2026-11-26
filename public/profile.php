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

    // Keep phone login in step with the phone number, if it is valid and not used by someone else.
    $loginPhone = normalise_zw_mobile($form['phone']);
    if ($loginPhone !== null) {
        $taken = db()->prepare('SELECT 1 FROM users WHERE login_phone = ? AND id <> ?');
        $taken->execute([$loginPhone, $me['id']]);
        if ($taken->fetchColumn()) {
            $errors[] = 'That mobile number is already used to log in to another account.';
        }
    }

    if (!$errors) {
        db()->prepare(
            'UPDATE users SET name = ?, organization = ?, phone = ?, login_phone = ?, district = ?, state = ?,
                              payout_method = ?, payout_account = ?, payout_name = ?, language = ?, notify_sms = ?, notify_whatsapp = ?
             WHERE id = ?'
        )->execute([
            $form['name'], $form['organization'] ?: null, $form['phone'] ?: null, $loginPhone, $form['district'], $form['state'],
            $form['payout_method'] ?: null, $form['payout_account'] ?: null, $form['payout_name'] ?: null,
            $language, $notifySms, $notifyWa, $me['id'],
        ]);
        $_SESSION['lang'] = $language;
        flash('success', 'Profile saved.');
        redirect('/profile.php');
    }
}

$pageTitle = 'Your profile';
require __DIR__ . '/../includes/header.php';
?>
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
