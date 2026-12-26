// @ts-check
/**
 * Shell hub: boot sequence, canvas bridge handlers, selection and panel routing, block actions
 * shared by the canvas toolbar and the keyboard, and what a layer change does to the canvas.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.app) return;

    var doc = global.document;
    var boot = S.boot || {};
    /** @type {StudioChannel | null} */
    var channel = null;
    /** @type {HTMLIFrameElement | null} */
    var frame = null;
    // True while a canvas-reported hover goes into the store: forwarding it back would only echo it.
    var fromCanvas = false;
    var theme = { preset: (boot.theme && boot.theme.preset) || '', fonts: JSON.stringify((boot.theme && boot.theme.fonts) || null) };

    /** @param {string} selector */
    function el(selector) {
        return /** @type {HTMLElement | null} */ (doc.querySelector(selector));
    }

    /** @param {StudioDocKey} key @param {string} id */
    function labelOf(key, id) {
        var row = S.store.block(key, id);
        var type = row && boot.types && boot.types[row.type];

        return S.store.get().labels[id] || (type && type.label) || (row && row.type) || '';
    }

    /** @param {boolean} scroll */
    function sendSelection(scroll) {
        var sel = S.store.get().selection;
        var row = sel && S.store.block(sel.doc, sel.id);

        if (!channel) return;
        if (sel && S.layerCode.panels[sel.doc]) return channel.send('select', { doc: sel.doc, id: '' });
        channel.send('select', sel ? { doc: sel.doc, id: sel.id, scroll: scroll, label: labelOf(sel.doc, sel.id), hidden: !!(row && row.hidden) } : { doc: null });
    }

    /** The rail tab a document's blocks are listed under: the page's own, or the site-wide shell and code. @param {StudioDocKey} key */
    function scopeOf(key) {
        return S.foreign.pageScoped(key) ? 'structure' : 'site';
    }

    /** Where «nothing selected» lands: the tab of what was just selected, else the list tab already open. */
    function listPanel() {
        var state = S.store.get();

        if (state.selection) return scopeOf(state.selection.doc);

        if (state.panel === 'site' || state.panel === 'style') return state.panel;

        return boot.page || boot.foreign ? 'structure' : 'site';
    }

    /** @param {StudioDocKey | null} key @param {string} [id] @param {boolean} [scroll] */
    function select(key, id, scroll) {
        var ai = !!S.ai && S.store.get().mode === 'ai';
        // A site layer node (template, scripts) has no blocks: its id is empty.
        var on = !!key && (!!id || !!S.layerCode.panels[key]);

        S.store.set({ selection: key && on ? { doc: key, id: id || '' } : null, panel: ai ? 'ai' : on ? 'inspector' : listPanel() });
        sendSelection(!!scroll);
        if (ai && S.ai && S.ai.chat) S.ai.chat.attach(key, id || '');
    }

    /**
     * Up/down: the nearest sibling in that direction, skipping blocks the canvas does not render
     * (unless the moved block is hidden too). The server reads `index` without the moved block, so
     * the neighbour's own index puts the block on the other side of it.
     * @param {StudioDocKey} key @param {any} row @param {number} step
     */
    function moveTarget(key, row, step) {
        var list = S.ops.siblings(key, row.parent);
        var at = list.indexOf(row);

        for (var i = at + step; i >= 0 && i < list.length; i += step) {
            if (row.hidden || !list[i].hidden) return { section: row.id, parent: row.parent || '', index: i };
        }

        return null;
    }

    /** The removal toast's Undo reverts only the removal: once another entry tops the stack, the line goes. */
    /** @param {string} [text] */
    function undoRemoval(text) {
        var entry = S.history.top();
        var mine = function () { return S.history.top() === entry; };
        var line = S.wire.toast(text || S.t('block.removed'), 'default', { label: S.t('block.undo'), run: function () { if (mine()) S.history.undo(); } });
        var off = S.store.on('history', function () {
            if (mine()) return;
            off();
            if (line) line.done();
        });
    }

    /** @param {StudioDocKey} key @param {string} id @param {string} op */
    function act(key, id, op) {
        if (op === 'ai' || op === 'manual') return Promise.resolve(S.ai ? S.ai.mode.set(op, op === 'manual' ? { manualOn: { doc: key, id: id } } : undefined) : null);

        var row = S.store.block(key, id);

        if (!row || !S.store.get().docs[key]) return Promise.resolve(null);
        if (op === 'up' || op === 'down') {
            // An insert moves between the places the canvas offers, not between its siblings.
            var target = S.foreignInserts.mine(key) ? { section: id, index: op === 'up' ? -1 : Infinity } : moveTarget(key, row, op === 'up' ? -1 : 1);

            return target ? S.ops.apply(key, 'move', target) : Promise.resolve(null);
        }
        if (op === 'duplicate') {
            if (!S.drop.canDuplicate(key, row)) return Promise.resolve(null);
            return S.ops.apply(key, 'duplicate', { section: id }).then(function (result) {
                if (result.ok && result.added) select(key, result.added, true);

                return result;
            });
        }
        if (op === 'toggle') return S.ops.apply(key, 'toggle', { section: id });
        if (op === 'remove') {
            return S.ops.apply(key, 'remove', { section: id }).then(function (result) {
                if (!result.ok) return result;
                select(null);
                undoRemoval(S.shellFields ? S.shellFields.removedText(row) : '');

                return result;
            });
        }

        return Promise.resolve(null);
    }

    /** Canvas viewport point → shell viewport rect. @param {number} x @param {number} y */
    function rectFromFrame(x, y) {
        var box = frame ? frame.getBoundingClientRect() : { left: 0, top: 0 };
        var scale = S.stage.scale();

        return new DOMRect(box.left + (Number(x) || 0) * scale, box.top + (Number(y) || 0) * scale, 0, 0);
    }

    /** @type {Promise<void>} */
    var settled = Promise.resolve();
    /** @type {(() => void) | null} */
    var landed = null;

    /** @param {string} [src] */
    function reloadCanvas(src) {
        if (!frame) return;
        if (!landed) settled = new Promise(function (resolve) { landed = resolve; });
        S.canvasSwap.reload(frame, src || frame.src);
    }

    /**
     * The draft theme this tab's canvas shows (null = the site's own): `?studio_theme=` on the canvas and on the
     * shell address, which is what a reload and a page switch carry on. False when it already shows that.
     * @param {string | null} key
     */
    function previewTheme(key) {
        var shell = new URL(global.location.href);
        var canvas = frame ? new URL(frame.src, shell.href) : null;
        var preview = new URL(S.boot.urls.preview, shell.href);

        if ((shell.searchParams.get('studio_theme') || '') === (key || '')) return false;
        [shell, canvas, preview].forEach(function (url) {
            if (!url) return;
            if (key) url.searchParams.set('studio_theme', key);
            else url.searchParams.delete('studio_theme');
        });
        global.history.replaceState(global.history.state, '', shell.href);
        // The draft preview opens the same theme as the canvas.
        S.boot.urls.preview = preview.pathname + preview.search;
        doc.querySelectorAll('[data-studio-preview], [data-studio-narrow-preview], [data-studio-island-preview]').forEach(function (link) {
            link.setAttribute('href', S.boot.urls.preview);
        });
        if (S.styleFrame) S.styleFrame.retheme();
        if (canvas) reloadCanvas(canvas.href);

        return true;
    }

    /**
     * @param {string} layer @param {string[]} [types] the block types a blocks-layer write changed, when known
     * @returns {Promise<unknown> | void} settles once the canvas shows the change, when it is applied in place
     */
    function layerChanged(layer, types) {
        if (layer === 'components') S.ops.repaintAll('[data-studio-component]');
        else if (layer === 'blocks') {
            S.ops.repaintAll(types && types.length ? types.map(function (type) { return '[data-fs-block="' + CSS.escape(type) + '"]'; }).join(',') : undefined);
        }
        // Site CSS is one head <style>: its new text goes in place, the page stays where it is.
        else if (layer === 'css') {
            return S.wire.call('studio.site', 'status', { css: 1 }).then(function (answer) {
                var state = answer.events['studio:site.state'];

                if (state && typeof state.rendered === 'string' && channel) channel.send('site-css', { css: state.rendered });
                else reloadCanvas();
            }, function () { reloadCanvas(); });
        }
        // A site template moves theme regions: only a fresh render shows it.
        else if (layer === 'frame' || layer === 'skeleton' || layer === 'scripts' || layer === 'texts') reloadCanvas();
        else if (layer === 'inserts') S.ops.load(S.foreignInserts.key).then(function () { reloadCanvas(); });
        else if (layer === 'theme') {
            S.wire.call('studio.theme', 'state').then(function (answer) {
                var state = answer.events['studio:theme.state'];
                var fonts = JSON.stringify((state && state.fonts) || null);

                if (!state) return;
                // Presets and fonts change markup or font faces; plain tokens repaint live.
                if (state.preset !== theme.preset || fonts !== theme.fonts) reloadCanvas();
                else if (channel) channel.send('vars', { vars: state.vars || {} });
                theme = { preset: state.preset || '', fonts: fonts };
            });
        }
    }

    function loadMissing() {
        var docs = S.store.get().docs;

        S.store.get().order.forEach(function (/** @type {StudioDocKey} */ key) {
            if (!docs[key]) S.ops.load(key);
        });
    }

    /** Panel on screen before the last route; '' until the first one (first paint is still). */
    var routed = '';
    /** Back from the inspector, focus returns to this block's tree row. @type {{ doc: StudioDocKey, id: string } | null} */
    var inspected = null;

    /**
     * Shows the host of the current panel. Into the inspector = push, out of it = pop, between rail tabs = rise.
     * Focus follows only when it was in the panel (keyboard users); it is never taken from the canvas.
     */
    function routePanel() {
        var panel = S.store.get().panel;
        var tabs = el('.studio-panel__tabs');
        var side = el('[data-studio-panel]');
        var body = el('.studio-panel__body');
        var had = !!side && side.contains(doc.activeElement);
        var indicator = el('.studio-panel__tabs [data-tabs-indicator]');
        var prev = routed;
        var list = panel === 'structure' || panel === 'site';
        var shown = el('[data-studio-screen="' + (panel === 'site' ? 'structure' : panel) + '"]');
        var sel = S.store.get().selection;
        var lit = panel === 'inspector' && sel ? scopeOf(sel.doc) : panel;

        [['structure', '[data-studio-structure]'], ['style', '[data-studio-style]'], ['inspector', '[data-studio-inspector]'], ['ai', '[data-studio-ai-slot]'], ['palette', '[data-studio-screen="palette"]']].forEach(function (pair) {
            var host = el(pair[1]);

            // Page and Site are one tree host, filtered by the tab.
            if (host) host.hidden = pair[0] === 'structure' ? !list : panel !== pair[0];
        });
        if (shown && list) shown.setAttribute('aria-labelledby', 'studio-tab-' + panel);
        if (tabs) tabs.hidden = panel === 'ai';
        doc.querySelectorAll('[data-studio-tab]').forEach(function (tab) {
            var on = tab.getAttribute('data-studio-tab') === lit;

            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.setAttribute('data-selected', on ? 'true' : 'false');
            tab.setAttribute('tabindex', on ? '0' : '-1');
        });
        if (indicator) S.motion.slide(indicator, el('[data-studio-tab][aria-selected="true"]'));
        routed = panel;
        if (panel === 'inspector') inspected = S.store.get().selection;
        if (!prev || prev === panel || !shown) return;
        // Another rail tab starts at its top; the way back from the inspector keeps the tree where it was.
        if (prev !== 'inspector' && panel !== 'inspector' && body) body.scrollTop = 0;
        // A tree from another tab: its rows arrive in turn instead of the whole host rising.
        if (list && prev !== 'inspector') S.motion.stagger(shown.querySelectorAll('.studio-tree__row'));
        else S.motion.enter(shown, panel === 'inspector' || panel === 'palette' ? 'forward' : prev === 'inspector' || prev === 'palette' ? 'back' : 'rise');
        var focus = /** @type {HTMLElement | null} */ (panel === 'inspector' ? shown.querySelector('[data-studio-inspector-back]') : el('[data-studio-tab][aria-selected="true"]'));

        var lost = !doc.activeElement || doc.activeElement === doc.body || !!doc.activeElement.closest('[hidden]');

        if (!had || !(panel === 'inspector' || lost)) return;
        if (list && prev === 'inspector' && inspected && S.structure.focus(inspected.doc, inspected.id)) return;
        if (focus) focus.focus({ preventScroll: true });
    }

    /** @param {StudioChannel} ch */
    function listen(ch) {
        // The canvas cannot repaint a change in place (a shell zone): it asks for a reload the owner never sees blank.
        ch.on('reload', function () { reloadCanvas(); });
        ch.on('ready', function (data) {
            if (landed) { landed(); landed = null; }
            if (Array.isArray(data.order)) S.store.set({ order: data.order.concat(S.foreign.active && !S.pageMissing ? [S.foreignInserts.key] : []).filter(function (/** @type {unknown} */ k, /** @type {number} */ i, /** @type {unknown[]} */ all) { return typeof k === 'string' && all.indexOf(k) === i; }) });
            loadMissing();
            sendSelection(false);
        });
        ch.on('labels', function (data) {
            S.store.set({ labels: Object.assign({}, data) });
            if (S.store.get().selection) sendSelection(false);
        });
        ch.on('select', function (data) {
            if (typeof data.doc === 'string' && typeof data.id === 'string') select(data.doc, data.id, false);
        });
        ch.on('hover', function (data) {
            fromCanvas = true;
            S.store.set({ hover: typeof data.doc === 'string' && typeof data.id === 'string' ? { doc: data.doc, id: data.id } : null });
            fromCanvas = false;
        });
        ch.on('action', function (data) {
            if (typeof data.doc === 'string' && typeof data.id === 'string') act(data.doc, data.id, String(data.op));
        });
        ch.on('insert', function (data) {
            if (typeof data.doc !== 'string' || !S.palette) return;
            S.palette.open({ doc: data.doc, parent: data.parent || '', after: data.after || '', before: data.before || '' });
        });
        ch.on('ratio', function (data) {
            if (typeof data.doc === 'string' && typeof data.id === 'string') S.ops.apply(data.doc, 'settings', { section: data.id, settings: { ratio: String(data.ratio) } });
        });
        ch.on('drop', function (data) {
            if (typeof data.doc === 'string' && typeof data.id === 'string' && typeof data.target === 'string') S.drop.dropped(data.doc, data.id, data.target, String(data.side));
        });
        ch.on('key', function (data) {
            if (S.keys) S.keys.handle({ key: String(data.key || ''), code: String(data.code || ''), mod: !!data.mod, shift: !!data.shift, alt: !!data.alt, canvas: true });
        });
    }

    function mount() {
        var mounts = [['structure', '[data-studio-structure]'], ['inspector', '[data-studio-inspector]']];

        if (boot.can && boot.can.theme) mounts.push(['style', '[data-studio-style]'], ['styleFrame', '[data-studio-style]']);
        if (S.topbar) S.topbar.mount();
        mounts.forEach(function (pair) {
            var part = /** @type {any} */ (S)[pair[0]];
            var host = el(pair[1]);

            if (part && part.mount && host) part.mount(host);
        });
        if (S.ai && channel) S.ai.mount(channel);
        [S.stage, S.inline, S.hint, S.foreign, S.translate].forEach(function (part) { if (part && channel) part.connect(channel); });
    }

    function start() {
        if (channel) return;
        frame = /** @type {HTMLIFrameElement | null} */ (el('[data-studio-frame]'));
        if (!frame) return;
        channel = S.bridge.connect(frame);
        listen(channel);
        mount();
        S.store.get().order.forEach(function (/** @type {StudioDocKey} */ key) { S.ops.load(key); });

        S.store.on('panel', routePanel);
        // Undo of a duplicate, redo of a delete, a reload: a selection whose block is gone is no selection.
        S.store.on('docs', function (state) {
            var sel = state.selection;

            if (sel && !S.layerCode.panels[sel.doc] && !S.store.block(sel.doc, sel.id)) select(null);
        });
        S.store.on('hover', function (state) {
            var hov = state.hover;

            if (!channel || fromCanvas) return;
            channel.send('hover', hov ? { doc: hov.doc, id: hov.id } : { doc: null });
        });
        doc.querySelectorAll('[data-studio-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                S.store.set({ selection: null, panel: tab.getAttribute('data-studio-tab') });
                sendSelection(false);
            });
        });
        // Cancel is a plain button so Enter in a dialog field submits the confirm button, not Cancel.
        doc.querySelectorAll('[data-studio-dialog-cancel]').forEach(function (button) {
            button.addEventListener('click', function () {
                var dialog = /** @type {HTMLDialogElement | null} */ (button.closest('dialog'));
                if (dialog) dialog.close('cancel');
            });
        });
        routePanel();
        // A draft theme named in the address may be gone (undone, removed) or the site's own by now.
        if (S.markup && S.markup.key()) S.markup.verify();
    }

    // Leaving asks only while an edit is not on the server: typed and waiting, a code draft not saved,
    // in flight, or failed (no connection, 5xx, refused token) and not resent. Without unsaved work the page keeps bfcache.
    var UNSAVED = ['saving', 'offline', 'error', 'expired'];
    var guarded = false;
    /** @param {BeforeUnloadEvent} event */
    function warnUnsaved(event) {
        event.preventDefault();
        event.returnValue = '';
    }
    /** @param {StudioStoreState} state */
    function guardUnsaved(state) {
        var on = state.typing > 0 || Object.keys(state.drafts).length > 0 || UNSAVED.indexOf(state.status) !== -1;

        if (on === guarded) return;
        guarded = on;
        if (on) global.addEventListener('beforeunload', warnUnsaved);
        else global.removeEventListener('beforeunload', warnUnsaved);
    }
    S.store.on('status', guardUnsaved);
    S.store.on('typing', guardUnsaved);
    S.store.on('drafts', guardUnsaved);

    S.app = {
        start: start,
        canvas: function () { return channel; },
        rect: rectFromFrame,
        select: select,
        act: act,
        layerChanged: layerChanged,
        previewTheme: previewTheme,
        reloadCanvas: function () { reloadCanvas(); },
        /** Resolves once a pending canvas reload has painted (a screenshot must not see the old page). */
        settled: function () { return settled; },
    };

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start);
    else start();
})(window);
