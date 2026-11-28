<?php
/**
 * Field agents: register farmers (many have no email or smartphone), see how
 * they are doing, and switch into assisted mode to list produce or answer
 * offers on a farmer's behalf.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('agent');
$errors = [];
$form = ['name' => '', 'organization' => '', 'phone' => '', 'email' => '', 'district' => (string) $me['district'], 'state' => (string) $me['state'],
         'language' => 'sn', 'payout_method' => 'ecocash', 'payout_account' => ''];

if (is_post()) {
    csrf_check();
    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }
    $phone = normalise_zw_mobile($form['phone']);
    if (mb_strlen($form['name']) < 2) {
        $errors[] = "Enter the farmer's full name.";
    }
    if ($phone === null) {
        $errors[] = 'Enter a valid Zimbabwean mobile number, e.g. 0771234567. The farmer logs in with it.';
    } else {
        $s = db()->prepare('SELECT 1 FROM users WHERE login_phone = ?');
        $s->execute([$phone]);
        if ($s->fetchColumn()) {
            $errors[] = 'This mobile number already has an Agriplex account.';
        }
    }
    $email = mb_strtolower($form['email']);
    if ($email !== '') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address, or leave it blank.';
        } else {
            $s = db()->prepare('SELECT 1 FROM users WHERE email = ?');
            $s->execute([$email]);
            if ($s->fetchColumn()) {
                $errors[] = 'An account with this email already exists.';
            }
        }
    }
    if ($form['district'] === '' || !in_array($form['state'], ZW_PROVINCES, true)) {
        $errors[] = 'Enter the district and choose the province.';
    }
    if (!array_key_exists($form['language'], LANGUAGES)) {
        $errors[] = 'Choose a language.';
    }
    $payoutAccount = null;
    if ($form['payout_method'] !== '') {
        if (!in_array($form['payout_method'], ['ecocash', 'onemoney', 'innbucks'], true)) {
            $errors[] = 'Choose a mobile money payout method (bank details are added by the farmer).';
        } else {
            $payoutAccount = normalise_zw_mobile($form['payout_account'] !== '' ? $form['payout_account'] : $form['phone']);
            if ($payoutAccount === null) {
                $errors[] = 'Enter a valid mobile money number for payouts.';
            }
        }
    }

    if (!$errors) {
        // An 8-digit starting PIN the agent gives to the farmer in person.
        $pin = (string) random_int(10000000, 99999999);
        db()->prepare(
            // The agent registers the farmer in person, phone in hand, so the
            // number and wallet count as confirmed.
            'INSERT INTO users (role, name, organization, email, phone, login_phone, phone_verified_at, password_hash, district, state, agent_id, language,
                                payout_method, payout_account, payout_name, payout_verified_at, notify_sms)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, IF(? IS NULL, NULL, NOW()), 1)'
        )->execute([
            'farmer', $form['name'], $form['organization'] ?: null, $email ?: null, $phone, $phone,
            password_hash($pin, PASSWORD_DEFAULT), $form['district'], $form['state'], $me['id'], $form['language'],
            $form['payout_method'] ?: null, $payoutAccount, $form['payout_method'] ? $form['name'] : null, $payoutAccount,
        ]);
        $farmerId = (int) db()->lastInsertId();
        notify($farmerId, 'welcome_agent', ['name' => $form['name'], 'phone' => $phone], '/login.php');
        $_SESSION['new_farmer_pin'] = ['id' => $farmerId, 'name' => $form['name'], 'phone' => $phone, 'pin' => $pin];
        redirect('/agent/farmers.php');
    }
}

// Show the starting PIN once, right after registration.
$newPin = $_SESSION['new_farmer_pin'] ?? null;
unset($_SESSION['new_farmer_pin']);

$s = db()->prepare(
    "SELECT u.*,
        (SELECT COUNT(*) FROM listings l WHERE l.seller_id = u.id AND l.status = 'active') AS active_listings,
        (SELECT COUNT(*) FROM negotiations n JOIN negotiation_offers lo ON lo.id = (SELECT MAX(id) FROM negotiation_offers WHERE negotiation_id = n.id)
          WHERE n.seller_id = u.id AND n.status = 'open' AND lo.from_user_id <> u.id) AS offers_waiting,
        (SELECT COUNT(*) FROM orders o WHERE o.seller_id = u.id AND o.status = 'paid') AS to_dispatch,
        (SELECT COALESCE(SUM(p.amount), 0) FROM payouts p WHERE p.recipient_id = u.id AND p.type = 'seller_payout') AS earned
     FROM users u WHERE u.agent_id = ? ORDER BY u.name"
);
$s->execute([$me['id']]);
$farmers = $s->fetchAll();

$pageTitle = t('nav.farmers');
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><?= e(t('nav.farmers')) ?></h1>
        <p class="muted">Farmers you have registered and support. Use <strong>Help this farmer</strong> to list produce or answer offers for them.</p>
    </div>
</div>

<?php if ($newPin): ?>
    <div class="card callout">
        <h2>✅ <?= e($newPin['name']) ?> is registered</h2>
        <p>Give the farmer these login details in person. They can change the PIN on their profile.</p>
        <dl class="facts">
            <dt>Mobile number</dt><dd><strong><?= e($newPin['phone']) ?></strong></dd>
            <dt>Starting PIN</dt><dd><strong class="pin"><?= e($newPin['pin']) ?></strong></dd>
        </dl>
        <p class="muted small">This PIN is shown only once and is not sent by SMS.</p>
    </div>
<?php endif; ?>

<div class="layout-sidebar reverse">
    <section class="card">
        <h2>Farmers (<?= count($farmers) ?>)</h2>
        <?php if ($farmers): ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Farmer</th><th>Location</th><th>Listings</th><th>Waiting</th><th>Paid to farmer</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($farmers as $f): ?>
                        <tr class="<?= (int) $f['offers_waiting'] || (int) $f['to_dispatch'] ? 'highlight' : '' ?>">
                            <td><?= e($f['name']) ?><br><span class="muted small"><?= e($f['phone']) ?> · <?= e(LANGUAGES[$f['language']] ?? '') ?></span></td>
                            <td><?= e($f['district']) ?>, <?= e($f['state']) ?></td>
                            <td><?= (int) $f['active_listings'] ?></td>
                            <td class="small">
                                <?= (int) $f['offers_waiting'] ? (int) $f['offers_waiting'] . ' offer(s) to answer<br>' : '' ?>
                                <?= (int) $f['to_dispatch'] ? (int) $f['to_dispatch'] . ' order(s) to dispatch' : '' ?>
                                <?= !(int) $f['offers_waiting'] && !(int) $f['to_dispatch'] ? '—' : '' ?>
                            </td>
                            <td><?= e(money($f['earned'])) ?></td>
                            <td>
                                <?php if ($f['status'] === 'active'): ?>
                                    <form method="post" action="<?= e(url('/agent/act.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="start">
                                        <input type="hidden" name="farmer_id" value="<?= e($f['id']) ?>">
                                        <button class="btn btn-small" type="submit">Help this farmer</button>
                                    </form>
                                <?php else: ?>
                                    <?= status_badge($f['status']) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="muted">You haven't registered any farmers yet.</p>
        <?php endif; ?>
    </section>

    <aside class="card">
        <h2>Register a farmer</h2>
        <?php if ($errors): ?>
            <div class="flash flash-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <label>Full name <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="120"></label>
            <label>Co-operative <span class="muted">(optional)</span> <input type="text" name="organization" value="<?= e($form['organization']) ?>" maxlength="160"></label>
            <label>Mobile number (used to log in) <input type="tel" name="phone" value="<?= e($form['phone']) ?>" required placeholder="0771234567"></label>
            <label>Email <span class="muted">(optional)</span> <input type="email" name="email" value="<?= e($form['email']) ?>"></label>
            <div class="grid-2">
                <label>District <input type="text" name="district" value="<?= e($form['district']) ?>" required maxlength="100"></label>
                <label>Province
                    <select name="state" required>
                        <?php foreach (ZW_PROVINCES as $p): ?>
                            <option value="<?= e($p) ?>" <?= $form['state'] === $p ? 'selected' : '' ?>><?= e($p) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label>Language
                <select name="language">
                    <?php foreach (LANGUAGES as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $form['language'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="grid-2">
                <label>Paid by
                    <select name="payout_method">
                        <option value="">Set later</option>
                        <?php foreach (['ecocash' => 'EcoCash', 'onemoney' => 'OneMoney', 'innbucks' => 'InnBucks'] as $v => $label): ?>
                            <option value="<?= e($v) ?>" <?= $form['payout_method'] === $v ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Wallet number <span class="muted">(if different)</span> <input type="tel" name="payout_account" value="<?= e($form['payout_account']) ?>"></label>
            </div>
            <button class="btn btn-block" type="submit">Register farmer</button>
            <p class="muted small">Only register farmers who have agreed to join. You'll get a starting PIN to give them in person.</p>
        </form>
    </aside>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
