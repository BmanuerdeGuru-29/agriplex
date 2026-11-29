<?php
/**
 * Agriplex for feature phones: a USSD menu (public/ussd.php) and SMS keywords
 * (public/webhooks/sms.php). Both identify people by the mobile number the
 * network reports, matched against confirmed login numbers only.
 *
 * Replies are short plain text (USSD screens hold about 160 characters).
 */

declare(strict_types=1);

/** Crops offered in the "sell" menu, in menu order. */
const CHANNEL_CROPS = ['Maize', 'Tomato', 'Potato', 'Onion', 'Cabbage', 'Sugar Beans', 'Groundnut', 'Soya Beans'];
/** Units offered in the "sell" menu, in menu order. */
const CHANNEL_UNITS = ['kg', 'bag', 'crate', 'tonne'];

/** The active account whose confirmed login number this is, or null. */
function channel_user(string $phone): ?array
{
    $local = normalise_zw_mobile($phone);
    if ($local === null) {
        return null;
    }
    $s = db()->prepare("SELECT * FROM users WHERE login_phone = ? AND status = 'active'");
    $s->execute([$local]);
    return $s->fetch() ?: null;
}

function channel_lang(?array $user): string
{
    return $user['language'] ?? 'en';
}

/** Short price lines: average traded price, else lowest asking price. Optionally for one crop. */
function channel_prices_text(string $lang, string $crop = '', int $max = 5): string
{
    $lines = [];
    // Most-traded crops first, then those with the most listings.
    $rows = market_prices(60);
    usort($rows, fn ($a, $b) => [(int) ($b['traded']['trades'] ?? 0), (int) ($b['asking']['listings'] ?? 0)]
        <=> [(int) ($a['traded']['trades'] ?? 0), (int) ($a['asking']['listings'] ?? 0)]);
    foreach ($rows as $r) {
        if ($crop !== '' && stripos($r['crop'], $crop) !== 0) {
            continue;
        }
        if ($r['traded']) {
            $lines[] = $r['crop'] . ' ' . money($r['traded']['avg_price']) . '/' . $r['unit'] . ' (' . t_for($lang, 'ch.traded') . ')';
        } elseif ($r['asking']) {
            $lines[] = $r['crop'] . ' ' . money($r['asking']['min_asking']) . '/' . $r['unit'] . ' (' . t_for($lang, 'ch.asking') . ')';
        }
    }
    if (!$lines) {
        return t_for($lang, 'ch.no_prices');
    }
    return implode("\n", array_slice($lines, 0, $max));
}

/** The user's latest open orders, one per line. */
function channel_orders_text(array $user, int $max = 4): string
{
    $s = db()->prepare(
        "SELECT o.id, o.status, o.quantity, o.unit, c.name AS crop FROM orders o
         JOIN listings l ON l.id = o.listing_id JOIN crops c ON c.id = l.crop_id
         WHERE (o.buyer_id = ? OR o.seller_id = ?) AND o.status IN ('agreed', 'paid', 'in_transit', 'delivered', 'disputed')
         ORDER BY o.id DESC LIMIT " . (int) $max
    );
    $s->execute([$user['id'], $user['id']]);
    $rows = $s->fetchAll();
    if (!$rows) {
        return t_for(channel_lang($user), 'ch.no_orders');
    }
    return implode("\n", array_map(fn ($o) => '#' . $o['id'] . ' ' . $o['crop'] . ' ' . qty($o['quantity']) . ' ' . $o['unit'] . ': ' . str_replace('_', ' ', $o['status']), $rows));
}

/** The user's active listings, one per line. */
function channel_listings_text(array $user, int $max = 4): string
{
    $s = db()->prepare(
        "SELECT l.id, l.quantity_available, l.unit, l.price_per_unit, c.name AS crop FROM listings l JOIN crops c ON c.id = l.crop_id
         WHERE l.seller_id = ? AND l.status = 'active' ORDER BY l.id DESC LIMIT " . (int) $max
    );
    $s->execute([$user['id']]);
    $rows = $s->fetchAll();
    if (!$rows) {
        return t_for(channel_lang($user), 'ch.no_listings');
    }
    return implode("\n", array_map(fn ($l) => $l['crop'] . ' ' . qty($l['quantity_available']) . ' ' . $l['unit'] . ' @ ' . money($l['price_per_unit']), $rows));
}

/**
 * Post a listing from a phone menu. Uses the farmer's district and province.
 * Returns [error|null, listing id|null].
 */
function channel_create_listing(array $user, string $crop, string $quantity, string $unit, string $price): array
{
    $lang = channel_lang($user);
    if ($user['role'] !== 'farmer') {
        return [t_for($lang, 'ch.farmers_only'), null];
    }
    $q = parse_amount($quantity);
    $p = parse_amount($price);
    if ($q === null || $q > 1000000 || $p === null || $p > 100000 || !in_array($unit, UNITS, true)) {
        return [t_for($lang, 'ch.bad_listing'), null];
    }
    $c = db()->prepare('SELECT id FROM crops WHERE name = ?');
    $c->execute([$crop]);
    $cropId = $c->fetchColumn();
    if (!$cropId || !$user['district'] || !$user['state']) {
        return [t_for($lang, 'ch.bad_listing'), null];
    }
    if (!rate_allow('listing', ['user' => (int) $user['id']])) {
        return [t_for($lang, 'ch.too_many'), null];
    }
    db()->prepare(
        "INSERT INTO listings (seller_id, created_by, crop_id, title, unit, quantity_total, quantity_available, min_order_qty,
                               price_per_unit, quality_grade, district, state, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'ungraded', ?, ?, 'active')"
    )->execute([
        $user['id'], $user['id'], $cropId, $crop . ' from ' . $user['district'], $unit, $q, $q, min($q, 1.0), $p, $user['district'], $user['state'],
    ]);
    $id = (int) db()->lastInsertId();
    notify_saved_search_matches($id);
    return [null, $id];
}

// ---------------------------------------------------------------------------
// USSD
// ---------------------------------------------------------------------------

/**
 * Answer one USSD request. $text is everything the user has typed in this
 * session, joined by '*' (e.g. "4*2*50"), as USSD gateways send it.
 * Returns the reply starting with "CON " (more input) or "END " (finished).
 */
function ussd_reply(string $phone, string $text): string
{
    $user = channel_user($phone);
    $lang = channel_lang($user);
    $in = $text === '' ? [] : explode('*', $text);
    $t = fn (string $key, array $vars = []) => t_for($lang, $key, $vars);

    if (!rate_allow('channel', ['ip' => 'phone:' . (normalise_zw_mobile($phone) ?? 'unknown')])) {
        return 'END ' . $t('ch.too_many');
    }
    if (!$in) {
        return 'CON Agriplex' . ($user ? ' - ' . explode(' ', $user['name'])[0] : '') . "\n"
            . '1. ' . $t('ch.menu_prices') . "\n2. " . $t('ch.menu_orders') . "\n3. " . $t('ch.menu_listings') . "\n4. " . $t('ch.menu_sell') . "\n5. " . $t('ch.menu_help');
    }
    $needUser = fn () => 'END ' . $t('ch.not_registered');

    switch ($in[0]) {
        case '1':
            return 'END ' . channel_prices_text($lang);
        case '2':
            return $user ? 'END ' . channel_orders_text($user) : $needUser();
        case '3':
            return $user ? 'END ' . channel_listings_text($user) : $needUser();
        case '5':
            return 'END ' . $t('ch.help');
        case '4':
            if (!$user) {
                return $needUser();
            }
            if ($user['role'] !== 'farmer') {
                return 'END ' . $t('ch.farmers_only');
            }
            $crop = CHANNEL_CROPS[(int) ($in[1] ?? 0) - 1] ?? null;
            if (!isset($in[1])) {
                $menu = [];
                foreach (CHANNEL_CROPS as $i => $c) {
                    $menu[] = ($i + 1) . '. ' . $c;
                }
                return 'CON ' . $t('ch.choose_crop') . "\n" . implode("\n", $menu);
            }
            if ($crop === null) {
                return 'END ' . $t('ch.bad_choice');
            }
            if (!isset($in[2])) {
                return 'CON ' . $t('ch.enter_qty', ['crop' => $crop]);
            }
            $unit = CHANNEL_UNITS[(int) ($in[3] ?? 0) - 1] ?? null;
            if (!isset($in[3])) {
                $menu = [];
                foreach (CHANNEL_UNITS as $i => $u) {
                    $menu[] = ($i + 1) . '. ' . $u;
                }
                return 'CON ' . $t('ch.choose_unit') . "\n" . implode("\n", $menu);
            }
            if ($unit === null) {
                return 'END ' . $t('ch.bad_choice');
            }
            if (!isset($in[4])) {
                return 'CON ' . $t('ch.enter_price', ['unit' => $unit]);
            }
            if (!isset($in[5])) {
                return 'CON ' . $t('ch.confirm', ['crop' => $crop, 'qty' => $in[2], 'unit' => $unit, 'price' => money(parse_amount($in[4]) ?? 0)]) . "\n1. " . $t('ch.yes') . "\n2. " . $t('ch.no');
            }
            if ($in[5] !== '1') {
                return 'END ' . $t('ch.cancelled');
            }
            [$err, $id] = channel_create_listing($user, $crop, $in[2], $unit, $in[4]);
            return 'END ' . ($err ?? $t('ch.posted', ['id' => $id]));
        default:
            return 'END ' . $t('ch.bad_choice');
    }
}

// ---------------------------------------------------------------------------
// SMS keywords
// ---------------------------------------------------------------------------

/**
 * Answer an incoming SMS. Keywords (any case; English, Shona or Ndebele):
 *   PRICES [crop]  MITENGO / AMANANI   market prices
 *   ORDERS         MAODHA / AMA-ODA    your open orders
 *   LISTINGS                           your active listings
 *   STOP           MIRA / YIMA         stop SMS alerts (START turns them back on)
 *   HELP           RUBATSIRO / USIZO   this list
 */
function sms_reply(string $from, string $body): string
{
    $user = channel_user($from);
    $lang = channel_lang($user);
    if (!rate_allow('channel', ['ip' => 'phone:' . (normalise_zw_mobile($from) ?? 'unknown')])) {
        return t_for($lang, 'ch.too_many');
    }
    $words = preg_split('/\s+/', trim($body)) ?: [''];
    $keyword = mb_strtoupper($words[0]);
    $rest = trim(implode(' ', array_slice($words, 1)));

    return match (true) {
        in_array($keyword, ['PRICES', 'PRICE', 'MITENGO', 'AMANANI'], true) => channel_prices_text($lang, $rest, 6),
        in_array($keyword, ['ORDERS', 'MAODHA', 'AMA-ODA'], true) => $user ? channel_orders_text($user) : t_for($lang, 'ch.not_registered'),
        $keyword === 'LISTINGS' => $user ? channel_listings_text($user) : t_for($lang, 'ch.not_registered'),
        in_array($keyword, ['STOP', 'MIRA', 'YIMA'], true) => sms_set_alerts($user, false),
        $keyword === 'START' => sms_set_alerts($user, true),
        default => t_for($lang, 'ch.sms_help'),
    };
}

function sms_set_alerts(?array $user, bool $on): string
{
    if (!$user) {
        return t_for('en', 'ch.not_registered');
    }
    db()->prepare('UPDATE users SET notify_sms = ? WHERE id = ?')->execute([(int) $on, $user['id']]);
    return t_for(channel_lang($user), $on ? 'ch.alerts_on' : 'ch.alerts_off');
}

/**
 * Twilio request signature: base64(HMAC-SHA1(auth token, full URL + each
 * POST field name and value, sorted by name)), sent as X-Twilio-Signature.
 */
function twilio_signature_valid(string $url, array $post, string $signature, string $authToken): bool
{
    ksort($post);
    $data = $url;
    foreach ($post as $k => $v) {
        $data .= $k . (is_array($v) ? implode('', $v) : $v);
    }
    return $authToken !== '' && hash_equals(base64_encode(hash_hmac('sha1', $data, $authToken, true)), $signature);
}
