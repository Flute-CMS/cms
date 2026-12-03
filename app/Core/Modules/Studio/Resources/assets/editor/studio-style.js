// @ts-check
/**
 * Style tab, theme half: presets, colours, fonts and enum tokens through studio.theme; owns the site-layer writer (`S.style.layer`).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.style) return;

    var doc = global.document;
    var boot = S.boot || {};
    var C = S.controls;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function make(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text !== undefined) node.textContent = text;

        return node;
    }

    /** @param {string} name @param {number} revision */
    function adopt(name, revision) {
        S.store.set({ layers: Object.assign({}, S.store.get().layers, { [name]: revision }) });
    }

    /**
     * One site layer behind a surface; writes run one at a time against the store's revision.
     * A refusal adopts the fresh revision; any outside move of it (undo, redo) re-reads the state.
     * @param {string} name @param {string} surface @param {(state: any) => void} render
     * @param {() => Record<string, unknown>} [scope] what every read and write of it also sends (the frame's theme)
     */
    function layer(name, surface, render, scope) {
        var extra = scope || function () { return {}; };
        var event = 'studio:' + name + '.state';
        var queue = Promise.resolve();
        var shown = S.store.get().layers[name] || 0;
        // Only the latest read or write paints: an older answer arriving last is stale.
        var reads = 0;

        /** @param {any} state */
        function take(state) {
            shown = state.revision;
            render(state);
        }

        S.store.on('layers', function (state) {
            if ((state.layers[name] || 0) === shown) return;
            shown = state.layers[name] || 0;
            var mine = ++reads;
            S.wire.call(surface, 'state', extra()).then(function (answer) {
                if (mine === reads && answer.events[event]) take(answer.events[event]);
            });
        });

        /** @param {string} action @param {Record<string, unknown>} data */
        return function write(action, data) {
            queue = queue.then(function () {
                var before = S.store.get().layers[name] || 0;

                return S.wire.call(surface, action, Object.assign({ revision: before }, extra(), data)).then(function (answer) {
                    var state = answer.events[event];

                    if (!state) return;
                    reads++;
                    take(state);
                    if (state.revision === before) return;
                    if (!answer.ok) return adopt(name, state.revision);
                    S.ops.layer(name, before, state.revision);
                    if (S.app) S.app.layerChanged(name);
                });
            }).catch(function (/** @type {unknown} */ error) {
                // One failed render must not stall the writes queued behind it.
                global.console.error(error);
                S.wire.toast(S.t('status.failed'), 'error');
            });

            return queue;
        };
    }

    /** `.studio-style__section` is the e2e hook. @param {string} title @param {HTMLElement} [action] */
    function section(title, action) {
        var sec = C.section({ title: title, action: action });

        sec.root.classList.add('studio-style__section');

        return sec;
    }

    /** A small «Сбросить» shown only while the value is the site's own, the same one the Вид tab uses. @param {() => void} run */
    function resetButton(run) {
        var b = /** @type {HTMLButtonElement} */ (make('button', 'button button--sm button--ghost studio-look__reset', S.t('style.reset')));

        b.type = 'button';
        b.setAttribute('data-off', '');
        b.addEventListener('click', run);

        return b;
    }

    /** @param {HTMLButtonElement | null} button @param {boolean} on */
    function showReset(button, on) {
        if (!button) return;
        button.toggleAttribute('data-off', !on);
        button.toggleAttribute('inert', !on);
    }

    /** Name and «Сбросить» on one line, the control full width, a hint under it. @param {string} label @param {HTMLElement} control @param {string} key */
    function row(label, control, key) {
        var reset = resetButton(function () { write('reset', { control: key }); });
        var el = C.row(label, control, reset);
        var hint = S.t('style.hints.' + key.replace(/\./g, '_'));

        resets[key] = reset;
        el.setAttribute('data-style-row', key);
        if (hint.indexOf('style.hints.') !== 0) el.appendChild(make('p', 'studio-prop__hint', hint));

        return el;
    }

    var theme = boot.theme || {};
    /** @type {Record<string, any>} */
    var controls = {};
    /** @type {Record<string, HTMLButtonElement>} */
    var resets = {};
    /** @type {(action: string, data: Record<string, unknown>) => Promise<void>} */
    var write;
    /** @type {HTMLButtonElement | null} */
    var resetTheme = null;
    /** @type {Record<string, string>} slug of the off-catalogue font each select lists now */
    var extraFont = {};
    /** @type {((state: any) => void) | null} */
    var paintColors = null;

    /** Fonts grouped as the catalogue groups them, each option in its own face (where the shell has it loaded). */
    function fontOptions() {
        var groups = theme.fontGroups || {};
        /** @type {StudioSelectOption[]} */
        var out = [];

        Object.keys(groups).forEach(function (key) {
            (groups[key] || []).forEach(function (/** @type {any} */ f) {
                if (f.available !== false) out.push({ value: f.slug, label: f.family, group: S.t('style.font_groups.' + key), font: f.stack });
            });
        });

        return out;
    }

    /** @param {string} control @param {string | null} slug @param {string} stack */
    function setFont(control, slug, stack) {
        var box = controls[control];
        var list = fontOptions();
        var outside = slug && !list.some(function (o) { return o.value === slug; }) ? slug : '';

        if (outside !== (extraFont[control] || '')) {
            extraFont[control] = outside;
            box.setOptions(outside ? /** @type {StudioSelectOption[]} */ ([{
                value: outside,
                label: String(stack || outside).split(',')[0].replace(/['"]/g, '').trim() || S.t('style.font_current'),
                group: S.t('style.font_current'),
                font: stack,
            }]).concat(list) : list);
        }
        box.setValue(slug || '');
    }

    /** @param {any} state */
    function render(state) {
        var light = (state.vars && state.vars.light) || {};
        var segments = theme.segments || {};
        var changed = state.changed || {};

        theme.preset = state.preset;
        if (controls.presets) controls.presets.pick(state.preset);
        if (paintColors) paintColors(state);
        if (controls.fontBody) setFont('fontBody', state.fonts && state.fonts.fontBody, light['--font-body']);
        if (controls.fontDisplay) setFont('fontDisplay', state.fonts && state.fonts.fontDisplay, light['--font-display']);
        Object.keys(segments).forEach(function (key) {
            if (controls[key]) controls[key].setValue(String(light['--' + String(segments[key].token).replace(/\./g, '-')] || ''));
        });
        Object.keys(resets).forEach(function (key) { showReset(resets[key], !!changed[key] || !!changed[(segments[key] || {}).token]); });
        showReset(resetTheme, Object.keys(changed).length > 0);
    }

    /** Tiny corner samples on the radius options, so S / M / L read as shapes. @param {HTMLElement} control */
    function radiusSamples(control) {
        control.querySelectorAll('[data-ui-toggle][data-value]').forEach(function (button) {
            var sample = make('span', 'studio-style__radius');

            sample.setAttribute('data-radius', button.getAttribute('data-value') || '');
            sample.setAttribute('aria-hidden', 'true');
            button.insertBefore(sample, button.querySelector('.studio-seg__label'));
        });
    }

    /** Glyph over the word, as on the block's Вид tab; radius draws its own corner samples. */
    var GLYPHS = {
        shape: { rounded: 'ax-corner-m', stepped: 'ax-stepped', beveled: 'ax-beveled' },
        elevation: { none: 'ax-flat', soft: 'ax-shadow', strong: 'ax-raised' },
        density: { compact: 'ax-dense-s', normal: 'ax-dense-m', airy: 'ax-dense-l' },
        'type.scale': { compact: 'ax-text-s', normal: 'ax-text-m', large: 'ax-text-l' },
        motion: { none: 'ax-none', subtle: 'ax-subtle', lively: 'ax-lively' },
        'motion.speed': { slow: 'ax-slow', normal: 'ax-steady', fast: 'ax-fast' },
    };

    /** @param {HTMLElement} body @param {string} group */
    function enums(body, group) {
        var segments = theme.segments || {};

        Object.keys(segments).filter(function (key) { return segments[key].group === group; }).forEach(function (key) {
            var seg = segments[key];
            var glyphs = /** @type {Record<string, Record<string, string>>} */ (GLYPHS)[key] || {};
            var options = (seg.options || []).map(function (/** @type {string} */ v) {
                return { value: String(v), label: (seg.labels || {})[v] || String(v), icon: glyphs[v] };
            });
            var drawn = key === 'radius' || options.every(function (/** @type {{icon?: string}} */ o) { return !!o.icon; });

            controls[key] = (drawn ? C.segment : C.choice)({
                value: '',
                options: options,
                onChange: function (value) { write('update', { control: key, value: value }); },
            });
            if (drawn) controls[key].classList.add('studio-seg--tiles');
            if (key === 'radius') radiusSamples(controls[key]);
            var line = row(seg.label, controls[key], key);

            line.setAttribute('data-style-control', key);
            body.append(line);
        });
    }

    /** @param {string} group */
    function has(group) {
        var segments = theme.segments || {};

        return Object.keys(segments).some(function (key) { return segments[key].group === group; });
    }

    /** @param {HTMLElement} host */
    function mount(host) {
        var locked = theme.locked || [];
        var presets = theme.presets || {};
        var fonts = [['fontBody', 'style.font_body'], ['fontDisplay', 'style.font_display']].filter(function (p) { return locked.indexOf(p[0]) === -1; });
        /** @type {{ root: HTMLElement, body: HTMLElement }} */
        var sec;

        if (!boot.can || !boot.can.theme) return;
        write = layer('theme', 'studio.theme', render);
        host.classList.add('studio-style');
        // Hexes and previews follow the scheme the canvas shows.
        host.setAttribute('data-scheme', (S.style.scheme && S.style.scheme()) || (doc.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light'));
        if (S.style.onScheme) S.style.onScheme(function (now) { host.setAttribute('data-scheme', now); });

        if (Object.keys(presets).length) {
            resetTheme = resetButton(function () { write('reset', {}); });
            resetTheme.textContent = S.t('style.reset_theme');
            resetTheme.setAttribute('data-tooltip', S.t('style.reset_theme_tip'));
            sec = section(S.t('style.sec_presets'), resetTheme);
            controls.presets = /** @type {NonNullable<typeof S.style.presets>} */ (S.style.presets)(write, theme);
            sec.body.append(controls.presets.root, make('p', 'studio-style__note', S.t('style.presets_note')));
            host.append(sec.root);
        }
        if (S.style.colors) {
            var colors = S.style.colors(write, theme);

            paintColors = colors.render;
            colors.root.classList.add('studio-style__section');
            host.append(colors.root);
        }
        if (fonts.length || has('type')) {
            sec = section(S.t('style.sec_fonts'));
            fonts.forEach(function (p) {
                controls[p[0]] = C.select({ options: fontOptions(), value: '', onChange: function (slug) {
                    write('update', { control: p[0], value: slug });
                } });
                sec.body.append(row(S.t(p[1]), controls[p[0]], p[0]));
            });
            enums(sec.body, 'type');
            host.append(sec.root);
        }
        [['shape', 'style.sec_shape'], ['motion', 'style.sec_motion']].forEach(function (g) {
            if (!has(g[0])) return;
            sec = section(S.t(g[1]));
            enums(sec.body, g[0]);
            host.append(sec.root);
        });
        render(theme);
    }

    S.style = { mount: mount, layer: layer };
})(window);
