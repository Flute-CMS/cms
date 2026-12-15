// @ts-check
/**
 * Flute AI tool result rendered as UI: table, chart, stat tiles, actions.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIWidgets) {
        return;
    }

    /**
     * @param {{
     *   T: NonNullable<Window['FluteAIL10n']>,
     *   clear(el: Element): void,
     *   chartHolder(w: FluteAIWidget, card: HTMLElement): Node,
     *   act?: (prompt: string) => void,
     * }} deps
     */
    function create(deps) {
        var T = deps.T;
        var clear = deps.clear;
        var chartHolder = deps.chartHolder;

        /** A tool result as UI. The payload carries database content: strings land via textContent (a cell with a markdown link keeps only its links, through the inline renderer) and every href is re-checked here. */
        /** @param {FluteAIWidget} w */
        function widgetNode(w) {
            var card = doc.createElement('div');
            card.className = 'flute-ai-widget flute-ai-widget--' + (w.type || 'table');

            if (w.title) {
                var head = doc.createElement('div');
                head.className = 'flute-ai-widget-head';
                var title = doc.createElement('span');
                title.className = 'flute-ai-widget-title';
                title.textContent = w.title;
                head.appendChild(title);
                if (w.type === 'table' && w.rows) {
                    var count = doc.createElement('span');
                    count.className = 'flute-ai-widget-count';
                    count.textContent = w.total
                        ? (T.widgetOf || ':n of :total').replace(':n', String(w.rows.length)).replace(':total', String(w.total))
                        : String(w.rows.length);
                    head.appendChild(count);
                }
                card.appendChild(head);
            }

            if (w.type === 'table') { card.appendChild(tableNode(w, card)); }
            else if (w.type === 'chart') { card.appendChild(chartHolder(w, card)); }
            else if (w.type === 'stats') { card.appendChild(tilesNode(w)); }

            if (w.actions && w.actions.length) { card.appendChild(actionsNode(w.actions)); }
            return card;
        }

        /** @param {unknown} href */
        function safeHref(href) {
            if (typeof href !== 'string' || href.charAt(0) !== '/') { return null; }
            // Resolved as the browser will: "/\t/evil.example" loses its tab and leaves the site.
            try {
                var url = new URL(href, global.location.href);
                return url.origin === global.location.origin ? url.href : null;
            } catch (e) {
                return null;
            }
        }

        var MD_LINK = /\[[^\]\n]+\]\([^)\s]+\)/;
        var MD_LINKS = /\[([^\]\n]+)\]\([^)\s]+\)/g;

        /**
         * @param {FluteAIWidget} w
         * @param {HTMLElement} card
         */
        function tableNode(w, card) {
            var wrap = doc.createElement('div');
            wrap.className = 'flute-ai-widget-scroll';
            var table = doc.createElement('table');
            var thead = doc.createElement('thead');
            var hrow = doc.createElement('tr');
            var tbody = doc.createElement('tbody');
            var cols = w.columns || [];
            var all = (w.rows || []).slice();
            var rows = all;
            /** @type {{ key: string|null, dir: number }} */
            var sort = { key: null, dir: 1 };
            // Full height, no inner scroll: 50 rows at once, the rest behind
            // "Show all N" — a scroll box inside a scrolling chat hid rows under
            // its sticky header.
            var LIMIT = 50;
            var expanded = false;
            var more = doc.createElement('button');
            more.type = 'button';
            more.className = 'flute-ai-widget-more';
            more.hidden = true;
            more.addEventListener('click', function () { expanded = true; fill(); });

            // Past a screenful, scanning beats scrolling: one box filters every
            // column at once, and the count in the header follows it.
            if (card && all.length > 8) {
                var filter = doc.createElement('input');
                filter.type = 'search';
                filter.className = 'flute-ai-widget-filter';
                filter.placeholder = T.widgetFilter || '';
                filter.addEventListener('input', function () {
                    var needle = filter.value.trim().toLowerCase();
                    rows = needle === '' ? all : all.filter(function (row) {
                        return cols.some(function (col) {
                            return String(row[col.key] || '').toLowerCase().indexOf(needle) >= 0;
                        });
                    });
                    fill();
                    var count = card.querySelector('.flute-ai-widget-count');
                    if (count) {
                        count.textContent = needle === '' && !w.total
                            ? String(all.length)
                            : (T.widgetOf || ':n of :total')
                                .replace(':n', String(rows.length))
                                .replace(':total', String(w.total || all.length));
                    }
                });
                var head = card.querySelector('.flute-ai-widget-head');
                if (head) { head.appendChild(filter); } else { card.appendChild(filter); }
            }

            cols.forEach(function (col) {
                var th = doc.createElement('th');
                th.textContent = col.label || col.key;
                th.className = col.align === 'right' ? 'is-right' : '';
                th.setAttribute('role', 'button');
                th.tabIndex = 0;
                function apply() {
                    sort.dir = sort.key === col.key ? -sort.dir : 1;
                    sort.key = col.key;
                    // Numbers sort as numbers: "10" before "9" is a bug the
                    // admin reads as broken data, not as string ordering.
                    rows.sort(function (a, b) {
                        var x = a[col.key] || '';
                        var y = b[col.key] || '';
                        var nx = parseFloat(x);
                        var ny = parseFloat(y);
                        var same = !isNaN(nx) && !isNaN(ny) && String(nx) === String(x).trim() && String(ny) === String(y).trim();
                        return (same ? (nx - ny) : String(x).localeCompare(String(y), undefined, { numeric: true })) * sort.dir;
                    });
                    thead.querySelectorAll('th').forEach(function (el) { el.removeAttribute('data-sort'); });
                    th.setAttribute('data-sort', sort.dir > 0 ? 'asc' : 'desc');
                    fill();
                }
                th.addEventListener('click', apply);
                th.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); apply(); }
                });
                hrow.appendChild(th);
            });

            function fill() {
                clear(tbody);
                var shown = expanded ? rows : rows.slice(0, LIMIT);
                more.hidden = shown.length === rows.length;
                more.textContent = (T.widgetAll || 'Show all :n').replace(':n', String(rows.length));
                shown.forEach(function (row) {
                    var tr = doc.createElement('tr');
                    cols.forEach(function (col, index) {
                        var td = doc.createElement('td');
                        if (col.align === 'right') { td.className = 'is-right'; }
                        var link = index === 0 ? safeHref(row._link) : null;
                        if (link) {
                            var a = doc.createElement('a');
                            a.href = link;
                            a.textContent = String(row[col.key] || '').replace(MD_LINKS, '$1');
                            td.appendChild(a);
                        } else if (MD_LINK.test(String(row[col.key] || '')) && global.FluteAIMarkdown) {
                            td.classList.add('flute-ai-md');
                            // A cell holds what players typed: markup in it stays text, and a link leads only within the admin.
                            td.insertAdjacentHTML('beforeend', global.FluteAIMarkdown.inline(String(row[col.key]).replace(/</g, '&lt;')));
                            td.querySelectorAll('a').forEach(function (/** @type {Element} */ link) {
                                var to = safeHref(link.getAttribute('href'));
                                if (to) { link.setAttribute('href', to); } else { link.replaceWith(doc.createTextNode(link.textContent || '')); }
                            });
                            if (global.FluteAIRefs) { global.FluteAIRefs.hydrate(td); }
                        } else {
                            td.textContent = row[col.key] || '';
                        }
                        // A long cell wraps; its whole text stays one hover away.
                        if ((td.textContent || '').length > 60) { td.title = td.textContent || ''; }
                        tr.appendChild(td);
                    });
                    tbody.appendChild(tr);
                });
            }

            thead.appendChild(hrow);
            table.appendChild(thead);
            table.appendChild(tbody);
            fill();
            wrap.appendChild(table);
            var box = doc.createElement('div');
            box.appendChild(wrap);
            box.appendChild(more);
            return box;
        }

        /** @param {FluteAIWidget} w */
        function tilesNode(w) {
            var grid = doc.createElement('div');
            grid.className = 'flute-ai-widget-tiles';
            (w.tiles || []).forEach(function (tile) {
                var box = doc.createElement('div');
                box.className = 'flute-ai-widget-tile';
                if (tile.tone) { box.dataset.tone = tile.tone; }
                box.insertAdjacentHTML('beforeend', '<b></b><span></span><small></small>');
                /** @type {HTMLElement} */ (box.querySelector('b')).textContent = tile.value;
                /** @type {HTMLElement} */ (box.querySelector('span')).textContent = tile.label;
                var hint = /** @type {HTMLElement} */ (box.querySelector('small'));
                hint.textContent = tile.hint || '';
                hint.hidden = !tile.hint;
                grid.appendChild(box);
            });
            return grid;
        }

        /** Buttons: a link goes to a panel page; a prompt goes to the composer, never sent unseen; a surface opens the panel's own modal for that record. */
        /** @param {FluteAIWidgetAction[]} actions */
        function actionsNode(actions) {
            var row = doc.createElement('div');
            row.className = 'flute-ai-widget-actions';
            actions.forEach(function (action) {
                var href = !action.surface && safeHref(action.href);
                var btn = doc.createElement(href ? 'a' : 'button');
                btn.className = 'flute-ai-widget-action';
                btn.textContent = action.label;
                if (href) {
                    /** @type {HTMLAnchorElement} */ (btn).href = href;
                } else if (action.surface) {
                    /** @type {HTMLButtonElement} */ (btn).type = 'button';
                    btn.classList.add('is-surface');
                    btn.addEventListener('click', function () { openSurface(action); });
                } else {
                    /** @type {HTMLButtonElement} */ (btn).type = 'button';
                    btn.addEventListener('click', function () {
                        // A prompt action always carries its prompt.
                        if (typeof deps.act === 'function') { deps.act(/** @type {string} */ (action.prompt)); }
                    });
                }
                row.appendChild(btn);
            });
            return row;
        }

        /* The admin shell owns the overlay (admin-tables-*.js) and fetches
           /admin/ui/surface itself; the event is the documented fallback. */
        /** @param {FluteAIWidgetAction} action */
        function openSurface(action) {
            /** @type {FluteAdminSurfacePayload} */
            var payload = { id: action.surface, type: 'modal' };
            var params = action.params || {};
            Object.keys(params).forEach(function (key) {
                if (key !== 'id' && key !== 'type' && key !== 'url') { payload[key] = params[key]; }
            });
            if (action.params && action.params.id != null) { payload.record = action.params.id; }

            var tables = /** @type {{ openAdminSurface?: (payload: FluteAdminSurfacePayload) => unknown }|undefined} */ (global.FluteAdminTables);
            if (tables && typeof tables.openAdminSurface === 'function') {
                tables.openAdminSurface(payload);
                return;
            }
            doc.body.dispatchEvent(new CustomEvent('flute:surface.open', { detail: payload, bubbles: true }));
        }

        return {
            widgetNode: widgetNode,
        };
    }

    global.FluteAIWidgets = { create: create };
})(window);
