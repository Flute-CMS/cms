// @ts-check
/**
 * One picker for every image field: FluteMediaLibrary.pick({ multiple, accept, current, title, aspect }) resolves with the item (an array when multiple) or null.
 * A picked picture whose shape differs from `aspect` is offered a crop, saved as a new file, before it resolves.
 */
(function (global) {
    'use strict';

    var found = /** @type {FluteMediaRuntime|undefined} */ (global.__fluteMedia);
    var doc = global.document;

    if (!found || !found.grid || !found.detail || !found.uploader || !found.folders || global.FluteMediaLibrary) return;
    var M = found;
    var makeGrid = found.grid, makeDetail = found.detail, makeUploader = found.uploader, makeFolders = found.folders;

    var t = M.t;
    var el = M.el;
    var VIEW_KEY = 'flute-media-view';
    var STATUS_MS = 4000;

    function storedView() {
        try {
            return global.localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'grid';
        } catch (e) {
            return 'grid';
        }
    }

    /** @param {string} view */
    function storeView(view) {
        try {
            global.localStorage.setItem(VIEW_KEY, view);
        } catch (e) {
            /* private mode: the choice lasts for this dialog only */
        }
    }

    /** A library file's name; '' for a picture from anywhere else, which no tile in the grid stands for. @param {unknown} path */
    function libraryName(path) {
        var clean = String(path || '').split(/[?#]/)[0];
        var cut = clean.lastIndexOf('/');

        return ('/' + clean.slice(0, Math.max(cut, 0))).endsWith('/' + (M.config().root || 'assets/uploads')) ? clean.slice(cut + 1) : '';
    }

    /**
     * @param {string} label
     * @param {Array<[string, string]>} options
     * @param {string} value
     * @param {(value: string) => void} onChange
     */
    function select(label, options, value, onChange) {
        var wrap = el('label', 'flute-mlib__select');
        var s = /** @type {HTMLSelectElement} */ (el('select'));
        s.setAttribute('aria-label', label);
        s.title = label;
        options.forEach(function (o) {
            var opt = /** @type {HTMLOptionElement} */ (el('option', '', o[1]));
            opt.value = o[0];
            s.appendChild(opt);
        });
        s.value = value;
        s.addEventListener('change', function () { onChange(s.value); });
        wrap.append(s, M.icon('chevron'));
        return { wrap: wrap, input: s };
    }

    /**
     * @param {{ multiple?: boolean, accept?: string|string[], current?: string|string[], title?: string, hostClass?: string, aspect?: string }} [options]
     * @returns {Promise<FluteMediaItem|FluteMediaItem[]|null>}
     */
    function pick(options) {
        var o = options || {};
        var opener = doc.activeElement instanceof HTMLElement ? doc.activeElement : null;
        /** @type {FluteMediaState} */
        var state = {
            multiple: !!o.multiple,
            accept: M.acceptList(o.accept),
            selected: new Map(),
            items: new Map(),
            active: null,
            filters: { q: '', type: 'all', sort: 'new', usage: 'all' },
            view: storedView(),
            page: 1,
            pages: 1,
            loading: false,
            total: 0,
            folder: '',
        };

        (Array.isArray(o.current) ? o.current : o.current ? [o.current] : []).forEach(function (path) {
            var name = libraryName(path);
            if (name) state.selected.set(name, { name: name, path: String(path), url: String(path) });
        });

        return new Promise(function (resolve) {
            var settled = false;
            var statusTimer = 0;

            var dialog = /** @type {HTMLDialogElement} */ (el('dialog', 'flute-mlib'));
            dialog.classList.add(o.hostClass || (doc.documentElement.classList.contains('studio-shell') ? 'studio-chrome' : 'flute-ui'));
            dialog.setAttribute('aria-labelledby', 'flute-mlib-title');
            var panel = el('div', 'flute-mlib__panel');
            dialog.appendChild(panel);

            var head = el('header', 'flute-mlib__head');
            var title = el('h2', 'flute-mlib__title', o.title || t(state.multiple ? 'title_pick_many' : 'title_pick'));
            title.id = 'flute-mlib-title';
            var count = el('span', 'flute-mlib__count');
            var close = M.button('', { cls: 'flute-mlib__btn--ghost flute-mlib__btn--icon flute-mlib__x', title: t('close') });
            close.textContent = '✕';
            head.append(title, count, close);

            var bar = el('div', 'flute-mlib__bar');
            var search = el('label', 'flute-mlib__search');
            var q = /** @type {HTMLInputElement} */ (el('input', 'flute-mlib__input'));
            q.type = 'search';
            q.placeholder = t('search');
            q.setAttribute('aria-label', t('search'));
            search.append(M.icon('search'), q);

            /** @type {Array<[string, string]>} */
            var types = [['all', t('type_all')]];
            Object.keys(M.config().types).forEach(function (key) {
                var exts = M.config().types[key];
                if (exts.some(function (/** @type {string} */ e) { return state.accept.indexOf(e === 'jpeg' ? 'jpg' : e) >= 0; })) {
                    types.push([key, t('type_' + key)]);
                }
            });
            var typeSel = select(t('type_label'), types, 'all', function (v) { state.filters.type = v; reload(); });
            var usageSel = select(t('usage_label'), [['all', t('usage_all')], ['used', t('usage_used')], ['unused', t('usage_unused')]], 'all', function (v) { state.filters.usage = v; reload(); });
            var sortSel = select(t('sort_label'), [['new', t('sort_new')], ['old', t('sort_old')], ['name', t('sort_name')], ['size', t('sort_size')]], 'new', function (v) { state.filters.sort = v; reload(); });

            var seg = el('div', 'flute-mlib__seg');
            seg.setAttribute('role', 'group');
            var gridBtn = M.button('', { icon: 'grid', title: t('view_grid') });
            var listBtn = M.button('', { icon: 'list', title: t('view_list') });
            seg.append(gridBtn, listBtn);

            var urlBtn = M.button(t('upload_url'), { icon: 'link', title: t('upload_url') });
            var uploadBtn = M.button(t('upload'), { icon: 'upload', title: t('upload') });
            var fileInput = /** @type {HTMLInputElement} */ (el('input'));
            fileInput.type = 'file';
            fileInput.multiple = true;
            fileInput.hidden = true;
            fileInput.accept = state.accept.map(function (e) { return '.' + e; }).join(',') + (state.accept.indexOf('jpg') >= 0 ? ',.jpeg' : '');

            if (types.length > 2) bar.append(search, typeSel.wrap, usageSel.wrap, sortSel.wrap, seg, urlBtn, uploadBtn, fileInput);
            else bar.append(search, usageSel.wrap, sortSel.wrap, seg, urlBtn, uploadBtn, fileInput);

            var urlRow = /** @type {HTMLFormElement} */ (el('form', 'flute-mlib__url'));
            urlRow.hidden = true;
            var urlInput = /** @type {HTMLInputElement} */ (el('input', 'flute-mlib__input'));
            urlInput.type = 'url';
            urlInput.required = true;
            urlInput.placeholder = t('url_placeholder');
            urlInput.setAttribute('aria-label', t('upload_url'));
            var urlAdd = M.button(t('url_add'));
            urlAdd.type = 'submit';
            urlRow.append(urlInput, urlAdd);

            var main = el('div', 'flute-mlib__main');
            var scroll = el('div', 'flute-mlib__scroll');
            var list = el('div', 'flute-mlib__grid');
            list.setAttribute('aria-labelledby', 'flute-mlib-title');
            scroll.appendChild(list);
            var aside = el('aside', 'flute-mlib__detail');
            aside.hidden = true;
            main.append(scroll, aside);

            var foot = el('footer', 'flute-mlib__foot');
            var status = el('span', 'flute-mlib__status');
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            var info = M.button(t('details'), { cls: 'flute-mlib__info' });
            info.hidden = true;
            var cancel = M.button(t('cancel'), { cls: 'flute-mlib__btn--ghost flute-mlib__btn--cancel' });
            var choose = M.button(t('choose'), { cls: 'flute-mlib__btn--primary' });
            foot.append(status, info, cancel, choose);

            var drop = el('div', 'flute-mlib__drop');
            var dropText = el('span');
            dropText.append(M.icon('upload'), el('span', '', t('drop')));
            drop.appendChild(dropText);
            drop.setAttribute('aria-hidden', 'true');

            var places = el('div', 'flute-mlib__places');

            panel.append(head, bar, urlRow, places, main, foot, drop);

            function summary() {
                var n = state.selected.size;
                status.classList.remove('is-error');
                status.textContent = n ? t('selected', { count: n }) : t('hint');
                choose.disabled = n === 0;
                var shown = n > 0 && state.active && state.items.has(state.active);
                info.hidden = !shown;
            }

            /** @param {string} text @param {boolean} [error] */
            function say(text, error) {
                global.clearTimeout(statusTimer);
                status.textContent = text;
                status.classList.toggle('is-error', !!error);
                statusTimer = global.setTimeout(summary, error ? STATUS_MS * 2 : STATUS_MS);
            }

            /** @param {string} view */
            function setView(view) {
                state.view = view;
                list.classList.toggle('is-list', view === 'list');
                gridBtn.setAttribute('aria-pressed', view === 'grid' ? 'true' : 'false');
                listBtn.setAttribute('aria-pressed', view === 'list' ? 'true' : 'false');
            }

            var detail = makeDetail({
                host: aside,
                state: state,
                accept: state.accept,
                status: say,
                onUpdated: function (item) { grid.update(item); },
                onDeleted: function (name) {
                    bump(-1);
                    detail.hide();
                    folders.refresh();
                    grid.remove(name);
                    summary();
                },
                onClose: function () { aside.classList.remove('is-sheet'); },
                onCrop: function (item) { openCrop(item, {}); },
                folders: function () { return folders.list(); },
                onMove: function (name, path) { folders.move([name], path); },
            });

            var grid = makeGrid({
                host: list,
                scroll: scroll,
                state: state,
                onDrag: function (e, name) { folders.drag(e, name); },
                onActive: function (item) { detail.show(item); },
                onPick: function () { finish(true); },
                onChange: summary,
                onTotal: function (n) { state.total = n; count.textContent = String(n); },
                onUpload: function () { fileInput.click(); },
                onResetFilters: function () {
                    state.filters = { q: '', type: 'all', sort: state.filters.sort, usage: 'all' };
                    q.value = '';
                    typeSel.input.value = 'all';
                    usageSel.input.value = 'all';
                    reload();
                },
            });

            var folders = makeFolders({
                host: places,
                state: state,
                status: say,
                onOpen: reload,
                onMoved: function (names, path) {
                    names.forEach(function (name) {
                        var item = state.items.get(name);
                        if (item) item.folder = path;
                        if (path !== state.folder && !grid.filtered()) {
                            if (grid.tileOf(name)) bump(-1);
                            if (detail.current() && /** @type {FluteMediaItem} */ (detail.current()).name === name) detail.hide();
                            grid.remove(name);
                        }
                    });
                    summary();
                },
            });

            var uploader = makeUploader({
                folder: function () { return state.folder; },
                root: dialog,
                list: list,
                grid: grid,
                accept: state.accept,
                status: say,
                onUploaded: function (item) {
                    if (!item.duplicate) {
                        bump(1);
                        folders.refresh();
                    }
                    grid.select(item.name, state.multiple ? 'toggle' : 'only');
                },
            });

            /** @param {number} delta */
            function bump(delta) {
                state.total = Math.max(0, (state.total || 0) + delta);
                count.textContent = String(state.total);
            }

            function reload() {
                detail.hide();
                state.active = null;
                grid.load(true);
            }

            /** @type {{ destroy(): void, close?: () => void }|null} */
            var cropping = null;
            var cropAsked = false;

            /**
             * `opts`: aspect, intro, cancelLabel, done(fresh) after the copy is saved, cancel() when dismissed.
             * @param {FluteMediaItem} item
             * @param {{ aspect?: string, intro?: string, cancelLabel?: string, done?: (fresh: FluteMediaItem) => void, cancel?: () => void }} opts
             */
            function openCrop(item, opts) {
                if (!M.crop || cropping) return;
                aside.classList.remove('is-sheet');
                panel.classList.add('is-cropping');
                function close() {
                    cropping = null;
                    panel.classList.remove('is-cropping');
                }
                cropping = M.crop({
                    host: main,
                    item: item,
                    aspect: opts.aspect || o.aspect,
                    intro: opts.intro,
                    cancelLabel: opts.cancelLabel,
                    onApply: function (rect) {
                        return M.api.crop(item.name, rect).then(function (fresh) {
                            close();
                            grid.insert(fresh);
                            bump(1);
                            folders.refresh();
                            grid.select(fresh.name, state.multiple ? 'toggle' : 'only');
                            var node = grid.tileOf(fresh.name);
                            if (node) node.focus({ preventScroll: true });
                            say(t('cropped'));
                            if (opts.done) opts.done(fresh);
                        }, function (err) {
                            say(err.message, true);
                            throw err;
                        });
                    },
                    onCancel: function () {
                        close();
                        grid.focus();
                        if (opts.cancel) opts.cancel();
                    },
                });
                cropping.close = close;
            }

            /** @param {FluteMediaItem} item */
            function offerCrop(item) {
                var ratio = M.ratioOf ? M.ratioOf(o.aspect) : 0;
                if (cropAsked || !ratio || state.multiple || !M.config().canCrop || !(M.croppable && M.croppable(item))) return false;
                if (Math.abs(/** @type {number} */ (item.width) / /** @type {number} */ (item.height) - ratio) / ratio < 0.02) return false;
                cropAsked = true;
                openCrop(item, {
                    aspect: o.aspect,
                    intro: t('crop_fit', { ratio: String(o.aspect) }),
                    cancelLabel: t('crop_skip'),
                    done: function () { finish(true); },
                    cancel: function () { finish(true); },
                });
                return true;
            }

            /** @param {boolean} ok */
            function finish(ok) {
                if (settled) return;
                var picked = Array.from(state.selected.values());
                if (ok && picked.length && offerCrop(picked[picked.length - 1])) return;
                settled = true;
                grid.destroy();
                global.clearTimeout(statusTimer);
                if (dialog.open) dialog.close();
                dialog.remove();
                if (opener && opener.isConnected) opener.focus({ preventScroll: true });
                if (!ok || !picked.length) resolve(null);
                else resolve(state.multiple ? picked : picked[picked.length - 1]);
            }

            var searchTimer = 0;
            q.addEventListener('input', function () {
                global.clearTimeout(searchTimer);
                searchTimer = global.setTimeout(function () {
                    state.filters.q = q.value.trim();
                    reload();
                }, 250);
            });
            q.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    grid.focus();
                }
            });
            gridBtn.addEventListener('click', function () { setView('grid'); storeView('grid'); });
            listBtn.addEventListener('click', function () { setView('list'); storeView('list'); });
            uploadBtn.addEventListener('click', function () { fileInput.click(); });
            fileInput.addEventListener('change', function () {
                var files = fileInput.files ? Array.prototype.slice.call(fileInput.files) : [];
                fileInput.value = '';
                uploader.files(files);
            });
            urlBtn.addEventListener('click', function () {
                urlRow.hidden = !urlRow.hidden;
                urlBtn.setAttribute('aria-expanded', urlRow.hidden ? 'false' : 'true');
                if (!urlRow.hidden) urlInput.focus();
            });
            urlRow.addEventListener('submit', function (e) {
                e.preventDefault();
                var value = urlInput.value.trim();
                if (!/^https?:\/\//i.test(value)) {
                    say(t('errors.url_invalid'), true);
                    return;
                }
                urlInput.value = '';
                urlRow.hidden = true;
                uploader.fromUrl(value);
            });
            info.addEventListener('click', function () {
                if (detail.current()) aside.classList.add('is-sheet');
            });
            close.addEventListener('click', function () { finish(false); });
            cancel.addEventListener('click', function () { finish(false); });
            choose.addEventListener('click', function () { finish(true); });
            dialog.addEventListener('cancel', function (e) {
                // Esc steps back first: the crop view, the phone sheet, the URL row, then the dialog.
                if (cropping) {
                    e.preventDefault();
                    cropping.destroy();
                    /** @type {() => void} */ (cropping.close)();
                    cropAsked = false;
                    grid.focus();
                } else if (aside.classList.contains('is-sheet')) {
                    e.preventDefault();
                    aside.classList.remove('is-sheet');
                } else if (places.contains(doc.activeElement) && folders.closeForm()) {
                    e.preventDefault();
                    places.querySelector('button')?.focus();
                } else if (!urlRow.hidden && dialog.contains(doc.activeElement) && urlRow.contains(doc.activeElement)) {
                    e.preventDefault();
                    urlRow.hidden = true;
                    urlBtn.focus();
                } else {
                    e.preventDefault();
                    finish(false);
                }
            });
            dialog.addEventListener('click', function (e) {
                if (e.target === dialog) finish(false);
            });

            setView(state.view);
            summary();
            doc.body.appendChild(dialog);
            dialog.showModal();
            if (global.matchMedia('(pointer: fine)').matches) q.focus();
            folders.load(Array.from(state.selected.keys()).pop() || '');
        });
    }

    global.FluteMediaLibrary = { pick: /** @type {NonNullable<Window["FluteMediaLibrary"]>["pick"]} */ (pick) };
})(window);
