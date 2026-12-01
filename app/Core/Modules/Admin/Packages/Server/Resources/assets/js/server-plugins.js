// @ts-check
/**
 * Add-server wizard and plugin picker, delegated so one load survives htmx swaps.
 *  - `[data-tile-search]` filters the tiles of its scope; tiles named "*" always stay.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var root = doc.documentElement;
    if (root.hasAttribute('data-server-plugins-js')) {
        return;
    }
    root.setAttribute('data-server-plugins-js', '');

    doc.addEventListener('input', function (e) {
        var input = /** @type {HTMLInputElement} */ (e.target);
        if (!input.matches || !input.matches('[data-tile-search]')) {
            return;
        }
        var scope = input.closest('[data-tile-scope]');
        if (!scope) {
            return;
        }
        var query = input.value.trim().toLowerCase();
        var shown = 0;
        scope.querySelectorAll('[data-tile-name]').forEach(function (tile) {
            var name = tile.getAttribute('data-tile-name') || '';
            var match = name === '*' || query === '' || name.indexOf(query) !== -1;
            tile.toggleAttribute('hidden', !match);
            if (match && name !== '*') {
                shown++;
            }
        });
        scope.querySelectorAll('details').forEach(function (fold) {
            var hit = fold.querySelector('[data-tile-name]:not([hidden]):not([data-tile-name="*"])');
            /** @type {HTMLDetailsElement} */ (fold).open = query !== '' && !!hit;
        });
        var empty = scope.querySelector('[data-tile-empty]');
        if (empty) {
            empty.toggleAttribute('hidden', shown > 0 || query === '');
        }
    });

    function syncContinue() {
        doc.querySelectorAll('form').forEach(function (form) {
            if (!form.querySelector('input[data-game-pick]')) {
                return;
            }
            var submit = /** @type {HTMLButtonElement|null} */ (form.querySelector('.flute-wizard-footer [type=submit]'));
            if (submit) {
                submit.disabled = !form.querySelector('input[data-game-pick]:checked');
            }
        });
    }
    syncContinue();
    doc.addEventListener('DOMContentLoaded', syncContinue);
    doc.addEventListener('change', function (e) {
        var t = /** @type {Element} */ (e.target);
        if (t.matches && t.matches('input[data-game-pick]')) {
            syncContinue();
        }
    });
    doc.body && doc.body.addEventListener('htmx:afterSwap', syncContinue);
    doc.addEventListener('flute:wizard-step', syncContinue);

    doc.addEventListener('dblclick', function (e) {
        var tile = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('.flute-game-tile');
        var input = tile ? /** @type {HTMLInputElement|null} */ (tile.querySelector('input[data-game-pick]')) : null;
        if (input && input.form) {
            input.checked = true;
            syncContinue();
            input.form.requestSubmit();
        }
    });
    doc.addEventListener('keydown', function (e) {
        var input = /** @type {HTMLInputElement} */ (e.target);
        if (e.key === 'Enter' && input.matches && input.matches('input[data-game-pick]') && input.form) {
            e.preventDefault();
            input.checked = true;
            syncContinue();
            input.form.requestSubmit();
        }
    });

    // Hover preview on fine pointers only; only the trailer URL is fetched, and never under reduced motion.
    var fine = global.matchMedia('(hover: hover) and (pointer: fine)');
    var calm = global.matchMedia('(prefers-reduced-motion: reduce)');
    /** @type {Record<string, Promise<?string>>} */
    var trailers = {};
    /** @type {Element|null} */
    var hovered = null;
    var timer = 0;
    var closing = 0;

    /** @param {Element} scope */
    function card(scope) {
        return /** @type {HTMLElement|null} */ (scope.querySelector('[data-game-preview-card]'));
    }

    /** @param {Element} scope */
    function hide(scope) {
        const box = card(scope);
        if (!box) {
            return;
        }
        box.classList.remove('is-open', 'has-video');
        var video = /** @type {HTMLVideoElement} */ (box.querySelector('video'));
        video.pause();
        video.removeAttribute('src');
        video.load();
        global.clearTimeout(closing);
        closing = global.setTimeout(function () {
            if (!box.classList.contains('is-open')) {
                box.hidden = true;
            }
        }, 160);
    }

    /** @param {Element} tile */
    function show(tile) {
        var scope = tile.closest('[data-game-preview]');
        const box = scope ? card(scope) : null;
        var mod = tile.getAttribute('data-game') || '';
        if (!scope || !box || mod === '' || mod === 'other') {
            return;
        }
        var img = /** @type {HTMLImageElement|null} */ (tile.querySelector('img'));
        var name = tile.querySelector('.flute-game-tile__name');
        /** @type {HTMLElement} */ (box.querySelector('[data-game-preview-name]')).textContent = name ? name.textContent : '';
        /** @type {HTMLElement} */ (box.querySelector('[data-game-preview-about]')).textContent = tile.getAttribute('data-game-about') || '';
        /** @type {HTMLImageElement} */ (box.querySelector('[data-game-preview-poster]')).src = img ? img.currentSrc || img.src : '';

        var s = scope.getBoundingClientRect();
        var t = tile.getBoundingClientRect();
        // Rects are measured after the interface scale zooms the shell, styles are written before it.
        var zoom = global.Flute ? global.Flute.zoomIn(scope) : 1;
        var width = 320 * zoom;
        var gap = 12 * zoom;
        var left = t.right + gap + width <= s.right ? t.right + gap : t.left - gap - width;
        box.style.left = Math.max(0, left - s.left) / zoom + 'px';
        box.style.top = (t.top - s.top) / zoom + 'px';
        global.clearTimeout(closing);
        box.classList.remove('is-open');
        box.hidden = false;
        void box.offsetWidth; // start the enter transition from the closed state
        box.classList.add('is-open');

        if (calm.matches) {
            return;
        }
        var url = scope.getAttribute('data-game-preview') + '?mod=' + encodeURIComponent(mod);
        trailers[mod] = trailers[mod] || global.fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) { return data && data.video ? String(data.video) : null; })
            .catch(function () { return null; });
        trailers[mod].then(function (src) {
            if (!src || hovered !== tile) {
                return;
            }
            var video = /** @type {HTMLVideoElement} */ (box.querySelector('video'));
            video.onplaying = function () {
                box.classList.add('has-video');
            };
            video.src = src;
            video.play().catch(function () {});
        });
    }

    doc.addEventListener('mouseover', function (e) {
        if (!fine.matches) {
            return;
        }
        const tile = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('.flute-game-tile');
        if (!tile || tile === hovered) {
            return;
        }
        hovered = tile;
        global.clearTimeout(timer);
        var scope = tile.closest('[data-game-preview]');
        if (scope) {
            hide(scope);
        }
        timer = global.setTimeout(function () {
            if (hovered === tile) {
                show(tile);
            }
        }, 250);
    });
    doc.addEventListener('mouseout', function (e) {
        var tile = hovered;
        var to = /** @type {Node|null} */ (e.relatedTarget);
        if (!tile || (to && tile.contains(to))) {
            return;
        }
        if (/** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('.flute-game-tile') !== tile) {
            return;
        }
        hovered = null;
        global.clearTimeout(timer);
        var scope = tile.closest('[data-game-preview]');
        if (scope) {
            hide(scope);
        }
    });
})(window);
