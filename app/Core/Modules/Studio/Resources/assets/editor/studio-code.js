// @ts-check
/**
 * Code tab: the block type's template + CSS over `studio.blocks` — site-wide (`type`) or one forked
 * variant (`type@name`). Saves are layer writes: one undo entry, the canvas repaints. "Save as
 * variant…" forks the text and moves this block onto it (layer + block op = one undo step).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.code || !S.inspector || !S.codeParts) return;

    var doc = global.document;
    var EVENT = 'studio:blocks.state';
    /** The host re-renders the tab on every selection/revision move. @type {Record<string, {template: string, css: string}>} */
    var buffers = {};

    /** @param {string} tag @param {string} [cls] @param {string} [text] @returns {HTMLElement} */
    function h(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** @param {string} kind @param {string} label @param {string} [glyph] @returns {HTMLButtonElement} */
    function button(kind, label, glyph) {
        var el = /** @type {HTMLButtonElement} */ (h('button', 'button button--' + kind + ' button--sm'));

        el.type = 'button';
        if (glyph) el.appendChild(S.icon(glyph));
        el.appendChild(h('span', '', label));

        return el;
    }

    /** @param {string} text @param {string} [glyph] @param {boolean} [danger] */
    function chip(text, glyph, danger) {
        var el = h('span', 'chip chip--soft chip--sm chip--' + (danger ? 'danger' : 'default'));

        if (glyph) el.appendChild(S.icon(glyph));
        el.appendChild(h('span', 'chip__label', text));

        return el;
    }

    /** @param {any} block */
    function keyOf(block) {
        return (Array.isArray(block.forked) ? block.forked : []).indexOf(block.variant) !== -1 ? block.type + '@' + block.variant : block.type;
    }

    /** @param {number} revision */
    function adopt(revision) {
        S.store.set({ layers: Object.assign({}, S.store.get().layers, { blocks: revision }) });
    }

    /** @param {string} type @returns {Promise<any>} */
    function read(type) {
        return S.wire.call('studio.blocks', 'read', { type: type }).then(function (answer) {
            if (!answer.ok && !answer.events[EVENT]) throw answer;

            return answer.events[EVENT] && typeof answer.events[EVENT].template === 'string' ? answer.events[EVENT] : null;
        });
    }

    /** @param {any} sheet @param {string} key @returns {{template: string, css: string}} */
    function storedOf(sheet, key) {
        var entry = sheet.override && sheet.override[key];
        return entry ? { template: String(entry.template || ''), css: String(entry.css || '') } : { template: sheet.template, css: '' };
    }

    /** @param {HTMLElement} host @param {StudioDocKey} docKey @param {any} block @param {any} sheet @param {{alive: boolean, off: (() => void) | null}} view */
    function build(host, docKey, block, sheet, view) {
        var key = keyOf(block);
        var type = (S.boot.types || {})[block.type] || {};
        var forkLabel = (block.variants || {})[block.variant] || block.variant;
        var stored = storedOf(sheet, key);
        var start = buffers[key] || stored;
        var shownRevision = sheet.revision;
        var busy = false;
        // Only the latest read paints: an older answer arriving last is stale.
        var reads = 0;
        var hooks = h('div', 'studio-code__hooks');
        var hookList = h('div', 'studio-code__chips');
        var alert = h('p', 'studio-code__alert');
        var note = h('p', 'studio-code__note');
        var save = button('primary', S.t('code.save'), 'save');
        var fork = button('secondary', S.t('code.save_variant'));
        var reset = button('ghost', S.t('tip.reset'), 'reset');
        var actions = h('div', 'studio-code__actions');
        var markupBox = h('div', 'studio-code__block');
        var cssBox = h('div', 'studio-code__block');
        var forks = h('section', 'studio-code__inserts');
        var lint = h('span', 'studio-code__lint');
        var saveTip = h('span', 'studio-code__save');
        var draft = S.codeDraft.line(onSave, function () { markup.set(stored.template); styles.set(stored.css); });
        var fresh = S.codeParts.fresh(function () { onSave(true); });
        /** @type {Record<'template' | 'css', StudioLintCounts>} */
        var found = { template: { errors: 0, warnings: 0, first: '' }, css: { errors: 0, warnings: 0, first: '' } };
        var source = (type.fields || []).find(function (/** @type {any} */ f) { return f.code === 'html'; });

        // Drawn by its view only: no template to start from. A raw-HTML block's markup is its own field.
        if (!sheet.template && !(sheet.override && sheet.override[key]) && source) {
            S.codeParts.raw(host, source);
            return;
        }

        lint.setAttribute('role', 'status');
        lint.setAttribute('data-studio-code-lint', '');
        alert.setAttribute('role', 'alert');
        note.setAttribute('role', 'status');
        alert.hidden = note.hidden = true;
        [[save, 'save'], [fork, 'fork'], [reset, 'reset'], [hooks, 'hooks'], [alert, 'alert'], [forks, 'forks']].forEach(function (pair) {
            /** @type {HTMLElement} */ (pair[0]).setAttribute('data-studio-code-' + pair[1], '');
        });
        hooks.append(h('h3', 'studio-code__label', S.t('code.hooks')), hookList);
        markupBox.append(h('h3', 'studio-code__label', S.t('code.html')));
        cssBox.append(h('h3', 'studio-code__label', S.t('code.css')));
        host.replaceChildren(
            h('p', 'studio-code__scope', key === block.type
                ? S.t('code.scope_type', { block: type.label || block.type })
                : S.t('code.scope_variant', { variant: forkLabel })),
            h('p', 'studio-code__who', S.t('inspector.code_note')),
            markupBox,
        );
        if (!sheet.template && !stored.template) markupBox.appendChild(h('p', 'studio-code__hint', S.t('code.no_template')));

        /** @param {'template' | 'css'} field */
        function linter(field) {
            return function (/** @type {string} */ text) {
                return S.wire.call('studio.blocks', 'lint', { key: key, [field]: text }).then(function (answer) {
                    var rows = answer.events['studio:blocks.lint'];

                    return rows && Array.isArray(rows[field]) ? rows[field] : [];
                });
            };
        }

        /** @param {'template' | 'css'} field */
        function counted(field) {
            return function (/** @type {StudioLintCounts} */ counts) {
                found[field] = counts;
                sync();
            };
        }

        var markup = S.codeEditor.create(markupBox, {
            lang: 'html', value: start.template, label: S.t('code.html'), keys: S.codeParts.keys(sheet),
            onInput: sync, onSave: onSave, lint: linter('template'), onDiagnostics: counted('template'),
        });

        markupBox.appendChild(hooks);
        host.appendChild(cssBox);
        var styles = S.codeEditor.create(cssBox, {
            lang: 'css', value: start.css, label: S.t('code.css'), onInput: sync, onSave: onSave, lint: linter('css'), onDiagnostics: counted('css'),
        });

        saveTip.appendChild(save);
        actions.append(saveTip, fork, reset, lint);
        // The same way out of hand-editing as the canvas toolbar's: the chat, with this block attached.
        if (S.ai) {
            var ai = button('ghost', S.t('block.ai'), 'ai');

            ai.setAttribute('data-studio-code-ai', '');
            ai.addEventListener('click', function () { S.app.act(docKey, block.id, 'ai'); });
            fork.after(ai);
        }
        host.append(draft.el, alert, note, actions, forks, fresh.el, S.codeParts.inserts(sheet, markup), S.codeParts.help());

        /** @param {string} text */
        function say(text) {
            alert.textContent = text;
            alert.hidden = !text;
        }

        function sync() {
            var now = { template: markup.value(), css: styles.value() };
            var dirty = now.template !== stored.template || now.css !== stored.css;
            var rows = S.codeParts.missing(sheet.contract, now.template);
            var gap = rows.some(function (row) { return !row.ok; });

            if (dirty) buffers[key] = now;
            else delete buffers[key];
            S.store.draft('code:' + key, dirty);
            draft.show(dirty);
            hooks.hidden = !rows.length;
            hookList.replaceChildren.apply(hookList, rows.map(function (row) {
                var el = chip(row.label, row.ok ? '' : 'missing', !row.ok);

                el.toggleAttribute('data-missing', !row.ok);
                if (!row.ok) {
                    el.setAttribute('aria-description', S.t('code.hook_missing'));
                    el.setAttribute('data-tooltip', S.t('code.hook_missing'));
                }

                return el;
            }));
            var errors = found.template.errors + found.css.errors;
            var why = found.template.first || found.css.first;

            lint.textContent = S.codeEditor.summary({ errors: errors, warnings: found.template.warnings + found.css.warnings, first: why });
            lint.toggleAttribute('data-errors', errors > 0);
            // A disabled button gets no hover: the wrapper carries the reason.
            if (errors) saveTip.setAttribute('data-tooltip', S.t('code.lint_blocked', { why: why }));
            else saveTip.removeAttribute('data-tooltip');
            save.disabled = busy || !dirty || gap || errors > 0;
            fresh.button.disabled = fork.disabled = busy || gap || errors > 0;
            fresh.show(now.template);
            reset.disabled = busy;
            [save, fork, reset, fresh.button].forEach(function (b) { S.controls.lock(b, !!S.store.get().aiBusy); });
            reset.hidden = !(sheet.override && sheet.override[key]);
        }

        /** @param {any} next @param {boolean} keep */
        function take(next, keep) {
            sheet = next;
            shownRevision = next.revision;
            stored = storedOf(next, key);
            listForks();
            if (!keep) {
                delete buffers[key];
                markup.set(stored.template);
                styles.set(stored.css);
            }
            sync();
        }

        /** @param {boolean} on */
        function setBusy(on) {
            busy = on;
            // A write outranks a read already in flight.
            if (on) reads++;
            sync();
        }

        /** @param {StudioWireAnswer} answer @param {any} state */
        function refused(answer, state) {
            if (typeof state.revision === 'number') adopt(state.revision);
            if (answer.status === 'stale') {
                var mine = ++reads;

                return read(block.type).then(function (next) {
                    if (!view.alive || !next || mine !== reads) return;
                    take(next, true);
                    note.textContent = S.t('code.stale');
                    note.hidden = false;
                });
            }
            if (state.message || state.reason) say(String(state.message || state.reason));
        }

        /** @param {string} action @param {Record<string, unknown>} data @returns {Promise<{answer: StudioWireAnswer, state: any, before: number}>} */
        function write(action, data) {
            var before = S.store.get().layers.blocks || 0;

            say('');
            note.hidden = true;
            setBusy(true);

            return S.wire.call('studio.blocks', action, Object.assign({ revision: before }, data)).then(function (answer) {
                return { answer: answer, state: answer.events[EVENT] || {}, before: before };
            }).finally(function () { if (view.alive) setBusy(false); });
        }

        /**
         * A site-wide write landed: undo entry, every document repaints, the tab shows what was stored.
         * @param {any} state @param {number} before @param {string} toast @param {boolean} [keep] another key moved: typed text stays
         */
        function landed(state, before, toast, keep) {
            if (view.alive) take(state, !!keep);
            S.ops.layer('blocks', before, state.revision);
            S.ops.repaintAll();
            S.wire.toast(S.t(toast), 'success');
        }

        /** @param {unknown} [clean] true: the block's own classes are renamed first, so the base look goes */
        function onSave(clean) {
            var asked = clean === true ? fresh.button : save;

            if (asked.disabled || asked.hasAttribute('data-studio-locked')) return;
            var label = sheet.override && sheet.override[key] ? String(sheet.override[key].label || '') : '';

            write('save', { key: key, template: markup.value(), css: styles.value(), label: label, fresh: clean === true ? 1 : 0 }).then(function (r) {
                if (r.answer.ok) landed(r.state, r.before, clean === true ? 'code.fresh_done' : 'code.saved');
                else if (view.alive) refused(r.answer, r.state);
            });
        }

        function onFork() {
            S.codeDraft.askLabel(type.label || block.type).then(function (label) {
                if (label === null || !view.alive) return;
                var name = 'v' + Date.now().toString(36);
                var text = { template: markup.value(), css: styles.value() };

                write('save', { key: block.type + '@' + name, template: text.template, css: text.css, label: label }).then(function (r) {
                    if (!r.answer.ok) return view.alive ? refused(r.answer, r.state) : undefined;
                    var step = /** @type {StudioHistoryEntry} */ ({ kind: 'layer', layer: 'blocks', before: r.before, after: r.state.revision });

                    // Not ops.layer: the layer write and the block's move onto the fork are ONE undo step.
                    delete buffers[key];
                    S.store.draft('code:' + key, false);
                    adopt(r.state.revision);
                    S.store.forget();
                    // A type retired from the palette keeps its forks off it too.
                    if (type.listed !== false && Array.isArray(S.boot.palette)) {
                        S.boot.palette.push({ type: block.type, preset: '', variant: name, label: label || name, hint: type.label || '', icon: type.icon || '', category: 'saved' });
                    }
                    return S.ops.apply(docKey, 'variant', { section: block.id, variant: name }, { record: false }).then(function (result) {
                        if (result.ok) S.history.group([step, { kind: 'doc', doc: docKey, before: result.from, after: result.revision }]);
                        else S.history.push(step);
                        S.wire.toast(S.t('code.saved'), 'success');
                        S.inspector.refresh();
                    });
                });
            });
        }

        /** The server refuses to reset a fork still in use. @param {string} target @param {string} text */
        function drop(target, text) {
            var name = target.slice(block.type.length + 1);

            S.dialog.ask({ content: text, action: S.t(target === key ? 'code.reset' : 'code.fork_remove'), danger: true }).then(function (yes) {
                if (!yes || !view.alive) return;
                write('reset', { key: target }).then(function (r) {
                    if (!r.answer.ok) return view.alive ? refused(r.answer, r.state) : undefined;
                    if (name && Array.isArray(S.boot.palette)) {
                        S.boot.palette = S.boot.palette.filter(function (/** @type {any} */ row) { return !(row.type === block.type && row.variant === name); });
                    }
                    landed(r.state, r.before, name ? 'code.fork_removed' : 'code.reset_done', target !== key);
                });
            });
        }

        /** The type's forks with Delete each (not the one this block shows: that is Reset). */
        function listForks() {
            var names = Object.keys(sheet.variants || {}).filter(function (name) { return block.type + '@' + name !== key; });

            forks.hidden = !names.length;
            forks.replaceChildren.apply(forks, [h('h3', 'studio-code__label', S.t('code.forks'))].concat(names.map(function (name) {
                var row = h('div', 'studio-code__fork');
                var remove = button('ghost', S.t('code.fork_remove'));

                remove.classList.add('studio-code__drop');

                remove.setAttribute('aria-label', S.t('code.fork_remove') + ' «' + sheet.variants[name] + '»');
                remove.setAttribute('data-studio-code-drop', name);
                remove.addEventListener('click', function () { drop(block.type + '@' + name, S.t('code.fork_confirm', { variant: sheet.variants[name] })); });
                row.append(h('span', '', sheet.variants[name]), remove);

                return row;
            })));
        }

        save.addEventListener('click', onSave);
        fork.addEventListener('click', onFork);
        reset.addEventListener('click', function () { drop(key, S.t('code.reset_confirm')); });
        var offBusy = S.store.on('aiBusy', sync);
        // Undo/redo of a blocks write moves the layer: show what is stored now (typed text stays).
        var offLayers = S.store.on('layers', function (state) {
            if (busy || (state.layers.blocks || 0) === shownRevision) return;
            shownRevision = state.layers.blocks || 0;
            var mine = ++reads;
            read(block.type).then(function (next) {
                if (view.alive && next && mine === reads) take(next, !!buffers[key]);
            });
        });
        view.off = function () { offBusy(); offLayers(); };
        listForks();
        sync();
    }

    /** @param {HTMLElement} host @param {StudioDocKey} docKey @param {any} block */
    function render(host, docKey, block) {
        /** @type {{alive: boolean, off: (() => void) | null}} */
        var view = { alive: true, off: null };
        var unknown = function () { host.replaceChildren(h('p', 'studio-code__note', S.t('code.unknown'))); };
        doc.body.setAttribute('data-studio-wide-panel', '');
        var load = function () {
            host.replaceChildren(h('p', 'studio-code__note', S.t('code.loading')));
            read(block.type).then(function (sheet) { if (view.alive) return sheet ? build(host, docKey, block, sheet, view) : unknown(); })
                .catch(function () { if (view.alive) S.codeDraft.failed(host, S.t('code.load_failed'), load); });
        };
        if (block.known === false) unknown();
        else load();

        return function () {
            view.alive = false;
            doc.body.removeAttribute('data-studio-wide-panel');
            if (view.off) view.off();
        };
    }

    S.inspector.register('code', render);
    S.code = {};
})(window);
