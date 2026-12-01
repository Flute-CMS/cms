// @ts-check
/**
 * Style tab, frame half: the layout axes of the theme the canvas shows (each theme keeps its own) and the site brand,
 * both through studio.frame; each change reloads the canvas. A canvas switched to another theme brings that theme's axes.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.styleFrame || !S.style) return;

    var C = S.controls;
    var boot = S.boot || {};
    var frame = boot.frame || {};
    /** @type {Record<string, (value: unknown) => void>} */
    var setters = {};
    /** @type {(action: string, data: Record<string, unknown>) => Promise<void>} */
    var write;

    /** @param {string} key @param {unknown} value */
    function send(key, value) {
        return write('update', { key: key, value: typeof value === 'boolean' ? (value ? '1' : '0') : String(value) });
    }

    /** @param {string} key @param {string} label */
    function media(key, label) {
        var shown = '';
        /** @param {string} value */
        var build = function (value) {
            return S.fields.control({ key: key, type: 'image', label: label }, value, function (next) {
                shown = String(next || '');
                send(key, shown);
            });
        };
        var el = build('');

        setters[key] = function (value) {
            var next = typeof value === 'string' ? value : '';

            if (next === shown) return;
            shown = next;
            var fresh = build(next);

            el.replaceWith(fresh);
            el = fresh;
        };

        return el;
    }

    /** Written on change only: every frame write reloads the canvas. @param {string} key @param {string} label @param {string} [placeholder] */
    function text(key, label, placeholder) {
        var box = global.document.createElement('div');
        var name = global.document.createElement('label');
        var input = global.document.createElement('input');

        box.className = 'studio-style__field';
        name.className = 'studio-prop__label';
        name.textContent = label;
        input.className = 'input';
        input.type = 'text';
        input.id = 'studio-style-' + key.replace(/\W/g, '-');
        if (placeholder) input.placeholder = placeholder;
        name.htmlFor = input.id;
        input.addEventListener('change', function () { send(key, input.value.trim()); });
        setters[key] = function (value) {
            if (global.document.activeElement !== input) input.value = typeof value === 'string' ? value : '';
        };
        box.append(name, input);

        return box;
    }

    /** @param {string} key @param {string} label */
    function toggle(key, label) {
        var root = C.toggle({ label: label, checked: false, onChange: function (on) { send(key, on); } });

        setters[key] = function (value) { root.setValue(value === true); };

        return root;
    }

    /** Tiles when the theme gives every option a glyph, as the block's Вид tab draws its choices. @param {string} key @param {any} field */
    function choice(key, field) {
        var labels = field.labels || {};
        var icons = field.icons || {};
        var options = (field.options || []).map(function (/** @type {unknown} */ v) { return { value: String(v), label: labels[String(v)] || String(v), icon: icons[String(v)] }; });
        var drawn = options.length > 1 && options.every(function (/** @type {{icon?: string}} */ o) { return !!o.icon; });
        var control = (drawn ? C.segment : C.choice)({ value: '', options: options, onChange: function (value) { send(key, value); } });
        var row = C.row(field.label, control);

        if (drawn) control.classList.add('studio-seg--tiles');
        row.setAttribute('data-style-row', key);
        setters[key] = function (value) { control.setValue(String(value)); };

        return row;
    }

    /** @param {string} key @param {any} field @returns {HTMLElement} */
    function control(key, field) {
        if (field.type === 'toggle') return toggle(key, field.label);
        if (field.type === 'media') return media(key, field.label);
        if (field.type === 'link') return text(key, field.label);

        return choice(key, field);
    }

    /** @type {HTMLButtonElement | null} */
    var resetAll = null;
    /** @type {Record<string, HTMLElement>} */
    var rows = {};
    /** @type {HTMLElement | null} */
    var brandRoot = null;
    /** @type {HTMLElement | null} */
    var axesBody = null;
    /** The theme whose axes are drawn. */
    var shown = '';

    /** The canvas's theme ('' = the site's own): the server answers for it, never for the shell's. */
    function canvasTheme() {
        return new URL(global.location.href).searchParams.get('studio_theme') || '';
    }

    /** Draws the axes of the theme in `state`. @param {any} state */
    function fill(state) {
        var schema = state.schema || {};
        var keys = Object.keys(schema);
        var line = global.document.createElement('p');

        if (!axesBody || !resetAll) return;
        frame = Object.assign({}, frame, { schema: schema });
        shown = state.theme || '';
        Object.keys(rows).forEach(function (key) { delete setters[key]; });
        rows = {};
        line.className = 'studio-prop__hint studio-style__frame-theme';
        line.textContent = S.t('style.frame_for', { name: state.name || shown });
        axesBody.replaceChildren(line);
        keys.forEach(function (key) {
            var node = control(key, schema[key]);

            node.setAttribute('data-style-key', key);
            rows[key] = node;
            /** @type {HTMLElement} */ (axesBody).append(node);
        });
        if (!keys.length) {
            var empty = global.document.createElement('p');

            empty.className = 'studio-style__empty';
            empty.textContent = S.t('style.frame_empty');
            axesBody.append(empty);
        }
        axesBody.append(resetAll);
    }

    /** Logo previews sit on the site's own two backgrounds. */
    function paintBrand() {
        var theme = boot.theme || {};
        var look = (theme.looks || {})[theme.preset] || {};

        if (!brandRoot) return;
        var style = brandRoot.style;

        ['light', 'dark'].forEach(function (scheme) {
            var bg = (look[scheme] || [])[0];

            if (bg) style.setProperty('--logo-bg-' + scheme, bg);
        });
    }

    /** @param {any} state */
    function render(state) {
        var brand = state.brand || {};

        if (state.schema && (state.theme || '') !== shown) fill(state);
        // Only the theme's own values can be taken back; the brand is the site's and stays.
        if (resetAll) resetAll.hidden = !state.own;
        paintBrand();

        S.store.set({ frame: state.values || {} }); // Structure reads the layout axes from here

        Object.keys(state.values || {}).forEach(function (key) {
            if (setters[key]) setters[key](state.values[key]);
        });
        Object.keys(frame.schema || {}).forEach(function (key) {
            var when = frame.schema[key].when;
            var row = rows[key];

            if (when && row) row.hidden = Object.keys(when).some(function (other) { return (state.values || {})[other] !== when[other]; });
        });
        ['name', 'show_name', 'logo_dark', 'logo_light'].forEach(function (field) {
            var setter = setters['brand.' + field];

            if (setter) setter(field === 'show_name' ? brand[field] === true : brand[field] || '');
        });
    }

    /** @param {HTMLElement} host */
    function mount(host) {
        var reset = /** @type {HTMLButtonElement} */ (global.document.createElement('button'));
        /** @type {{ root: HTMLElement, body: HTMLElement }} */
        var axes;
        /** @type {{ root: HTMLElement, body: HTMLElement }} */
        var brand;

        reset.type = 'button';
        reset.className = 'button button--sm button--ghost studio-style__frame-reset';
        reset.textContent = S.t('style.reset_frame');
        reset.hidden = true;
        reset.addEventListener('click', function () { write('reset', {}); });
        resetAll = reset;
        axes = C.section({ title: S.t('style.sec_frame') });
        axesBody = axes.body;
        brand = C.section({ title: S.t('style.sec_brand') });
        brandRoot = brand.root;
        brand.root.setAttribute('data-style-brand', '');

        if (!boot.can || !boot.can.theme) return;
        write = S.style.layer('frame', 'studio.frame', render, function () { return { theme: canvasTheme() }; });
        fill(frame);
        brand.body.append(
            text('brand.name', S.t('style.brand_name'), S.t('style.brand_name_empty')),
            toggle('brand.show_name', S.t('style.show_name')),
            logo('brand.logo_dark', S.t('style.logo_dark'), 'dark'),
            logo('brand.logo_light', S.t('style.logo_light'), 'light'),
            hint(S.t('style.logo_hint')),
        );
        [axes, brand].forEach(function (sec) {
            sec.root.classList.add('studio-style__section');
            host.append(sec.root);
        });
        render(frame);
    }

    /** @param {string} key @param {string} label @param {string} scheme */
    function logo(key, label, scheme) {
        var box = global.document.createElement('div');

        box.className = 'studio-style__logo';
        box.setAttribute('data-logo-on', scheme);
        box.appendChild(media(key, label));

        return box;
    }

    /** @param {string} line */
    function hint(line) {
        var p = global.document.createElement('p');

        p.className = 'studio-prop__hint';
        p.textContent = line;

        return p;
    }

    /** Scrolls the Style tab to the brand and puts the caret in its name (the logo block's card sends people here). @param {string} part */
    function reveal(part) {
        var target = part === 'brand' ? brandRoot : null;
        var input = target && /** @type {HTMLInputElement | null} */ (target.querySelector('input[type="text"]'));

        if (!target) return;
        target.scrollIntoView({ block: 'start', behavior: global.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        if (input) input.focus({ preventScroll: true });
    }

    /** The canvas now shows another theme: draw its axes and values. */
    function retheme() {
        if (!write) return;
        S.wire.call('studio.frame', 'state', { theme: canvasTheme() }).then(function (answer) {
            var state = answer.events['studio:frame.state'];

            if (state) render(state);
        });
    }

    S.styleFrame = { mount: mount, reveal: reveal, retheme: retheme };
})(window);
