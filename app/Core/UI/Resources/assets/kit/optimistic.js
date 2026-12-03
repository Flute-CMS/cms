// @ts-check
// data-optimistic on a wire toggle or submit button flips its state and `[data-optimistic-count]` at the click; a refusal (error toast or status) restores it.
(function () {
    var w = /** @type {any} */ (window);
    if (w.__fluteOptimistic) return;
    w.__fluteOptimistic = true;

    /** @param {Element} el @param {boolean} pressed */
    function show(el, pressed) {
        el.setAttribute('aria-pressed', pressed ? 'true' : 'false');
        var count = el.querySelector('[data-optimistic-count]');
        if (!count) return;
        var n = Math.max(0, (parseInt(count.textContent || '0', 10) || 0) + (pressed ? 1 : -1));
        count.textContent = String(n);
        /** @type {HTMLElement} */ (count).hidden = n === 0;
    }

    // Capture: the state flips before flute-ui.js sends the action.
    document.addEventListener('click', function (e) {
        var hit = e.target instanceof Element ? e.target.closest('[data-optimistic]') : null;
        if (!hit || hit.getAttribute('aria-busy') === 'true') return;
        var el = hit;
        // A wire button, or the submit button of a wire form; never one that first asks (confirm, prompt)
        // or one whose action is never sent, since then no flute:wire-settled comes to restore it.
        var form = el.hasAttribute('data-wire-action') ? null : /** @type {HTMLFormElement | null} */ (el.closest('form[data-wire-action]'));
        if (!form && !el.hasAttribute('data-wire-action')) return;
        if (el.hasAttribute('data-wire-confirm') || el.hasAttribute('data-wire-prompt') || (form && form.hasAttribute('data-wire-confirm'))) return;
        if (!el.closest('[data-wire-surface]') || (form && !form.noValidate && !form.checkValidity())) return;
        var was = el.getAttribute('aria-pressed') === 'true';
        var count = el.querySelector('[data-optimistic-count]');
        var before = count ? { text: count.textContent, hidden: /** @type {HTMLElement} */ (count).hidden } : null;
        show(el, !was);
        // A refusal comes as a 200 with an error toast (the guard of the action), or as an error status.
        var refused = false;
        /** @param {Event} ev */
        var onToast = function (ev) {
            var d = /** @type {CustomEvent} */ (ev).detail;
            if (d && d.type === 'error') refused = true;
        };
        document.body.addEventListener('flute:toast', onToast);
        el.addEventListener('flute:wire-settled', function (ev) {
            document.body.removeEventListener('flute:toast', onToast);
            if ((/** @type {CustomEvent} */ (ev).detail.ok && !refused) || !el.isConnected) return;
            el.setAttribute('aria-pressed', was ? 'true' : 'false');
            if (count && before) {
                count.textContent = before.text;
                /** @type {HTMLElement} */ (count).hidden = before.hidden;
            }
        }, { once: true });
    }, true);
})();
