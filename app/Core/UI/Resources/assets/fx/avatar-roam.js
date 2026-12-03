// @ts-check
/* FluteBotAvatar.spot: one shared working bot that flies to the latest place Flute AI works in. */
(function () {
    'use strict';

    var kit = window.FluteBotAvatar;
    if (!kit || kit.spot) return;
    var mount = kit.mount;

    var SIZE = 22;
    var FLY_MS = 450;
    var HIDE_MS = 400;
    /** @typedef {{el: HTMLElement, size: number, handle: {release(): void}}} Spot */
    /** @type {Spot[]} */
    var spots = [];
    /** @type {{host: HTMLElement, bot: ReturnType<typeof mount>, x: number, y: number, s: number, at: Spot | null, visible: boolean, hiddenAt: number, from: {x: number, y: number, s: number, t0: number} | null} | null} */
    var roam = null;
    var tick = 0;

    function still() {
        return matchMedia('(prefers-reduced-motion: reduce)').matches
            || !!document.querySelector('[data-reduced-motion="true"]');
    }

    /* A slot counts only while a reader can see it: laid out, on screen, and not under something drawn over it (a modal, a sticky bar, a scrolled-away list). */
    /** @param {HTMLElement} el */
    function placeOf(el) {
        if (el.checkVisibility && !el.checkVisibility({ contentVisibilityAuto: true, visibilityProperty: true, opacityProperty: true })) return null;
        var r = el.getBoundingClientRect();
        if (!r.width || !r.height) return null;
        var cx = r.left + r.width / 2, cy = r.top + r.height / 2;
        if (cx < 0 || cy < 0 || cx > window.innerWidth || cy > window.innerHeight) return null;
        var hit = document.elementFromPoint(cx, cy);
        if (!hit || !(el.contains(hit) || hit.contains(el))) return null;
        return { x: cx, y: cy, w: r.width };
    }

    function bot() {
        if (roam && roam.host.isConnected) return roam;
        var host = document.createElement('div');
        host.className = 'fx-bot-roam';
        host.setAttribute('aria-hidden', 'true');
        host.style.cssText = 'position:fixed;left:0;top:0;width:' + SIZE + 'px;height:' + SIZE + 'px;pointer-events:none;'
            + 'z-index:calc(var(--ui-z-dropdown, 1000) - 1);opacity:0;transition:opacity .25s ease-out;transform-origin:50% 50%';
        document.body.appendChild(host);
        roam = { host: host, bot: mount(host, { state: 'working', size: SIZE }), x: 0, y: 0, s: 1, at: null, visible: false, hiddenAt: 0, from: null };
        return roam;
    }

    /** @param {{animate?: boolean}} [how] */
    function leave(how) {
        if (!roam) return;
        var gone = roam;
        roam = null;
        if (!how || !how.animate || !gone.visible) { gone.bot.destroy(); gone.host.remove(); return; }
        gone.bot.destroy({ animate: true });
        setTimeout(function () { gone.host.remove(); }, HIDE_MS);
    }

    /* Nothing visible to sit on: fade, and past the fade stop drawing; the slots are still watched. */
    /** @param {number} now */
    function hide(now) {
        if (!roam) return;
        if (roam.visible) { roam.visible = false; roam.hiddenAt = now; roam.host.style.opacity = '0'; roam.at = null; return; }
        if (now - roam.hiddenAt > HIDE_MS) leave();
    }

    /** @param {number} now */
    function step(now) {
        tick = 0;
        spots = spots.filter(function (s) { return s.el.isConnected; });
        if (!spots.length) { leave({ animate: true }); return; }
        tick = requestAnimationFrame(step);
        /** @type {Spot | null} */ var target = null;
        var place = null;
        for (var i = spots.length - 1; i >= 0 && !place; i--) {
            place = placeOf(spots[i].el);
            if (place) target = spots[i];
        }
        if (!target || !place) { hide(now); return; }
        var b = bot();
        var tx = place.x, ty = place.y, ts = (target.size || place.w) / SIZE;
        if (b.at !== target) {
            b.from = b.at && b.visible && !still() ? { x: b.x, y: b.y, s: b.s, t0: now } : null;
            b.at = target;
        }
        if (b.from) {
            var t = Math.min(1, (now - b.from.t0) / FLY_MS);
            var e = 1 - Math.pow(1 - t, 3);
            var lift = Math.min(40, Math.hypot(tx - b.from.x, ty - b.from.y) * 0.3) * Math.sin(Math.PI * t);
            tx = b.from.x + (tx - b.from.x) * e;
            ty = b.from.y + (ty - b.from.y) * e - lift;
            ts = b.from.s + (ts - b.from.s) * e;
            if (t >= 1) b.from = null;
        }
        b.x = tx; b.y = ty; b.s = ts;
        b.host.style.transform = 'translate(' + (tx - SIZE / 2) + 'px,' + (ty - SIZE / 2) + 'px) scale(' + ts + ')';
        if (!b.visible) { b.visible = true; b.host.style.opacity = '1'; }
    }

    function kick() {
        if (!tick) tick = requestAnimationFrame(step);
    }

    /**
     * Holds a place for the shared bot until release() or until the slot leaves the DOM.
     * @param {HTMLElement} el an empty slot of the bot's size
     * @param {{size?: number}} [opts]
     */
    function spot(el, opts) {
        var known = spots.filter(function (s) { return s.el === el; })[0];
        if (known) {
            spots.splice(spots.indexOf(known), 1);
            spots.push(known);
            kick();
            return known.handle;
        }
        /** @type {Spot} */
        var entry = { el: el, size: (opts && opts.size) || 0, handle: { release: function () {
            var i = spots.indexOf(entry);
            if (i < 0) return;
            spots.splice(i, 1);
            kick();
        } } };
        spots.push(entry);
        kick();
        return entry.handle;
    }

    kit.spot = spot;
})();
