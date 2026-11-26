<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();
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

if (is_post()) {
    csrf_check();
    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }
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

    if (!$errors) {
        db()->prepare(
            'UPDATE users SET name = ?, organization = ?, phone = ?, district = ?, state = ?,
                              payout_method = ?, payout_account = ?, payout_name = ?
             WHERE id = ?'
        )->execute([
            $form['name'], $form['organization'] ?: null, $form['phone'] ?: null, $form['district'], $form['state'],
            $form['payout_method'] ?: null, $form['payout_account'] ?: null, $form['payout_name'] ?: null, $me['id'],
        ]);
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

        <?php if ($me['role'] !== 'admin'): ?>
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
<?php require __DIR__ . '/../includes/footer.php'; ?>
