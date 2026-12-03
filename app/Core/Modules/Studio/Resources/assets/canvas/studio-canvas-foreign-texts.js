// @ts-check
/**
 * Site wording on a page Studio does not own. The render lists the strings it translated
 * (`script[data-studio-texts]`: text → keys, and patterns for strings with filled-in values). A double-click on
 * such a text outside blocks edits it in place (`text-on`, then `text {key, value, locale}`); a string with
 * filled-in values asks the shell for its template (`text-ask`); any other text is the section's data (`text-miss`).
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var tag = document.querySelector('script[data-studio-texts]');

    if (!C || C.foreignTexts || !tag || document.querySelector('[data-fs-page]')) return;

    /** @type {{ locale?: string, texts?: Record<string, string[]>, patterns?: { re: string, keys: string[] }[] }} */
    var config = {};
    try {
        config = JSON.parse(tag.textContent || '{}');
    } catch (error) {
        return;
    }

    var OUTSIDE = '[data-studio-ui], [data-fs-id], [data-fs-insert], script, style, template, svg';
    var FLASH = 2400;
    var locale = String(config.locale || '');
    /** @type {Record<string, string[]>} */
    var exact = {};
    /** @type {{ re: RegExp, keys: string[] }[]} */
    var patterns = [];
    var box = document.createElement('div');

    box.className = 'studio-ov__text';
    box.hidden = true;
    box.setAttribute('data-studio-ui', '');
    C.overlay.layer.appendChild(box);

    /** @param {string | null | undefined} value */
    function norm(value) {
        return String(value || '').replace(/\s+/g, ' ').trim();
    }

    Object.keys(config.texts || {}).forEach(function (value) {
        exact[norm(value)] = (config.texts || {})[value];
    });
    (config.patterns || []).forEach(function (entry) {
        try {
            patterns.push({ re: new RegExp(entry.re), keys: entry.keys });
        } catch (error) {
            // A pattern the browser cannot compile only loses its match.
        }
    });

    /**
     * The deepest element (from the pointer up) whose whole text is a recorded string.
     * @param {Element} start @returns {{ el: HTMLElement, keys: string[], filled: boolean } | null}
     */
    function wordOf(start) {
        for (var el = /** @type {Element | null} */ (start), depth = 0; el && el !== document.body && depth < 5; el = el.parentElement, depth++) {
            if (el.closest(OUTSIDE)) return null;
            var text = norm(el.textContent);

            if (!text || !(el instanceof HTMLElement)) continue;
            if (exact[text]) return { el: el, keys: exact[text], filled: false };
            for (var i = 0; i < patterns.length; i++) {
                if (patterns[i].re.test(text)) return { el: el, keys: patterns[i].keys, filled: true };
            }
        }

        return null;
    }

    /** @param {HTMLElement} el */
    function frame(el) {
        var rect = el.getBoundingClientRect();

        box.hidden = false;
        box.style.width = rect.width + 8 + 'px';
        box.style.height = rect.height + 8 + 'px';
        box.style.transform = 'translate(' + (rect.left - 4) + 'px,' + (rect.top - 4) + 'px)';
    }

    document.addEventListener('dblclick', function (event) {
        var target = event.target;

        if (!(target instanceof Element) || target.closest(OUTSIDE) || C.inline.editing()) return;
        var word = wordOf(target);

        event.preventDefault();
        if (!word) {
            if (norm(target.textContent)) C.bridge.send('text-miss', {});
            return;
        }
        if (word.filled) return void C.bridge.send('text-ask', { key: word.keys[0], locale: locale });
        var el = word.el;
        var keys = word.keys;

        C.bridge.send('text-on', {});
        C.inline.edit(el, function (value) {
            if (value === null) return;
            exact[norm(value)] = keys;
            C.bridge.send('text', { keys: keys, value: value, locale: locale });
        });
    }, true);

    document.addEventListener('pointerover', function (event) {
        var word = event.target instanceof Element && !C.inline.editing() ? wordOf(event.target) : null;

        if (word && !word.filled) frame(word.el);
        else if (!C.inline.editing()) box.hidden = true;
    }, { passive: true });

    global.addEventListener('scroll', function () { if (!C.inline.editing()) box.hidden = true; }, { passive: true, capture: true });

    // "Change wording" in the shell: every editable text on screen is outlined for a moment.
    C.bridge.on('foreign-texts', function () {
        var vh = document.documentElement.clientHeight;
        /** @type {HTMLElement[]} */
        var marks = [];

        document.body.querySelectorAll('*').forEach(function (el) {
            // A label beside its icon counts: only a child with text of its own makes the parent not a single string.
            var nested = Array.prototype.some.call(el.children, function (/** @type {Element} */ child) { return !!norm(child.textContent); });

            if (marks.length >= 80 || nested || el.closest(OUTSIDE) || !exact[norm(el.textContent)]) return;
            var rect = el.getBoundingClientRect();

            if (!rect.width || rect.bottom < 0 || rect.top > vh) return;
            // Only what can be seen: a closed menu or a covered text is not offered.
            var hit = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);

            if (!hit || !el.contains(hit)) return;
            var mark = document.createElement('div');

            mark.className = 'studio-ov__text';
            mark.setAttribute('data-studio-ui', '');
            mark.style.width = rect.width + 8 + 'px';
            mark.style.height = rect.height + 8 + 'px';
            mark.style.transform = 'translate(' + (rect.left - 4) + 'px,' + (rect.top - 4) + 'px)';
            marks.push(C.overlay.layer.appendChild(mark));
        });
        setTimeout(function () { marks.forEach(function (mark) { mark.remove(); }); }, FLASH);
    });

    C.foreignTexts = { keyOf: function (/** @type {Element} */ el) { var word = wordOf(el); return word ? word.keys[0] : ''; } };
})(window);
