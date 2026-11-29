<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer');
$id = query_int('id');
$listing = null;

if ($id) {
    $listing = find_listing($id);
    if (!$listing || (int) $listing['seller_id'] !== (int) $me['id']) {
        abort(404, 'Listing not found.');
    }
}

$crops  = db()->query('SELECT id, name FROM crops ORDER BY name')->fetchAll();
$errors = [];
$form   = [
    'crop_id'         => (string) ($listing['crop_id'] ?? ''),
    'title'           => $listing['title'] ?? '',
    'description'     => $listing['description'] ?? '',
    'unit'            => $listing['unit'] ?? 'kg',
    'quantity_total'  => (string) ($listing['quantity_total'] ?? ''),
    'min_order_qty'   => (string) ($listing['min_order_qty'] ?? '1'),
    'price_per_unit'  => (string) ($listing['price_per_unit'] ?? ''),
    'quality_grade'   => $listing['quality_grade'] ?? 'ungraded',
    'district'        => $listing['district'] ?? (string) $me['district'],
    'state'           => $listing['state'] ?? (string) $me['state'],
    'harvest_date'    => $listing['harvest_date'] ?? '',
    'available_until' => $listing['available_until'] ?? '',
    'status'          => $listing['status'] ?? 'active',
];

if (is_post()) {
    csrf_check();
    foreach (array_keys($form) as $k) {
        $form[$k] = input($k);
    }

    $cropIds = array_map('intval', array_column($crops, 'id'));
    if (!in_array((int) $form['crop_id'], $cropIds, true)) {
        $errors[] = 'Choose a crop.';
    }
    if (mb_strlen($form['title']) < 3 || mb_strlen($form['title']) > 160) {
        $errors[] = 'Enter a title between 3 and 160 characters.';
    }
    if (mb_strlen($form['description']) > 5000) {
        $errors[] = 'The description is too long.';
    }
    if (!in_array($form['unit'], UNITS, true)) {
        $errors[] = 'Choose a unit.';
    }
    if (!in_array($form['quality_grade'], GRADES, true)) {
        $errors[] = 'Choose a quality grade.';
    }
    $total = parse_amount($form['quantity_total']);
    $min   = parse_amount($form['min_order_qty']);
    $price = parse_amount($form['price_per_unit']);
    if ($total === null) {
        $errors[] = 'Enter the total quantity.';
    }
    if ($min === null) {
        $errors[] = 'Enter a minimum order quantity.';
    } elseif ($total !== null && $min > $total) {
        $errors[] = 'The minimum order cannot be more than the total quantity.';
    }
    if ($price === null) {
        $errors[] = 'Enter a price per unit.';
    }
    if ($form['district'] === '' || $form['state'] === '') {
        $errors[] = 'Enter the pickup district and province.';
    }
    foreach (['harvest_date', 'available_until'] as $d) {
        if ($form[$d] !== '' && !DateTime::createFromFormat('Y-m-d', $form[$d])) {
            $errors[] = 'Enter valid dates.';
            break;
        }
    }

    // Quantity already committed to orders cannot be removed.
    $reserved  = $listing ? (float) $listing['quantity_total'] - (float) $listing['quantity_available'] : 0.0;
    $available = $total !== null ? round($total - $reserved, 2) : 0.0;
    if ($total !== null && $available < 0) {
        $errors[] = 'Total quantity cannot be less than the ' . qty($reserved) . ' ' . $form['unit'] . ' already ordered.';
    }
    if ($listing && $reserved > 0 && $form['unit'] !== $listing['unit']) {
        $errors[] = 'You cannot change the unit after orders have been placed.';
    }

    $status = in_array($form['status'], ['active', 'paused', 'closed'], true) ? $form['status'] : 'active';
    if ($status === 'active' && $available <= 0) {
        $status = 'sold_out';
    }

    if (!$errors && !$listing && rate_limited('listing', rate_subjects($me))) {
        $errors[] = 'You have added a lot of listings today. Please try again tomorrow, or edit an existing listing.';
    }

    [$photoError, $photo] = $errors ? [null, null] : store_listing_photo($_FILES['photo'] ?? null);
    if ($photoError) {
        $errors[] = $photoError;
    }

    if (!$errors) {
        $values = [
            (int) $form['crop_id'], $form['title'], $form['description'] ?: null, $form['unit'],
            $total, $available, $min, $price, $form['quality_grade'], $form['district'], $form['state'],
            $form['harvest_date'] ?: null, $form['available_until'] ?: null, $status,
        ];
        if ($listing) {
            $sql = 'UPDATE listings SET crop_id = ?, title = ?, description = ?, unit = ?, quantity_total = ?, quantity_available = ?,
                        min_order_qty = ?, price_per_unit = ?, quality_grade = ?, district = ?, state = ?, harvest_date = ?,
                        available_until = ?, status = ?' . ($photo ? ', photo_path = ?' : '') . ' WHERE id = ? AND seller_id = ?';
            if ($photo) {
                $values[] = $photo;
            }
            array_push($values, $listing['id'], $me['id']);
            db()->prepare($sql)->execute($values);
            if ($photo) {
                delete_listing_photo($listing['photo_path']);
                ai_grade_listing_photo((int) $listing['id'], $photo, (int) $form['crop_id'], (int) $me['id']);
            }
            flash('success', 'Listing updated.');
            redirect('/listing.php', ['id' => $listing['id']]);
        } else {
            $values[] = $photo;
            array_unshift($values, $me['id'], acting_agent()['id'] ?? $me['id']);
            db()->prepare(
                'INSERT INTO listings (seller_id, created_by, crop_id, title, description, unit, quantity_total, quantity_available,
                                       min_order_qty, price_per_unit, quality_grade, district, state, harvest_date,
                                       available_until, status, photo_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute($values);
            $newId = (int) db()->lastInsertId();
            rate_record('listing', rate_subjects($me));
            if ($photo) {
                ai_grade_listing_photo($newId, $photo, (int) $form['crop_id'], (int) $me['id']);
            }
            notify_saved_search_matches($newId);
            flash('success', 'Your listing is live on the marketplace.');
            redirect('/listing.php', ['id' => $newId]);
        }
    }
}

$pageTitle = $listing ? 'Edit listing' : 'New listing';
require __DIR__ . '/../includes/header.php';
?>
<section class="card medium">
    <h1><?= e($pageTitle) ?></h1>
    <?php if ($errors): ?>
        <div class="flash flash-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="grid-2">
            <label>Crop
                <select name="crop_id" required>
                    <option value="">Choose…</option>
                    <?php foreach ($crops as $c): ?>
                        <option value="<?= e($c['id']) ?>" <?= $form['crop_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quality grade
                <select name="quality_grade">
                    <?php foreach (GRADES as $g): ?>
                        <option value="<?= e($g) ?>" <?= $form['quality_grade'] === $g ? 'selected' : '' ?>><?= e(grade_label($g)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <label>Title
            <input type="text" name="title" value="<?= e($form['title']) ?>" required maxlength="160" placeholder="e.g. Red onions, sorted, 50 kg bags">
        </label>
        <label>Description
            <textarea name="description" rows="4" maxlength="5000" placeholder="Variety, packing, storage, pickup details…"><?= e($form['description']) ?></textarea>
        </label>
        <div class="grid-4">
            <label>Unit
                <select name="unit">
                    <?php foreach (UNITS as $u): ?>
                        <option value="<?= e($u) ?>" <?= $form['unit'] === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Total quantity
                <input type="number" name="quantity_total" value="<?= e($form['quantity_total']) ?>" min="0.01" step="0.01" required>
            </label>
            <label>Minimum order
                <input type="number" name="min_order_qty" value="<?= e($form['min_order_qty']) ?>" min="0.01" step="0.01" required>
            </label>
            <label>Price per unit (<?= e(config('currency')) ?>)
                <input type="number" name="price_per_unit" value="<?= e($form['price_per_unit']) ?>" min="0.01" step="0.01" required>
            </label>
        </div>
        <div class="grid-2">
            <label>Pickup district
                <input type="text" name="district" value="<?= e($form['district']) ?>" required maxlength="100">
            </label>
            <label>Pickup province
                <input type="text" name="state" value="<?= e($form['state']) ?>" required maxlength="100">
            </label>
        </div>
        <div class="grid-3">
            <label>Harvest date
                <input type="date" name="harvest_date" value="<?= e($form['harvest_date']) ?>">
            </label>
            <label>Available until
                <input type="date" name="available_until" value="<?= e($form['available_until']) ?>">
            </label>
            <label>Status
                <select name="status">
                    <?php foreach (['active' => 'Active', 'paused' => 'Paused', 'closed' => 'Closed'] as $v => $label): ?>
                        <option value="<?= e($v) ?>" <?= $form['status'] === $v ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <label>Photo <span class="muted">(JPEG, PNG or WebP, up to 5 MB<?= $listing && $listing['photo_path'] ? '; leave empty to keep the current photo' : '' ?>)</span>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
        </label>
        <div class="form-actions">
            <button class="btn" type="submit"><?= $listing ? 'Save changes' : 'Publish listing' ?></button>
            <a class="btn btn-outline" href="<?= e(url('/my_listings.php')) ?>">Cancel</a>
        </div>
    </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
