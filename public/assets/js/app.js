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
            out.textContent = currency + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
        price.addEventListener('input', update);
        qty.addEventListener('input', update);
        update();
    });
    // Show the mobile number field only for mobile money payment methods
    document.querySelectorAll('.pay-methods').forEach(function (set) {
        var form = set.closest('form');
        var phone = form && form.querySelector('[data-phone-field]');
        if (!phone) return;
        var sync = function () {
            var checked = set.querySelector('input:checked');
            phone.hidden = !checked || checked.getAttribute('data-mobile') !== '1';
        };
        set.addEventListener('change', sync);
        sync();
    });
    // Phones: start the marketplace filter panel closed unless filters are in use.
    // Submit small filter/language forms as soon as the choice changes
    // (replaces inline onchange handlers, which the Content-Security-Policy blocks).
    document.addEventListener('change', function (e) {
        if (e.target.matches('select[data-autosubmit]') && e.target.form) {
            e.target.form.submit();
        }
    });

    // Offline support: save public pages so they open without a connection (see sw.js).
    var swScript = document.querySelector('script[data-sw]');
    if (swScript && 'serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register(swScript.getAttribute('data-sw')).catch(function () {});
    }

    var panel = document.querySelector('.filter-panel[data-collapse-mobile="1"]');
    if (panel && window.matchMedia('(max-width: 640px)').matches) {
        panel.removeAttribute('open');
    }
})();
