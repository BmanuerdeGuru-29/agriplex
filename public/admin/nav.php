<?php
if (!function_exists('current_user')) {
    http_response_code(404);
    exit;
}
$adminPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$openDisputes = (int) db()->query("SELECT COUNT(*) FROM disputes WHERE status = 'open'")->fetchColumn();
$adminLinks = [
    'index.php'    => 'Overview',
    'users.php'    => 'Users',
    'listings.php' => 'Listings',
    'orders.php'   => 'Orders',
    'disputes.php' => 'Disputes' . ($openDisputes ? " ($openDisputes)" : ''),
    'payments.php' => 'Payments',
];
?>
<div class="page-head"><h1>Admin</h1></div>
<nav class="tabs">
    <?php foreach ($adminLinks as $file => $label): ?>
        <a class="<?= $adminPage === $file ? 'active' : '' ?>" href="<?= e(url('/admin/' . $file)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
