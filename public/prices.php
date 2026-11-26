<?php
require __DIR__ . '/../includes/bootstrap.php';

$days = in_array(query_int('days', 60), [30, 60, 90, 365], true) ? query_int('days', 60) : 60;
$rows = market_prices($days);

$pageTitle = t('nav.prices');
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>📈 <?= e(t('nav.prices')) ?></h1>
        <p class="muted">Prices from real trades on Agriplex, plus what sellers are asking now. Use them as a guide when you set or negotiate a price.</p>
    </div>
    <form method="get" class="toolbar">
        <select name="days" onchange="this.form.submit()">
            <?php foreach ([30, 60, 90, 365] as $d): ?>
                <option value="<?= $d ?>" <?= $days === $d ? 'selected' : '' ?>>Last <?= $d ?> days</option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-small">Show</button></noscript>
    </form>
</div>

<?php if ($rows): ?>
    <div class="table-wrap card">
        <table>
            <thead><tr><th>Crop</th><th>Unit</th><th>Average traded price</th><th>Traded range</th><th>Trades</th><th>Asking now (lowest / average)</th><th>Available now</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $t = $r['traded']; $a = $r['asking']; ?>
                <tr>
                    <td><a href="<?= e(url('/listings.php', ['q' => $r['crop']])) ?>"><?= e($r['crop']) ?></a></td>
                    <td><?= e($r['unit']) ?></td>
                    <td><?= $t ? '<strong>' . e(money($t['avg_price'])) . '</strong>' : '<span class="muted">No trades yet</span>' ?></td>
                    <td><?= $t ? e(money($t['min_price'])) . ' – ' . e(money($t['max_price'])) : '—' ?></td>
                    <td><?= $t ? (int) $t['trades'] . '<br><span class="muted small">' . e(qty($t['volume'])) . ' ' . e($r['unit']) . '</span>' : '—' ?></td>
                    <td><?= $a ? e(money($a['min_asking'])) . ' / ' . e(money($a['avg_asking'])) : '—' ?></td>
                    <td><?= $a ? e(qty($a['available'])) . ' ' . e($r['unit']) . '<br><span class="muted small">' . (int) $a['listings'] . ' listing' . ((int) $a['listings'] === 1 ? '' : 's') . '</span>' : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted small">Average traded price is weighted by quantity and uses paid orders only. Prices depend on grade, location and season; a few trades can move the average a lot.</p>
<?php else: ?>
    <div class="card empty"><p>No price data yet. Prices appear as produce is listed and traded.</p></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
