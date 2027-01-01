// @ts-check
/**
 * Back-link and scroll memory for the lists, the hover scrub on theme cards and the product page clips. Delegated on document, so swapped pages work.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    // The view re-runs this script on every swap of the screen.
    if (/** @type {any} */ (global).__fluteMarketplaceReady) return;
    /** @type {any} */ (global).__fluteMarketplaceReady = true;

    // "← Модули" on a product page: when the list is the previous history entry,
    // go back to it (htmx restores its search, filters and scroll); otherwise
    // open the list with the query it had last time.
    var LIST_KEY = 'flute.extensions.list';

    // The admin scrolls inside .flute-shell__main, which the browser does not
    // restore on Back: keep the list's offset and put it back on return.
    var SCROLL_KEY = 'flute.extensions.scroll';

    function pane() {
        return /** @type {HTMLElement|null} */ (doc.querySelector('.flute-shell__main'));
    }

    function isList() {
        return !!doc.querySelector('[data-flute-component="extensions-hub-tabs"]');
    }

    function rememberList() {
        if (!isList()) return;
        try {
            global.sessionStorage.setItem(LIST_KEY, global.location.href);
        } catch (e) {
            // Storage off: the back link stays a plain link.
        }
    }

    function saveScroll() {
        var main = pane();
        if (!isList() || !main) return;
        try {
            global.sessionStorage.setItem(SCROLL_KEY, JSON.stringify({ url: global.location.href, top: main.scrollTop }));
        } catch (e) {
            // Storage off: nothing to restore later.
        }
    }

    function restoreScroll() {
        var main = pane();
        if (!isList() || !main) return;
        try {
            var saved = JSON.parse(global.sessionStorage.getItem(SCROLL_KEY) || 'null');
            if (saved && saved.url === global.location.href) main.scrollTop = saved.top;
        } catch (e) {
        }
    }

    rememberList();
    doc.addEventListener('htmx:afterSettle', rememberList);
    doc.addEventListener('htmx:beforeRequest', saveScroll);
    doc.addEventListener('click', saveScroll, true);
    // The shell restores the list from its history cache or refetches it, so
    // the offset is re-applied a few times while the content lands.
    global.addEventListener('popstate', function () {
        [60, 300, 700, 1400].forEach(function (delay) {
            global.setTimeout(function () {
                rememberList();
                restoreScroll();
            }, delay);
        });
    });

    doc.addEventListener(
        'click',
        function (event) {
            var target = /** @type {HTMLElement} */ (event.target);
            var link = target instanceof Element ? /** @type {HTMLAnchorElement|null} */ (target.closest('a[data-history-back]')) : null;
            if (!link || event.metaKey || event.ctrlKey || event.shiftKey) return;
            // history.back() moves the address before the unsaved-changes guard can ask; the plain link waits for its answer.
            var dirty = global.FluteAdminUI && global.FluteAdminUI.dirty;
            if (dirty && typeof dirty.anyDirty === 'function' && dirty.anyDirty()) return;

            var last = null;
            try {
                last = global.sessionStorage.getItem(LIST_KEY);
            } catch (e) {
                last = null;
            }
            if (!last) return;

            var lastUrl = new URL(last, global.location.href);
            if (lastUrl.pathname !== new URL(link.href, global.location.href).pathname) return;

            if (global.history.length > 1 && global.history.state !== null) {
                event.preventDefault();
                event.stopPropagation();
                global.history.back();
                return;
            }
            link.href = lastUrl.href;
        },
        true,
    );

    // Theme cards: the pointer's x position picks the screenshot (touch keeps the first).
    doc.addEventListener('pointermove', function (event) {
        if (event.pointerType !== 'mouse') return;
        var target = /** @type {HTMLElement} */ (event.target);
        if (!(target instanceof Element)) return;

        var scrub = /** @type {HTMLElement|null} */ (target.closest('[data-mp-scrub]'));
        if (!scrub) return;

        var frames = scrub.querySelectorAll('img');
        if (frames.length < 2) return;

        var rect = scrub.getBoundingClientRect();
        var i = Math.min(frames.length - 1, Math.floor(((event.clientX - rect.left) / rect.width) * frames.length));
        scrub.setAttribute('data-frame', String(i));
        frames.forEach(function (frame, n) {
            frame.classList.toggle('is-shown', n === i);
        });
    });

    // Poll an install in flight ([data-mp-install]); the first poll runs it when no queue worker will.
    var BUSY = ['pending', 'queued', 'running', 'preparing'];

    /** @param {HTMLElement} el */
    function pollInstall(el) {
        el.setAttribute('data-mp-polling', '');
        var url = el.getAttribute('data-mp-install') || '';
        var tick = function () {
            if (!el.isConnected) return;
            if (doc.hidden) {
                global.setTimeout(tick, 3000);
                return;
            }
            global
                .fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
                .then(function (r) {
                    return r.ok ? r.json() : null;
                })
                .then(function (data) {
                    if (!el.isConnected) return;
                    if (data && BUSY.indexOf(String(data.state)) === -1) {
                        var api = /** @type {FlutePkgAdminTables|undefined} */ (global.FluteAdminTables);
                        ['marketplace-table', 'marketplace-module-header', 'marketplace-module'].forEach(function (id) {
                            if (api && doc.querySelector('[data-flute-component="' + id + '"]')) api.reloadComponent(id);
                        });
                        return;
                    }
                    var label = el.querySelector('.flute-ui-button__label');
                    var preparing = data && data.state === 'preparing';
                    var text = el.getAttribute(preparing ? 'data-mp-preparing' : 'data-mp-installing');
                    if (label && text && label.textContent !== text) label.textContent = text;
                    var retry = Number(data && data.retry_after);
                    global.setTimeout(tick, retry > 0 ? Math.min(retry, 300) * 1000 : 3000);
                })
                .catch(function () {
                    global.setTimeout(tick, 6000);
                });
        };
        tick();
    }

    // Product page: a thumbnail puts its picture or clip on the stage.
    doc.addEventListener('click', function (event) {
        var target = /** @type {HTMLElement} */ (event.target);
        var thumb = target instanceof Element ? target.closest('[data-mp-thumb]') : null;
        var stage = thumb && thumb.closest('[data-mp-stage]');
        if (!thumb || !stage) return;

        var thumbs = Array.from(stage.querySelectorAll('[data-mp-thumb]'));
        var current = thumbs.indexOf(thumb);
        thumbs.forEach(function (el) {
            el.setAttribute('aria-pressed', String(el === thumb));
        });
        stage.querySelectorAll('[data-mp-slide]').forEach(function (el, n) {
            /** @type {HTMLElement} */ (el).hidden = n !== current;
        });
    });

    // Catalogue clips play only while on screen; with reduced motion the poster stays.
    var clips =
        'IntersectionObserver' in global
            ? new IntersectionObserver(
                  function (entries) {
                      entries.forEach(function (entry) {
                          var video = /** @type {HTMLVideoElement} */ (entry.target);
                          if (entry.isIntersecting && !reducedMotion()) video.play().catch(function () {});
                          else video.pause();
                      });
                  },
                  { threshold: 0.4 },
              )
            : null;

    function reducedMotion() {
        return (
            !!(global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches) ||
            doc.documentElement.getAttribute('data-reduced-motion') === 'true'
        );
    }

    global.setInterval(function () {
        doc.querySelectorAll('[data-mp-install]:not([data-mp-polling])').forEach(function (el) {
            pollInstall(/** @type {HTMLElement} */ (el));
        });
        doc.querySelectorAll('video[data-mp-clip]:not([data-mp-watched])').forEach(function (el) {
            var video = /** @type {HTMLVideoElement} */ (el);
            video.setAttribute('data-mp-watched', '');
            video.muted = true;
            if (clips) clips.observe(video);
        });
    }, 1000);

    doc.addEventListener(
        'pointerleave',
        function (event) {
            var scrub = /** @type {HTMLElement} */ (event.target);
            if (!(scrub instanceof Element) || !scrub.hasAttribute('data-mp-scrub')) return;
            scrub.querySelectorAll('img').forEach(function (frame, n) {
                frame.classList.toggle('is-shown', n === 0);
            });
        },
        true,
    );
})(window);
