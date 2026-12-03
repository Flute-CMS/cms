// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.table) return;
    K.table = true;
    var closest = core.closest,
        one = core.one;

    /** @param {HTMLTableRowElement} row @param {number} index */
    var cellText = function (row, index) {
        return ((row.cells[index] && row.cells[index].textContent) || "").trim();
    };
    // Client-side column sort for `<x-table>` columns declared sortable.
    document.addEventListener("click", function (event) {
        var header = closest(event.target, "[data-table-sort]");
        if (!header) return;
        var th = header.closest("th"),
            table = header.closest("table"),
            body = table && table.querySelector("tbody");
        if (!th || !table || !body) return;
        var rowsHost = body,
            index = Number(header.dataset.tableSort),
            descending = th.getAttribute("aria-sort") === "ascending";
        table.querySelectorAll("th[data-allows-sorting]").forEach(function (other) {
            other.setAttribute("aria-sort", "none");
            var otherIndicator = one(other, ".table__sortable-column-indicator");
            if (otherIndicator) {
                otherIndicator.hidden = true;
                otherIndicator.removeAttribute("data-direction");
            }
        });
        th.setAttribute("aria-sort", descending ? "descending" : "ascending");
        var indicator = one(header, ".table__sortable-column-indicator");
        if (indicator) {
            indicator.hidden = false;
            indicator.setAttribute("data-direction", descending ? "descending" : "ascending");
        }
        var rows = /** @type {HTMLTableRowElement[]} */ (core.all(body, "tr"));
        // Tree tables carry inline --table-row-level on nested rows; a flat sort would scramble the
        // parent/child nesting, so leave ordering to the server and only reflect the sort intent above.
        if (
            rows.some(function (row) {
                return (row.getAttribute("style") || "").indexOf("--table-row-level") >= 0;
            })
        )
            return;
        rows.sort(function (a, b) {
            var left = cellText(a, index),
                right = cellText(b, index),
                numeric = parseFloat(left) - parseFloat(right),
                result =
                    Number.isFinite(numeric) &&
                    left !== "" &&
                    right !== "" &&
                    !Number.isNaN(parseFloat(left)) &&
                    !Number.isNaN(parseFloat(right))
                        ? numeric
                        : left.localeCompare(right, undefined, { numeric: true });
            return descending ? -result : result;
        });
        rows.forEach(function (row) {
            rowsHost.appendChild(row);
        });
    });

    // Tree-table expand/collapse: a parent (data-tree-parent) hides following rows with a deeper data-row-level, up to the next row at its own level or shallower.
    /** @param {HTMLElement} body */
    var recomputeTree = function (body) {
        var collapsedAt = Infinity;
        Array.prototype.forEach.call(body.children, function (/** @type {HTMLElement} */ row) {
            var level = Number(row.getAttribute("data-row-level") || 1);
            if (level <= collapsedAt) collapsedAt = Infinity;
            var hidden = level > collapsedAt;
            row.hidden = hidden;
            if (!hidden && row.hasAttribute("data-tree-parent") && row.getAttribute("data-expanded") === "false")
                collapsedAt = Math.min(collapsedAt, level);
        });
    };
    document.addEventListener("click", function (event) {
        var toggle = closest(event.target, "[data-table-tree-toggle]");
        if (!toggle) return;
        event.preventDefault();
        var row = toggle.closest("tr"),
            body = row && row.parentElement;
        if (!row || !body) return;
        var expanded = row.getAttribute("data-expanded") !== "false";
        row.setAttribute("data-expanded", String(!expanded));
        toggle.setAttribute("aria-expanded", String(!expanded));
        recomputeTree(body);
    });

    // Column resize: the width must be inline and the table fixed-layout, or auto layout re-splits the width and the column snaps back.
    // LTR only; mirror the delta on dir="rtl" if an RTL caller ever needs resizing.
    /** @param {HTMLTableCellElement} th @returns {HTMLTableCellElement[]} */
    var siblings = function (th) {
        var row = /** @type {HTMLTableRowElement|null} */ (th.parentElement);
        return row ? Array.prototype.slice.call(row.cells) : [];
    };
    /** @param {HTMLTableCellElement} th */
    var pinColumns = function (th) {
        var table = th.closest("table");
        siblings(th).forEach(function (cell) {
            cell.style.width = cell.offsetWidth + "px";
        });
        if (table) table.style.tableLayout = "fixed";
    };
    /** @param {HTMLTableCellElement} th @param {number} width */
    var sizeColumn = function (th, width) {
        th.style.width = Math.max(48, width) + "px";
        var table = th.closest("table"),
            handle = th.querySelector(".table__column-resizer");
        if (table && th.parentElement)
            table.style.width =
                siblings(th).reduce(function (sum, cell) {
                    return sum + (parseFloat(cell.style.width) || cell.offsetWidth);
                }, 0) + "px";
        if (handle) handle.setAttribute("aria-valuenow", String(Math.round(th.offsetWidth)));
    };
    /** @param {EventTarget|null} target @returns {{ handle: HTMLElement, th: HTMLTableCellElement }|null} */
    var resizerOf = function (target) {
        var handle = closest(target, ".table__column-resizer"),
            th = handle && handle.closest("th");
        return handle && th ? { handle: handle, th: th } : null;
    };
    /** @type {{ handle: HTMLElement, th: HTMLTableCellElement, id: number, startX: number, startWidth: number }|null} */
    var resize = null;
    document.addEventListener("pointerdown", function (event) {
        var hit = resizerOf(event.target);
        if (!hit || resize) return;
        event.preventDefault();
        pinColumns(hit.th);
        resize = {
            handle: hit.handle,
            th: hit.th,
            id: event.pointerId,
            startX: event.clientX,
            startWidth: hit.th.offsetWidth,
        };
        hit.handle.dataset.resizing = "true";
        hit.handle.setPointerCapture && hit.handle.setPointerCapture(event.pointerId);
    });
    document.addEventListener("pointermove", function (event) {
        if (resize && resize.id === event.pointerId)
            sizeColumn(resize.th, resize.startWidth + (event.clientX - resize.startX));
    });
    /** @param {PointerEvent} event */
    var endResize = function (event) {
        if (!resize || resize.id !== event.pointerId) return;
        var handle = resize.handle;
        delete handle.dataset.resizing;
        handle.releasePointerCapture &&
            handle.hasPointerCapture &&
            handle.hasPointerCapture(event.pointerId) &&
            handle.releasePointerCapture(event.pointerId);
        resize = null;
    };
    document.addEventListener("pointerup", endResize);
    document.addEventListener("pointercancel", endResize);
    document.addEventListener("keydown", function (event) {
        var hit = resizerOf(event.target);
        if (!hit || (event.key !== "ArrowLeft" && event.key !== "ArrowRight")) return;
        event.preventDefault();
        pinColumns(hit.th);
        sizeColumn(hit.th, hit.th.offsetWidth + (event.key === "ArrowRight" ? 16 : -16));
    });
})(window, document);
