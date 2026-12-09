// @ts-check
/**
 * Add-server wizard and plugin picker, delegated so one load survives htmx swaps.
 *  - `[data-tile-search]` filters the tiles of its scope; tiles named "*" always stay, a `[data-tile-group]` left empty hides.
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
        scope.querySelectorAll('[data-tile-group]').forEach(function (group) {
            group.toggleAttribute('hidden', !group.querySelector('[data-tile-name]:not([hidden])'));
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

    // A pointer click on a card is the choice; arrow keys only move the selection (their click has detail 0),
    // and the click the label forwards to its radio is skipped so the step posts once.
    doc.addEventListener('click', function (e) {
        var tile = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('.flute-game-tile');
        var input = tile ? /** @type {HTMLInputElement|null} */ (tile.querySelector('input[data-game-pick]')) : null;
        if (input && input.form && e.detail > 0 && e.target !== input) {
            input.checked = true;
            syncContinue();
            input.form.requestSubmit();
        }
    });
    // A plugin card opens its panel after a server round trip: the card itself shows that it was taken.
    doc.addEventListener('click', function (e) {
        var card = /** @type {Element} */ (e.target).closest && /** @type {Element} */ (e.target).closest('a.sv-plugin-card[href]');
        if (card && e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey) {
            card.setAttribute('aria-busy', 'true');
        }
    });
    global.addEventListener('pageshow', function () {
        doc.querySelectorAll('.sv-plugin-card[aria-busy]').forEach(function (card) {
            card.removeAttribute('aria-busy');
        });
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
})(window);
