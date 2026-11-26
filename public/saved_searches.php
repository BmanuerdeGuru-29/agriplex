<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('buyer');
$plan = active_plan((int) $me['id']);

if (is_post()) {
    csrf_check();
    if (input('action') === 'delete') {
        db()->prepare('DELETE FROM saved_searches WHERE id = ? AND user_id = ?')->execute([(int) input('id'), $me['id']]);
        flash('success', 'Alert deleted.');
    } else {
        $err = add_saved_search($me, (int) input('crop_id') ?: null, in_array(input('province'), ZW_PROVINCES, true) ? input('province') : '',
            input('max_price') !== '' ? parse_amount(input('max_price')) : null);
        flash($err ? 'error' : 'success', $err ?: 'Alert saved. We will notify you when a matching listing is posted.');
    }
    redirect('/saved_searches.php');
}

$searches = saved_searches((int) $me['id']);
$crops = db()->query('SELECT id, name FROM crops ORDER BY name')->fetchAll();

$pageTitle = 'New-listing alerts';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>🔔 New-listing alerts</h1>
        <p class="muted">Get a notification (and SMS/WhatsApp, if turned on) as soon as a farmer lists produce that matches.</p>
    </div>
</div>
<?php if (!$plan || !(int) $plan['saved_searches']): ?>
    <div class="card callout">
        <p>New-listing alerts are part of the <strong>Buyer Business</strong> plan.</p>
        <a class="btn" href="<?= e(url('/plans.php')) ?>">See plans</a>
    </div>
<?php else: ?>
    <div class="layout-sidebar reverse">
        <section class="card">
            <h2>Your alerts (<?= count($searches) ?>/<?= (int) $plan['saved_searches'] ?>)</h2>
            <?php if ($searches): ?>
                <ul class="todo-list">
                    <?php foreach ($searches as $s): ?>
                        <li>
                            <?= e($s['crop_name'] ?: 'Any crop') ?> · <?= e($s['province'] ?: 'any province') ?><?= $s['max_price'] !== null ? ' · up to ' . e(money($s['max_price'])) . ' per unit' : '' ?>
                            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($s['id']) ?>"><button class="link-button small">Delete</button></form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted">No alerts yet.</p>
            <?php endif; ?>
        </section>
        <aside class="card">
            <h2>Add an alert</h2>
            <form method="post">
                <?= csrf_field() ?>
                <label>Crop <select name="crop_id"><option value="">Any crop</option><?php foreach ($crops as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
                <label>Province <select name="province"><option value="">Any province</option><?php foreach (ZW_PROVINCES as $p): ?><option><?= e($p) ?></option><?php endforeach; ?></select></label>
                <label>Maximum price per unit <span class="muted">(optional)</span> <input type="number" name="max_price" min="0.01" step="0.01"></label>
                <button class="btn btn-block" type="submit">Save alert</button>
            </form>
        </aside>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
