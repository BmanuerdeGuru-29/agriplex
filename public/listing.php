<?php
require __DIR__ . '/../includes/bootstrap.php';

$listing = find_listing(query_int('id'));
$me      = current_user();

// Non-active listings are visible only to their seller and admins.
if (!$listing || ($listing['status'] !== 'active' && !($me && ((int) $me['id'] === (int) $listing['seller_id'] || $me['role'] === 'admin')))) {
    abort(404, 'This listing does not exist or is no longer available.');
}

$isOwner = $me && (int) $me['id'] === (int) $listing['seller_id'];
$error   = null;
$offer   = ['price' => (string) $listing['price_per_unit'], 'quantity' => (string) $listing['min_order_qty'], 'grade' => $listing['quality_grade'], 'message' => ''];

// Does this buyer already have an open negotiation here?
$openNegId = null;
if ($me && $me['role'] === 'buyer') {
    $s = db()->prepare("SELECT id FROM negotiations WHERE listing_id = ? AND buyer_id = ? AND status = 'open'");
    $s->execute([$listing['id'], $me['id']]);
    $openNegId = $s->fetchColumn() ?: null;
}

if (is_post()) {
    csrf_check();
    $me = require_login('buyer');
    $offer = ['price' => input('price'), 'quantity' => input('quantity'), 'grade' => input('grade'), 'message' => input('message')];
    [$error, $negId] = start_negotiation($listing, $me, parse_amount($offer['price']), parse_amount($offer['quantity']), $offer['grade'], $offer['message']);
    if ($error === null) {
        flash('success', 'Your offer has been sent to the seller.');
        redirect('/negotiation.php', ['id' => $negId]);
    }
    if ($negId) {
        flash('info', $error);
        redirect('/negotiation.php', ['id' => $negId]);
    }
}

$pageTitle = $listing['title'];
require __DIR__ . '/../includes/header.php';
?>
<p class="breadcrumb"><a href="<?= e(url('/listings.php')) ?>">Marketplace</a> › <?= e($listing['crop_name']) ?></p>

<div class="listing-detail">
    <div class="listing-detail-photo">
        <?php if ($listing['photo_path']): ?>
            <img src="<?= e(upload_url($listing['photo_path'])) ?>" alt="<?= e($listing['title']) ?>">
        <?php else: ?>
            <?php [$cropIcon, $cropClass] = crop_visual($listing['crop_name'], $listing['crop_category']); ?>
            <span class="photo-placeholder large <?= e($cropClass) ?>"><span aria-hidden="true"><?= $cropIcon ?></span></span>
        <?php endif; ?>
    </div>

    <div class="listing-detail-info">
        <div class="listing-meta">
            <span class="tag"><?= e($listing['crop_name']) ?></span>
            <span class="tag tag-grade grade-<?= e(strtolower($listing['quality_grade'])) ?>"><?= e(grade_label($listing['quality_grade'])) ?></span>
            <?php if ($listing['status'] !== 'active'): ?><?= status_badge($listing['status']) ?><?php endif; ?>
        </div>
        <h1><?= e($listing['title']) ?></h1>
        <p class="price large"><?= e(money($listing['price_per_unit'])) ?> <span>/ <?= e($listing['unit']) ?></span></p>

        <dl class="facts">
            <dt>Available</dt><dd><?= e(qty($listing['quantity_available'])) ?> of <?= e(qty($listing['quantity_total'])) ?> <?= e($listing['unit']) ?></dd>
            <dt>Minimum order</dt><dd><?= e(qty($listing['min_order_qty'])) ?> <?= e($listing['unit']) ?></dd>
            <dt>Pickup location</dt><dd><?= e($listing['district']) ?>, <?= e($listing['state']) ?></dd>
            <dt>Harvested</dt><dd><?= e(fmt_date($listing['harvest_date'])) ?></dd>
            <dt>Available until</dt><dd><?= e(fmt_date($listing['available_until'])) ?></dd>
        </dl>

        <?php if ($listing['description']): ?>
            <div class="description"><?= nl2br(e($listing['description'])) ?></div>
        <?php endif; ?>

        <?php if ($listing['photo_path']): ?>
            <?= ai_grade_html(ai_latest('listing_id', (int) $listing['id'], 'listing'), $listing['quality_grade'], "seller's") ?>
        <?php endif; ?>

        <div class="seller-box">
            <strong><?= e($listing['seller_org'] ?: $listing['seller_name']) ?></strong>
            <?php if ($listing['seller_org']): ?><span class="muted"> · <?= e($listing['seller_name']) ?></span><?php endif; ?>
            <?php if ($listing['seller_verified_at']): ?><span class="badge badge-verified" title="Agriplex staff checked this seller's identity">✓ Verified seller</span><?php endif; ?>
            <p class="small"><?= reputation_html((int) $listing['seller_id']) ?></p>
            <p class="muted small"><?= e($listing['seller_district']) ?>, <?= e($listing['seller_state']) ?> · on Agriplex since <?= e(fmt_date($listing['seller_since'], 'M Y')) ?></p>
        </div>

        <?php if ($isOwner): ?>
            <a class="btn" href="<?= e(url('/listing_edit.php', ['id' => $listing['id']])) ?>">Edit listing</a>
        <?php elseif (!$me): ?>
            <div class="card callout">
                <p>Want to buy this produce?</p>
                <a class="btn" href="<?= e(url('/login.php', ['next' => $_SERVER['REQUEST_URI']])) ?>">Log in to make an offer</a>
                <a class="btn btn-outline" href="<?= e(url('/register.php', ['role' => 'buyer'])) ?>">Register as a buyer</a>
            </div>
        <?php elseif ($me['role'] === 'buyer' && $openNegId): ?>
            <a class="btn" href="<?= e(url('/negotiation.php', ['id' => $openNegId])) ?>">Continue your negotiation →</a>
        <?php elseif ($me['role'] === 'buyer' && $listing['status'] === 'active'): ?>
            <form method="post" class="card offer-form">
                <h2>Make an offer</h2>
                <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
                <?= csrf_field() ?>
                <div class="grid-3">
                    <label>Price per <?= e($listing['unit']) ?>
                        <input type="number" name="price" value="<?= e($offer['price']) ?>" min="0.01" step="0.01" required data-total-price>
                    </label>
                    <label>Quantity (<?= e($listing['unit']) ?>)
                        <input type="number" name="quantity" value="<?= e($offer['quantity']) ?>" min="<?= e($listing['min_order_qty']) ?>" max="<?= e($listing['quantity_available']) ?>" step="0.01" required data-total-qty>
                    </label>
                    <label>Quality grade
                        <select name="grade">
                            <?php foreach (GRADES as $g): ?>
                                <option value="<?= e($g) ?>" <?= $offer['grade'] === $g ? 'selected' : '' ?>><?= e(grade_label($g)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <label>Message to seller <span class="muted">(optional)</span>
                    <textarea name="message" rows="2" maxlength="1000"><?= e($offer['message']) ?></textarea>
                </label>
                <p class="offer-total">Offer total: <strong data-total-output data-currency="<?= e(config('currency')) ?>"></strong></p>
                <button class="btn" type="submit">Send offer</button>
            </form>
        <?php elseif ($me['role'] !== 'buyer' && $me['role'] !== 'admin'): ?>
            <p class="muted">Only buyer accounts can make offers on listings.</p>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
