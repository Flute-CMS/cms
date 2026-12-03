// @ts-check
/**
 * Which hint comes when, and which real event retires it. Listens only to what already exists: store changes,
 * canvas messages, clicks on the topbar. Each event also ticks its first-page checklist step.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.hints || S.hintsCatalog) return;

    var doc = global.document;
    var H = S.hints;
    var V = S.hintsView;
    var mac = /Mac|iP(hone|ad|od)/.test(global.navigator.platform || global.navigator.userAgent);
    /** @type {Record<string, number>} */
    var counts = {};
    /** @type {Record<string, number>} */
    var mouse = {};
    var duplicating = 0;
    var lastSel = '';

    /** A spot just above the middle of the canvas' bottom edge: demos sit there, clear of the selected block. */
    function stageBottom() {
        var stage = doc.querySelector('[data-studio-stage]');
        var r = stage ? stage.getBoundingClientRect() : new DOMRect(0, 0, global.innerWidth, global.innerHeight);

        return new DOMRect(r.left + r.width / 2 - 1, r.bottom - 20, 2, 0);
    }

    /** @param {string} key */
    function kbd(key) {
        return (mac ? '⌘' : 'Ctrl+') + key;
    }

    function isRow(/** @type {StudioDocKey} */ docKey, /** @type {string} */ id) {
        var row = S.store.block(docKey, id);
        var parent = row && row.parent ? S.store.block(docKey, row.parent) : null;
        var up = parent && parent.parent ? S.store.block(docKey, parent.parent) : null;

        return !!row && [row, parent, up].some(function (b) { return !!b && b.type === 'layout.row'; });
    }

    function selected() {
        var sel = S.store.get().selection;
        var name = sel && sel.id ? sel.doc + '|' + sel.id : '';

        if (!name || name === lastSel || sel.doc.indexOf('page:') !== 0) return;
        lastSel = name;
        if (H.want('add')) {
            askSpot(sel.doc, sel.id);
        } else if (isRow(sel.doc, sel.id) && H.want('columns')) {
            V.bubble('columns', { text: S.t('hints.columns'), anchor: stageBottom, demo: 'columns', auto: true });
        } else if (H.want('drag') && H.canvas()) {
            H.offer('drag', {
                auto: true,
                show: function () {
                    /** @type {StudioChannel} */ (H.canvas()).send('hint', { name: 'drag' });
                    // The canvas shows and closes this one itself; it answers `hint-done`.
                    global.setTimeout(function () { H.closed('drag'); });

                    return function () {};
                },
            });
        } else if (H.want('inline')) {
            V.line('inline', { text: S.t('hints.inline') });
        }
    }

    /**
     * The add hint points at the selected block's own "+" on the canvas, so it waits for the inspector's read
     * of the block (no hint over an empty panel) and asks the canvas where that "+" is.
     * @param {StudioDocKey} key @param {string} id
     */
    function askSpot(key, id) {
        S.ops.inspect(key, id).then(function () {
            var now = S.store.get().selection;
            var channel = H.canvas();

            if (channel && now && now.doc === key && now.id === id) channel.send('add-spot', {});
        });
    }

    /** @param {{ x?: number, y?: number }} data */
    function spot(data) {
        if (typeof data.x !== 'number' || typeof data.y !== 'number' || !H.want('add')) return;
        var at = S.app.rect(data.x, data.y);

        V.bubble('add', { text: S.t('hints.add'), anchor: function () { return at; }, placement: 'bottom', demo: 'add', auto: true });
    }

    /** A block appeared in a document (not by duplicating): the add hint has done its job. */
    function blocks() {
        var docs = S.store.get().docs;

        Object.keys(docs).forEach(function (key) {
            var n = docs[key].blocks.length;

            if (key in counts && n > counts[key] && Date.now() - duplicating > 1500) {
                H.done('add');
                H.check('add');
            }
            counts[key] = n;
        });
    }

    /** The same command by mouse a second time this session: its key, once or twice ever. @param {string} op */
    function byMouse(op) {
        var keys = { duplicate: 'D', undo: 'Z', remove: '' };
        var key = 'faster-' + op;

        if (op === 'duplicate') duplicating = Date.now();
        mouse[op] = (mouse[op] || 0) + 1;
        if (mouse[op] !== 2 || !(op in keys)) return;
        V.line(key, { text: S.t('hints.faster', { key: op === 'remove' ? (mac ? '⌫' : 'Delete') : kbd(/** @type {string} */ (keys[/** @type {'duplicate'} */ (op)])) }) });
    }

    function connect(/** @type {StudioChannel} */ ch) {
        ch.on('add-spot', spot);
        ch.on('edit', function (data) {
            if (!data.on) return;
            H.done('inline');
            H.check('text');
        });
        ch.on('ratio', function () { H.done('columns'); });
        ch.on('drop', function (data) {
            if (data.side === 'left' || data.side === 'right') H.done('columns');
        });
        ch.on('action', function (data) {
            if (data.op === 'duplicate' || data.op === 'remove') byMouse(data.op);
        });
    }

    S.store.on('selection', selected);
    S.store.on('docs', blocks);
    S.store.on('typing', function (st) {
        if (st.typing > 0) H.check('text');
    });
    S.store.on('device', function (st) {
        var devices = S.boot.devices || [];

        if (st.device !== devices[devices.length - 1]) return;
        H.check('phone');
        if (V.line('phone', { text: S.t('hints.phone') })) H.done('phone');
    });
    S.store.on('status', function (st) {
        if (st.status === 'idle' && S.store.get().history.undo > 0 && V.line('draft', { text: S.t('hints.draft') })) H.done('draft');
    });
    H.when('published', function () { H.check('publish'); });
    doc.addEventListener('click', function (event) {
        var target = /** @type {Element} */ (event.target);

        if (!(target instanceof Element)) return;
        if (target.closest('[data-studio-preview]')) H.check('preview');
        if (target.closest('[data-studio-undo]:not([aria-disabled="true"])')) byMouse('undo');
    }, true);

    // studio-app.js connects S.hint at canvas ready; the catalog rides that same call.
    var plain = S.hint.connect;

    S.hint.connect = function (ch) {
        plain(ch);
        connect(ch);
    };

    S.hintsCatalog = { kbd: kbd, mac: mac };
})(window);
