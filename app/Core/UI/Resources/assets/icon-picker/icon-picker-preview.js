// @ts-check
/**
 * Icon picker preview: the selected icon at 16/20/24 and in a menu item on light and dark.
 */
(function (global) {
    'use strict';

    var found = global.__fluteIcons;

    if (!found || found.preview) return;

    var ns = /** @type {FluteIconsNs} */ (found);

    var SIZES = [16, 20, 24];

    /** @param {{sample?: string}} opts @returns {FluteIconPreview} */
    ns.preview = function (opts) {
        var el = ns.el;
        var t = ns.t;
        var root = el('section', 'flute-ip__preview');
        root.setAttribute('aria-live', 'polite');

        var empty = el('p', 'flute-ip__preview-empty', t('none_selected'));
        var body = el('div', 'flute-ip__preview-body');

        var stage = el('div', 'flute-ip__stage');
        var big = el('span', 'flute-ip__big');
        stage.appendChild(big);

        var name = el('h3', 'flute-ip__pname');
        var pack = el('p', 'flute-ip__ppack');
        var keyRow = el('div', 'flute-ip__pkey');
        var code = el('code', 'flute-ip__code');
        var copy = /** @type {HTMLButtonElement} */ (el('button', 'flute-ip__link', t('copy_key')));
        copy.type = 'button';
        keyRow.append(code, copy);

        var sizes = el('div', 'flute-ip__sizes');
        var sizeArts = SIZES.map(function (px) {
            var box = el('div', 'flute-ip__size');
            var art = el('span', 'flute-ip__size-art');
            art.style.setProperty('--ip-size', px + 'px');
            box.append(art, el('span', 'flute-ip__size-label', String(px)));
            sizes.appendChild(box);
            return art;
        });

        var samples = el('div', 'flute-ip__samples');
        var sampleArts = ['light', 'dark'].map(function (tone) {
            var row = el('div', 'flute-ip__sample flute-ip__sample--' + tone);
            row.setAttribute('aria-label', t('on_' + tone));
            var art = el('span', 'flute-ip__sample-art');
            row.append(art, el('span', 'flute-ip__sample-text', opts.sample || t('sample')));
            samples.appendChild(row);
            return art;
        });

        body.append(stage, name, pack, keyRow, sizes, samples);
        root.append(empty, body);

        /** @type {FluteIconItem | null} */
        var current = null;
        var copyTimer = 0;

        copy.addEventListener('click', function () {
            if (!current || !global.navigator.clipboard) return;
            global.navigator.clipboard.writeText(current.key).then(function () {
                copy.textContent = t('copied');
                global.clearTimeout(copyTimer);
                copyTimer = global.setTimeout(function () { copy.textContent = t('copy_key'); }, 1500);
            }, function () { /* clipboard denied: the key is still selectable text */ });
        });

        /** @param {FluteIconItem} item */
        function fill(item) {
            [big].concat(sizeArts, sampleArts).forEach(function (host) {
                host.replaceChildren();
                var svg = ns.svg(item.key);
                if (svg) host.appendChild(svg);
            });
        }

        var unlisten = ns.onSvg(function (keys) {
            if (current && keys.indexOf(current.key) >= 0) fill(current);
        });

        return {
            el: root,
            /** @param {FluteIconItem | null} item null clears */
            show: function (item) {
                current = item;
                root.classList.toggle('is-empty', !item);
                if (!item) return;
                name.textContent = ns.label(item);
                var p = ns.pack(item.prefix);
                // Until the index lands the pack's name is unknown: say nothing rather than "ph".
                pack.textContent = p ? p.name + (item.style ? ' · ' + ns.styleLabel(item.prefix, item.style) : '') : '';
                code.textContent = item.key;
                copy.textContent = t('copy_key');
                fill(item);
                if (ns.svg(item.key) === null) ns.want([item.key]);
            },
            destroy: function () {
                unlisten();
                global.clearTimeout(copyTimer);
            },
        };
    };
})(window);
