<?php
/**
 * Admin audit log: who did what, when, from where. Read-only; rows are never
 * edited or deleted by the app.
 */
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('admin');
$actions = recent_admin_actions(200);

$pageTitle = 'Audit log';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<p class="muted">The last 200 sensitive admin actions: payouts, disputes, suspensions and verifications.</p>
<div class="table-wrap card">
    <table>
        <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Target</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($actions as $a): ?>
            <tr>
                <td class="small"><?= e(fmt_datetime($a['created_at'])) ?></td>
                <td><?= e($a['admin_name']) ?></td>
                <td><code><?= e($a['action']) ?></code></td>
                <td class="small"><?= e($a['target_type']) ?> #<?= e((string) $a['target_id']) ?></td>
                <td class="small"><?= e((string) $a['detail']) ?></td>
                <td class="small muted"><?= e((string) $a['ip']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$actions): ?><tr><td colspan="6" class="empty">No admin actions recorded yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
