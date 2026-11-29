<?php
require __DIR__ . '/../includes/bootstrap.php';

$me      = require_login();
$dispute = find_dispute(query_int('id'));
if (!$dispute || !can_view_dispute($dispute, $me)) {
    abort(404, 'Dispute not found.');
}

$error = null;
if (is_post()) {
    csrf_check();
    if (input('action') === 'resolve') {
        $amount = input('refund_amount') !== '' ? parse_amount(input('refund_amount')) : null;
        $error = resolve_dispute($dispute, $me, input('resolution'), $amount, input('note'));
        $ok = 'Dispute resolved. Payouts have been created.';
    } else {
        $error = add_dispute_message($dispute, $me, input('message'), $_FILES['photo'] ?? null);
        $ok = 'Message added.';
    }
    if (!$error) {
        flash('success', $ok);
        redirect('/dispute.php', ['id' => $dispute['id']]);
    }
}

$messages = dispute_messages((int) $dispute['id']);
$isAdmin  = $me['role'] === 'admin';
$goods    = (string) $dispute['total_amount'];
$agreedGrade = (string) db()->query('SELECT quality_grade FROM orders WHERE id = ' . (int) $dispute['order_id'])->fetchColumn();

$pageTitle = 'Dispute #' . $dispute['id'];
require __DIR__ . '/../includes/header.php';
?>
<p class="breadcrumb">
    <a href="<?= e(url($isAdmin ? '/admin/disputes.php' : '/orders.php')) ?>"><?= $isAdmin ? 'Disputes' : 'Orders' ?></a> ›
    <a href="<?= e(url('/order.php', ['id' => $dispute['order_id']])) ?>">Order #<?= e($dispute['order_id']) ?></a> › Dispute #<?= e($dispute['id']) ?>
</p>
<div class="page-head">
    <div>
        <h1>Dispute #<?= e($dispute['id']) ?>: <?= e(DISPUTE_REASONS[$dispute['reason']]) ?></h1>
        <p class="muted"><?= e($dispute['listing_title']) ?> · raised by <?= e($dispute['raised_by_name']) ?> on <?= e(fmt_datetime($dispute['created_at'])) ?></p>
    </div>
    <div><?= status_badge($dispute['status'] === 'open' ? 'dispute_open' : 'dispute_resolved') ?></div>
</div>

<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($dispute['status'] === 'resolved'): ?>
    <div class="card callout">
        <h2>Decision</h2>
        <p><strong><?= e(DISPUTE_RESOLUTIONS[$dispute['resolution']]) ?></strong><?php if ($dispute['resolution'] === 'partial'): ?>: <?= e(money($dispute['refund_amount'])) ?> refunded to the buyer, <?= e(money(cents_to_decimal(to_cents($goods) - to_cents($dispute['refund_amount'])))) ?> released to the seller<?php endif; ?>.</p>
        <p><?= nl2br(e($dispute['resolution_note'])) ?></p>
        <p class="muted small">Resolved by <?= e($dispute['resolved_by_name'] ?: 'Agriplex') ?> on <?= e(fmt_datetime($dispute['resolved_at'])) ?></p>
    </div>
<?php endif; ?>

<div class="layout-sidebar reverse">
    <section class="card">
        <h2>Evidence and messages</h2>
        <ol class="offer-thread">
            <?php foreach ($messages as $m): ?>
                <?php $mine = (int) $m['user_id'] === (int) $me['id']; ?>
                <li class="offer <?= $mine ? 'offer-mine' : '' ?> <?= $m['user_role'] === 'admin' ? 'offer-admin' : '' ?>">
                    <div class="offer-head">
                        <strong><?= $mine ? 'You' : e($m['user_name']) ?></strong>
                        <span class="muted small"><?= e(ucfirst($m['user_role'])) ?> · <?= e(fmt_datetime($m['created_at'])) ?></span>
                    </div>
                    <?php if ($m['message']): ?><p class="dispute-text"><?= nl2br(e($m['message'])) ?></p><?php endif; ?>
                    <?php if ($m['photo_path']): ?>
                        <a href="<?= e(url('/evidence.php', ['m' => $m['id']])) ?>" target="_blank" rel="noopener">
                            <img class="evidence-photo" src="<?= e(url('/evidence.php', ['m' => $m['id']])) ?>" alt="Evidence photo">
                        </a>
                        <?= ai_grade_html(ai_latest('dispute_message_id', (int) $m['id'], 'dispute'), $agreedGrade, 'agreed') ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>

        <?php if ($dispute['status'] === 'open'): ?>
            <hr>
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="message">
                <label>Add a message
                    <textarea name="message" rows="3" maxlength="2000" placeholder="<?= (int) $me['id'] === (int) $dispute['seller_id'] ? 'Give your side: dispatch photos, weighbridge slip, grading at pickup…' : '' ?>"></textarea>
                </label>
                <label>Photo <span class="muted">(optional)</span>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                </label>
                <button class="btn btn-outline" type="submit">Post</button>
            </form>
        <?php endif; ?>
    </section>

    <aside>
        <div class="card">
            <h2>Order</h2>
            <dl class="facts">
                <dt>Goods value</dt><dd><?= e(money($goods)) ?></dd>
                <dt>Platform fee</dt><dd><?= e(money($dispute['platform_fee'])) ?></dd>
                <dt>Order status</dt><dd><?= status_badge($dispute['order_status']) ?></dd>
            </dl>
            <?php if ($dispute['status'] === 'open'): ?><p class="muted small">Agriplex holds the payment while the dispute is open.</p><?php endif; ?>
        </div>

        <?php if ($isAdmin && $dispute['status'] === 'open'): ?>
            <div class="card">
                <h2>Resolve</h2>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resolve">
                    <?php foreach (DISPUTE_RESOLUTIONS as $v => $label): ?>
                        <label class="radio-row"><input type="radio" name="resolution" value="<?= e($v) ?>" required> <?= e($label) ?></label>
                    <?php endforeach; ?>
                    <label>Refund to buyer (partial only)
                        <input type="number" name="refund_amount" min="0.01" max="<?= e(cents_to_decimal(to_cents($goods) - 1)) ?>" step="0.01" placeholder="Less than <?= e(money($goods)) ?>">
                    </label>
                    <label>Decision note (shown to both parties)
                        <textarea name="note" rows="3" maxlength="1000" required></textarea>
                    </label>
                    <button class="btn btn-block" type="submit" data-confirm="Resolve this dispute? Payouts will be created and this cannot be undone.">Resolve and create payouts</button>
                </form>
                <p class="muted small">Full refunds include the platform fee. Release and partial outcomes keep the fee.</p>
            </div>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
