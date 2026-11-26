<?php
/** @var string|null $pageTitle */
$me = current_user();
$agent = acting_agent();
$unread = $me ? unread_notification_count((int) $me['id']) : 0;
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');
$nav = function (string $file, string $label) use ($current): string {
    $active = $current === basename($file) ? ' class="active"' : '';
    return '<a' . $active . ' href="' . e(url($file)) . '">' . e($label) . '</a>';
};
?>
<!DOCTYPE html>
<html lang="<?= e(current_language()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(isset($pageTitle) ? $pageTitle . ' · ' . config('app_name') : config('app_name') . ' · Online Farmers Marketplace') ?></title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>">
</head>
<body>
<?php if ($agent): ?>
    <div class="assist-banner">
        <div class="container">
            🤝 <?= e(t('assist.banner', ['farmer' => $me['name']])) ?>
            <form method="post" action="<?= e(url('/agent/act.php')) ?>" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="stop">
                <button type="submit" class="btn btn-small btn-outline"><?= e(t('assist.stop')) ?></button>
            </form>
        </div>
    </div>
<?php endif; ?>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('/')) ?>">🌾 <?= e(config('app_name')) ?></a>
        <button class="nav-toggle" type="button" aria-label="Toggle menu" aria-expanded="false">☰</button>
        <nav class="main-nav">
            <?= $nav('/listings.php', t('nav.marketplace')) ?>
            <?php if ($me): ?>
                <?= $nav('/dashboard.php', t('nav.dashboard')) ?>
                <?php if ($me['role'] === 'farmer'): ?>
                    <?= $nav('/my_listings.php', t('nav.my_listings')) ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'agent'): ?>
                    <?= $nav('/agent/farmers.php', t('nav.farmers')) ?>
                <?php endif; ?>
                <?php if (in_array($me['role'], ['farmer', 'buyer'], true)): ?>
                    <?= $nav('/negotiations.php', t('nav.negotiations')) ?>
                    <?= $nav('/orders.php', t('nav.orders')) ?>
                    <?= $nav('/jobs.php', t('nav.deliveries')) ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'transporter'): ?>
                    <?= $nav('/jobs.php', t('nav.jobs')) ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'admin'): ?>
                    <?= $nav('/admin/index.php', t('nav.admin')) ?>
                <?php endif; ?>
                <?= $nav('/crop_doctor.php', t('nav.crop_doctor')) ?>
                <?= $nav('/learn.php', t('nav.learn')) ?>
                <a class="bell<?= $current === 'notifications.php' ? ' active' : '' ?>" href="<?= e(url('/notifications.php')) ?>" title="<?= e(t('nav.notifications')) ?>">🔔<?php if ($unread): ?><span class="bell-count"><?= $unread > 99 ? '99+' : (int) $unread ?></span><?php endif; ?></a>
                <?= $nav('/profile.php', t('nav.profile')) ?>
                <span class="nav-user"><?= e($me['name']) ?> <small>(<?= e(ROLES[$me['role']] ?? ucfirst($me['role'])) ?>)</small></span>
                <form method="post" action="<?= e(url('/logout.php')) ?>" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="link-button"><?= e(t('nav.logout')) ?></button>
                </form>
            <?php else: ?>
                <?= $nav('/learn.php', t('nav.learn')) ?>
                <?= $nav('/prices.php', t('nav.prices')) ?>
                <?= $nav('/login.php', t('nav.login')) ?>
                <a class="btn btn-small" href="<?= e(url('/register.php')) ?>"><?= e(t('nav.join')) ?></a>
            <?php endif; ?>
            <form method="post" action="<?= e(url('/lang.php')) ?>" class="inline lang-switch">
                <?= csrf_field() ?>
                <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>">
                <select name="lang" aria-label="<?= e(t('nav.language')) ?>" onchange="this.form.submit()">
                    <?php foreach (LANGUAGES as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= current_language() === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="link-button">OK</button></noscript>
            </form>
        </nav>
    </div>
</header>
<main class="container">
<?php foreach (take_flashes() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
<?php endforeach; ?>
