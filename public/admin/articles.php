<?php
require __DIR__ . '/../../includes/bootstrap.php';

$me = require_login('admin');
$errors = [];
$editing = query_int('edit');
$form = ['title' => '', 'category' => 'growing', 'language' => 'en', 'summary' => '', 'body' => '', 'status' => 'draft', 'sponsor_partner_id' => ''];
$sponsors = db()->query('SELECT id, name FROM partners ORDER BY name')->fetchAll();

if ($editing) {
    $s = db()->prepare('SELECT * FROM articles WHERE id = ?');
    $s->execute([$editing]);
    $existing = $s->fetch();
    if (!$existing) {
        abort(404, 'Article not found.');
    }
    $form = array_intersect_key($existing, $form);
}

if (is_post()) {
    csrf_check();
    foreach (array_keys($form) as $k) {
        $form[$k] = $k === 'body' ? trim((string) ($_POST['body'] ?? '')) : input($k);
    }
    $sponsorId = in_array((int) $form['sponsor_partner_id'], array_map('intval', array_column($sponsors, 'id')), true) ? (int) $form['sponsor_partner_id'] : null;
    if (mb_strlen($form['title']) < 5 || mb_strlen($form['title']) > 200) {
        $errors[] = 'Enter a title (5–200 characters).';
    }
    if (!array_key_exists($form['category'], ARTICLE_CATEGORIES)) {
        $errors[] = 'Choose a category.';
    }
    if (!array_key_exists($form['language'], LANGUAGES)) {
        $errors[] = 'Choose a language.';
    }
    if (mb_strlen($form['summary']) < 10 || mb_strlen($form['summary']) > 300) {
        $errors[] = 'Enter a summary (10–300 characters).';
    }
    if (mb_strlen($form['body']) < 50) {
        $errors[] = 'The article body is too short.';
    }
    $status = $form['status'] === 'published' ? 'published' : 'draft';

    if (!$errors) {
        if ($editing) {
            db()->prepare(
                'UPDATE articles SET title = ?, category = ?, language = ?, summary = ?, body = ?, status = ?, sponsor_partner_id = ?,
                        published_at = IF(? = "published", COALESCE(published_at, NOW()), published_at) WHERE id = ?'
            )->execute([$form['title'], $form['category'], $form['language'], $form['summary'], $form['body'], $status, $sponsorId, $status, $editing]);
        } else {
            $slug = slugify($form['title']);
            $n = 1;
            $exists = db()->prepare('SELECT 1 FROM articles WHERE slug = ?');
            for ($base = $slug; $exists->execute([$slug]) && $exists->fetchColumn(); $n++) {
                $slug = $base . '-' . $n;
            }
            db()->prepare(
                'INSERT INTO articles (slug, title, category, language, summary, body, author_id, sponsor_partner_id, status, published_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, IF(? = "published", NOW(), NULL))'
            )->execute([$slug, $form['title'], $form['category'], $form['language'], $form['summary'], $form['body'], $me['id'], $sponsorId, $status, $status]);
        }
        flash('success', 'Article saved' . ($status === 'published' ? ' and published.' : ' as a draft.'));
        redirect('/admin/articles.php');
    }
}

$articles = db()->query('SELECT id, slug, title, category, language, status, published_at, updated_at FROM articles ORDER BY updated_at DESC')->fetchAll();

$pageTitle = 'Admin · Articles';
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/nav.php';
?>
<div class="layout-sidebar reverse">
    <section class="card">
        <h2><?= $editing ? 'Edit article' : 'New article' ?></h2>
        <?php if ($errors): ?>
            <div class="flash flash-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <label>Title <input type="text" name="title" value="<?= e($form['title']) ?>" required maxlength="200"></label>
            <div class="grid-3">
                <label>Category
                    <select name="category"><?php foreach (ARTICLE_CATEGORIES as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['category'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                </label>
                <label>Language
                    <select name="language"><?php foreach (LANGUAGES as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['language'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                </label>
                <label>Status
                    <select name="status"><option value="draft" <?= $form['status'] === 'draft' ? 'selected' : '' ?>>Draft</option><option value="published" <?= $form['status'] === 'published' ? 'selected' : '' ?>>Published</option></select>
                </label>
            </div>
            <label>Summary <input type="text" name="summary" value="<?= e($form['summary']) ?>" required maxlength="300"></label>
            <label>Sponsored by <span class="muted">(shown as "Sponsored" to readers)</span>
                <select name="sponsor_partner_id">
                    <option value="">Not sponsored</option>
                    <?php foreach ($sponsors as $sp): ?><option value="<?= e($sp['id']) ?>" <?= (string) $form['sponsor_partner_id'] === (string) $sp['id'] ? 'selected' : '' ?>><?= e($sp['name']) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Body
                <textarea name="body" rows="16" required><?= e($form['body']) ?></textarea>
            </label>
            <p class="muted small">Formatting: leave a blank line between paragraphs, start a line with <code>## </code> for a heading and <code>- </code> for a bullet. HTML is not allowed.</p>
            <button class="btn" type="submit">Save article</button>
            <?php if ($editing): ?><a class="btn btn-outline" href="<?= e(url('/admin/articles.php')) ?>">Cancel</a><?php endif; ?>
        </form>
    </section>
    <aside class="card">
        <h2>Articles</h2>
        <ul class="todo-list">
            <?php foreach ($articles as $a): ?>
                <li>
                    <a href="<?= e(url('/admin/articles.php', ['edit' => $a['id']])) ?>"><?= e($a['title']) ?></a>
                    <br><span class="muted small"><?= e(ARTICLE_CATEGORIES[$a['category']]) ?> · <?= e(LANGUAGES[$a['language']]) ?> · <?= e($a['status']) ?></span>
                    · <a class="small" href="<?= e(url('/article.php', ['slug' => $a['slug']])) ?>">view</a>
                </li>
            <?php endforeach; ?>
            <?php if (!$articles): ?><li class="muted">No articles yet.</li><?php endif; ?>
        </ul>
    </aside>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
