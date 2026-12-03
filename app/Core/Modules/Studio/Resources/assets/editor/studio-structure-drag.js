// @ts-check
/**
 * Drag reorder in the Structure tree, one sibling list at a time. The slot is read from the moved boxes (hysteresis);
 * the drop is one `move` op and the tree re-renders through FLIP.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.structureDrag) return;

    var doc = global.document;
    /** @type {{ list: HTMLElement, row: HTMLElement, key: StudioDocKey, parent: string, id: string } | null} */
    var dragging = null;
    var line = doc.createElement('li');
    var PART = 6;

    line.className = 'studio-tree__drop';
    line.setAttribute('role', 'none');
    line.setAttribute('aria-hidden', 'true');

    /** @param {HTMLElement} list @returns {HTMLElement[]} */
    function nodes(list) {
        return Array.prototype.slice.call(list.children).filter(function (/** @type {Element} */ el) { return el.classList.contains('studio-tree__node'); });
    }

    /** Counted by the row's middle, not its open subtree. @param {HTMLElement} list @param {number} y */
    function slotAt(list, y) {
        return nodes(list).filter(function (el) {
            var box = (el.firstElementChild || el).getBoundingClientRect();

            return box.top + box.height / 2 < y;
        }).length;
    }

    /** `index` counts siblings without the moved block; null when the drop changes nothing. @param {HTMLElement} list @param {number} slot */
    function indexFor(list, slot) {
        var from = nodes(list).findIndex(function (el) { return dragging !== null && el.dataset.id === dragging.id; });

        if (from === -1 || slot === from || slot === from + 1) return null;

        return slot > from ? slot - 1 : slot;
    }

    /** @param {HTMLElement} list @param {number} slot */
    function show(list, slot) {
        var all = nodes(list);
        var last = all[all.length - 1];
        var top = slot < all.length ? all[slot].offsetTop : last.offsetTop + last.offsetHeight;

        all.forEach(function (el, i) { el.style.translate = i >= slot ? '0 ' + PART + 'px' : ''; });
        line.style.translate = '0 ' + (top + PART / 2) + 'px';
        if (line.parentElement !== list) list.appendChild(line);
    }

    function stop() {
        line.remove();
        if (dragging) {
            nodes(dragging.list).forEach(function (el) { el.style.translate = ''; });
            dragging.list.classList.remove('is-dragging');
            dragging.row.classList.remove('is-dragged');
        }
        dragging = null;
    }

    /** @param {HTMLElement} list @param {StudioDocKey} key @param {string} parent */
    function bind(list, key, parent) {
        list.addEventListener('dragstart', function (event) {
            var row = /** @type {HTMLElement} */ (event.target);
            var item = row.parentElement;

            if (!row.classList || !row.classList.contains('studio-tree__row') || !item || item.parentElement !== list || !event.dataTransfer) return;
            event.stopPropagation();
            dragging = { list: list, row: row, key: key, parent: parent, id: row.dataset.id || '' };
            list.classList.add('is-dragging');
            row.classList.add('is-dragged');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', dragging.id);
        });
        // A nested list lets events for other lists bubble on to its parent list.
        list.addEventListener('dragover', function (event) {
            if (!dragging || dragging.list !== list) return;
            event.preventDefault();
            event.stopPropagation();
            if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
            show(list, slotAt(list, event.clientY));
        });
        list.addEventListener('drop', function (event) {
            if (!dragging || dragging.list !== list) return;
            event.preventDefault();
            event.stopPropagation();
            var index = indexFor(list, slotAt(list, event.clientY));
            var id = dragging.id;
            // The list may show only some siblings (a zone's blocks of the current layout): land before the same neighbour.
            var rest = nodes(list).filter(function (el) { return el.dataset.id !== id; });
            var all = S.ops.siblings(key, parent).map(function (/** @type {any} */ row) { return row.id; }).filter(function (/** @type {string} */ other) { return other !== id; });
            var next = index === null ? null : rest[index];
            var prev = rest[rest.length - 1];

            stop();
            if (index === null) return;
            S.ops.apply(key, 'move', { section: id, parent: parent, index: next ? all.indexOf(next.dataset.id || '') : prev ? all.indexOf(prev.dataset.id || '') + 1 : 0 });
        });
        list.addEventListener('dragend', stop);
    }

    S.structureDrag = { bind: bind };
})(window);
