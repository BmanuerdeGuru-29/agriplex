<?php
require __DIR__ . '/../includes/bootstrap.php';

$me = require_login('farmer', 'buyer');
$error = null;

if (is_post()) {
    csrf_check();
    if (input('action') === 'withdraw') {
        $error = withdraw_referral((int) input('id'), $me);
        if (!$error) {
            flash('info', 'Application withdrawn.');
            redirect('/finance.php');
        }
    } elseif (acting_agent()) {
        $error = 'Finance applications share personal data, so only the account owner can submit them.';
    } else {
        [$error, $refId] = apply_for_finance($me, (int) input('partner_id'), input('product'), parse_amount(input('amount')), input('purpose'), !empty($_POST['consent']));
        if (!$error) {
            flash('success', 'Application sent. Agriplex will pass it to the lender, who will contact you directly.');
            redirect('/finance.php');
        }
    }
}

$record  = track_record((int) $me['id']);
$lenders = partners_for('lender', $me['state'], $me['role']);
$apps = db()->prepare(
    "SELECT r.*, p.name AS partner_name FROM referrals r JOIN partners p ON p.id = r.partner_id
     WHERE r.user_id = ? AND r.kind = 'finance_application' ORDER BY r.id DESC"
);
$apps->execute([$me['id']]);
$apps = $apps->fetchAll();
$isFarmer = $me['role'] === 'farmer';

$pageTitle = 'Finance';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>💵 Finance</h1>
        <p class="muted"><?= $isFarmer ? 'Input loans and seasonal finance' : 'Invoice and stock financing' ?> from Agriplex partner lenders, using your trading history on Agriplex.</p>
    </div>
</div>
<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<div class="layout-sidebar reverse">
    <section>
        <div class="card">
            <h2>Your Agriplex track record</h2>
            <dl class="facts">
                <dt>Member since</dt><dd><?= e(fmt_date($record['member_since'])) ?></dd>
                <?php if ($isFarmer): ?>
                    <dt>Completed sales (12 months)</dt><dd><?= (int) $record['sales_12m_count'] ?> · <?= e(money($record['sales_12m_value'])) ?></dd>
                <?php else: ?>
                    <dt>Completed purchases (12 months)</dt><dd><?= (int) $record['purchases_12m_count'] ?> · <?= e(money($record['purchases_12m_value'])) ?></dd>
                <?php endif; ?>
                <dt>Paid orders (all time)</dt><dd><?= (int) $record['paid_orders_total'] ?></dd>
                <dt>Orders with a dispute</dt><dd><?= e($record['dispute_rate_pct']) ?>%</dd>
                <dt>Rating</dt><dd><?= $record['average_rating'] !== null ? '★ ' . e($record['average_rating']) . ' (' . (int) $record['rating_count'] . ')' : 'No ratings yet' ?></dd>
            </dl>
            <p class="muted small">This is only shared with a lender if you apply and agree. Lenders make their own decisions; Agriplex does not lend money or guarantee approval.</p>
        </div>

        <?php if ($apps): ?>
            <div class="card">
                <h2>Your applications</h2>
                <ul class="todo-list">
                    <?php foreach ($apps as $a): ?>
                        <li>
                            <strong><?= e($a['partner_name']) ?></strong> · <?= e($a['product']) ?> · <?= e(money($a['amount_requested'])) ?>
                            <span class="badge badge-ref_<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span>
                            <br><span class="muted small">Applied <?= e(fmt_date($a['created_at'])) ?> · shared with consent on <?= e(fmt_datetime($a['consent_at'])) ?></span>
                            <?php if (in_array($a['status'], ['new', 'sent', 'contacted'], true)): ?>
                                <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="id" value="<?= e($a['id']) ?>"><button class="link-button small" data-confirm="Withdraw this application?">Withdraw</button></form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <aside class="card">
        <h2>Apply through Agriplex</h2>
        <?php if (!$lenders): ?>
            <p class="muted">No partner lenders serve <?= e($me['state']) ?> yet.</p>
        <?php else: ?>
            <form method="post">
                <?= csrf_field() ?>
                <label>Lender
                    <select name="partner_id" required>
                        <?php foreach ($lenders as $l): ?>
                            <option value="<?= e($l['id']) ?>"><?= e($l['name']) ?><?= $l['products'] ? ' — ' . e($l['products']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Type of finance
                    <select name="product">
                        <?php foreach ($isFarmer ? ['Input loan', 'Equipment loan', 'Seasonal working capital'] : ['Invoice financing', 'Stock financing', 'Working capital'] as $p): ?>
                            <option><?= e($p) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Amount needed (US$) <input type="number" name="amount" min="10" step="1" required></label>
                <label>What is it for? <textarea name="purpose" rows="3" maxlength="500" required placeholder="<?= $isFarmer ? 'e.g. seed and fertiliser for 2 ha of tomatoes this season' : 'e.g. pay farmers on delivery for weekly vegetable orders' ?>"></textarea></label>
                <label class="radio-row consent"><input type="checkbox" name="consent" value="1" required>
                    I agree to share my name, contact details, location and the track record shown here with the lender I chose, so they can assess my application.</label>
                <button class="btn btn-block" type="submit">Send application</button>
            </form>
            <ul class="small muted partner-list">
                <?php foreach ($lenders as $l): ?><li><strong><?= e($l['name']) ?>:</strong> <?= e($l['description']) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
