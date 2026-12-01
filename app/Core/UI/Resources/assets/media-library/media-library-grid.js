// @ts-check
/**
 * Media library file grid: infinite-scroll paging, grid/list layout, single or multiple selection, keyboard, skeletons and states.
 */
(function (global) {
    'use strict';

    var found = /** @type {FluteMediaRuntime|undefined} */ (global.__fluteMedia);

    if (!found || found.grid) return;
    var M = found;

    var t = M.t;
    var el = M.el;
    var BUSY_DELAY = 300;

    /** @param {FluteMediaGridContext} ctx @returns {FluteMediaGrid} */
    M.grid = function (ctx) {
        var state = ctx.state;
        var list = ctx.host;
        var sentinel = el('div', 'flute-mlib__sentinel');
        var busyTimer = 0;
        var seq = 0;
        var observer = new global.IntersectionObserver(function (entries) {
            if (entries.some(function (e) { return e.isIntersecting; })) more();
        }, { root: ctx.scroll, rootMargin: '400px 0px' });

        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-multiselectable', state.multiple ? 'true' : 'false');
        list.tabIndex = -1;

        function tiles() {
            return /** @type {HTMLElement[]} */ (Array.prototype.slice.call(list.querySelectorAll('[data-name]')));
        }

        /** @param {string} name */
        function tileOf(name) {
            return tiles().filter(function (n) { return n.getAttribute('data-name') === name; })[0] || null;
        }

        /** @param {FluteMediaItem} item */
        function meta(item) {
            return [String(item.ext || '').toUpperCase(), M.fmt.dims(item), M.fmt.size(item.size)]
                .filter(Boolean)
                .join(' · ');
        }

        /** @param {HTMLElement} node @param {FluteMediaItem} item */
        function paint(node, item) {
            var img = /** @type {HTMLImageElement} */ (node.querySelector('img'));
            img.src = item.thumb || item.url;
            img.alt = item.alt || '';
            /** @type {Element} */ (node.querySelector('.flute-mlib__name')).textContent = item.title || item.name;
            /** @type {Element} */ (node.querySelector('.flute-mlib__meta')).textContent = meta(item);
            node.title = item.title ? item.title + ' — ' + item.name : item.name;
            node.setAttribute('aria-label', item.title || item.name);
        }

        /** @param {FluteMediaItem} item */
        function tile(item) {
            var node = el('div', 'flute-mlib__tile');
            node.setAttribute('role', 'option');
            node.setAttribute('data-name', item.name);
            node.tabIndex = -1;
            node.draggable = true;
            var thumb = el('span', 'flute-mlib__thumb');
            var img = /** @type {HTMLImageElement} */ (el('img'));
            img.loading = 'lazy';
            img.decoding = 'async';
            img.draggable = false;
            thumb.appendChild(img);
            node.appendChild(thumb);
            node.appendChild(el('span', 'flute-mlib__check'));
            var cap = el('span', 'flute-mlib__cap');
            cap.appendChild(el('span', 'flute-mlib__name'));
            cap.appendChild(el('span', 'flute-mlib__meta'));
            node.appendChild(cap);
            paint(node, item);
            mark(node);
            return node;
        }

        /** @param {HTMLElement} node */
        function mark(node) {
            var name = node.getAttribute('data-name') || '';
            node.setAttribute('aria-selected', state.selected.has(name) ? 'true' : 'false');
            node.classList.toggle('is-active', state.active === name && state.multiple);
        }

        function markAll() {
            tiles().forEach(mark);
        }

        function clearBusy() {
            global.clearTimeout(busyTimer);
            list.querySelectorAll('.flute-mlib__skeleton').forEach(function (n) { n.remove(); });
        }

        function skeletons() {
            for (var i = 0; i < 12; i++) {
                var s = el('div', 'flute-mlib__tile flute-mlib__skeleton');
                s.setAttribute('aria-hidden', 'true');
                s.appendChild(el('span', 'flute-mlib__thumb'));
                s.appendChild(el('span', 'flute-mlib__name'));
                list.appendChild(s);
            }
        }

        /**
         * @param {'empty'|'filtered'|'error'} kind
         * @param {string} [message]
         */
        function stateBlock(kind, message) {
            var box = el('div', 'flute-mlib__state');
            box.setAttribute('data-state', kind);
            box.appendChild(M.icon(kind === 'error' ? 'error' : 'image'));
            var title = kind === 'empty' ? t(state.folder ? 'empty_folder' : 'empty_title') : kind === 'filtered' ? t('empty_filtered') : t('load_failed');
            box.appendChild(el('p', 'flute-mlib__state-title', title));
            if (kind === 'empty') box.appendChild(el('p', 'flute-mlib__state-text', t('empty_text')));
            if (kind === 'error' && message) box.appendChild(el('p', 'flute-mlib__state-text', message));
            var action = kind === 'empty'
                ? M.button(t('upload'), { icon: 'upload', cls: 'flute-mlib__btn--primary' })
                : M.button(kind === 'filtered' ? t('reset_filters') : t('retry'));
            action.addEventListener('click', function () {
                if (kind === 'empty') ctx.onUpload();
                else if (kind === 'filtered') ctx.onResetFilters();
                else load(true);
            });
            box.appendChild(action);
            list.appendChild(box);
        }

        function dropState() {
            var s = list.querySelector('.flute-mlib__state');
            if (s) s.remove();
        }

        function filtered() {
            var f = state.filters;
            return f.q !== '' || f.type !== 'all' || f.usage !== 'all';
        }

        /** @param {boolean} reset */
        function load(reset) {
            var my = ++seq;
            observer.unobserve(sentinel);
            if (reset) {
                state.page = 1;
                list.replaceChildren();
                clearBusy();
                busyTimer = global.setTimeout(skeletons, BUSY_DELAY);
            }
            state.loading = true;

            return M.api
                .list({
                    q: state.filters.q,
                    type: state.filters.type === 'all' ? '' : state.filters.type,
                    sort: state.filters.sort === 'new' ? '' : state.filters.sort,
                    usage: state.filters.usage === 'all' ? '' : state.filters.usage,
                    accept: state.accept.join(','),
                    page: state.page,
                }, state.folder)
                .then(function (data) {
                    if (my !== seq) return;
                    clearBusy();
                    state.loading = false;
                    state.pages = data.pages || 1;
                    ctx.onTotal(typeof data.total === 'number' ? data.total : 0);
                    (data.items || []).forEach(function (item) {
                        state.items.set(item.name, item);
                        if (state.selected.has(item.name)) state.selected.set(item.name, item);
                        if (!tileOf(item.name)) list.insertBefore(tile(item), sentinel.parentNode === list ? sentinel : null);
                    });
                    if (!tiles().length && !list.querySelector('[data-upload]')) {
                        stateBlock(filtered() ? 'filtered' : 'empty');
                    }
                    list.appendChild(sentinel);
                    if (state.page < state.pages) observer.observe(sentinel);
                    rovingStart();
                })
                .catch(function (err) {
                    if (my !== seq) return;
                    clearBusy();
                    state.loading = false;
                    if (!tiles().length) stateBlock('error', err && err.message);
                    else ctx.onChange();
                });
        }

        function more() {
            if (state.loading || state.page >= state.pages) return;
            state.page += 1;
            load(false);
        }

        /** Keep one tabbable tile (roving tabindex). */
        function rovingStart() {
            var all = tiles();
            if (!all.length || all.some(function (n) { return n.tabIndex === 0; })) return;
            ((state.active && tileOf(state.active)) || all[0]).tabIndex = 0;
        }

        /** @param {HTMLElement} node @param {boolean} focus */
        function rove(node, focus) {
            tiles().forEach(function (n) { n.tabIndex = n === node ? 0 : -1; });
            if (focus) {
                node.focus({ preventScroll: true });
                node.scrollIntoView({ block: 'nearest' });
            }
        }

        /**
         * @param {string} name
         * @param {'toggle'|'only'} mode
         */
        function select(name, mode) {
            var item = state.items.get(name);
            if (!item) return;
            if (!state.multiple || mode === 'only') {
                if (state.multiple && state.selected.has(name) && state.selected.size === 1) {
                    // A second click on the lone selection keeps it (no accidental empty).
                } else {
                    state.selected.clear();
                    state.selected.set(name, item);
                }
            } else if (state.selected.has(name)) {
                state.selected.delete(name);
            } else {
                state.selected.set(name, item);
            }
            state.active = name;
            markAll();
            ctx.onActive(item);
            ctx.onChange();
        }

        function columns() {
            var all = tiles();
            if (all.length < 2) return 1;
            var top = all[0].offsetTop;
            var n = 0;
            while (n < all.length && all[n].offsetTop === top) n++;
            return Math.max(1, n);
        }

        list.addEventListener('click', function (e) {
            var node = e.target instanceof Element ? e.target.closest('[data-name]') : null;
            if (!(node instanceof HTMLElement) || node.hasAttribute('data-upload')) return;
            var name = node.getAttribute('data-name') || '';
            select(name, 'toggle');
            rove(node, false);
        });

        list.addEventListener('dragstart', function (e) {
            var node = e.target instanceof Element ? e.target.closest('[data-name]') : null;
            if (node) ctx.onDrag(e, node.getAttribute('data-name') || '');
        });

        list.addEventListener('dblclick', function (e) {
            var node = e.target instanceof Element ? e.target.closest('[data-name]') : null;
            if (!(node instanceof HTMLElement) || node.hasAttribute('data-upload')) return;
            var name = node.getAttribute('data-name') || '';
            if (!state.selected.has(name)) select(name, 'toggle');
            ctx.onPick();
        });

        list.addEventListener('keydown', function (e) {
            var node = e.target instanceof HTMLElement ? e.target.closest('[data-name]') : null;
            if (!(node instanceof HTMLElement)) return;
            var all = tiles();
            var i = all.indexOf(node);
            var step = /** @type {Record<string, number>} */ ({
                ArrowRight: 1,
                ArrowLeft: -1,
                ArrowDown: state.view === 'list' ? 1 : columns(),
                ArrowUp: state.view === 'list' ? -1 : -columns(),
            })[e.key];
            var next = null;

            if (step) next = all[Math.min(all.length - 1, Math.max(0, i + step))];
            else if (e.key === 'Home') next = all[0];
            else if (e.key === 'End') next = all[all.length - 1];

            if (next) {
                e.preventDefault();
                rove(next, true);
                if (!state.multiple) select(next.getAttribute('data-name') || '', 'only');
                else state.active = next.getAttribute('data-name');
                if (all.indexOf(next) > all.length - 6) more();
                return;
            }

            var name = node.getAttribute('data-name') || '';
            if (e.key === ' ') {
                e.preventDefault();
                select(name, 'toggle');
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (!state.selected.has(name)) select(name, 'toggle');
                ctx.onPick();
            }
        });

        return {
            load: load,
            select: select,
            markAll: markAll,
            tile: tile,
            tileOf: tileOf,
            dropState: dropState,
            filtered: filtered,
            /** Put a finished upload at the top (or in place of its placeholder). */
            insert: function (item, placeholder) {
                state.items.set(item.name, item);
                dropState();
                var node = tileOf(item.name) || tile(item);
                paint(node, item);
                if (placeholder && placeholder.parentNode === list) list.replaceChild(node, placeholder);
                else if (!node.parentNode) list.insertBefore(node, list.firstChild);
                return node;
            },
            update: function (item) {
                state.items.set(item.name, item);
                if (state.selected.has(item.name)) state.selected.set(item.name, item);
                var node = tileOf(item.name);
                if (node) paint(node, item);
            },
            remove: function (name) {
                var node = tileOf(name);
                state.items.delete(name);
                state.selected.delete(name);
                if (state.active === name) state.active = null;
                if (node) node.remove();
                if (!tiles().length) stateBlock(filtered() ? 'filtered' : 'empty');
                ctx.onChange();
            },
            focus: function () {
                var first = tiles().filter(function (n) { return n.tabIndex === 0; })[0] || tiles()[0];
                if (first) first.focus({ preventScroll: true });
            },
            destroy: function () {
                observer.disconnect();
                global.clearTimeout(busyTimer);
                seq++;
            },
        };
    };
})(window);
