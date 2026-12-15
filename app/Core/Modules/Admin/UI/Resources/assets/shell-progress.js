// @ts-check
/* Admin page loader, the only owner of the navigation progress bar: every entry point goes through start()/finish(). Position is --shell-progress (0..1). */
(function () {
    'use strict';

    var SHOW_DELAY = 160; // answered faster than this and the bar never paints
    var MIN_VISIBLE = 280; // once painted, stay long enough to be read
    var RUN_OUT = 220; // matches the bar transition, so 100% is actually seen
    var STEP_MS = 220; // stepping at the transition duration reads as one glide
    var CEILING = 0.9; // never claim a completion the server hasn't reported
    var SAFETY_MS = 20000;

    /** @type {HTMLElement|null} */
    var el = null;
    var state = 'idle'; // idle | armed | running | closing
    var progress = 0;
    var shownAt = 0;
    /** @type {Record<string, ReturnType<typeof setTimeout>|null>} */
    var timers = {};

    function node() {
        if (!el || !el.isConnected) {
            el = document.getElementById('shell-progress');
        }

        return el;
    }

    /** @param {string} name */
    function stop(name) {
        var timer = timers[name];
        if (timer) {
            clearTimeout(timer);
            timers[name] = null;
        }
    }

    function stopAll() {
        Object.keys(timers).forEach(stop);
    }

    // Jump without easing (rewind), then hand motion back to CSS next frame.
    /** @param {number} value */
    function snap(value) {
        const bar = node();
        if (!bar) return;

        progress = value;
        bar.classList.add('is-instant');
        bar.style.setProperty('--shell-progress', String(value));
        requestAnimationFrame(function () {
            bar.classList.remove('is-instant');
        });
    }

    /** @param {number} value */
    function to(value) {
        var bar = node();
        if (!bar || value <= progress) return; // the bar never walks backwards

        progress = Math.min(value, 1);
        bar.style.setProperty('--shell-progress', progress.toFixed(4));
    }

    // Asymptotic approach: fast while there is room, barely moving near the
    // ceiling — a slow request looks patient instead of stalled.
    function step() {
        timers.step = setTimeout(function () {
            if (state !== 'running') return;
            to(progress + (CEILING - progress) * 0.14);
            step();
        }, STEP_MS);
    }

    function show() {
        var bar = node();
        if (!bar) {
            state = 'idle';

            return;
        }

        state = 'running';
        shownAt = performance.now();
        snap(0);
        bar.classList.add('is-active');
        bar.setAttribute('aria-hidden', 'false');
        requestAnimationFrame(function () {
            to(0.1);
        });
        step();
        timers.safety = setTimeout(finish, SAFETY_MS);
    }

    /** @param {boolean} [immediate] */
    function start(immediate) {
        if (state === 'running') return;
        if (state === 'armed' && !immediate) return;

        stopAll();

        if (immediate) {
            show();

            return;
        }

        state = 'armed';
        timers.arm = setTimeout(show, SHOW_DELAY);
    }

    function finish() {
        if (state === 'idle') return;

        const bar = node();
        var wasPainted = state === 'running' || state === 'closing';

        stopAll();

        if (!bar || !wasPainted) {
            state = 'idle';

            return;
        }

        state = 'closing';
        to(1);

        timers.hide = setTimeout(function () {
            bar.classList.remove('is-active');
            bar.setAttribute('aria-hidden', 'true');
            // Rewind only once the fade has finished, so nothing is seen sliding back.
            timers.reset = setTimeout(function () {
                state = 'idle';
                snap(0);
            }, 260);
        }, Math.max(MIN_VISIBLE - (performance.now() - shownAt), RUN_OUT));
    }

    // Page navigations only: non-GET work reports through its own button spinner.
    /** @param {Event} evt */
    function isNavigation(evt) {
        var detail = (evt && /** @type {CustomEvent} */ (evt).detail) || {};
        var trigger = detail.elt;

        if (trigger && trigger.getAttribute && trigger.getAttribute('data-noprogress') !== null) {
            return false;
        }

        var verb = (detail.requestConfig && detail.requestConfig.verb) || detail.verb || '';

        return String(verb).toLowerCase() === 'get';
    }

    document.addEventListener('htmx:beforeRequest', function (evt) {
        if (!evt.defaultPrevented && isNavigation(evt)) start(false);
    });

    // Measurable responses replace the guess with the real thing.
    document.addEventListener('htmx:xhr:progress', function (evt) {
        var detail = /** @type {CustomEvent} */ (evt).detail || {};
        if (state !== 'running' || !detail.lengthComputable || !detail.total) return;

        to(0.15 + 0.7 * (detail.loaded / detail.total));
    });

    document.addEventListener('htmx:beforeSwap', function () {
        if (state === 'running') to(0.94);
    });

    document.addEventListener('htmx:afterRequest', finish);
    document.addEventListener('htmx:sendError', finish);

    // Back/forward: history restore uses a bare XHR that fires none of the above.
    window.addEventListener('popstate', function (evt) {
        if (evt.state && evt.state.htmx) start(true);
    });
    document.addEventListener('htmx:historyCacheMiss', function () {
        start(true);
    });
    document.addEventListener('htmx:historyCacheHit', function () {
        start(true);
    });
    document.addEventListener('htmx:historyRestore', finish);
    document.addEventListener('htmx:historyCacheMissLoadError', finish);

    // historyCacheSize:0 stops new writes but leaves whatever a previous session
    // stored, and a stale entry would restore old markup with no request at all.
    try {
        sessionStorage.removeItem('htmx-history-cache');
    } catch (e) {}

    // A full navigation out of the admin (Studio, the site) lands on a page without @view-transition: Chrome then
    // rejects the outgoing transition's promises, which surface as an uncaught error. The rejections are expected.
    window.addEventListener('pageswap', function (e) {
        var vt = /** @type {{ viewTransition?: ViewTransition | null }} */ (/** @type {unknown} */ (e)).viewTransition;
        if (!vt) return;
        var quiet = function () {};
        vt.ready.catch(quiet);
        vt.finished.catch(quiet);
        vt.updateCallbackDone.catch(quiet);
    });

    // For work started outside htmx (raw fetches in admin-tables-*.js, surfaces).
    // Delayed by default like htmx navigation; pass true to paint at once.
    window.FluteShellProgress = {
        start: function (immediate) {
            start(immediate === true);
        },
        set: to,
        finish: finish,
    };
})();
