// Agriplex — small progressive enhancements. Every page works without JavaScript.
(function () {
    'use strict';

    // Mobile navigation toggle
    var toggle = document.querySelector('.nav-toggle');
    var nav = document.querySelector('.main-nav');
    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // Confirm dialogs for destructive or important actions
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-confirm]');
        if (btn && !window.confirm(btn.getAttribute('data-confirm'))) {
            e.preventDefault();
        }
    });

    // Live offer total (price × quantity) inside each form
    document.querySelectorAll('form').forEach(function (form) {
        var price = form.querySelector('[data-total-price]');
        var qty = form.querySelector('[data-total-qty]');
        var out = form.querySelector('[data-total-output]');
        if (!price || !qty || !out) return;

        var currency = out.getAttribute('data-currency') || '';
        var update = function () {
            var total = (parseFloat(price.value) || 0) * (parseFloat(qty.value) || 0);
            out.textContent = currency + total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        price.addEventListener('input', update);
        qty.addEventListener('input', update);
        update();
    });
})();
