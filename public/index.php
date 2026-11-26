<?php
require __DIR__ . '/../includes/bootstrap.php';

$latest = db()->query(
    "SELECT l.*, c.name AS crop_name FROM listings l JOIN crops c ON c.id = l.crop_id
     WHERE l.status = 'active' ORDER BY l.created_at DESC LIMIT 6"
)->fetchAll();

$stats = db()->query(
    "SELECT (SELECT COUNT(*) FROM listings WHERE status = 'active') AS listings,
            (SELECT COUNT(*) FROM users WHERE role = 'farmer') AS farmers,
            (SELECT COUNT(*) FROM users WHERE role = 'buyer') AS buyers"
)->fetch();

require __DIR__ . '/../includes/header.php';
?>
<section class="hero">
    <div>
        <h1>Sell your harvest with confidence.<br>Buy direct from farmers.</h1>
        <p class="lead">Agriplex connects farmers and co-operatives with buyers and transporters. Agree price and quality up front, track every order from payment to delivery.</p>
        <form class="hero-search" action="<?= e(url('/listings.php')) ?>" method="get">
            <input type="search" name="q" placeholder="Search onions, grapes, wheat…" aria-label="Search produce">
            <button class="btn" type="submit">Search</button>
        </form>
        <p class="small">🌿 Free for farmers: <a href="<?= e(url('/crop_doctor.php')) ?>">check your crop for diseases with a photo</a>.</p>
        <?php if (!current_user()): ?>
            <p class="hero-actions">
                <a class="btn btn-outline" href="<?= e(url('/register.php', ['role' => 'farmer'])) ?>">I'm a farmer / co-op</a>
                <a class="btn btn-outline" href="<?= e(url('/register.php', ['role' => 'buyer'])) ?>">I'm a buyer</a>
            </p>
        <?php endif; ?>
    </div>
    <ul class="hero-stats">
        <li><strong><?= e(number_format((int) $stats['listings'])) ?></strong> active listings</li>
        <li><strong><?= e(number_format((int) $stats['farmers'])) ?></strong> farmers &amp; co-ops</li>
        <li><strong><?= e(number_format((int) $stats['buyers'])) ?></strong> buyers</li>
    </ul>
</section>

<section class="how-it-works">
    <h2>How it works</h2>
    <ol class="steps">
        <li><strong>List</strong><span>Farmers and co-operatives list produce with quantity, grade and price.</span></li>
        <li><strong>Negotiate</strong><span>Buyers make offers; both sides counter until terms are agreed.</span></li>
        <li><strong>Pay securely</strong><span>The buyer pays with EcoCash, OneMoney or card via Paynow. Agriplex holds the money, so the farmer knows it is secured before dispatching.</span></li>
        <li><strong>Deliver &amp; release</strong><span>The buyer confirms delivery and the payment is released. Problems go to a fair dispute process.</span></li>
    </ol>
</section>

<section>
    <div class="section-head">
        <h2>Fresh on the marketplace</h2>
        <a href="<?= e(url('/listings.php')) ?>">View all →</a>
    </div>
    <?php if ($latest): ?>
        <div class="listing-grid">
            <?php foreach ($latest as $l) { require __DIR__ . '/../includes/listing_card.php'; } ?>
        </div>
    <?php else: ?>
        <p class="empty">No listings yet. Farmers can <a href="<?= e(url('/register.php', ['role' => 'farmer'])) ?>">join</a> and post the first one.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
