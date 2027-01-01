// @ts-check
/**
 * Server page client bits, delegated so one load survives htmx swaps.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var root = doc.documentElement;
    if (root.hasAttribute('data-server-view-js')) {
        return;
    }
    root.setAttribute('data-server-view-js', '');

    var FORM = 'form[data-flute-form="server-view-console"]';
    var cursor = -1;

    /** @param {Element} el */
    function historyKey(el) {
        var box = el.closest('.flute-console');
        return 'flute.sv.console.' + (box ? box.getAttribute('data-console-id') : '');
    }

    /** @param {string} key @returns {string[]} */
    function readHistory(key) {
        try {
            var list = JSON.parse(global.sessionStorage.getItem(key) || '[]');
            return Array.isArray(list) ? list : [];
        } catch (err) {
            return [];
        }
    }

    // Capture phase: runs before the console echo clears the input.
    doc.addEventListener('submit', function (e) {
        var form = /** @type {Element} */ (e.target);
        if (!form || !form.matches || !form.matches(FORM)) {
            return;
        }
        var input = /** @type {HTMLInputElement|null} */ (form.querySelector('[name="command"]'));
        var value = input ? input.value.trim() : '';
        if (value === '') {
            return;
        }
        var key = historyKey(form);
        var list = readHistory(key).filter(function (v) {
            return v !== value;
        });
        list.push(value);
        try {
            global.sessionStorage.setItem(key, JSON.stringify(list.slice(-50)));
        } catch (err) {
            /* history is a convenience */
        }
        cursor = -1;
    }, true);

    doc.addEventListener('keydown', function (e) {
        var input = /** @type {HTMLInputElement} */ (e.target);
        if (!input || !input.matches || !input.matches(FORM + ' [name="command"]')) {
            return;
        }
        if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') {
            return;
        }
        var list = readHistory(historyKey(input));
        if (list.length === 0) {
            return;
        }
        e.preventDefault();
        if (e.key === 'ArrowUp') {
            cursor = cursor < 0 ? list.length - 1 : Math.max(0, cursor - 1);
        } else {
            cursor = cursor < 0 ? -1 : cursor + 1;
            if (cursor >= list.length) {
                cursor = -1;
            }
        }
        input.value = cursor < 0 ? '' : list[cursor];
        input.setSelectionRange(input.value.length, input.value.length);
    });

    doc.addEventListener('click', function (e) {
        var t = /** @type {Element} */ (e.target);
        if (!t || !t.closest) {
            return;
        }
        var chip = t.closest('[data-console-run]');
        if (chip) {
            var box = chip.closest('.flute-console');
            var form = /** @type {HTMLFormElement|null} */ (box && box.querySelector(FORM));
            var input = /** @type {HTMLInputElement|null} */ (form && form.querySelector('[name="command"]'));
            if (form && input) {
                input.value = chip.getAttribute('data-console-run') || '';
                form.requestSubmit();
            }
            return;
        }
        var clear = t.closest('[data-console-clear]');
        if (clear) {
            var log = clear.closest('.flute-console');
            log = log && log.querySelector('[data-console-log]');
            if (log) {
                log.replaceChildren();
            }
        }
    });

    global.setInterval(function () {
        const node = doc.querySelector('[data-flute-component="sv-online"]');
        var live = doc.querySelector('.sv-hero[data-live-poll]');
        if (!node || !live || doc.hidden || !(/** @type {HTMLElement} */ (node)).offsetParent) {
            return;
        }
        var url = new global.URL(global.location.href);
        url.hash = '';
        url.searchParams.set('_fragment', 'sv-online');
        global
            .fetch(url.toString(), {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            })
            .then(function (r) {
                return r.ok ? r.text() : null;
            })
            .then(function (html) {
                if (!html || !doc.body.contains(node)) {
                    return;
                }
                var tpl = doc.createElement('template');
                tpl.innerHTML = html.trim();
                var fresh = tpl.content.querySelector('[data-flute-component="sv-online"]');
                if (fresh) {
                    node.replaceWith(fresh);
                }
            })
            .catch(function () {
                /* the next tick retries */
            });
    }, 15000);
})(window);
