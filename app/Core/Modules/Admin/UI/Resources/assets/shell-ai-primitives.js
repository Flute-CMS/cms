// @ts-check
/**
 * Flute AI icon bank and the DOM builders every block shares. fold() is the one collapsible behind reasoning, tool rows, work groups and plans.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteAIPrimitives) {
        return;
    }

    /** @type {Record<string, string>} */
    var ICONS = {
        copy: 'M216,32H88a8,8,0,0,0-8,8V80H40a8,8,0,0,0-8,8V216a8,8,0,0,0,8,8H168a8,8,0,0,0,8-8V176h40a8,8,0,0,0,8-8V40A8,8,0,0,0,216,32ZM160,208H48V96H160Zm48-48H176V88a8,8,0,0,0-8-8H96V48H208Z',
        retry: 'M197.67,186.37a8,8,0,0,1,0,11.29C196.58,198.73,170.82,224,128,224c-37.39,0-64.53-22.4-80-39.85V208a8,8,0,0,1-16,0V160a8,8,0,0,1,8-8H88a8,8,0,0,1,0,16H55.44C67.76,183.35,93,208,128,208c36,0,58.14-21.46,58.36-21.68A8,8,0,0,1,197.67,186.37ZM216,40a8,8,0,0,0-8,8V71.85C192.53,54.4,165.39,32,128,32,85.18,32,59.42,57.27,58.34,58.34a8,8,0,0,0,11.3,11.34C69.86,69.46,92,48,128,48c35,0,60.24,24.65,72.56,40H168a8,8,0,0,0,0,16h48a8,8,0,0,0,8-8V48A8,8,0,0,0,216,40Z',
        up: 'M234,80.12A24,24,0,0,0,216,72H160V56a40,40,0,0,0-40-40,8,8,0,0,0-7.16,4.42L75.06,96H32a16,16,0,0,0-16,16v88a16,16,0,0,0,16,16H204a24,24,0,0,0,23.82-21l12-96A24,24,0,0,0,234,80.12ZM32,112H72v88H32ZM223.94,97l-12,96a8,8,0,0,1-7.94,7H88V105.89l36.71-73.43A24,24,0,0,1,144,56V80a8,8,0,0,0,8,8h64a8,8,0,0,1,7.94,9Z',
        down: 'M239.82,157l-12-96A24,24,0,0,0,204,40H32A16,16,0,0,0,16,56v88a16,16,0,0,0,16,16H75.06l37.78,75.58A8,8,0,0,0,120,240a40,40,0,0,0,40-40V184h56a24,24,0,0,0,23.82-27ZM72,144H32V56H72Zm150,21.29a7.88,7.88,0,0,1-6,2.71H152a8,8,0,0,0-8,8v24a24,24,0,0,1-19.29,23.54L88,150.11V56H204a8,8,0,0,1,7.94,7l12,96A7.87,7.87,0,0,1,222,165.29Z',
        check: 'M229.66,77.66l-128,128a8,8,0,0,1-11.32,0l-56-56a8,8,0,0,1,11.32-11.32L96,188.69,218.34,66.34a8,8,0,0,1,11.32,11.32Z',
        x: 'M205.66,194.34a8,8,0,0,1-11.32,11.32L128,139.31,61.66,205.66a8,8,0,0,1-11.32-11.32L116.69,128,50.34,61.66A8,8,0,0,1,61.66,50.34L128,116.69l66.34-66.35a8,8,0,0,1,11.32,11.32L139.31,128Z',
        caret: 'M181.66,133.66l-80,80a8,8,0,0,1-11.32-11.32L164.69,128,90.34,53.66a8,8,0,0,1,11.32-11.32l80,80A8,8,0,0,1,181.66,133.66Z',
        spark: 'M208,144a15.78,15.78,0,0,1-10.42,14.94l-51.65,19-19,51.61a15.92,15.92,0,0,1-29.88,0L78,178l-51.62-19a15.92,15.92,0,0,1,0-29.88l51.65-19,19-51.61a15.92,15.92,0,0,1,29.88,0l19,51.65,51.61,19A15.78,15.78,0,0,1,208,144ZM152,48h16V64a8,8,0,0,0,16,0V48h16a8,8,0,0,0,0-16H184V16a8,8,0,0,0-16,0V32H152a8,8,0,0,0,0,16Zm88,32h-8V72a8,8,0,0,0-16,0v8h-8a8,8,0,0,0,0,16h8v8a8,8,0,0,0,16,0V96h8a8,8,0,0,0,0-16Z',
        branch: 'M236 64a36 36 0 1 0-48 33.94V112a4 4 0 0 1-4 4H96a28 28 0 0 0-4 .29V97.94a36 36 0 1 0-24 0v60.12a36 36 0 1 0 24 0V144a4 4 0 0 1 4-4h88a28 28 0 0 0 28-28V97.94A36.07 36.07 0 0 0 236 64M80 52a12 12 0 1 1-12 12 12 12 0 0 1 12-12m0 152a12 12 0 1 1 12-12 12 12 0 0 1-12 12M200 76a12 12 0 1 1 12-12 12 12 0 0 1-12 12',
        undo: 'M224,128a96,96,0,0,1-94.71,96H128A95.38,95.38,0,0,1,62.1,197.8a8,8,0,0,1,11-11.63A80,80,0,1,0,71.43,71.39a3.07,3.07,0,0,1-.26.25L44.59,96H72a8,8,0,0,1,0,16H24a8,8,0,0,1-8-8V56a8,8,0,0,1,16,0V85.8L60.25,60A96,96,0,0,1,224,128Z',
        history: 'M140 80v41.21l34.17 20.5a12 12 0 1 1-12.34 20.58l-40-24A12 12 0 0 1 116 128V80a12 12 0 0 1 24 0m-12-52a99.38 99.38 0 0 0-70.76 29.34c-4.69 4.74-9 9.37-13.24 14V64a12 12 0 0 0-24 0v40a12 12 0 0 0 12 12h40a12 12 0 0 0 0-24H57.77c5.23-6 10.6-11.78 16.49-17.74a76 76 0 1 1 1.58 109 12 12 0 0 0-16.48 17.46A100 100 0 1 0 128 28',
        clock: 'M128,24A104,104,0,1,0,232,128,104.11,104.11,0,0,0,128,24Zm0,192a88,88,0,1,1,88-88A88.1,88.1,0,0,1,128,216Zm64-88a8,8,0,0,1-8,8H128a8,8,0,0,1-8-8V72a8,8,0,0,1,16,0v48h48A8,8,0,0,1,192,128Z',
        brain: 'M248,124a56.11,56.11,0,0,0-32-50.61V72a48,48,0,0,0-88-26.49A48,48,0,0,0,40,72v1.39a56,56,0,0,0,0,101.2V176a48,48,0,0,0,88,26.49A48,48,0,0,0,216,176v-1.41A56.09,56.09,0,0,0,248,124ZM88,208a32,32,0,0,1-31.81-28.56A55.87,55.87,0,0,0,64,180h8a8,8,0,0,0,0-16H64A40,40,0,0,1,50.67,86.27,8,8,0,0,0,56,78.73V72a32,32,0,0,1,64,0v68.26A47.8,47.8,0,0,0,88,128a8,8,0,0,0,0,16,32,32,0,0,1,0,64Zm104-44h-8a8,8,0,0,0,0,16h8a55.87,55.87,0,0,0,7.81-.56A32,32,0,1,1,168,144a8,8,0,0,0,0-16,47.8,47.8,0,0,0-32,12.26V72a32,32,0,0,1,64,0v6.73a8,8,0,0,0,5.33,7.54A40,40,0,0,1,192,164Z',
    };

    /** @param {Node} el */
    function clear(el) {
        while (el.firstChild) { el.removeChild(el.firstChild); }
    }

    /** @param {string} path */
    function svg(path) {
        return '<svg viewBox="0 0 256 256" fill="currentColor" aria-hidden="true"><path d="' + path + '"/></svg>';
    }

    /** «3 шага»: the count and its word form from 'one|few|many' (or 'one|other'), by the page language's plural rules. @param {number} n @param {string} [forms] */
    function plural(n, forms) {
        var list = String(forms || '').split('|');
        var lang = doc.documentElement.lang || 'en';
        var cat = 'other';
        // `br` is Brazilian Portuguese in the engine and Breton to Intl.
        try { cat = new Intl.PluralRules(lang === 'br' ? 'pt-BR' : lang).select(n); } catch (e) { cat = n === 1 ? 'one' : 'other'; }
        var index = cat === 'one' ? 0 : (cat === 'few' ? 1 : list.length - 1);
        return n + ' ' + (list[index] || list[list.length - 1] || '');
    }

    /** The kit toast; queued until kit/toast.js has run. @param {string} message @param {string} [variant] */
    function toast(message, variant) {
        var detail = { message: message, variant: variant || 'danger' };
        if (global.ToastKit) { global.ToastKit.show(detail); } else { (global.__fluteToasts = global.__fluteToasts || []).push(detail); }
    }

    /** Collapse animation length: --dur-3, zero under reduced motion. */
    function foldMs() {
        var v = global.getComputedStyle(doc.documentElement).getPropertyValue('--dur-3').trim();
        return parseFloat(v) || 0;
    }

    /** @param {{ T: FluteAIL10nTable }} deps @returns {FluteAIBase} */
    function create(deps) {
        var T = deps.T;

        var BANK = T.cardIcons || {};

        /** Server-rendered icon markup (the <x-icon> source, sanitized there). @param {string} name @returns {string} */
        function icon(name) {
            return BANK[name] || '';
        }

        /** @param {string} cls @param {string} label @param {string} svgPath */
        function toolButton(cls, label, svgPath) {
            var btn = doc.createElement('button');
            btn.type = 'button';
            btn.className = cls;
            btn.setAttribute('data-tooltip', label);
            btn.setAttribute('aria-label', label);
            btn.insertAdjacentHTML('beforeend', svg(svgPath));
            return btn;
        }

        /** Icon button from the server bank, falling back to the phosphor path. @param {string} cls @param {string} label @param {string} name @param {string} [fallbackPath] */
        function iconButton(cls, label, name, fallbackPath) {
            var btn = toolButton(cls, label, fallbackPath || ICONS.spark);
            if (icon(name)) {
                clear(btn);
                btn.insertAdjacentHTML('beforeend', icon(name));
            }
            return btn;
        }

        /** @param {string | (() => string)} text @param {string} [cls] */
        function copyButton(text, cls) {
            var btn = iconButton(cls || 'flute-ai-act', T.copy, 'copy', ICONS.copy);
            var idle = btn.innerHTML;
            btn.addEventListener('click', function () {
                if (!navigator.clipboard || !navigator.clipboard.writeText) { return; }
                navigator.clipboard.writeText(typeof text === 'function' ? text() : text).then(function () {
                    btn.classList.add('is-done');
                    btn.innerHTML = icon('check') || svg(ICONS.check);
                    btn.setAttribute('data-tooltip', T.copied);
                    global.setTimeout(function () {
                        btn.classList.remove('is-done');
                        btn.innerHTML = idle;
                        btn.setAttribute('data-tooltip', T.copy);
                    }, 2000);
                }, function () {});
            });
            return btn;
        }

        /** A collapsible <details> with a summary and body; setOpen opens or closes it from code with the same scroll lock a click gets. @param {string} cls @param {boolean} [open] @returns {FluteAIFold} */
        function fold(cls, open) {
            var det = doc.createElement('details');
            det.className = 'flute-ai-fold ' + cls;
            det.open = !!open;
            var sum = doc.createElement('summary');
            sum.className = 'flute-ai-fold__trigger';
            var body = doc.createElement('div');
            body.className = 'flute-ai-fold__body';
            det.appendChild(sum);
            det.appendChild(body);
            sum.addEventListener('click', function () {
                if (global.FluteAIScroll) { global.FluteAIScroll.lock(det, foldMs()); }
            });
            return {
                el: det,
                trigger: sum,
                body: body,
                setOpen: function (/** @type {boolean} */ next) {
                    if (det.open === !!next) { return; }
                    if (!next && global.FluteAIScroll) { global.FluteAIScroll.lock(det, foldMs()); }
                    det.open = !!next;
                },
            };
        }

        /** Shimmer on a text label while it works; the sweep width follows the label length. @param {HTMLElement} el @param {boolean} on */
        function shimmer(el, on) {
            el.classList.toggle('flute-ai-shimmer', !!on);
            if (on) { el.style.setProperty('--ai-shimmer-len', String((el.textContent || '').length || 12)); }
        }

        return {
            icon: icon,
            toolButton: toolButton,
            iconButton: iconButton,
            copyButton: copyButton,
            fold: fold,
            shimmer: shimmer,
        };
    }

    global.FluteAIPrimitives = { ICONS: ICONS, clear: clear, svg: svg, plural: plural, toast: toast, create: create };
})(window);
