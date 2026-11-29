<?php
/**
 * Transport marketplace (Phase 3).
 *
 * Job lifecycle:
 *   open --buyer accepts a bid--> awaiting_payment --buyer pays transport--> assigned
 *   assigned --transporter collects--> picked_up        (order: paid -> in_transit)
 *   picked_up --transporter delivers, photo--> delivered (order: in_transit -> delivered)
 *   delivered --order settled--> completed              (transporter payout created)
 *   open|awaiting_payment|assigned --cancel--> cancelled (transport payment refunded if paid)
 *
 * The buyer pays the accepted bid plus Agriplex's transport margin. The money is
 * held with the goods payment and paid to the transporter only after delivery
 * is confirmed. Transporters are never prepaid.
 */

declare(strict_types=1);

const ZW_PROVINCES = [
    'Bulawayo', 'Harare', 'Manicaland', 'Mashonaland Central', 'Mashonaland East',
    'Mashonaland West', 'Masvingo', 'Matabeleland North', 'Matabeleland South', 'Midlands',
];

const VEHICLE_TYPES = [
    'pickup'       => 'Pickup / bakkie (up to ~1 t)',
    'truck_small'  => 'Small truck (1–5 t)',
    'truck_medium' => 'Medium truck (5–15 t)',
    'truck_large'  => 'Large truck (15 t+)',
    'refrigerated' => 'Refrigerated truck',
    'other'        => 'Other',
];

const JOB_ACTIVE_STATUSES = ['open', 'awaiting_payment', 'assigned', 'picked_up', 'delivered'];

/** Rough kilogram weight per listing unit, used to pre-fill job weight. */
const UNIT_KG = ['kg' => 1, 'tonne' => 1000, 'quintal' => 100, 'bag' => 50, 'crate' => 30, 'bucket' => 20, 'dozen' => 2];

// ---------------------------------------------------------------------------
// Profiles
// ---------------------------------------------------------------------------

function transporter_profile(int $userId): ?array
{
    $s = db()->prepare('SELECT * FROM transporter_profiles WHERE user_id = ?');
    $s->execute([$userId]);
    $p = $s->fetch();
    if (!$p) {
        return null;
    }
    $p['provinces'] = array_values(array_filter(explode(',', (string) $p['service_provinces'])));
    return $p;
}

function save_transporter_profile(int $userId, string $vehicleType, ?int $capacityKg, bool $refrigerated, string $plate, array $provinces): ?string
{
    if (!array_key_exists($vehicleType, VEHICLE_TYPES)) {
        return 'Choose a vehicle type.';
    }
    if ($capacityKg === null || $capacityKg < 100 || $capacityKg > 60000) {
        return 'Enter the load capacity in kg (100 to 60,000).';
    }
    $provinces = array_values(array_intersect(ZW_PROVINCES, $provinces));
    if (!$provinces) {
        return 'Choose at least one province you serve.';
    }
    db()->prepare(
        'INSERT INTO transporter_profiles (user_id, vehicle_type, capacity_kg, refrigerated, plate_number, service_provinces)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE vehicle_type = VALUES(vehicle_type), capacity_kg = VALUES(capacity_kg),
             refrigerated = VALUES(refrigerated), plate_number = VALUES(plate_number), service_provinces = VALUES(service_provinces)'
    )->execute([$userId, $vehicleType, $capacityKg, $refrigerated ? 1 : 0, $plate !== '' ? mb_strtoupper(mb_substr($plate, 0, 20)) : null, implode(',', $provinces)]);
    return null;
}

// ---------------------------------------------------------------------------
// Lookups
// ---------------------------------------------------------------------------

function find_job(int $id): ?array
{
    $s = db()->prepare(
        'SELECT j.*, o.buyer_id, o.seller_id, o.status AS order_status, o.quantity, o.unit, l.title AS listing_title,
                b.name AS buyer_name, b.organization AS buyer_org, b.phone AS buyer_phone,
                s.name AS seller_name, s.organization AS seller_org, s.phone AS seller_phone,
                t.name AS transporter_name, t.organization AS transporter_org, t.phone AS transporter_phone
         FROM delivery_jobs j
         JOIN orders o ON o.id = j.order_id
         JOIN listings l ON l.id = o.listing_id
         JOIN users b ON b.id = o.buyer_id
         JOIN users s ON s.id = o.seller_id
         LEFT JOIN users t ON t.id = j.transporter_id
         WHERE j.id = ?'
    );
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function active_job_for_order(int $orderId): ?array
{
    $s = db()->prepare(
        "SELECT * FROM delivery_jobs WHERE order_id = ? AND status IN ('open','awaiting_payment','assigned','picked_up','delivered') ORDER BY id DESC LIMIT 1"
    );
    $s->execute([$orderId]);
    return $s->fetch() ?: null;
}

function jobs_for_order(int $orderId): array
{
    $s = db()->prepare('SELECT j.*, t.name AS transporter_name FROM delivery_jobs j LEFT JOIN users t ON t.id = j.transporter_id WHERE j.order_id = ? ORDER BY j.id DESC');
    $s->execute([$orderId]);
    return $s->fetchAll();
}

function job_bids(int $jobId): array
{
    $s = db()->prepare(
        'SELECT b.*, u.name AS transporter_name, u.organization AS transporter_org,
                p.vehicle_type, p.capacity_kg, p.refrigerated
         FROM delivery_bids b
         JOIN users u ON u.id = b.transporter_id
         LEFT JOIN transporter_profiles p ON p.user_id = b.transporter_id
         WHERE b.job_id = ? ORDER BY FIELD(b.status, "accepted", "active", "rejected", "withdrawn"), b.amount'
    );
    $s->execute([$jobId]);
    return $s->fetchAll();
}

function delivery_events(int $jobId): array
{
    $s = db()->prepare('SELECT e.*, u.name AS user_name FROM delivery_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.job_id = ? ORDER BY e.id');
    $s->execute([$jobId]);
    return $s->fetchAll();
}

function log_delivery_event(int $jobId, ?int $userId, string $status, string $note = '', ?string $photo = null): void
{
    db()->prepare('INSERT INTO delivery_events (job_id, user_id, status, note, photo_path) VALUES (?, ?, ?, ?, ?)')
        ->execute([$jobId, $userId, $status, $note !== '' ? mb_substr($note, 0, 500) : null, $photo]);
}

/** Buyer, seller, assigned transporter, admins, and transporters while the job is open. */
function can_view_job(array $job, array $user): bool
{
    return $user['role'] === 'admin'
        || (int) $user['id'] === (int) $job['buyer_id']
        || (int) $user['id'] === (int) $job['seller_id']
        || (int) $user['id'] === (int) $job['transporter_id']
        || ($user['role'] === 'transporter' && $job['status'] === 'open');
}

function transport_margin_for(string|float $fee): string
{
    return cents_to_decimal(cents_percent(to_cents($fee), (float) config('transport.margin_percent')));
}

function estimated_weight_kg(array $order): int
{
    return max(1, (int) round((float) $order['quantity'] * (UNIT_KG[$order['unit']] ?? 1)));
}

// ---------------------------------------------------------------------------
// Posting and bidding
// ---------------------------------------------------------------------------

/** Buyer requests transport for a paid order. Returns [error|null, jobId|null]. */
function post_delivery_job(array $order, array $buyer, array $in): array
{
    if ((int) $order['buyer_id'] !== (int) $buyer['id']) {
        return ['Only the buyer can request transport for this order.', null];
    }
    if ($order['status'] !== 'paid') {
        return ['Transport can be requested once the order is paid and before it is dispatched.', null];
    }
    if (active_job_for_order((int) $order['id'])) {
        return ['This order already has a delivery job.', null];
    }
    if (!in_array($in['dropoff_province'], ZW_PROVINCES, true)) {
        return ['Choose the drop-off province.', null];
    }
    $weight = filter_var($in['weight_kg'], FILTER_VALIDATE_INT);
    if ($weight === false || $weight < 1 || $weight > 60000) {
        return ['Enter the approximate load weight in kg.', null];
    }
    $date = DateTime::createFromFormat('Y-m-d', $in['pickup_date']);
    if (!$date || $date->format('Y-m-d') < date('Y-m-d')) {
        return ['Choose a pickup date from today onwards.', null];
    }
    $listing = find_listing((int) $order['listing_id']);
    $pickupProvince = in_array($listing['state'], ZW_PROVINCES, true) ? $listing['state'] : $listing['state'];

    db()->prepare(
        'INSERT INTO delivery_jobs (order_id, posted_by, pickup_district, pickup_province, dropoff_address, dropoff_province,
                                    cargo, weight_kg, needs_refrigeration, pickup_date, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $order['id'], $buyer['id'], $listing['district'], $pickupProvince,
        mb_substr((string) $order['delivery_address'], 0, 500), $in['dropoff_province'],
        mb_substr(qty($order['quantity']) . ' ' . $order['unit'] . ' · ' . $listing['title'], 0, 255),
        $weight, !empty($in['needs_refrigeration']) ? 1 : 0, $date->format('Y-m-d'),
        $in['notes'] !== '' ? mb_substr($in['notes'], 0, 1000) : null,
    ]);
    $jobId = (int) db()->lastInsertId();
    log_delivery_event($jobId, (int) $buyer['id'], 'open', 'Delivery job posted');
    return [null, $jobId];
}

/** Why this transporter can't bid on the job, or null if they can. */
function bid_blocker(array $job, array $transporter): ?string
{
    if ($transporter['role'] !== 'transporter') {
        return 'Only transporters can bid.';
    }
    if ($job['status'] !== 'open') {
        return 'This job is no longer taking bids.';
    }
    $p = transporter_profile((int) $transporter['id']);
    if (!$p) {
        return 'Add your vehicle details on your profile before bidding.';
    }
    if ((int) $p['capacity_kg'] < (int) $job['weight_kg']) {
        return 'Your vehicle capacity (' . number_format((int) $p['capacity_kg']) . ' kg) is below this load (' . number_format((int) $job['weight_kg']) . ' kg).';
    }
    if ($job['needs_refrigeration'] && !$p['refrigerated']) {
        return 'This load needs a refrigerated vehicle.';
    }
    return null;
}

function place_bid(array $job, array $transporter, ?float $amount, string $eta, string $message): ?string
{
    if ($err = bid_blocker($job, $transporter)) {
        return $err;
    }
    if ($amount === null || $amount < 1) {
        return 'Enter your price for the trip.';
    }
    if (!rate_allow('message', rate_subjects($transporter))) {
        return 'You have sent a lot of bids in the last hour. Please wait a while.';
    }
    $d = DateTime::createFromFormat('Y-m-d', $eta);
    if (!$d || $d->format('Y-m-d') < date('Y-m-d')) {
        return 'Choose the date you can collect, from today onwards.';
    }
    db()->prepare(
        "INSERT INTO delivery_bids (job_id, transporter_id, amount, pickup_eta, message) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE amount = VALUES(amount), pickup_eta = VALUES(pickup_eta), message = VALUES(message), status = 'active'"
    )->execute([$job['id'], $transporter['id'], round($amount, 2), $d->format('Y-m-d'), $message !== '' ? mb_substr($message, 0, 1000) : null]);
    notify((int) $job['buyer_id'], 'new_bid', ['amount' => money(money_sum($amount, transport_margin_for($amount))), 'job' => $job['id']], '/job.php?id=' . $job['id']);
    return null;
}

function withdraw_bid(array $job, array $transporter): ?string
{
    $s = db()->prepare("UPDATE delivery_bids SET status = 'withdrawn' WHERE job_id = ? AND transporter_id = ? AND status = 'active'");
    $s->execute([$job['id'], $transporter['id']]);
    return $s->rowCount() ? null : 'You have no active bid on this job.';
}

/** Buyer accepts a bid; the job then waits for the transport payment. */
function accept_bid(array $job, array $buyer, int $bidId): ?string
{
    if ((int) $job['buyer_id'] !== (int) $buyer['id'] || $job['status'] !== 'open') {
        return 'You cannot accept a bid on this job right now.';
    }
    $s = db()->prepare("SELECT * FROM delivery_bids WHERE id = ? AND job_id = ? AND status = 'active'");
    $s->execute([$bidId, $job['id']]);
    $bid = $s->fetch();
    if (!$bid) {
        return 'That bid is no longer available.';
    }
    $u = db()->prepare("UPDATE delivery_jobs SET status = 'awaiting_payment', accepted_bid_id = ?, transporter_id = ?, transport_fee = ?, platform_margin = ?
                        WHERE id = ? AND status = 'open'");
    $u->execute([$bid['id'], $bid['transporter_id'], $bid['amount'], transport_margin_for((string) $bid['amount']), $job['id']]);
    if (!$u->rowCount()) {
        return 'The job changed while you were viewing it.';
    }
    db()->prepare("UPDATE delivery_bids SET status = 'accepted' WHERE id = ?")->execute([$bid['id']]);
    log_delivery_event((int) $job['id'], (int) $buyer['id'], 'awaiting_payment', 'Bid of ' . money($bid['amount']) . ' accepted');
    notify((int) $bid['transporter_id'], 'bid_accepted', ['job' => $job['id']], '/job.php?id=' . $job['id']);
    return null;
}

/** Buyer changes their mind before paying: back to bidding. */
function reopen_job(array $job, array $buyer): ?string
{
    if ((int) $job['buyer_id'] !== (int) $buyer['id'] || $job['status'] !== 'awaiting_payment') {
        return 'This job cannot be reopened.';
    }
    db()->prepare("UPDATE delivery_bids SET status = 'active' WHERE id = ?")->execute([$job['accepted_bid_id']]);
    db()->prepare("UPDATE delivery_jobs SET status = 'open', accepted_bid_id = NULL, transporter_id = NULL, transport_fee = NULL, platform_margin = NULL WHERE id = ?")
        ->execute([$job['id']]);
    log_delivery_event((int) $job['id'], (int) $buyer['id'], 'open', 'Reopened for bids');
    return null;
}

function start_transport_payment(array $job, array $buyer, string $method, string $phone): array
{
    if ((int) $job['buyer_id'] !== (int) $buyer['id'] || $job['status'] !== 'awaiting_payment') {
        return ['This delivery cannot be paid right now.', null];
    }
    $order = find_order((int) $job['order_id']);
    $total = money_sum($job['transport_fee'], $job['platform_margin']);
    return begin_payment($order, $buyer, 'transport', (int) $job['id'], $total, (string) $job['platform_margin'], $method, $phone);
}

/**
 * A transport payment was captured (called from apply_payment_event with the
 * payment row and order locked). Returns a note for the event log.
 */
function apply_transport_payment_locked(array $payment, array $order): string
{
    $j = db()->prepare('SELECT * FROM delivery_jobs WHERE id = ? FOR UPDATE');
    $j->execute([$payment['delivery_job_id']]);
    $job = $j->fetch();
    $expected = $job ? money_sum($job['transport_fee'], $job['platform_margin']) : '0';

    if ($job && $job['status'] === 'awaiting_payment' && amounts_equal($expected, (string) $payment['amount'])) {
        db()->prepare("UPDATE payments SET status = 'held', held_at = NOW() WHERE id = ?")->execute([$payment['id']]);
        db()->prepare("UPDATE delivery_jobs SET status = 'assigned' WHERE id = ?")->execute([$job['id']]);
        db()->prepare("UPDATE delivery_bids SET status = 'rejected' WHERE job_id = ? AND status = 'active'")->execute([$job['id']]);
        log_delivery_event((int) $job['id'], null, 'assigned', 'Transport payment of ' . money($payment['amount']) . ' received; transporter assigned');
        notify((int) $job['transporter_id'], 'job_assigned', ['job' => $job['id'], 'pickup' => $job['pickup_district']], '/job.php?id=' . $job['id']);
        return 'transport paid, job assigned';
    }
    db()->prepare('UPDATE payments SET held_at = NOW() WHERE id = ?')->execute([$payment['id']]);
    $payment['status'] = 'held';
    refund_payment_locked($payment, $order, (string) $payment['amount'], 'Delivery job was no longer awaiting payment');
    return 'job no longer awaiting payment; refund queued';
}

// ---------------------------------------------------------------------------
// Trip updates
// ---------------------------------------------------------------------------

/** Transporter marks collection ('pickup') or delivery ('deliver', photo required). */
function transporter_update(array $job, array $transporter, string $action, string $note, ?array $photo): ?string
{
    if ((int) $job['transporter_id'] !== (int) $transporter['id']) {
        return 'This job is not assigned to you.';
    }
    $from = ['pickup' => 'assigned', 'deliver' => 'picked_up'][$action] ?? null;
    if ($from === null || $job['status'] !== $from) {
        return 'That update is not possible right now.';
    }
    [$photoErr, $photoName] = store_image($photo, (string) config('transport.photo_dir'));
    if ($photoErr) {
        return $photoErr;
    }
    if ($action === 'deliver' && $photoName === null) {
        return 'Add a proof-of-delivery photo (the produce at the drop-off, or the signed delivery note).';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $order = lock_order((int) $job['order_id']);
        $j = $pdo->prepare('SELECT status FROM delivery_jobs WHERE id = ? FOR UPDATE');
        $j->execute([$job['id']]);
        if ($j->fetchColumn() !== $from) {
            $pdo->rollBack();
            return 'The job changed while you were viewing it.';
        }

        if ($action === 'pickup') {
            if ($order['status'] !== 'paid') {
                $pdo->rollBack();
                return 'The order is not ready for collection.';
            }
            $pdo->prepare("UPDATE delivery_jobs SET status = 'picked_up', picked_up_at = NOW() WHERE id = ?")->execute([$job['id']]);
            $pdo->prepare("UPDATE orders SET status = 'in_transit' WHERE id = ?")->execute([$order['id']]);
            log_order_status((int) $order['id'], 'paid', 'in_transit', (int) $transporter['id'], trim('Collected by transporter. ' . $note));
            notify((int) $order['buyer_id'], 'collected', ['order' => $order['id']], '/order.php?id=' . $order['id']);
            log_delivery_event((int) $job['id'], (int) $transporter['id'], 'picked_up', $note, $photoName);
        } else {
            $pdo->prepare("UPDATE delivery_jobs SET status = 'delivered', delivered_at = NOW() WHERE id = ?")->execute([$job['id']]);
            if ($order['status'] === 'in_transit') {
                mark_order_delivered_locked($order, (int) $transporter['id'], trim('Delivered by transporter (photo attached). ' . $note));
            }
            log_delivery_event((int) $job['id'], (int) $transporter['id'], 'delivered', $note, $photoName);
            $deliveryEventId = (int) $pdo->lastInsertId();
        }
        $pdo->commit();
        if ($action === 'deliver' && $photoName) {
            // Grade the produce in the proof-of-delivery photo against the agreed grade.
            ai_queue('grade', 'delivery', 'delivery', $photoName,
                order_crop_name((int) $job['order_id']), (int) $transporter['id'],
                ['order_id' => (int) $job['order_id'], 'delivery_event_id' => $deliveryEventId]);
        }
        return null;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Cancel a job. The buyer or an admin can cancel before collection; the assigned
 * transporter can hand the job back before collection (it reopens for bids).
 * Any transport payment already made is refunded in full.
 */
function cancel_job(array $job, array $user, string $note): ?string
{
    $isBuyer = (int) $user['id'] === (int) $job['buyer_id'];
    $isTransporter = (int) $user['id'] === (int) $job['transporter_id'];
    $isAdmin = $user['role'] === 'admin';
    if (!in_array($job['status'], ['open', 'awaiting_payment', 'assigned'], true) || !($isBuyer || $isAdmin || ($isTransporter && $job['status'] === 'assigned'))) {
        return 'This job cannot be cancelled now.';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $order = lock_order((int) $job['order_id']);
        if ($err = refund_transport_payment_locked((int) $job['id'], $order, $isTransporter ? 'Transporter withdrew from the job' : 'Delivery job cancelled')) {
            $pdo->rollBack();
            return $err;
        }
        if ($isTransporter && !$isAdmin) {
            // Hand back: reopen for other transporters.
            $pdo->prepare("UPDATE delivery_bids SET status = 'withdrawn' WHERE id = ?")->execute([$job['accepted_bid_id']]);
            $pdo->prepare("UPDATE delivery_bids SET status = 'active' WHERE job_id = ? AND status = 'rejected'")->execute([$job['id']]);
            $pdo->prepare("UPDATE delivery_jobs SET status = 'open', accepted_bid_id = NULL, transporter_id = NULL, transport_fee = NULL, platform_margin = NULL WHERE id = ?")
                ->execute([$job['id']]);
            log_delivery_event((int) $job['id'], (int) $user['id'], 'open', trim('Transporter withdrew; job reopened for bids. Transport payment refunded. ' . $note));
        } else {
            $pdo->prepare("UPDATE delivery_jobs SET status = 'cancelled', closed_at = NOW() WHERE id = ?")->execute([$job['id']]);
            $pdo->prepare("UPDATE delivery_bids SET status = 'rejected' WHERE job_id = ? AND status = 'active'")->execute([$job['id']]);
            log_delivery_event((int) $job['id'], (int) $user['id'], 'cancelled', $note);
        }
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function refund_transport_payment_locked(int $jobId, array $order, string $note): ?string
{
    $p = db()->prepare("SELECT * FROM payments WHERE delivery_job_id = ? AND purpose = 'transport' AND status = 'held' FOR UPDATE");
    $p->execute([$jobId]);
    $payment = $p->fetch();
    return $payment ? refund_payment_locked($payment, $order, (string) $payment['amount'], $note) : null;
}

/**
 * Close the order's delivery job when the order itself closes. Call inside a
 * transaction with the order locked.
 *   'release' → transporter is paid the accepted bid (job completed)
 *   'refund'  → buyer gets the transport payment back (job cancelled)
 * Jobs that were never paid are simply cancelled.
 */
function settle_transport_locked(array $order, string $mode): ?string
{
    $job = active_job_for_order((int) $order['id']);
    if (!$job) {
        return null;
    }
    $paid = in_array($job['status'], ['assigned', 'picked_up', 'delivered'], true);

    if ($paid && $mode === 'release') {
        $p = db()->prepare("SELECT * FROM payments WHERE delivery_job_id = ? AND purpose = 'transport' AND status = 'held' FOR UPDATE");
        $p->execute([$job['id']]);
        $payment = $p->fetch();
        if ($payment) {
            $fee = money_sum($job['transport_fee']);
            if ($err = create_payout($payment, $order + ['transporter_id' => $job['transporter_id']], 'transporter_payout', $fee, 'Delivery job #' . $job['id'])) {
                return $err;
            }
            db()->prepare("UPDATE payments SET status = 'released', released_amount = ?, closed_at = NOW() WHERE id = ?")->execute([$fee, $payment['id']]);
        }
        db()->prepare("UPDATE delivery_jobs SET status = 'completed', closed_at = NOW() WHERE id = ?")->execute([$job['id']]);
        log_delivery_event((int) $job['id'], null, 'completed', 'Delivery confirmed; ' . money($job['transport_fee']) . ' released to transporter');
        return null;
    }

    if ($err = refund_transport_payment_locked((int) $job['id'], $order, 'Order closed without a completed delivery')) {
        return $err;
    }
    db()->prepare("UPDATE delivery_jobs SET status = 'cancelled', closed_at = NOW() WHERE id = ?")->execute([$job['id']]);
    db()->prepare("UPDATE delivery_bids SET status = 'rejected' WHERE job_id = ? AND status = 'active'")->execute([$job['id']]);
    log_delivery_event((int) $job['id'], null, 'cancelled', $paid ? 'Order closed; transport payment refunded to buyer' : 'Order closed before transport was arranged');
    return null;
}

// ---------------------------------------------------------------------------
// Rating the transporter
// ---------------------------------------------------------------------------

function can_rate_transporter(array $job, array $user): bool
{
    if ($job['status'] !== 'completed' || (int) $user['id'] !== (int) $job['buyer_id'] || !$job['transporter_id']) {
        return false;
    }
    $s = db()->prepare('SELECT 1 FROM ratings WHERE order_id = ? AND rater_id = ? AND ratee_id = ?');
    $s->execute([$job['order_id'], $user['id'], $job['transporter_id']]);
    return !$s->fetchColumn();
}

function rate_transporter(array $job, array $user, int $score, string $comment): ?string
{
    if (!can_rate_transporter($job, $user)) {
        return 'You cannot rate this delivery.';
    }
    if ($score < 1 || $score > 5) {
        return 'Choose a rating from 1 to 5 stars.';
    }
    db()->prepare('INSERT INTO ratings (order_id, delivery_job_id, rater_id, ratee_id, score, comment) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$job['order_id'], $job['id'], $user['id'], $job['transporter_id'], $score, $comment !== '' ? mb_substr($comment, 0, 1000) : null]);
    return null;
}
