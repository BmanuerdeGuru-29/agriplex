<?php
/** @var string|null $pageTitle */
$me = current_user();
$current = basename($_SERVER['SCRIPT_NAME'] ?? '');
$nav = function (string $file, string $label) use ($current): string {
    $active = $current === basename($file) ? ' class="active"' : '';
    return '<a' . $active . ' href="' . e(url($file)) . '">' . e($label) . '</a>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(isset($pageTitle) ? $pageTitle . ' · ' . config('app_name') : config('app_name') . ' · Online Farmers Marketplace') ?></title>
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('/')) ?>">🌾 <?= e(config('app_name')) ?></a>
        <button class="nav-toggle" type="button" aria-label="Toggle menu" aria-expanded="false">☰</button>
        <nav class="main-nav">
            <?= $nav('/listings.php', 'Marketplace') ?>
            <?php if ($me): ?>
                <?= $nav('/dashboard.php', 'Dashboard') ?>
                <?php if ($me['role'] === 'farmer'): ?>
                    <?= $nav('/my_listings.php', 'My listings') ?>
                <?php endif; ?>
                <?php if (in_array($me['role'], ['farmer', 'buyer'], true)): ?>
                    <?= $nav('/negotiations.php', 'Negotiations') ?>
                    <?= $nav('/orders.php', 'Orders') ?>
                    <?= $nav('/jobs.php', 'Deliveries') ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'transporter'): ?>
                    <?= $nav('/jobs.php', 'Jobs') ?>
                <?php endif; ?>
                <?php if ($me['role'] === 'admin'): ?>
                    <?= $nav('/admin/index.php', 'Admin') ?>
                <?php endif; ?>
                <?= $nav('/crop_doctor.php', 'Crop doctor') ?>
                <?= $nav('/profile.php', 'Profile') ?>
                <span class="nav-user"><?= e($me['name']) ?> <small>(<?= e(ROLES[$me['role']] ?? ucfirst($me['role'])) ?>)</small></span>
                <form method="post" action="<?= e(url('/logout.php')) ?>" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="link-button">Log out</button>
                </form>
            <?php else: ?>
                <?= $nav('/login.php', 'Log in') ?>
                <a class="btn btn-small" href="<?= e(url('/register.php')) ?>">Join Agriplex</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="container">
<?php foreach (take_flashes() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
<?php endforeach; ?>
