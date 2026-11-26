<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');

if (is_post()) {
    csrf_check();
    $commission = input('commission') !== '' ? parse_amount(input('commission')) : null;
    $err = update_referral((int) input('id'), input('status'), $commission, input('note'));
    flash($err ? 'error' : 'success', $err ?: 'Referral updated.');
    redirect('/admin/referrals.php', array_filter(['kind' => query('kind')]));
}

$kind = query('kind', 'finance_application');
if (!in_array($kind, ['finance_application', 'supplier_click'], true)) {
    $kind = 'finance_application';
}
$s = db()->prepare(
    'SELECT r.*, p.name AS partner_name, p.contact_email, u.name AS user_name, u.role AS user_role
     FROM referrals r JOIN partners p ON p.id = r.partner_id LEFT JOIN users u ON u.id = r.user_id
     WHERE r.kind = ? ORDER BY r.id DESC LIMIT 200'
);
$s->execute([$kind]);
$rows = $s->fetchAll();
$clicks = db()->query(
    "SELECT p.name, r.source, COUNT(*) AS n FROM referrals r JOIN partners p ON p.id = r.partner_id
     WHERE r.kind = 'supplier_click' AND r.created_at >= NOW() - INTERVAL 30 DAY GROUP BY p.name, r.source ORDER BY n DESC"
)->fetchAll();

$pageTitle = 'Admin · Referrals';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<nav class="tabs">
    <a class="<?= $kind === 'finance_application' ? 'active' : '' ?>" href="<?= e(url('/admin/referrals.php')) ?>">Finance applications</a>
    <a class="<?= $kind === 'supplier_click' ? 'active' : '' ?>" href="<?= e(url('/admin/referrals.php', ['kind' => 'supplier_click'])) ?>">Supplier clicks</a>
</nav>

<?php if ($kind === 'finance_application'): ?>
    <p class="muted small">Send each new application to the lender's contact, including the shared profile below (the applicant consented to share exactly this), then record progress and any referral fee received.</p>
    <?php foreach ($rows as $r): $profile = json_decode((string) $r['shared_profile'], true) ?: []; ?>
        <div class="card referral">
            <div class="page-head">
                <div>
                    <strong>#<?= e($r['id']) ?> · <?= e($r['user_name'] ?? 'Deleted user') ?></strong> (<?= e($r['user_role']) ?>) → <strong><?= e($r['partner_name']) ?></strong>
                    <br><span class="muted small"><?= e($r['product']) ?> · <?= e(money($r['amount_requested'])) ?> · <?= e(fmt_datetime($r['created_at'])) ?> · consent <?= e(fmt_datetime($r['consent_at'])) ?></span>
                </div>
                <span class="badge badge-ref_<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span>
            </div>
            <p><?= e($r['purpose']) ?></p>
            <details><summary class="small">Shared profile</summary>
                <dl class="facts small"><?php foreach ($profile as $k => $v): ?><dt><?= e(str_replace('_', ' ', $k)) ?></dt><dd><?= e(is_scalar($v) || $v === null ? (string) $v : json_encode($v)) ?></dd><?php endforeach; ?></dl>
            </details>
            <p class="small">Lender contact: <?= $r['contact_email'] ? '<a href="mailto:' . e($r['contact_email']) . '">' . e($r['contact_email']) . '</a>' : '<span class="muted">not set</span>' ?></p>
            <?php if ($r['status'] !== 'withdrawn'): ?>
                <form method="post" class="toolbar">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= e($r['id']) ?>">
                    <select name="status"><?php foreach (array_diff(REFERRAL_STATUSES, ['withdrawn']) as $st): ?><option value="<?= e($st) ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option><?php endforeach; ?></select>
                    <input type="number" name="commission" step="0.01" min="0" placeholder="Referral fee (US$)" value="<?= e($r['commission']) ?>">
                    <input type="text" name="note" placeholder="Internal note" value="<?= e($r['admin_note']) ?>" maxlength="500">
                    <button class="btn btn-small" type="submit">Update</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if (!$rows): ?><div class="card empty"><p>No finance applications yet.</p></div><?php endif; ?>
<?php else: ?>
    <div class="table-wrap card">
        <table>
            <thead><tr><th>Partner</th><th>From</th><th>Clicks (30 days)</th></tr></thead>
            <tbody>
            <?php foreach ($clicks as $c): ?><tr><td><?= e($c['name']) ?></td><td><?= e($c['source']) ?></td><td><?= (int) $c['n'] ?></td></tr><?php endforeach; ?>
            <?php if (!$clicks): ?><tr><td colspan="3" class="muted center">No clicks in the last 30 days.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
