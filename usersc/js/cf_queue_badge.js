/*!
 * Container Flow — "photos waiting to upload" reminder.
 *
 * Shown on every page EXCEPT the container page (which has the full upload
 * queue). If photos were taken on this phone and have not uploaded yet — for
 * example the signal dropped and the worker moved on — this puts a small bar at
 * the bottom of the screen linking back to the container so they are not
 * forgotten. Reads the same IndexedDB the upload queue writes; changes nothing.
 */
(function () {
    'use strict';
    if (window.CF_QUEUE_PAGE || !window.indexedDB) return;

    var script = document.currentScript;
    var base = script && script.src ? script.src.replace(/usersc\/js\/cf_queue_badge\.js.*$/, '') : '/';
    var viewUrl = base + 'usersc/container_view.php?id=';

    function readItems(cb) {
        var req;
        try { req = indexedDB.open('cf_upload_queue', 1); } catch (e) { return cb([]); }
        req.onupgradeneeded = function () {          // same layout the queue uses
            var d = req.result;
            if (!d.objectStoreNames.contains('items')) d.createObjectStore('items', { keyPath: 'id' });
            if (!d.objectStoreNames.contains('blobs')) d.createObjectStore('blobs');
        };
        req.onerror = function () { cb([]); };
        req.onsuccess = function () {
            var d = req.result, rows = [];
            try {
                var r = d.transaction('items', 'readonly').objectStore('items').getAll();
                r.onsuccess = function () { rows = r.result || []; d.close(); cb(rows); };
                r.onerror = function () { d.close(); cb([]); };
            } catch (e) { d.close(); cb([]); }
        };
    }

    function show(rows) {
        var old = document.getElementById('cf-queue-badge');
        if (old) old.remove();
        if (!rows.length) return;

        var failed = rows.filter(function (i) { return i.status === 'failed'; }).length;
        var first = rows[0];
        var n = rows.length;
        var bar = document.createElement('a');
        bar.id = 'cf-queue-badge';
        bar.href = viewUrl + encodeURIComponent(first.container_id);
        bar.textContent = n + ' photo' + (n === 1 ? '' : 's') + (failed ? ' need attention' : ' waiting to upload') +
                          ' – tap to open container ' + first.container_label;
        bar.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;z-index:2000;padding:12px 14px;' +
            'background:' + (failed ? '#b42318' : '#0b4f8a') + ';color:#fff;border-radius:10px;font:600 14px/1.3 -apple-system,Segoe UI,Roboto,Arial,sans-serif;' +
            'text-align:center;text-decoration:none;box-shadow:0 4px 14px rgba(0,0,0,.25)';
        document.body.appendChild(bar);
    }

    function refresh() { readItems(show); }
    document.addEventListener('DOMContentLoaded', refresh);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') refresh(); });
})();
