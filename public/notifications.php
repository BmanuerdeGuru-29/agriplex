<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login();

if (is_post()) {
    csrf_check();
    db()->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL')->execute([$me['id']]);
    redirect('/notifications.php');
}

// Opening a notification marks it read and follows its link.
if ($open = query_int('open')) {
    $s = db()->prepare('SELECT link FROM notifications WHERE id = ? AND user_id = ?');
    $s->execute([$open, $me['id']]);
    $link = $s->fetchColumn();
    db()->prepare('UPDATE notifications SET read_at = COALESCE(read_at, NOW()) WHERE id = ? AND user_id = ?')->execute([$open, $me['id']]);
    if ($link && str_starts_with((string) $link, '/') && !str_starts_with((string) $link, '//')) {
        header('Location: ' . url((string) $link));
        exit;
    }
    redirect('/notifications.php');
}

$s = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100');
$s->execute([$me['id']]);
$items = $s->fetchAll();

$pageTitle = t('nav.notifications');
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <h1>🔔 <?= e(t('nav.notifications')) ?></h1>
    <?php if (array_filter($items, fn ($n) => $n['read_at'] === null)): ?>
        <form method="post"><?= csrf_field() ?><button class="btn btn-small btn-outline" type="submit">Mark all as read</button></form>
    <?php endif; ?>
</div>
<?php if ($items): ?>
    <ul class="card notification-list">
        <?php foreach ($items as $n): ?>
            <li class="<?= $n['read_at'] === null ? 'unread' : '' ?>">
                <a href="<?= e(url('/notifications.php', ['open' => $n['id']])) ?>"><?= e($n['message']) ?></a>
                <span class="muted small"><?= e(fmt_datetime($n['created_at'])) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <div class="card empty"><p>No notifications yet.</p></div>
<?php endif; ?>
<p class="muted small">You can choose SMS and WhatsApp alerts on your <a href="<?= e(url('/profile.php')) ?>">profile</a>.</p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
