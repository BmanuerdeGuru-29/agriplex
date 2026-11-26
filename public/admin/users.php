<?php
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('admin');

if (is_post()) {
    csrf_check();
    $id     = (int) input('user_id');
    $status = input('status');
    if ($id === (int) $me['id']) {
        flash('error', 'You cannot change your own account status.');
    } elseif (in_array($status, ['active', 'suspended'], true)) {
        db()->prepare("UPDATE users SET status = ? WHERE id = ? AND role <> 'admin'")->execute([$status, $id]);
        flash('success', 'User ' . ($status === 'active' ? 'reactivated' : 'suspended') . '.');
    }
    redirect('/admin/users.php', array_filter(['role' => query('role'), 'q' => query('q')]));
}

$role = query('role');
$q    = query('q');
$where = ['1 = 1'];
$params = [];
if (in_array($role, ['farmer', 'buyer', 'transporter', 'admin'], true)) {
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
        <?php foreach (['farmer' => 'Farmer / Co-op', 'buyer' => 'Buyer', 'transporter' => 'Transporter', 'admin' => 'Admin'] as $v => $label): ?>
            <option value="<?= e($v) ?>" <?= $role === $v ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-small" type="submit">Filter</button>
</form>

<div class="table-wrap card">
    <table>
        <thead><tr><th>Name</th><th>Role</th><th>Email / phone</th><th>Location</th><th>Joined</th><th>Last login</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['name']) ?><?php if ($u['organization']): ?><br><span class="muted small"><?= e($u['organization']) ?></span><?php endif; ?></td>
                <td><?= e(ucfirst($u['role'])) ?></td>
                <td><?= e($u['email']) ?><br><span class="muted small"><?= e($u['phone']) ?></span></td>
                <td><?= e($u['district']) ?>, <?= e($u['state']) ?></td>
                <td class="small"><?= e(fmt_date($u['created_at'])) ?></td>
                <td class="small"><?= e(fmt_datetime($u['last_login_at'])) ?></td>
                <td><?= status_badge($u['status']) ?></td>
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
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
