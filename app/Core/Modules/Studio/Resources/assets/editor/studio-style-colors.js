// @ts-check
/**
 * Style tab, colours: one row per token (both schemes in one popover) and the page background. Writes go through the theme layer.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.style || S.style.colors) return;

    var C = S.controls;
    var doc = global.document;
    var HEX = /^#[0-9a-f]{6}$/i;
    var SCHEMES = ['light', 'dark'];
    var ANGLES = [0, 45, 90, 135, 180, 225, 270, 315];
    var probe = /** @type {HTMLCanvasElement} */ (doc.createElement('canvas')).getContext('2d', { willReadFrequently: true });

    /** @typedef {(action: string, data: Record<string, unknown>) => Promise<void>} Write */

    /** @param {string} tag @param {string} [cls] */
    function make(tag, cls) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;

        return node;
    }

    /** '' when the picker can't show it; a `var(--x)` is read from `vars`. @param {unknown} value @param {Record<string, string>} [vars] */
    function hex(value, vars) {
        var v = String(value || '').trim();
        var ref = /^var\((--[\w-]+)\)$/.exec(v);

        if (ref && vars) v = String(vars[ref[1]] || '').trim();
        if (HEX.test(v)) return v.toLowerCase();
        if (!probe || !v || !global.CSS.supports('color', v)) return '';
        // Paint it and read the pixel back: oklch, rgb(), named colours all land in sRGB bytes.
        probe.clearRect(0, 0, 1, 1);
        probe.fillStyle = v;
        probe.fillRect(0, 0, 1, 1);
        var px = probe.getImageData(0, 0, 1, 1).data;

        return px[3] === 255 ? '#' + [px[0], px[1], px[2]].map(function (n) { return n.toString(16).padStart(2, '0'); }).join('') : '';
    }

    /** A token value is either one value for both schemes or a `{light, dark}` branch. @param {any} value @param {string} scheme */
    function side(value, scheme) {
        return value && typeof value === 'object' && ('light' in value || 'dark' in value) ? value[scheme] : value;
    }

    /** @param {HTMLElement & { setValue(v: string): void }} picker @param {string} value */
    function show(picker, value) {
        if (value && picker.getAttribute('data-value') !== value) picker.setValue(value);
    }

    /** @param {string} label @param {(scheme: string, hex: string) => void} onChange @param {string[]} [names] */
    function pair(label, onChange, names) {
        var box = make('div', 'studio-style__pair studio-style__pair--swatches');
        /** @type {Record<string, HTMLElement & { setValue(v: string): void }>} */
        var pickers = {};

        SCHEMES.forEach(function (scheme, i) {
            var name = names ? names[i] : S.t('style.' + scheme);
            var picker = C.color({ label: label + ' · ' + name, value: '#000000', onChange: function (value) { onChange(scheme, value); } });
            var trigger = picker.querySelector('[data-color-picker-trigger]');

            // Swatch only: the trigger names itself; the tooltip says which of the two it is.
            if (trigger) {
                trigger.setAttribute('aria-label', label + ' · ' + name);
                trigger.setAttribute('data-tooltip', name);
            }
            picker.classList.add('color-picker--compact');
            picker.setAttribute('data-style-scheme', scheme);
            pickers[scheme] = picker;
            box.append(picker);
        });

        return { el: box, pickers: pickers };
    }

    /** The scheme the canvas shows (else the editor's own): the popover opens on it. */
    function shownScheme() {
        var now = S.style.scheme ? S.style.scheme() : '';

        return now || (doc.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
    }

    /**
     * One token = one row: split chip, label, the hex of the editor's scheme and a changed dot.
     * The popover gains a scheme segment and a per-scheme reset, so both schemes are edited in one place.
     * @param {Write} write @param {string} token @param {string} label
     */
    function tokenRow(write, token, label) {
        var box = make('div', 'studio-token');
        var scheme = 'light';
        /** @type {Record<string, string>} */
        var values = { light: '', dark: '' };
        /** @type {string[]} */
        var changed = [];
        var picker = C.color({ label: label, value: '', onChange: function (value) { write('update', { control: token, value: value, scheme: scheme }); } });
        var trigger = /** @type {HTMLElement} */ (picker.querySelector('[data-color-picker-trigger]'));
        var name = /** @type {HTMLElement} */ (picker.querySelector('[data-slot="label"]'));
        var panel = /** @type {HTMLElement} */ (picker.querySelector('[data-color-picker-popover] > *'));
        var chip = make('span', 'studio-token__chip');
        var dot = make('span', 'studio-token__dot');
        /** @type {Record<string, HTMLElement>} */
        var halves = {};
        /** @type {Record<string, HTMLElement>} */
        var hexes = {};
        var schemes = C.segment({
            value: scheme,
            options: SCHEMES.map(function (s) { return { value: s, label: S.t('style.' + s) }; }),
            // A pending edit belongs to the scheme it was made in.
            onChange: function (value) { picker.flush(); scheme = value; paint(); },
        });
        var reset = /** @type {HTMLButtonElement} */ (make('button', 'button button--ghost button--sm studio-token__reset'));

        schemes.setAttribute('aria-label', S.t('style.scheme'));
        chip.setAttribute('aria-hidden', 'true');
        SCHEMES.forEach(function (s) {
            halves[s] = chip.appendChild(make('span'));
            hexes[s] = make('span', 'studio-token__hex studio-token__hex--' + s);
            hexes[s].setAttribute('aria-hidden', 'true');
        });
        dot.setAttribute('aria-hidden', 'true');
        trigger.prepend(chip);
        trigger.append(hexes.light, hexes.dark, dot);
        reset.type = 'button';
        reset.textContent = S.t('style.reset');
        reset.setAttribute('data-style-reset', token);
        reset.addEventListener('click', function () {
            // Focus leaves the button before it hides, so Esc still finds the popover.
            var on = /** @type {HTMLElement | null} */ (schemes.querySelector('[aria-pressed="true"]'));

            if (on) on.focus();
            write('reset', { control: token, scheme: scheme });
        });
        panel.prepend(schemes);
        panel.append(reset);
        if (S.style.typedCheck) S.style.typedCheck(panel);
        // Opening starts on the editor's scheme; this runs before the kit's document-level click opens it.
        trigger.addEventListener('click', function () {
            if (trigger.getAttribute('aria-expanded') === 'true') return;
            scheme = shownScheme();
            schemes.setValue(scheme);
            paint();
        });
        // The kit focuses the popover's first button; the pressed scheme is the one to land on.
        picker.querySelector('[data-color-picker-popover]')?.addEventListener('toggle', function (event) {
            var on = /** @type {HTMLElement | null} */ (schemes.querySelector('[aria-pressed="true"]'));

            if (/** @type {any} */ (event).newState === 'open' && on) on.focus();
        });
        // Full name as a tooltip only when the label is cut (before the tooltip engine reads it).
        trigger.addEventListener('pointerover', function () {
            if (name.scrollWidth > name.clientWidth) trigger.setAttribute('data-tooltip', label);
            else trigger.removeAttribute('data-tooltip');
        });
        box.setAttribute('data-style-control', token);
        box.append(picker);

        function paint() {
            show(picker, values[scheme]);
            reset.hidden = changed.indexOf(scheme) === -1;
        }

        return {
            el: box,
            /** @param {any} state */
            render: function (state) {
                var edited = (state.changed || {})[token];

                changed = Array.isArray(edited) ? edited : [];
                SCHEMES.forEach(function (s) {
                    var vars = (state.vars && state.vars[s]) || {};

                    values[s] = hex(vars['--' + token.replace(/\./g, '-')], vars);
                    halves[s].style.setProperty('--swatch', values[s] || 'transparent');
                    hexes[s].textContent = values[s].toUpperCase();
                    box.setAttribute('data-style-' + s, values[s]);
                });
                box.toggleAttribute('data-style-changed', changed.length > 0);
                if (changed.length) trigger.setAttribute('aria-description', S.t('style.changed'));
                else trigger.removeAttribute('aria-description');
                paint();
            },
        };
    }

    /** @param {HTMLElement} root */
    function arrows(root) {
        root.addEventListener('keydown', function (event) {
            var key = /** @type {KeyboardEvent} */ (event).key;
            var target = /** @type {Element} */ (event.target);

            if ((key !== 'ArrowDown' && key !== 'ArrowUp') || !target.matches('.studio-token [data-color-picker-trigger]')) return;
            var rows = Array.prototype.filter.call(root.querySelectorAll('.studio-token [data-color-picker-trigger]'), function (/** @type {HTMLElement} */ t) { return t.offsetParent !== null; });
            var next = rows[rows.indexOf(target) + (key === 'ArrowDown' ? 1 : -1)];

            if (!next) return;
            event.preventDefault();
            next.focus();
        });
    }

    /** @param {Write} write @param {any} info */
    function background(write, info) {
        var sub = C.section({ title: S.t('style.background'), collapsible: true });
        var scheme = 'light';
        /** @type {any} */
        var last = { vars: {}, values: {} };
        var angle = '180';
        /** @type {Record<string, string>} gradient ends as shown: `light` = start, `dark` = end */
        var ends = { light: '', dark: '' };
        var picture = { url: '', fit: 'cover', opacity: 100 };

        function gradient() {
            var g = side(last.values['background.gradient'], scheme);

            return g && Array.isArray(g.stops) && g.stops.length >= 2 ? g : { type: 'linear', angle: 180, stops: [{ pos: 0 }, { pos: 100 }] };
        }

        /** The other end keeps its stored value, `var(--…)` references included. @param {string} [touched] */
        function sendGradient(touched) {
            var g = gradient();
            var stops = g.stops.map(function (/** @type {any} */ s) { return Object.assign({}, s); });
            var first = stops[0];
            var end = stops[stops.length - 1];

            if (touched === 'light' || !first.color) first.color = ends.light;
            if (touched === 'dark' || !end.color) end.color = ends.dark;
            if (!first.color || !end.color) return;
            write('update', { control: 'background.gradient', scheme: scheme, value: JSON.stringify({ type: g.type, angle: Number(angle), stops: stops }) });
        }

        function sendPicture() {
            write('update', { control: 'background.image', scheme: scheme, value: JSON.stringify(picture) });
        }

        var schemes = C.segment({
            label: S.t('style.scheme'),
            value: scheme,
            options: SCHEMES.map(function (s) { return { value: s, label: S.t('style.' + s) }; }),
            onChange: function (value) { scheme = value; paint(); },
        });
        var type = C.choice({
            label: info.label,
            value: 'solid',
            options: (info.options || []).map(function (/** @type {string} */ v) { return { value: v, label: (info.labels || {})[v] || v }; }),
            onChange: function (value) { write('update', { control: 'background.type', value: value, scheme: scheme }); },
        });
        // The gradient's two ends reuse the pair: its `light` picker is the start, `dark` the end.
        var colors = pair((info.labels || {}).gradient || '', function (end, value) { ends[end] = value; sendGradient(end); }, [S.t('style.gradient_from'), S.t('style.gradient_to')]);
        var endsRow = C.row((info.labels || {}).gradient || '', colors.el);
        var angles = C.select({
            label: S.t('style.angle'),
            value: angle,
            options: ANGLES.map(function (a) { return { value: String(a), label: a + '°' }; }),
            onChange: function (value) { angle = value; sendGradient(); },
        });
        var fit = C.choice({
            label: S.t('style.fit'),
            value: picture.fit,
            options: Object.keys(info.fits || {}).map(function (v) { return { value: v, label: info.fits[v] }; }),
            onChange: function (value) { picture.fit = value; sendPicture(); },
        });
        var media = S.fields.control({ key: 'background.image', type: 'image', label: (info.labels || {}).image || '' }, '', onPicture);

        /** @param {unknown} url */
        function onPicture(url) {
            picture.url = String(url || '');
            sendPicture();
        }

        type.setAttribute('data-style-control', 'background.type');
        endsRow.setAttribute('data-style-control', 'background.gradient');
        sub.body.append(schemes, type, endsRow, angles, media, fit);

        function paint() {
            var vars = (last.vars && last.vars[scheme]) || {};
            var kind = String(vars['--background-type'] || 'solid');
            var g = gradient();
            var img = side(last.values['background.image'], scheme) || {};
            var url = String(img.url || '');

            type.setValue(kind);
            ends = {
                light: hex(g.stops[0].color, vars) || hex(vars['--background'], vars),
                dark: hex(g.stops[g.stops.length - 1].color, vars) || hex(vars['--surface'], vars),
            };
            show(colors.pickers.light, ends.light);
            show(colors.pickers.dark, ends.dark);
            angle = String(Math.round(Number(g.angle) || 0));
            angles.setValue(angle);
            picture = { url: url, fit: img.fit === 'tile' ? 'tile' : 'cover', opacity: Number(img.opacity) >= 0 ? Number(img.opacity) : 100 };
            fit.setValue(picture.fit);
            if (media.getAttribute('data-shown') !== url) {
                var fresh = S.fields.control({ key: 'background.image', type: 'image', label: (info.labels || {}).image || '' }, url, onPicture);

                fresh.setAttribute('data-shown', url);
                media.replaceWith(fresh);
                media = fresh;
            }
            endsRow.hidden = kind !== 'gradient';
            angles.hidden = kind !== 'gradient' || g.type === 'radial';
            [media, fit].forEach(function (el) { el.hidden = kind !== 'image'; });
        }

        return {
            el: sub.root,
            /** @param {any} state */
            render: function (state) {
                last = { vars: state.vars || {}, values: state.values || {} };
                paint();
            },
        };
    }

    /**
     * Colours: one collapsible group per colour family (the first open) and the page background.
     * @param {Write} write @param {any} theme
     */
    function build(write, theme) {
        var sec = C.section({ title: S.t('style.sec_colors') });
        var groups = theme.colors || {};
        var contrast = S.style.contrast ? S.style.contrast(write) : null;
        /** @type {{ render(state: any): void }[]} */
        var parts = [];
        /** @type {any} */
        var last = null;

        if (contrast) {
            sec.body.append(contrast.el);
            parts.push(contrast);
            if (S.style.onScheme) S.style.onScheme(function () { if (last && contrast) contrast.render(last); });
        }

        Object.keys(groups).forEach(function (group, i) {
            var sub = C.section({ title: S.t('style.colors_' + group), collapsible: true, open: i === 0 });
            var count = make('span', 'studio-sec__count');

            count.textContent = String(Object.keys(groups[group]).length);
            /** @type {Element} */ (sub.root.querySelector('.studio-sec__title')).after(count);

            Object.keys(groups[group]).forEach(function (token) {
                var row = tokenRow(write, token, groups[group][token]);

                sub.body.append(row.el);
                parts.push(row);
            });
            sub.root.setAttribute('data-style-group', group);
            sec.body.append(sub.root);
        });
        arrows(sec.body);
        if (theme.background && (theme.locked || []).indexOf('background.type') === -1) {
            var bg = background(write, theme.background);

            sec.body.append(bg.el);
            parts.push(bg);
        }

        return {
            root: sec.root,
            /** @param {any} state */
            render: function (state) {
                last = state;
                parts.forEach(function (p) { p.render(state); });
            },
        };
    }

    S.style.colors = build;
})(window);
