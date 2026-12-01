// @ts-check
/**
 * Keyboard map: shell keydown plus keys the canvas forwards. `handle` answers true when it acted.
 * `MAP` is the one list of shortcuts: the handler walks it and the shortcut sheet (S.hintsHelp) prints it.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.keys) return;

    var doc = global.document;
    // A non-Latin layout (ЙЦУКЕН) sends ⌘Z as key 'я'; the physical key still names the shortcut.
    /** @type {Record<string, string>} */
    var CODES = { KeyZ: 'z', KeyY: 'y', KeyD: 'd', KeyK: 'k', KeyH: 'h', Period: '.', Slash: '/' };
    // Anything else is not ours: it leaves before a single DOM query.
    var PLAIN = /^(Escape|Tab|Delete|Backspace|ArrowUp|ArrowDown|Alt|h|\/|\?)$/;
    var SURFACES = '[data-studio-hint-surface]';

    /** @param {KeyboardEvent} [event] */
    function typing(event) {
        var active = doc.activeElement;

        // Kit select / colour triggers and segments are buttons that still own Delete, arrows and typeahead, not ⌘ shortcuts.
        return !!active && (/^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName) || /** @type {HTMLElement} */ (active).isContentEditable
            || (!(event && (event.metaKey || event.ctrlKey)) && !!active.closest('[data-ui-choice], [data-ui-color-picker], [data-ui-toggle-group]')));
    }

    function paletteOpen() {
        return !!(S.palette && S.palette.isOpen());
    }

    /** A dialog or a popover menu owns the keyboard while it is open (toasts and hints are popovers too, never modal). */
    function overlay() {
        return !!doc.querySelector('dialog[open], [popover]:popover-open:not([data-toast-region]):not(' + SURFACES + ')');
    }

    /** An open kit listbox / colour popover / tooltip owns Esc: it closes itself, nothing else happens. */
    function kitOverlay() {
        return !!doc.querySelector('[data-ui-choice][data-open="true"], [data-color-picker-popover]:popover-open, .tooltip:popover-open');
    }

    /** Esc: hint → palette → (another popup closes itself) → parent block → nothing selected. */
    function escape() {
        var sel = S.store.get().selection;
        var row = sel && S.store.block(sel.doc, sel.id);

        if (S.hints && S.hints.current()) S.hints.dismiss();
        else if (paletteOpen()) S.palette.close();
        else if (overlay()) return false;
        else if (row && row.parent) S.app.select(sel.doc, row.parent, true);
        else if (sel) S.app.select(null);
        else return false;

        return true;
    }

    function openPalette() {
        var sel = S.store.get().selection;
        var page = S.boot.page ? { doc: 'page:' + S.boot.page.id } : S.foreignInserts && S.foreignInserts.points().length ? S.foreignInserts.place(0) : null;

        if (!S.palette || !((sel && sel.id) || page)) return false;
        S.palette.open(sel && sel.id ? { doc: sel.doc, after: sel.id } : /** @type {any} */ (page));

        return true;
    }

    /** Tab pressed inside the canvas: focus goes to the shell control after the frame (Shift: before it). @param {boolean} back */
    function leaveCanvas(back) {
        var frame = doc.querySelector('[data-studio-frame]');
        var stops = Array.prototype.filter.call(doc.querySelectorAll('a[href], button, input, textarea, select, [tabindex]'), function (/** @type {HTMLElement} */ el) {
            return el.tabIndex >= 0 && !(/** @type {any} */ (el).disabled) && !el.closest('[hidden], [inert], dialog:not([open])') && el.getClientRects().length > 0;
        });
        var next = frame ? stops.filter(function (/** @type {HTMLElement} */ el) {
            return !!(/** @type {Element} */ (frame).compareDocumentPosition(el) & (back ? Node.DOCUMENT_POSITION_PRECEDING : Node.DOCUMENT_POSITION_FOLLOWING));
        }) : [];
        var to = /** @type {HTMLElement | undefined} */ (back ? next[next.length - 1] : next[0]) || /** @type {HTMLElement | undefined} */ (stops[0]);

        if (to) to.focus();

        return !!to;
    }

    /** @param {string} op @param {boolean} byKey */
    function act(op, byKey) {
        var sel = S.store.get().selection;

        if (!sel || !sel.id) return false;
        if (byKey && S.hints && (op === 'duplicate' || op === 'remove')) S.hints.done('faster-' + op);
        S.app.act(sel.doc, sel.id, op);

        return true;
    }

    /**
     * `keys` is what the sheet prints (`mod` = ⌘ or Ctrl); `on` matches a press with the selection
     * (`block`: needs a selected block, no Alt, no bare Shift); `run` answers whether it acted.
     * @typedef {{ key: string, mod: boolean, shift: boolean, alt: boolean, code?: string, canvas?: boolean }} Press
     * @type {Array<{ name: string, group: string, keys: string[][], block?: boolean, when?: () => boolean, on: (p: Press) => boolean, run: (p: Press) => boolean }>}
     */
    var MAP = [
        { name: 'undo', group: 'history', keys: [['mod', 'Z']], on: function (p) { return p.mod && !p.shift && p.key === 'z'; }, run: function () { S.history.undo(); if (S.hints) S.hints.done('faster-undo'); return true; } },
        { name: 'redo', group: 'history', keys: [['mod', 'shift', 'Z'], ['mod', 'Y']], on: function (p) { return p.mod && ((p.shift && p.key === 'z') || p.key === 'y'); }, run: function () { S.history.redo(); return true; } },
        { name: 'add', group: 'blocks', keys: [['/'], ['mod', 'K']], on: function (p) { return (p.mod && p.key === 'k') || (!p.mod && !p.alt && !p.shift && p.key === '/'); }, run: openPalette },
        { name: 'duplicate', group: 'blocks', block: true, keys: [['mod', 'D']], on: function (p) { return p.mod && p.key === 'd'; }, run: function () { return act('duplicate', true); } },
        { name: 'remove', group: 'blocks', block: true, keys: [['Delete'], ['Backspace']], on: function (p) { return !p.mod && (p.key === 'Delete' || p.key === 'Backspace'); }, run: function () { return act('remove', true); } },
        { name: 'move', group: 'blocks', block: true, keys: [['↑'], ['↓']], on: function (p) { return !p.mod && (p.key === 'ArrowUp' || p.key === 'ArrowDown'); }, run: function (p) { return act(p.key === 'ArrowUp' ? 'up' : 'down', true); } },
        { name: 'hide', group: 'blocks', block: true, keys: [['H']], on: function (p) { return !p.mod && p.key === 'h'; }, run: function () { return act('toggle', true); } },
        { name: 'text', group: 'blocks', keys: [['Enter']], on: function () { return false; }, run: function () { return false; } },
        { name: 'escape', group: 'view', keys: [['Esc']], on: function () { return false; }, run: function () { return false; } },
        { name: 'reveal', group: 'view', keys: [['Alt']], on: function () { return false; }, run: function () { return false; } },
        { name: 'ai', group: 'view', keys: [['mod', '.']], when: function () { return !!S.ai; }, on: function (p) { return p.mod && p.key === '.'; }, run: function () { return S.ai ? (S.ai.mode.toggle(), true) : false; } },
        { name: 'help', group: 'view', keys: [['?']], on: function (p) { return !p.mod && (p.key === '?' || (p.shift && p.key === '/')); }, run: function () { return !!S.hintsHelp && (S.hintsHelp.sheet(), true); } },
    ];

    /** @param {Press} press `canvas`: forwarded by the canvas */
    function handle(press) {
        var key = press.key.length === 1 ? press.key.toLowerCase() : press.key;
        var p = Object.assign({}, press, { key: key });

        if (/[^\x00-\x7f]/.test(key) && CODES[press.code || '']) p.key = CODES[press.code || ''];
        if (!press.mod && !PLAIN.test(p.key) && !(press.code === 'Slash')) return false;
        if (p.key === 'Escape') return kitOverlay() ? false : escape();
        if (p.key === 'Tab') return !!press.canvas && leaveCanvas(press.shift);
        if (p.key === 'Alt') return false;
        if (overlay() || paletteOpen()) return false;
        // `/` on a layout that types another character in that place still names the slash key.
        if (press.code === 'Slash' && !press.mod && !press.alt) p.key = press.shift ? '?' : '/';

        var sel = S.store.get().selection;
        var hit = MAP.find(function (entry) {
            // Shift stays free for a later range selection.
            return entry.on(p) && (!entry.block || (!!sel && !press.alt && !(press.shift && !press.mod)));
        });

        return !!hit && hit.run(p);
    }

    /** Alt alone held over the shell outlines what can be edited on the canvas (studio-canvas-reveal.js). @param {boolean} on */
    function reveal(on) {
        var ch = S.app && S.app.canvas();

        if (ch) ch.send('reveal', { on: on });
    }

    doc.addEventListener('keydown', function (event) {
        if (event.key === 'Alt' && !event.repeat && !typing()) reveal(true);
        else if (event.altKey && event.key !== 'Alt') reveal(false);
    });
    doc.addEventListener('keyup', function (event) {
        if (event.key === 'Alt') reveal(false);
    });
    global.addEventListener('blur', function () { reveal(false); });

    doc.addEventListener('keydown', function (event) {
        if (!event.metaKey && !event.ctrlKey && !PLAIN.test(event.key.length === 1 ? event.key.toLowerCase() : event.key) && event.code !== 'Slash' && event.code !== 'KeyH') return;
        if (typing(event) || event.defaultPrevented || (event.key === 'Escape' && kitOverlay())) return;
        if (handle({ key: event.key, code: event.code, mod: event.metaKey || event.ctrlKey, shift: event.shiftKey, alt: event.altKey })) event.preventDefault();
    });

    S.keys = {
        handle: handle,
        /** The shortcuts as the sheet shows them. */
        map: function () {
            return MAP.filter(function (entry) { return !entry.when || entry.when(); }).map(function (entry) { return { name: entry.name, group: entry.group, keys: entry.keys }; });
        },
    };
})(window);
