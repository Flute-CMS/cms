// @ts-check
(function (global) {
    'use strict';

    var doc = global.document;
    if (doc.documentElement.dataset.broadcastCount) {
        return;
    }
    doc.documentElement.dataset.broadcastCount = '1';

    var FORM = 'form[data-flute-form="broadcast-audience"]';
    var timer = 0;
    var latest = 0;

    function refresh() {
        var form = /** @type {HTMLFormElement|null} */ (doc.querySelector(FORM));
        var node = doc.querySelector('[data-flute-component="broadcast-count"]');
        if (!form || !node) {
            return;
        }
        var url = new global.URL(global.location.href);
        url.hash = '';
        var fields = ['target', 'roles[]', 'users[]', 'days', 'server'];
        fields.forEach(function (name) {
            url.searchParams.delete(name);
        });
        new global.FormData(form).forEach(function (value, name) {
            if (fields.indexOf(name) !== -1) {
                url.searchParams.append(name, String(value));
            }
        });
        url.searchParams.set('_fragment', 'broadcast-count');
        var request = ++latest;
        global
            .fetch(url.toString(), {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            })
            .then(function (r) {
                return r.ok ? r.text() : null;
            })
            .then(function (html) {
                // A slower answer for an older audience must not overwrite the newer count.
                if (request !== latest) {
                    return;
                }
                var tpl = doc.createElement('template');
                tpl.innerHTML = html || '';
                var fresh = tpl.content.querySelector('[data-flute-component="broadcast-count"]');
                if (fresh && node && doc.body.contains(node)) {
                    node.replaceWith(fresh);
                }
            })
            .catch(function () {});
    }

    function schedule(/** @type {Event} */ event) {
        var target = /** @type {Element|null} */ (event.target);
        if (!target || !target.closest(FORM)) {
            return;
        }
        global.clearTimeout(timer);
        timer = global.setTimeout(refresh, 150);
    }

    doc.addEventListener('change', schedule);
    doc.addEventListener('input', schedule);
    doc.addEventListener('picker:change', schedule);
})(window);
