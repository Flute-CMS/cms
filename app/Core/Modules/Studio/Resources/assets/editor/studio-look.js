// @ts-check
/**
 * Вид tab of the inspector: variant (shipped + forked), look axes with reset, show/hide, audience and
 * device rules, and, with the `sections.css` right, the block's classes + CSS. A segment click keeps
 * focus in the inspector, so after each op the tab asks the host to re-render (`inspector.refresh`),
 * which also puts a refused value back.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.look || !S.inspector) return;

    var doc = global.document;
    var boot = S.boot || {};
    var AUTHS = ['all', 'guest', 'auth'];
    var DEVICES = ['all', 'mobile', 'tablet', 'desktop'];
    /** @type {Record<string, string>} */
    var DEVICE_ICONS = { all: 'device', mobile: 'phone', tablet: 'tablet', desktop: 'desktop' };
    // A picture of each value's result; an axis or value not listed keeps its word only.
    /** @type {Record<string, Record<string, string>>} */
    var GLYPHS = {
        width: { narrow: 'ax-narrow', normal: 'ax-normal', wide: 'ax-wide', full: 'ax-full' },
        rhythm: { s: 'ax-dense-s', m: 'ax-dense-m', l: 'ax-dense-l', xl: 'ax-dense-xl' },
        align: { start: 'ax-start', center: 'ax-center' },
        titleScale: { m: 'ax-h3', l: 'ax-h2', xl: 'ax-h1' },
        surface: { none: 'ax-none', soft: 'ax-soft', accent: 'ax-accent' },
        media: { none: 'ax-none', top: 'ax-top', side: 'ax-side', background: 'ax-background' },
        radius: { s: 'ax-corner-s', m: 'ax-corner-m', l: 'ax-corner-l' },
        divider: { none: 'ax-none', line: 'ax-line', slope: 'ax-slope' },
    };
    // What a value does differently at phone width, said under its row.
    /** @type {Record<string, string>} */
    var PHONE = { media: 'side' };
    // Headings for the look axes; an axis no group names goes under the last one.
    var GROUPS = [
        { name: 'size', axes: ['width', 'rhythm'] },
        { name: 'text', axes: ['align', 'titleScale'] },
        { name: 'surface', axes: ['surface', 'media', 'radius', 'divider'] },
        { name: 'motion', axes: ['effect'], rest: true },
    ];
    var seq = 0;
    /** A refused CSS edit, kept so the re-render shows the author's buffer and the reason, not the stored CSS. */
    var draft = /** @type {{ key: StudioDocKey, id: string, classes: string, css: string, message: string } | null} */ (null);
    /** «Классы и CSS» as the author last left it, for one block. */
    var opened = /** @type {{ id: string, open: boolean } | null} */ (null);

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function node(tag, cls, text) {
        var el = doc.createElement(tag);

        if (cls) el.className = cls;
        if (text) el.textContent = text;

        return el;
    }

    /** @param {string} key @param {string} text @param {{value: string, label?: string, icon?: string, tip?: string}[]} options @param {string} value @param {(v: string) => void} pick @param {HTMLButtonElement} [reset] */
    function choiceRow(key, text, options, value, pick, reset) {
        var drawn = options.every(function (o) { return !!o.icon && !!o.label; });
        // Glyph over the word: the word may wrap, never cut, and the row reads without hovering.
        var control = drawn ? S.controls.segment({ options: options, value: value, onChange: pick }) : S.controls.choice({ options: options, value: value, onChange: pick });
        var row;

        if (drawn) control.classList.add('studio-seg--tiles');
        row = S.controls.row(text, control, reset);

        row.setAttribute('data-studio-look', key);

        return row;
    }

    /** @param {StudioDocKey} key @param {any} block */
    function variants(key, block) {
        var names = Object.assign({}, block.variants || {}, { default: S.t('look.variant_default') });
        var options = ['default'].concat(Object.keys(names).filter(function (v) { return v !== 'default'; }));
        var part = S.controls.section({ title: S.t('look.groups.variant') });
        var wrap = node('div', 'studio-field');
        var ctl;

        if (options.length < 2) return null;
        ctl = S.controls.select({
            value: block.variant || 'default',
            options: options.map(function (v) { return { value: v, label: String(names[v]) }; }),
            onChange: function (value) { send(key, 'variant', { section: block.id, variant: value }); },
        });
        /** @type {HTMLElement} */ (ctl.querySelector('[data-choice-trigger]')).setAttribute('aria-label', S.t('look.variant'));
        wrap.setAttribute('data-studio-field', 'variant');
        wrap.appendChild(ctl);
        part.body.appendChild(wrap);

        return part.root;
    }

    /** @param {StudioDocKey} key @param {string} op @param {Record<string, unknown>} data */
    function send(key, op, data) {
        S.ops.apply(key, op, data).then(function () { S.inspector.refresh(); });
    }

    /** The editor's own word for an axis or its value, else the boot label. @param {string} path @param {string} fallback */
    function word(path, fallback) {
        var text = S.t('look.' + path);

        return text && text !== 'look.' + path ? text : fallback;
    }

    /** A small «Сбросить» that is there only while the value is the block's own. @param {() => void} run @param {boolean} on */
    function resetButton(run, on) {
        var b = /** @type {HTMLButtonElement} */ (node('button', 'button button--sm button--ghost studio-look__reset', S.t('look.reset')));

        b.type = 'button';
        b.addEventListener('click', run);
        b.toggleAttribute('data-off', !on);

        return b;
    }

    /** Axes under plain headings, each with one line on what it changes; «Сбросить всё» once anything is set. @param {StudioDocKey} key @param {any} block */
    function axes(key, block) {
        var names = Object.keys(block.axes || {});
        var changed = (block.changed || []).filter(function (/** @type {string} */ a) { return names.indexOf(a) !== -1; });
        /** @type {HTMLElement[]} */
        var out = [];

        GROUPS.forEach(function (group) {
            var mine = names.filter(function (a) { return group.axes.indexOf(a) !== -1 || (group.rest && !GROUPS.some(function (g) { return g.axes.indexOf(a) !== -1; })); });
            var part = S.controls.section({ title: S.t('look.groups.' + group.name) });

            if (!mine.length) return;
            mine.forEach(function (axis) {
                var meta = (boot.axes && boot.axes[axis]) || { label: axis, options: {} };
                var reset = resetButton(function () { send(key, 'axis-reset', { section: block.id, axis: axis }); }, changed.indexOf(axis) !== -1);
                var options = block.axes[axis].map(function (/** @type {string} */ v) {
                    return { value: v, label: word('values.' + axis + '.' + v, String((meta.options && meta.options[v]) || v)), icon: (GLYPHS[axis] || {})[v] };
                });
                var row = choiceRow('axis-' + axis, word('labels.' + axis, meta.label || axis), options, String((block.values || {})[axis] || ''), function (value) {
                    send(key, 'axis', { section: block.id, axis: axis, value: value });
                }, reset);
                var hint = word('hints.' + axis, '');

                reset.setAttribute('data-studio-look-reset', axis);
                if (hint) row.appendChild(node('p', 'studio-prop__hint', hint));
                if (PHONE[axis] && block.axes[axis].indexOf(PHONE[axis]) !== -1) row.appendChild(phoneLine(S.t('look.phone.' + axis)));
                part.body.appendChild(row);
            });
            out.push(part.root);
        });
        if (out.length) {
            var all = resetButton(function () {
                S.ops.batch(key, changed.map(function (/** @type {string} */ axis) { return { op: 'axis-reset', data: { section: block.id, axis: axis } }; })).then(function () { S.inspector.refresh(); });
            }, changed.length > 1);

            all.textContent = S.t('look.reset_all');
            all.setAttribute('data-studio-look-reset-all', '');
            out[out.length - 1].appendChild(all);
        }

        return out;
    }

    /** @param {string} text */
    function phoneLine(text) {
        var line = node('p', 'studio-prop__hint studio-look__phone');

        line.append(S.icon('phone'), node('span', '', text));

        return line;
    }

    /** @param {StudioDocKey} key @param {any} block */
    function visibility(key, block) {
        var part = S.controls.section({ title: S.t('look.groups.visibility') });
        var rules = block.visibility || {};
        var auths = AUTHS.map(function (v) { return { value: v, label: S.t('look.auths.' + v) }; });
        var devices = DEVICES.map(function (v) { return { value: v, label: S.t('look.devices.' + v), icon: DEVICE_ICONS[v] }; });

        part.body.appendChild(S.fields.control({ type: 'toggle', key: 'visible', label: S.t('look.visible') }, block.hidden ? '' : '1', function () {
            S.app.act(key, block.id, 'toggle').then(function () { S.inspector.refresh(); });
        }));
        // ponytail: roles and the from/to window are kept but not editable here; add rows when authors ask.
        [['auth', 'audience', auths], ['device', 'device', devices]].forEach(function (spec) {
            var name = /** @type {string} */ (spec[0]);

            part.body.appendChild(choiceRow('vis-' + name, S.t('look.' + spec[1]), /** @type {any[]} */ (spec[2]), String(rules[name] || 'all'), function (value) {
                /** @type {Record<string, string>} */
                var patch = {};

                patch[name] = value;
                send(key, 'visibility', { section: block.id, visibility: patch });
            }));
        });

        return part.root;
    }

    /**
     * Classes + CSS (sections.css only). Both go in one `css` op on change / focus leaving / ⌘S;
     * `key` and `block.id` are captured, so a flush after the selection moved still hits this block.
     * A refused edit stays in `draft` (buffer + server reason) until a save of this block succeeds.
     * @param {StudioDocKey} key @param {any} block
     */
    function styles(key, block) {
        var held = draft && draft.key === key && draft.id === block.id ? draft : null;
        var sent = { classes: String(block.classes || ''), css: String(block.css || '') };
        var part = S.controls.section({ title: S.t('look.groups.advanced'), collapsible: true, open: !!held || (opened && opened.id === block.id ? opened.open : !!(sent.classes || sent.css)) });
        var box = part.root;
        var classes = /** @type {HTMLInputElement} */ (node('input', 'input'));
        var field = node('div', 'textfield studio-field');
        var label = /** @type {HTMLLabelElement} */ (node('label', 'label', S.t('look.classes')));
        var host = node('div', 'studio-field');
        var error = node('p', 'description studio-field__error');
        /** @type {{ value(): string }} */
        var editor;

        function flush() {
            var now = { classes: classes.value.trim(), css: editor.value() };
            var before = sent;

            if (now.classes === sent.classes && now.css === sent.css) return;
            // Unchanged since the refusal: sending it again would only repeat the same refusal.
            if (draft && draft.key === key && draft.id === block.id && draft.classes === now.classes && draft.css === now.css) return;
            sent = now;
            S.ops.apply(key, 'css', { section: block.id, classes: now.classes, css: now.css }).then(function (result) {
                var inside = box.contains(doc.activeElement);

                if (result.ok) {
                    if (draft && draft.key === key && draft.id === block.id) draft = null;
                    if (box.isConnected) S.fields.invalid(host, '');
                    // The server may drop or trim class names: show what it kept once the author is done here.
                    if (box.isConnected && !inside) S.inspector.refresh();

                    return;
                }
                if (result.status === 'stale') return;
                sent = before; // the same buffer may be sent again
                draft = { key: key, id: block.id, classes: now.classes, css: now.css, message: String(/** @type {any} */ (result).message || '') };
                if (box.isConnected) S.fields.invalid(host, draft.message);
                if (box.isConnected && !inside) S.inspector.refresh();
            });
        }

        classes.type = 'text';
        classes.id = 'studio-look-classes';
        classes.value = held ? held.classes : sent.classes;
        classes.setAttribute('data-slot', 'input');
        classes.addEventListener('change', flush);
        label.htmlFor = classes.id;
        field.setAttribute('data-studio-look', 'classes');
        field.append(label, classes);
        host.setAttribute('data-studio-look', 'css');
        host.setAttribute('data-studio-field', 'css');
        host.appendChild(node('span', 'label', S.t('look.css')));
        editor = S.codeEditor.create(host, {
            lang: 'css', value: held ? held.css : sent.css, label: S.t('look.css'), onSave: flush,
            lint: function (text) {
                return S.wire.call('studio.blocks', 'lint', { scope: 'block', css: text }).then(function (answer) {
                    var rows = answer.events['studio:blocks.lint'];

                    return rows && Array.isArray(rows.css) ? rows.css : [];
                });
            },
        });
        host.addEventListener('focusout', function (e) {
            if (!host.contains(/** @type {Node | null} */ (e.relatedTarget))) flush();
        });
        error.id = 'studio-look-error-' + ++seq;
        error.hidden = true;
        error.setAttribute('data-studio-field-error', '');
        error.setAttribute('role', 'alert');
        host.appendChild(error);
        if (held) S.fields.invalid(host, held.message);
        part.body.append(field, host);
        // Every op re-renders the tab: keep the section as the author left it.
        box.addEventListener('toggle', function () { opened = { id: block.id, open: /** @type {HTMLDetailsElement} */ (box).open }; });

        return { box: box, flush: flush };
    }

    /** @param {HTMLElement} host @param {StudioDocKey} key @param {any} block */
    function render(host, key, block) {
        var box = node('div', 'studio-look');
        var css = boot.can && boot.can.css ? styles(key, block) : null;

        /** @type {Array<HTMLElement | null>} */ ([variants(key, block)]).concat(axes(key, block), [visibility(key, block), css && css.box]).forEach(function (part) {
            if (part) box.appendChild(part);
        });
        host.appendChild(box);

        return css ? css.flush : undefined;
    }

    S.look = {};
    S.inspector.register('look', render);
})(window);
