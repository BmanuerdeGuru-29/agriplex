</main>
<footer class="site-footer">
    <div class="container">
        <p>🌾 <?= e(config('app_name')) ?> — trusted trade, payment and transport for farmers and buyers.</p>
        <p class="muted">Payments are held in escrow by a licensed payment partner and released on confirmed delivery.<?= config('payments.provider') === 'sandbox' ? ' (Sandbox mode: no real money moves.)' : '' ?></p>
    </div>
</footer>
<script src="<?= e(url('/assets/js/app.js')) ?>"></script>
</body>
</html>
