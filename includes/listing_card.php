<?php /** @var array $l */ ?>
<article class="listing-card">
    <a href="<?= e(url('/listing.php', ['id' => $l['id']])) ?>" class="listing-photo">
        <?php if ($l['photo_path']): ?>
            <img src="<?= e(upload_url($l['photo_path'])) ?>" alt="<?= e($l['title']) ?>" loading="lazy">
        <?php else: ?>
            <span class="photo-placeholder"><?= e(mb_substr($l['crop_name'], 0, 1)) ?></span>
        <?php endif; ?>
    </a>
    <div class="listing-body">
        <div class="listing-meta">
            <span class="tag"><?= e($l['crop_name']) ?></span>
            <span class="tag tag-grade"><?= e(grade_label($l['quality_grade'])) ?></span>
            <?php if (!empty($l['featured_until']) && strtotime($l['featured_until']) > time()): ?><span class="tag tag-featured">★ Featured</span><?php endif; ?>
        </div>
        <h3><a href="<?= e(url('/listing.php', ['id' => $l['id']])) ?>"><?= e($l['title']) ?></a></h3>
        <p class="price"><?= e(money($l['price_per_unit'])) ?> <span>/ <?= e($l['unit']) ?></span></p>
        <p class="muted small">
            <?= e(qty($l['quantity_available'])) ?> <?= e($l['unit']) ?> available ·
            <?= e($l['district']) ?>, <?= e($l['state']) ?>
        </p>
    </div>
</article>
