// @ts-check
/**
 * Edit-mode guard: the canvas never navigates or submits while editing. Clicks select blocks,
 * keys the canvas does not own go to the shell, and the shell learns the document order and block labels.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var BODIES = '[data-fs-zone], [data-fs-page]';
    var SCOPE = '[data-fs-id], [data-fs-insert], ' + BODIES;
    var LABEL_MAX = 60;
    // Block keys act on the selection; without one they keep their page meaning (arrows scroll).
    var BLOCK_KEYS = ['Delete', 'Backspace', 'ArrowUp', 'ArrowDown', 'h', 'H', '/'];
    // Only the ⌘/Ctrl combos the shell keymap owns; ⌘C, ⌘F, ⌘R, ⌘A… stay with the browser.
    var MOD_KEYS = ['z', 'y', 'd', 'k', '.'];
    // A non-Latin layout (ЙЦУКЕН) sends ⌘Z as key 'я'; the physical key still names the shortcut (same map as the shell's keys).
    /** @type {Record<string, string>} */
    var CODES = { KeyZ: 'z', KeyY: 'y', KeyD: 'd', KeyK: 'k', KeyH: 'h', Period: '.' };
    // Controls that act with the editor's session: never live outside a block while editing.
    var LIVE = 'a[href], [hx-get], [hx-post], [hx-put], [hx-patch], [hx-delete], [data-hx-get], [data-hx-post], [data-hx-put], [data-hx-patch], [data-hx-delete], [data-wire-action]';

    /** @param {Element} el @returns {StudioDocKey | null} */
    function docOf(el) {
        if (el.closest('[data-fs-insert]')) return 'insert:page';
        var zone = el.closest('[data-fs-zone]');
        if (zone) return 'zone:' + zone.getAttribute('data-fs-zone');

        var page = el.closest('[data-fs-page]');

        return page ? 'page:' + page.getAttribute('data-fs-page') : null;
    }

    /** @param {Element} block @returns {Element[]} the block and its rendered siblings, in order */
    function siblings(block) {
        var owner = block.parentElement ? block.parentElement.closest(SCOPE) : null;

        return owner
            ? Array.prototype.filter.call(owner.querySelectorAll('[data-fs-id]'), function (/** @type {Element} */ el) {
                  return el.parentElement && el.parentElement.closest(SCOPE) === owner;
              })
            : [block];
    }

    /** @param {EventTarget | null} target */
    function typing(target) {
        return target instanceof Element && !!target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])');
    }

    /** @param {Element} block */
    function labelOf(block) {
        /** @param {string} selector */
        function first(selector) {
            var all = block.querySelectorAll(selector);
            for (var i = 0; i < all.length; i++) {
                if (all[i].closest('[data-fs-id]') !== block) continue;
                var text = (all[i].textContent || '').replace(/\s+/g, ' ').trim();
                if (text) return text;
            }
            return '';
        }
        var named = block.querySelector('[data-studio-label]');
        var text = (named && named.closest('[data-fs-id]') === block && named.getAttribute('data-studio-label')) || first('h1, h2, h3, h4') || first('strong, p');

        var chars = Array.from(text);

        return chars.length > LABEL_MAX ? chars.slice(0, LABEL_MAX).join('').trim() : text;
    }

    function sendLabels() {
        /** @type {Record<string, string>} */
        var labels = {};
        document.querySelectorAll('[data-fs-id]').forEach(function (block) {
            if (block.closest('[data-studio-ui]')) return;
            var text = labelOf(block);
            if (text) labels[block.getAttribute('data-fs-id') || ''] = text;
        });
        C.bridge.send('labels', C.foreign ? Object.assign(labels, C.foreign.labels()) : labels);
    }

    var WIDGET = '[data-lx-tab], [data-lx-prev], [data-lx-next], [data-lx-toggle], [data-copy]';

    document.addEventListener(
        'click',
        function (event) {
            var target = event.target;
            if (!(target instanceof Element) || target.closest('[data-studio-ui]')) return;

            var block = target.closest('[data-fs-id]');
            if (block) {
                C.bridge.send('select', { doc: docOf(block), id: block.getAttribute('data-fs-id') });
                // Tabs and carousel arrows still switch (every panel and slide can be seen and edited); copy buttons still copy.
                if (target.closest(WIDGET)) return;
                event.preventDefault();
                event.stopPropagation();
                return;
            }
            if (target.closest(LIVE)) {
                event.preventDefault();
                event.stopPropagation();
            }
        },
        true,
    );

    document.addEventListener(
        'submit',
        function (event) {
            event.preventDefault();
            event.stopPropagation();
        },
        true,
    );

    // Window capture runs before the site's own shortcuts (⌘K search…), which must not fire in the canvas.
    global.addEventListener(
        'keydown',
        function (event) {
            // A held block or column divider takes Esc itself (studio-canvas-drag.js, studio-canvas-split.js).
            if (event.key === 'Escape' && document.documentElement.matches('.studio-dragging, .studio-splitting')) return;
            var mod = event.metaKey || event.ctrlKey;
            var key = /[^\x00-\x7f]/.test(event.key) && CODES[event.code] ? CODES[event.code] : event.key;
            // Tab leaves the canvas for the shell: the site's own links are not stops while editing.
            var owned = mod
                ? MOD_KEYS.indexOf(key.toLowerCase()) >= 0
                : event.key === 'Escape' || (event.key === 'Tab' && !event.altKey) || ((BLOCK_KEYS.indexOf(key) >= 0 || event.code === 'Slash') && !!C.overlay && C.overlay.selection() !== null);
            if (typing(event.target) || !owned) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            C.bridge.send('key', { key: key, code: event.code, mod: mod, shift: event.shiftKey, alt: event.altKey });
        },
        true,
    );

    document.addEventListener('htmx:configRequest', function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail;
        if (detail && detail.headers) detail.headers['X-Flute-Studio'] = 'canvas';
    });

    // Backstop for writes the click guard cannot see (hx-trigger on change, load, intervals…): only reads run.
    document.addEventListener('htmx:beforeRequest', function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail || {};
        var verb = String(detail.verb || (detail.requestConfig && detail.requestConfig.verb) || 'get').toLowerCase();
        if (verb !== 'get') event.preventDefault();
    });

    document.addEventListener('studio:zone-painted', sendLabels);

    function ready() {
        var order = Array.prototype.slice
            .call(document.querySelectorAll(BODIES))
            .filter(function (/** @type {Element} */ el) {
                return !(el.parentElement && el.parentElement.closest(BODIES));
            })
            .map(function (/** @type {Element} */ el) {
                return el.hasAttribute('data-fs-zone') ? 'zone:' + el.getAttribute('data-fs-zone') : 'page:' + el.getAttribute('data-fs-page');
            })
            // A shell zone spreads over several theme regions: one entry per document, first occurrence wins.
            .filter(function (/** @type {string} */ key, /** @type {number} */ i, /** @type {string[]} */ all) {
                return all.indexOf(key) === i;
            });

        C.bridge.send('ready', { path: location.pathname, order: order });
        sendLabels();
    }

    C.guard = { docOf: docOf, siblings: siblings, labels: sendLabels };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
})(window);
