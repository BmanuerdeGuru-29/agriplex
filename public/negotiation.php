<?php
require __DIR__ . '/../includes/bootstrap.php';

$me  = require_login();
$neg = find_negotiation(query_int('id'));
if (!$neg || !can_view_deal($neg, $me)) {
    abort(404, 'Negotiation not found.');
}

$error = null;
if (is_post()) {
    csrf_check();
    $action = input('action');
    switch ($action) {
        case 'counter':
            $error = counter_offer($neg, $me, parse_amount(input('price')), parse_amount(input('quantity')), input('grade'), input('message'));
            if (!$error) {
                flash('success', 'Counter-offer sent.');
            }
            break;
        case 'accept':
            [$error, $orderId] = accept_offer($neg, $me);
            if (!$error) {
                flash('success', 'Offer accepted. An order has been created.');
                redirect('/order.php', ['id' => $orderId]);
            }
            break;
        case 'reject':
            $error = reject_negotiation($neg, $me);
            if (!$error) {
                flash('info', 'Offer rejected. The negotiation is closed.');
            }
            break;
        case 'cancel':
            $error = cancel_negotiation($neg, $me);
            if (!$error) {
                flash('info', 'You withdrew from this negotiation.');
            }
            break;
        default:
            $error = 'Unknown action.';
    }
    if (!$error) {
        redirect('/negotiation.php', ['id' => $neg['id']]);
    }
}

$offers  = negotiation_offers((int) $neg['id']);
$last    = end($offers) ?: null;
$myTurn  = can_respond($neg, $me);
$isParty = (int) $me['id'] === (int) $neg['buyer_id'] || (int) $me['id'] === (int) $neg['seller_id'];

$pageTitle = 'Negotiation: ' . $neg['listing_title'];
require __DIR__ . '/../includes/header.php';
?>
<p class="breadcrumb"><a href="<?= e(url('/negotiations.php')) ?>">Negotiations</a> › #<?= e($neg['id']) ?></p>
<div class="page-head">
    <div>
        <h1><?= e($neg['listing_title']) ?></h1>
        <p class="muted">
            Buyer: <strong><?= e($neg['buyer_org'] ?: $neg['buyer_name']) ?></strong> ·
            Seller: <strong><?= e($neg['seller_org'] ?: $neg['seller_name']) ?></strong> ·
            Listed at <?= e(money($neg['list_price'])) ?> / <?= e($neg['unit']) ?> (<?= e(grade_label($neg['list_grade'])) ?>)
        </p>
        <p class="small">
            <?php $other = (int) $me['id'] === (int) $neg['buyer_id'] ? 'seller' : 'buyer'; ?>
            <?= $me['role'] === 'admin' ? 'Seller' : ucfirst($other) ?> reputation:
            <?= reputation_html((int) ($me['role'] === 'admin' || $other === 'seller' ? $neg['seller_id'] : $neg['buyer_id'])) ?>
        </p>
    </div>
    <div><?= status_badge($neg['status']) ?></div>
</div>

<?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($neg['order_id']): ?>
    <div class="flash flash-success">Agreed. <a href="<?= e(url('/order.php', ['id' => $neg['order_id']])) ?>">View order #<?= e($neg['order_id']) ?> →</a></div>
<?php endif; ?>

<div class="layout-sidebar reverse">
    <section class="card">
        <h2>Offer history</h2>
        <ol class="offer-thread">
            <?php foreach ($offers as $o): ?>
                <?php $mine = (int) $o['from_user_id'] === (int) $me['id']; ?>
                <li class="offer <?= $mine ? 'offer-mine' : '' ?>">
                    <div class="offer-head">
                        <strong><?= $mine ? 'You' : e($o['from_name']) ?></strong>
                        <span class="muted small"><?= e(ucfirst($o['from_role'])) ?> · <?= e(fmt_datetime($o['created_at'])) ?></span>
                    </div>
                    <div class="offer-terms">
                        <span><?= e(qty($o['quantity'])) ?> <?= e($neg['unit']) ?></span>
                        <span>@ <?= e(money($o['price_per_unit'])) ?></span>
                        <span><?= e(grade_label($o['quality_grade'])) ?></span>
                        <strong>= <?= e(money(cents_to_decimal(line_total_cents($o['price_per_unit'], $o['quantity'])))) ?></strong>
                    </div>
                    <?php if ($o['message']): ?><p class="offer-message"><?= nl2br(e($o['message'])) ?></p><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <aside>
        <?php if ($myTurn && $last): ?>
            <div class="card">
                <h2>Respond</h2>
                <p>Latest offer: <strong><?= e(qty($last['quantity'])) ?> <?= e($neg['unit']) ?> @ <?= e(money($last['price_per_unit'])) ?></strong>, <?= e(grade_label($last['quality_grade'])) ?>.</p>
                <form method="post" class="inline-actions">
                    <?= csrf_field() ?>
                    <button class="btn" name="action" value="accept" type="submit" data-confirm="Accept this offer and create an order?">Accept offer</button>
                    <button class="btn btn-danger-outline" name="action" value="reject" type="submit" data-confirm="Reject this offer and close the negotiation?">Reject</button>
                </form>
                <hr>
                <h3>Or make a counter-offer</h3>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="counter">
                    <div class="grid-2">
                        <label>Price per <?= e($neg['unit']) ?>
                            <input type="number" name="price" value="<?= e($last['price_per_unit']) ?>" min="0.01" step="0.01" required data-total-price>
                        </label>
                        <label>Quantity
                            <input type="number" name="quantity" value="<?= e($last['quantity']) ?>" min="<?= e($neg['min_order_qty']) ?>" max="<?= e($neg['quantity_available']) ?>" step="0.01" required data-total-qty>
                        </label>
                    </div>
                    <label>Quality grade
                        <select name="grade">
                            <?php foreach (GRADES as $g): ?>
                                <option value="<?= e($g) ?>" <?= $last['quality_grade'] === $g ? 'selected' : '' ?>><?= e(grade_label($g)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Message <span class="muted">(optional)</span>
                        <textarea name="message" rows="2" maxlength="1000"></textarea>
                    </label>
                    <p class="offer-total">Total: <strong data-total-output data-currency="<?= e(config('currency')) ?>"></strong></p>
                    <button class="btn btn-outline btn-block" type="submit">Send counter-offer</button>
                </form>
            </div>
        <?php elseif ($neg['status'] === 'open' && $isParty): ?>
            <div class="card">
                <h2>Waiting for a reply</h2>
                <p class="muted">Your offer has been sent. You'll be able to respond once the other party replies.</p>
                <form method="post">
                    <?= csrf_field() ?>
                    <button class="btn btn-danger-outline btn-block" name="action" value="cancel" type="submit" data-confirm="Withdraw from this negotiation?">Withdraw</button>
                </form>
            </div>
        <?php else: ?>
            <div class="card">
                <h2>Negotiation <?= e($neg['status']) ?></h2>
                <p class="muted">No further offers can be made.</p>
                <a class="btn btn-outline" href="<?= e(url('/listing.php', ['id' => $neg['listing_id']])) ?>">View listing</a>
            </div>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
