// @ts-check
/**
 * Style tab, colours: the theme's text pairs that read badly (the server measures them, `state.contrast`), one line
 * each with the measured ratio, and «Подобрать читаемый» where moving the accent fixes it. Warns, never blocks.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.style || S.style.contrast) return;

    var doc = global.document;

    /** @param {string} tag @param {string} [cls] @param {string} [text] */
    function h(tag, cls, text) {
        var node = doc.createElement(tag);

        if (cls) node.className = cls;
        if (text) node.textContent = text;

        return node;
    }

    /** @param {string} token */
    function label(token) {
        var groups = (S.boot.theme && S.boot.theme.colors) || {};
        var hit = Object.keys(groups).map(function (g) { return groups[g][token]; }).find(Boolean);

        return String(hit || token);
    }

    /** @param {number} n */
    function ratio(n) {
        return Number(n).toLocaleString(doc.documentElement.lang || undefined, { maximumFractionDigits: 1 });
    }

    /** @param {(action: string, data: Record<string, unknown>) => Promise<void>} write */
    function build(write) {
        var box = h('div', 'studio-contrast');

        box.setAttribute('data-style-contrast', '');
        box.setAttribute('role', 'status');
        box.hidden = true;

        /** @param {any} state */
        function render(state) {
            var pairs = Array.isArray(state.contrast) ? state.contrast : [];
            var now = S.style.scheme ? S.style.scheme() : '';
            // The scheme on the canvas first: that is the one being looked at.
            var sorted = pairs.slice().sort(function (/** @type {any} */ a, /** @type {any} */ b) { return (a.scheme === now ? 0 : 1) - (b.scheme === now ? 0 : 1); });

            box.replaceChildren.apply(box, sorted.map(function (/** @type {any} */ pair) {
                var row = h('div', 'studio-contrast__row');
                var text = h('p', 'studio-contrast__text', S.t('style.contrast_low', {
                    scheme: S.t('style.contrast_' + pair.scheme),
                    ink: label(pair.ink),
                    paper: label(pair.paper),
                    ratio: ratio(pair.ratio),
                    target: ratio(pair.target),
                }));

                row.setAttribute('data-style-contrast-pair', pair.scheme + ':' + pair.ink + ':' + pair.paper);
                row.append(S.icon('warning'), text);
                if (pair.fix) {
                    var fix = /** @type {HTMLButtonElement} */ (h('button', 'button button--secondary button--sm', S.t('style.contrast_fix')));

                    fix.type = 'button';
                    fix.setAttribute('data-tooltip', S.t('style.contrast_fix_tip', { value: String(pair.fix).toUpperCase() }));
                    fix.addEventListener('click', function () { write('update', { control: 'accent', value: pair.fix, scheme: pair.scheme }); });
                    row.appendChild(fix);
                }

                return row;
            }));
            box.hidden = !pairs.length;
        }

        return { el: box, render: render };
    }

    S.style.contrast = build;
})(window);
