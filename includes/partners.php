<?php
/**
 * Partner referrals: lenders (input loans, invoice financing) and input
 * suppliers (agro-dealers). Agriplex earns a referral fee from partners.
 *
 * Privacy: a user's track record is only shared with a lender when the user
 * applies and ticks the consent box; the exact data shared is stored with
 * the referral so it can be shown back to the user.
 */

declare(strict_types=1);

const PARTNER_TYPES = ['lender' => 'Lender', 'input_supplier' => 'Input supplier', 'insurer' => 'Insurer'];
const REFERRAL_STATUSES = ['new', 'sent', 'contacted', 'approved', 'declined', 'withdrawn'];

function find_partner(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM partners WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Active partners of a type that serve the user's province and role. */
function partners_for(string $type, ?string $province = null, ?string $role = null): array
{
    $s = db()->prepare("SELECT * FROM partners WHERE type = ? AND active = 1 ORDER BY name");
    $s->execute([$type]);
    return array_values(array_filter($s->fetchAll(), function ($p) use ($province, $role) {
        $areas = array_filter(array_map('trim', explode(',', (string) $p['provinces'])));
        $okArea = !$areas || $province === null || in_array($province, $areas, true);
        $okRole = $p['audience'] === 'both' || $role === null || $p['audience'] === $role;
        return $okArea && $okRole;
    }));
}

/**
 * The user's Agriplex track record: what a lender would see if the user
 * consents. Only facts from completed, paid trades.
 */
function track_record(int $userId): array
{
    $s = db()->prepare(
        "SELECT
            (SELECT COUNT(*) FROM orders WHERE seller_id = :a AND status = 'settled' AND created_at >= NOW() - INTERVAL 12 MONTH) AS sales_count,
            (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE seller_id = :b AND status = 'settled' AND created_at >= NOW() - INTERVAL 12 MONTH) AS sales_value,
            (SELECT COUNT(*) FROM orders WHERE buyer_id = :c AND status = 'settled' AND created_at >= NOW() - INTERVAL 12 MONTH) AS purchase_count,
            (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE buyer_id = :d AND status = 'settled' AND created_at >= NOW() - INTERVAL 12 MONTH) AS purchase_value,
            (SELECT COUNT(*) FROM orders WHERE (buyer_id = :e OR seller_id = :f) AND status IN ('paid','in_transit','delivered','disputed','settled','refunded')) AS paid_orders,
            (SELECT COUNT(DISTINCT d.order_id) FROM disputes d JOIN orders o ON o.id = d.order_id WHERE o.buyer_id = :g OR o.seller_id = :h) AS disputed_orders,
            (SELECT created_at FROM users WHERE id = :i) AS member_since"
    );
    $s->execute(['a' => $userId, 'b' => $userId, 'c' => $userId, 'd' => $userId, 'e' => $userId, 'f' => $userId, 'g' => $userId, 'h' => $userId, 'i' => $userId]);
    $r = $s->fetch();
    $rep = user_reputation($userId);
    return [
        'member_since'          => substr((string) $r['member_since'], 0, 10),
        'sales_12m_count'       => (int) $r['sales_count'],
        'sales_12m_value'       => round((float) $r['sales_value'], 2),
        'purchases_12m_count'   => (int) $r['purchase_count'],
        'purchases_12m_value'   => round((float) $r['purchase_value'], 2),
        'paid_orders_total'     => (int) $r['paid_orders'],
        'dispute_rate_pct'      => (int) $r['paid_orders'] ? round(100 * (int) $r['disputed_orders'] / (int) $r['paid_orders'], 1) : 0.0,
        'average_rating'        => $rep['avg'],
        'rating_count'          => $rep['count'],
        'currency'              => config('payments.currency_code'),
    ];
}

/** Apply for finance through a lender partner. Returns [error|null, referralId|null]. */
function apply_for_finance(array $user, int $partnerId, string $product, ?float $amount, string $purpose, bool $consent): array
{
    if (!in_array($user['role'], ['farmer', 'buyer'], true)) {
        return ['Finance applications are for farmers and buyers.', null];
    }
    // Only lenders that serve this user's role and province (the same list the form shows).
    $allowed = array_column(partners_for('lender', $user['state'], $user['role']), null, 'id');
    $partner = $allowed[$partnerId] ?? null;
    if (!$partner) {
        return ['Choose a lender from the list.', null];
    }
    if ($amount === null || $amount < 10 || $amount > 500000) {
        return ['Enter the amount you need in US$.', null];
    }
    if (mb_strlen($purpose) < 10) {
        return ['Tell the lender briefly what the money is for.', null];
    }
    if (!$consent) {
        return ['Tick the box to agree to share your Agriplex track record with ' . $partner['name'] . '.', null];
    }
    $profile = track_record((int) $user['id']) + [
        'name' => $user['name'], 'organization' => $user['organization'], 'phone' => $user['phone'],
        'email' => $user['email'], 'district' => $user['district'], 'province' => $user['state'], 'role' => $user['role'],
    ];
    db()->prepare(
        "INSERT INTO referrals (partner_id, user_id, kind, source, product, amount_requested, purpose, shared_profile, consent_at)
         VALUES (?, ?, 'finance_application', 'finance', ?, ?, ?, ?, NOW())"
    )->execute([$partnerId, $user['id'], mb_substr($product, 0, 60), round($amount, 2), mb_substr($purpose, 0, 500), json_encode($profile, JSON_UNESCAPED_UNICODE)]);
    return [null, (int) db()->lastInsertId()];
}

function withdraw_referral(int $referralId, array $user): ?string
{
    $s = db()->prepare("UPDATE referrals SET status = 'withdrawn' WHERE id = ? AND user_id = ? AND status IN ('new', 'sent', 'contacted')");
    $s->execute([$referralId, $user['id']]);
    return $s->rowCount() ? null : 'This application can no longer be withdrawn.';
}

/** Admin updates a referral; the user is told when the status changes. */
function update_referral(int $referralId, string $status, ?float $commission, string $note): ?string
{
    if (!in_array($status, REFERRAL_STATUSES, true)) {
        return 'Choose a status.';
    }
    $s = db()->prepare('SELECT r.*, p.name AS partner_name FROM referrals r JOIN partners p ON p.id = r.partner_id WHERE r.id = ?');
    $s->execute([$referralId]);
    $ref = $s->fetch();
    if (!$ref) {
        return 'Referral not found.';
    }
    db()->prepare('UPDATE referrals SET status = ?, commission = ?, admin_note = ? WHERE id = ?')
        ->execute([$status, $commission, $note !== '' ? mb_substr($note, 0, 500) : null, $referralId]);
    if ($ref['user_id'] && $ref['kind'] === 'finance_application' && $status !== $ref['status'] && in_array($status, ['sent', 'contacted', 'approved', 'declined'], true)) {
        notify((int) $ref['user_id'], 'referral_update', ['partner' => $ref['partner_name'], 'status' => $status], '/finance.php');
    }
    return null;
}

/** Record a click to an input supplier; returns the safe URL to redirect to, or null. */
function record_supplier_click(int $partnerId, ?int $userId, string $source): ?string
{
    $p = find_partner($partnerId);
    if (!$p || !$p['active']) {
        return null;
    }
    db()->prepare("INSERT INTO referrals (partner_id, user_id, kind, source) VALUES (?, ?, 'supplier_click', ?)")
        ->execute([$partnerId, $userId, mb_substr(preg_replace('/[^a-z_]/', '', $source), 0, 30)]);
    $url = (string) $p['website'];
    return preg_match('#^https?://#i', $url) ? $url : null;
}

/** "Get help" box with input suppliers for the user's province (labelled as partners). */
function supplier_box_html(?array $user, string $source, string $heading): string
{
    $suppliers = partners_for('input_supplier', $user['state'] ?? null, $user['role'] ?? null);
    if (!$suppliers) {
        return '';
    }
    $html = '<div class="card partner-box"><h3>' . e($heading) . ' <span class="badge badge-sponsored">Partner</span></h3><ul class="todo-list">';
    foreach (array_slice($suppliers, 0, 3) as $p) {
        $html .= '<li><strong>' . e($p['name']) . '</strong>' . ($p['products'] ? ' · <span class="small">' . e($p['products']) . '</span>' : '')
            . '<br><span class="muted small">' . e($p['description']) . '</span>';
        if ($p['website']) {
            $html .= '<br><a class="small" href="' . e(url('/go.php', ['p' => $p['id'], 'src' => $source])) . '" rel="sponsored noopener" target="_blank">Visit ' . e($p['name']) . ' →</a>';
        }
        $html .= '</li>';
    }
    return $html . '</ul><p class="muted small">Agriplex may earn a fee from partners. Always check that a product is registered for your crop and follow the label.</p></div>';
}
