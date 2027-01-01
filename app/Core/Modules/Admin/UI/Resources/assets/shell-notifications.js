// @ts-check
/**
 * Flute shell notification bell: the feed endpoint renders the list and runs the throttled alert scan.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    if (!doc) { return; }

    function boot() {
        var cfg = global.FluteShellNotifs;
        if (!cfg || !cfg.base) { return; }
        var base = cfg.base;

        // Non-null past the guard below.
        var badge = /** @type {HTMLElement} */ (doc.querySelector('[data-shell-notif-badge]'));
        var list = /** @type {Element} */ (doc.querySelector('[data-shell-notif-list]'));
        var toggle = doc.querySelector('[data-shell-pop-toggle="notifs"]');
        var pop = /** @type {HTMLElement} */ (doc.querySelector('[data-shell-pop="notifs"]'));
        var readAll = doc.querySelector('[data-shell-notif-readall]');
        if (!badge || !list || !toggle || !pop) { return; }

        var loading = false;

        // Shared with the public runtime — see Core/Template/Resources/js/flute-bridge.js.
        function csrf() {
            return /** @type {FluteBridge} */ (global.Flute).csrf();
        }

        /** @param {unknown} raw */
        function setCount(raw) {
            var count = Math.max(0, parseInt(/** @type {string} */ (raw), 10) || 0);
            var text = count > 9 ? '9+' : String(count);
            var changed = !badge.hidden && badge.textContent !== text;
            badge.textContent = text;
            badge.hidden = count < 1;
            // A live change pops once (--dur-2, 0 under reduced motion); the
            // first paint never animates.
            var dur = parseFloat(global.getComputedStyle(doc.documentElement).getPropertyValue('--dur-2')) || 0;
            if (changed && dur && badge.animate) {
                badge.animate([{ transform: 'scale(0.6)', opacity: 0.4 }, { transform: 'none', opacity: 1 }], { duration: dur * 1.5, easing: global.getComputedStyle(doc.documentElement).getPropertyValue('--ease-spring').trim() || 'ease-out' });
            }
        }

        /** @param {string} path */
        function post(path) {
            return fetch(base + path, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (response) {
                return response.ok ? response.json() : null;
            }).catch(function () { return null; });
        }

        function refresh() {
            if (loading) { return; }
            loading = true;

            fetch(base + '/feed', {
                credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (response) {
                return response.ok ? response.text() : null;
            }).then(function (html) {
                if (html === null) { return; }
                list.innerHTML = html;
                var body = list.querySelector('[data-notif-count]');
                if (body) { setCount(body.getAttribute('data-notif-count')); }
            }).catch(function () {}).then(function () {
                loading = false;
            });
        }

        /** @param {Element} row */
        function markRead(row) {
            var id = row.getAttribute('data-notif-id');
            if (!id || !row.classList.contains('is-unread')) { return; }
            row.classList.remove('is-unread');
            post('/' + id + '/read').then(function (data) {
                if (data && typeof data.count !== 'undefined') { setCount(data.count); }
            });
        }

        list.addEventListener('click', function (event) {
            var hit = /** @type {Element} */ (event.target);
            var del = hit.closest('[data-notif-del]');
            if (del) {
                event.preventDefault();
                event.stopPropagation();
                var row = del.closest('[data-notif-id]');
                if (row) { row.remove(); }
                post('/' + del.getAttribute('data-notif-del') + '/delete').then(function (data) {
                    if (data && typeof data.count !== 'undefined') { setCount(data.count); }
                });
                return;
            }

            var item = hit.closest('[data-notif-id]');
            if (item) { markRead(item); }
        });

        if (readAll) {
            readAll.addEventListener('click', function () {
                list.querySelectorAll('.is-unread').forEach(function (row) {
                    row.classList.remove('is-unread');
                });
                setCount(0);
                post('/read-all');
            });
        }

        /* The shell's own handler flips `hidden` first, so by now the popover
           state already reflects this click. */
        toggle.addEventListener('click', function () {
            if (!pop.hidden) { refresh(); }
        });

        /* Poll keeps the badge honest while the admin stays on one screen — and
           it is what drives the scan that produces new alerts in the first place. */
        var every = parseInt(String(cfg.poll), 10) || 60000;
        global.setTimeout(refresh, 1500);
        global.setInterval(function () {
            if (doc.hidden) { return; }
            refresh();
        }, every);
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})(window);
