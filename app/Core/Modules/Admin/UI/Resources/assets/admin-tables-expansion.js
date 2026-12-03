// @ts-check
/** Admin tables runtime: inline row expansion (a [data-flute-expand] row opens its detail panel under itself). */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAdminTables) {
        return;
    }

    var ns = (global.__fluteAdminTables = global.__fluteAdminTables || /** @type {FluteAdminTablesNs} */ ({}));

    /** Inline row detail: a [data-flute-expand] row opens a panel under itself, filled once; the spinner sits inside that panel. */
    /** @param {Element} opener */
    function expansionOf(opener) {
        var next = opener.nextElementSibling;
        return next && next.hasAttribute && next.hasAttribute('data-flute-expansion') ? next : null;
    }

    /** Animation wrapper (0fr -> 1fr grid row) around the content slot: a <tr> cannot be height-transitioned directly. */
    /** @param {Element} opener */
    function buildExpansion(opener) {
        var inner = doc.createElement('div');
        inner.className = 'flute-expansion__inner';
        var content = doc.createElement('div');
        content.className = 'flute-expansion__content';
        inner.appendChild(content);

        var host;
        if (opener.tagName === 'TR') {
            host = doc.createElement('tr');
            host.className = 'flute-table__expansion';
            var cell = doc.createElement('td');
            cell.className = 'flute-table__expansion-cell';
            cell.setAttribute('colspan', String(opener.children.length || 1));
            cell.appendChild(inner);
            host.appendChild(cell);
        } else {
            host = doc.createElement('div');
            host.className = 'flute-expansion';
            host.appendChild(inner);
        }

        host.setAttribute('data-flute-expansion', '');
        /** @type {ParentNode} */ (opener.parentNode).insertBefore(host, opener.nextSibling);

        return content;
    }

    /** The row carries the state for CSS, its chevron button for assistive tech. */
    /** @param {Element} opener @param {boolean} open */
    function markExpanded(opener, open) {
        opener.setAttribute('aria-expanded', open ? 'true' : 'false');
        opener.classList.toggle('is-expanded', open);
        var toggle = opener.querySelector('[data-flute-expand-toggle]');
        if (toggle) {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    /** @param {Element} host */
    function openExpansion(host) {
        global.requestAnimationFrame(function () {
            host.classList.add('is-expansion-open');
        });
    }

    /** @param {Element} host @param {Element} opener */
    function closeExpansion(host, opener) {
        host.classList.remove('is-expansion-open');
        markExpanded(opener, false);

        var done = false;
        var drop = function () {
            if (done) return;
            done = true;
            host.remove();
        };

        host.addEventListener('transitionend', drop, { once: true });
        global.setTimeout(drop, 320);
    }

    function expansionSpinner() {
        var box = doc.createElement('div');
        box.className = 'flute-expansion__loading';
        box.innerHTML = '<span class="flute-expansion__spinner" aria-hidden="true"></span>';
        return box;
    }

    /** @param {Element} opener */
    function toggleRowExpansion(opener) {
        var existing = expansionOf(opener);

        if (existing) {
            closeExpansion(existing, opener);
            return;
        }

        var surfaceId = opener.getAttribute('data-flute-expand');
        var rowId = opener.getAttribute('data-row-id');
        if (!surfaceId) {
            return;
        }

        var slot = buildExpansion(opener);
        slot.appendChild(expansionSpinner());
        markExpanded(opener, true);
        openExpansion(/** @type {Element} */ (expansionOf(opener)));

        var url = ns.base('/admin/ui/surface') + '?_surface=' + encodeURIComponent(surfaceId);
        if (rowId != null) {
            url += '&id=' + encodeURIComponent(rowId);
        }

        return ns.fetchWithTimeout(url, { credentials: 'same-origin', headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                return r.ok ? r.text() : null;
            })
            .then(function (html) {
                if (!slot.isConnected) {
                    return;
                }
                if (html == null) {
                    slot.textContent = '';
                    ns.toastError(ns.l10n('load_failed', 'Failed to load data. Please try again.'));
                    return;
                }
                var tpl = doc.createElement('template');
                tpl.innerHTML = String(html).trim();
                slot.textContent = '';
                slot.appendChild(tpl.content);
                ns.enhance(slot);
            })
            .catch(function () {
                if (slot.isConnected) {
                    slot.textContent = '';
                }
                ns.toastError(ns.l10n('load_failed', 'Failed to load data. Please try again.'));
            });
    }

    ns.toggleRowExpansion = toggleRowExpansion;
})(window);
