<?php
require __DIR__ . '/../includes/bootstrap.php';

$f = [
    'q'         => query('q'),
    'crop'      => query_int('crop'),
    'category'  => query('category'),
    'state'     => query('state'),
    'grade'     => query('grade'),
    'min_price' => query('min_price'),
    'max_price' => query('max_price'),
    'sort'      => query('sort', 'newest'),
];
$page    = max(1, query_int('page', 1));
$perPage = (int) config('per_page');

$where  = ["l.status = 'active'"];
$params = [];

if ($f['q'] !== '') {
    $where[] = '(l.title LIKE ? OR l.description LIKE ? OR c.name LIKE ?)';
    $like = '%' . addcslashes($f['q'], '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
if ($f['crop'] > 0) {
    $where[]  = 'l.crop_id = ?';
    $params[] = $f['crop'];
}
if ($f['category'] !== '') {
    $where[]  = 'c.category = ?';
    $params[] = $f['category'];
}
if ($f['state'] !== '') {
    $where[]  = 'l.state = ?';
    $params[] = $f['state'];
}
if (in_array($f['grade'], GRADES, true)) {
    $where[]  = 'l.quality_grade = ?';
    $params[] = $f['grade'];
}
if (($min = parse_amount($f['min_price'])) !== null) {
    $where[]  = 'l.price_per_unit >= ?';
    $params[] = $min;
}
if (($max = parse_amount($f['max_price'])) !== null) {
    $where[]  = 'l.price_per_unit <= ?';
    $params[] = $max;
}

$order = '(l.featured_until IS NOT NULL AND l.featured_until > NOW()) DESC, ' . match ($f['sort']) {
    'price_asc'  => 'l.price_per_unit ASC',
    'price_desc' => 'l.price_per_unit DESC',
    'quantity'   => 'l.quantity_available DESC',
    default      => 'l.created_at DESC',
};

$whereSql = implode(' AND ', $where);
$count = db()->prepare("SELECT COUNT(*) FROM listings l JOIN crops c ON c.id = l.crop_id WHERE $whereSql");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page  = min($page, $pages);

$stmt = db()->prepare(
    "SELECT l.*, c.name AS crop_name, c.category AS crop_category,
            (SELECT verified_at IS NOT NULL FROM users WHERE id = l.seller_id) AS seller_verified
     FROM listings l JOIN crops c ON c.id = l.crop_id
     WHERE $whereSql ORDER BY $order LIMIT $perPage OFFSET " . (($page - 1) * $perPage)
);
$stmt->execute($params);
$listings = $stmt->fetchAll();

$crops      = db()->query('SELECT id, name, category FROM crops ORDER BY name')->fetchAll();
$categories = db()->query('SELECT DISTINCT category FROM crops ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$states     = db()->query("SELECT DISTINCT state FROM listings WHERE status = 'active' ORDER BY state")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Marketplace';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <h1>Marketplace</h1>
    <p class="muted"><?= e(number_format($total)) ?> listing<?= $total === 1 ? '' : 's' ?> found</p>
</div>

<div class="layout-sidebar">
    <?php $activeFilters = count(array_filter($f, fn ($v) => $v !== '' && $v !== 0 && $v !== 'newest')); ?>
    <aside class="card filters">
        <details class="filter-panel" open data-collapse-mobile="<?= $activeFilters ? '0' : '1' ?>">
        <summary>🔎 Search &amp; filters<?= $activeFilters ? ' (' . $activeFilters . ' active)' : '' ?></summary>
        <form method="get">
            <label>Search
                <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Crop, variety, keyword">
            </label>
            <label>Category
                <select name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $f['category'] === $cat ? 'selected' : '' ?>><?= e(ucfirst($cat)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Crop
                <select name="crop">
                    <option value="0">All crops</option>
                    <?php foreach ($crops as $c): ?>
                        <option value="<?= e($c['id']) ?>" <?= $f['crop'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Province
                <select name="state">
                    <option value="">All provinces</option>
                    <?php foreach ($states as $s): ?>
                        <option value="<?= e($s) ?>" <?= $f['state'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quality grade
                <select name="grade">
                    <option value="">Any grade</option>
                    <?php foreach (GRADES as $g): ?>
                        <option value="<?= e($g) ?>" <?= $f['grade'] === $g ? 'selected' : '' ?>><?= e(grade_label($g)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="grid-2">
                <label>Min price
                    <input type="number" name="min_price" value="<?= e($f['min_price']) ?>" min="0" step="0.01">
                </label>
                <label>Max price
                    <input type="number" name="max_price" value="<?= e($f['max_price']) ?>" min="0" step="0.01">
                </label>
            </div>
            <label>Sort by
                <select name="sort">
                    <?php foreach (['newest' => 'Newest first', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'quantity' => 'Largest quantity'] as $v => $label): ?>
                        <option value="<?= e($v) ?>" <?= $f['sort'] === $v ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="btn btn-block" type="submit">Apply filters</button>
            <a class="btn btn-outline btn-block" href="<?= e(url('/listings.php')) ?>">Clear</a>
        </form>
        </details>
    </aside>

    <section>
        <?php if ($listings): ?>
            <div class="listing-grid">
                <?php foreach ($listings as $l) { require __DIR__ . '/../includes/listing_card.php'; } ?>
            </div>
            <?= pagination($page, $pages, array_filter($f, fn ($v) => $v !== '' && $v !== 0)) ?>
        <?php else: ?>
            <div class="card empty">
                <p>No listings match your filters.</p>
                <a class="btn btn-outline" href="<?= e(url('/listings.php')) ?>">Clear filters</a>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
