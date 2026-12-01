// @ts-check
/**
 * A site layer edited as code in the inspector (`S.layerCode`): one node, no tabs. The flow of the block
 * Код tab over the layer's own surface `studio.<layer>`: sheet fragment → editors with server lint →
 * one layer write per save or reset = one undo entry → the canvas reloads. A member registers what its
 * sheet holds and lays the panel out; strings come from `<layer>.*`.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.layerCode || !S.codeEditor) return;

    var doc = global.document;
    /** @type {Record<string, (host: HTMLElement, head: StudioInspectorHead) => () => void>} */
    var panels = {};
    /** The inspector re-mounts the panel on every selection of the node. @type {Record<string, Record<string, string> | null>} */
    var buffers = {};

    /** @param {string} tag @param {string} [cls] @param {string} [text] @returns {HTMLElement} */
    function h(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** @param {string} kind @param {string} label @param {string} glyph @param {string} mark @returns {HTMLButtonElement} */
    function button(kind, label, glyph, mark) {
        var el = /** @type {HTMLButtonElement} */ (h('button', 'button button--' + kind + ' button--sm'));

        el.type = 'button';
        el.setAttribute('data-studio-code-' + mark, '');
        el.append(S.icon(glyph), h('span', '', label));

        return el;
    }

    /** @param {StudioLayerCodeSpec} spec @returns {Promise<any>} the sheet, or null (nothing to edit, no rights, offline) */
    function read(spec) {
        return S.wire.fragment('studio.' + spec.layer, 'sheet', {}).then(function (text) {
            var sheet = JSON.parse(text);

            return sheet && (!spec.usable || spec.usable(sheet)) ? sheet : null;
        });
    }

    /** @param {HTMLElement} host @param {any} sheet @param {{alive: boolean, off: (() => void) | null}} view @param {StudioLayerCodeSpec} spec */
    function build(host, sheet, view, spec) {
        var layer = spec.layer;
        var surface = 'studio.' + layer;
        var stored = spec.stored(sheet);
        var start = buffers[layer] || stored;
        var shownRevision = sheet.revision;
        var busy = false;
        // Only the latest read paints: an older answer arriving last is stale.
        var reads = 0;
        var alert = h('p', 'studio-code__alert');
        var note = h('p', 'studio-code__note');
        var save = button('primary', S.t('code.save'), 'save', 'save');
        var reset = button('ghost', S.t(layer + '.reset'), 'reset', 'reset');
        var actions = h('div', 'studio-code__actions');
        var lint = h('span', 'studio-code__lint');
        var saveTip = h('span', 'studio-code__save');
        var draft = S.codeDraft.line(function () { onSave(); }, function () { take(sheet, false); });
        /** @type {Record<string, StudioCodeEditor>} */
        var editors = {};
        /** @type {Record<string, StudioLintCounts>} */
        var found = {};

        lint.setAttribute('role', 'status');
        lint.setAttribute('data-studio-code-lint', '');
        alert.setAttribute('role', 'alert');
        alert.setAttribute('data-studio-code-alert', '');
        note.setAttribute('role', 'status');
        alert.hidden = note.hidden = true;
        saveTip.appendChild(save);
        actions.append(saveTip, reset, lint);

        function values() {
            /** @type {Record<string, string>} */
            var out = {};

            Object.keys(editors).forEach(function (field) { out[field] = editors[field].value(); });

            return out;
        }

        /** Its server lint counts gate Save. @param {string} field @param {HTMLElement} box @param {any} opts */
        function editor(field, box, opts) {
            found[field] = { errors: 0, warnings: 0, first: '' };
            editors[field] = S.codeEditor.create(box, Object.assign({
                value: start[field] || '', onInput: sync, onSave: onSave,
                onDiagnostics: function (/** @type {StudioLintCounts} */ counts) { found[field] = counts; sync(); },
            }, opts));

            return editors[field];
        }

        /** @param {string} text */
        function say(text) {
            alert.textContent = text;
            alert.hidden = !text;
        }

        function sync() {
            var now = values();
            var fields = Object.keys(editors);
            var dirty = fields.some(function (field) { return now[field] !== (stored[field] || ''); });
            var counts = fields.reduce(function (sum, field) {
                return { errors: sum.errors + found[field].errors, warnings: sum.warnings + found[field].warnings, first: sum.first || found[field].first };
            }, { errors: 0, warnings: 0, first: '' });

            buffers[layer] = dirty ? now : null;
            S.store.draft('layer:' + layer, dirty);
            draft.show(dirty);
            lint.textContent = S.codeEditor.summary(counts);
            lint.toggleAttribute('data-errors', counts.errors > 0);
            // A disabled button gets no hover: the wrapper carries the reason.
            if (counts.errors) saveTip.setAttribute('data-tooltip', S.t('code.lint_blocked', { why: counts.first }));
            else saveTip.removeAttribute('data-tooltip');
            save.disabled = busy || !dirty || counts.errors > 0;
            reset.disabled = busy;
            [save, reset].forEach(function (b) { S.controls.lock(b, !!S.store.get().aiBusy); });
            reset.hidden = !spec.drafted(sheet);
        }

        /** @param {any} next @param {boolean} keep */
        function take(next, keep) {
            sheet = next;
            shownRevision = next.revision;
            stored = spec.stored(next);
            if (!keep) {
                buffers[layer] = null;
                Object.keys(editors).forEach(function (field) { editors[field].set(stored[field] || ''); });
            }
            sync();
        }

        /** The server stores its own cleaned text. @param {boolean} keep */
        function reread(keep) {
            var mine = ++reads;

            return read(spec).then(function (next) { if (view.alive && next && mine === reads) take(next, keep); });
        }

        /** @param {boolean} on */
        function setBusy(on) {
            busy = on;
            // A write outranks a read already in flight.
            if (on) reads++;
            sync();
        }

        /** @param {string} action @param {Record<string, unknown>} data @param {string} toast */
        function write(action, data, toast) {
            var before = S.store.get().layers[layer] || 0;

            say('');
            note.hidden = true;
            setBusy(true);
            S.wire.call(surface, action, Object.assign({ revision: before }, data)).then(function (answer) {
                var state = answer.events['studio:' + layer + '.state'] || {};
                var row = Array.isArray(state.diagnostics) ? state.diagnostics[0] : null;

                if (answer.ok) {
                    shownRevision = state.revision;
                    S.ops.layer(layer, before, state.revision);
                    S.app.layerChanged(layer);
                    S.wire.toast(S.t(toast), 'success');

                    return reread(false);
                }
                if (typeof state.revision === 'number') S.store.set({ layers: Object.assign({}, S.store.get().layers, /** @type {Record<string, number>} */ ({ [layer]: state.revision })) });
                if (!view.alive) return;
                if (answer.status !== 'stale') return say(String(state.message || (row && row.message) || state.detail || state.reason || ''));
                shownRevision = state.revision;

                return reread(true).then(function () {
                    note.textContent = S.t(layer + '.stale');
                    note.hidden = false;
                });
            }).finally(function () { if (view.alive) setBusy(false); });
        }

        function onSave() {
            if (save.disabled || save.hasAttribute('data-studio-locked')) return;
            write('save', values(), layer + '.saved');
        }

        var offMember = spec.build({ host: host, sheet: sheet, editor: editor, values: values, alert: alert, note: note, actions: actions });
        alert.before(draft.el);

        save.addEventListener('click', onSave);
        reset.addEventListener('click', function () {
            S.dialog.ask({ content: S.t(layer + '.reset_confirm'), action: S.t(layer + '.reset'), danger: true }).then(function (yes) {
                if (yes && view.alive) write('reset', {}, layer + '.reset_done');
            });
        });
        var offBusy = S.store.on('aiBusy', sync);
        // Undo/redo, a version restore or an AI write moved the layer: show what is stored now (typed text stays).
        var offLayers = S.store.on('layers', function (state) {
            if (busy || (state.layers[layer] || 0) === shownRevision) return;
            shownRevision = state.layers[layer] || 0;
            reread(!!buffers[layer]);
        });

        view.off = function () {
            offBusy();
            offLayers();
            if (offMember) offMember();
        };
        sync();
    }

    /**
     * @param {StudioLayerCodeSpec} spec @param {HTMLElement} host
     * @param {StudioInspectorHead} head the inspector's header: one node, so no type, tabs or block menu
     * @returns {() => void} cleanup
     */
    function mount(spec, host, head) {
        /** @type {{alive: boolean, off: (() => void) | null}} */
        var view = { alive: true, off: null };

        head.glyph.replaceChildren(S.icon(spec.icon));
        head.heading.textContent = S.t(spec.layer + '.node');
        head.type.hidden = head.strip.hidden = head.more.hidden = true;
        doc.body.setAttribute('data-studio-wide-panel', '');
        var load = function () {
            host.replaceChildren(h('p', 'studio-code__note', S.t('code.loading')));
            read(spec).then(function (sheet) {
                if (!view.alive) return;
                if (sheet) build(host, sheet, view, spec);
                else host.replaceChildren(h('p', 'studio-code__note', S.t(spec.layer + '.unavailable')));
            }, function () { if (view.alive) S.codeDraft.failed(host, S.t('code.load_failed'), load); });
        };
        load();

        return function () {
            view.alive = false;
            head.more.hidden = false;
            doc.body.removeAttribute('data-studio-wide-panel');
            if (view.off) view.off();
        };
    }

    S.layerCode = {
        panels: panels,
        el: h,
        register: function (spec) { panels[spec.layer] = mount.bind(null, spec); },
    };
})(window);
