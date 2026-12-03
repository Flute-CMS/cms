// @ts-check
/**
 * Drag to reorder the rows of a list (repeater rows): `grip(list, item, onDrop)` returns the handle.
 * Pressing it and moving past 4 px dims the row and draws one line where it would land; release calls
 * `onDrop(index)` with the new place among the list's `[data-row]` children, Esc puts it back.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.rowDrag) return;

    var doc = global.document;

    /** @param {HTMLElement} list @param {HTMLElement} item @param {(index: number) => void} onDrop @returns {HTMLElement} */
    function grip(list, item, onDrop) {
        var handle = S.controls.iconButton({ icon: 'drag', tip: S.t('fields.row_drag'), onClick: function () {} });

        handle.classList.add('studio-repeater__grip');
        handle.setAttribute('data-studio-grip', '');
        handle.addEventListener('pointerdown', function (down) {
            if (down.button !== 0) return;
            var rows = /** @type {HTMLElement[]} */ (Array.prototype.slice.call(list.querySelectorAll(':scope > [data-row]')));
            var from = rows.indexOf(item);
            var line = doc.createElement('span');
            var to = from;
            var moved = false;
            var top = list.getBoundingClientRect().top;

            /** @param {PointerEvent} e */
            function track(e) {
                if (!moved && Math.abs(e.clientY - down.clientY) < 4) return;
                if (!moved) {
                    moved = true;
                    item.setAttribute('data-dragging', '');
                    line.className = 'studio-repeater__line';
                    list.appendChild(line);
                }
                to = rows.filter(function (row) { var r = row.getBoundingClientRect(); return e.clientY > r.top + r.height / 2; }).length;
                var edge = to < rows.length ? rows[to].getBoundingClientRect().top : rows[rows.length - 1].getBoundingClientRect().bottom;

                line.style.top = edge - top + 'px';
            }

            /** @param {boolean} drop */
            function end(drop) {
                handle.removeEventListener('pointermove', track);
                handle.removeEventListener('pointerup', up);
                handle.removeEventListener('pointercancel', cancel);
                doc.removeEventListener('keydown', key, true);
                item.removeAttribute('data-dragging');
                line.remove();
                // `to` counts the dragged row too when it lands below it.
                if (drop && moved) onDrop(to > from ? to - 1 : to);
            }
            function up() { end(true); }
            function cancel() { end(false); }
            /** @param {KeyboardEvent} e */
            function key(e) {
                if (e.key !== 'Escape') return;
                e.preventDefault();
                e.stopPropagation();
                end(false);
            }

            down.preventDefault();
            handle.setPointerCapture(down.pointerId);
            handle.addEventListener('pointermove', track);
            handle.addEventListener('pointerup', up);
            handle.addEventListener('pointercancel', cancel);
            doc.addEventListener('keydown', key, true);
        });

        return handle;
    }

    S.rowDrag = { grip: grip };
})(window);
