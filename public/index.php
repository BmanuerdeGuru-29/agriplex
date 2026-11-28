<?php
require __DIR__ . '/../includes/bootstrap.php';

$latest = db()->query(
    "SELECT l.*, c.name AS crop_name, c.category AS crop_category,
            (SELECT verified_at IS NOT NULL FROM users WHERE id = l.seller_id) AS seller_verified
     FROM listings l JOIN crops c ON c.id = l.crop_id
     WHERE l.status = 'active'
     ORDER BY (l.featured_until IS NOT NULL AND l.featured_until > NOW()) DESC, l.created_at DESC LIMIT 6"
)->fetchAll();

$stats = db()->query(
    "SELECT (SELECT COUNT(*) FROM listings WHERE status = 'active') AS listings,
            (SELECT COUNT(*) FROM users WHERE role = 'farmer') AS farmers,
            (SELECT COUNT(*) FROM users WHERE role = 'buyer') AS buyers"
)->fetch();

$articles = published_articles(null, 3);

// Category shortcuts: system emoji are colourful "3D" icons that cost no bytes.
$categories = [
    'vegetable' => ['🍅', 'Vegetables'],
    'fruit'     => ['🥑', 'Fruit'],
    'grain'     => ['🌽', 'Grains'],
    'pulse'     => ['🫘', 'Beans & pulses'],
    'oilseed'   => ['🌻', 'Oilseeds'],
    'spice'     => ['🌶️', 'Spices'],
];

require __DIR__ . '/../includes/header.php';
?>
<section class="hero-band">
    <div class="hero-bg" aria-hidden="true">
    <svg class="hero-art" viewBox="0 0 1440 220" preserveAspectRatio="none" focusable="false">
        <path d="M0 150 C 240 95 420 120 640 140 S 1080 90 1440 120 V220 H0Z" fill="#1e5a3a" opacity=".55"/>
        <path d="M0 175 C 300 135 520 160 760 170 S 1180 130 1440 155 V220 H0Z" fill="#26744a" opacity=".6"/>
        <path d="M0 200 C 360 170 640 190 900 196 S 1260 175 1440 188 V220 H0Z" fill="#faf6ec"/>
        <g stroke="#f6c95a" stroke-width="2" opacity=".35" fill="none">
            <path d="M80 168 Q 300 140 520 158"/><path d="M60 182 Q 320 154 600 172"/>
            <path d="M820 150 Q 1040 122 1300 136"/><path d="M780 166 Q 1060 138 1380 152"/>
        </g>
    </svg>
    </div>
    <div class="hero-inner">
        <div class="hero">
            <div>
                <span class="eyebrow">Zimbabwe's farm marketplace</span>
                <h1><?= e(t('home.title')) ?></h1>
                <p class="lead"><?= e(t('home.lead')) ?></p>
                <form class="hero-search" action="<?= e(url('/listings.php')) ?>" method="get" role="search">
                    <input type="search" name="q" placeholder="<?= e(t('home.search')) ?>" aria-label="<?= e(t('home.search')) ?>">
                    <button class="btn btn-accent" type="submit"><?= e(t('home.search_btn')) ?></button>
                </form>
                <?php if (!current_user()): ?>
                    <p class="hero-actions">
                        <a class="btn btn-outline" href="<?= e(url('/register.php', ['role' => 'farmer'])) ?>"><?= e(t('home.im_farmer')) ?></a>
                        <a class="btn btn-outline" href="<?= e(url('/register.php', ['role' => 'buyer'])) ?>"><?= e(t('home.im_buyer')) ?></a>
                    </p>
                <?php endif; ?>
            </div>
            <ul class="hero-stats">
                <li class="sheet"><strong><?= e(number_format((int) $stats['listings'])) ?></strong> active listings</li>
                <li class="sheet"><strong><?= e(number_format((int) $stats['farmers'])) ?></strong> farmers &amp; co-ops</li>
                <li class="sheet"><strong><?= e(number_format((int) $stats['buyers'])) ?></strong> buyers</li>
            </ul>
        </div>
    </div>
</section>

<nav class="category-strip" aria-label="Browse by category">
    <?php foreach ($categories as $key => [$icon, $label]): ?>
        <a href="<?= e(url('/listings.php', ['category' => $key])) ?>"><span aria-hidden="true"><?= $icon ?></span><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<section>
    <div class="section-head">
        <div><span class="eyebrow">Just listed</span><h2><?= e(t('home.fresh')) ?></h2></div>
        <a href="<?= e(url('/listings.php')) ?>"><?= e(t('home.view_all')) ?></a>
    </div>
    <?php if ($latest): ?>
        <div class="listing-grid">
            <?php foreach ($latest as $l) { require __DIR__ . '/../includes/listing_card.php'; } ?>
        </div>
    <?php else: ?>
        <p class="empty">No listings yet. Farmers can <a href="<?= e(url('/register.php', ['role' => 'farmer'])) ?>">join</a> and post the first one.</p>
    <?php endif; ?>
</section>

<section aria-labelledby="services-heading">
    <div class="section-head"><div><span class="eyebrow">Agriplex services</span><h2 id="services-heading"><?= e(t('home.services')) ?></h2></div></div>
    <div class="bento">
        <a class="bento-tile bento-wide bento-accent" href="<?= e(url('/listings.php')) ?>">
            <span class="tile-icon" aria-hidden="true">🔒</span>
            <h3><?= e(t('home.tile_pay')) ?></h3>
            <p><?= e(t('home.tile_pay_text')) ?></p>
        </a>
        <a class="bento-tile" href="<?= e(url('/crop_doctor.php')) ?>">
            <span class="tile-icon" aria-hidden="true">🌿</span>
            <h3><?= e(t('nav.crop_doctor')) ?></h3>
            <p><?= e(t('home.tile_doctor_text')) ?></p>
        </a>
        <a class="bento-tile bento-sky" href="<?= e(url('/prices.php')) ?>">
            <span class="tile-icon" aria-hidden="true">📈</span>
            <h3><?= e(t('nav.prices')) ?></h3>
            <p><?= e(t('home.tile_prices_text')) ?></p>
        </a>
        <a class="bento-tile bento-clay" href="<?= e(url('/jobs.php')) ?>">
            <span class="tile-icon" aria-hidden="true">🚚</span>
            <h3><?= e(t('home.tile_transport')) ?></h3>
            <p><?= e(t('home.tile_transport_text')) ?></p>
        </a>
        <a class="bento-tile bento-warm" href="<?= e(url('/learn.php')) ?>">
            <span class="tile-icon" aria-hidden="true">📚</span>
            <h3><?= e(t('home.learn')) ?></h3>
            <p><?= e(t('home.tile_learn_text')) ?></p>
        </a>
        <a class="bento-tile bento-wide" href="<?= e(url('/finance.php')) ?>">
            <span class="tile-icon" aria-hidden="true">💵</span>
            <h3><?= e(t('home.tile_finance')) ?></h3>
            <p><?= e(t('home.tile_finance_text')) ?></p>
        </a>
    </div>
</section>

<section class="how-it-works">
    <span class="eyebrow">Simple and safe</span>
    <h2><?= e(t('home.how')) ?></h2>
    <ol class="steps">
        <?php for ($i = 1; $i <= 4; $i++): ?>
            <li><strong><?= e(t("home.step$i")) ?></strong><span><?= e(t("home.step{$i}_text")) ?></span></li>
        <?php endfor; ?>
    </ol>
</section>

<?php if ($articles): ?>
    <section>
        <div class="section-head">
            <h2><?= e(t('home.learn')) ?></h2>
            <a href="<?= e(url('/learn.php')) ?>"><?= e(t('home.view_all')) ?></a>
        </div>
        <div class="article-grid">
            <?php foreach ($articles as $a): ?>
                <article class="card article-card">
                    <span class="tag"><?= e(ARTICLE_CATEGORIES[$a['category']]) ?></span>
                    <?php if ($a['sponsor_name']): ?><span class="badge badge-sponsored">Sponsored</span><?php endif; ?>
                    <h3><a href="<?= e(url('/article.php', ['slug' => $a['slug']])) ?>"><?= e($a['title']) ?></a></h3>
                    <p class="muted small"><?= e($a['summary']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
