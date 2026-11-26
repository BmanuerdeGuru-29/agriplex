</main>
<footer class="site-footer">
    <div class="container">
        <p>🌾 <?= e(config('app_name')) ?> — trusted trade, payment and transport for farmers and buyers.</p>
        <p class="muted">Payments in US$ via Paynow. Agriplex holds each payment until delivery is confirmed, then pays the farmer.<?= config('payments.provider') === 'sandbox' ? ' (Sandbox mode: no real money moves.)' : '' ?></p>
    </div>
</footer>
<script src="<?= e(url('/assets/js/app.js')) ?>"></script>
</body>
</html>
