<?php
/**
 * General helpers: escaping, URLs, redirects, flash messages, CSRF, formatting.
 */

declare(strict_types=1);

/** HTML-escape a value for output. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build an app URL, honouring base_url. */
function url(string $path = '/', array $query = []): string
{
    $url = rtrim((string) config('base_url'), '/') . '/' . ltrim($path, '/');
    if ($query) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

/**
 * Lite mode: flat, motionless styling for phones on expensive data.
 * The user's choice (cookie) wins; otherwise it follows the browser's
 * data-saver signal (Save-Data: on).
 */
function lite_mode(): bool
{
    $choice = $_COOKIE['lite'] ?? '';
    if ($choice === '1' || $choice === '0') {
        return $choice === '1';
    }
    return strtolower((string) ($_SERVER['HTTP_SAVE_DATA'] ?? '')) === 'on';
}

/**
 * Emoji and colour family for a crop, used when a listing has no photo.
 * System emoji are colourful, recognisable and cost no download.
 */
function crop_visual(string $crop, string $category = ''): array
{
    static $emoji = [
        'tomato' => '🍅', 'onion' => '🧅', 'potato' => '🥔', 'cabbage' => '🥬', 'cauliflower' => '🥦',
        'rape (covo)' => '🥬', 'butternut' => '🥒', 'carrots' => '🥕', 'green mealies' => '🌽', 'sweet potato' => '🍠',
        'green pepper' => '🫑', 'avocado' => '🥑', 'oranges' => '🍊', 'bananas' => '🍌', 'banana' => '🍌',
        'mangoes' => '🥭', 'mango' => '🥭', 'grapes' => '🍇', 'macadamia' => '🌰', 'sorghum' => '🌾', 'wheat' => '🌾',
        'maize' => '🌽', 'millet' => '🌾', 'soya beans' => '🫘', 'sugar beans' => '🫘', 'cowpeas' => '🫘',
        'groundnut' => '🥜', 'sunflower' => '🌻', 'paprika' => '🌶️', 'chillies' => '🌶️', 'green chilli' => '🌶️',
    ];
    static $byCategory = ['vegetable' => '🥬', 'fruit' => '🍊', 'grain' => '🌾', 'pulse' => '🫘', 'oilseed' => '🌻', 'spice' => '🌶️'];
    $key = strtolower(trim($crop));
    $category = in_array($category, ['vegetable', 'fruit', 'grain', 'pulse', 'oilseed', 'spice'], true) ? $category : 'other';
    return [$emoji[$key] ?? $byCategory[$category] ?? '🧺', 'cat-' . $category];
}

/** Absolute URL (scheme + host) for links sent to outside services, e.g. Paynow. */
function absolute_url(string $path = '/', array $query = []): string
{
    return rtrim((string) config('app_url'), '/') . url($path, $query);
}

/** Normalise a Zimbabwean mobile number to 07XXXXXXXX, or null if invalid. */
function normalise_zw_mobile(string $phone): ?string
{
    $p = preg_replace('/[\s\-()]/', '', $phone);
    $p = preg_replace('/^(\+263|00263|263)/', '0', (string) $p);
    return preg_match('/^07[1-8]\d{7}$/', (string) $p) ? $p : null;
}

function upload_url(?string $file): ?string
{
    return $file ? url(config('uploads.listing_url') . '/' . rawurlencode($file)) : null;
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Read a trimmed string from POST. */
function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** Read a trimmed string from GET. */
function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function query_int(string $key, int $default = 0): int
{
    $v = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT);
    return $v === false || $v === null ? $default : $v;
}

/** Parse a positive decimal from a string; returns null if invalid. */
function parse_amount(string $value): ?float
{
    $value = str_replace(',', '', $value);
    if ($value === '' || !is_numeric($value)) {
        return null;
    }
    $n = round((float) $value, 2);
    return $n > 0 ? $n : null;
}

// ---------------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Abort the request if the CSRF token is missing or wrong. */
function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your session expired. Please go back, reload the page and try again.');
    }
}

// ---------------------------------------------------------------------------
// Formatting
// ---------------------------------------------------------------------------

function money($amount): string
{
    return config('currency') . number_format((float) $amount, 2);
}

function qty($amount): string
{
    $n = (float) $amount;
    return floor($n) == $n ? number_format($n) : number_format($n, 2);
}

function fmt_date(?string $date, string $format = 'd M Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function fmt_datetime(?string $date): string
{
    return fmt_date($date, 'd M Y, H:i');
}

function grade_label(string $grade): string
{
    return $grade === 'ungraded' ? 'Ungraded' : 'Grade ' . $grade;
}

function status_badge(string $status): string
{
    $labels = [
        'paid'             => 'Paid',
        'payout_pending'   => 'Pending payout',
        'payout_paid'      => 'Sent',
        'payout_failed'    => 'Payout failed',
        'pay_created'      => 'Awaiting payment',
        'pay_held'         => 'Held by Agriplex',
        'pay_released'     => 'Released to seller',
        'pay_refunded'     => 'Refunded',
        'pay_split'        => 'Split',
        'pay_failed'       => 'Failed',
        'dispute_open'     => 'Dispute open',
        'job_open'             => 'Taking bids',
        'job_awaiting_payment' => 'Awaiting payment',
        'job_assigned'         => 'Assigned',
        'job_picked_up'        => 'Collected',
        'job_delivered'        => 'Delivered',
        'job_completed'        => 'Completed',
        'job_cancelled'        => 'Cancelled',
        'bid_active'           => 'Active',
        'bid_accepted'         => 'Accepted',
        'bid_rejected'         => 'Not chosen',
        'bid_withdrawn'        => 'Withdrawn',
        'dispute_resolved' => 'Resolved',
    ];
    $label = $labels[$status] ?? ucwords(str_replace('_', ' ', $status));
    return '<span class="badge badge-' . e($status) . '">' . e($label) . '</span>';
}

function abort(int $code, string $message): never
{
    http_response_code($code);
    $title = $code === 404 ? 'Not found' : 'Error';
    require __DIR__ . '/header.php';
    echo '<section class="card narrow"><h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
        . '<p><a class="btn" href="' . e(url('/')) . '">Back to home</a></p></section>';
    require __DIR__ . '/footer.php';
    exit;
}

/** Simple paginator links. */
function pagination(int $page, int $pages, array $params): string
{
    if ($pages <= 1) {
        return '';
    }
    $html = '<nav class="pagination">';
    for ($i = 1; $i <= $pages; $i++) {
        $params['page'] = $i;
        $cls = $i === $page ? ' class="active"' : '';
        $html .= '<a' . $cls . ' href="' . e('?' . http_build_query($params)) . '">' . $i . '</a>';
    }
    return $html . '</nav>';
}

/** Constant lists shared by forms and validation. */
const UNITS  = ['kg', 'tonne', 'bag', 'crate', 'bucket', 'dozen'];
const GRADES = ['A', 'B', 'C', 'ungraded'];
const ROLES  = ['farmer' => 'Farmer / Co-op', 'buyer' => 'Buyer', 'transporter' => 'Transporter'];
