// @ts-check
/**
 * The one icon picker (window.FluteIconPicker) for admin icon fields, Studio and `<x-icon-field>` on the site.
 *
 *   FluteIconPicker.pick({ current, package: 'sl.linear', packs, lockStyle, title, sample, host })
 *     → Promise<{ path, svg, label } | null>   ({ path: '' } = the icon was removed)
 *
 * Strings, URLs and chrome glyphs come from `ui::partials.icon-picker`.
 */
(function (global) {
    'use strict';

    var doc = global.document;
    var found = global.__fluteIcons;

    if (!doc || !found || global.FluteIconPicker) return;

    var ns = /** @type {FluteIconsNs} */ (found);

    var el = ns.el;
    var t = ns.t;

    /** @param {string} label @param {string} [cls] */
    function button(label, cls) {
        var b = /** @type {HTMLButtonElement} */ (el('button', 'flute-ip__btn' + (cls ? ' ' + cls : ''), label));
        b.type = 'button';
        return b;
    }

    function hostClass() {
        return doc.documentElement.classList.contains('studio-shell') ? 'studio-chrome' : 'flute-ui';
    }

    /**
     * @param {FluteIconPickOptions} [options]
     * @returns {Promise<{path: string, svg: string, label: string} | null>}
     */
    function pick(options) {
        var o = options || {};
        var opener = doc.activeElement instanceof HTMLElement ? doc.activeElement : null;
        var pkgOpt = String(o.package || 'sl.linear').split('.');
        var current = String(o.current || '');
        var curParts = current.split('.');
        var state = {
            pack: current ? curParts[0] : pkgOpt[0],
            style: current ? (curParts.length > 2 ? curParts[1] : '') : (o.style || pkgOpt[1] || ''),
            query: '',
            selected: /** @type {FluteIconItem | null} */ (null),
        };
        const allowed = Array.isArray(o.packs) && o.packs.length ? o.packs : null;
        if (allowed && allowed.indexOf(state.pack) < 0) {
            state.pack = allowed[0];
            state.style = o.style || pkgOpt[1] || '';
        }

        return new Promise(function (resolve) {
            var settled = false;
            var dialog = /** @type {HTMLDialogElement} */ (el('dialog', 'flute-ip ' + (o.host || hostClass())));
            var shell = doc.querySelector('.flute-shell[data-theme]');
            if (shell) dialog.setAttribute('data-theme', shell.getAttribute('data-theme') || '');
            dialog.setAttribute('aria-labelledby', 'flute-ip-title');
            var panel = el('div', 'flute-ip__panel');
            dialog.appendChild(panel);

            var head = el('header', 'flute-ip__head');
            var title = el('h2', 'flute-ip__title', o.title || t('title'));
            title.id = 'flute-ip-title';
            var count = el('span', 'flute-ip__count');
            count.setAttribute('aria-live', 'polite');
            var close = button('✕', 'flute-ip__btn--ghost flute-ip__x');
            close.setAttribute('aria-label', t('close'));
            head.append(title, count, close);

            var bar = el('div', 'flute-ip__bar');
            var search = el('label', 'flute-ip__search');
            var q = /** @type {HTMLInputElement} */ (el('input', 'flute-ip__input'));
            q.type = 'search';
            q.placeholder = t('search');
            q.setAttribute('aria-label', t('search'));
            q.autocomplete = 'off';
            search.append(ns.glyph('search'), q);
            var filtersBtn = button(t('filters'), 'flute-ip__btn--ghost flute-ip__filters-btn');
            filtersBtn.setAttribute('aria-expanded', 'false');
            filtersBtn.prepend(ns.glyph('filter'));
            var filters = el('div', 'flute-ip__filters');
            var packWrap = el('label', 'flute-ip__select');
            var packSel = /** @type {HTMLSelectElement} */ (el('select', 'flute-ip__select-input'));
            packSel.setAttribute('aria-label', t('pack_label'));
            packWrap.append(packSel, ns.glyph('chevron'));
            var styles = el('div', 'flute-ip__seg');
            styles.setAttribute('role', 'radiogroup');
            styles.setAttribute('aria-label', t('style_label'));
            filters.append(packWrap, styles);
            bar.append(search, filtersBtn, filters);

            var main = el('div', 'flute-ip__main');
            var gridBox = el('div', 'flute-ip__gridbox');
            var scroller = el('div', 'flute-ip__grid');
            scroller.setAttribute('aria-label', t('title'));
            var status = el('div', 'flute-ip__state');
            status.hidden = true;
            gridBox.append(scroller, status);
            var preview = ns.preview({ sample: o.sample });
            main.append(gridBox, preview.el);

            var foot = el('footer', 'flute-ip__foot');
            var keys = el('div', 'flute-ip__keys');
            [['↑↓←→', 'keys_move'], ['↵', 'keys_pick'], ['Esc', 'keys_close']].forEach(function (k) {
                keys.append(el('kbd', 'flute-ip__kbd', k[0]), el('span', '', t(k[1])));
            });
            var actions = el('div', 'flute-ip__actions');
            var remove = button(t('remove'), 'flute-ip__btn--ghost flute-ip__remove');
            remove.hidden = !current || o.removable === false;
            var cancel = button(t('cancel'), 'flute-ip__btn--ghost');
            var choose = button(t('choose'), 'flute-ip__btn--primary');
            choose.disabled = true;
            actions.append(remove, cancel, choose);
            foot.append(keys, actions);

            panel.append(head, bar, main, foot);

            var grid = ns.grid(scroller, {
                onActive: select,
                onPick: function (item) { finish(item); },
                onEscapeUp: function () { q.focus(); },
                onType: function () { q.focus(); },
            });

            /** @param {FluteIconItem | null} item */
            function select(item) {
                state.selected = item;
                preview.show(item);
                choose.disabled = !item;
            }

            /** @param {FluteIconIndex} index */
            function allowedPacks(index) {
                return allowed ? index.packs.filter(function (p) { return allowed.indexOf(p.prefix) >= 0; }) : index.packs;
            }

            /** @param {FluteIconIndex} index */
            function fillPackSelect(index) {
                packSel.replaceChildren();
                var list = allowedPacks(index);
                if (list.length > 1) {
                    var all = /** @type {HTMLOptionElement} */ (el('option', '', t('all_packs')));
                    all.value = '';
                    packSel.appendChild(all);
                }
                list.forEach(function (p) {
                    var opt = /** @type {HTMLOptionElement} */ (el('option', '', p.name));
                    opt.value = p.prefix;
                    packSel.appendChild(opt);
                });
                packSel.value = state.pack;
                packWrap.hidden = list.length < 2;
            }

            function fillStyles() {
                styles.replaceChildren();
                var pack = state.pack ? ns.pack(state.pack) : null;
                var order = ns.styleOrder || [];
                var rank = /** @param {string} s */ function (s) { var i = order.indexOf(s); return i < 0 ? order.length : i; };
                var list = pack && !o.lockStyle ? pack.styles.slice().sort(function (a, b) { return rank(a) - rank(b); }) : [];
                if (pack && pack.styles.length && pack.styles.indexOf(state.style) < 0) state.style = ns.defaultStyle(pack);
                if (!pack) state.style = '';
                styles.hidden = list.length < 2;
                list.forEach(function (s) {
                    var b = /** @type {HTMLButtonElement} */ (el('button', 'flute-ip__seg-btn', ns.styleLabel(/** @type {FluteIconPack} */ (pack).prefix, s)));
                    b.type = 'button';
                    b.setAttribute('role', 'radio');
                    b.setAttribute('aria-checked', s === state.style ? 'true' : 'false');
                    b.addEventListener('click', function () {
                        state.style = s;
                        fillStyles();
                        render();
                    });
                    styles.appendChild(b);
                });
                filters.hidden = packWrap.hidden && styles.hidden;
                filtersBtn.hidden = filters.hidden;
            }

            /** @param {string} kind @param {(box: HTMLElement) => void} [build] */
            function showState(kind, build) {
                status.hidden = !kind;
                status.className = 'flute-ip__state' + (kind ? ' is-' + kind : '');
                status.replaceChildren();
                scroller.hidden = !!kind && kind !== 'loading';
                if (build) build(status);
            }

            function render() {
                return ns.load().then(function (index) {
                    var list = allowedPacks(index);
                    var query = state.query;
                    /** @type {FluteIconSection[]} */
                    var sections = [];
                    if (query) {
                        var scope = state.pack
                            ? ns.list(state.pack, state.style)
                            : list.reduce(function (acc, p) { return acc.concat(ns.canonical(p.prefix)); }, /** @type {FluteIconItem[]} */ ([]));
                        var found = ns.search(query, scope);
                        count.textContent = ns.count(found.length, 'found');
                        if (!found.length) {
                            grid.set([]);
                            showState('empty', emptyState);
                            return;
                        }
                        sections.push({ items: found });
                    } else {
                        var own = /** @param {FluteIconItem} it */ function (it) { return !allowed || allowed.indexOf(it.prefix) >= 0; };
                        if (current) sections.push({ title: t('section_current'), items: [ns.itemFor(current)] });
                        var recent = /** @type {FluteIconItem[]} */ (ns.recent().filter(function (k) { return k !== current; }).map(ns.item).filter(function (it) { return it && own(it); }));
                        if (recent.length) sections.push({ title: t('section_recent'), items: recent });
                        var base = ns.pack(state.pack) || ns.pack(pkgOpt[0]) || list[0];
                        var baseStyle = state.pack ? state.style : (base && base.prefix === pkgOpt[0] && pkgOpt[1]) || ns.defaultStyle(base);
                        if (base) sections.push({ title: t('section_popular'), items: ns.popularIn(base.prefix, baseStyle, !allowed) });
                        var total = 0;
                        /** @type {FluteIconPack[]} */ (state.pack ? [ns.pack(state.pack)] : list).forEach(function (p) {
                            var items = state.pack ? ns.list(p.prefix, state.style) : ns.canonical(p.prefix);
                            total += items.length;
                            var styleNote = state.pack && state.style ? ns.styleLabel(p.prefix, state.style) : '';
                            sections.push({ title: p.name, note: styleNote || ns.count(items.length), items: items });
                        });
                        count.textContent = ns.count(total);
                    }
                    showState('');
                    grid.set(sections, state.selected ? state.selected.key : current);
                }, function () {
                    count.textContent = '';
                    showState('error', function (box) {
                        box.append(el('p', 'flute-ip__state-title', t('error')));
                        var retry = button(t('retry'), 'flute-ip__btn--ghost');
                        retry.addEventListener('click', start);
                        box.appendChild(retry);
                    });
                });
            }

            /** @param {HTMLElement} box */
            function emptyState(box) {
                box.append(el('p', 'flute-ip__state-title', t('empty_title', { query: state.query })));
                box.append(el('p', 'flute-ip__state-text', t('empty_hint')));
                var row = el('div', 'flute-ip__state-actions');
                var word = ns.suggest(state.query);
                if (word) {
                    var s = button(t('empty_suggest', { word: word }), 'flute-ip__btn--ghost');
                    s.addEventListener('click', function () { q.value = word; state.query = word; render(); });
                    row.appendChild(s);
                }
                if (state.pack && packSel.options.length > 1) {
                    var all = button(t('empty_all'), 'flute-ip__btn--ghost');
                    all.addEventListener('click', function () { setPack(''); });
                    row.appendChild(all);
                }
                if (row.children.length) box.appendChild(row);
            }

            /** @param {string} prefix */
            function setPack(prefix) {
                state.pack = prefix;
                packSel.value = prefix;
                state.style = prefix === pkgOpt[0] ? pkgOpt[1] || '' : '';
                fillStyles();
                render();
            }

            function start() {
                // Filters appear once the index says what packs and styles exist.
                filters.hidden = true;
                filtersBtn.hidden = true;
                select(current ? ns.itemFor(current) : null);
                showState('loading', function (box) {
                    for (var i = 0; i < 40; i++) box.appendChild(el('span', 'flute-ip__skeleton'));
                });
                ns.load().then(function (index) {
                    fillPackSelect(index);
                    fillStyles();
                    if (current) select(ns.itemFor(current));
                    return render();
                }, function () { render(); });
            }

            /** @param {FluteIconItem | null | ''} item */
            function finish(item) {
                if (settled) return;
                settled = true;
                var done = /** @param {{path: string, svg: string, label: string} | null} value */ function (value) {
                    grid.destroy();
                    preview.destroy();
                    if (dialog.open) dialog.close();
                    dialog.remove();
                    if (opener && opener.isConnected) opener.focus({ preventScroll: true });
                    resolve(value);
                };
                if (item === null) return done(null);
                if (item === '') return done({ path: '', svg: '', label: '' });
                ns.remember(item.key);
                ns.svgFor(item.key).then(function (svg) { done({ path: item.key, svg: svg, label: ns.label(item) }); });
            }

            var timer = 0;
            q.addEventListener('input', function () {
                global.clearTimeout(timer);
                timer = global.setTimeout(function () {
                    state.query = q.value.trim();
                    render();
                }, 90);
            });
            q.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    grid.focus();
                    if (!grid.activeItem()) grid.first();
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    var hit = grid.activeItem() || (state.query && grid.size() ? (grid.first(), grid.activeItem()) : null);
                    if (hit) finish(hit);
                }
            });
            packSel.addEventListener('change', function () { setPack(packSel.value); });
            filtersBtn.addEventListener('click', function () {
                var open = !bar.classList.contains('is-filters-open');
                bar.classList.toggle('is-filters-open', open);
                filtersBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            close.addEventListener('click', function () { finish(null); });
            cancel.addEventListener('click', function () { finish(null); });
            remove.addEventListener('click', function () { finish(''); });
            choose.addEventListener('click', function () { if (state.selected) finish(state.selected); });
            dialog.addEventListener('cancel', function (e) {
                e.preventDefault();
                if (bar.classList.contains('is-filters-open')) filtersBtn.click();
                else finish(null);
            });
            dialog.addEventListener('click', function (e) {
                if (e.target === dialog) finish(null);
            });

            doc.body.appendChild(dialog);
            dialog.showModal();
            if (global.matchMedia('(pointer: fine)').matches) q.focus();
            else dialog.focus();
            start();
        });
    }

    global.FluteIconPicker = {
        pick: pick,
        /** SVG markup for a key ('' when unknown), from the same cache the grid uses. @param {string} key */
        svg: function (key) { return key ? ns.svgFor(String(key)) : Promise.resolve(''); },
        /** Human name for a key: "sl.linear.home-2" → "Home 2". @param {string} key */
        label: function (key) { return key ? ns.label(ns.itemFor(String(key))) : ''; },
    };
})(window);
