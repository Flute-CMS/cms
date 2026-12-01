// @ts-check
/**
 * Flute AI dialog rail and title bar: archive list, search, rename, delete, export.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIRail) {
        return;
    }

    /**
     * @param {FluteAIRailDeps} deps
     * @returns {FluteAIRailApi}
     */
    function create(deps) {
        var app = deps.app;
        var T = deps.T;
        var store = deps.store;
        var model = deps.model;
        var parts = deps.parts;
        var on = deps.on;
        var NEW_LABEL = deps.newLabel;
        var updateUsage = deps.updateUsage;
        var selectDialog = deps.selectDialog;
        var deleteDialog = deps.deleteDialog;
        var closePops = deps.closePops;
        var clear = parts.clear;

        var titleText = app.querySelector('[data-ai-title-text]');
        const dialogList = app.querySelector('[data-ai-dialog-list]');
        var dialogEmpty = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-dialogs-empty]'));
        const dialogTpl = /** @type {HTMLTemplateElement|null} */ (app.querySelector('[data-ai-dialog-tpl]'));

        function renderTitle() {
            if (!titleText) { return; }
            var d = store.active();
            // Full name, not trim40: the bar clips whatever does not fit, and
            // the tooltip and the rename field still carry all of it.
            var name = (d && d.msgs.length) ? store.title(d) : NEW_LABEL;
            titleText.textContent = name;
            var btn = /** @type {HTMLButtonElement|null} */ (app.querySelector('[data-ai-pop-toggle="ai-title"]'));
            if (btn) {
                btn.setAttribute('data-tooltip', name);
                btn.disabled = !(d && d.msgs.length);
            }
            var pinItem = app.querySelector('[data-ai-title-pin]');
            if (pinItem) { pinItem.classList.toggle('is-active', !!(d && d.pin)); }
            var delLabel = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-title-del-label]'));
            if (delLabel && delLabel.dataset.armed === '1') {
                delLabel.dataset.armed = '';
                delLabel.textContent = T.deleteLabel || delLabel.textContent;
            }
        }

        const dialogSearch = /** @type {HTMLInputElement|null} */ (app.querySelector('[data-ai-dialog-search]'));
        /**
         * @param {FluteAIDialog} d
         * @param {string} q
         */
        function dialogMatches(d, q) {
            if (store.title(d).toLowerCase().indexOf(q) >= 0) { return true; }
            return d.msgs.some(function (m) {
                return (m.role === 'user' ? (m.text || '') : store.msgText(m)).toLowerCase().indexOf(q) >= 0;
            });
        }
        /** @param {FluteAIDialog} d */
        function dialogGroup(d) {
            if (!d.ts) { return 'older'; }
            var day = 86400000;
            var startOfToday = new Date();
            startOfToday.setHours(0, 0, 0, 0);
            var start = startOfToday.getTime();
            if (d.ts >= start) { return 'today'; }
            if (d.ts >= start - day) { return 'yesterday'; }
            if (d.ts >= start - 6 * day) { return 'week'; }
            return 'older';
        }
        /** @param {number} ts today as a time, this week as a weekday, earlier as a date */
        function when(ts) {
            if (!ts) { return ''; }
            var lang = doc.documentElement.lang || undefined;
            var date = new Date(ts);
            var days = (Date.now() - ts) / 86400000;
            if (date.toDateString() === new Date().toDateString()) {
                return date.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' });
            }
            return date.toLocaleDateString(lang, days < 6 ? { weekday: 'short' } : { day: 'numeric', month: 'short' });
        }
        /**
         * @param {Element} el
         * @param {string} text
         * @param {string} q the search, lower case
         */
        function mark(el, text, q) {
            var at = q ? text.toLowerCase().indexOf(q) : -1;
            if (at < 0) {
                el.textContent = text;
                return;
            }
            var hit = doc.createElement('mark');
            hit.textContent = text.slice(at, at + q.length);
            el.append(text.slice(0, at), hit, text.slice(at + q.length));
        }
        function renderList() {
            if (!dialogList || !dialogTpl) { return; }
            clear(dialogList);

            // The archive is a fetch. Until it lands the rail must not claim
            // the account has no dialogs — an empty state that turns into a
            // list of eighteen reads as data loss.
            if (!model.archiveLoaded) {
                if (dialogEmpty) { dialogEmpty.hidden = true; }
                for (var b = 0; b < 7; b++) {
                    var bone = doc.createElement('div');
                    bone.className = 'flute-aip__bone';
                    dialogList.appendChild(bone);
                }
                return;
            }

            var q = dialogSearch ? dialogSearch.value.trim().toLowerCase() : '';
            var withMsgs = store.all().filter(function (d) { return d.msgs.length > 0 || d.lazy; });
            var found = q ? withMsgs.filter(function (d) { return dialogMatches(d, q); }) : withMsgs;
            if (dialogEmpty) {
                dialogEmpty.hidden = found.length > 0;
                dialogEmpty.textContent = q && withMsgs.length ? T.dialogsNone : T.noDialogs;
            }
            var order = ['pinned', 'today', 'yesterday', 'week', 'older'];
            /** @type {Record<string, FluteAIDialog[]>} */
            var groups = {};
            found.slice().sort(function (a, b) { return (b.ts || 0) - (a.ts || 0); }).forEach(function (d) {
                var key = d.pin ? 'pinned' : dialogGroup(d);
                (groups[key] = groups[key] || []).push(d);
            });
            order.forEach(function (key) {
                if (!groups[key]) { return; }
                if (T.groups && T.groups[key]) {
                    var head = doc.createElement('div');
                    head.className = 'flute-aip__group';
                    head.textContent = T.groups[key];
                    dialogList.appendChild(head);
                }
                groups[key].forEach(function (d) {
                    var node = /** @type {HTMLElement} */ (/** @type {Element} */ (dialogTpl.content.firstElementChild).cloneNode(true));
                    node.dataset.id = d.id;
                    node.classList.toggle('is-active', d.id === store.activeId());
                    if (d.forkOf) { node.classList.add('is-fork'); }
                    if (d.pin) { node.classList.add('is-pinned'); }
                    var t = node.querySelector('[data-ai-dialog-title]');
                    if (t) { mark(t, store.title(d), q); }
                    var time = node.querySelector('[data-ai-dialog-time]');
                    if (time) { time.textContent = when(d.ts || 0); }
                    dialogList.appendChild(node);
                });
            });
        }
        if (dialogSearch) {
            on(dialogSearch, 'input', function () { renderList(); });
            on(dialogSearch, 'keydown', /** @param {KeyboardEvent} e */ function (e) {
                e.stopPropagation();
                if (e.key === 'Escape') {
                    if (dialogSearch.value !== '') {
                        e.preventDefault();
                        dialogSearch.value = '';
                        renderList();
                    }
                    return;
                }
                if (e.key === 'Enter') {
                    var first = /** @type {HTMLElement|null} */ (/** @type {Element} */ (dialogList).querySelector('.flute-aip__item'));
                    if (first) { selectDialog(/** @type {string} */ (first.dataset.id)); }
                }
            });
        }
        const exportBtn = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-export]'));
        function syncExport() {
            if (!exportBtn) { return; }
            var d = store.active();
            exportBtn.hidden = !(d && d.msgs.length);
        }
        function renderChrome() { renderList(); renderTitle(); syncExport(); updateUsage(); }

        /* Deleting a dialog cannot be undone, so the row asks first — in
           place, naming the dialog, rather than through a browser prompt. */
        /** @param {Element} item */
        function askDelete(item) {
            if (item.classList.contains('is-confirming')) { return; }
            item.classList.add('is-confirming');

            var title = item.querySelector('[data-ai-dialog-title]');
            if (title) { title.textContent = T.deleteAsk || ''; }

            var acts = item.querySelector('.flute-aip__item-acts');
            if (!acts) { return; }
            clear(acts);

            var no = doc.createElement('span');
            no.className = 'flute-aip__item-act';
            no.setAttribute('data-ai-confirm-no', '');
            no.setAttribute('role', 'button');
            no.setAttribute('tabindex', '0');
            no.textContent = T.deleteNo || '';

            var yes = doc.createElement('span');
            yes.className = 'flute-aip__item-act is-danger';
            yes.setAttribute('data-ai-confirm-yes', '');
            yes.setAttribute('role', 'button');
            yes.setAttribute('tabindex', '0');
            yes.textContent = T.deleteYes || '';

            acts.appendChild(no);
            acts.appendChild(yes);
        }

        /**
         * @param {Element} item
         * @param {string} id
         */
        function startRename(item, id) {
            // Non-null past the guard below.
            var d = /** @type {FluteAIDialog} */ (store.byId(id));
            if (!d) { return; }
            var titleSpan = item.querySelector('[data-ai-dialog-title]');
            if (!titleSpan || titleSpan.querySelector('input')) { return; }
            var inp = doc.createElement('input');
            inp.type = 'text';
            inp.className = 'flute-aip__rename';
            inp.value = d.name || store.trim40(store.title(d));
            inp.maxLength = 60;
            clear(titleSpan);
            titleSpan.appendChild(inp);
            inp.focus();
            inp.select();
            var done = false;
            function commit() {
                if (done) { return; }
                done = true;
                var v = inp.value.replace(/\s+/g, ' ').trim();
                if (v) { d.name = v; } else { delete d.name; }
                store.save();
                renderChrome();
            }
            inp.addEventListener('keydown', function (e) {
                e.stopPropagation();
                if (e.key === 'Enter') { commit(); }
                if (e.key === 'Escape') { done = true; renderList(); }
            });
            inp.addEventListener('blur', commit);
            inp.addEventListener('click', function (e) { e.stopPropagation(); });
        }

        if (dialogList) {
            on(dialogList, 'click', function (e) {
                var hit = /** @type {Element} */ (e.target);
                if (hit.closest('input')) { return; }
                var item = /** @type {HTMLElement|null} */ (hit.closest('.flute-aip__item'));
                if (!item) { return; }
                // Every rail row carries its dialog id.
                var id = /** @type {string} */ (item.dataset.id);
                if (hit.closest('[data-ai-dialog-pin]')) {
                    e.stopPropagation();
                    store.togglePin(id);
                    renderList();
                    return;
                }
                if (hit.closest('[data-ai-confirm-no]')) {
                    e.stopPropagation();
                    renderList();
                    return;
                }
                if (hit.closest('[data-ai-confirm-yes]')) {
                    e.stopPropagation();
                    deleteDialog(id);
                    return;
                }
                if (hit.closest('[data-ai-dialog-del]')) {
                    e.stopPropagation();
                    askDelete(item);
                    return;
                }
                if (hit.closest('[data-ai-dialog-edit]')) {
                    e.stopPropagation();
                    startRename(item, id);
                    return;
                }
                selectDialog(id);
            });
        }
        function exportActive() {
            var d = store.active();
            if (!d || !d.msgs.length || !navigator.clipboard || !navigator.clipboard.writeText) { return; }
            var lines = d.msgs.map(function (m) {
                return '**' + (m.role === 'user' ? T.you : 'Flute AI') + ':** ' + (m.parts ? store.msgText(m) : m.text);
            });
            navigator.clipboard.writeText('# ' + store.trim40(store.title(d)) + '\n\n' + lines.join('\n\n')).then(function () {
                if (!exportBtn) { return; }
                exportBtn.setAttribute('data-tooltip', T.copied);
                setTimeout(function () { exportBtn.setAttribute('data-tooltip', T.exportLabel); }, 1600);
            }, function () {});
        }
        if (exportBtn) {
            on(exportBtn, 'click', exportActive);
        }

        /* Title menu: the dialog's own actions, hung off the name in the bar. */
        var titleWrap = app.querySelector('.flute-aip__titlewrap');
        var titleBtn = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-pop-toggle="ai-title"]'));

        function renameActive() {
            // Non-null past the guard below.
            var d = /** @type {FluteAIDialog} */ (store.active());
            if (!d || !titleWrap || titleWrap.querySelector('.flute-aip__title-input')) { return; }
            var inp = doc.createElement('input');
            inp.type = 'text';
            inp.className = 'flute-aip__rename flute-aip__title-input';
            inp.value = d.name || store.title(d);
            inp.maxLength = 60;
            titleWrap.appendChild(inp);
            if (titleBtn) { titleBtn.hidden = true; }
            inp.focus();
            inp.select();
            var done = false;
            /** @param {boolean} save */
            function finish(save) {
                if (done) { return; }
                done = true;
                if (save) {
                    var v = inp.value.replace(/\s+/g, ' ').trim();
                    if (v) { d.name = v; } else { delete d.name; }
                    store.save();
                }
                inp.remove();
                if (titleBtn) { titleBtn.hidden = false; }
                renderChrome();
            }
            inp.addEventListener('keydown', function (e) {
                e.stopPropagation();
                if (e.key === 'Enter') { finish(true); }
                if (e.key === 'Escape') { finish(false); }
            });
            inp.addEventListener('blur', function () { finish(true); });
        }

        if (titleBtn) {
            var titleRename = app.querySelector('[data-ai-title-rename]');
            var titlePin = app.querySelector('[data-ai-title-pin]');
            var titleExport = app.querySelector('[data-ai-title-export]');
            var titleDel = app.querySelector('[data-ai-title-del]');
            const titleDelLabel = /** @type {HTMLElement|null} */ (app.querySelector('[data-ai-title-del-label]'));

            if (titleRename) {
                on(titleRename, 'click', function () { closePops(null); renameActive(); });
            }
            if (titlePin) {
                on(titlePin, 'click', function () {
                    var d = store.active();
                    if (!d) { return; }
                    store.togglePin(d.id);
                    closePops(null);
                    renderChrome();
                });
            }
            if (titleExport) {
                on(titleExport, 'click', function () { closePops(null); exportActive(); });
            }
            // Deleting is one click away, so the item arms itself first — the
            // same two-step the rail row uses instead of a browser confirm.
            if (titleDel && titleDelLabel) {
                on(titleDel, 'click', function () {
                    var d = store.active();
                    if (!d) { return; }
                    if (titleDelLabel.dataset.armed !== '1') {
                        titleDelLabel.dataset.armed = '1';
                        titleDelLabel.textContent = T.deleteAsk || titleDelLabel.textContent;
                        return;
                    }
                    titleDelLabel.dataset.armed = '';
                    titleDelLabel.textContent = T.deleteLabel || titleDelLabel.textContent;
                    closePops(null);
                    deleteDialog(d.id);
                });
            }
        }

        return {
            renderChrome: renderChrome,
            renderList: renderList,
            renderTitle: renderTitle,
        };
    }

    global.FluteAIRail = { create: create };
})(window);
