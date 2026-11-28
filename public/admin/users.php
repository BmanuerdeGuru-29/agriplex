<?php
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('admin');

if (is_post() && input('action') === 'create_agent') {
    csrf_check();
    $name = input('name');
    $email = mb_strtolower(input('email'));
    $phone = normalise_zw_mobile(input('phone'));
    $password = (string) ($_POST['password'] ?? '');
    $newRole = input('new_role') === 'admin' ? 'admin' : 'agent';
    $taken = db()->prepare('SELECT 1 FROM users WHERE email = ? OR (login_phone IS NOT NULL AND login_phone = ?)');
    $taken->execute([$email, $phone]);
    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === null || strlen($password) < 8 || input('district') === '' || input('state') === '') {
        flash('error', 'Enter a name, a valid email, a Zimbabwean mobile number, district, province and a password of at least 8 characters.');
    } elseif ($taken->fetchColumn()) {
        flash('error', 'That email or mobile number is already registered.');
    } elseif ($newRole === 'admin' && ($err = require_fresh_mfa($me, input('code')))) {
        flash('error', $err);
    } else {
        // New admins must set up two-factor login the first time they log in.
        db()->prepare(
            'INSERT INTO users (role, name, organization, email, phone, login_phone, phone_verified_at, password_hash, district, state) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)'
        )->execute([$newRole, $name, input('organization') ?: null, $email, $phone, $phone, password_hash($password, PASSWORD_DEFAULT), input('district'), input('state')]);
        log_admin_action($me, $newRole . '.create', 'user', (int) db()->lastInsertId(), "$name, $email, $phone");
        flash('success', ($newRole === 'admin' ? 'Admin ' : 'Field agent ') . $name . ' created.' . ($newRole === 'admin' ? ' They will set up two-factor login when they first log in.' : ''));
    }
    redirect('/admin/users.php', ['role' => $newRole]);
}

if (is_post()) {
    csrf_check();
    $id     = (int) input('user_id');
    $status = input('status');
    if ($id === (int) $me['id']) {
        flash('error', 'You cannot change your own account status.');
    } elseif (in_array($status, ['active', 'suspended'], true)) {
        $s = db()->prepare("UPDATE users SET status = ? WHERE id = ? AND role <> 'admin'");
        $s->execute([$status, $id]);
        if ($s->rowCount()) {
            log_admin_action($me, $status === 'active' ? 'user.reactivate' : 'user.suspend', 'user', $id);
        }
        flash('success', 'User ' . ($status === 'active' ? 'reactivated' : 'suspended') . '.');
    } elseif (input('action') === 'reset_mfa') {
        // Another admin lost their phone and recovery codes: they set it up again at next login.
        if ($err = require_fresh_mfa($me, input('code'))) {
            flash('error', $err);
        } else {
            db()->prepare("UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_last_step = NULL WHERE id = ? AND role = 'admin'")->execute([$id]);
            db()->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$id]);
            log_admin_action($me, 'mfa.reset', 'user', $id, 'Two-factor login reset; must be set up again at next login');
            flash('success', 'Two-factor login reset. They must set it up again before using admin pages.');
        }
    } elseif (in_array(input('verify'), ['identity', 'unverify', 'payout'], true)) {
        $note = mb_substr(input('verification_note'), 0, 255);
        if (input('verify') === 'identity' && mb_strlen($note) < 5) {
            flash('error', 'Say what you checked (e.g. "National ID 63-123456 A 12 seen in person").');
        } elseif (input('verify') === 'identity') {
            db()->prepare("UPDATE users SET verified_at = NOW(), verified_by = ?, verification_note = ? WHERE id = ? AND role IN ('farmer', 'transporter', 'buyer')")
                ->execute([$me['id'], $note, $id]);
            log_admin_action($me, 'user.verify_identity', 'user', $id, $note);
            flash('success', 'Identity marked as verified.');
        } elseif (input('verify') === 'unverify') {
            db()->prepare('UPDATE users SET verified_at = NULL, verified_by = NULL, verification_note = NULL WHERE id = ?')->execute([$id]);
            log_admin_action($me, 'user.remove_verification', 'user', $id, $note);
            flash('success', 'Verification removed.');
        } else {
            db()->prepare('UPDATE users SET payout_verified_at = NOW() WHERE id = ? AND payout_account IS NOT NULL')->execute([$id]);
            log_admin_action($me, 'user.verify_payout', 'user', $id, $note);
            flash('success', 'Payout details marked as checked.');
        }
    }
    redirect('/admin/users.php', array_filter(['role' => query('role'), 'q' => query('q')]));
}

$role = query('role');
$q    = query('q');
$where = ['1 = 1'];
$params = [];
if (in_array($role, ['farmer', 'buyer', 'transporter', 'admin', 'agent'], true)) {
    $where[] = 'role = ?';
    $params[] = $role;
}
if ($q !== '') {
    $where[] = '(name LIKE ? OR email LIKE ? OR organization LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
$stmt = db()->prepare('SELECT * FROM users WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC LIMIT 200');
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Admin · Users';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<form method="get" class="toolbar">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, email or organisation">
    <select name="role">
        <option value="">All roles</option>
        <?php foreach (['farmer' => 'Farmer / Co-op', 'buyer' => 'Buyer', 'transporter' => 'Transporter', 'agent' => 'Field agent', 'admin' => 'Admin'] as $v => $label): ?>
            <option value="<?= e($v) ?>" <?= $role === $v ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Filter</button>
</form>

<details class="card">
    <summary><strong>Create a field agent or admin</strong></summary>
    <form method="post" class="grid-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_agent">
        <label>Name <input type="text" name="name" required></label>
        <label>Organisation <input type="text" name="organization" placeholder="e.g. co-operative union"></label>
        <label>Email <input type="email" name="email" required></label>
        <label>Mobile number <input type="tel" name="phone" required placeholder="0771234567"></label>
        <label>District <input type="text" name="district" required></label>
        <label>Province <select name="state"><?php foreach (ZW_PROVINCES as $p): ?><option><?= e($p) ?></option><?php endforeach; ?></select></label>
        <label>Starting password <input type="password" name="password" minlength="8" required></label>
        <label>Account type
            <select name="new_role"><option value="agent">Field agent</option><option value="admin">Admin (can approve and send payouts)</option></select>
        </label>
        <?php if (!mfa_fresh()): ?><label>Your authenticator code <span class="muted">(needed to create an admin)</span><input type="text" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code"></label><?php endif; ?>
        <div><button class="btn" type="submit">Create account</button></div>
    </form>
</details>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Name</th><th>Role</th><th>Email / phone</th><th>Location</th><th>Joined</th><th>Last login</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['name']) ?><?php if ($u['organization']): ?><br><span class="muted small"><?= e($u['organization']) ?></span><?php endif; ?></td>
                <td><?= e(ucfirst($u['role'])) ?></td>
                <td><?= e($u['email'] ?: '—') ?><br><span class="muted small"><?= e($u['phone']) ?></span></td>
                <td><?= e($u['district']) ?>, <?= e($u['state']) ?></td>
                <td class="small"><?= e(fmt_date($u['created_at'])) ?></td>
                <td class="small"><?= e(fmt_datetime($u['last_login_at'])) ?></td>
                <td><?= status_badge($u['status']) ?>
                    <?php if ($u['verified_at']): ?><br><span class="badge badge-verified" title="<?= e($u['verification_note']) ?>">✓ ID verified</span><?php endif; ?>
                    <?php if ($u['payout_account'] && !$u['payout_verified_at']): ?><br><span class="badge badge-warn">Payout unconfirmed</span><?php endif; ?>
                </td>
                <td>
                    <?php if ($u['role'] !== 'admin'): ?>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= e($u['id']) ?>">
                            <?php if ($u['status'] === 'active'): ?>
                                <button class="btn btn-small btn-danger-outline" name="status" value="suspended" data-confirm="Suspend <?= e($u['name']) ?>? They will be logged out and unable to sign in.">Suspend</button>
                            <?php else: ?>
                                <button class="btn btn-small btn-outline" name="status" value="active">Reactivate</button>
                            <?php endif; ?>
                        </form>
                        <?php if ($u['role'] !== 'agent'): ?>
                        <details class="verify-tools">
                            <summary class="small">Verify…</summary>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user_id" value="<?= e($u['id']) ?>">
                                <label class="small">What you checked
                                    <input type="text" name="verification_note" maxlength="255" placeholder="National ID seen in person, co-op letter…">
                                </label>
                                <?php if (!$u['verified_at']): ?>
                                    <button class="btn btn-small" name="verify" value="identity">Mark ID verified</button>
                                <?php else: ?>
                                    <button class="btn btn-small btn-danger-outline" name="verify" value="unverify">Remove verification</button>
                                <?php endif; ?>
                                <?php if ($u['payout_account'] && !$u['payout_verified_at']): ?>
                                    <button class="btn btn-small btn-outline" name="verify" value="payout">Payout details checked</button>
                                <?php endif; ?>
                            </form>
                        </details>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($u['role'] === 'admin' && (int) $u['id'] !== (int) $me['id'] && $u['totp_enabled_at']): ?>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= e($u['id']) ?>">
                            <input type="hidden" name="action" value="reset_mfa">
                            <?php if (!mfa_fresh()): ?><input type="text" name="code" placeholder="Your code" inputmode="numeric" maxlength="7" class="code-input-small"><?php endif; ?>
                            <button class="btn btn-small btn-danger-outline" type="submit" data-confirm="Reset two-factor login for <?= e($u['name']) ?>? Only do this after confirming who they are (call them).">Reset two-factor</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
