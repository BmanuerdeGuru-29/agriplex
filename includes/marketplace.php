<?php
/**
 * Marketplace domain logic: negotiations and the order lifecycle.
 *
 * All functions that change state return null on success or an error string,
 * so pages can show the message to the user.
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Lookups
// ---------------------------------------------------------------------------

function find_listing(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT l.*, c.name AS crop_name, c.category AS crop_category,
                u.name AS seller_name, u.organization AS seller_org, u.district AS seller_district, u.verified_at AS seller_verified_at,
                u.state AS seller_state, u.created_at AS seller_since
         FROM listings l
         JOIN crops c ON c.id = l.crop_id
         JOIN users u ON u.id = l.seller_id
         WHERE l.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function find_negotiation(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT n.*, l.title AS listing_title, l.unit, l.price_per_unit AS list_price, l.quality_grade AS list_grade,
                l.quantity_available, l.min_order_qty, l.status AS listing_status,
                b.name AS buyer_name, b.organization AS buyer_org,
                s.name AS seller_name, s.organization AS seller_org,
                o.id AS order_id
         FROM negotiations n
         JOIN listings l ON l.id = n.listing_id
         JOIN users b ON b.id = n.buyer_id
         JOIN users s ON s.id = n.seller_id
         LEFT JOIN orders o ON o.negotiation_id = n.id
         WHERE n.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function negotiation_offers(int $negotiationId): array
{
    $stmt = db()->prepare(
        'SELECT o.*, u.name AS from_name, u.role AS from_role
         FROM negotiation_offers o JOIN users u ON u.id = o.from_user_id
         WHERE o.negotiation_id = ? ORDER BY o.id'
    );
    $stmt->execute([$negotiationId]);
    return $stmt->fetchAll();
}

function latest_offer(int $negotiationId): ?array
{
    $stmt = db()->prepare('SELECT * FROM negotiation_offers WHERE negotiation_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$negotiationId]);
    return $stmt->fetch() ?: null;
}

function find_order(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT o.*, l.title AS listing_title, l.district AS pickup_district, l.state AS pickup_state,
                b.name AS buyer_name, b.organization AS buyer_org, b.phone AS buyer_phone,
                s.name AS seller_name, s.organization AS seller_org, s.phone AS seller_phone
         FROM orders o
         JOIN listings l ON l.id = o.listing_id
         JOIN users b ON b.id = o.buyer_id
         JOIN users s ON s.id = o.seller_id
         WHERE o.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function order_history(int $orderId): array
{
    $stmt = db()->prepare(
        'SELECT h.*, u.name AS changed_by_name
         FROM order_status_history h LEFT JOIN users u ON u.id = h.changed_by
         WHERE h.order_id = ? ORDER BY h.id'
    );
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}

/** True if the user is a party to the negotiation/order or an admin. */
function can_view_deal(array $deal, array $user): bool
{
    return $user['role'] === 'admin'
        || (int) $deal['buyer_id'] === (int) $user['id']
        || (int) $deal['seller_id'] === (int) $user['id'];
}

// ---------------------------------------------------------------------------
// Negotiation
// ---------------------------------------------------------------------------

/** Validate offer terms against a listing. Returns an error or null. */
function validate_offer_terms(array $listing, ?float $price, ?float $quantity, string $grade): ?string
{
    if ($price === null) {
        return 'Enter a valid price per unit.';
    }
    if ($quantity === null) {
        return 'Enter a valid quantity.';
    }
    if (!in_array($grade, GRADES, true)) {
        return 'Choose a valid quality grade.';
    }
    if ($quantity < (float) $listing['min_order_qty']) {
        return 'The minimum order is ' . qty($listing['min_order_qty']) . ' ' . $listing['unit'] . '.';
    }
    if ($quantity > (float) $listing['quantity_available']) {
        return 'Only ' . qty($listing['quantity_available']) . ' ' . $listing['unit'] . ' is available.';
    }
    return null;
}

/**
 * A buyer opens a negotiation on a listing with a first offer.
 * Returns [error|null, negotiationId|null].
 */
function start_negotiation(array $listing, array $buyer, ?float $price, ?float $quantity, string $grade, string $message): array
{
    if ($buyer['role'] !== 'buyer') {
        return ['Only buyers can make offers.', null];
    }
    if ($listing['status'] !== 'active') {
        return ['This listing is not accepting offers.', null];
    }
    if (!rate_allow('offer', rate_subjects($buyer))) {
        return ['You have made a lot of offers in the last hour. Please wait a while before making more.', null];
    }
    if ($err = validate_offer_terms($listing, $price, $quantity, $grade)) {
        return [$err, null];
    }

    $pdo = db();
    $existing = $pdo->prepare("SELECT id FROM negotiations WHERE listing_id = ? AND buyer_id = ? AND status = 'open'");
    $existing->execute([$listing['id'], $buyer['id']]);
    if ($id = $existing->fetchColumn()) {
        return ['You already have an open negotiation on this listing.', (int) $id];
    }

    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO negotiations (listing_id, buyer_id, seller_id) VALUES (?, ?, ?)')
        ->execute([$listing['id'], $buyer['id'], $listing['seller_id']]);
    $negId = (int) $pdo->lastInsertId();
    add_offer($negId, (int) $buyer['id'], $price, $quantity, $grade, $message);
    notify((int) $listing['seller_id'], 'offer_received', [
        'listing' => $listing['title'], 'qty' => qty($quantity) . ' ' . $listing['unit'], 'price' => money($price),
        'buyer' => $buyer['organization'] ?: $buyer['name'],
    ], '/negotiation.php?id=' . $negId);
    $pdo->commit();

    return [null, $negId];
}

function add_offer(int $negId, int $fromUserId, float $price, float $quantity, string $grade, string $message): void
{
    if ($agent = acting_agent()) {
        $message = trim($message . ' [sent by field agent ' . $agent['name'] . ']');
    }
    db()->prepare(
        'INSERT INTO negotiation_offers (negotiation_id, from_user_id, price_per_unit, quantity, quality_grade, message)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$negId, $fromUserId, $price, $quantity, $grade, $message !== '' ? mb_substr($message, 0, 1000) : null]);
    db()->prepare('UPDATE negotiations SET updated_at = NOW() WHERE id = ?')->execute([$negId]);
}

/** Whose turn is it? The party who did NOT make the latest offer may respond. */
function can_respond(array $neg, array $user): bool
{
    if ($neg['status'] !== 'open') {
        return false;
    }
    $last = latest_offer((int) $neg['id']);
    $isParty = (int) $user['id'] === (int) $neg['buyer_id'] || (int) $user['id'] === (int) $neg['seller_id'];
    return $isParty && $last && (int) $last['from_user_id'] !== (int) $user['id'];
}

function counter_offer(array $neg, array $user, ?float $price, ?float $quantity, string $grade, string $message): ?string
{
    if (!can_respond($neg, $user)) {
        return 'You cannot make a counter-offer right now.';
    }
    $listing = find_listing((int) $neg['listing_id']);
    if (!$listing || $listing['status'] !== 'active') {
        return 'This listing is no longer accepting offers.';
    }
    if (!rate_allow('offer', rate_subjects($user))) {
        return 'You have made a lot of offers in the last hour. Please wait a while before making more.';
    }
    if ($err = validate_offer_terms($listing, $price, $quantity, $grade)) {
        return $err;
    }
    add_offer((int) $neg['id'], (int) $user['id'], $price, $quantity, $grade, $message);
    notify(negotiation_counterparty($neg, $user), 'counter_offer', [
        'listing' => $neg['listing_title'], 'qty' => qty($quantity) . ' ' . $neg['unit'], 'price' => money($price),
    ], '/negotiation.php?id=' . $neg['id']);
    return null;
}

function negotiation_counterparty(array $neg, array $user): int
{
    return (int) ((int) $user['id'] === (int) $neg['buyer_id'] ? $neg['seller_id'] : $neg['buyer_id']);
}

function reject_negotiation(array $neg, array $user): ?string
{
    if (!can_respond($neg, $user)) {
        return 'You cannot reject this offer.';
    }
    db()->prepare("UPDATE negotiations SET status = 'rejected' WHERE id = ? AND status = 'open'")->execute([$neg['id']]);
    notify(negotiation_counterparty($neg, $user), 'offer_rejected', ['listing' => $neg['listing_title']], '/negotiation.php?id=' . $neg['id']);
    return null;
}

function cancel_negotiation(array $neg, array $user): ?string
{
    $isParty = (int) $user['id'] === (int) $neg['buyer_id'] || (int) $user['id'] === (int) $neg['seller_id'];
    if (!$isParty || $neg['status'] !== 'open') {
        return 'This negotiation cannot be withdrawn.';
    }
    db()->prepare("UPDATE negotiations SET status = 'cancelled' WHERE id = ? AND status = 'open'")->execute([$neg['id']]);
    return null;
}

/**
 * Accept the latest offer: reserves stock and creates an order atomically.
 * Returns [error|null, orderId|null].
 */
function accept_offer(array $neg, array $user): array
{
    if (!can_respond($neg, $user)) {
        return ['You cannot accept this offer.', null];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock the negotiation and listing rows so two acceptances cannot oversell.
        $n = $pdo->prepare('SELECT * FROM negotiations WHERE id = ? FOR UPDATE');
        $n->execute([$neg['id']]);
        $n = $n->fetch();
        if (!$n || $n['status'] !== 'open') {
            $pdo->rollBack();
            return ['This negotiation is no longer open.', null];
        }

        $l = $pdo->prepare('SELECT * FROM listings WHERE id = ? FOR UPDATE');
        $l->execute([$n['listing_id']]);
        $listing = $l->fetch();

        $offer = latest_offer((int) $n['id']);
        if ((int) $offer['from_user_id'] === (int) $user['id']) {
            $pdo->rollBack();
            return ['You cannot accept your own offer.', null];
        }
        if ($listing['status'] !== 'active') {
            $pdo->rollBack();
            return ['This listing is no longer active.', null];
        }
        if (to_cents($offer['quantity']) > to_cents($listing['quantity_available'])) {
            $pdo->rollBack();
            return ['Not enough stock left: only ' . qty($listing['quantity_available']) . ' ' . $listing['unit'] . ' available.', null];
        }

        $remaining = cents_to_decimal(to_cents($listing['quantity_available']) - to_cents($offer['quantity'])); // quantities have 2 decimals too
        $pdo->prepare("UPDATE listings SET quantity_available = ?, status = IF(? <= 0, 'sold_out', status) WHERE id = ?")
            ->execute([$remaining, $remaining, $listing['id']]);

        $total = cents_to_decimal(line_total_cents($offer['price_per_unit'], $offer['quantity']));
        $pdo->prepare(
            'INSERT INTO orders (negotiation_id, listing_id, buyer_id, seller_id, quantity, unit, price_per_unit, quality_grade, total_amount, platform_fee, pay_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL ' . unpaid_order_hours() . ' HOUR)'
        )->execute([
            $n['id'], $listing['id'], $n['buyer_id'], $n['seller_id'],
            $offer['quantity'], $listing['unit'], $offer['price_per_unit'], $offer['quality_grade'], $total, platform_fee_for($total, (int) $n['buyer_id']),
        ]);
        $orderId = (int) $pdo->lastInsertId();

        $pdo->prepare("UPDATE negotiations SET status = 'accepted' WHERE id = ?")->execute([$n['id']]);
        log_order_status($orderId, null, 'agreed', (int) $user['id'], 'Offer accepted. The buyer has ' . unpaid_order_hours() . ' hours to pay before the stock is released.');
        notify(negotiation_counterparty($neg, $user), 'offer_accepted', ['listing' => $listing['title'], 'order' => $orderId], '/order.php?id=' . $orderId);

        $pdo->commit();
        return [null, $orderId];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ---------------------------------------------------------------------------
// Orders
// ---------------------------------------------------------------------------

/**
 * Order lifecycle with escrow:
 *
 *   agreed --pay (buyer, via payment partner)--> paid
 *   paid --dispatch (seller)--> in_transit
 *   in_transit --mark_delivered (seller)--> delivered   (starts the buyer's confirmation window)
 *   in_transit|delivered --confirm (buyer)--> settled   (escrow released to seller)
 *   delivered --window passes, no dispute--> settled    (auto-confirm, see cron/auto_confirm.php)
 *   in_transit|delivered --dispute (buyer)--> disputed  (admin resolves: settled or refunded)
 *   agreed --cancel--> cancelled;  paid --cancel--> cancelled with full refund
 *
 * Each action lists, per starting status, which parties may take it.
 */
const ORDER_ACTIONS = [
    'pay'            => ['label' => 'Pay now',                            'from' => ['agreed' => ['buyer']]],
    'dispatch'       => ['label' => 'Mark as dispatched',                 'from' => ['paid' => ['seller']]],
    'mark_delivered' => ['label' => 'Mark as delivered',                  'from' => ['in_transit' => ['seller']]],
    'confirm'        => ['label' => 'Confirm delivery & release payment', 'from' => ['in_transit' => ['buyer'], 'delivered' => ['buyer']]],
    'dispute'        => ['label' => 'Raise a dispute',                    'from' => ['in_transit' => ['buyer'], 'delivered' => ['buyer']]],
    'cancel'         => ['label' => 'Cancel order',                       'from' => ['agreed' => ['buyer', 'seller', 'admin'], 'paid' => ['seller', 'admin']]],
];

const ORDER_STATUSES = ['agreed', 'paid', 'in_transit', 'delivered', 'disputed', 'settled', 'refunded', 'cancelled'];
const ORDER_ACTIVE_STATUSES = ['agreed', 'paid', 'in_transit', 'delivered', 'disputed'];

/** Which party is this user in the order? */
function order_party(array $order, array $user): ?string
{
    if ($user['role'] === 'admin') {
        return 'admin';
    }
    if ((int) $order['buyer_id'] === (int) $user['id']) {
        return 'buyer';
    }
    if ((int) $order['seller_id'] === (int) $user['id']) {
        return 'seller';
    }
    return null;
}

/** List the actions this user may take on the order right now. */
function allowed_order_actions(array $order, array $user): array
{
    $party = order_party($order, $user);
    if ($party === null) {
        return [];
    }
    $actions = [];
    foreach (ORDER_ACTIONS as $action => $def) {
        if (in_array($party, $def['from'][$order['status']] ?? [], true)) {
            $actions[] = $action;
        }
    }
    return $actions;
}

/**
 * Perform a simple order action: dispatch, mark_delivered, confirm or cancel.
 * (Paying goes through start_escrow_payment(); disputes through raise_dispute().)
 */
function perform_order_action(array $order, array $user, string $action, string $note = ''): ?string
{
    if (!in_array($action, ['dispatch', 'mark_delivered', 'confirm', 'cancel'], true)
        || !in_array($action, allowed_order_actions($order, $user), true)) {
        return 'That action is not allowed for this order.';
    }
    if (in_array($action, ['dispatch', 'mark_delivered'], true)) {
        $job = active_job_for_order((int) $order['id']);
        if ($job && in_array($job['status'], ['awaiting_payment', 'assigned', 'picked_up', 'delivered'], true)) {
            return 'An Agriplex transporter is handling this delivery, so collection and delivery are updated by the transporter.';
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $o->execute([$order['id']]);
        $current = $o->fetch();
        if ($current['status'] !== $order['status']) {
            $pdo->rollBack();
            return 'The order changed while you were viewing it. Please review and try again.';
        }
        $from = $current['status'];

        switch ($action) {
            case 'dispatch':
                $to = 'in_transit';
                break;

            case 'mark_delivered':
                mark_order_delivered_locked($current, (int) $user['id'], $note);
                $pdo->commit();
                return null;

            case 'confirm':
                $to = 'settled';
                if (($err = settle_escrow_locked($current, 'release')) || ($err = settle_transport_locked($current, 'release'))) {
                    $pdo->rollBack();
                    return $err;
                }
                $pdo->prepare('UPDATE orders SET delivered_at = COALESCE(delivered_at, NOW()), auto_confirm_at = NULL WHERE id = ?')
                    ->execute([$current['id']]);
                $note = trim('Buyer confirmed delivery; ' . money($current['total_amount']) . ' released to seller. ' . $note);
                break;

            case 'cancel':
                $to = 'cancelled';
                if ($from === 'paid') {
                    if ($err = settle_escrow_locked($current, 'refund')) {
                        $pdo->rollBack();
                        return $err;
                    }
                    $note = trim('Full refund issued to buyer. ' . $note);
                }
                if ($err = settle_transport_locked($current, 'refund')) {
                    $pdo->rollBack();
                    return $err;
                }
                // An unfinished checkout is left as 'created': if the buyer still
                // completes it, apply_payment_event() refunds the money automatically.
                restore_listing_quantity($current);
                break;
        }

        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$to, $current['id']]);
        log_order_status((int) $current['id'], $from, $to, (int) $user['id'], $note);
        $link = '/order.php?id=' . $current['id'];
        if ($to === 'in_transit') {
            notify((int) $current['buyer_id'], 'order_dispatched', ['order' => $current['id']], $link);
        } elseif ($to === 'settled') {
            notify((int) $current['seller_id'], 'payment_released', ['order' => $current['id'], 'amount' => money($current['total_amount'])], $link);
        } elseif ($to === 'cancelled') {
            foreach ([(int) $current['buyer_id'], (int) $current['seller_id']] as $uid) {
                if ($uid !== (int) $user['id']) {
                    notify($uid, 'order_cancelled', ['order' => $current['id']], $link);
                }
            }
        }
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Move an in-transit order to delivered and start the buyer's confirmation
 * window. Caller holds the order lock inside a transaction.
 */
function mark_order_delivered_locked(array $order, int $userId, string $note = ''): void
{
    $hours = (int) config('payments.auto_confirm_hours');
    db()->prepare("UPDATE orders SET status = 'delivered', delivered_at = NOW(), auto_confirm_at = NOW() + INTERVAL $hours HOUR, confirm_reminded_at = NULL WHERE id = ?")
        ->execute([$order['id']]);
    log_order_status((int) $order['id'], $order['status'], 'delivered', $userId,
        trim($note . ' Buyer has ' . $hours . ' hours to confirm or raise a dispute.'));
    notify((int) $order['buyer_id'], 'order_delivered', ['order' => $order['id'], 'hours' => $hours], '/order.php?id=' . $order['id']);
}

// ---------------------------------------------------------------------------
// Unpaid orders
// ---------------------------------------------------------------------------
// Accepting an offer reserves the stock. If the buyer does not pay in time the
// order is cancelled and the stock goes back on sale, so nobody can tie up a
// farmer's produce by agreeing and never paying.

const PAY_REMINDER_HOURS = 12;
/** A checkout started this recently is left alone: the buyer may be approving it on their phone. */
const PAY_CHECKOUT_GRACE_MINUTES = 30;

function unpaid_order_hours(): int
{
    return max(1, (int) config('payments.unpaid_order_hours', 48));
}

/** Remind buyers whose payment deadline is near. Returns the number sent. */
function send_pay_reminders(): int
{
    $rows = db()->query(
        "SELECT id, buyer_id, pay_by FROM orders WHERE status = 'agreed' AND pay_reminded_at IS NULL
           AND pay_by IS NOT NULL AND pay_by > NOW() AND pay_by <= NOW() + INTERVAL " . PAY_REMINDER_HOURS . ' HOUR'
    )->fetchAll();
    $sent = 0;
    foreach ($rows as $o) {
        $u = db()->prepare("UPDATE orders SET pay_reminded_at = NOW() WHERE id = ? AND pay_reminded_at IS NULL AND status = 'agreed'");
        $u->execute([$o['id']]);
        if ($u->rowCount()) {
            $hours = max(1, (int) ceil((strtotime($o['pay_by']) - time()) / 3600));
            notify((int) $o['buyer_id'], 'pay_reminder', ['order' => $o['id'], 'hours' => $hours], '/order.php?id=' . $o['id']);
            $sent++;
        }
    }
    return $sent;
}

/**
 * Cancel agreed orders whose payment deadline has passed and return their
 * stock. A checkout still in progress gets a short grace period, and the
 * gateway is asked first in case the money arrived. Returns the number cancelled.
 */
function expire_unpaid_orders(): int
{
    $ids = db()->query("SELECT id FROM orders WHERE status = 'agreed' AND pay_by IS NOT NULL AND pay_by <= NOW()")->fetchAll(PDO::FETCH_COLUMN);
    $done = 0;
    foreach ($ids as $id) {
        // Did a payment go through that we have not heard about yet?
        $p = db()->prepare("SELECT * FROM payments WHERE order_id = ? AND purpose = 'order' AND status = 'created' ORDER BY id DESC LIMIT 1");
        $p->execute([$id]);
        if ($pending = $p->fetch()) {
            refresh_payment_status($pending);
            if (strtotime($pending['created_at']) > time() - PAY_CHECKOUT_GRACE_MINUTES * 60) {
                continue;
            }
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $order = lock_order((int) $id);
            if ($order['status'] !== 'agreed' || $order['pay_by'] === null || strtotime($order['pay_by']) > time()
                || settle_transport_locked($order, 'refund') !== null) {
                $pdo->rollBack();
                continue;
            }
            // An unfinished checkout stays 'created': if the buyer still
            // completes it, apply_payment_event() refunds the money automatically.
            restore_listing_quantity($order);
            $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$id]);
            log_order_status((int) $id, 'agreed', 'cancelled', null, 'Not paid within ' . unpaid_order_hours() . ' hours; stock returned to the listing.');
            $link = '/order.php?id=' . $id;
            notify((int) $order['buyer_id'], 'order_expired', ['order' => $id], $link);
            notify((int) $order['seller_id'], 'order_expired_seller', ['order' => $id], $link);
            $pdo->commit();
            $done++;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    return $done;
}

/** Return an order's quantity to its listing (on cancellation). */
function restore_listing_quantity(array $order): void
{
    db()->prepare(
        "UPDATE listings
         SET quantity_available = LEAST(quantity_total, quantity_available + ?),
             status = IF(status = 'sold_out', 'active', status)
         WHERE id = ?"
    )->execute([$order['quantity'], $order['listing_id']]);
}

function log_order_status(int $orderId, ?string $from, string $to, ?int $by, string $note = ''): void
{
    if ($by !== null && ($agent = acting_agent())) {
        $note = trim($note . ' [done by field agent ' . $agent['name'] . ']');
    }
    db()->prepare('INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, note) VALUES (?, ?, ?, ?, ?)')
        ->execute([$orderId, $from, $to, $by, $note !== '' ? mb_substr($note, 0, 500) : null]);
}

// ---------------------------------------------------------------------------
// Photo uploads
// ---------------------------------------------------------------------------

// Every photo is decoded and saved again as a new image: this drops all
// metadata (GPS location, camera details), turns it the right way up, and
// shrinks it so it loads quickly on budget phones and slow connections.
const PHOTO_MAX_SIDE   = 1280;     // pixels, longest side
const PHOTO_THUMB_SIDE = 480;      // listing cards
const PHOTO_QUALITY    = 78;
const PHOTO_MAX_PIXELS = 30000000; // refuse larger images (memory)

/** Store an uploaded listing photo (and a small version for cards) in the public uploads folder. */
function store_listing_photo(?array $file): array
{
    return store_image($file, (string) config('uploads.listing_dir'), true);
}

/**
 * Validate an uploaded image and store a cleaned, resized copy in $dir under
 * a random name. Returns [error|null, filename|null]. No file => [null, null].
 */
function store_image(?array $file, string $dir, bool $withThumb = false): array
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['The photo could not be uploaded. Please try again.', null];
    }
    if ($file['size'] > config('uploads.max_bytes')) {
        return ['The photo must be smaller than ' . (config('uploads.max_bytes') / 1048576) . ' MB.', null];
    }

    $mime    = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = config('uploads.allowed_mime');
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['The photo must be a JPEG, PNG or WebP image.', null];
    }

    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        return ['Upload folder is not writable.', null];
    }
    $img = load_upright_image($file['tmp_name'], $mime);
    if ($img === null) {
        return ['The photo could not be read. Try a different photo.', null];
    }
    $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $ok = save_resized_image($img, $dir . '/' . $name, PHOTO_MAX_SIDE)
        && (!$withThumb || save_resized_image($img, $dir . '/' . photo_thumb_name($name), PHOTO_THUMB_SIDE));
    imagedestroy($img);
    if (!$ok) {
        @unlink($dir . '/' . $name);
        return ['The photo could not be saved.', null];
    }
    return [null, $name];
}

/** Decode an image with GD and apply its EXIF orientation. Null if it cannot be read. */
function load_upright_image(string $path, string $mime): ?GdImage
{
    $size = @getimagesize($path);
    if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > PHOTO_MAX_PIXELS) {
        return null;
    }
    $limit = ini_get('memory_limit');
    if ($limit !== '-1' && (int) $limit < 384) {
        ini_set('memory_limit', '384M'); // a 30 MP photo needs about 150 MB to decode
    }
    $img = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png'  => @imagecreatefrompng($path),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        default      => false,
    };
    if (!$img) {
        return null;
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }
        $angle = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $rotated = imagerotate($img, $angle, 0);
            if ($rotated) {
                imagedestroy($img);
                $img = $rotated;
            }
        }
    }
    return $img;
}

/** Save $img scaled down to fit $maxSide (never enlarged), as WebP or JPEG by file extension. */
function save_resized_image(GdImage $img, string $path, int $maxSide): bool
{
    $w = imagesx($img);
    $h = imagesy($img);
    $scale = min(1, $maxSide / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    $webp = str_ends_with($path, '.webp');
    if ($webp) {
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    } else {
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    }
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = $webp ? imagewebp($out, $path, PHOTO_QUALITY) : imagejpeg($out, $path, PHOTO_QUALITY);
    imagedestroy($out);
    return $ok;
}

/** File name of a listing photo's small version: abc.webp -> abc-t.webp. */
function photo_thumb_name(string $name): string
{
    return preg_replace('/\.(\w+)$/', '-t.$1', $name);
}

function delete_listing_photo(?string $name): void
{
    if ($name && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
        @unlink(config('uploads.listing_dir') . '/' . $name);
        @unlink(config('uploads.listing_dir') . '/' . photo_thumb_name($name));
    }
}
