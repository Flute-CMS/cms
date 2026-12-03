// @ts-check
/**
 * Block animations on the public site (motion.css). Loaded only on a page where some block carries a
 * preset. Scroll entrances: an IntersectionObserver adds `is-in` once. Parallax: the background of a
 * `[data-fs-parallax]` block drifts with the scroll (transform only). Nothing moves under reduced motion
 * (OS setting, `data-reduce-motion`, or the theme's motion set to none): `fs-still` on <html>. The Studio
 * canvas gets `fs-static` — no entrances while editing — and `FluteBlockMotion.play(block)` for «Play».
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteBlockMotion) return;

    var html = doc.documentElement;
    var ITEMS = ':is([data-fs-slot="items"], [data-fs-drop]) > *';
    var STEP_CAP = 12;
    /** @type {IntersectionObserver | null} */
    var watcher = null;
    /** @type {HTMLElement[]} */
    var layers = [];
    var ticking = false;

    function still() {
        var reduce = global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var theme = global.getComputedStyle(html).getPropertyValue('--motion').trim();

        return reduce || html.getAttribute('data-reduce-motion') === 'true' || theme === 'none';
    }

    function canvas() {
        return global.parent !== global && /[?&]studio=canvas\b/.test(global.location.search);
    }

    /** Stagger order of a block's items: CSS reads `--fs-i`. @param {Element} block */
    function number(block) {
        Array.prototype.forEach.call(block.querySelectorAll(ITEMS), function (item, index) {
            item.style.setProperty('--fs-i', String(Math.min(index, STEP_CAP)));
        });
    }

    /** @param {ParentNode} root */
    function scan(root) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-fs-enter]:not(.is-in)'), function (block) {
            number(block);
            if (watcher) watcher.observe(block);
            else block.classList.add('is-in');
        });

        layers = Array.prototype.slice.call(doc.querySelectorAll('[data-fs-parallax] > [data-fs-slot="media"]'));
        drift();
    }

    function drift() {
        ticking = false;
        var middle = global.innerHeight / 2;

        layers.forEach(function (layer) {
            var box = layer.parentElement ? layer.parentElement.getBoundingClientRect() : null;

            if (!box || box.bottom < 0 || box.top > global.innerHeight) return;
            layer.style.setProperty('--fs-parallax', Math.round(( box.top + box.height / 2 - middle ) * -0.12) + 'px');
        });
    }

    function onScroll() {
        if (!ticking && layers.length) {
            ticking = true;
            global.requestAnimationFrame(drift);
        }
    }

    /** One run of a block's entrance on demand (the Studio «Play» button). @param {Element | null} block */
    function play(block) {
        if (!(block instanceof HTMLElement)) return;

        number(block);
        block.classList.remove('fs-play');
        void block.offsetWidth;
        block.classList.add('fs-play');
        global.clearTimeout(Number(block.getAttribute('data-fs-play-timer') || 0));
        block.setAttribute('data-fs-play-timer', String(global.setTimeout(function () {
            block.classList.remove('fs-play');
        }, 3000)));
    }

    function boot() {
        if (still()) {
            html.classList.add('fs-still');
            return;
        }

        if (canvas()) {
            html.classList.add('fs-static');
            return;
        }

        if ('IntersectionObserver' in global) {
            watcher = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting || !watcher) return;
                    entry.target.classList.add('is-in');
                    watcher.unobserve(entry.target);
                });
            }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });
        }

        scan(doc);
        global.addEventListener('scroll', onScroll, { passive: true });
        global.addEventListener('resize', onScroll, { passive: true });
        doc.addEventListener('htmx:afterSettle', function () { scan(doc); });
    }

    global.FluteBlockMotion = { play: play };

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', boot);
    else boot();
})(window);
