// @ts-check
/**
 * «Первая страница»: five steps that end in a published page, each ticked by the real action (`S.hints.check`)
 * and each a button that takes the person there. Opt-in, collapsible, gone for good once complete or hidden.
 */
(function (global) {
    'use strict';

    var S = global.FluteStudio;

    if (!S || !S.hints || S.hintsSteps) return;

    var doc = global.document;
    var H = S.hints;
    var card = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-steps]'));
    var narrow = global.matchMedia('(max-width: 899px)');

    if (!card) return;

    var box = card;
    var items = /** @type {HTMLElement[]} */ (Array.prototype.slice.call(box.querySelectorAll('[data-studio-step]')));
    var toggle = /** @type {HTMLElement} */ (box.querySelector('[data-studio-steps-toggle]'));
    var list = /** @type {HTMLElement} */ (box.querySelector('[data-studio-steps-list]'));
    var count = /** @type {HTMLElement} */ (box.querySelector('[data-studio-steps-count]'));
    var bar = /** @type {HTMLElement} */ (box.querySelector('[data-studio-steps-bar]'));
    var doneLine = /** @type {HTMLElement} */ (box.querySelector('[data-studio-steps-done]'));
    var finishing = 0;

    function active() {
        return !!H.flag('checklist') && !H.flag('checklist-hidden');
    }

    /** @param {string} step */
    function go(step) {
        var devices = S.boot.devices || [];
        /** @type {Record<string, () => void>} */
        var acts = {
            // The same target as `/`: after the selection, at the end of the page, or a module page's first place.
            add: function () { S.keys.handle({ key: '/', code: 'Slash', mod: false, shift: false, alt: false }); },
            text: function () { S.hintsView.line('inline', { text: S.t('hints.inline'), force: true }); },
            phone: function () {
                var button = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-device="' + devices[devices.length - 1] + '"]'));

                if (button) button.click();
            },
            preview: function () {
                var link = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-preview]'));

                if (link) link.click();
            },
            publish: function () {
                var button = /** @type {HTMLElement | null} */ (doc.querySelector('[data-studio-publish]'));

                if (button) button.click();
            },
        };

        if (acts[step]) acts[step]();
    }

    function paint() {
        var ticked = items.filter(function (item) {
            var on = H.checked(String(item.getAttribute('data-studio-step')));

            item.setAttribute('aria-pressed', on ? 'true' : 'false');
            item.toggleAttribute('data-done', on);
            return on;
        }).length;

        count.textContent = S.t('help.steps_count', { done: ticked, total: items.length });
        bar.style.transform = 'scaleX(' + ticked / items.length + ')';
        if (ticked === items.length && active() && !finishing) {
            // Said once, then gone for good.
            doneLine.hidden = false;
            finishing = global.setTimeout(function () {
                H.mark('checklist-hidden', true);
                place();
            }, 4000);
        }
    }

    function place() {
        // An address with no page yet has nothing to add a block to or publish: the list waits for a page.
        var on = active() && !narrow.matches && S.store.get().mode !== 'ai' && !(S.boot.foreign && S.boot.foreign.missing);

        if (box.matches(':popover-open') !== on) {
            if (on) box.showPopover();
            else box.hidePopover();
        }
        if (on) paint();
    }

    function open() {
        // The steps are the welcome card's own second answer: opened from «?», they take its place.
        H.mark('welcome', true);
        if (S.hintsStart) S.hintsStart.update();
        H.mark('checklist', true);
        H.mark('checklist-hidden', false);
        place();
        if (box.hasAttribute('data-collapsed')) toggle.click();
    }

    /**
     * The selected block's toolbar under a floating card (this list, the welcome card): the card steps aside (fades
     * out) until the toolbar moves off the place it takes. @param {any} spot the toolbar's box, canvas px
     */
    function dodge(spot) {
        var a = typeof spot.top === 'number' ? S.app.rect(spot.left, spot.top) : null;
        var b = a ? S.app.rect(spot.right, spot.bottom) : null;

        doc.querySelectorAll('.studio-card').forEach(function (el) {
            // An away card keeps its box (only its opacity changes), so coming back is measured against the same place.
            var card = el.getBoundingClientRect();
            var away = !!a && !!b && a.left < card.right && b.left > card.left && a.top < card.bottom && b.top > card.top;

            el.toggleAttribute('data-away', away);
            /** @type {HTMLElement} */ (el).inert = away;
        });
    }

    toggle.addEventListener('click', function () {
        var collapsed = !box.hasAttribute('data-collapsed');

        box.toggleAttribute('data-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        S.motion.toggle(list, !collapsed);
    });
    box.querySelector('[data-studio-steps-hide]')?.addEventListener('click', function () {
        H.mark('checklist-hidden', true);
        place();
    });
    items.forEach(function (item) {
        item.addEventListener('click', function () { go(String(item.getAttribute('data-studio-step'))); });
    });
    H.when('check', function () { if (active()) paint(); });
    S.store.on('mode', place);
    narrow.addEventListener('change', place);
    place();
    // studio-app.js connects S.hint at canvas ready; the card's dodge rides that same call.
    var plain = S.hint.connect;

    S.hint.connect = function (/** @type {StudioChannel} */ ch) {
        plain(ch);
        ch.on('sel-spot', dodge);
    };

    S.hintsSteps = { open: open };
})(window);
