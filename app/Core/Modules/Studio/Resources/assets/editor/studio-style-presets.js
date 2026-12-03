// @ts-check
/**
 * Style tab, ready-made themes: a row per theme (a sample in its colours and heading font, the font names, its colours),
 * in the scheme the canvas shows, behind a tab per group.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.style || S.style.presets) return;

    var doc = global.document;
    var LOOK = ['--look-bg', '--look-card', '--look-text', '--look-muted', '--look-accent', '--look-on-accent'];

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function make(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text !== undefined) node.textContent = text;

        return node;
    }

    /** @param {string} stack */
    function family(stack) {
        return String(stack || '').split(',')[0].replace(/['"]/g, '').trim();
    }

    /** @param {any} preset */
    function face(preset) {
        var view = make('span', 'studio-preset__face');
        var sample = make('span', 'studio-preset__sample');
        var aa = make('span', 'studio-preset__aa', 'Аа');
        var meta = make('span', 'studio-preset__meta');
        var dots = make('span', 'studio-preset__dots');
        var fonts = [family(preset.font), family(preset.body)].filter(function (f, i, all) { return f && all.indexOf(f) === i; }).join(' · ');

        view.setAttribute('aria-hidden', 'true');
        view.setAttribute('data-radius', preset.radius || 'm');
        if (preset.font) aa.style.fontFamily = preset.font;
        ['--look-bg', '--look-card', '--look-text', '--look-accent'].forEach(function (v) {
            var dot = make('span', 'studio-preset__dot');

            dot.style.background = 'var(' + v + ')';
            dots.append(dot);
        });
        sample.append(aa, make('span', 'studio-preset__pill'));
        meta.append(make('span', 'studio-preset__name', preset.label), make('span', 'studio-preset__fonts', fonts));
        view.append(sample, meta, dots);

        return view;
    }

    /**
     * @param {(action: string, data: Record<string, unknown>) => Promise<void>} write
     * @param {any} theme
     */
    function build(write, theme) {
        var presets = theme.presets || {};
        var groups = theme.groups || {};
        var root = make('div');
        var grid = make('div', 'studio-style__presets');
        /** @type {any} */
        var tabs = null;
        var group = '';
        var picked = '';

        /** Shows one group's themes; a single group shows them all. @param {string} name */
        function show(name) {
            group = name;
            if (tabs) tabs.setValue(name);
            Array.prototype.forEach.call(grid.children, function (/** @type {HTMLElement} */ card) {
                card.hidden = !!tabs && card.getAttribute('data-group') !== name;
            });
        }

        if (Object.keys(groups).length > 1) {
            tabs = S.controls.segment({
                value: Object.keys(groups)[0],
                options: Object.keys(groups).map(function (g) { return { value: g, label: groups[g] }; }),
                onChange: show,
            });
            tabs.classList.add('studio-style__groups');
            root.append(tabs);
        }
        root.append(grid);

        /** The canvas's scheme, else the editor's own. */
        function scheme() {
            var now = S.style.scheme ? S.style.scheme() : '';

            return now || (doc.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
        }

        function paint() {
            var looks = theme.looks || {};
            var now = scheme();

            Array.prototype.forEach.call(grid.children, function (/** @type {HTMLElement} */ card) {
                var colours = ((looks[card.getAttribute('data-value') || ''] || {})[now]) || [];

                LOOK.forEach(function (name, i) {
                    if (colours[i]) card.style.setProperty(name, colours[i]);
                    else card.style.removeProperty(name);
                });
            });
        }

        /** @param {string} key @param {string} name */
        function apply(key, name) {
            if (S.style.fade) S.style.fade();
            write('update', { preset: key }).then(function () {
                if (S.island) S.island.say({ text: S.t('style.preset_applied', { name: name }), tone: 'success', action: { label: S.t('style.undo'), run: function () { S.history.undo(); } } });
            });
        }

        grid.setAttribute('role', 'group');
        grid.setAttribute('aria-label', S.t('style.presets'));
        Object.keys(presets).forEach(function (key) {
            var preset = presets[key];
            var card = make('button', 'studio-preset');

            card.setAttribute('type', 'button');
            card.setAttribute('data-value', key);
            card.setAttribute('aria-pressed', 'false');
            card.setAttribute('aria-label', preset.label);
            card.tabIndex = -1;
            card.setAttribute('data-group', preset.group || '');
            card.append(face(preset));
            if (preset.description) card.setAttribute('data-tooltip', preset.description);
            card.addEventListener('click', function () {
                if (card.getAttribute('aria-pressed') !== 'true') apply(key, preset.label);
            });
            grid.append(card);
        });
        // Arrows move through the cards in reading order, whatever the column count.
        grid.addEventListener('keydown', function (event) {
            var cards = Array.prototype.filter.call(grid.children, function (/** @type {HTMLElement} */ c) { return !c.hidden; });
            var at = cards.indexOf(doc.activeElement);
            var key = /** @type {KeyboardEvent} */ (event).key;
            var step = key === 'ArrowLeft' || key === 'ArrowUp' ? -1 : key === 'ArrowRight' || key === 'ArrowDown' ? 1 : 0;
            var next = at === -1 || !step ? null : cards[at + step];

            if (!next) return;
            event.preventDefault();
            next.focus();
        });
        grid.addEventListener('focusin', function (event) {
            Array.prototype.forEach.call(grid.children, function (/** @type {HTMLElement} */ c) { c.tabIndex = c === event.target ? 0 : -1; });
        });
        paint();
        if (S.style.onScheme) S.style.onScheme(paint);

        /** @param {string} value */
        function pick(value) {
            var cards = Array.prototype.slice.call(grid.children);
            var hit = cards.find(function (c) { return c.getAttribute('data-value') === value; }) || cards[0];
            var keep = grid.contains(doc.activeElement);

            // The applied theme's tab opens with it; browsing other tabs survives re-renders.
            if (value !== picked) { picked = value; show(hit.getAttribute('data-group') || ''); }

            cards.forEach(function (c) {
                c.setAttribute('aria-pressed', c.getAttribute('data-value') === value ? 'true' : 'false');
                if (!keep) c.tabIndex = c === hit ? 0 : -1;
            });
        }

        return { root: root, pick: pick };
    }

    S.style.presets = build;
})(window);
