<?php
require __DIR__ . '/../includes/bootstrap.php';

$category = query('category');
$articles = published_articles($category !== '' ? $category : null);

$pageTitle = t('nav.learn');
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>📚 <?= e(t('home.learn')) ?></h1>
        <p class="muted">Free, practical advice on growing, protecting, storing and selling your crops. Also see <a href="<?= e(url('/prices.php')) ?>"><?= e(t('nav.prices')) ?></a> and the <a href="<?= e(url('/crop_doctor.php')) ?>"><?= e(t('nav.crop_doctor')) ?></a>.</p>
    </div>
</div>
<nav class="tabs">
    <a class="<?= $category === '' ? 'active' : '' ?>" href="<?= e(url('/learn.php')) ?>">All</a>
    <?php foreach (ARTICLE_CATEGORIES as $k => $label): ?>
        <a class="<?= $category === $k ? 'active' : '' ?>" href="<?= e(url('/learn.php', ['category' => $k])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($articles): ?>
    <div class="article-grid">
        <?php foreach ($articles as $a): ?>
            <article class="card article-card">
                <span class="tag"><?= e(ARTICLE_CATEGORIES[$a['category']]) ?></span>
                <?php if ($a['language'] !== 'en'): ?><span class="tag"><?= e(LANGUAGES[$a['language']]) ?></span><?php endif; ?>
                <?php if ($a['sponsor_name']): ?><span class="badge badge-sponsored">Sponsored by <?= e($a['sponsor_name']) ?></span><?php endif; ?>
                <h2><a href="<?= e(url('/article.php', ['slug' => $a['slug']])) ?>"><?= e($a['title']) ?></a></h2>
                <p class="muted"><?= e($a['summary']) ?></p>
                <p class="muted small"><?= e(fmt_date($a['published_at'])) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card empty"><p>No articles in this section yet.</p></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
