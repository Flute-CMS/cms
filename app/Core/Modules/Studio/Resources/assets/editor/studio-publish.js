// @ts-check
/**
 * Publish dialog: reads what is pending, lets the person pick (rows from S.publishView) and publishes the
 * checked ones, then says in one line what went out with a link to the site.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.publish) return;

    var doc = global.document;
    var V = S.publishView;
    /** @type {StudioPublishRow[]} */
    var rows = [];
    var busy = false;
    /** `box` only for the owner. @type {{ key: string, box: HTMLInputElement | null } | null} */
    var theme = null;

    function dialog() {
        return /** @type {HTMLDialogElement | null} */ (doc.querySelector('[data-studio-dialog="publish"]'));
    }

    function body() {
        var box = dialog();

        return /** @type {HTMLElement | null} */ (box && box.querySelector('[data-studio-dialog-body]'));
    }

    function submit() {
        var box = dialog();

        return /** @type {HTMLButtonElement | null} */ (box && box.querySelector('[data-studio-dialog-submit]'));
    }

    /** Dirty zone documents: only the shell knows them. */
    function zones() {
        var docs = S.store.get().docs;

        return Object.keys(docs).filter(function (key) { return key.indexOf('zone:') === 0 && docs[key].dirty; });
    }

    function picked() {
        return rows.filter(function (row) { return row.box.checked; });
    }

    /** The one primary button follows the selection; off with nothing to publish. */
    function sync() {
        var button = submit();
        var host = body();
        var switching = !!(theme && theme.box && theme.box.checked);
        var chosen = picked();

        if (host) V.depends(host, rows, sync);
        if (!button) return;
        // Busy stays enabled-looking: the click is swallowed by `busy`, and the ring says the publish is under way.
        button.disabled = !busy && !chosen.length && !switching;
        button.setAttribute('aria-busy', String(busy));
        button.toggleAttribute('data-pending', busy);
        if (!busy) {
            button.textContent = V.label(chosen, switching);

            return;
        }
        var ring = V.make('span', 'studio-publish__ring');

        ring.setAttribute('aria-hidden', 'true');
        button.replaceChildren(ring, S.t('publish.busy'));
    }

    /**
     * Page markup is files in a draft theme, not a layer: publishing never switches themes by itself. The owner
     * gets the switch as one more checkbox (on by default), everyone else the line.
     * @param {HTMLElement} host
     */
    function themeRow(host) {
        var shown = rows;

        theme = null;
        if (!S.markup.key()) return;
        S.markup.info().then(function (state) {
            var markup = state.markup;

            if (rows !== shown || !markup) return;
            var text = S.t('publish.markup', { count: markup.count, name: markup.name });
            var row = S.boot.can.activate ? S.pages.check(S.t('publish.activate', { name: markup.name }), true, text) : V.make('p', 'studio-publish__empty', text + ' ' + S.t('publish.activate_owner'));
            var box = /** @type {HTMLInputElement | null} */ (row.querySelector('input'));

            row.classList.add('studio-publish__theme');
            row.setAttribute('data-studio-publish-theme', markup.key);
            if (box) box.addEventListener('change', sync);
            theme = { key: markup.key, box: box };
            // First in the dialog: under a long list of rows nobody would see it.
            host.prepend(row, V.make('div', 'separator'));
            sync();
            primary();
        });
    }

    /**
     * What the pre-publish checks say about a listed layer (a check is keyed like its layer), under that
     * layer's row. Asked after the rows are up and never in the way of the publish.
     */
    function warn() {
        var shown = rows;
        var layers = rows.filter(function (row) { return row.layer; }).map(function (row) { return row.layer; });

        if (!layers.length) return;
        S.wire.call('studio.check', 'state', { checks: layers }).then(function (answer) {
            var issues = (answer.events['studio:check.state'] || {}).issues;

            if (rows !== shown || !Array.isArray(issues)) return;
            shown.forEach(function (row) {
                var mine = issues.filter(function (/** @type {any} */ issue) { return row.layer && issue.check === row.layer; });
                var host = row.box.closest('.checkbox');
                var notes = V.make('ul', 'studio-publish__notes');

                if (!mine.length || !host) return;
                notes.id = row.box.id + '-warnings';
                notes.setAttribute('aria-label', S.t('publish.warnings'));
                notes.setAttribute('data-studio-publish-warnings', row.layer);
                mine.forEach(function (/** @type {any} */ issue) { notes.appendChild(V.make('li', '', issue.message)); });
                host.after(notes);
                row.box.setAttribute('aria-describedby', ((row.box.getAttribute('aria-describedby') || '') + ' ' + notes.id).trim());
            });
        });
    }

    /** @param {HTMLElement} host @param {any[]} server */
    function render(host, server) {
        var local = zones().map(function (key) {
            return { key: key, zone: key.slice(5), label: S.structureSite.label(key), detail: S.t('publish.shared') };
        });
        var all = server.concat(local);

        rows = [];
        if (!all.length) host.replaceChildren(V.make('p', 'studio-publish__empty', S.t('publish.nothing')));
        else {
            var built = V.build(all, sync);

            rows = built.rows;
            host.replaceChildren.apply(host, built.nodes);
        }
        sync();
        warn();
        themeRow(host);
        primary();
    }

    /** Enter publishes, not closes: the primary button takes the focus once the rows are in, unless the person moved it. */
    function primary() {
        var button = submit();
        var box = dialog();
        var at = doc.activeElement;

        if (!button || button.disabled || !box || !box.open) return;
        if (at && at !== box && box.contains(at) && !at.matches('[data-studio-dialog-cancel]')) return;
        button.focus();
    }

    /** @param {HTMLElement} host @param {string} text */
    function failed(host, text) {
        var again = V.make('button', 'studio-publish__add', S.t('status.retry'));

        again.setAttribute('type', 'button');
        again.addEventListener('click', refresh);
        host.replaceChildren(V.make('p', 'studio-publish__empty', text), again);
    }

    /** Reads what is pending into the open dialog: loading, then the rows, or the error line with Retry. */
    function refresh() {
        var found = body();

        if (!found) return;
        var host = found;

        rows = [];
        theme = null;
        host.replaceChildren(V.make('p', 'studio-publish__empty', S.t('common.loading')));
        sync();
        S.wire.call('studio.site', 'pending', {}, { hush: ['offline', 'error', 'failed'] }).then(function (answer) {
            var state = answer.events['studio:site.state'] || {};

            if (answer.ok && Array.isArray(state.rows)) render(host, state.rows);
            else failed(host, S.t(answer.status === 'offline' ? 'publish.offline' : 'publish.failed'));
        });
    }

    function open() {
        var box = dialog();

        if (!box) return;
        box.showModal();
        refresh();
    }

    /** One line for the whole publish, with the way to see it live. @param {StudioPublishRow[]} out */
    function told(out) {
        var page = (S.boot.pages || []).find(function (/** @type {any} */ p) { return p.current; });
        var url = page && page.published && page.url ? page.url : '/';
        var undone = S.store.get().history;

        S.island.say({ text: V.done(out), tone: 'success', glyph: 'check', action: { label: S.t('publish.open_site'), run: function () { global.open(url, '_blank', 'noopener'); } } });
        if (S.hints) S.hints.emit('published');
        if (undone.undo || undone.redo) S.topbar.undoCut();
        // Publishing starts a new revision, so undo cannot reach across it: said once, the first time it matters.
        if ((undone.undo || undone.redo) && S.hint.want('publish-undo')) {
            S.hint.done('publish-undo');
            S.island.say({ text: S.t('publish.undo_reset'), key: 'publish.undo' });
        }
    }

    /** @param {StudioPublishRow[]} out what went live */
    function finish(out) {
        var keys = Object.keys(S.store.get().docs);
        var frame = /** @type {HTMLIFrameElement | null} */ (doc.querySelector('[data-studio-frame]'));

        published(out.filter(function (row) { return row.page; }).map(function (row) { return row.page; }));
        told(out);
        S.history.clear();
        if (frame) S.app.reloadCanvas();

        return Promise.all(keys.map(function (key) { return S.ops.load(key); })).then(function () {
            return S.wire.call('studio.site', 'status', { extra: zones().length });
        }).then(function (answer) {
            var state = answer.events['studio:site.state'];

            if (state && typeof state.count === 'number') count(state.count, state.label || '');
        });
    }

    /**
     * The topbar dot of the open page turns «published» once a publish carried it. Read from the picked pages, not
     * `rows`: a partial publish has already refreshed the dialog. @param {number[]} pages
     */
    function published(pages) {
        var page = S.boot.page;
        var hit = page && pages.indexOf(page.id) !== -1;

        if (!hit) return;
        var back = doc.querySelector('[data-studio-back]');

        doc.querySelectorAll('[data-studio-topbar] [data-studio-page-state]').forEach(function (dot) { dot.setAttribute('data-studio-page-state', 'published'); });
        // The page has an address on the site now: «back» stops pointing at the draft preview.
        if (back) {
            back.setAttribute('href', S.boot.urls.page);
            back.setAttribute('aria-label', S.t('topbar.back'));
            back.setAttribute('data-tooltip', S.t('topbar.back_tip'));
        }
        (S.boot.pages || []).forEach(function (/** @type {any} */ p) { if (p.current) p.published = true; });
    }

    /** Layers + pages in one site publish, then each checked zone on its own revision, in order. */
    function run() {
        var box = dialog();
        var out = picked();
        var layers = out.filter(function (row) { return row.layer; }).map(function (row) { return row.layer; });
        var pages = out.filter(function (row) { return row.page; }).map(function (row) { return row.page; });
        /** @type {StudioPublishRow[]} */
        var sent = [];
        // The composed line after it says what went out; the server's own «published» toasts would repeat it.
        var quiet = { hush: ['published'] };
        var switching = theme && theme.box && theme.box.checked ? theme.key : '';
        // The theme is checked with real renders before anything is published: a failure stops the whole step.
        var chain = (switching ? S.markup.check(switching) : Promise.resolve({ ok: true, error: '' })).then(function (checked) {
            if (!checked.ok) S.wire.toast(S.t('publish.theme_refused', { reason: checked.error }), 'error');
            if (!checked.ok || !(layers.length || pages.length)) return checked.ok;

            return S.wire.call('studio.site', 'publish', { layers: layers, pages: pages }, quiet).then(function (answer) {
                if (answer.ok) sent = sent.concat(out.filter(function (row) { return !row.zone; }));

                return answer.ok;
            });
        });

        busy = true;
        sync();
        out.filter(function (row) { return row.zone; }).forEach(function (row) {
            chain = chain.then(function (ok) {
                var record = S.store.doc(row.key);

                if (!ok) return false;

                return S.wire.call('studio.content', 'publish', { zone: row.zone, revision: record ? record.revision : 0 }, quiet)
                    .then(function (answer) {
                        if (answer.ok) sent.push(row);

                        return answer.ok;
                    });
            });
        });

        return chain.then(function (ok) {
            return ok && switching ? S.markup.activate(switching) : ok;
        }).then(function (ok) {
            busy = false;
            if (box && ok) box.close();
            sync();
            // A partial publish (site done; a zone or the theme switch refused): show what is still pending.
            if (!ok) refresh();

            // What went live is live whatever a later step answered: the editor follows it.
            return sent.length ? finish(sent) : null;
        });
    }

    /** @param {number} n @param {string} label */
    function count(n, label) {
        S.store.set({ pending: { count: n, label: label } });
    }

    var form = dialog() && /** @type {HTMLDialogElement} */ (dialog()).querySelector('form');

    if (form) {
        form.addEventListener('submit', function (event) {
            var submitter = /** @type {SubmitEvent} */ (event).submitter;

            if (!submitter || submitter.getAttribute('value') !== 'confirm') return;
            event.preventDefault();
            if (busy) return;
            busy = true;
            sync();
            // Ops still in flight would leave a zone's stored revision behind → `stale`.
            S.ops.idle().then(run);
        });
    }

    S.publish = { open: open, count: count };
})(window);
