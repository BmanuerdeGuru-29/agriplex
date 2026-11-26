<?php
require __DIR__ . '/../../includes/bootstrap.php';

require_login('admin');
$errors = [];
$editing = query_int('edit');
$form = ['name' => '', 'type' => 'lender', 'description' => '', 'products' => '', 'website' => '', 'contact_email' => '',
         'audience' => 'both', 'commission_note' => '', 'active' => '1', 'provinces' => []];

if ($editing) {
    $p = find_partner($editing);
    if (!$p) {
        abort(404, 'Partner not found.');
    }
    $form = array_merge($form, array_intersect_key($p, $form));
    $form['provinces'] = array_filter(explode(',', (string) $p['provinces']));
}

if (is_post()) {
    csrf_check();
    foreach (array_keys($form) as $k) {
        $form[$k] = $k === 'provinces' ? array_values(array_intersect(ZW_PROVINCES, (array) ($_POST['provinces'] ?? []))) : input($k);
    }
    $form['active'] = !empty($_POST['active']) ? '1' : '0';
    if (mb_strlen($form['name']) < 2) {
        $errors[] = 'Enter the partner name.';
    }
    if (!array_key_exists($form['type'], PARTNER_TYPES)) {
        $errors[] = 'Choose a partner type.';
    }
    if (mb_strlen($form['description']) < 10) {
        $errors[] = 'Add a short description users will see.';
    }
    if ($form['website'] !== '' && !preg_match('#^https?://[^\s<>"]+$#i', $form['website'])) {
        $errors[] = 'The website must start with http:// or https://.';
    }
    if ($form['contact_email'] !== '' && !filter_var($form['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid contact email or leave it blank.';
    }
    if (!in_array($form['audience'], ['farmer', 'buyer', 'both'], true)) {
        $errors[] = 'Choose who the partner serves.';
    }
    if (!$errors) {
        $values = [$form['name'], $form['type'], mb_substr($form['description'], 0, 600), $form['products'] ?: null, $form['website'] ?: null,
                   $form['contact_email'] ?: null, implode(',', $form['provinces']) ?: null, $form['audience'], $form['commission_note'] ?: null, (int) $form['active']];
        if ($editing) {
            db()->prepare('UPDATE partners SET name = ?, type = ?, description = ?, products = ?, website = ?, contact_email = ?, provinces = ?, audience = ?, commission_note = ?, active = ? WHERE id = ?')
                ->execute(array_merge($values, [$editing]));
        } else {
            db()->prepare('INSERT INTO partners (name, type, description, products, website, contact_email, provinces, audience, commission_note, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute($values);
        }
        flash('success', 'Partner saved.');
        redirect('/admin/partners.php');
    }
}

$partners = db()->query(
    "SELECT p.*, (SELECT COUNT(*) FROM referrals r WHERE r.partner_id = p.id) AS referral_count,
            (SELECT COALESCE(SUM(commission), 0) FROM referrals r WHERE r.partner_id = p.id) AS commission_total
     FROM partners p ORDER BY p.type, p.name"
)->fetchAll();

$pageTitle = 'Admin · Partners';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<div class="layout-sidebar reverse">
    <section class="card">
        <h2>Partners</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Partner</th><th>Type</th><th>Serves</th><th>Referrals</th><th>Commission</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($partners as $p): ?>
                    <tr>
                        <td><a href="<?= e(url('/admin/partners.php', ['edit' => $p['id']])) ?>"><?= e($p['name']) ?></a><br><span class="muted small"><?= e($p['products']) ?></span></td>
                        <td><?= e(PARTNER_TYPES[$p['type']]) ?></td>
                        <td class="small"><?= e(ucfirst($p['audience'])) ?> · <?= e($p['provinces'] ?: 'Nationwide') ?></td>
                        <td><?= (int) $p['referral_count'] ?></td>
                        <td><?= e(money($p['commission_total'])) ?></td>
                        <td><?= $p['active'] ? status_badge('active') : status_badge('paused') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$partners): ?><tr><td colspan="6" class="muted center">No partners yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <aside class="card">
        <h2><?= $editing ? 'Edit partner' : 'Add a partner' ?></h2>
        <?php if ($errors): ?><div class="flash flash-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <label>Name <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="160"></label>
            <div class="grid-2">
                <label>Type <select name="type"><?php foreach (PARTNER_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                <label>Serves <select name="audience"><?php foreach (['both' => 'Farmers & buyers', 'farmer' => 'Farmers', 'buyer' => 'Buyers'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['audience'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            </div>
            <label>Description (shown to users) <textarea name="description" rows="3" maxlength="600" required><?= e($form['description']) ?></textarea></label>
            <label>Products <input type="text" name="products" value="<?= e($form['products']) ?>" maxlength="300" placeholder="e.g. Input loans, invoice financing"></label>
            <label>Website <input type="url" name="website" value="<?= e($form['website']) ?>" maxlength="255"></label>
            <label>Contact email (for referrals) <input type="email" name="contact_email" value="<?= e($form['contact_email']) ?>"></label>
            <fieldset><legend>Provinces <span class="muted small">(none = nationwide)</span></legend>
                <div class="province-grid"><?php foreach (ZW_PROVINCES as $pr): ?><label class="radio-row"><input type="checkbox" name="provinces[]" value="<?= e($pr) ?>" <?= in_array($pr, $form['provinces'], true) ? 'checked' : '' ?>> <?= e($pr) ?></label><?php endforeach; ?></div>
            </fieldset>
            <label>Referral fee agreement (internal) <input type="text" name="commission_note" value="<?= e($form['commission_note']) ?>" maxlength="255" placeholder="e.g. 1% of approved loan value"></label>
            <label class="radio-row"><input type="checkbox" name="active" value="1" <?= $form['active'] === '1' || $form['active'] === 1 ? 'checked' : '' ?>> Active</label>
            <button class="btn btn-block" type="submit">Save partner</button>
            <?php if ($editing): ?><a class="btn btn-outline btn-block" href="<?= e(url('/admin/partners.php')) ?>">Cancel</a><?php endif; ?>
        </form>
    </aside>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
