<?php
if (!function_exists('current_user')) {
    http_response_code(404);
    exit;
}
$adminPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$openDisputes = (int) db()->query("SELECT COUNT(*) FROM disputes WHERE status = 'open'")->fetchColumn();
$pendingPayouts = (int) db()->query("SELECT COUNT(*) FROM payouts WHERE status IN ('pending', 'failed')")->fetchColumn();
$newReferrals = (int) db()->query("SELECT COUNT(*) FROM referrals WHERE kind = 'finance_application' AND status = 'new'")->fetchColumn();
$adminLinks = [
    'index.php'    => 'Overview',
    'users.php'    => 'Users',
    'listings.php' => 'Listings',
    'orders.php'   => 'Orders',
    'deliveries.php' => 'Deliveries',
    'disputes.php' => 'Disputes' . ($openDisputes ? " ($openDisputes)" : ''),
    'payments.php' => 'Payments',
    'articles.php' => 'Articles',
    'partners.php' => 'Partners',
    'referrals.php' => 'Referrals' . ($newReferrals ? " ($newReferrals)" : ''),
    'payouts.php'  => 'Payouts' . ($pendingPayouts ? " ($pendingPayouts)" : ''),
    'payout_batches.php' => 'Payout batches',
    'audit.php'    => 'Audit log',
    '2fa.php'      => 'Two-factor',
];
?>
<div class="page-head"><h1>Admin</h1></div>
<nav class="tabs">
    <?php foreach ($adminLinks as $file => $label): ?>
        <a class="<?= $adminPage === $file ? 'active' : '' ?>" href="<?= e(url('/admin/' . $file)) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
