// @ts-check
/**
 * Product Shell tooltips: a minimal delegated [data-tooltip] driver. Placed above the target, clamped to the viewport; data-tooltip-placement=bottom flips it.
 */
(function () {
    var doc = document;
    /** @type {HTMLElement|null} */
    var el = null;
    /** @type {Element|null} */
    var active = null;

    function ensure() {
        if (el) return el;
        el = doc.createElement('div');
        el.className = 'tooltip';
        el.id = 'shell-tooltip';
        el.setAttribute('role', 'tooltip');
        doc.body.appendChild(el);
        return el;
    }

    /**
     * Runs after ensure(), so the tip exists.
     * @param {Element} target
     */
    function place(target) {
        var tipEl = /** @type {HTMLElement} */ (el);
        var rect = target.getBoundingClientRect();
        var below = (target.getAttribute('data-tooltip-placement') || 'top') === 'bottom';
        var tip = tipEl.getBoundingClientRect();
        var left = rect.left + rect.width / 2 - tip.width / 2;
        left = Math.max(8, Math.min(left, window.innerWidth - tip.width - 8));
        var top = below ? rect.bottom + 8 : rect.top - tip.height - 8;
        if (top < 8) top = rect.bottom + 8;
        tipEl.style.position = 'fixed';
        tipEl.style.left = left + 'px';
        tipEl.style.top = top + 'px';
    }

    // Intent rules shared with the public kit tooltip (kit/overlay.js): a cold
    // hover waits DELAY, a move to a neighbour within WARM swaps instantly, a
    // press or scroll drops the tip and the pressed target stays quiet until left.
    var DELAY = 400;
    var WARM = 400;
    var timer = 0;
    /** @type {Element|null} */
    var pending = null;
    /** @type {Element|null} */
    var pressed = null;
    var hiddenAt = 0;

    /**
     * @param {Element} target
     * @param {boolean} instant
     */
    function show(target, instant) {
        var text = target.getAttribute('data-tooltip');
        if (!text) return;
        var tip = ensure();
        tip.classList.toggle('instant', !!instant);
        tip.textContent = text;
        tip.classList.add('show');
        active = target;
        place(target);
    }

    function hide() {
        clearTimeout(timer);
        pending = null;
        if (el && active) {
            el.classList.remove('show');
            hiddenAt = Date.now();
        }
        active = null;
    }

    /** @param {Event} e */
    function targetOf(e) {
        var hit = /** @type {Element|null} */ (e.target);
        return hit && hit.closest ? hit.closest('[data-tooltip]') : null;
    }

    doc.addEventListener('mouseover', function (e) {
        const target = targetOf(e);
        if (!target) {
            if (active || pending) hide();
            pressed = null;
            return;
        }
        if (target === active || target === pending || target === pressed) return;
        var warm = !!active || Date.now() - hiddenAt < WARM;
        hide();
        if (warm) {
            show(target, true);
            return;
        }
        pending = target;
        timer = setTimeout(function () {
            pending = null;
            show(target, false);
        }, DELAY);
    });

    doc.addEventListener('pointerdown', function (e) {
        pressed = targetOf(e);
        hide();
    }, true);

    doc.addEventListener('focusin', function (e) {
        var target = targetOf(e);
        // Keyboard focus only: a click focusing a button is not a request.
        var visible = true;
        try { visible = /** @type {Element} */ (e.target).matches(':focus-visible'); } catch (_) {}
        if (target && target !== pressed && visible) show(target, Date.now() - hiddenAt < WARM);
    });
    doc.addEventListener('focusout', hide);
    doc.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
})();
