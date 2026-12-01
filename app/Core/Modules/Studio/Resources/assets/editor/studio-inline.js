// @ts-check
/**
 * Shell side of editing text in place on the canvas (studio-canvas-inline.js). For the selected block it sends
 * the plain-text settings (`texts`: a value and where it lives — a key, or `key.row.sub` inside a list); a
 * committed text becomes ONE `settings` op, so undo, the status island and the inspector follow as for a field.
 * A double-click on text no setting holds opens the block's settings at its first text field instead.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.inline) return;

    var doc = global.document;
    var TEXT = ['text', 'textarea'];
    /** @type {StudioChannel | null} */
    var channel = null;
    var asked = 0;
    // Edits the canvas opened and has not closed: a canvas reload ends them without a word.
    var open = 0;

    /** @param {number} by */
    function typing(by) {
        open = Math.max(0, open + by);
        S.store.set({ typing: Math.max(0, S.store.get().typing + by) });
    }

    /** @param {any} field */
    function plain(field) {
        return TEXT.indexOf(field.type) !== -1 && !field.code && !field.readonly;
    }

    /** @param {any} block @returns {{ text: string, path: string, multi: boolean }[]} */
    function textsOf(block) {
        /** @type {{ text: string, path: string, multi: boolean }[]} */
        var out = [];
        var values = block.settings || {};

        (Array.isArray(block.fields) ? block.fields : []).forEach(function (/** @type {any} */ field) {
            var value = values[field.key];

            if (plain(field) && typeof value === 'string' && value.trim()) out.push({ text: value, path: field.key, multi: field.type === 'textarea' });
            if (field.type !== 'repeater' || field.readonly || !Array.isArray(value)) return;
            (Array.isArray(field.fields) ? field.fields : []).filter(plain).forEach(function (/** @type {any} */ sub) {
                value.forEach(function (/** @type {any} */ row, /** @type {number} */ i) {
                    var text = row && row[sub.key];

                    if (typeof text === 'string' && text.trim()) out.push({ text: text, path: field.key + '.' + i + '.' + sub.key, multi: sub.type === 'textarea' });
                });
            });
        });

        return out;
    }

    /** Sends the selected block's texts; nothing to offer without the right to edit or while AI works. */
    function offer() {
        var sel = S.store.get().selection;
        var mine = ++asked;

        // The outline lands before the selection drops a removed block: asking for it would 404.
        if (!channel || !sel || !sel.id || S.layerCode.panels[sel.doc] || !S.store.block(sel.doc, sel.id)) return;
        if (!S.boot.can || !S.boot.can.edit || S.store.get().aiBusy || (S.translate && S.translate.locale)) return channel.send('texts', { doc: sel.doc, id: sel.id, list: [] });
        S.ops.inspect(sel.doc, sel.id).then(function (block) {
            var now = S.store.get().selection;

            if (mine !== asked || !channel || !now || now.doc !== sel.doc || now.id !== sel.id) return;
            channel.send('texts', { doc: sel.doc, id: sel.id, list: block ? textsOf(block) : [] });
        });
    }

    /** @param {any} block @param {string} path @returns {{ field: any, patch: Record<string, unknown> } | null} */
    function patchFor(block, path, /** @type {string} */ value) {
        var parts = path.split('.');
        var fields = Array.isArray(block.fields) ? block.fields : [];
        var field = fields.find(function (/** @type {any} */ f) { return f.key === parts[0]; });
        /** @type {Record<string, unknown>} */
        var patch = {};

        if (!field) return null;
        if (parts.length === 1) {
            patch[field.key] = value;
            return plain(field) ? { field: field, patch: patch } : null;
        }
        var sub = (Array.isArray(field.fields) ? field.fields : []).find(function (/** @type {any} */ f) { return f.key === parts[2]; });
        var rows = Array.isArray((block.settings || {})[field.key]) ? block.settings[field.key].map(function (/** @type {any} */ row) { return Object.assign({}, row); }) : [];
        var at = Number(parts[1]);

        if (!sub || !plain(sub) || !rows[at]) return null;
        rows[at][sub.key] = value;
        patch[field.key] = rows;

        return { field: sub, patch: patch };
    }

    /** @param {StudioDocKey} key @param {string} id @param {string} path @param {string} value */
    function commit(key, id, path, value) {
        S.ops.inspect(key, id).then(function (block) {
            var made = block ? patchFor(block, path, value) : null;
            var problem = made ? S.fields.check(made.field, value) : '';

            if (!made || problem) {
                if (problem) S.wire.toast(problem, 'warning');
                S.ops.repaint(key);
                return;
            }
            S.ops.apply(key, 'settings', { section: id, settings: made.patch }).then(function (result) {
                // A refused text must not stay on the canvas as if it were saved.
                if (!result.ok) S.ops.repaint(key);
            });
        });
    }

    /** The settings tab of the block, focus on its first text field, and a line on why. @param {StudioDocKey} key @param {string} id */
    function miss(key, id) {
        if (S.translate && S.translate.locale) return void S.island.say({ text: S.t('lang.miss'), key: 'canvas.edit' });
        S.app.select(key, id, false);
        if (S.inspector) S.inspector.open('settings');
        S.island.say({ text: S.t('canvas.edit_in_panel'), ttl: 3200, key: 'canvas.edit' });
        S.ops.inspect(key, id).then(function () {
            global.requestAnimationFrame(function () {
                var field = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-inspector] [data-studio-field] textarea, [data-studio-inspector] [data-studio-field] input:not([type="hidden"]):not([type="checkbox"])'));

                if (field) field.focus();
            });
        });
    }

    /** @param {StudioChannel} ch */
    function connect(ch) {
        channel = ch;
        ch.on('edit', function (data) {
            if (typeof data.doc !== 'string' || typeof data.id !== 'string') return;
            // Typed text not yet sent keeps the leave guard on, like a field inside its debounce.
            typing(data.on ? 1 : open ? -1 : 0);
            if (!data.on && typeof data.path === 'string' && typeof data.value === 'string') commit(data.doc, data.id, data.path, data.value);
        });
        ch.on('edit-miss', function (data) {
            if (typeof data.doc === 'string' && typeof data.id === 'string') miss(data.doc, data.id);
        });
        ch.on('ready', function () {
            typing(-open);
            offer();
        });
    }

    S.store.on('selection', offer);
    S.store.on('docs', offer);
    S.store.on('aiBusy', offer);

    S.inline = { connect: connect };
})(window);
