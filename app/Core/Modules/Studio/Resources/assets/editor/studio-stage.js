// @ts-check
/**
 * The canvas always lays the page out at the chosen device width: a stage narrower than that
 * draws the frame at the device width and scales it down, so «Компьютер» never turns into a tablet layout.
 * The canvas is told the scale (`zoom`) so its buttons and labels keep their size on screen.
 * A device switch morphs the frame from its old box to the new one (none under reduced motion).
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.stage) return;

    var doc = global.document;
    var stage = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-stage]'));
    var frame = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-frame]'));
    var calm = global.matchMedia('(prefers-reduced-motion: reduce)');
    var scale = 1;
    /** @type {StudioChannel | null} */
    var channel = null;

    function tell() {
        if (channel) channel.send('zoom', { scale: scale });
    }

    function fit() {
        if (!stage || !frame) return;

        var want = Number(S.store.get().device) || 0;
        var style = global.getComputedStyle(stage);
        var room = stage.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        var next = want && room > 0 ? Math.min(1, room / want) : 1;

        if (next === scale) return;
        scale = next;
        if (scale < 1) {
            stage.style.setProperty('--studio-frame-w', want + 'px');
            stage.style.setProperty('--studio-frame-scale', String(scale));
        } else {
            stage.style.removeProperty('--studio-frame-w');
            stage.style.removeProperty('--studio-frame-scale');
        }
        stage.toggleAttribute('data-scaled', scale < 1);
        tell();
    }

    /** The device changed: the frame glides from where it was to its new box in one move. */
    function switched() {
        if (!frame || calm.matches || typeof frame.animate !== 'function') return fit();
        var el = frame;
        // Mid-move the sheet is what is seen: a second switch starts from there.
        var from = (moving ? moving.sheet : el).getBoundingClientRect();
        var radius = getComputedStyle(moving ? moving.sheet : el).borderRadius;

        // After every `device` listener: the topbar moves the stage's device attribute in its own.
        global.queueMicrotask(function () { morph(el, from, radius); });
    }

    /** @type {{ sheet: HTMLElement, runs: Animation[], restore: () => void } | null} */
    var moving = null;

    /**
     * A container morph: a faint sheet travels from the old box to the new one while the page, already laid out at
     * the new width, is uncovered from the part of the old box it shares with the new. Scaling the frame itself
     * would stretch the page sideways for the whole move.
     * @param {HTMLElement} el @param {DOMRect} from @param {string} radius
     */
    function morph(el, from, radius) {
        var host = /** @type {HTMLElement} */ (stage);
        /** @type {() => void} */
        var restore;

        if (moving) {
            restore = moving.restore;
            moving.runs.forEach(function (a) { a.cancel(); });
            moving.sheet.remove();
            moving = null;
        } else {
            var transitions = [el.style.transition, host.style.transition];

            restore = function () {
                el.style.transition = transitions[0];
                host.style.transition = transitions[1];
            };
        }

        // The stylesheet's width and padding transitions would fight the morph: the box would keep moving after it.
        el.style.transition = 'none';
        host.style.transition = 'none';
        fit();
        var to = el.getBoundingClientRect();

        if (!el.offsetWidth || (Math.abs(from.width - to.width) < 1 && Math.abs(from.height - to.height) < 1)) {
            restore();
            return;
        }
        var duration = S.motion.ms('--studio-dur-move');
        var easing = S.motion.token('--studio-ease-spring') || 'ease-out';
        var round = getComputedStyle(el).borderRadius;
        var k = to.width / el.offsetWidth;
        var sheet = doc.createElement('div');
        /** @param {DOMRect} r */
        var box = function (r) { return { left: r.left + 'px', top: r.top + 'px', width: r.width + 'px', height: r.height + 'px' }; };
        /** @param {number} px */
        var local = function (px) { return Math.max(0, px / k) + 'px'; };

        sheet.className = 'studio-stage__sheet';
        host.insertBefore(sheet, el);
        var runs = [
            sheet.animate([Object.assign(box(from), { borderRadius: radius }), Object.assign(box(to), { borderRadius: round })], { duration: duration, easing: easing, fill: 'forwards' }),
            el.animate([
                { clipPath: 'inset(' + [local(from.top - to.top), local(to.right - from.right), local(to.bottom - from.bottom), local(from.left - to.left)].join(' ') + ' round ' + radius + ')', opacity: 0.6 },
                { clipPath: 'inset(0 round ' + round + ')', opacity: 1 },
            ], { duration: duration, easing: easing }),
        ];
        var mine = { sheet: sheet, runs: runs, restore: restore };

        moving = mine;
        runs[1].finished.then(function () {
            if (moving !== mine) return;
            moving = null;
            sheet.remove();
            restore();
        }, function () { /* a newer switch took over */ });
    }

    if (stage && 'ResizeObserver' in global) new ResizeObserver(fit).observe(stage);
    S.store.on('device', switched);
    fit();

    S.stage = {
        scale: function () { return scale; },
        /** @param {StudioChannel} ch */
        connect: function (ch) {
            channel = ch;
            ch.on('ready', tell);
        },
    };
})(window);
