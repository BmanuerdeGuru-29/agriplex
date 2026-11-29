<?php
/**
 * Trust layer: disputes (with private photo evidence) and ratings.
 */

declare(strict_types=1);

const DISPUTE_REASONS = [
    'quality'       => 'Quality is below the agreed grade',
    'quantity'      => 'Quantity is short',
    'damaged'       => 'Produce arrived damaged or spoiled',
    'not_delivered' => 'Not delivered',
    'other'         => 'Other',
];

const DISPUTE_RESOLUTIONS = [
    'release' => 'Release full payment to seller',
    'partial' => 'Partial refund to buyer, rest to seller',
    'refund'  => 'Full refund to buyer',
];

// ---------------------------------------------------------------------------
// Disputes
// ---------------------------------------------------------------------------

function find_dispute(int $id): ?array
{
    $s = db()->prepare(
        'SELECT d.*, o.buyer_id, o.seller_id, o.status AS order_status, o.total_amount, o.platform_fee,
                l.title AS listing_title, r.name AS raised_by_name, a.name AS resolved_by_name
         FROM disputes d
         JOIN orders o ON o.id = d.order_id
         JOIN listings l ON l.id = o.listing_id
         JOIN users r ON r.id = d.raised_by
         LEFT JOIN users a ON a.id = d.resolved_by
         WHERE d.id = ?'
    );
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function disputes_for_order(int $orderId): array
{
    $s = db()->prepare('SELECT * FROM disputes WHERE order_id = ? ORDER BY id DESC');
    $s->execute([$orderId]);
    return $s->fetchAll();
}

function dispute_messages(int $disputeId): array
{
    $s = db()->prepare(
        'SELECT m.*, u.name AS user_name, u.role AS user_role
         FROM dispute_messages m JOIN users u ON u.id = m.user_id
         WHERE m.dispute_id = ? ORDER BY m.id'
    );
    $s->execute([$disputeId]);
    return $s->fetchAll();
}

/** Buyer raises a dispute. Returns [error|null, disputeId|null]. */
function raise_dispute(array $order, array $buyer, string $reason, string $description, ?array $photo): array
{
    if (!in_array('dispute', allowed_order_actions($order, $buyer), true)) {
        return ['A dispute cannot be raised on this order right now.', null];
    }
    if (!array_key_exists($reason, DISPUTE_REASONS)) {
        return ['Choose a reason for the dispute.', null];
    }
    if (mb_strlen($description) < 10) {
        return ['Describe the problem in a little more detail (at least 10 characters).', null];
    }
    [$photoError, $photoName] = store_image($photo, (string) config('storage.dispute_dir'));
    if ($photoError) {
        return [$photoError, null];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $o->execute([$order['id']]);
        $current = $o->fetch();
        if (!in_array($current['status'], ['in_transit', 'delivered'], true)) {
            $pdo->rollBack();
            return ['The order changed while you were viewing it. Please review and try again.', null];
        }

        $pdo->prepare('INSERT INTO disputes (order_id, raised_by, reason, description) VALUES (?, ?, ?, ?)')
            ->execute([$current['id'], $buyer['id'], $reason, mb_substr($description, 0, 5000)]);
        $disputeId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO dispute_messages (dispute_id, user_id, message, photo_path) VALUES (?, ?, ?, ?)')
            ->execute([$disputeId, $buyer['id'], mb_substr($description, 0, 2000), $photoName]);
        $messageId = (int) $pdo->lastInsertId();

        // Funds stay frozen in escrow; stop the auto-confirm timer.
        $pdo->prepare("UPDATE orders SET status = 'disputed', auto_confirm_at = NULL WHERE id = ?")->execute([$current['id']]);
        log_order_status((int) $current['id'], $current['status'], 'disputed', (int) $buyer['id'], 'Dispute raised: ' . DISPUTE_REASONS[$reason]);
        notify((int) $current['seller_id'], 'dispute_raised', ['order' => $current['id']], '/dispute.php?id=' . $disputeId);
        $pdo->commit();
        if ($photoName) {
            ai_grade_dispute_photo((int) $current['id'], $messageId, $photoName, (int) $buyer['id']);
        }
        return [null, $disputeId];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function can_view_dispute(array $dispute, array $user): bool
{
    return $user['role'] === 'admin'
        || (int) $user['id'] === (int) $dispute['buyer_id']
        || (int) $user['id'] === (int) $dispute['seller_id'];
}

function add_dispute_message(array $dispute, array $user, string $message, ?array $photo): ?string
{
    if ($dispute['status'] !== 'open') {
        return 'This dispute is closed.';
    }
    if (!can_view_dispute($dispute, $user)) {
        return 'You cannot post on this dispute.';
    }
    if (!rate_allow('message', rate_subjects($user))) {
        return 'You have sent a lot of messages in the last hour. Please wait a while.';
    }
    [$photoError, $photoName] = store_image($photo, (string) config('storage.dispute_dir'));
    if ($photoError) {
        return $photoError;
    }
    if ($message === '' && $photoName === null) {
        return 'Add a message or a photo.';
    }
    db()->prepare('INSERT INTO dispute_messages (dispute_id, user_id, message, photo_path) VALUES (?, ?, ?, ?)')
        ->execute([$dispute['id'], $user['id'], $message !== '' ? mb_substr($message, 0, 2000) : null, $photoName]);
    if ($photoName) {
        ai_grade_dispute_photo((int) $dispute['order_id'], (int) db()->lastInsertId(), $photoName, (int) $user['id']);
    }
    return null;
}

/** Admin resolves a dispute and settles the escrow accordingly. */
function resolve_dispute(array $dispute, array $admin, string $resolution, ?float $refundAmount, string $note): ?string
{
    if ($admin['role'] !== 'admin') {
        return 'Only admins can resolve disputes.';
    }
    if ($dispute['status'] !== 'open') {
        return 'This dispute is already resolved.';
    }
    if (!array_key_exists($resolution, DISPUTE_RESOLUTIONS)) {
        return 'Choose a resolution.';
    }
    if (mb_strlen($note) < 5) {
        return 'Add a short note explaining the decision; both parties will see it.';
    }
    if ($resolution === 'partial' && $refundAmount === null) {
        return 'Enter the amount to refund to the buyer.';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $o->execute([$dispute['order_id']]);
        $order = $o->fetch();
        if ($order['status'] !== 'disputed') {
            $pdo->rollBack();
            return 'The order is no longer in dispute.';
        }

        if (($err = settle_escrow_locked($order, $resolution, (string) $refundAmount))
            || ($err = settle_transport_locked($order, $resolution === 'refund' ? 'refund' : 'release'))) {
            $pdo->rollBack();
            return $err;
        }

        $to = $resolution === 'refund' ? 'refunded' : 'settled';
        $summary = match ($resolution) {
            'release' => 'Dispute resolved: ' . money($order['total_amount']) . ' released to seller.',
            'refund'  => 'Dispute resolved: full refund of ' . money(money_sum($order['total_amount'], $order['platform_fee'])) . ' to buyer.',
            'partial' => 'Dispute resolved: ' . money($refundAmount) . ' refunded to buyer, ' . money(cents_to_decimal(to_cents($order['total_amount']) - to_cents($refundAmount))) . ' released to seller.',
        };

        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$to, $order['id']]);
        $pdo->prepare(
            "UPDATE disputes SET status = 'resolved', resolution = ?, refund_amount = ?, resolution_note = ?, resolved_by = ?, resolved_at = NOW()
             WHERE id = ?"
        )->execute([
            $resolution,
            $resolution === 'partial' ? money_sum($refundAmount) : ($resolution === 'refund' ? money_sum($order['total_amount'], $order['platform_fee']) : '0.00'),
            mb_substr($note, 0, 1000), $admin['id'], $dispute['id'],
        ]);
        log_order_status((int) $order['id'], 'disputed', $to, (int) $admin['id'], $summary . ' ' . $note);
        log_admin_action($admin, 'dispute.resolve', 'dispute', (int) $dispute['id'], $summary);
        foreach ([(int) $order['buyer_id'], (int) $order['seller_id']] as $uid) {
            notify($uid, 'dispute_resolved', ['order' => $order['id']], '/dispute.php?id=' . $dispute['id']);
        }
        $pdo->commit();
        return null;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ---------------------------------------------------------------------------
// Ratings
// ---------------------------------------------------------------------------

/** Orders that reached an outcome can be rated once by each party. */
function can_rate(array $order, array $user): bool
{
    $party = order_party($order, $user);
    if (!in_array($party, ['buyer', 'seller'], true) || !in_array($order['status'], ['settled', 'refunded'], true)) {
        return false;
    }
    $ratee = $party === 'buyer' ? $order['seller_id'] : $order['buyer_id'];
    $s = db()->prepare('SELECT 1 FROM ratings WHERE order_id = ? AND rater_id = ? AND ratee_id = ?');
    $s->execute([$order['id'], $user['id'], $ratee]);
    return !$s->fetchColumn();
}

function submit_rating(array $order, array $user, int $score, string $comment): ?string
{
    if (!can_rate($order, $user)) {
        return 'You cannot rate this order.';
    }
    if ($score < 1 || $score > 5) {
        return 'Choose a rating from 1 to 5 stars.';
    }
    $ratee = order_party($order, $user) === 'buyer' ? $order['seller_id'] : $order['buyer_id'];
    try {
        db()->prepare('INSERT INTO ratings (order_id, rater_id, ratee_id, score, comment) VALUES (?, ?, ?, ?, ?)')
            ->execute([$order['id'], $user['id'], $ratee, $score, $comment !== '' ? mb_substr($comment, 0, 1000) : null]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return 'You have already rated this order.';
        }
        throw $e;
    }
    return null;
}

function ratings_for_order(int $orderId): array
{
    $s = db()->prepare(
        'SELECT r.*, u.name AS rater_name FROM ratings r JOIN users u ON u.id = r.rater_id WHERE r.order_id = ? ORDER BY r.id'
    );
    $s->execute([$orderId]);
    return $s->fetchAll();
}

/** Returns ['avg' => float|null, 'count' => int, 'completed' => int]. */
function user_reputation(int $userId): array
{
    $s = db()->prepare(
        "SELECT (SELECT AVG(score) FROM ratings WHERE ratee_id = :a) AS avg_score,
                (SELECT COUNT(*) FROM ratings WHERE ratee_id = :b) AS rating_count,
                (SELECT COUNT(*) FROM orders WHERE (buyer_id = :c OR seller_id = :d) AND status = 'settled')
                + (SELECT COUNT(*) FROM delivery_jobs WHERE transporter_id = :e AND status = 'completed') AS completed"
    );
    $s->execute(['a' => $userId, 'b' => $userId, 'c' => $userId, 'd' => $userId, 'e' => $userId]);
    $r = $s->fetch();
    return [
        'avg'       => $r['avg_score'] !== null ? round((float) $r['avg_score'], 1) : null,
        'count'     => (int) $r['rating_count'],
        'completed' => (int) $r['completed'],
    ];
}

/** Short HTML summary like "★ 4.6 (12 ratings) · 15 completed trades". */
function reputation_html(int $userId): string
{
    $r = user_reputation($userId);
    $stars = $r['avg'] !== null
        ? '<span class="stars" title="' . e($r['avg']) . ' out of 5">★ ' . e(number_format($r['avg'], 1)) . '</span> <span class="muted">(' . $r['count'] . ' rating' . ($r['count'] === 1 ? '' : 's') . ')</span>'
        : '<span class="muted">No ratings yet</span>';
    return $stars . ' <span class="muted">· ' . $r['completed'] . ' completed trade' . ($r['completed'] === 1 ? '' : 's') . '</span>';
}

function stars_html(int $score): string
{
    return '<span class="stars" aria-label="' . $score . ' out of 5">' . str_repeat('★', $score) . '<span class="stars-off">' . str_repeat('★', 5 - $score) . '</span></span>';
}
