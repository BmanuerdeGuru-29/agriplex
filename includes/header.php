<?php
/** @var string|null $pageTitle */
$me = current_user();
$hdrAgent = acting_agent();
$hdrUnread = $me ? unread_notification_count((int) $me['id']) : 0;
$hdrPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$hdrNav = function (string $file, string $label) use ($hdrPage): string {
    $active = $hdrPage === basename($file) ? ' class="active"' : '';
    return '<a' . $active . ' href="' . e(url($file)) . '">' . e($label) . '</a>';
};
?>
<!DOCTYPE html>
<html lang="<?= e(current_language()) ?>"<?= lite_mode() ? ' class="lite"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173d2a">
    <title><?= e(isset($pageTitle) ? $pageTitle . ' · ' . config('app_name') : config('app_name') . ' · Online Farmers Marketplace') ?></title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>">
</head>
<body>
<?php if ($hdrAgent): ?>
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
        <a class="brand" href="<?= e(url('/')) ?>">
            <svg viewBox="0 0 40 40" aria-hidden="true" focusable="false">
                <circle cx="20" cy="20" r="19" fill="#f2b632"/>
                <path d="M20 31V12" stroke="#123524" stroke-width="2.4" stroke-linecap="round"/>
                <path d="M20 15c-4-1-6-4-6-7 4 0 6 3 6 7zm0 0c4-1 6-4 6-7-4 0-6 3-6 7zM20 21c-4-1-6-4-6-7 4 0 6 3 6 7zm0 0c4-1 6-4 6-7-4 0-6 3-6 7zM20 27c-4-1-6-4-6-7 4 0 6 3 6 7zm0 0c4-1 6-4 6-7-4 0-6 3-6 7z" fill="#123524"/>
            </svg>
            <?= e(config('app_name')) ?>
        </a>
        <button class="nav-toggle" type="button" aria-label="Toggle menu" aria-expanded="false">☰</button>
        <nav class="main-nav">
            <?= $hdrNav('/listings.php', t('nav.marketplace')) ?>
            <?php if ($me): ?>
                <?= $hdrNav('/dashboard.php', t('nav.dashboard')) ?>
                <?php if ($me['role'] === 'farmer'): ?>
                    <?= $hdrNav('/my_listings.php', t('nav.my_listings')) ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'agent'): ?>
                    <?= $hdrNav('/agent/farmers.php', t('nav.farmers')) ?>
                <?php endif; ?>
                <?php if (in_array($me['role'], ['farmer', 'buyer'], true)): ?>
                    <?= $hdrNav('/negotiations.php', t('nav.negotiations')) ?>
                    <?= $hdrNav('/orders.php', t('nav.orders')) ?>
                    <?= $hdrNav('/jobs.php', t('nav.deliveries')) ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'transporter'): ?>
                    <?= $hdrNav('/jobs.php', t('nav.jobs')) ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'admin'): ?>
                    <?= $hdrNav('/admin/index.php', t('nav.admin')) ?>
                <?php endif; ?>
                <?= $hdrNav('/crop_doctor.php', t('nav.crop_doctor')) ?>
                <?= $hdrNav('/learn.php', t('nav.learn')) ?>
                <a class="bell<?= $hdrPage === 'notifications.php' ? ' active' : '' ?>" href="<?= e(url('/notifications.php')) ?>" title="<?= e(t('nav.notifications')) ?>">🔔<?php if ($hdrUnread): ?><span class="bell-count"><?= $hdrUnread > 99 ? '99+' : (int) $hdrUnread ?></span><?php endif; ?></a>
                <?= $hdrNav('/profile.php', t('nav.profile')) ?>
                <span class="nav-user"><?= e($me['name']) ?> <small>(<?= e(ROLES[$me['role']] ?? ucfirst($me['role'])) ?>)</small></span>
                <form method="post" action="<?= e(url('/logout.php')) ?>" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="link-button"><?= e(t('nav.logout')) ?></button>
                </form>
            <?php else: ?>
                <?= $hdrNav('/learn.php', t('nav.learn')) ?>
                <?= $hdrNav('/prices.php', t('nav.prices')) ?>
                <?= $hdrNav('/login.php', t('nav.login')) ?>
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
