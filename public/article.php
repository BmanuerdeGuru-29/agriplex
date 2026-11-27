<?php
require __DIR__ . '/../includes/bootstrap.php';

$s = db()->prepare('SELECT a.*, u.name AS author_name, p.name AS sponsor_name, p.website AS sponsor_site, p.id AS sponsor_id
                    FROM articles a LEFT JOIN users u ON u.id = a.author_id LEFT JOIN partners p ON p.id = a.sponsor_partner_id WHERE a.slug = ?');
$s->execute([query('slug')]);
$article = $s->fetch();
$me = current_user();
if (!$article || ($article['status'] !== 'published' && !($me && $me['role'] === 'admin'))) {
    abort(404, 'Article not found.');
}

$related = db()->prepare("SELECT slug, title FROM articles WHERE status = 'published' AND category = ? AND id <> ? ORDER BY published_at DESC LIMIT 4");
$related->execute([$article['category'], $article['id']]);
$related = $related->fetchAll();

$pageTitle = $article['title'];
require __DIR__ . '/../includes/header.php';
?>
<div class="read-progress" aria-hidden="true"></div>
<p class="breadcrumb"><a href="<?= e(url('/learn.php')) ?>"><?= e(t('nav.learn')) ?></a> › <?= e(ARTICLE_CATEGORIES[$article['category']]) ?></p>
<div class="layout-sidebar reverse">
    <article class="card article-body">
        <?php if ($article['status'] !== 'published'): ?><p class="flash flash-info">Draft — only admins can see this.</p><?php endif; ?>
        <?php if ($article['sponsor_name']): ?><p class="sponsor-label">Sponsored by <?= $article['sponsor_site'] ? '<a href="' . e(url('/go.php', ['p' => $article['sponsor_id'], 'src' => 'article'])) . '" rel="sponsored noopener" target="_blank">' . e($article['sponsor_name']) . '</a>' : e($article['sponsor_name']) ?></p><?php endif; ?>
        <h1><?= e($article['title']) ?></h1>
        <p class="muted small"><?= e(fmt_date($article['published_at'] ?? $article['created_at'])) ?><?= $article['author_name'] ? ' · ' . e($article['author_name']) : '' ?></p>
        <p class="lead"><?= e($article['summary']) ?></p>
        <?= render_article($article['body']) ?>
        <p class="muted small">General guidance only. For advice specific to your farm, talk to your local Agritex extension officer.</p>
    </article>
    <aside>
        <div class="card">
            <h2>Need help now?</h2>
            <p><a href="<?= e(url('/crop_doctor.php')) ?>">🌿 <?= e(t('nav.crop_doctor')) ?></a></p>
            <p><a href="<?= e(url('/prices.php')) ?>">📈 <?= e(t('nav.prices')) ?></a></p>
        </div>
        <?php if ($related): ?>
            <div class="card">
                <h2>More in <?= e(ARTICLE_CATEGORIES[$article['category']]) ?></h2>
                <ul class="todo-list">
                    <?php foreach ($related as $r): ?><li><a href="<?= e(url('/article.php', ['slug' => $r['slug']])) ?>"><?= e($r['title']) ?></a></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
