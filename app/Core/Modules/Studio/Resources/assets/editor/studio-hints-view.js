// @ts-check
/**
 * How a hint looks: a bubble (non-modal popover beside what it explains, optional demo, «Понятно» and close)
 * or a passing island line. Both go through `S.hints.offer`, which keeps the budget.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || S.hintsView) return;

    var doc = global.document;

    /**
     * A point or element the bubble sits next to. A rect getter follows the canvas (it moves with scroll and zoom).
     * @typedef {Element | (() => DOMRect)} HintAnchor
     */

    /** @param {HintAnchor} anchor */
    function reference(anchor) {
        return typeof anchor === 'function' ? { getBoundingClientRect: anchor, contextElement: doc.body } : anchor;
    }

    /**
     * @param {string} key
     * @param {{ text: string, anchor: HintAnchor, placement?: string, demo?: string, auto?: boolean, force?: boolean }} o
     */
    function bubble(key, o) {
        return S.hints.offer(key, {
            auto: o.auto,
            force: o.force,
            show: function () {
                var tpl = /** @type {HTMLTemplateElement | null} */ (doc.querySelector('template[data-studio-hint-tpl]'));
                var box = /** @type {HTMLElement} */ (/** @type {Element} */ (/** @type {HTMLTemplateElement} */ (tpl).content.firstElementChild).cloneNode(true));
                var stage = /** @type {HTMLElement} */ (box.querySelector('[data-studio-hint-demo]'));
                var replay = /** @type {HTMLElement} */ (box.querySelector('[data-studio-hint-replay]'));
                var stopDemo = function () {};
                /** @type {(() => void) | null} */
                var unanchor = null;
                var gone = false;

                function play() {
                    stopDemo();
                    replay.hidden = true;
                    stopDemo = S.hintsDemo.play(/** @type {string} */ (o.demo), stage, function () { replay.hidden = false; });
                }

                function close() {
                    if (gone) return;
                    gone = true;
                    stopDemo();
                    if (unanchor) unanchor();
                    S.hints.closed(key);
                    global.setTimeout(function () {
                        if (box.matches(':popover-open')) box.hidePopover();
                        box.remove();
                    }, S.motion.ms('--studio-dur-press'));
                }

                /** @type {HTMLElement} */ (box.querySelector('[data-studio-hint-text]')).textContent = o.text;
                box.setAttribute('aria-label', o.text);
                box.querySelector('[data-studio-hint-ok]')?.addEventListener('click', function () {
                    // Understood: never offered by itself again (the help menu can bring it back).
                    S.hints.shown(key);
                    S.hints.shown(key);
                    close();
                });
                box.querySelector('[data-studio-hint-close]')?.addEventListener('click', close);
                replay.addEventListener('click', play);
                doc.body.appendChild(box);
                box.showPopover();
                unanchor = global.FlutePosition ? global.FlutePosition.anchor(/** @type {any} */ (reference(o.anchor)), box, { placement: o.placement || 'top', offset: 10, setPlacement: true }) : null;
                if (o.demo && S.hintsDemo.has(o.demo)) {
                    stage.hidden = false;
                    play();
                }

                return close;
            },
        });
    }

    /**
     * One passing line in the island, for what a sentence says well enough.
     * @param {string} key @param {{ text: string, auto?: boolean, force?: boolean }} o
     */
    function line(key, o) {
        return S.hints.offer(key, {
            auto: o.auto,
            force: o.force,
            show: function () {
                var handle = S.island.say({
                    text: o.text,
                    key: 'hint.' + key,
                    glyph: 'bulb',
                    ttl: 7000,
                    action: { label: S.t('hints.ok'), run: function () { S.hints.shown(key); S.hints.shown(key); } },
                });

                global.setTimeout(function () { S.hints.closed(key); }, 7000);

                return function () { handle.done(); };
            },
        });
    }

    S.hintsView = { bubble: bubble, line: line };
})(window);
