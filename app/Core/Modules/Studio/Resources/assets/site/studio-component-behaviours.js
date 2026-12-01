// @ts-check
/**
 * Whitelisted behaviours of authored components (no author JS): tabs, carousel, toggle, count, video embed and marquee, driven by data-lx-* attributes.
 * Delegated listeners and a MutationObserver, so blocks re-rendered by the canvas are picked up too.
 */
(function (global) {
    'use strict';

    var doc = global.document;

    if (!doc || global.FluteComponentBehaviours) return;

    /** @param {Element} tabs @param {string} selector @return {HTMLElement[]} */
    function own(tabs, selector) {
        return Array.prototype.filter.call(tabs.querySelectorAll(selector), function (el) {
            return el.closest('[data-lx-tabs]') === tabs;
        });
    }

    // The tab a visitor chose survives a live refresh of the block (the swap brings the first tab back).
    /** @type {Record<string, (string | null)[]>} */
    var kept = {};

    doc.addEventListener('htmx:beforeSwap', function (event) {
        var block = event.target instanceof Element ? event.target : null;
        var id = block && block.getAttribute('data-fs-id');
        if (!block || !id) return;
        kept[id] = Array.from(block.querySelectorAll('[data-lx-tabs]')).map(function (tabs) {
            var on = own(tabs, '[data-lx-tab][aria-selected="true"]')[0];
            return on ? on.getAttribute('data-lx-tab') : null;
        });
    });

    /** @param {Element} tabs @param {string | null} key @param {boolean} [focus] */
    function select(tabs, key, focus) {
        own(tabs, '[data-lx-tab]').forEach(function (tab) {
            var on = tab.getAttribute('data-lx-tab') === key;
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.setAttribute('tabindex', on ? '0' : '-1');
            tab.classList.toggle('is-active', on);
            if (on && focus) tab.focus();
        });
        own(tabs, '[data-lx-panel]').forEach(function (panel) {
            var on = panel.getAttribute('data-lx-panel') === key;
            panel.setAttribute('role', 'tabpanel');
            panel.hidden = !on;
            panel.classList.toggle('is-active', on);
        });
    }

    /** @param {ParentNode} root */
    function init(root) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-lx-tabs]'), function (tabs) {
            var list = own(tabs, '[data-lx-tab]');
            if (!list.length) return;
            var block = tabs.closest('[data-fs-id]');
            var id = block ? block.getAttribute('data-fs-id') || '' : '';
            var was = block && kept[id] ? kept[id][Array.prototype.indexOf.call(block.querySelectorAll('[data-lx-tabs]'), tabs)] : null;
            var current = list.filter(function (t) { return t.getAttribute('data-lx-tab') === was; })[0]
                || list.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || list[0];
            select(tabs, current.getAttribute('data-lx-tab'));
        });
        Array.prototype.forEach.call(root.querySelectorAll('[data-lx-carousel]'), ends);
        Array.prototype.forEach.call(root.querySelectorAll('[data-lx-toggle]'), function (button) {
            if (!button.hasAttribute('aria-expanded')) toggle(button, false);
            else toggle(button, button.getAttribute('aria-expanded') === 'true');
        });
        Array.prototype.forEach.call(root.querySelectorAll('[data-lx-count]:not([data-lx-counted])'), function (el) {
            el.setAttribute('data-lx-counted', '');
            var block = el.closest('[data-fs-id]');
            // a block the server just refreshed (LiveRefresh) must not replay the count on every poll
            if (counter && !still() && !(block && kept[block.getAttribute('data-fs-id') || ''])) counter.observe(el);
        });
        if (!canvas()) Array.prototype.forEach.call(root.querySelectorAll('[data-lx-marquee]:not([data-lx-marquee-on])'), marquee);
        Array.prototype.forEach.call(root.querySelectorAll('[data-lx-embed]:not([role]):not([data-lx-playing])'), function (box) {
            // without its own play button the facade itself is the control
            if (!box.querySelector('[data-lx-play]')) {
                box.setAttribute('role', 'button');
                box.setAttribute('tabindex', '0');
            }
        });
        kept = {};
    }

    function canvas() {
        return global.parent !== global && /[?&]studio=canvas\b/.test(global.location.search);
    }

    /** @type {Record<string, {id: RegExp, url: (id: string, host: string) => string}>} */
    var EMBEDS = {
        youtube: { id: /^[A-Za-z0-9_-]{11}$/, url: function (id) { return 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0'; } },
        twitch: {
            id: /^(?:v\d{5,12}|[A-Za-z0-9_]{3,25})$/,
            url: function (id, host) {
                return 'https://player.twitch.tv/?' + (/^v\d+$/.test(id) ? 'video=' + id : 'channel=' + id) + '&parent=' + encodeURIComponent(host) + '&autoplay=true';
            },
        },
        vk: {
            id: /^-?\d{1,12}_\d{1,12}$/,
            url: function (id) { var at = id.lastIndexOf('_'); return 'https://vk.com/video_ext.php?oid=' + id.slice(0, at) + '&id=' + id.slice(at + 1) + '&autoplay=1'; },
        },
        rutube: { id: /^[a-f0-9]{32}$/, url: function (id) { return 'https://rutube.ru/play/embed/' + id + '?autoplay=1'; } },
    };

    /** The player address on the provider's fixed origin, or null for an unknown provider or an id of the wrong shape. @param {string} provider @param {string} id @param {string} host */
    function embedUrl(provider, id, host) {
        var embed = Object.prototype.hasOwnProperty.call(EMBEDS, provider) ? EMBEDS[provider] : null;
        return embed && embed.id.test(id) ? embed.url(id, host) : null;
    }

    /** @param {Element} box */
    function play(box) {
        if (canvas() || box.hasAttribute('data-lx-playing')) return;
        var provider = box.getAttribute('data-lx-embed') || '';
        var url = embedUrl(provider, box.getAttribute('data-lx-video') || '', global.location.hostname);
        if (!url) return;
        var heading = box.querySelector('h1, h2, h3, h4, h5, h6');
        var frame = doc.createElement('iframe');
        frame.src = url;
        frame.title = box.getAttribute('title') || (heading && heading.textContent || '').trim() || provider;
        frame.allow = 'autoplay; fullscreen; picture-in-picture';
        frame.allowFullscreen = true;
        frame.referrerPolicy = 'strict-origin-when-cross-origin';
        box.setAttribute('data-lx-playing', '');
        box.removeAttribute('role');
        box.removeAttribute('tabindex');
        box.appendChild(frame);
        frame.focus();
    }

    // Two copies of the content scroll as one row; the second is a picture of the first for screen readers and the keyboard.
    /** @param {Element} box */
    function marquee(box) {
        if (still()) return;
        var group = doc.createElement('div');
        group.setAttribute('data-lx-marquee-group', '');
        while (box.firstChild) group.appendChild(box.firstChild);
        var copy = /** @type {HTMLElement} */ (group.cloneNode(true));
        copy.setAttribute('aria-hidden', 'true');
        copy.inert = true;
        // the copy must not join a lightbox group twice
        copy.querySelectorAll('[data-lightbox]').forEach(function (n) { n.removeAttribute('data-lightbox'); });
        var row = doc.createElement('div');
        row.setAttribute('data-lx-marquee-track', '');
        row.append(group, copy);
        box.appendChild(row);
        box.setAttribute('data-lx-marquee-on', '');
        var pick = box.getAttribute('data-lx-marquee');
        var speed = pick === 'slow' ? 30 : pick === 'fast' ? 90 : 55;
        function pace() { row.style.setProperty('--lx-marquee-time', Math.max(4, group.offsetWidth / speed) + 's'); }
        pace();
        if (!('ResizeObserver' in global)) return;
        var watch = new ResizeObserver(pace);
        watch.observe(group);
        if (global.Flute && global.Flute.lifetime) global.Flute.lifetime(box).addEventListener('abort', function () { watch.disconnect(); }, { once: true });
    }

    /** @param {Element} button @param {boolean} open */
    function toggle(button, open) {
        var scope = button.closest('[data-fs-id], [data-studio-component]') || doc;
        var key = button.getAttribute('data-lx-toggle');
        button.setAttribute('aria-expanded', String(open));
        Array.prototype.forEach.call(scope.querySelectorAll('[data-lx-target]'), function (/** @type {HTMLElement} */ panel) {
            if (panel.getAttribute('data-lx-target') === key) panel.hidden = !open;
        });
    }

    function still() {
        var html = doc.documentElement;
        return (global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches)
            || html.getAttribute('data-reduce-motion') === 'true'
            || global.getComputedStyle(html).getPropertyValue('--motion').trim() === 'none';
    }

    /** @param {Element} el */
    function count(el) {
        var text = el.textContent || '';
        var found = /\d[\d\s\u00a0,.]*\d|\d/.exec(text);
        // ponytail: whole numbers only; a decimal ("4.5") stays as written
        if (!found || /[.,]\d{1,2}$/.test(found[0])) return;
        var number = found[0];
        var end = parseInt(number.replace(/\D/g, ''), 10);
        var grouped = /\D/.test(number);
        var began = 0;
        /** @param {number} now */
        function frame(now) {
            began = began || now;
            var t = Math.min(1, (now - began) / 900);
            var value = Math.round(end * (1 - Math.pow(1 - t, 3)));
            el.textContent = t === 1 ? text : text.replace(number, grouped ? value.toLocaleString(doc.documentElement.lang || undefined) : String(value));
            if (t < 1) global.requestAnimationFrame(frame);
        }
        global.requestAnimationFrame(frame);
    }

    var counter = 'IntersectionObserver' in global
        ? new IntersectionObserver(function (entries, watcher) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                watcher.unobserve(entry.target);
                count(entry.target);
            });
        }, { threshold: 0.4 })
        : null;

    /** @param {Element} carousel */
    function track(carousel) {
        return carousel.querySelector('[data-lx-track]') || carousel;
    }

    /** @param {Element} carousel */
    function ends(carousel) {
        var row = track(carousel);
        var start = row.scrollLeft <= 1;
        var end = row.scrollLeft + row.clientWidth >= row.scrollWidth - 1;
        carousel.querySelectorAll('[data-lx-prev]').forEach(function (b) { b.setAttribute('aria-disabled', String(start)); });
        carousel.querySelectorAll('[data-lx-next]').forEach(function (b) { b.setAttribute('aria-disabled', String(end)); });
    }

    doc.addEventListener('click', function (event) {
        var target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        var tab = target.closest('[data-lx-tab]');
        var tabs = tab && tab.closest('[data-lx-tabs]');
        if (tab && tabs) {
            select(tabs, tab.getAttribute('data-lx-tab'));
            return;
        }

        var embed = target.closest('[data-lx-embed]');
        if (embed && !target.closest('a[href]')) {
            play(embed);
            return;
        }

        var button = target.closest('[data-lx-toggle]');
        if (button) {
            toggle(button, button.getAttribute('aria-expanded') !== 'true');
            return;
        }

        var step = target.closest('[data-lx-prev], [data-lx-next]');
        var carousel = step && step.closest('[data-lx-carousel]');
        if (!step || !carousel) return;

        var row = track(carousel);
        var still = global.matchMedia && global.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var dir = step.hasAttribute('data-lx-next') ? 1 : -1;
        row.scrollBy({ left: dir * Math.max(1, row.clientWidth * 0.9), behavior: still ? 'auto' : 'smooth' });
    });

    doc.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            Array.prototype.forEach.call(doc.querySelectorAll('[data-lx-dialog]:not([hidden])'), function (dialog) {
                var scope = dialog.closest('[data-fs-id], [data-studio-component]') || doc;
                Array.prototype.forEach.call(scope.querySelectorAll('[data-lx-toggle][aria-expanded="true"]'), function (button) {
                    if (button.getAttribute('data-lx-toggle') === dialog.getAttribute('data-lx-target')) toggle(button, false);
                });
            });
            return;
        }

        var target = event.target instanceof Element ? event.target : null;
        if (target && target.matches('[data-lx-embed][role="button"]') && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            play(target);
            return;
        }

        var tab = target && target.closest('[data-lx-tab]');
        var tabs = tab && tab.closest('[data-lx-tabs]');
        if (!tab || !tabs) return;

        var list = own(tabs, '[data-lx-tab]');
        var at = list.indexOf(/** @type {HTMLElement} */ (tab));
        var next = { ArrowRight: at + 1, ArrowDown: at + 1, ArrowLeft: at - 1, ArrowUp: at - 1, Home: 0, End: list.length - 1 }[event.key];
        if (next === undefined) return;

        event.preventDefault();
        select(tabs, list[(next + list.length) % list.length].getAttribute('data-lx-tab'), true);
    });

    doc.addEventListener('scroll', function (event) {
        var row = event.target instanceof Element ? event.target : null;
        var carousel = row && row.closest('[data-lx-carousel]');
        if (carousel) ends(carousel);
    }, true);

    var ROOTS = '[data-lx-tabs], [data-lx-carousel], [data-lx-toggle], [data-lx-count], [data-lx-marquee], [data-lx-embed]';

    function start() {
        init(doc);
        new MutationObserver(function (records) {
            records.forEach(function (record) {
                record.addedNodes.forEach(function (node) {
                    if (node instanceof Element && (node.matches(ROOTS) || node.querySelector(ROOTS))) {
                        init(node.parentNode || node);
                    }
                });
            });
        }).observe(doc.documentElement, { childList: true, subtree: true });
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start);
    else start();

    global.FluteComponentBehaviours = { init: init, embedUrl: embedUrl };
})(window);
