/*!
 * Container Flow — photo upload queue
 *
 * Photos are saved on the phone (IndexedDB) the moment they are picked, then
 * uploaded one at a time. If the connection drops, an upload stalls or the
 * server is briefly unavailable, the photo stays queued and is retried
 * automatically (with growing delays, and immediately when the phone comes
 * back online). Queued photos survive closing the tab or reloading the page.
 *
 * Each photo carries a client_upload_id so that a retry after a lost response
 * can never create a duplicate (the server remembers ids it has accepted).
 *
 * Usage (container_view.php):
 *   CFUploadQueue.init({ uploadUrl, getCsrf, viewUrl, loginUrl, onDrained });
 *   CFUploadQueue.mountPanel(element, { containerId });
 *   CFUploadQueue.add([{ file, container_id, container_label, photo_type,
 *                        photo_type_label, description }]);
 */
(function (global) {
    'use strict';

    var DB_NAME = 'cf_upload_queue';
    var DEFAULTS = {
        uploadUrl: '',
        getCsrf: function () { return ''; },
        viewUrl: '',                       // + container id -> link to that container
        loginUrl: '',
        backoff: [2, 5, 10, 20, 40, 60],   // seconds between retries; last value repeats
        stallMs: 45000,                    // abort an upload that makes no progress this long
        responseMs: 90000,                 // wait this long for the server after the bytes are sent
        maxDim: 2000,                      // shrink the longer side to this before queueing (0 = off)
        jpegQuality: 0.88,
        resizeAboveBytes: 1500000,         // leave smaller, already-small photos untouched
        pollMs: 3000,
        claimMs: 60000,                    // a tab that goes quiet this long loses its claim on a photo
        heartbeatMs: 15000,                // how often an uploading tab renews its claim
        onUploaded: null,                  // (item, responseBody)
        onDrained: null                    // (uploadedCount) queue finished and something uploaded
    };

    var cfg = null;
    var db = null;
    var items = [];                        // queue metadata, oldest first
    var memBlobs = {};                     // fallback when IndexedDB is unavailable
    var thumbs = {};                       // id -> object URL
    var thumbLoading = {};
    var inFlight = null;                   // id of the photo THIS page is uploading right now
    var tabId = (function () {            // survives a reload of the same tab
        try {
            var t = sessionStorage.getItem('cf_uq_tab');
            if (!t) { t = uuid(); sessionStorage.setItem('cf_uq_tab', t); }
            return t;
        } catch (e) { return uuid(); }
    })();
    var running = false;
    var blocked = null;                    // { code: 'auth'|'csrf', message }
    var sessionOk = 0;
    var wakeTimer = null;
    var notifyTimer = null;
    var subscribers = [];
    var counter = 0;
    var adding = 0;                        // add() calls still shrinking/saving photos
    var started = false;

    /* ---------------------------------------------------------------- utils */

    function uuid() {
        if (global.crypto && crypto.randomUUID) return crypto.randomUUID();
        var s = '';
        for (var i = 0; i < 32; i++) s += Math.floor(Math.random() * 16).toString(16);
        return s.slice(0, 8) + '-' + s.slice(8, 12) + '-' + s.slice(12, 16) + '-' + s.slice(16, 20) + '-' + s.slice(20);
    }

    function fmtSize(b) {
        if (b >= 1048576) return (b / 1048576).toFixed(1) + ' MB';
        return Math.max(1, Math.round(b / 1024)) + ' KB';
    }

    function extend(a, b) { for (var k in b) if (Object.prototype.hasOwnProperty.call(b, k)) a[k] = b[k]; return a; }

    function notify() {
        if (notifyTimer) return;
        notifyTimer = setTimeout(function () {
            notifyTimer = null;
            var st = getState();
            subscribers.forEach(function (fn) { try { fn(st); } catch (e) {} });
        }, 80);
    }

    /* ------------------------------------------------------------- storage */

    function openDb() {
        return new Promise(function (resolve) {
            if (!global.indexedDB) return resolve(null);
            var req;
            try { req = indexedDB.open(DB_NAME, 1); } catch (e) { return resolve(null); }
            req.onupgradeneeded = function () {
                var d = req.result;
                if (!d.objectStoreNames.contains('items')) d.createObjectStore('items', { keyPath: 'id' });
                if (!d.objectStoreNames.contains('blobs')) d.createObjectStore('blobs');
            };
            req.onsuccess = function () { resolve(req.result); };
            req.onerror = function () { resolve(null); };
            req.onblocked = function () { resolve(null); };
        });
    }

    function run(stores, mode, fn) {
        return new Promise(function (resolve, reject) {
            var t = db.transaction(stores, mode);
            var r = fn(t);
            t.oncomplete = function () { resolve(r && r.result); };
            t.onerror = t.onabort = function () { reject(t.error); };
        });
    }

    function plain(item) {            // what gets stored: no runtime-only fields
        var o = extend({}, item);
        delete o.progress;
        return o;
    }

    function dbAll() {
        if (!db) return Promise.resolve(items.slice());
        return run('items', 'readonly', function (t) { return t.objectStore('items').getAll(); })
            .then(function (rows) { return rows || []; });
    }

    function dbPut(item) {
        if (!db) return Promise.resolve();
        return run('items', 'readwrite', function (t) { return t.objectStore('items').put(plain(item)); });
    }

    function dbPutBlob(id, blob) {
        if (!db) { memBlobs[id] = blob; return Promise.resolve(); }
        return run('blobs', 'readwrite', function (t) { return t.objectStore('blobs').put(blob, id); });
    }

    function dbGetBlob(id) {
        if (!db) return Promise.resolve(memBlobs[id] || null);
        return run('blobs', 'readonly', function (t) { return t.objectStore('blobs').get(id); })
            .then(function (b) { return b || null; });
    }

    function dbDelete(id) {
        delete memBlobs[id];
        if (thumbs[id]) { try { URL.revokeObjectURL(thumbs[id]); } catch (e) {} delete thumbs[id]; }
        if (!db) return Promise.resolve();
        return run(['items', 'blobs'], 'readwrite', function (t) {
            t.objectStore('items').delete(id);
            t.objectStore('blobs').delete(id);
        });
    }

    function sortItems() {
        items.sort(function (a, b) { return (a.created - b.created) || ((a.seq || 0) - (b.seq || 0)); });
    }

    function syncFromDb() {
        if (!db) return Promise.resolve();
        return dbAll().then(function (rows) {
            var old = {};
            items.forEach(function (i) { old[i.id] = i; });
            items = rows.map(function (r) {
                if (inFlight && r.id === inFlight && old[r.id]) return old[r.id];   // keep live progress
                if (old[r.id] && old[r.id].progress != null) r.progress = old[r.id].progress;
                return r;
            });
            sortItems();
        });
    }

    function persist(item) { return dbPut(item); }

    /* -------------------------------------------------------- image shrink */

    function loadImage(blob) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(blob);
            var img = new Image();
            img.onload = function () { resolve({ img: img, url: url }); };
            img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
            img.src = url;
        });
    }

    // Phone photos are 4000+ px / 5-12 MB; the server stores them at 2000 px
    // anyway. Shrinking first means far fewer bytes to push over weak Wi-Fi.
    // Drawing through <img> applies the EXIF rotation, so the result is upright.
    function prepareFile(file) {
        var name = file.name || ('photo-' + Date.now() + '.jpg');
        var orig = { blob: file, name: name };
        if (!cfg.maxDim || !/^image\/(jpeg|png|webp)/i.test(file.type || '')) return Promise.resolve(orig);
        return loadImage(file).then(function (r) {
            var img = r.img;
            var w = img.naturalWidth, h = img.naturalHeight, longSide = Math.max(w, h);
            if (!w || !h || (longSide <= cfg.maxDim && file.size <= cfg.resizeAboveBytes)) {
                URL.revokeObjectURL(r.url);
                return orig;
            }
            var scale = Math.min(1, cfg.maxDim / longSide);
            var cw = Math.round(w * scale), ch = Math.round(h * scale);
            var canvas = document.createElement('canvas');
            canvas.width = cw; canvas.height = ch;
            var ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, cw, ch);
            ctx.drawImage(img, 0, 0, cw, ch);
            URL.revokeObjectURL(r.url);
            return new Promise(function (resolve) {
                canvas.toBlob(function (out) {
                    if (out && out.size > 0 && out.size < file.size) {
                        resolve({ blob: out, name: name.replace(/\.[^.]*$/, '') + '.jpg' });
                    } else {
                        resolve(orig);
                    }
                }, 'image/jpeg', cfg.jpegQuality);
            });
        }).catch(function () { return orig; });
    }

    /* ---------------------------------------------------------- uploading */

    function delaySeconds(attempts) {
        var b = cfg.backoff;
        var s = b[Math.min(Math.max(attempts, 1) - 1, b.length - 1)];
        return s * (0.85 + Math.random() * 0.3);
    }

    function send(item, blob) {
        return new Promise(function (resolve) {
            var xhr = new XMLHttpRequest();
            var finished = false, stall = null;

            function done(r) {
                if (finished) return;
                finished = true;
                clearTimeout(stall);
                resolve(r);
            }
            function arm(ms) {
                clearTimeout(stall);
                stall = setTimeout(function () {
                    done({ kind: 'retry', message: 'Connection stalled' });
                    try { xhr.abort(); } catch (e) {}
                }, ms);
            }

            var fd = new FormData();
            fd.append('container_id', item.container_id);
            fd.append('photo_type', item.photo_type);
            fd.append('photo_description', item.description || '');
            fd.append('csrf', cfg.getCsrf());
            fd.append('client_upload_id', item.id);
            fd.append('photo_files[]', blob, item.name);

            xhr.open('POST', cfg.uploadUrl, true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.upload.onprogress = function (e) {
                arm(cfg.stallMs);
                if (e.lengthComputable && e.total) { item.progress = e.loaded / e.total; notify(); }
            };
            xhr.upload.onload = function () { item.progress = 1; arm(cfg.responseMs); notify(); };
            xhr.onerror = function () { done({ kind: 'retry', message: 'No connection' }); };
            xhr.onabort = function () { done({ kind: 'retry', message: 'Upload interrupted' }); };
            xhr.onload = function () {
                var st = xhr.status, body = null;
                try { body = JSON.parse(xhr.responseText); } catch (e) {}
                if (st >= 200 && st < 300 && body) {
                    if (body.success) return done({ kind: 'ok', body: body });
                    var msg = body.message || 'The server rejected this photo';
                    if (body.code === 'auth' || /not authenticated/i.test(msg)) return done({ kind: 'auth', message: msg });
                    if (body.code === 'csrf' || /csrf/i.test(msg)) return done({ kind: 'csrf', message: msg });
                    return done({ kind: 'fail', message: msg });
                }
                if (st === 413) return done({ kind: 'fail', message: 'This photo is too large for the server' });
                if (st === 401) return done({ kind: 'auth', message: 'You have been signed out' });
                if (st === 408 || st === 429 || st === 0 || st >= 500) {
                    return done({ kind: 'retry', message: 'Server busy (' + st + ')' });
                }
                if (st >= 200 && st < 300) return done({ kind: 'retry', message: 'Unexpected response from server', odd: true });
                return done({ kind: 'fail', message: 'Server refused the upload (' + st + ')' });
            };

            arm(cfg.stallMs);
            try { xhr.send(fd); } catch (e) { done({ kind: 'retry', message: 'Could not start upload' }); }
        });
    }

    function nextDue(now) {
        for (var i = 0; i < items.length; i++) {
            var it = items[i];
            if (it.status === 'queued' && (!it.nextAt || it.nextAt <= now)) return it;
        }
        return null;
    }

    // Any open tab may upload. To stop two tabs sending the same photo, a tab
    // CLAIMS a photo (atomically, in the database) before uploading it and keeps
    // renewing the claim. If that tab freezes, is closed or goes to sleep, the
    // claim runs out and another tab (or the same one later) takes the photo over.
    function claimNext() {
        var now = Date.now();
        if (!db) {
            var it = nextDue(now);
            if (!it) return Promise.resolve(null);
            it.status = 'uploading';
            return Promise.resolve(it);
        }
        return new Promise(function (resolve, reject) {
            var t = db.transaction('items', 'readwrite');
            var store = t.objectStore('items');
            var req = store.getAll();
            var claimed = null;
            req.onsuccess = function () {
                var rows = (req.result || []).sort(function (a, b) { return (a.created - b.created) || ((a.seq || 0) - (b.seq || 0)); });
                for (var i = 0; i < rows.length; i++) {
                    var r = rows[i];
                    var due = r.status === 'queued' && (!r.nextAt || r.nextAt <= now);
                    // left "uploading" by a tab that went away: this tab's own earlier page
                    // (reload) at once, anyone else's once its claim has run out
                    var stale = r.status === 'uploading' && r.id !== inFlight &&
                                (r.claimedBy === tabId || !r.claimUntil || r.claimUntil < now);
                    if (due || stale) {
                        r.status = 'uploading';
                        r.claimedBy = tabId;
                        r.claimUntil = now + cfg.claimMs;
                        r.error = '';
                        store.put(r);
                        claimed = r;
                        break;
                    }
                }
            };
            t.oncomplete = function () { resolve(claimed); };
            t.onerror = t.onabort = function () { reject(t.error); };
        });
    }

    function renewClaim(id) {
        if (!db) return;
        try {
            var t = db.transaction('items', 'readwrite');
            var store = t.objectStore('items');
            var req = store.get(id);
            req.onsuccess = function () {
                var r = req.result;
                if (r && r.claimedBy === tabId && r.status === 'uploading') {
                    r.claimUntil = Date.now() + cfg.claimMs;
                    store.put(r);
                }
            };
        } catch (e) {}
    }

    function uploadOne(item) {
        item.progress = 0;
        inFlight = item.id;
        var heartbeat = setInterval(function () { renewClaim(item.id); }, cfg.heartbeatMs);
        function finish() { clearInterval(heartbeat); inFlight = null; }
        items = items.map(function (i) { return i.id === item.id ? item : i; });
        notify();
        return dbGetBlob(item.id).then(function (blob) {
            if (!blob) {
                item.status = 'failed';
                item.error = 'The saved photo could not be read (the browser cleared its storage). Please retake it.';
                item.claimedBy = null; item.claimUntil = 0;
                return persist(item).then(function () { notify(); });
            }
            return send(item, blob).then(function (r) { return handleResult(item, r); });
        }).then(function (v) { finish(); return v; }, function (e) { finish(); throw e; });
    }

    function handleResult(item, r) {
        item.progress = null;
        item.claimedBy = null;
        item.claimUntil = 0;
        if (r.kind === 'ok') {
            sessionOk++;
            return dbDelete(item.id).then(function () {
                items = items.filter(function (i) { return i.id !== item.id; });
                if (cfg.onUploaded) { try { cfg.onUploaded(item, r.body); } catch (e) {} }
                notify();
            });
        }
        if (r.kind === 'retry') {
            item.attempts = (item.attempts || 0) + 1;
            if (r.odd && item.attempts >= 4) {
                item.status = 'failed';
                item.error = r.message;
            } else {
                item.status = 'queued';
                item.error = r.message;
                item.nextAt = Date.now() + delaySeconds(item.attempts) * 1000;
            }
        } else if (r.kind === 'fail') {
            item.status = 'failed';
            item.error = r.message;
        } else {                       // auth / csrf: nothing wrong with the photo, stop and wait
            item.status = 'queued';
            item.error = '';
            item.nextAt = 0;
            blocked = { code: r.kind, message: r.message };
            if (r.kind === 'csrf') autoReloadOnce();
        }
        return persist(item).then(notify);
    }

    // A stale page token is fixed by loading the page again (the queue is saved).
    // Guard so a genuinely broken token cannot cause a reload loop.
    function autoReloadOnce() {
        try {
            var last = parseInt(sessionStorage.getItem('cf_uq_reload') || '0', 10);
            if (Date.now() - last > 60000) {
                sessionStorage.setItem('cf_uq_reload', String(Date.now()));
                setTimeout(function () { location.reload(); }, 300);
            }
        } catch (e) {}
    }

    function pump() {
        if (!cfg || running || blocked) return;
        running = true;
        loop().then(function () {
            running = false;
            scheduleWake();
            checkDrained();
            notify();
        }, function () {
            running = false;
            scheduleWake();
            notify();
        });
    }

    function loop() {
        return syncFromDb().then(function () {
            if (blocked) return;
            if (global.navigator && navigator.onLine === false) return;
            return claimNext().then(function (next) {
                if (!next) return;
                return uploadOne(next).then(loop);
            });
        });
    }

    function scheduleWake() {
        clearTimeout(wakeTimer);
        var soonest = null, now = Date.now();
        items.forEach(function (i) {
            if (i.status === 'queued' && i.nextAt > now && (soonest === null || i.nextAt < soonest)) soonest = i.nextAt;
        });
        if (soonest !== null) wakeTimer = setTimeout(pump, Math.max(50, soonest - now));
    }

    function checkDrained() {
        if (adding > 0) return;            // more photos are still being prepared: not finished yet
        var busy = items.some(function (i) { return i.status === 'queued' || i.status === 'uploading'; });
        if (!busy && sessionOk > 0) {
            var n = sessionOk;
            sessionOk = 0;
            if (cfg.onDrained) { try { cfg.onDrained(n); } catch (e) {} }
        }
    }

    function retryNow() {
        var now = Date.now(), jobs = [];
        items.forEach(function (i) {
            if (i.status === 'queued' && i.nextAt > now) { i.nextAt = 0; jobs.push(persist(i)); }
        });
        return Promise.all(jobs).then(pump);
    }

    /* ----------------------------------------------------------- public API */

    function init(options) {
        cfg = extend(extend({}, DEFAULTS), options || {});
        if (started) return Promise.resolve();
        started = true;

        return openDb().then(function (d) {
            db = d;
            return dbAll();
        }).then(function (rows) {
            items = rows;
            sortItems();
            counter = items.length;
            // Photos left "uploading" by a tab that went away are picked up by
            // claimNext() (immediately for this tab's own earlier page, after the
            // claim runs out for any other tab).
            global.addEventListener('online', function () { notify(); retryNow(); });
            global.addEventListener('offline', notify);
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'visible') retryNow();
            });
            global.addEventListener('beforeunload', function (e) {
                if (!db && items.length) { e.preventDefault(); e.returnValue = ''; }
            });
            setInterval(function () {
                if (running) return;
                syncFromDb().then(function () { notify(); pump(); });
            }, cfg.pollMs);
            if (navigator.storage && navigator.storage.persist) { try { navigator.storage.persist(); } catch (e) {} }
            notify();
            pump();
        });
    }

    function add(entries) {
        adding++;
        var chain = Promise.resolve();
        entries.forEach(function (e) {
            chain = chain.then(function () {
                return prepareFile(e.file).then(function (p) {
                    var item = {
                        id: uuid(),
                        container_id: String(e.container_id),
                        container_label: e.container_label || ('#' + e.container_id),
                        photo_type: e.photo_type,
                        photo_type_label: e.photo_type_label || e.photo_type,
                        description: e.description || '',
                        name: p.name,
                        size: p.blob.size,
                        status: 'queued',
                        attempts: 0,
                        error: '',
                        nextAt: 0,
                        created: Date.now(),
                        seq: ++counter
                    };
                    return dbPutBlob(item.id, p.blob).then(function () {
                        return persist(item);
                    }).then(function () {
                        thumbs[item.id] = URL.createObjectURL(p.blob);
                        items.push(item);
                        sortItems();
                        notify();
                    });
                });
            });
        });
        return chain.then(function () { adding--; pump(); }, function (err) { adding--; pump(); throw err; });
    }

    function removeItem(id) {
        return dbDelete(id).then(function () {
            items = items.filter(function (i) { return i.id !== id; });
            notify();
        });
    }

    function retryItem(id) {
        var it = items.filter(function (i) { return i.id === id; })[0];
        if (!it) return Promise.resolve();
        it.status = 'queued'; it.error = ''; it.nextAt = 0; it.attempts = 0;
        return persist(it).then(function () { notify(); pump(); });
    }

    function resume() {
        blocked = null;
        notify();
        return retryNow();
    }

    function pendingCount(containerId) {
        return items.filter(function (i) {
            return (i.status === 'queued' || i.status === 'uploading') &&
                   (containerId == null || String(i.container_id) === String(containerId));
        }).length;
    }

    function getState() {
        return {
            items: items.map(function (i) { return extend({}, i); }),
            blocked: blocked,
            online: !(global.navigator && navigator.onLine === false),
            savedOnDevice: !!db
        };
    }

    function subscribe(fn) { subscribers.push(fn); }

    function thumbUrl(id, rerender) {
        if (thumbs[id]) return thumbs[id];
        if (!thumbLoading[id]) {
            thumbLoading[id] = true;
            dbGetBlob(id).then(function (b) {
                if (b) { thumbs[id] = URL.createObjectURL(b); rerender(); }
            });
        }
        return '';
    }

    /* --------------------------------------------------------------- panel */

    var CSS = [
        '.cfq{margin-top:16px}',
        '.cfq-banner{padding:10px 12px;border-radius:6px;margin-bottom:10px;font-size:13px;line-height:1.4}',
        '.cfq-banner.warn{background:#fff7e6;border:1px solid #f5d28a;color:#6b4a00}',
        '.cfq-banner.err{background:#fdecea;border:1px solid #f1b5b0;color:#7a1f17}',
        '.cfq-banner.ok{background:#e9f7ef;border:1px solid #a9dcbc;color:#14532d}',
        '.cfq-banner button,.cfq-banner a{margin-left:8px}',
        '.cfq-head{font-weight:600;font-size:14px;margin-bottom:8px;color:#1f2937}',
        '.cfq-row{display:flex;gap:10px;align-items:center;padding:8px;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:6px;background:#fff}',
        '.cfq-thumb{width:46px;height:46px;border-radius:6px;background:#f3f4f6 center/cover no-repeat;flex:0 0 46px}',
        '.cfq-main{flex:1 1 auto;min-width:0}',
        '.cfq-name{font-size:13px;font-weight:500;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.cfq-meta{font-size:12px;color:#6b7280}',
        '.cfq-status{font-size:12px;margin-top:2px;color:#374151}',
        '.cfq-status.bad{color:#b42318}',
        '.cfq-bar{height:5px;background:#e5e7eb;border-radius:3px;margin-top:5px;overflow:hidden}',
        '.cfq-bar>span{display:block;height:100%;background:#0067b8;width:0;transition:width .2s}',
        '.cfq-act{flex:0 0 auto;display:flex;gap:6px}',
        '.cfq-btn{border:1px solid #d1d5db;background:#fff;border-radius:6px;padding:4px 10px;font-size:12px;color:#1f2937;cursor:pointer}',
        '.cfq-btn:hover{background:#f3f4f6}'
    ].join('');

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }

    function mountPanel(root, opts) {
        opts = opts || {};
        if (!document.getElementById('cfq-style')) {
            var st = document.createElement('style');
            st.id = 'cfq-style';
            st.textContent = CSS;
            document.head.appendChild(st);
        }
        root.classList.add('cfq');

        function render() {
            var s = getState();
            root.innerHTML = '';
            if (!s.items.length && !s.blocked) return;

            if (s.blocked) {
                var b = el('div', 'cfq-banner err');
                if (s.blocked.code === 'auth') {
                    b.appendChild(document.createTextNode('You have been signed out. Your photos are saved on this device and have not been lost. '));
                    if (cfg.loginUrl) {
                        var a = el('a', 'cfq-btn', 'Sign in');
                        a.href = cfg.loginUrl;
                        b.appendChild(a);
                    }
                } else {
                    b.appendChild(document.createTextNode('This page needs refreshing before uploads can continue. Your photos are saved. '));
                }
                var rb = el('button', 'cfq-btn', s.blocked.code === 'auth' ? 'Try again' : 'Refresh page');
                rb.type = 'button';
                rb.onclick = function () { s.blocked.code === 'auth' ? resume() : location.reload(); };
                b.appendChild(rb);
                root.appendChild(b);
            } else if (!s.online) {
                root.appendChild(el('div', 'cfq-banner warn', 'No connection. Your photos are saved on this device and will upload automatically when you are back online.'));
            }
            if (!s.savedOnDevice && s.items.length) {
                root.appendChild(el('div', 'cfq-banner warn', 'This browser cannot save photos for later. Keep this page open until the uploads finish.'));
            }

            var waiting = s.items.filter(function (i) { return i.status !== 'failed'; }).length;
            var failed = s.items.length - waiting;
            var title = 'Upload queue';
            if (waiting) title += ' – ' + waiting + ' waiting';
            if (failed) title += (waiting ? ', ' : ' – ') + failed + ' failed';
            root.appendChild(el('div', 'cfq-head', title));

            s.items.forEach(function (i) {
                var row = el('div', 'cfq-row');
                var th = el('div', 'cfq-thumb');
                var u = thumbUrl(i.id, render);
                if (u) th.style.backgroundImage = 'url("' + u + '")';
                row.appendChild(th);

                var main = el('div', 'cfq-main');
                main.appendChild(el('div', 'cfq-name', i.name));
                var meta = i.photo_type_label + ' · ' + fmtSize(i.size);
                var other = String(i.container_id) !== String(opts.containerId);
                var metaEl = el('div', 'cfq-meta', meta);
                if (other) {
                    metaEl.appendChild(document.createTextNode(' · container '));
                    if (cfg.viewUrl) {
                        var link = el('a', null, i.container_label);
                        link.href = cfg.viewUrl + encodeURIComponent(i.container_id);
                        metaEl.appendChild(link);
                    } else {
                        metaEl.appendChild(document.createTextNode(i.container_label));
                    }
                }
                main.appendChild(metaEl);

                var status = el('div', 'cfq-status');
                if (i.status === 'failed') {
                    status.className += ' bad';
                    status.textContent = i.error || 'Upload failed';
                } else if (i.status === 'uploading') {
                    status.textContent = i.progress != null && i.progress < 1
                        ? 'Uploading ' + Math.round(i.progress * 100) + '%'
                        : 'Finishing up…';
                } else if (i.nextAt && i.nextAt > Date.now()) {
                    var secs = Math.max(1, Math.round((i.nextAt - Date.now()) / 1000));
                    status.textContent = 'Retrying in ' + secs + 's' + (i.error ? ' – ' + i.error : '') + ' (attempt ' + ((i.attempts || 0) + 1) + ')';
                } else {
                    status.textContent = s.online ? 'Waiting to upload…' : 'Waiting for connection';
                }
                main.appendChild(status);
                if (i.status === 'uploading') {
                    var bar = el('div', 'cfq-bar');
                    var fill = el('span');
                    fill.style.width = Math.round((i.progress || 0) * 100) + '%';
                    bar.appendChild(fill);
                    main.appendChild(bar);
                }
                row.appendChild(main);

                var act = el('div', 'cfq-act');
                if (i.status === 'failed') {
                    var rt = el('button', 'cfq-btn', 'Retry');
                    rt.type = 'button';
                    rt.onclick = function () { retryItem(i.id); };
                    act.appendChild(rt);
                }
                if (i.status !== 'uploading') {
                    var rm = el('button', 'cfq-btn', i.status === 'failed' ? 'Remove' : 'Discard');
                    rm.type = 'button';
                    rm.onclick = function () {
                        if (i.status === 'failed' || confirm('Discard this photo? It has not been uploaded yet.')) removeItem(i.id);
                    };
                    act.appendChild(rm);
                }
                row.appendChild(act);
                root.appendChild(row);
            });
        }

        subscribe(render);
        setInterval(function () {
            var now = Date.now();
            if (items.some(function (i) { return i.status === 'queued' && i.nextAt > now; })) render();
        }, 1000);
        render();
    }

    global.CFUploadQueue = {
        init: init,
        add: add,
        mountPanel: mountPanel,
        remove: removeItem,
        retry: retryItem,
        resume: resume,
        pendingCount: pendingCount,
        getState: getState,
        subscribe: subscribe
    };
})(window);
