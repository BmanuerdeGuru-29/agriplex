<?php
require __DIR__ . '/../includes/bootstrap.php';

$me    = require_login();
$order = find_order(query_int('id'));
if (!$order || !can_view_deal($order, $me)) {
    abort(404, 'Order not found.');
}

$error = null;
if (is_post()) {
    csrf_check();
    $action = input('action');
    switch ($action) {
        case 'pay':
            [$error, $checkoutUrl] = start_escrow_payment($order, $me, input('delivery_address'), input('method', 'web'), input('phone'));
            if (!$error) {
                header('Location: ' . $checkoutUrl);
                exit;
            }
            break;
        case 'dispute':
            [$error, $disputeId] = raise_dispute($order, $me, input('reason'), input('description'), $_FILES['photo'] ?? null);
            if (!$error) {
                flash('success', 'Dispute raised. Agriplex holds the payment until it is resolved.');
                redirect('/dispute.php', ['id' => $disputeId]);
            }
            break;
        case 'request_transport':
            [$error, $jobId] = post_delivery_job($order, $me, [
                'dropoff_province'    => input('dropoff_province'),
                'weight_kg'           => input('weight_kg'),
                'needs_refrigeration' => !empty($_POST['needs_refrigeration']),
                'pickup_date'         => input('pickup_date'),
                'notes'               => input('notes'),
            ]);
            if (!$error) {
                flash('success', 'Delivery job posted. Transporters can now bid.');
                redirect('/job.php', ['id' => $jobId]);
            }
            break;
        case 'rate':
            $error = submit_rating($order, $me, (int) input('score'), input('comment'));
            if (!$error) {
                flash('success', 'Thanks for your rating.');
                redirect('/order.php', ['id' => $order['id']]);
            }
            break;
        default:
            $error = perform_order_action($order, $me, $action, input('note'));
            if (!$error) {
                flash('success', 'Order updated.');
                redirect('/order.php', ['id' => $order['id']]);
            }
    }
}

$history  = order_history((int) $order['id']);
$actions  = allowed_order_actions($order, $me);
$party    = order_party($order, $me);
$payment  = find_payment_for_order((int) $order['id']);
$payouts  = payouts_for_order((int) $order['id']);
$jobs     = jobs_for_order((int) $order['id']);
$activeJob = active_job_for_order((int) $order['id']);
$transporterHandles = $activeJob && in_array($activeJob['status'], ['awaiting_payment', 'assigned', 'picked_up', 'delivered'], true);
$disputes = disputes_for_order((int) $order['id']);
$ratings  = ratings_for_order((int) $order['id']);
$canRate  = can_rate($order, $me);
$buyerPays = money_sum($order['total_amount'], $order['platform_fee']);

$steps   = ['agreed' => 'Agreed', 'paid' => 'Paid', 'in_transit' => 'In transit', 'delivered' => 'Delivered', 'settled' => 'Settled'];
$reached = array_flip(array_column($history, 'to_status'));
$waiting = [
    'agreed'     => 'Waiting for the buyer to pay' . ($order['pay_by'] ? ' by ' . fmt_datetime($order['pay_by']) . '. If it is not paid by then, the order is cancelled and the stock goes back on sale.' : '.'),
    'paid'       => 'Payment received and held by Agriplex. Waiting for the seller to dispatch.',
    'in_transit' => 'On the way. The buyer confirms delivery to release payment.',
    'delivered'  => 'Delivered. Waiting for the buyer to confirm or raise a dispute.',
    'disputed'   => 'A dispute is open. Agriplex holds the payment until the dispute is resolved.',
    'settled'    => 'This order is complete.',
    'refunded'   => 'This order was refunded to the buyer.',
    'cancelled'  => 'This order was cancelled.',
];

$pageTitle = 'Order #' . $order['id'];
require __DIR__ . '/../includes/header.php';
?>
<p class="breadcrumb"><a href="<?= e(url($me['role'] === 'admin' ? '/admin/orders.php' : '/orders.php')) ?>">Orders</a> › #<?= e($order['id']) ?></p>
<div class="page-head">
    <div>
        <h1>Order #<?= e($order['id']) ?></h1>
        <p class="muted"><?= e($order['listing_title']) ?> · placed <?= e(fmt_datetime($order['created_at'])) ?></p>
    </div>
    <div><?= status_badge($order['status']) ?></div>
</div>

<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<?php if (!in_array($order['status'], ['cancelled', 'refunded', 'disputed'], true)): ?>
    <ol class="progress">
        <?php $curIdx = array_search($order['status'], array_keys($steps), true); ?>
        <?php foreach (array_keys($steps) as $i => $key): ?>
            <li class="<?= isset($reached[$key]) || ($curIdx !== false && $i < $curIdx) ? 'done' : '' ?> <?= $order['status'] === $key ? 'current' : '' ?>"><?= e($steps[$key]) ?></li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>

<?php foreach ($disputes as $d): ?>
    <div class="flash <?= $d['status'] === 'open' ? 'flash-info' : 'flash-success' ?>">
        Dispute #<?= e($d['id']) ?> (<?= e(DISPUTE_REASONS[$d['reason']]) ?>) is <?= e($d['status']) ?>.
        <a href="<?= e(url('/dispute.php', ['id' => $d['id']])) ?>">View dispute →</a>
    </div>
<?php endforeach; ?>

<div class="layout-sidebar reverse">
    <section>
        <div class="card">
            <h2>Order details</h2>
            <dl class="facts">
                <dt>Quantity</dt><dd><?= e(qty($order['quantity'])) ?> <?= e($order['unit']) ?></dd>
                <dt>Price</dt><dd><?= e(money($order['price_per_unit'])) ?> / <?= e($order['unit']) ?></dd>
                <dt>Agreed grade</dt><dd><?= e(grade_label($order['quality_grade'])) ?></dd>
                <dt>Goods value</dt><dd><?= e(money($order['total_amount'])) ?></dd>
                <?php if ($party !== 'seller'): ?>
                    <dt>Platform fee</dt><dd><?= e(money($order['platform_fee'])) ?> <span class="muted small">(<?= e(config('payments.buyer_fee_percent')) ?>%, paid by buyer)</span></dd>
                    <dt>Buyer pays</dt><dd><strong><?= e(money($buyerPays)) ?></strong></dd>
                <?php else: ?>
                    <dt>You receive</dt><dd><strong><?= e(money($order['total_amount'])) ?></strong> <span class="muted small">on confirmed delivery</span></dd>
                <?php endif; ?>
                <dt>Pickup</dt><dd><?= e($order['pickup_district']) ?>, <?= e($order['pickup_state']) ?></dd>
                <dt>Delivery address</dt><dd><?= $order['delivery_address'] ? nl2br(e($order['delivery_address'])) : '<span class="muted">Not provided yet</span>' ?></dd>
                <?php if ($order['status'] === 'delivered' && $order['auto_confirm_at']): ?>
                    <dt>Auto-confirms</dt><dd><?= e(fmt_datetime($order['auto_confirm_at'])) ?> <span class="muted small">unless disputed</span></dd>
                <?php endif; ?>
            </dl>
        </div>

        <?php $aiDelivery = ai_latest('order_id', (int) $order['id'], 'delivery'); ?>
        <?php if ($aiDelivery && $party !== null): ?>
            <div class="card">
                <h2>Delivery photo check</h2>
                <?= ai_grade_html($aiDelivery, $order['quality_grade'], 'agreed') ?>
                <?php if ($party === 'buyer' && in_array($order['status'], ['delivered', 'in_transit'], true) && grade_rank($aiDelivery['grade']) !== null && grade_rank($aiDelivery['grade']) < (grade_rank($order['quality_grade']) ?? 0)): ?>
                    <p class="small">If the produce really is below the agreed grade, raise a dispute before confirming delivery.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($payment): ?>
            <div class="card">
                <h2>Payment</h2>
                <dl class="facts">
                    <dt>Status</dt><dd><?= status_badge('pay_' . $payment['status']) ?></dd>
                    <dt>Amount</dt><dd><?= e(money($payment['amount'])) ?> <span class="muted small"><?= e($payment['currency']) ?></span></dd>
                    <dt>Method</dt><dd><?= e(method_label($payment['method'])) ?><?= $payment['phone'] && $party !== 'seller' ? ' · ' . e($payment['phone']) : '' ?></dd>
                    <dt>Reference</dt><dd class="small"><?= e($payment['provider_ref']) ?><?= $payment['provider_txn_ref'] ? ' · ' . e(ucfirst($payment['provider'])) . ' ' . e($payment['provider_txn_ref']) : '' ?></dd>
                </dl>
                <?php if ($payment['status'] === 'created' && $party === 'buyer'): ?>
                    <p><a class="btn btn-small btn-outline" href="<?= e(url('/pay/status.php', ['ref' => $payment['provider_ref']])) ?>">Check payment status</a></p>
                <?php endif; ?>
                <?php if ($payouts): ?>
                    <h3>Payouts</h3>
                    <ul class="payout-list">
                        <?php foreach ($payouts as $po): ?>
                            <?php if ($party === 'admin' || ($po['type'] === 'seller_payout' && $party === 'seller') || ($po['type'] === 'buyer_refund' && $party === 'buyer')): ?>
                                <li>
                                    <?= ['seller_payout' => 'Payment to seller', 'buyer_refund' => 'Refund to buyer', 'transporter_payout' => 'Payment to transporter'][$po['type']] ?>:
                                    <strong><?= e(money($po['amount'])) ?></strong> <?= status_badge('payout_' . $po['status']) ?>
                                    <br><span class="muted small"><?= e($po['destination']) ?><?= $po['reference'] ? ' · ref ' . e($po['reference']) : '' ?></span>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="muted small">Agriplex holds the payment until delivery is confirmed, then pays the seller to their registered EcoCash, OneMoney or bank account.</p>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>Parties</h2>
            <?php $showPhones = !in_array($order['status'], ['agreed', 'cancelled'], true); ?>
            <dl class="facts">
                <dt>Seller</dt><dd><?= e($order['seller_org'] ?: $order['seller_name']) ?><?= $order['seller_org'] ? ' · ' . e($order['seller_name']) : '' ?><br><span class="small"><?= reputation_html((int) $order['seller_id']) ?></span><?= $showPhones && $order['seller_phone'] ? '<br><span class="muted small">' . e($order['seller_phone']) . '</span>' : '' ?></dd>
                <dt>Buyer</dt><dd><?= e($order['buyer_org'] ?: $order['buyer_name']) ?><?= $order['buyer_org'] ? ' · ' . e($order['buyer_name']) : '' ?><br><span class="small"><?= reputation_html((int) $order['buyer_id']) ?></span><?= $showPhones && $order['buyer_phone'] ? '<br><span class="muted small">' . e($order['buyer_phone']) . '</span>' : '' ?></dd>
            </dl>
            <p class="muted small">Phone numbers are shared once the order is paid.</p>
        </div>

        <?php if ($jobs): ?>
            <div class="card">
                <h2>Delivery</h2>
                <ul class="payout-list">
                    <?php foreach ($jobs as $j): ?>
                        <li><a href="<?= e(url('/job.php', ['id' => $j['id']])) ?>">Job #<?= e($j['id']) ?></a> <?= status_badge('job_' . $j['status']) ?>
                            <?= $j['transporter_name'] ? '· ' . e($j['transporter_name']) : '' ?>
                            <?= $j['transport_fee'] !== null && $party !== 'seller' ? '· ' . e(money((float) $j['transport_fee'] + (float) $j['platform_margin'])) : '' ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($ratings || $canRate): ?>
            <div class="card">
                <h2>Ratings</h2>
                <?php foreach ($ratings as $r): ?>
                    <div class="rating">
                        <?= stars_html((int) $r['score']) ?> <strong><?= e((int) $r['rater_id'] === (int) $me['id'] ? 'You' : $r['rater_name']) ?></strong>
                        <span class="muted small">· <?= e(fmt_date($r['created_at'])) ?></span>
                        <?php if ($r['comment']): ?><p><?= e($r['comment']) ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($canRate): ?>
                    <form method="post" class="rating-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="rate">
                        <p><strong>Rate the <?= $party === 'buyer' ? 'seller' : 'buyer' ?></strong></p>
                        <div class="star-input" role="radiogroup" aria-label="Rating">
                            <?php for ($i = 5; $i >= 1; $i--): ?>
                                <input type="radio" id="star<?= $i ?>" name="score" value="<?= $i ?>" required>
                                <label for="star<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>">★</label>
                            <?php endfor; ?>
                        </div>
                        <label>Comment <span class="muted">(optional)</span>
                            <textarea name="comment" rows="2" maxlength="1000"></textarea>
                        </label>
                        <button class="btn btn-small" type="submit">Submit rating</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>Timeline</h2>
            <ol class="timeline">
                <?php foreach ($history as $h): ?>
                    <li>
                        <strong><?= e(ucwords(str_replace('_', ' ', $h['to_status']))) ?></strong>
                        <span class="muted small"><?= e(fmt_datetime($h['created_at'])) ?> · <?= e($h['changed_by_name'] ?: 'Agriplex') ?></span>
                        <?php if ($h['note']): ?><p><?= e($h['note']) ?></p><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <aside>
        <div class="card">
            <h2>Next step</h2>
            <?php if (!array_diff($actions, ['cancel'])): ?>
                <p class="muted"><?= e($waiting[$order['status']] ?? '') ?></p>
            <?php endif; ?>

            <?php if (in_array('pay', $actions, true)): ?>
                <form method="post" class="action-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="pay">
                    <p class="small">Pay <strong><?= e(money($buyerPays)) ?></strong>. Agriplex holds it and pays the seller only after you confirm delivery.</p>
                    <?php if ($order['pay_by']): ?>
                        <p class="small"><strong>Pay by <?= e(fmt_datetime($order['pay_by'])) ?>.</strong> After that the order is cancelled and the stock goes back on sale.</p>
                    <?php endif; ?>
                    <label>Delivery address
                        <textarea name="delivery_address" rows="3" maxlength="500" required><?= e($order['delivery_address']) ?></textarea>
                    </label>
                    <fieldset class="pay-methods">
                        <legend>Pay with</legend>
                        <?php foreach (payment_methods() as $m => $label): ?>
                            <label class="radio-row"><input type="radio" name="method" value="<?= e($m) ?>" <?= $m === 'ecocash' ? 'checked' : '' ?> data-mobile="<?= $m === 'web' ? '0' : '1' ?>"> <?= e($label) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label data-phone-field>Mobile money number
                        <input type="tel" name="phone" value="<?= e($me['phone']) ?>" placeholder="0771234567" autocomplete="tel">
                    </label>
                    <button type="submit" class="btn btn-block"><?= e(ORDER_ACTIONS['pay']['label']) ?></button>
                </form>
            <?php endif; ?>

            <?php if ($party === 'buyer' && $order['status'] === 'paid' && !$activeJob): ?>
                <details class="transport-box" <?= query('transport') ? 'open' : '' ?>>
                    <summary>🚚 Need transport? Get bids from transporters</summary>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="request_transport">
                        <label>Drop-off province
                            <select name="dropoff_province" required>
                                <?php foreach (ZW_PROVINCES as $p): ?>
                                    <option value="<?= e($p) ?>" <?= $p === $me['state'] ? 'selected' : '' ?>><?= e($p) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="grid-2">
                            <label>Approx. weight (kg)
                                <input type="number" name="weight_kg" min="1" max="60000" value="<?= e(estimated_weight_kg($order)) ?>" required>
                            </label>
                            <label>Pickup from
                                <input type="date" name="pickup_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>" required>
                            </label>
                        </div>
                        <label class="radio-row"><input type="checkbox" name="needs_refrigeration" value="1"> Needs a refrigerated vehicle</label>
                        <label>Notes for transporters <span class="muted">(optional)</span>
                            <textarea name="notes" rows="2" maxlength="1000" placeholder="Loading help, access, delivery hours…"></textarea>
                        </label>
                        <button class="btn btn-outline btn-block" type="submit">Post delivery job</button>
                        <p class="muted small">The drop-off address is your delivery address above. You pay the transport fee only after you accept a bid.</p>
                    </form>
                </details>
            <?php endif; ?>

            <?php if ($transporterHandles): ?>
                <p class="small">🚚 An Agriplex transporter is handling this delivery. <a href="<?= e(url('/job.php', ['id' => $activeJob['id']])) ?>">Track job #<?= e($activeJob['id']) ?> →</a></p>
            <?php elseif ($activeJob): ?>
                <p class="small">🚚 Delivery job #<?= e($activeJob['id']) ?> is <?= e(str_replace('_', ' ', $activeJob['status'])) ?>. <a href="<?= e(url('/job.php', ['id' => $activeJob['id']])) ?>">View bids →</a></p>
            <?php endif; ?>

            <?php foreach (['dispatch', 'mark_delivered', 'confirm'] as $a): ?>
                <?php if (in_array($a, $actions, true) && !($transporterHandles && $a !== 'confirm')): ?>
                    <form method="post" class="action-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= e($a) ?>">
                        <?php if ($a === 'confirm'): ?>
                            <p class="small">Only confirm once you have received the produce and checked it. This releases <?= e(money($order['total_amount'])) ?> to the seller.</p>
                        <?php else: ?>
                            <label>Note <span class="muted">(optional)</span>
                                <input type="text" name="note" maxlength="500" placeholder="<?= $a === 'dispatch' ? 'Vehicle number, expected arrival…' : 'Received by, time…' ?>">
                            </label>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-block" <?= $a === 'confirm' ? 'data-confirm="Confirm delivery and release payment to the seller? This cannot be undone."' : '' ?>>
                            <?= e(ORDER_ACTIONS[$a]['label']) ?>
                        </button>
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if (in_array('dispute', $actions, true)): ?>
                <details class="dispute-box">
                    <summary>Problem with the delivery? Raise a dispute</summary>
                    <form method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="dispute">
                        <label>Reason
                            <select name="reason" required>
                                <?php foreach (DISPUTE_REASONS as $v => $label): ?>
                                    <option value="<?= e($v) ?>"><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>What went wrong?
                            <textarea name="description" rows="3" maxlength="5000" required minlength="10"></textarea>
                        </label>
                        <label>Photo evidence <span class="muted">(recommended)</span>
                            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                        </label>
                        <button type="submit" class="btn btn-danger-outline btn-block">Raise dispute</button>
                    </form>
                </details>
            <?php endif; ?>

            <?php if (in_array('cancel', $actions, true)): ?>
                <form method="post" class="action-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <label>Reason <span class="muted">(optional)</span>
                        <input type="text" name="note" maxlength="500">
                    </label>
                    <button type="submit" class="btn btn-danger-outline btn-block"
                            data-confirm="Cancel this order?<?= $order['status'] === 'paid' ? ' The buyer will receive a full refund.' : '' ?> The quantity will return to the listing.">
                        Cancel order<?= $order['status'] === 'paid' ? ' & refund buyer' : '' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
        <?php if ($party !== 'admin'): ?>
            <p class="small"><a href="<?= e(url('/negotiation.php', ['id' => $order['negotiation_id']])) ?>">View negotiation history</a></p>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
