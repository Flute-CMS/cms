// @ts-check
/**
 * One image viewer for the site, admin and modules.
 *
 * `<a href="full.png" data-lightbox="g" data-lightbox-caption>` or `<img data-lightbox="g">` (data-lightbox-src for the full size);
 * `LightboxKit.open(elements|urls, index)` opens one from code.
 * A trigger holding a <video> opens as a clip with controls.
 * Elements sharing a `data-lightbox` value form one group (document order, hidden ones count too). Delegated on document, so htmx swaps need nothing.
 *
 * Native <dialog> in the top layer; labels come from window.FluteLightboxL10n.
 */
(function (window, document) {
    'use strict';

    if (window.LightboxKit) return;

    var DURATION = 260;
    var SWIPE = 50;

    /** @type {{el: Element|null, src: string, caption: string, clip: HTMLVideoElement|null}[]} */
    var items = [];
    var index = 0;
    /** @type {HTMLDialogElement|null} */
    var box = null;
    /** @type {Element|null} */
    var opener = null;

    /** @param {string} key @param {string} fallback */
    function t(key, fallback) {
        /** @type {Record<string, unknown>} */
        var l10n = window.FluteLightboxL10n || {};
        var value = l10n[key];
        return typeof value === 'string' ? value : fallback;
    }

    function reduced() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
            || document.documentElement.getAttribute('data-reduced-motion') === 'true';
    }

    /** @param {Element} el */
    function itemOf(el) {
        var img = el.tagName === 'IMG' ? /** @type {HTMLImageElement} */ (el) : el.querySelector('img');
        var clip = el.querySelector('video');
        var src = el.getAttribute('data-lightbox-src')
            || (el.tagName === 'A' ? el.getAttribute('href') : '')
            || (img ? img.currentSrc || img.src : '')
            || '';
        var caption = el.getAttribute('data-lightbox-caption') || (img && img.getAttribute('alt')) || (clip && clip.getAttribute('aria-label')) || el.getAttribute('title') || '';
        return { el: el, src: src, caption: caption, clip: clip };
    }

    /** @param {string} cls @param {string} label @param {string} [text] */
    function button(cls, label, text) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'lightbox__btn lightbox__btn--' + cls;
        b.setAttribute('aria-label', label);
        b.setAttribute('data-lightbox-' + cls, '');
        if (text) b.textContent = text;
        return b;
    }

    function build() {
        if (box) return box;
        box = document.createElement('dialog');
        box.className = 'lightbox';
        box.setAttribute('aria-label', t('title', 'Image viewer'));
        box.innerHTML = '<div class="lightbox__stage" data-lightbox-stage><img class="lightbox__img" alt="" draggable="false"></div>'
            + '<p class="lightbox__bar"><span class="lightbox__caption"></span><span class="lightbox__count" aria-live="polite"></span></p>';
        box.appendChild(button('close', t('close', 'Close'), '×'));
        box.appendChild(button('prev', t('prev', 'Previous'), ''));
        box.appendChild(button('next', t('next', 'Next'), ''));
        box.addEventListener('click', onBoxClick);
        box.addEventListener('cancel', function (e) {
            e.preventDefault();
            close();
        });
        bindSwipe(box);
        document.body.appendChild(box);
        return box;
    }

    function img() {
        return /** @type {HTMLImageElement} */ (build().querySelector('.lightbox__img'));
    }

    /** @returns {HTMLElement} what the stage shows now: the picture or the clip */
    function shown() {
        return /** @type {HTMLElement|null} */ (build().querySelector('.lightbox__clip')) || img();
    }

    /** @param {HTMLVideoElement} from */
    function clipOf(from) {
        var video = /** @type {HTMLVideoElement} */ (from.cloneNode(true));
        Array.from(video.attributes).forEach(function (a) {
            if (['poster', 'src', 'aria-label'].indexOf(a.name) < 0) video.removeAttribute(a.name);
        });
        video.className = 'lightbox__clip';
        video.controls = true;
        video.muted = true;
        video.loop = true;
        video.playsInline = true;
        video.autoplay = !reduced();
        return video;
    }

    function dropClip() {
        var video = /** @type {HTMLVideoElement|null} */ (build().querySelector('.lightbox__clip'));
        if (!video) return;
        video.pause();
        video.remove();
    }

    function stage() {
        return /** @type {HTMLElement} */ (build().querySelector('.lightbox__stage'));
    }

    function render() {
        var d = build();
        var item = items[index];
        var image = img();
        unzoom();
        dropClip();
        image.hidden = !!item.clip;
        if (item.clip) {
            image.removeAttribute('src');
            stage().appendChild(clipOf(item.clip));
        } else {
            image.src = item.src;
        }
        image.alt = item.caption;
        /** @type {HTMLElement} */ (d.querySelector('.lightbox__caption')).textContent = item.caption;
        /** @type {HTMLElement} */ (d.querySelector('.lightbox__count')).textContent = items.length > 1
            ? t('counter', ':current / :total').replace(':current', String(index + 1)).replace(':total', String(items.length))
            : '';
        d.toggleAttribute('data-single', items.length < 2);
        [index - 1, index + 1].forEach(function (i) {
            var n = items[(i + items.length) % items.length];
            if (n && n.src && !n.clip) new Image().src = n.src;
        });
    }

    /** Thumbnail rect to animate from/to, when it is on screen. */
    function thumbRect() {
        var el = items[index] && items[index].el;
        if (!el) return null;
        var target = el.tagName === 'IMG' ? el : el.querySelector('img, video') || el;
        var r = target.getBoundingClientRect();
        var visible = r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < window.innerHeight;
        return visible ? r : null;
    }

    /** @param {boolean} opening */
    function flip(opening) {
        var image = shown();
        var from = thumbRect();
        var to = image.getBoundingClientRect();
        var fade = [{ opacity: 0 }, { opacity: 1 }];
        var opts = { duration: reduced() ? 120 : DURATION, easing: 'cubic-bezier(.2,.8,.2,1)', fill: /** @type {FillMode} */ ('both') };
        var backdrop = build().animate(opening ? fade : fade.slice().reverse(), opts);
        if (reduced() || !from || !to.width || !image.animate) {
            return backdrop.finished;
        }
        var dx = from.left + from.width / 2 - (to.left + to.width / 2);
        var dy = from.top + from.height / 2 - (to.top + to.height / 2);
        var s = Math.max(from.width / to.width, from.height / to.height);
        var frames = [
            { transform: 'translate(' + dx + 'px,' + dy + 'px) scale(' + s + ')', opacity: 0.6 },
            { transform: 'none', opacity: 1 },
        ];
        image.animate(opening ? frames : frames.slice().reverse(), opts);
        return backdrop.finished;
    }

    /**
     * @param {Array<Element|string>} list
     * @param {number} at
     * @param {Element=} from the element focus returns to
     */
    function open(list, at, from) {
        items = list.map(function (x) {
            return typeof x === 'string' ? { el: null, src: x, caption: '', clip: null } : itemOf(x);
        }).filter(function (x) {
            return !!x.src;
        });
        if (!items.length) return;
        index = Math.max(0, Math.min(at || 0, items.length - 1));
        opener = from || null;
        var d = build();
        render();
        d.showModal();
        // Otherwise the clip gets focus and eats the arrow keys.
        /** @type {HTMLElement} */ (d.querySelector('[data-lightbox-close]')).focus({ preventScroll: true });
        var image = img();
        var go = function () {
            flip(true);
        };
        items[index].clip || (image.complete && image.naturalWidth) ? go() : image.addEventListener('load', go, { once: true });
    }

    function close() {
        const d = box;
        if (!d || !d.open) return;
        var done = function () {
            d.close();
            dropClip();
            d.getAnimations().forEach(function (a) {
                a.cancel();
            });
            if (opener && /** @type {HTMLElement} */ (opener).focus) /** @type {HTMLElement} */ (opener).focus({ preventScroll: true });
        };
        unzoom();
        flip(false).then(done, done);
    }

    /** @param {number} delta */
    function step(delta) {
        if (items.length < 2) return;
        index = (index + delta + items.length) % items.length;
        render();
        if (!reduced()) {
            shown().animate(
                [{ opacity: 0, transform: 'translateX(' + delta * 24 + 'px)' }, { opacity: 1, transform: 'none' }],
                { duration: 180, easing: 'ease-out' },
            );
        }
    }

    function unzoom() {
        if (box) box.removeAttribute('data-zoomed');
    }

    /** @param {MouseEvent} e */
    function toggleZoom(e) {
        var d = build();
        var image = img();
        if (d.hasAttribute('data-zoomed')) {
            unzoom();
            return;
        }
        var r = image.getBoundingClientRect();
        var fx = (e.clientX - r.left) / r.width;
        var fy = (e.clientY - r.top) / r.height;
        if (image.naturalWidth <= r.width * 1.1) return;
        d.setAttribute('data-zoomed', '');
        var s = stage();
        s.scrollLeft = fx * image.naturalWidth - s.clientWidth / 2;
        s.scrollTop = fy * image.naturalHeight - s.clientHeight / 2;
    }

    /** @param {MouseEvent} e */
    function onBoxClick(e) {
        var target = /** @type {Element} */ (e.target);
        if (target.closest('[data-lightbox-close]')) return close();
        if (target.closest('[data-lightbox-prev]')) return step(-1);
        if (target.closest('[data-lightbox-next]')) return step(1);
        if (target.classList.contains('lightbox__img')) return toggleZoom(e);
        if (target === box || target.hasAttribute('data-lightbox-stage') || target.classList.contains('lightbox__bar')) close();
    }

    /** @param {HTMLElement} d */
    function bindSwipe(d) {
        var x0 = 0;
        var y0 = 0;
        var on = false;
        d.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'mouse' || d.hasAttribute('data-zoomed')) return;
            on = !(e.target instanceof HTMLVideoElement);
            x0 = e.clientX;
            y0 = e.clientY;
        });
        d.addEventListener('pointerup', function (e) {
            if (!on) return;
            on = false;
            var dx = e.clientX - x0;
            var dy = e.clientY - y0;
            if (Math.abs(dx) > SWIPE && Math.abs(dx) > Math.abs(dy)) step(dx < 0 ? 1 : -1);
            else if (dy > SWIPE * 2 && Math.abs(dy) > Math.abs(dx)) close();
        });
        d.addEventListener('pointercancel', function () {
            on = false;
        });
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var target = /** @type {Element} */ (e.target);
        var trigger = target instanceof Element ? target.closest('[data-lightbox]') : null;
        if (!trigger || (box && box.contains(trigger))) return;
        var group = trigger.getAttribute('data-lightbox') || '';
        var list = group
            ? Array.prototype.slice.call(document.querySelectorAll('[data-lightbox="' + (window.CSS && CSS.escape ? CSS.escape(group) : group) + '"]'))
            : [trigger];
        e.preventDefault();
        e.stopPropagation();
        open(list, list.indexOf(trigger), trigger);
    }, true);

    document.addEventListener('keydown', function (e) {
        if (!box || !box.open) return;
        if (e.target instanceof HTMLVideoElement) return;
        if (e.key === 'ArrowRight') step(1);
        else if (e.key === 'ArrowLeft') step(-1);
    });

    window.LightboxKit = { open: open, close: close };
})(window, document);
