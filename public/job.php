<?php
require __DIR__ . '/../includes/bootstrap.php';

$me  = require_login();
$job = find_job(query_int('id'));
if (!$job) {
    abort(404, 'Delivery job not found.');
}
// Transporters who bid can keep seeing the job after bidding closes.
$myBid = null;
if ($me['role'] === 'transporter') {
    $s = db()->prepare('SELECT * FROM delivery_bids WHERE job_id = ? AND transporter_id = ?');
    $s->execute([$job['id'], $me['id']]);
    $myBid = $s->fetch() ?: null;
}
if (!can_view_job($job, $me) && !$myBid) {
    abort(404, 'Delivery job not found.');
}

$error = null;
if (is_post()) {
    csrf_check();
    $action = input('action');
    $ok = 'Delivery job updated.';
    switch ($action) {
        case 'bid':
            $error = place_bid($job, $me, parse_amount(input('amount')), input('pickup_eta'), input('message'));
            $ok = 'Your bid has been sent to the buyer.';
            break;
        case 'withdraw_bid':
            $error = withdraw_bid($job, $me);
            $ok = 'Bid withdrawn.';
            break;
        case 'accept_bid':
            $error = accept_bid($job, $me, (int) input('bid_id'));
            $ok = 'Bid accepted. Pay the transport fee to confirm the booking.';
            break;
        case 'reopen':
            $error = reopen_job($job, $me);
            $ok = 'Job reopened for bids.';
            break;
        case 'pay':
            [$error, $redirect] = start_transport_payment($job, $me, input('method', 'web'), input('phone'));
            if (!$error) {
                header('Location: ' . $redirect);
                exit;
            }
            break;
        case 'pickup':
        case 'deliver':
            $error = transporter_update($job, $me, $action, input('note'), $_FILES['photo'] ?? null);
            $ok = $action === 'pickup' ? 'Marked as collected. The order is now in transit.' : 'Marked as delivered. The buyer has been asked to confirm.';
            break;
        case 'cancel':
            $error = cancel_job($job, $me, input('note'));
            $ok = (int) $me['id'] === (int) $job['transporter_id'] ? 'You have withdrawn from this job.' : 'Delivery job cancelled.';
            break;
        case 'rate':
            $error = rate_transporter($job, $me, (int) input('score'), input('comment'));
            $ok = 'Thanks for rating the transporter.';
            break;
        default:
            $error = 'Unknown action.';
    }
    if (!$error) {
        flash('success', $ok);
        redirect($action === 'cancel' && (int) $me['id'] === (int) $job['transporter_id'] ? '/jobs.php' : '/job.php', $action === 'cancel' && (int) $me['id'] === (int) $job['transporter_id'] ? [] : ['id' => $job['id']]);
    }
}

$isBuyer       = (int) $me['id'] === (int) $job['buyer_id'];
$isTransporter = (int) $me['id'] === (int) $job['transporter_id'];
$isAdmin       = $me['role'] === 'admin';
$bids          = ($isBuyer || $isAdmin) ? job_bids((int) $job['id']) : [];
$events        = delivery_events((int) $job['id']);
$blocker       = $me['role'] === 'transporter' && $job['status'] === 'open' ? bid_blocker($job, $me) : null;
$total         = $job['transport_fee'] !== null ? (float) $job['transport_fee'] + (float) $job['platform_margin'] : null;
$showContacts  = $isAdmin || (in_array($job['status'], ['assigned', 'picked_up', 'delivered', 'completed'], true) && ($isBuyer || $isTransporter || (int) $me['id'] === (int) $job['seller_id']));

$pageTitle = 'Delivery job #' . $job['id'];
require __DIR__ . '/../includes/header.php';
?>
<p class="breadcrumb"><a href="<?= e(url('/jobs.php')) ?>"><?= $me['role'] === 'transporter' ? 'Transport jobs' : 'Deliveries' ?></a> › #<?= e($job['id']) ?></p>
<div class="page-head">
    <div>
        <h1>Delivery job #<?= e($job['id']) ?></h1>
        <p class="muted"><?= e($job['cargo']) ?> · <?= e($job['pickup_district']) ?>, <?= e($job['pickup_province']) ?> → <?= e($job['dropoff_province']) ?></p>
    </div>
    <div><?= status_badge('job_' . $job['status']) ?></div>
</div>

<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<div class="layout-sidebar reverse">
    <section>
        <div class="card">
            <h2>Trip details</h2>
            <dl class="facts">
                <dt>Load</dt><dd><?= e($job['cargo']) ?></dd>
                <dt>Approx. weight</dt><dd><?= e(number_format((int) $job['weight_kg'])) ?> kg<?= $job['needs_refrigeration'] ? ' · <strong>needs refrigeration</strong>' : '' ?></dd>
                <dt>Pickup</dt><dd><?= e($job['pickup_district']) ?>, <?= e($job['pickup_province']) ?></dd>
                <dt>Drop-off</dt><dd><?= $showContacts ? nl2br(e($job['dropoff_address'])) . '<br>' : '' ?><?= e($job['dropoff_province']) ?></dd>
                <dt>Pickup from</dt><dd><?= e(fmt_date($job['pickup_date'])) ?></dd>
                <?php if ($job['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($job['notes'])) ?></dd><?php endif; ?>
                <?php if ($job['transporter_id']): ?>
                    <dt>Transporter</dt><dd><?= e($job['transporter_org'] ?: $job['transporter_name']) ?><br><span class="small"><?= reputation_html((int) $job['transporter_id']) ?></span></dd>
                    <dt>Transport fee</dt><dd><?= e(money($job['transport_fee'])) ?><?php if (!$isTransporter): ?> + <?= e(money($job['platform_margin'])) ?> Agriplex margin = <strong><?= e(money($total)) ?></strong><?php endif; ?></dd>
                <?php endif; ?>
                <?php if ($isBuyer || $isAdmin || (int) $me['id'] === (int) $job['seller_id']): ?>
                    <dt>Order</dt><dd><a href="<?= e(url('/order.php', ['id' => $job['order_id']])) ?>">#<?= e($job['order_id']) ?></a> <?= status_badge($job['order_status']) ?></dd>
                <?php endif; ?>
            </dl>
            <?php if ($showContacts): ?>
                <dl class="facts contacts">
                    <dt>Seller (pickup)</dt><dd><?= e($job['seller_org'] ?: $job['seller_name']) ?> · <?= e($job['seller_phone']) ?></dd>
                    <dt>Buyer (drop-off)</dt><dd><?= e($job['buyer_org'] ?: $job['buyer_name']) ?> · <?= e($job['buyer_phone']) ?></dd>
                    <?php if ($job['transporter_id']): ?><dt>Transporter</dt><dd><?= e($job['transporter_name']) ?> · <?= e($job['transporter_phone']) ?></dd><?php endif; ?>
                </dl>
            <?php else: ?>
                <p class="muted small">Contact details and the exact drop-off address are shared once the transport fee is paid.</p>
            <?php endif; ?>
        </div>

        <?php if ($bids): ?>
            <div class="card">
                <h2>Bids</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Transporter</th><th>Vehicle</th><th>Can collect</th><th>Price</th><th>You pay</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($bids as $b): ?>
                            <tr class="<?= $b['status'] === 'accepted' ? 'highlight' : '' ?>">
                                <td><?= e($b['transporter_org'] ?: $b['transporter_name']) ?><br><span class="small"><?= reputation_html((int) $b['transporter_id']) ?></span>
                                    <?php if ($b['message']): ?><br><span class="muted small"><?= e($b['message']) ?></span><?php endif; ?></td>
                                <td class="small"><?= e(VEHICLE_TYPES[$b['vehicle_type']] ?? '—') ?><br><?= e(number_format((int) $b['capacity_kg'])) ?> kg<?= $b['refrigerated'] ? ' · refrigerated' : '' ?></td>
                                <td><?= e(fmt_date($b['pickup_eta'])) ?></td>
                                <td><?= e(money($b['amount'])) ?></td>
                                <td><strong><?= e(money(money_sum($b['amount'], transport_margin_for((string) $b['amount'])))) ?></strong></td>
                                <td>
                                    <?php if ($isBuyer && $job['status'] === 'open' && $b['status'] === 'active'): ?>
                                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="accept_bid"><input type="hidden" name="bid_id" value="<?= e($b['id']) ?>">
                                            <button class="btn btn-small" type="submit">Accept</button></form>
                                    <?php else: ?>
                                        <?= status_badge('bid_' . $b['status']) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="muted small">"You pay" includes Agriplex's <?= e(config('transport.margin_percent')) ?>% transport margin. The transporter is paid only after you confirm delivery.</p>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>Trip timeline</h2>
            <ol class="timeline">
                <?php foreach ($events as $ev): ?>
                    <li>
                        <strong><?= e(ucwords(str_replace('_', ' ', $ev['status']))) ?></strong>
                        <span class="muted small"><?= e(fmt_datetime($ev['created_at'])) ?> · <?= e($ev['user_name'] ?: 'Agriplex') ?></span>
                        <?php if ($ev['note']): ?><p><?= e($ev['note']) ?></p><?php endif; ?>
                        <?php if ($ev['photo_path'] && ($isBuyer || $isTransporter || $isAdmin || (int) $me['id'] === (int) $job['seller_id'])): ?>
                            <a href="<?= e(url('/delivery_photo.php', ['e' => $ev['id']])) ?>" target="_blank" rel="noopener"><img class="evidence-photo" src="<?= e(url('/delivery_photo.php', ['e' => $ev['id']])) ?>" alt="Delivery photo"></a>
                            <?php if ($isBuyer || $isAdmin || (int) $me['id'] === (int) $job['seller_id']): ?>
                                <?= ai_grade_html(ai_latest('delivery_event_id', (int) $ev['id'], 'delivery'), (string) db()->query('SELECT quality_grade FROM orders WHERE id = ' . (int) $job['order_id'])->fetchColumn(), 'agreed') ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <aside>
        <div class="card">
            <h2>Next step</h2>

            <?php if ($me['role'] === 'transporter' && $job['status'] === 'open'): ?>
                <?php if ($blocker): ?>
                    <p class="flash flash-info"><?= e($blocker) ?></p>
                    <?php if (!transporter_profile((int) $me['id'])): ?><a class="btn btn-outline" href="<?= e(url('/profile.php')) ?>">Add vehicle details</a><?php endif; ?>
                <?php else: ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="bid">
                        <label>Your price for the trip (<?= e(config('currency')) ?>)
                            <input type="number" name="amount" min="1" step="0.01" required value="<?= e($myBid && $myBid['status'] === 'active' ? $myBid['amount'] : '') ?>">
                        </label>
                        <label>Date you can collect
                            <input type="date" name="pickup_eta" required min="<?= e(date('Y-m-d')) ?>" value="<?= e($myBid && $myBid['status'] === 'active' ? $myBid['pickup_eta'] : max(date('Y-m-d'), $job['pickup_date'])) ?>">
                        </label>
                        <label>Message <span class="muted">(optional)</span>
                            <textarea name="message" rows="2" maxlength="1000" placeholder="Vehicle, route, experience with this produce…"><?= e($myBid['message'] ?? '') ?></textarea>
                        </label>
                        <button class="btn btn-block" type="submit"><?= $myBid && $myBid['status'] === 'active' ? 'Update bid' : 'Place bid' ?></button>
                    </form>
                    <p class="muted small">You are paid this amount after the buyer confirms delivery. You are never asked to pay anything upfront.</p>
                    <?php if ($myBid && $myBid['status'] === 'active'): ?>
                        <form method="post"><?= csrf_field() ?><button class="btn btn-danger-outline btn-block" name="action" value="withdraw_bid">Withdraw bid</button></form>
                    <?php endif; ?>
                <?php endif; ?>

            <?php elseif ($isBuyer && $job['status'] === 'open'): ?>
                <p><?= count(array_filter($bids, fn ($b) => $b['status'] === 'active')) ? 'Compare the bids and accept one.' : 'Waiting for transporters to bid. Transporters serving ' . e($job['pickup_province']) . ' and ' . e($job['dropoff_province']) . ' can see this job.' ?></p>

            <?php elseif ($isBuyer && $job['status'] === 'awaiting_payment'): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="pay">
                    <p class="small">Pay <strong><?= e(money($total)) ?></strong> to book <?= e($job['transporter_name']) ?>. Agriplex holds it and pays the transporter after you confirm delivery.</p>
                    <fieldset class="pay-methods">
                        <legend>Pay with</legend>
                        <?php foreach (payment_methods() as $m => $label): ?>
                            <label class="radio-row"><input type="radio" name="method" value="<?= e($m) ?>" <?= $m === 'ecocash' ? 'checked' : '' ?> data-mobile="<?= $m === 'web' ? '0' : '1' ?>"> <?= e($label) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label data-phone-field>Mobile money number
                        <input type="tel" name="phone" value="<?= e($me['phone']) ?>" placeholder="0771234567">
                    </label>
                    <button class="btn btn-block" type="submit">Pay transport fee</button>
                </form>
                <form method="post"><?= csrf_field() ?><button class="btn btn-outline btn-block" name="action" value="reopen">Choose a different bid</button></form>

            <?php elseif ($isTransporter && $job['status'] === 'awaiting_payment'): ?>
                <p class="muted">Your bid was accepted. Waiting for the buyer to pay the transport fee; don't collect until the job shows as assigned.</p>

            <?php elseif ($isTransporter && in_array($job['status'], ['assigned', 'picked_up'], true)): ?>
                <?php $act = $job['status'] === 'assigned' ? 'pickup' : 'deliver'; ?>
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= e($act) ?>">
                    <p class="small"><?= $act === 'pickup' ? 'Collect the load from the seller, then mark it collected.' : 'At the drop-off, take a photo of the produce or the signed delivery note.' ?></p>
                    <label>Note <span class="muted">(optional)</span>
                        <input type="text" name="note" maxlength="500" placeholder="<?= $act === 'pickup' ? 'Vehicle plate, number of crates…' : 'Received by…' ?>">
                    </label>
                    <label>Photo <?= $act === 'deliver' ? '<strong>(required)</strong>' : '<span class="muted">(optional)</span>' ?>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" <?= $act === 'deliver' ? 'required' : '' ?>>
                    </label>
                    <button class="btn btn-block" type="submit"><?= $act === 'pickup' ? 'Mark as collected' : 'Mark as delivered' ?></button>
                </form>

            <?php elseif ($job['status'] === 'delivered'): ?>
                <p class="muted">Delivered. Waiting for the buyer to confirm delivery on the order; the transporter is paid then.</p>
                <?php if ($isBuyer): ?><a class="btn btn-block" href="<?= e(url('/order.php', ['id' => $job['order_id']])) ?>">Confirm on the order</a><?php endif; ?>

            <?php elseif ($job['status'] === 'completed'): ?>
                <p class="muted">Delivery completed<?= $isTransporter ? ' and your payout of ' . e(money($job['transport_fee'])) . ' has been created.' : '.' ?></p>
                <?php if (can_rate_transporter($job, $me)): ?>
                    <form method="post" class="rating-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="rate">
                        <p><strong>Rate the transporter</strong></p>
                        <div class="star-input" role="radiogroup" aria-label="Rating">
                            <?php for ($i = 5; $i >= 1; $i--): ?>
                                <input type="radio" id="tstar<?= $i ?>" name="score" value="<?= $i ?>" required><label for="tstar<?= $i ?>">★</label>
                            <?php endfor; ?>
                        </div>
                        <label>Comment <span class="muted">(optional)</span><textarea name="comment" rows="2" maxlength="1000"></textarea></label>
                        <button class="btn btn-small" type="submit">Submit rating</button>
                    </form>
                <?php endif; ?>

            <?php elseif ($job['status'] === 'cancelled'): ?>
                <p class="muted">This job was cancelled.</p>
            <?php else: ?>
                <p class="muted">Status: <?= e(str_replace('_', ' ', $job['status'])) ?>.</p>
            <?php endif; ?>

            <?php if (in_array($job['status'], ['open', 'awaiting_payment', 'assigned'], true) && ($isBuyer || $isAdmin || ($isTransporter && $job['status'] === 'assigned'))): ?>
                <hr>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <label>Reason <span class="muted">(optional)</span><input type="text" name="note" maxlength="500"></label>
                    <button class="btn btn-danger-outline btn-block" type="submit"
                            data-confirm="<?= $isTransporter ? 'Withdraw from this job? It will reopen for other transporters and the buyer will be refunded.' : 'Cancel this delivery job?' . ($job['status'] === 'assigned' ? ' The transport fee will be refunded.' : '') ?>">
                        <?= $isTransporter ? 'I can no longer do this trip' : 'Cancel delivery job' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
