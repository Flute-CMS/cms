// @ts-check
/**
 * Profile overview editor: tiles are moved, resized and hidden in the page, and the hidden `layout` field of the
 * form carries the result to the save bar. Posts nothing itself.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.__fluteProfileLayout) {
        return;
    }
    global.__fluteProfileLayout = true;

    var SPANS = [3, 4, 6, 8, 12];
    /** @type {Record<string, string>} */
    var GLYPH = { 3: '¼', 4: '⅓', 6: '½', 8: '⅔' };
    /** @type {HTMLElement | null} */
    var dragged = null;

    /**
     * @param {Element} board
     * @returns {HTMLElement[]}
     */
    function tiles(board) {
        return /** @type {HTMLElement[]} */ (Array.from(board.querySelectorAll('[data-profile-tile]')));
    }

    /**
     * @param {Element} board
     * @returns {number}
     */
    function autoSpan(board) {
        var form = board.closest('form');
        var picked = form && /** @type {HTMLInputElement | null} */ (
            form.querySelector('input[name="columns"]:checked') || form.querySelector('input[name="columns"]')
        );
        var columns = picked ? Number(picked.value) : 3;

        return columns === 2 || columns === 4 ? 12 / columns : 4;
    }

    /**
     * @param {HTMLElement} tile
     * @param {number} auto
     * @returns {number}
     */
    function effective(tile, auto) {
        return Number(tile.dataset.span) || (tile.dataset.wide === '1' ? 12 : auto);
    }

    /**
     * @param {HTMLElement} tile
     * @param {string} op
     * @param {boolean} off
     */
    function disable(tile, op, off) {
        var button = /** @type {HTMLButtonElement | null} */ (tile.querySelector('[data-op="' + op + '"]'));
        if (button) button.disabled = off;
    }

    /** @param {HTMLElement} board */
    function paint(board) {
        var auto = autoSpan(board);
        var all = tiles(board);

        all.forEach(function (tile, index) {
            var span = effective(tile, auto);
            var width = tile.querySelector('.pboard__width');
            var eye = tile.querySelector('[data-op="toggle"]');

            tile.dataset.eff = String(span);
            if (width) {
                width.textContent = GLYPH[span] || board.dataset.full || '';
                width.toggleAttribute('data-auto', !Number(tile.dataset.span));
            }
            if (eye) eye.setAttribute('aria-pressed', String(tile.hasAttribute('data-hidden')));
            disable(tile, 'left', index === 0);
            disable(tile, 'right', index === all.length - 1);
            disable(tile, 'narrow', span === SPANS[0]);
            disable(tile, 'wide', span === SPANS[SPANS.length - 1]);
        });
    }

    /** @param {HTMLElement} board */
    function commit(board) {
        paint(board);

        var form = board.closest('form');
        var field = form && /** @type {HTMLInputElement | null} */ (form.querySelector('input[name="layout"]'));
        if (!field) return;

        field.value = JSON.stringify(tiles(board).map(function (tile) {
            return { id: tile.dataset.id, span: Number(tile.dataset.span) || 0, hidden: tile.hasAttribute('data-hidden') };
        }));
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /**
     * @param {HTMLElement} board
     * @param {HTMLElement | null} tile
     * @param {string} op
     */
    function run(board, tile, op) {
        if (op === 'even') {
            tiles(board).forEach(function (each) { each.dataset.span = '0'; });
        } else if (!tile) {
            return;
        } else if (op === 'left' && tile.previousElementSibling) {
            tile.previousElementSibling.before(tile);
        } else if (op === 'right' && tile.nextElementSibling) {
            tile.nextElementSibling.after(tile);
        } else if (op === 'narrow' || op === 'wide') {
            var next = SPANS[SPANS.indexOf(effective(tile, autoSpan(board))) + (op === 'wide' ? 1 : -1)];
            if (next) tile.dataset.span = String(next);
        } else if (op === 'auto') {
            tile.dataset.span = '0';
        } else if (op === 'toggle') {
            tile.toggleAttribute('data-hidden');
        }
        commit(board);

        var again = tile && /** @type {HTMLElement | null} */ (tile.querySelector('[data-op="' + op + '"]:not(:disabled)'));
        if (again) again.focus();
    }

    function init() {
        /** @type {NodeListOf<HTMLElement>} */ (doc.querySelectorAll('[data-profile-layout]')).forEach(paint);
    }

    doc.addEventListener('click', function (e) {
        var button = e.target instanceof Element ? e.target.closest('[data-op]') : null;
        var board = button && /** @type {HTMLElement | null} */ (button.closest('[data-profile-layout]'));
        if (button && board) {
            run(board, /** @type {HTMLElement | null} */ (button.closest('[data-profile-tile]')), button.getAttribute('data-op') || '');
        }
    });

    doc.addEventListener('change', function (e) {
        var input = e.target;
        if (!(input instanceof HTMLInputElement) || input.name !== 'columns' || !input.form) return;
        var board = /** @type {HTMLElement | null} */ (input.form.querySelector('[data-profile-layout]'));
        if (board) paint(board);
    });

    doc.addEventListener('dragstart', function (e) {
        var tile = e.target instanceof Element ? e.target.closest('[data-profile-tile]') : null;
        if (!(tile instanceof HTMLElement) || !e.dataTransfer) return;
        dragged = tile;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', tile.dataset.id || '');
        tile.classList.add('is-dragging');
    });

    doc.addEventListener('dragover', function (e) {
        var over = e.target instanceof Element ? e.target.closest('[data-profile-tile]') : null;
        if (!dragged || !over || over.parentElement !== dragged.parentElement) return;
        e.preventDefault();
        if (over === dragged) return;

        var box = over.getBoundingClientRect();
        if (e.clientX > box.left + box.width / 2) {
            over.after(dragged);
        } else {
            over.before(dragged);
        }
    });

    doc.addEventListener('dragend', function () {
        if (!dragged) return;
        var board = /** @type {HTMLElement | null} */ (dragged.closest('[data-profile-layout]'));
        dragged.classList.remove('is-dragging');
        dragged = null;
        if (board) commit(board);
    });

    doc.addEventListener('htmx:afterSettle', init);
    // Dispatched on the body without bubbling.
    doc.addEventListener('flute:admin.component.reloaded', init, true);

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})(window);
