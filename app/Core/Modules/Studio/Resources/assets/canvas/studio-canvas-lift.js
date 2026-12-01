// @ts-check
/**
 * What a canvas drag looks like: the block dims in place, a small picture of it lifts off on a spring and
 * rides beside the pointer, and after the drop the block settles in where it landed. Timings and curves are
 * the `--studio-ov-*` tokens (the kit scale). No motion under `prefers-reduced-motion`.
 * The shell decides when to say that blocks can be dragged (`hint {name: 'drag'}`): one line under the
 * toolbar for a few seconds, with a close button; closing it or a first drag answers `hint-done`.
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;

    if (!C || C.lift) return;

    // The picture's box, and how far it rides from the pointer so it never covers the spot being aimed at.
    var MAX = [240, 150];
    var AWAY = 14;
    var HINT_TTL = 6000;
    var calm = global.matchMedia('(prefers-reduced-motion: reduce)');

    /** @type {{ el: Element, card: HTMLElement } | null} */
    var held = null;
    var settling = '';
    var hint = /** @type {HTMLElement | null} */ (null);
    var hintTimer = 0;
    var wanted = false;

    /** @param {HTMLElement} el @param {Keyframe[]} frames @param {string} dur @param {string} ease token names @returns {Animation | null} */
    function play(el, frames, dur, ease) {
        return calm.matches || typeof el.animate !== 'function' ? null : el.animate(frames, { duration: C.overlay.ms(dur), easing: C.overlay.ease(ease) });
    }

    /** A copy that is only a picture: no ids to find, nothing that loads or plays. @param {Element} el */
    function picture(el) {
        var copy = /** @type {HTMLElement} */ (el.cloneNode(true));

        [copy].concat(Array.prototype.slice.call(copy.querySelectorAll('[data-fs-id], [id]'))).forEach(function (node) {
            node.removeAttribute('data-fs-id');
            node.removeAttribute('id');
        });
        copy.querySelectorAll('iframe, video, audio, script').forEach(function (node) { node.remove(); });

        return copy;
    }

    /** @param {Element} el the block @param {number} x @param {number} y the pointer */
    function up(el, x, y) {
        var rect = C.overlay.rect(el);
        var scale = Math.min(1, MAX[0] / rect.width, MAX[1] / rect.height);
        var card = document.createElement('div');
        var copy = picture(el);

        down('');
        card.className = 'studio-ov__card';
        card.setAttribute('data-studio-ui', '');
        card.style.width = rect.width * scale + 'px';
        card.style.height = rect.height * scale + 'px';
        copy.style.width = rect.width + 'px';
        copy.style.transform = 'scale(' + scale + ')';
        card.appendChild(copy);
        C.overlay.layer.appendChild(card);
        el.setAttribute('data-studio-lifted', '');
        held = { el: el, card: card };
        move(x, y);
        play(card, [{ opacity: 0, scale: 0.85 }, { opacity: 1, scale: 1 }], '--studio-ov-dur-settle', '--studio-ov-ease-pop');
        closeHint(true);
    }

    /** @param {number} x @param {number} y */
    function move(x, y) {
        if (held) held.card.style.transform = 'translate3d(' + (x + AWAY) + 'px,' + (y + AWAY) + 'px,0)';
    }

    /** `id` names the block when it was dropped somewhere (it fades in after the repaint). @param {string} id */
    function down(id) {
        var was = held;

        if (!was) return;
        held = null;
        settling = id;

        var card = was.card;
        var el = was.el;
        var fade = play(card, [{ opacity: 1, scale: 1 }, { opacity: 0, scale: 0.9 }], '--studio-ov-dur', '--studio-ov-ease-in');

        if (fade) fade.addEventListener('finish', function () { card.remove(); });
        else card.remove();
        // A drop keeps the block dimmed until the canvas repaints; a refused one repaints nothing.
        setTimeout(function () { el.removeAttribute('data-studio-lifted'); }, id ? 1200 : 0);
    }

    document.addEventListener('studio:zone-painted', function () {
        var id = settling;
        var el = id ? document.querySelector('[data-fs-page] [data-fs-id="' + CSS.escape(id) + '"], [data-fs-zone] [data-fs-id="' + CSS.escape(id) + '"]') : null;

        settling = '';
        if (el instanceof HTMLElement) play(el, [{ opacity: 0.25, translate: '0 6px' }, { opacity: 1, translate: '0 0' }], '--studio-ov-dur-settle', '--studio-ov-ease-move');
    });

    /** @param {boolean} done the person dealt with it: the shell stops offering it */
    function closeHint(done) {
        clearTimeout(hintTimer);
        wanted = false;
        if (!hint || hint.hidden) return;
        hint.hidden = true;
        if (done) C.bridge.send('hint-done', { name: 'drag' });
    }

    /** Beside the toolbar on the side away from the block (never over its first line), aligned to its right end. */
    function placeHint() {
        var bar = C.bar.el;
        if (!hint || (hint.hidden && !wanted)) return;
        if (bar.hidden) return wanted ? undefined : closeHint(false);
        if (wanted) {
            wanted = false;
            hint.hidden = false;
            hintTimer = global.setTimeout(closeHint, HINT_TTL, false);
        }
        var at = bar.getBoundingClientRect();
        var size = C.overlay.size(hint);
        var vw = document.documentElement.clientWidth;
        var sel = C.overlay.selection();
        var block = sel ? C.overlay.find(sel.doc, sel.id) : null;
        var rect = block ? C.overlay.rect(block) : null;
        var up = at.top - 6 - size[1];
        var down = at.bottom + 6;
        var fitsUp = up >= (block ? C.view.inset(block) : 0);
        var fitsDown = down + size[1] <= document.documentElement.clientHeight;
        var barAbove = !!rect && at.bottom <= rect.top + 2;
        var y = (barAbove ? fitsUp || !fitsDown : !fitsDown) ? up : down;
        var label = /** @type {HTMLElement | null} */ (C.overlay.layer.querySelector('.studio-ov__label'));
        var from = label && !label.hidden ? label.getBoundingClientRect().right + 6 : rect ? rect.left : 0;

        // In the toolbar's own row when there is room: above or below it the hint would cover the next block.
        if (at.left - 6 - size[0] >= from) return C.overlay.put(hint, at.left - 6 - size[0], at.top + at.height / 2 - size[1] / 2);
        C.overlay.put(hint, Math.min(Math.max(0, at.right - size[0]), Math.max(0, vw - size[0])), y);
    }

    function showHint() {
        if (held) return;
        if (!hint) {
            hint = document.createElement('div');
            hint.className = 'studio-ov__hint';
            hint.setAttribute('data-studio-ui', '');
            hint.setAttribute('role', 'status');
            hint.appendChild(document.createElement('span')).textContent = C.config.text['drag.hint'] || '';
            hint.appendChild(C.bar.button('studio-ov__hint-close', 'close', C.config.text.close || '', '', function () { closeHint(true); }));
            C.overlay.layer.appendChild(hint);
        }
        clearTimeout(hintTimer);
        hint.hidden = true;
        // Shown with the next toolbar layout: the selection that asked for it is not laid out yet.
        wanted = true;
    }

    C.bridge.on('hint', function (data) {
        if (data.name === 'drag') showHint();
    });
    document.addEventListener('studio:overlay-layout', placeHint);

    C.lift = { up: up, move: move, down: down };
})(window);
