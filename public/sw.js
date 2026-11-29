// Agriplex service worker: lets public pages open without a connection.
//
// - Market, listing, price and learning pages are saved as they are visited
//   (newest 40) and shown from the phone when there is no network.
// - Styles and scripts load from the phone and refresh in the background.
// - Anything else (accounts, orders, payments, forms) always needs the network;
//   offline, the "You are offline" page is shown instead.
// Logging out clears the saved pages (Clear-Site-Data header).
'use strict';

var VERSION = 'agriplex-v1';
var PAGES = VERSION + '-pages';
var ASSETS = VERSION + '-assets';
var MAX_PAGES = 40;
var SCOPE = new URL(self.registration.scope).pathname; // e.g. "/" or "/agriplex/public/"
var OFFLINE = SCOPE + 'offline.html';
var PUBLIC_PAGES = ['', 'index.php', 'listings.php', 'listing.php', 'prices.php', 'learn.php', 'article.php'];

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(ASSETS).then(function (cache) {
        return cache.addAll([OFFLINE, SCOPE + 'assets/css/style.css', SCOPE + 'assets/js/app.js']);
    }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k.indexOf(VERSION) !== 0; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

function isPublicPage(url) {
    if (url.origin !== self.location.origin || url.pathname.indexOf(SCOPE) !== 0) return false;
    return PUBLIC_PAGES.indexOf(url.pathname.slice(SCOPE.length)) !== -1;
}

function trim(cache) {
    return cache.keys().then(function (keys) {
        if (keys.length > MAX_PAGES) {
            return cache.delete(keys[0]).then(function () { return trim(cache); });
        }
    });
}

self.addEventListener('fetch', function (event) {
    var req = event.request;
    if (req.method !== 'GET') return;
    var url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).then(function (res) {
            if (res.ok && isPublicPage(url)) {
                var copy = res.clone();
                caches.open(PAGES).then(function (cache) { return cache.put(req, copy).then(function () { return trim(cache); }); });
            }
            return res;
        }).catch(function () {
            return caches.match(req, { cacheName: PAGES }).then(function (hit) {
                return hit || caches.match(OFFLINE);
            });
        }));
        return;
    }

    if (url.pathname.indexOf(SCOPE + 'assets/') === 0 || url.pathname.indexOf(SCOPE + 'uploads/') === 0) {
        // Stale-while-revalidate: show the saved copy now, update it for next time.
        event.respondWith(caches.open(ASSETS).then(function (cache) {
            return cache.match(req).then(function (hit) {
                var update = fetch(req).then(function (res) {
                    if (res.ok) cache.put(req, res.clone());
                    return res;
                }).catch(function () { return hit; });
                return hit || update;
            });
        }));
    }
});
