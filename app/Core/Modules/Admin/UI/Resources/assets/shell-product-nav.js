// @ts-check
/**
 * Product Shell sidebar runtime: mobile drawer, desktop rail, nav levels, pins, chords. shell-product-trail.js follows history.
 * Per-admin state is kept in cookies (nav-collapsed, nav-groups, nav-pins) so
 * the server paints the first frame right; this file only flips it.
 */

(function () {
    var shell = document.querySelector('.flute-shell');
    if (!shell) { return; }
    var shellEl = /** @type {HTMLElement} */ (shell);

    /** @param {string} key @param {string} value */
    function writeCookie(key, value) {
        document.cookie = key + '=' + encodeURIComponent(value) + '; path=/; max-age=31536000; samesite=lax';
    }

    /** @param {string} key */
    function readCookie(key) {
        var m = document.cookie.match(new RegExp('(?:^|; )' + key + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : '';
    }

    /** @param {EventTarget|null} target */
    function typing(target) {
        var t = /** @type {HTMLElement} */ (target);
        return !!(t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)));
    }

    /* Mobile drawer (<=860px). State lives on the shell element. */
    (function () {
        /** @param {boolean} on */
        function setOpen(on) {
            shellEl.setAttribute('data-nav-open', on ? 'true' : 'false');
            document.querySelectorAll('[data-nav-toggle]').forEach(function (b) {
                b.setAttribute('aria-expanded', on ? 'true' : 'false');
            });
        }

        document.body.addEventListener('click', function (e) {
            var t = /** @type {HTMLElement} */ (e.target);
            if (!t.closest) { return; }
            if (t.closest('[data-nav-toggle]')) {
                setOpen(shellEl.getAttribute('data-nav-open') !== 'true');
                return;
            }
            if (t.closest('[data-nav-scrim]')) { setOpen(false); }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && shellEl.getAttribute('data-nav-open') === 'true') { setOpen(false); }
        });

        /* Navigating closes the drawer, otherwise it stays over the screen it just loaded. */
        document.body.addEventListener('htmx:afterSwap', function (e) {
            var t = /** @type {HTMLElement} */ (e.target);
            if (t && t.id === 'screen-container') { setOpen(false); }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 860) { setOpen(false); }
        });
    })();

    (function () {
        var mac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
        if (!mac) { return; }
        function relabel() {
            document.querySelectorAll('[data-mod-key]').forEach(function (k) { k.textContent = '⌘'; });
            document.querySelectorAll('.flute-shell__bar [data-tooltip*="Ctrl+"]').forEach(function (b) {
                b.setAttribute('data-tooltip', (b.getAttribute('data-tooltip') || '').replace('Ctrl+', '⌘'));
            });
        }
        relabel();
        // A swapped-in page brings its own copies of the hint back with the server's label.
        document.addEventListener('htmx:afterSettle', relabel);
    })();

    var rail = (function () {
        var btn = document.querySelector('[data-nav-collapse]');
        if (!btn) { return null; }
        var railBtn = /** @type {HTMLElement} */ (btn);

        /** @param {boolean} on */
        function tips(on) {
            shellEl.querySelectorAll('.flute-shell__nav .flute-shell__menu-item, .flute-shell__navuser, .flute-shell__navbrand, .flute-shell__tsearch').forEach(function (row) {
                var label = row.querySelector('.flute-shell__menu-label, .flute-shell__acct-email, .flute-shell__tsearch-label');
                if (on && label) {
                    var go = row.getAttribute('data-nav-go');
                    row.setAttribute('data-tooltip', label.textContent.trim() + (go ? ' · G ' + go.toUpperCase() : ''));
                    row.setAttribute('data-tooltip-placement', 'right');
                } else {
                    row.removeAttribute('data-tooltip');
                    row.removeAttribute('data-tooltip-placement');
                }
            });
        }

        /** @param {boolean} on @param {boolean} [keep] true = auto fold, the saved preference stays */
        function set(on, keep) {
            if (on) { shellEl.setAttribute('data-nav-collapsed', 'true'); } else { shellEl.removeAttribute('data-nav-collapsed'); }
            var label = railBtn.getAttribute(on ? 'data-label-expand' : 'data-label-collapse') || '';
            railBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            railBtn.setAttribute('aria-label', label);
            railBtn.setAttribute('data-tooltip', label + ' · [');
            tips(on);
            if (!keep) { writeCookie('nav-collapsed', on ? '1' : '0'); }
        }

        var settle = 0;
        function animate() {
            shellEl.classList.add('is-nav-animating');
            clearTimeout(settle);
            settle = setTimeout(function () { shellEl.classList.remove('is-nav-animating'); }, 300);
        }

        /* Auto rail: when the page column gets too narrow for the expanded nav
           (AI dock open, small window) the nav folds to the rail without
           touching the saved preference, and unfolds once there is room again.
           Overriding the fold by hand wins until the dock next opens or closes. */
        var AUTO_MIN = 720;   // page column below this → fold
        var AUTO_GAP = 40;    // hysteresis: unfolding must never re-trigger the fold
        var main = /** @type {HTMLElement|null} */ (shellEl.querySelector('.flute-shell__main'));
        var navEl = /** @type {HTMLElement|null} */ (shellEl.querySelector('.flute-shell__nav'));
        var desktop = window.matchMedia('(min-width: 861px)');
        var auto = false;
        var manual = false;
        var navW = 240;
        function isCollapsed() { return shellEl.getAttribute('data-nav-collapsed') === 'true'; }
        function fit() {
            if (!main || !navEl) { return; }
            if (!desktop.matches) {
                if (auto) { auto = false; set(false, true); }
                return;
            }
            if (manual) { return; }
            var w = main.clientWidth;
            if (!isCollapsed() && w < AUTO_MIN) {
                navW = navEl.offsetWidth;
                auto = true;
                animate();
                set(true, true);
            } else if (auto && w - (navW - navEl.offsetWidth) >= AUTO_MIN + AUTO_GAP) {
                auto = false;
                animate();
                set(false, true);
            }
        }

        function toggle() {
            animate();
            // Undoing an auto fold is an override; the cookie keeps the user's choice.
            manual = auto;
            auto = false;
            set(!isCollapsed());
        }

        railBtn.addEventListener('click', toggle);
        if (isCollapsed()) { tips(true); }

        if (main && 'ResizeObserver' in window) {
            // ponytail: fit() reads two widths per resize frame; ResizeObserver already batches to one call per frame.
            new ResizeObserver(fit).observe(main);
            var docked = shellEl.classList.contains('has-ai-dock');
            new MutationObserver(function () {
                var now = shellEl.classList.contains('has-ai-dock');
                if (now === docked) { return; }
                docked = now;
                manual = false;
                fit();
            }).observe(shellEl, { attributes: true, attributeFilter: ['class'] });
        }

        return { toggle: toggle, tips: tips };
    })();

    (function () {
        var stack = document.querySelector('[data-nav-stack]');
        if (!stack) { return; }
        var stackEl = /** @type {HTMLElement} */ (stack);

        /** @param {string} key @param {string} dir */
        function show(key, dir) {
            var target = null;
            stackEl.querySelectorAll('[data-pane]').forEach(function (p) {
                var pane = /** @type {HTMLElement} */ (p);
                var on = pane.dataset.pane === key;
                pane.hidden = !on;
                if (on) {
                    target = pane;
                    pane.dataset.dir = dir;
                } else {
                    delete pane.dataset.dir;
                }
            });
            if (!target) { return; }
            stackEl.dataset.navPane = key;
            stackEl.scrollTop = 0;
            var first = /** @type {HTMLElement|null} */ (/** @type {HTMLElement} */ (target).querySelector('.flute-shell__nav-back, a, button'));
            if (first) { first.focus({ preventScroll: true }); }
        }

        stackEl.addEventListener('click', function (e) {
            var trigger = /** @type {HTMLElement|null} */ (/** @type {HTMLElement} */ (e.target).closest('[data-nav-to]'));
            if (!trigger) { return; }
            show(trigger.dataset.navTo || '', trigger.classList.contains('flute-shell__nav-back') ? 'back' : 'forward');
        });
    })();

    /* Sections are native <details>; the admin's open/closed choice is kept in
       the nav-groups cookie ("key:1,key:0"), read by the server on next paint. */
    (function () {
        var stack = document.querySelector('[data-nav-stack]');
        if (!stack) { return; }

        stack.addEventListener('toggle', function (e) {
            var group = /** @type {HTMLDetailsElement|null} */ (/** @type {HTMLElement} */ (e.target).closest('[data-nav-group]'));
            if (!group) { return; }
            var key = group.dataset.navGroup || '';
            var pairs = readCookie('nav-groups').split(',').filter(function (p) { return p && p.split(':')[0] !== key; });
            pairs.push(key + ':' + (group.open ? '1' : '0'));
            writeCookie('nav-groups', pairs.join(','));
        }, true);
    })();

    (function () {
        var pinned = document.querySelector('[data-nav-pinned]');
        if (!pinned) { return; }
        var pinnedEl = /** @type {HTMLElement} */ (pinned);

        function keys() {
            return readCookie('nav-pins').split(',').filter(Boolean);
        }

        /** @param {string} key @param {boolean} on */
        function mark(key, on) {
            document.querySelectorAll('[data-nav-pin="' + key + '"]').forEach(function (b) {
                b.classList.toggle('is-pinned', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                var label = b.getAttribute(on ? 'data-label-unpin' : 'data-label-pin') || '';
                b.setAttribute('data-tooltip', label);
            });
        }

        // Pins sit outside the Tab order (one stop per row): ArrowRight on a link reaches its pin, ArrowLeft goes back.
        document.body.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
            var t = /** @type {HTMLElement} */ (e.target);
            var row = t.parentElement;
            if (!row || !row.classList.contains('flute-shell__row')) { return; }
            var next = /** @type {HTMLElement|null} */ (row.querySelector(e.key === 'ArrowRight' ? '[data-nav-pin]' : '.flute-shell__menu-item'));
            if (next && next !== t) {
                e.preventDefault();
                next.focus();
            }
        });

        document.body.addEventListener('click', function (e) {
            var btn = /** @type {HTMLElement|null} */ (/** @type {HTMLElement} */ (e.target).closest('[data-nav-pin]'));
            if (!btn) { return; }
            e.preventDefault();
            var key = btn.getAttribute('data-nav-pin') || '';
            var list = keys();
            var on = list.indexOf(key) === -1;

            if (on) {
                var row = document.querySelector('.flute-shell__nav [data-nav-row="' + key + '"]:not([data-nav-copy])');
                if (!row) { return; }
                var copy = /** @type {HTMLElement} */ (row.cloneNode(true));
                copy.setAttribute('data-nav-copy', '');
                pinnedEl.appendChild(copy);
                if (window.htmx) { window.htmx.process(copy); }
                list.push(key);
            } else {
                pinnedEl.querySelectorAll('[data-nav-row="' + key + '"]').forEach(function (n) { n.remove(); });
                list = list.filter(function (k) { return k !== key; });
            }

            writeCookie('nav-pins', list.join(','));
            mark(key, on);
            var wasHidden = pinnedEl.hidden;
            pinnedEl.hidden = list.length === 0;
            if (wasHidden && !pinnedEl.hidden) {
                pinnedEl.classList.add('is-entering');
                pinnedEl.addEventListener('animationend', function () { pinnedEl.classList.remove('is-entering'); }, { once: true });
            }
            if (rail && shellEl.getAttribute('data-nav-collapsed') === 'true') { rail.tips(true); }
        });
    })();

    (function () {
        var armed = 0;

        document.addEventListener('keydown', function (e) {
            if (e.metaKey || e.ctrlKey || e.altKey || typing(e.target)) { return; }
            var palette = /** @type {any} */ (window).FluteAdminPalette;
            if (palette && palette.isOpen()) { return; }
            var key = (e.key || '').toLowerCase();

            if (armed && Date.now() - armed < 1200) {
                armed = 0;
                var row = /** @type {HTMLElement|null} */ (document.querySelector('.flute-shell__nav [data-nav-go="' + key.replace(/[^a-z]/g, '') + '"]'));
                if (row) {
                    e.preventDefault();
                    row.click();
                }
                return;
            }

            if (key === 'g' && !e.shiftKey) {
                armed = Date.now();
            } else if (e.key === '[' && rail && window.innerWidth > 860) {
                e.preventDefault();
                rail.toggle();
            }
        });
    })();
})();
