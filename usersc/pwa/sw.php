<?php
/**
 * Service worker for the installed app.
 *
 * Intentionally minimal and safe: it never caches pages or API responses (they are
 * private and change constantly). Its only jobs are
 *   1. make the site installable, and
 *   2. show a friendly "you're offline" page instead of the browser's error screen
 *      when a page can't be loaded without a connection.
 * Photos waiting to upload are handled by the upload queue, not here.
 *
 * Served from /usersc/pwa/ but allowed to control the whole site via the
 * Service-Worker-Allowed header (the page registers it with scope = site root).
 */
$root = str_replace('\\', '/', dirname(dirname(dirname($_SERVER['SCRIPT_NAME']))));
$root = rtrim($root, '/') . '/';
$version = 'cf-' . @filemtime(__FILE__) . '-' . @filemtime(__DIR__ . '/offline.html');

header('Content-Type: application/javascript; charset=utf-8');
header('Service-Worker-Allowed: ' . $root);
header('Cache-Control: no-cache');
?>
const VERSION = <?php echo json_encode($version); ?>;
const OFFLINE_URL = <?php echo json_encode($root . 'usersc/pwa/offline.html'); ?>;
const PRECACHE = [OFFLINE_URL, <?php echo json_encode($root . 'usersc/pwa/icon-192.png'); ?>];

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(VERSION)
            .then(function (cache) { return cache.addAll(PRECACHE); })
            .then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys()
            .then(function (keys) {
                return Promise.all(keys.filter(function (k) { return k !== VERSION; })
                    .map(function (k) { return caches.delete(k); }));
            })
            .then(function () { return self.clients.claim(); })
    );
});

self.addEventListener('fetch', function (event) {
    // Only page navigations get a fallback. Everything else (uploads, AJAX,
    // images) goes straight to the network exactly as it would without this file.
    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request).catch(function () { return caches.match(OFFLINE_URL); })
        );
    }
});
