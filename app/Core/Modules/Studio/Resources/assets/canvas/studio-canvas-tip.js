// @ts-check
/** Tooltips of the canvas chrome (the canvas has no kit). The overlay mounts `el` into its layer. */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var GAP = 4;
    var DELAY = 400;
    var MAC = /Mac|iP(hone|ad|od)/.test(navigator.platform || navigator.userAgent);

    var tip = document.createElement('div');
    tip.className = 'studio-ov__tip';
    tip.setAttribute('aria-hidden', 'true');
    tip.hidden = true;

    var timer = 0;
    // After one tooltip has shown, moving to the next button shows its tooltip at once.
    var warm = false;

    /** On other systems ⌘/⇧/⌥ combos read Ctrl+Shift+Alt+X (same rule as the shell's tooltips). @param {string} text */
    function keys(text) {
        if (MAC) return text;

        return text.replace(/[⌘⇧⌥]+\S*/g, function (combo) {
            var out = [];
            if (combo.indexOf('⌘') !== -1) out.push('Ctrl');
            if (combo.indexOf('⇧') !== -1) out.push('Shift');
            if (combo.indexOf('⌥') !== -1) out.push('Alt');
            out.push(combo.replace(/[⌘⇧⌥]/g, ''));
            return out.join('+');
        });
    }

    function hide() {
        clearTimeout(timer);
        tip.hidden = true;
    }

    function cool() {
        warm = false;
    }

    /** @param {HTMLElement} button */
    function show(button) {
        warm = true;
        tip.textContent = keys(button.getAttribute('data-tip') || '');
        tip.hidden = false;
        var at = button.getBoundingClientRect();
        var vw = document.documentElement.clientWidth;
        var size = C.overlay.size(tip);
        var left = Math.min(Math.max(0, at.left + at.width / 2 - size[0] / 2), Math.max(0, vw - size[0]));
        var top = at.top - size[1] - GAP;

        // A "+" sits on the line between two blocks: beside it is free, above or below is a block's content.
        if (button.matches('.studio-ov__add') && at.right + GAP + size[0] <= vw) return C.overlay.put(tip, at.right + GAP, at.top + at.height / 2 - size[1] / 2);
        if (button.matches('.studio-ov__add') && at.left - GAP - size[0] >= 0) return C.overlay.put(tip, at.left - GAP - size[0], at.top + at.height / 2 - size[1] / 2);
        C.overlay.put(tip, left, top < 0 ? at.bottom + GAP : top);
    }

    /** @param {HTMLElement} button */
    function attach(button) {
        button.addEventListener('pointerenter', function () {
            clearTimeout(timer);
            if (warm) show(button);
            else timer = global.setTimeout(show, DELAY, button);
        });
        button.addEventListener('pointerleave', hide);
        button.addEventListener('click', hide);
    }

    global.addEventListener('scroll', function () {
        hide();
        cool();
    }, { passive: true, capture: true });

    C.tip = { el: tip, attach: attach, hide: hide, cool: cool };
})(window);
