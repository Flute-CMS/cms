// @ts-check
/**
 * Product Shell runtime: nav levels, theme/customizer preferences, popovers,
 * active-nav sync, perf badge and recents. Split out of product-shell.blade.php
 * (the view now carries only markup + the server-rendered config object).
 */
(function () {
    // Non-null past the guard below.
    var shell = /** @type {Element} */ (document.querySelector('.flute-shell--booting'));
    if (!shell) { return; }
    var released = false;
    function release() {
        if (released) { return; }
        released = true;
        requestAnimationFrame(function () {
            requestAnimationFrame(function () { shell.classList.remove('flute-shell--booting'); });
        });
    }
    if (document.readyState === 'complete') { release(); }
    else { window.addEventListener('load', release); }
    // A rebuilt body (dev hot reload) brings the class back on a fresh shell, and with it no transitions at all.
    document.addEventListener('htmx:afterSettle', function () {
        var fresh = released ? document.querySelector('.flute-shell--booting') : null;
        if (fresh) { fresh.classList.remove('flute-shell--booting'); }
    });
    setTimeout(release, 2000);
})();

(function () {
    /* No htmx swap runs in a View Transition: the transition freezes rendering until htmx settles, so the admin would freeze mid-glide. */
    document.addEventListener('htmx:beforeTransition', function (e) { e.preventDefault(); });
    // A slow hub tab dims the body it is about to replace, so the old tab's content does not pass for the new one.
    document.addEventListener('htmx:beforeRequest', function (e) {
        var d = /** @type {CustomEvent} */ (e).detail || {};
        var sc = document.getElementById('screen-container');
        if (sc && d.target === sc && d.elt && /** @type {Element} */ (d.elt).closest('.flute-page-tabs')) {
            sc.setAttribute('data-leaving', '');
        }
    });
    // Cleared before the history snapshot too, or Back would restore a dimmed, unclickable page.
    ['htmx:beforeHistorySave', 'htmx:afterRequest'].forEach(function (name) {
        document.addEventListener(name, function () {
            var sc = document.getElementById('screen-container');
            if (sc) { sc.removeAttribute('data-leaving'); }
        });
    });
    document.addEventListener('htmx:afterSwap', function (e) {
        var d = /** @type {CustomEvent} */ (e).detail || {};
        if (!d.target || /** @type {Element} */ (d.target).id !== 'screen-container') { return; }
        var sc = document.getElementById('screen-container');
        if (!sc) { return; }
        var from = d.requestConfig && /** @type {Element|null} */ (d.requestConfig.elt);
        // A hub tab keeps the page in place (utils/_animations.scss): its body fades, nothing rises.
        if (from && from.closest && from.closest('.flute-page-tabs')) {
            sc.setAttribute('data-arrive', 'tab');
        } else {
            sc.removeAttribute('data-arrive');
        }
        sc.classList.remove('is-arriving');
        void sc.offsetWidth;
        sc.classList.add('is-arriving');
    });
    /* Back/Forward restores the page into [hx-history-elt] without the swap
       lifecycle (no afterSwap/afterSettle), so nav state, title, crumbs,
       enhancers and kit widgets never re-bound. Replay it for the new page. */
    document.body.addEventListener('htmx:historyRestore', function () {
        const sc = document.getElementById('screen-container');
        if (!sc) { return; }
        var detail = {
            elt: sc,
            target: sc,
            requestConfig: { elt: sc },
            xhr: { status: 200, getResponseHeader: function () { return null; } },
        };
        ['htmx:afterSwap', 'htmx:afterSettle'].forEach(function (name) {
            sc.dispatchEvent(new CustomEvent(name, { detail: detail, bubbles: true }));
        });
    });
    // A restore that answers 4xx/5xx swaps nothing: load the URL for real.
    document.body.addEventListener('htmx:historyCacheMissLoadError', function () { location.reload(); });
})();

(function () {
    // Non-null past the guard below.
    var shell = /** @type {Element} */ (document.querySelector('.flute-shell'));
    var toggle = document.querySelector('[data-shell-theme-toggle]');
    if (!shell) { return; }

    /**
     * @param {string} key
     * @param {string} value
     */
    function writeCookie(key, value) {
        document.cookie = key + '=' + value + '; path=/; max-age=31536000; samesite=lax';
    }

    /** @param {string} next */
    function applyTheme(next) {
        shell.setAttribute('data-theme', next);
        document.documentElement.setAttribute('data-theme', next);
        writeCookie('theme', next);
        syncThemeSeg();
        window.dispatchEvent(new CustomEvent('flute:theme-changed', { detail: { theme: next } }));
    }

    if (toggle) {
        toggle.addEventListener('click', function () {
            applyTheme(shell.getAttribute('data-theme') === 'light' ? 'dark' : 'light');
        });
    }

    var pops = /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-shell-pop]'));

    /** @param {Element|null} except */
    function closePops(except) {
        pops.forEach(function (pop) {
            if (pop === except || pop.hidden) { return; }
            // Hiding the focused menu would drop focus to <body>: hand it back to the toggle.
            var hadFocus = pop.contains(document.activeElement);
            pop.hidden = true;
            var btn = /** @type {HTMLElement|null} */ (document.querySelector('[data-shell-pop-toggle="' + pop.getAttribute('data-shell-pop') + '"]'));
            if (btn) { btn.setAttribute('aria-expanded', 'false'); if (hadFocus) { btn.focus(); } }
        });
    }

    document.querySelectorAll('[data-shell-pop-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            var event = /** @type {MouseEvent} */ (e);
            event.stopPropagation();
            var pop = /** @type {HTMLElement|null} */ (document.querySelector('[data-shell-pop="' + btn.getAttribute('data-shell-pop-toggle') + '"]'));
            if (!pop) { return; }
            var willOpen = pop.hidden;
            closePops(null);
            // Keyboard open (click with detail 0): no scale-in, focus lands inside.
            pop.classList.toggle('is-instant', willOpen && event.detail === 0);
            pop.hidden = !willOpen;
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen && event.detail === 0) {
                var first = /** @type {HTMLElement|null} */ (pop.querySelector('.flute-shell__pop-item, button, a[href]'));
                if (first) { first.focus(); }
            }
        });
    });

    document.addEventListener('click', function (event) {
        var hit = /** @type {Element} */ (event.target);
        if (!hit.closest('[data-shell-pop], [data-shell-pop-toggle]') || hit.closest('[data-shell-pop] a[hx-get]')) { closePops(null); }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { closePops(null); return; }
        var hit = /** @type {Element} */ (event.target);
        var pop = hit.closest && hit.closest('[data-shell-pop]:not([hidden])');
        if (!pop) { return; }
        /** @type {HTMLElement[]} */
        var list = Array.prototype.slice.call(pop.querySelectorAll('.flute-shell__pop-item, .flute-shell__seg-btn, .flute-shell__lang'));
        var at = list.indexOf(/** @type {HTMLElement} */ (event.target));
        /** @type {Record<string, number>} */
        var moves = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: list.length - 1 };
        var next = moves[event.key];
        if (at === -1 || next === undefined) { return; }
        event.preventDefault();
        list[(next + list.length) % list.length].focus();
    });

    /* Theme is picked in two places (customizer, account menu): keep both in step. */
    function syncThemeSeg() {
        var current = shell.getAttribute('data-theme') || 'dark';
        document.querySelectorAll('[data-shell-pref="theme"] [data-pref-value]').forEach(function (b) {
            b.classList.toggle('is-active', b.getAttribute('data-pref-value') === current);
        });
    }
    syncThemeSeg();

    /**
     * @param {string} pref
     * @param {(value: string) => void} apply
     */
    function bindSegment(pref, apply) {
        document.querySelectorAll('[data-shell-pref="' + pref + '"]').forEach(function (seg) { bindOne(seg, pref, apply); });
    }

    /**
     * @param {Element} seg
     * @param {string} pref
     * @param {(value: string) => void} apply
     */
    function bindOne(seg, pref, apply) {
        seg.querySelectorAll('[data-pref-value]').forEach(function (b) {
            b.addEventListener('click', function () {
                var value = /** @type {string} */ (b.getAttribute('data-pref-value'));
                seg.querySelectorAll('[data-pref-value]').forEach(function (o) {
                    o.classList.toggle('is-active', o === b);
                });
                writeCookie(pref, value);
                apply(value);
            });
        });
    }

    bindSegment('theme', applyTheme);

    /* Palette actions: AdminActionsRegistry dispatches flute:palette.action;
       chrome executes known client ids here. */
    /** @param {boolean} wide */
    function setContainerWidth(wide) {
        if (wide) { shell.setAttribute('data-container-width', 'wide'); }
        else { shell.removeAttribute('data-container-width'); }
        writeCookie('container-width', wide ? 'wide' : 'normal');
        var seg = document.querySelector('[data-shell-pref="container-width"]');
        if (seg) {
            seg.querySelectorAll('[data-pref-value]').forEach(function (b) {
                b.classList.toggle('is-active', b.getAttribute('data-pref-value') === (wide ? 'wide' : 'normal'));
            });
        }
    }

    document.body.addEventListener('flute:palette.action', function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail;
        var action = detail && detail.action;
        if (!action) { return; }

        switch (action) {
            case 'theme-toggle':
                applyTheme(shell.getAttribute('data-theme') === 'light' ? 'dark' : 'light');
                break;
            case 'theme-dark':
                applyTheme('dark');
                break;
            case 'theme-light':
                applyTheme('light');
                break;
            case 'ai-open':
                window.location.href = (window.FluteAIBackend || { base: '' }).base || (window.Flute ? window.Flute.url('/admin/ai') : '/admin/ai');
                break;
            case 'site-open':
                window.open((window.FluteShellNotifs || { site: '' }).site || (window.Flute ? window.Flute.url('/') : '/'), '_blank', 'noopener');
                break;
            case 'width-toggle':
                setContainerWidth(shell.getAttribute('data-container-width') !== 'wide');
                break;
            case 'motion-toggle': {
                var btn = /** @type {HTMLElement|null} */ (document.querySelector('[data-shell-pref="reduced-motion"]'));
                if (btn) { btn.click(); }
                break;
            }
        }
    });

    bindSegment('color-scheme', function (value) {
        if (value === 'default') { shell.removeAttribute('data-color-scheme'); }
        else { shell.setAttribute('data-color-scheme', value); }
        document.documentElement.setAttribute('data-color-scheme', value);
        window.dispatchEvent(new CustomEvent('flute:theme-changed', { detail: { scheme: value } }));
    });

    bindSegment('container-width', function (value) {
        if (value === 'normal') { shell.removeAttribute('data-container-width'); }
        else { shell.setAttribute('data-container-width', value); }
    });

    bindSegment('ui-scale', function (value) {
        if (value === 'normal') { shell.removeAttribute('data-ui-scale'); }
        else { shell.setAttribute('data-ui-scale', value); }
    });

    const motionBtn = document.querySelector('[data-shell-pref="reduced-motion"]');
    if (motionBtn) {
        motionBtn.addEventListener('click', function () {
            var on = shell.getAttribute('data-reduced-motion') !== 'true';
            if (on) { shell.setAttribute('data-reduced-motion', 'true'); }
            else { shell.removeAttribute('data-reduced-motion'); }
            document.documentElement.setAttribute('data-reduced-motion', on ? 'true' : 'false');
            motionBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            var sw = motionBtn.querySelector('.flute-shell__switch');
            if (sw) { sw.classList.toggle('is-on', on); }
            writeCookie('reduced-motion', on ? 'true' : 'false');
        });
    }
})();

(function () {
    /* Render-time badge in the status bar: navigation timing on first
       paint, request→swap delta for htmx page changes. */
    // Non-null past the guard below.
    var out = /** @type {Element} */ (document.querySelector('[data-shell-perf]'));
    if (!out) { return; }

    /** @param {number} ms */
    function show(ms) {
        if (!isFinite(ms) || ms <= 0) { return; }
        out.textContent = Math.round(ms) + ' ms';
    }

    try {
        var nav = /** @type {PerformanceNavigationTiming|undefined} */ (performance.getEntriesByType('navigation')[0]);
        if (nav && nav.domContentLoadedEventEnd > 0) { show(nav.domContentLoadedEventEnd - nav.startTime); }
        else { show(performance.now()); }
    } catch (e) {
        show(performance.now());
    }

    var t0 = 0;
    document.body.addEventListener('htmx:beforeRequest', function () { t0 = performance.now(); });
    document.body.addEventListener('htmx:afterSwap', function () {
        if (t0) { show(performance.now() - t0); t0 = 0; }
    });
    // History miss has no beforeRequest — still measure miss→restore.
    document.body.addEventListener('htmx:historyCacheMiss', function () { t0 = performance.now(); });
    document.body.addEventListener('htmx:historyRestore', function () {
        if (t0) { show(performance.now() - t0); t0 = 0; }
    });
})();
