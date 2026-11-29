<?php /** @var array $l */ ?>
<article class="listing-card">
    <a href="<?= e(url('/listing.php', ['id' => $l['id']])) ?>" class="listing-photo">
        <?php if ($l['photo_path']): ?>
            <img src="<?= e(upload_thumb_url($l['photo_path'])) ?>" alt="<?= e($l['title']) ?>" loading="lazy" decoding="async">
        <?php else: ?>
            <?php [$cropIcon, $cropClass] = crop_visual($l['crop_name'], $l['crop_category'] ?? ''); ?>
            <span class="photo-placeholder <?= e($cropClass) ?>"><span aria-hidden="true"><?= $cropIcon ?></span></span>
        <?php endif; ?>
    </a>
    <div class="listing-body">
        <div class="listing-meta">
            <span class="tag"><?= e($l['crop_name']) ?></span>
            <span class="tag tag-grade grade-<?= e(strtolower($l['quality_grade'])) ?>"><?= e(grade_label($l['quality_grade'])) ?></span>
            <?php if (!empty($l['seller_verified'])): ?><span class="badge badge-verified" title="Agriplex staff checked this seller's identity">✓ Verified</span><?php endif; ?>
            <?php if (!empty($l['featured_until']) && strtotime($l['featured_until']) > time()): ?><span class="tag tag-featured">★ Featured</span><?php endif; ?>
        </div>
        <h3><a href="<?= e(url('/listing.php', ['id' => $l['id']])) ?>"><?= e($l['title']) ?></a></h3>
        <p class="price"><?= e(money($l['price_per_unit'])) ?> <span>/ <?= e($l['unit']) ?></span></p>
        <p class="listing-facts small">
            <span>📦 <?= e(qty($l['quantity_available'])) ?> <?= e($l['unit']) ?></span>
            <span>📍 <?= e($l['district']) ?></span>
        </p>
    </div>
</article>
