<?php
/**
 * Paid plans (Co-op Pro for farmers, Buyer Business for buyers), billed
 * monthly through Paynow. Everyone can use Agriplex for free; plans add
 * featured listings, a lower buyer fee, new-listing alerts and reports.
 */

declare(strict_types=1);

const SUBSCRIPTION_DAYS = 30;

function plans_for_role(string $role): array
{
    $s = db()->prepare('SELECT * FROM plans WHERE audience = ? AND active = 1 ORDER BY sort_order');
    $s->execute([$role]);
    return $s->fetchAll();
}

function find_plan(string $code): ?array
{
    $s = db()->prepare('SELECT * FROM plans WHERE code = ?');
    $s->execute([$code]);
    return $s->fetch() ?: null;
}

/** The user's current active subscription joined with its plan, or null. */
function active_plan(?int $userId): ?array
{
    if (!$userId) {
        return null;
    }
    static $cache = [];
    if (!array_key_exists($userId, $cache)) {
        $s = db()->prepare(
            "SELECT p.*, s.id AS subscription_id, s.starts_at, s.ends_at
             FROM subscriptions s JOIN plans p ON p.code = s.plan_code
             WHERE s.user_id = ? AND s.status = 'active' AND s.starts_at <= NOW() AND s.ends_at > NOW()
             ORDER BY s.ends_at DESC LIMIT 1"
        );
        $s->execute([$userId]);
        $cache[$userId] = $s->fetch() ?: null;
    }
    return $cache[$userId];
}

/** When the user's paid time runs out (including renewals already paid), or null. */
function plan_paid_until(int $userId): ?string
{
    $s = db()->prepare("SELECT MAX(ends_at) FROM subscriptions WHERE user_id = ? AND status = 'active' AND ends_at > NOW()");
    $s->execute([$userId]);
    return $s->fetchColumn() ?: null;
}

function buyer_fee_percent_for(?int $buyerId): float
{
    $plan = active_plan($buyerId);
    return $plan && $plan['buyer_fee_percent'] !== null ? (float) $plan['buyer_fee_percent'] : (float) config('payments.buyer_fee_percent');
}

// ---------------------------------------------------------------------------
// Billing
// ---------------------------------------------------------------------------

/** Start (or renew) a plan. Returns [error|null, redirectUrl|null]. */
function start_subscription_payment(array $user, string $planCode, string $method, string $phone): array
{
    $plan = find_plan($planCode);
    if (!$plan || !$plan['active'] || $plan['audience'] !== $user['role']) {
        return ['That plan is not available for your account.', null];
    }
    if (acting_agent()) {
        return ['Plans can only be bought by the account owner, not in assisted mode.', null];
    }
    db()->prepare('INSERT INTO subscriptions (user_id, plan_code, price_paid) VALUES (?, ?, ?)')
        ->execute([$user['id'], $plan['code'], $plan['price_monthly']]);
    $subId = (int) db()->lastInsertId();
    // The whole amount is Agriplex revenue, so it is recorded as the fee.
    return begin_payment(['id' => null], $user, 'subscription', null, (string) $plan['price_monthly'], (string) $plan['price_monthly'], $method, $phone, $subId);
}

/**
 * A subscription payment was captured (called from apply_payment_event with
 * the payment row locked). Activates or extends the plan.
 */
function apply_subscription_payment_locked(array $payment, string $amount): string
{
    $s = db()->prepare('SELECT * FROM subscriptions WHERE id = ? FOR UPDATE');
    $s->execute([$payment['subscription_id']]);
    $sub = $s->fetch();
    if (!$sub || $sub['status'] !== 'pending') {
        db()->prepare("UPDATE payments SET status = 'failed', closed_at = NOW() WHERE id = ?")->execute([$payment['id']]);
        return 'subscription not pending; payment needs a manual refund';
    }
    if (!amounts_equal($amount, (string) $payment['amount'])) {
        db()->prepare("UPDATE payments SET status = 'failed', closed_at = NOW() WHERE id = ?")->execute([$payment['id']]);
        return 'amount mismatch on subscription; payment needs a manual refund';
    }
    // Renewals start when the current paid period ends.
    $start = plan_paid_until((int) $sub['user_id']) ?? date('Y-m-d H:i:s');
    $start = max($start, date('Y-m-d H:i:s'));
    $end = date('Y-m-d H:i:s', strtotime($start . ' +' . SUBSCRIPTION_DAYS . ' days'));
    db()->prepare("UPDATE subscriptions SET status = 'active', starts_at = ?, ends_at = ? WHERE id = ?")->execute([$start, $end, $sub['id']]);
    db()->prepare("UPDATE payments SET status = 'released', held_at = NOW(), closed_at = NOW() WHERE id = ?")->execute([$payment['id']]);
    $plan = find_plan($sub['plan_code']);
    notify((int) $sub['user_id'], 'subscription_active', ['plan' => $plan['name'], 'date' => fmt_date($end)], '/plans.php');
    return 'subscription active until ' . $end;
}

/** Remind users 3 days before their plan ends (and nothing renews it). Returns count. */
function send_renewal_reminders(): int
{
    $rows = db()->query(
        "SELECT s.id, s.user_id, s.ends_at, p.name FROM subscriptions s JOIN plans p ON p.code = s.plan_code
         WHERE s.status = 'active' AND s.reminded_at IS NULL AND s.ends_at BETWEEN NOW() AND NOW() + INTERVAL 3 DAY
           AND NOT EXISTS (SELECT 1 FROM subscriptions r WHERE r.user_id = s.user_id AND r.status = 'active' AND r.starts_at >= s.ends_at)"
    )->fetchAll();
    foreach ($rows as $r) {
        notify((int) $r['user_id'], 'subscription_expiring', ['plan' => $r['name'], 'date' => fmt_date($r['ends_at'])], '/plans.php');
        db()->prepare('UPDATE subscriptions SET reminded_at = NOW() WHERE id = ?')->execute([$r['id']]);
    }
    return count($rows);
}

// ---------------------------------------------------------------------------
// Featured listings (Co-op Pro)
// ---------------------------------------------------------------------------

function featured_count(int $sellerId): int
{
    $s = db()->prepare("SELECT COUNT(*) FROM listings WHERE seller_id = ? AND status = 'active' AND featured_until > NOW()");
    $s->execute([$sellerId]);
    return (int) $s->fetchColumn();
}

function set_listing_featured(array $listing, array $user, bool $featured): ?string
{
    if ((int) $listing['seller_id'] !== (int) $user['id']) {
        return 'You can only feature your own listings.';
    }
    if (!$featured) {
        db()->prepare('UPDATE listings SET featured_until = NULL WHERE id = ?')->execute([$listing['id']]);
        return null;
    }
    $plan = active_plan((int) $user['id']);
    if (!$plan || (int) $plan['featured_listings'] === 0) {
        return 'Featuring listings is part of the Co-op Pro plan.';
    }
    if ($listing['status'] !== 'active') {
        return 'Only active listings can be featured.';
    }
    if (featured_count((int) $user['id']) >= (int) $plan['featured_listings']) {
        return 'Your plan lets you feature ' . (int) $plan['featured_listings'] . ' listings at a time. Unfeature one first.';
    }
    db()->prepare('UPDATE listings SET featured_until = ? WHERE id = ?')->execute([plan_paid_until((int) $user['id']), $listing['id']]);
    return null;
}

// ---------------------------------------------------------------------------
// New-listing alerts (Buyer Business)
// ---------------------------------------------------------------------------

function saved_searches(int $userId): array
{
    $s = db()->prepare('SELECT s.*, c.name AS crop_name FROM saved_searches s LEFT JOIN crops c ON c.id = s.crop_id WHERE s.user_id = ? ORDER BY s.id');
    $s->execute([$userId]);
    return $s->fetchAll();
}

function add_saved_search(array $user, ?int $cropId, string $province, ?float $maxPrice): ?string
{
    $plan = active_plan((int) $user['id']);
    if (!$plan || (int) $plan['saved_searches'] === 0) {
        return 'New-listing alerts are part of the Buyer Business plan.';
    }
    if (count(saved_searches((int) $user['id'])) >= (int) $plan['saved_searches']) {
        return 'Your plan allows ' . (int) $plan['saved_searches'] . ' alerts. Delete one first.';
    }
    if (!$cropId && $province === '') {
        return 'Choose at least a crop or a province.';
    }
    db()->prepare('INSERT INTO saved_searches (user_id, crop_id, province, max_price) VALUES (?, ?, ?, ?)')
        ->execute([$user['id'], $cropId ?: null, $province !== '' ? $province : null, $maxPrice]);
    return null;
}

/** Tell subscribed buyers about a new listing that matches one of their alerts. Returns count. */
function notify_saved_search_matches(int $listingId): int
{
    $l = find_listing($listingId);
    if (!$l || $l['status'] !== 'active') {
        return 0;
    }
    $s = db()->prepare(
        "SELECT DISTINCT s.user_id FROM saved_searches s
         JOIN subscriptions sub ON sub.user_id = s.user_id AND sub.status = 'active' AND sub.starts_at <= NOW() AND sub.ends_at > NOW()
         JOIN plans p ON p.code = sub.plan_code AND p.saved_searches > 0
         WHERE (s.crop_id IS NULL OR s.crop_id = ?) AND (s.province IS NULL OR s.province = ?)
           AND (s.max_price IS NULL OR s.max_price >= ?) AND s.user_id <> ?"
    );
    $s->execute([$l['crop_id'], $l['state'], $l['price_per_unit'], $l['seller_id']]);
    $users = $s->fetchAll(PDO::FETCH_COLUMN);
    foreach ($users as $uid) {
        notify((int) $uid, 'saved_search_match', [
            'listing' => $l['title'], 'price' => money($l['price_per_unit']) . '/' . $l['unit'], 'place' => $l['district'],
        ], '/listing.php?id=' . $listingId);
    }
    return count($users);
}
