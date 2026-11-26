<?php
/**
 * Farming advice articles and market price summaries.
 */

declare(strict_types=1);

const ARTICLE_CATEGORIES = [
    'growing'      => 'Growing',
    'pests'        => 'Pests & diseases',
    'post_harvest' => 'Post-harvest & storage',
    'selling'      => 'Selling & markets',
    'news'         => 'News',
];

/**
 * Render an article body safely. Supports a tiny, predictable subset:
 * blank-line separated paragraphs, "## " headings and "- " bullet lists.
 * Everything is HTML-escaped; no raw HTML is allowed.
 */
function render_article(string $body): string
{
    $html = '';
    foreach (preg_split('/\R{2,}/', trim(str_replace("\r\n", "\n", $body))) as $block) {
        $lines = explode("\n", trim($block));
        if (str_starts_with($lines[0], '## ')) {
            $html .= '<h2>' . e(substr($lines[0], 3)) . '</h2>';
            array_shift($lines);
            if (!$lines) {
                continue;
            }
        }
        if ($lines && array_reduce($lines, fn ($all, $l) => $all && str_starts_with(ltrim($l), '- '), true)) {
            $html .= '<ul>' . implode('', array_map(fn ($l) => '<li>' . e(substr(ltrim($l), 2)) . '</li>', $lines)) . '</ul>';
        } elseif ($lines) {
            $html .= '<p>' . nl2br(e(implode("\n", $lines))) . '</p>';
        }
    }
    return $html;
}

function slugify(string $title): string
{
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $title), '-'));
    return $slug !== '' ? substr($slug, 0, 100) : 'article';
}

/** Published articles, preferring the reader's language and falling back to English. */
function published_articles(?string $category = null, int $limit = 50): array
{
    $lang = current_language();
    $where = "a.status = 'published' AND a.language IN (?, 'en')";
    $params = [$lang];
    if ($category !== null && array_key_exists($category, ARTICLE_CATEGORIES)) {
        $where .= ' AND a.category = ?';
        $params[] = $category;
    }
    $s = db()->prepare("SELECT a.*, p.name AS sponsor_name FROM articles a LEFT JOIN partners p ON p.id = a.sponsor_partner_id
                        WHERE $where ORDER BY (a.language = ?) DESC, a.published_at DESC LIMIT " . (int) $limit);
    $s->execute(array_merge($params, [$lang]));
    return $s->fetchAll();
}

/**
 * Prices from real Agriplex trades: agreed prices on paid orders over the
 * last $days days, per crop and unit, plus current asking prices.
 */
function market_prices(int $days = 60): array
{
    $s = db()->prepare(
        "SELECT c.name AS crop, o.unit,
                COUNT(*) AS trades, SUM(o.quantity) AS volume,
                ROUND(SUM(o.price_per_unit * o.quantity) / SUM(o.quantity), 2) AS avg_price,
                MIN(o.price_per_unit) AS min_price, MAX(o.price_per_unit) AS max_price,
                MAX(o.created_at) AS last_trade
         FROM orders o
         JOIN listings l ON l.id = o.listing_id
         JOIN crops c ON c.id = l.crop_id
         WHERE o.status IN ('paid', 'in_transit', 'delivered', 'disputed', 'settled')
           AND o.created_at >= NOW() - INTERVAL ? DAY
         GROUP BY c.name, o.unit"
    );
    $s->execute([$days]);
    $traded = [];
    foreach ($s->fetchAll() as $r) {
        $traded[$r['crop'] . '|' . $r['unit']] = $r;
    }

    $asking = db()->query(
        "SELECT c.name AS crop, l.unit, COUNT(*) AS listings, ROUND(AVG(l.price_per_unit), 2) AS avg_asking,
                MIN(l.price_per_unit) AS min_asking, SUM(l.quantity_available) AS available
         FROM listings l JOIN crops c ON c.id = l.crop_id
         WHERE l.status = 'active' GROUP BY c.name, l.unit"
    )->fetchAll();

    $rows = [];
    foreach ($asking as $a) {
        $rows[$a['crop'] . '|' . $a['unit']] = ['crop' => $a['crop'], 'unit' => $a['unit'], 'asking' => $a, 'traded' => null];
    }
    foreach ($traded as $key => $t) {
        $rows[$key] = ($rows[$key] ?? ['crop' => $t['crop'], 'unit' => $t['unit'], 'asking' => null]) + ['traded' => null];
        $rows[$key]['traded'] = $t;
    }
    ksort($rows);
    return array_values($rows);
}
