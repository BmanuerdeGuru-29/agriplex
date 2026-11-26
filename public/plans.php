<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer', 'buyer');
$error = null;

if (is_post()) {
    csrf_check();
    [$error, $redirect] = start_subscription_payment($me, input('plan'), input('method', 'web'), input('phone'));
    if (!$error) {
        header('Location: ' . $redirect);
        exit;
    }
}

$plans   = plans_for_role($me['role']);
$currentPlan = active_plan((int) $me['id']);
$paidTo  = plan_paid_until((int) $me['id']);
$history = db()->prepare("SELECT s.*, p.name FROM subscriptions s JOIN plans p ON p.code = s.plan_code WHERE s.user_id = ? AND s.status = 'active' ORDER BY s.starts_at DESC LIMIT 12");
$history->execute([$me['id']]);
$history = $history->fetchAll();

$pageTitle = 'Plans';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Agriplex plans</h1>
        <p class="muted">Agriplex is free to use. Plans add tools for co-operatives and businesses that trade often.</p>
    </div>
</div>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($currentPlan): ?>
    <div class="card callout">
        <h2>✅ You're on <?= e($currentPlan['name']) ?></h2>
        <p>Paid until <strong><?= e(fmt_date($paidTo)) ?></strong>. Renewing adds another <?= SUBSCRIPTION_DAYS ?> days after that date.</p>
        <p>
            <?php if ((int) $currentPlan['featured_listings']): ?><a class="btn btn-small btn-outline" href="<?= e(url('/my_listings.php')) ?>">Feature listings (<?= featured_count((int) $me['id']) ?>/<?= (int) $currentPlan['featured_listings'] ?>)</a><?php endif; ?>
            <?php if ((int) $currentPlan['saved_searches']): ?><a class="btn btn-small btn-outline" href="<?= e(url('/saved_searches.php')) ?>">New-listing alerts</a><?php endif; ?>
            <?php if ((int) $currentPlan['reports']): ?><a class="btn btn-small btn-outline" href="<?= e(url('/reports.php')) ?>">Download report (CSV)</a><?php endif; ?>
        </p>
    </div>
<?php endif; ?>

<div class="plan-grid">
    <div class="card plan-card">
        <h2>Free</h2>
        <p class="price large">US$0</p>
        <ul>
            <li>List, buy and negotiate</li>
            <li>Secure payments held until delivery</li>
            <li>Transport bids, crop doctor, farming advice</li>
            <?php if ($me['role'] === 'buyer'): ?><li><?= e(config('payments.buyer_fee_percent')) ?>% platform fee on purchases</li><?php endif; ?>
        </ul>
    </div>
    <?php foreach ($plans as $p): ?>
        <div class="card plan-card <?= $currentPlan && $currentPlan['code'] === $p['code'] ? 'plan-current' : '' ?>">
            <h2><?= e($p['name']) ?></h2>
            <p class="price large"><?= e(money($p['price_monthly'])) ?> <span>/ <?= SUBSCRIPTION_DAYS ?> days</span></p>
            <p class="muted"><?= e($p['description']) ?></p>
            <ul>
                <?php if ($p['buyer_fee_percent'] !== null): ?><li><strong><?= e((float) $p['buyer_fee_percent']) ?>% platform fee</strong> instead of <?= e(config('payments.buyer_fee_percent')) ?>%</li><?php endif; ?>
                <?php if ((int) $p['featured_listings']): ?><li>Feature up to <?= (int) $p['featured_listings'] ?> listings at the top of the marketplace</li><?php endif; ?>
                <?php if ((int) $p['saved_searches']): ?><li>Up to <?= (int) $p['saved_searches'] ?> alerts for new matching listings</li><?php endif; ?>
                <?php if ((int) $p['reports']): ?><li>Download your trade history as a spreadsheet (CSV)</li><?php endif; ?>
            </ul>
            <?php if (acting_agent()): ?>
                <p class="muted small">Plans can only be bought by the account owner.</p>
            <?php else: ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="plan" value="<?= e($p['code']) ?>">
                    <fieldset class="pay-methods">
                        <legend>Pay with</legend>
                        <?php foreach (payment_methods() as $m => $label): ?>
                            <label class="radio-row"><input type="radio" name="method" value="<?= e($m) ?>" <?= $m === 'ecocash' ? 'checked' : '' ?> data-mobile="<?= $m === 'web' ? '0' : '1' ?>"> <?= e($label) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label data-phone-field>Mobile money number <input type="tel" name="phone" value="<?= e($me['phone']) ?>" placeholder="0771234567"></label>
                    <button class="btn btn-block" type="submit"><?= $currentPlan ? 'Renew' : 'Get ' . e($p['name']) ?> · <?= e(money($p['price_monthly'])) ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<p class="muted small">Plans don't renew automatically: you'll get a reminder before yours ends. Payments are not refundable once the plan has started.</p>

<?php if ($history): ?>
    <section class="card">
        <h2>Plan history</h2>
        <ul class="todo-list">
            <?php foreach ($history as $h): ?>
                <li><?= e($h['name']) ?> · <?= e(fmt_date($h['starts_at'])) ?> – <?= e(fmt_date($h['ends_at'])) ?> · <?= e(money($h['price_paid'])) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
