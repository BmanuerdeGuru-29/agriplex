</main>
<footer class="site-footer">
    <div class="container footer-row">
        <div>
        <p>🌾 <?= e(config('app_name')) ?> — trusted trade, payment and transport for farmers and buyers.</p>
        <p class="muted">Payments in US$ via Paynow. Agriplex holds each payment until delivery is confirmed, then pays the farmer.<?= config('payments.provider') === 'sandbox' ? ' (Sandbox mode: no real money moves.)' : '' ?></p>
        <?php if (($hdrPage ?? '') === 'index.php' && !lite_mode()): ?>
            <p class="muted small photo-credit">Hero photo: <a href="https://commons.wikimedia.org/wiki/File:Zimbabwe_in_summer.jpg" rel="noopener">“Zimbabwe in summer”</a> by Ryan Timothy777, <a href="https://creativecommons.org/licenses/by-sa/4.0/" rel="license noopener">CC BY-SA 4.0</a>, resized and tinted.</p>
        <?php endif; ?>
        </div>
        <form method="post" action="<?= e(url('/lite.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>">
            <input type="hidden" name="lite" value="<?= lite_mode() ? '0' : '1' ?>">
            <button type="submit" class="btn btn-small btn-outline" aria-describedby="lite-hint">
                <?= lite_mode() ? '✨ Full design' : '🍃 Lite mode' ?>
            </button>
            <span id="lite-hint" class="small muted lite-hint"><?= lite_mode() ? 'Lite mode is on: fewer effects, less data.' : 'Fewer effects, less data and battery.' ?></span>
        </form>
    </div>
</footer>
<script src="<?= e(url('/assets/js/app.js')) ?>" data-sw="<?= e(url('/sw.js')) ?>"></script>
</body>
</html>
