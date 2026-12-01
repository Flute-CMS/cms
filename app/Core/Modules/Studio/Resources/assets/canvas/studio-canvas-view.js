// @ts-check
/**
 * Bringing a block into view: under the site's sticky header (`inset`), a short flash on a block that just
 * appeared, and a notice with «Показать» for a selected block that is hidden (the canvas does not render it).
 */
(function (global) {
    'use strict';

    var C = global.FluteStudioCanvas;
    var calm = global.matchMedia('(prefers-reduced-motion: reduce)');
    // Room kept above a revealed block for its label and toolbar.
    var ROOM = 44;
    var PROBES = [0.2, 0.5, 0.8];

    /** @type {HTMLElement | null} */
    var notice = null;

    /**
     * The site's fixed or sticky bars crossing row `y` of the canvas, by three probes; one holding `inside` does not
     * count (a header block is never "under" its own header). @param {number} y @param {Element | null} [inside]
     * @returns {DOMRect[]}
     */
    function bars(y, inside) {
        var vw = document.documentElement.clientWidth;
        /** @type {DOMRect[]} */
        var out = [];

        PROBES.forEach(function (share) {
            var hit = document.elementFromPoint(vw * share, y);

            for (var node = hit; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
                if (node.closest('[data-studio-ui]')) break;
                var position = getComputedStyle(node).position;

                if (position !== 'fixed' && position !== 'sticky') continue;
                if (!(inside && node.contains(inside))) out.push(node.getBoundingClientRect());
                break;
            }
        });

        return out;
    }

    /** How far the site's top bar reaches down the canvas, in canvas px; 0 when there is none. @param {Element | null} [inside] */
    function inset(inside) {
        var vh = document.documentElement.clientHeight;

        return bars(1, inside).reduce(function (reach, rect) { return rect.top <= 1 && rect.bottom < vh / 2 ? Math.max(reach, rect.bottom) : reach; }, 0);
    }

    /** Where the site's bottom bar (a phone tab bar) starts; the canvas height when there is none. @param {Element | null} [inside] */
    function floor(inside) {
        var vh = document.documentElement.clientHeight;

        return bars(vh - 1, inside).reduce(function (edge, rect) { return rect.bottom >= vh - 1 && rect.top > vh / 2 ? Math.min(edge, rect.top) : edge; }, vh);
    }

    /** Scrolls the least needed to show the block whole below the header; a taller one shows its top. @param {Element} el */
    function reveal(el) {
        var rect = C.overlay.rect(el);
        var vh = floor(el);
        var top = inset(el) + ROOM * C.overlay.zoom();

        if (rect.top >= top && rect.bottom <= vh) return;
        global.scrollBy({ top: rect.height > vh - top || rect.top < top ? rect.top - top : rect.bottom - vh + 16, behavior: 'instant' });
    }

    /** A block that just appeared lights up once. @param {Element} el */
    function flash(el) {
        if (calm.matches) return;
        var rect = C.overlay.rect(el);
        var box = document.createElement('div');

        box.className = 'studio-ov__flash';
        box.setAttribute('data-studio-ui', '');
        box.style.width = rect.width + 'px';
        box.style.height = rect.height + 'px';
        box.style.transform = 'translate(' + rect.left + 'px,' + rect.top + 'px)';
        C.overlay.layer.appendChild(box);
        box.animate([{ opacity: 1 }, { opacity: 0 }], { duration: C.overlay.ms('--studio-ov-dur-settle'), easing: C.overlay.ease('--studio-ov-ease') })
            .addEventListener('finish', function () { box.remove(); });
    }

    /** @param {{ doc: StudioDocKey, id: string, label: string } | null} block the selected block when it is hidden */
    function hidden(block) {
        if (!block) {
            if (notice) notice.hidden = true;
            return;
        }
        if (!notice) {
            notice = document.createElement('div');
            notice.className = 'studio-ov__notice';
            notice.setAttribute('data-studio-ui', '');
            notice.setAttribute('role', 'status');
            notice.appendChild(document.createElement('span'));
            var show = notice.appendChild(C.bar.button('studio-ov__notice-btn', 'show', C.config.text.show || '', C.config.text['tip.show'] || '', function () {
                var sel = C.overlay.selection();
                if (sel) C.bridge.send('action', { doc: sel.doc, id: sel.id, op: 'toggle' });
            }));
            show.appendChild(document.createElement('span')).textContent = C.config.text.show || '';
            C.overlay.layer.appendChild(notice);
        }
        /** @type {HTMLElement} */ (notice.firstElementChild).textContent = (C.config.text['canvas.hidden'] || '').replace(':name', block.label || '');
        notice.hidden = false;
        C.overlay.put(notice, (document.documentElement.clientWidth - C.overlay.size(notice)[0]) / 2, inset() + 16);
    }

    C.view = { inset: inset, floor: floor, reveal: reveal, flash: flash, hidden: hidden };
})(window);
