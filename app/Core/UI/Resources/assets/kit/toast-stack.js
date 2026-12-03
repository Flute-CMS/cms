// @ts-check
// Toast regions: placement in the top layer, the stacked layout, timers, show / update / dismiss.
(function (window, document) {
    "use strict";
    /** @type {FluteKitToastParts} */
    var K = (window.__fluteUiKitToast = window.__fluteUiKitToast || {});
    if (K.stack || !K.card) return;
    var C = K.card;
    var normalize = C.normalize, create = C.create, handlerOf = C.handlerOf, present = C.present, now = C.now, raf = C.raf;

    var VISIBLE = 3; // live cards per region; the oldest leaves when a 4th arrives
    var PEEK = 10; // collapsed: how far each older card shows behind the front
    var SCALE = 0.05;
    var GAP = 8; // expanded: space between cards
    var ENTER = 8; // px the new card travels in from
    var EXIT_MS = 200;

    /** @type {Record<string, FluteToastRegion>} */
    var regions = {};
    /** @param {HTMLElement} el */
    var supportsPopover = function (el) { return typeof el.showPopover === "function"; };
    /** @param {Element} el */
    var isOpen = function (el) {
        try { return el.matches(":popover-open"); } catch (e) { return false; }
    };
    // Top layer: a modal dialog blocks everything outside its subtree, so the region
    // lives inside the newest modal while one is open and on <body> otherwise.
    /** @returns {HTMLDialogElement|null} */
    var topModal = function () {
        /** @type {ArrayLike<HTMLDialogElement>} */
        var list;
        try { list = document.querySelectorAll("dialog:modal"); } catch (e) { list = document.querySelectorAll("dialog[open]"); }
        // A page morph can take `open` off a modal without closing it: it stays in the
        // top layer but shows nothing, so it is no place for a toast.
        list = Array.prototype.filter.call(list || [], function (/** @type {HTMLDialogElement} */ dialog) { return dialog.open; });
        return list.length ? list[list.length - 1] : null;
    };
    // A modal removed right after close() takes a hosted region with it before any
    // close event reaches the document: watch for that while a region sits in a dialog.
    /** @type {MutationObserver|null} */
    var watcher = null;
    /** @param {boolean} on */
    var watch = function (on) {
        if (!window.MutationObserver) return;
        if (on && !watcher) {
            watcher = new MutationObserver(function () {
                for (var key in regions) if (regions[key]._toasts.length && !regions[key].isConnected) placeAll(true);
            });
            watcher.observe(document.documentElement, { childList: true, subtree: true });
        } else if (!on && watcher) {
            watcher.disconnect();
            watcher = null;
        }
    };
    /** @param {FluteToastRegion} region @param {boolean} reshow */
    var place = function (region, reshow) {
        var modal = topModal();
        var host = modal || document.body;
        if (!host) return;
        if (region.parentNode !== host) {
            host.appendChild(region);
            reshow = true;
        }
        watch(!!modal);
        if (!supportsPopover(region)) return;
        try {
            if (!region._toasts.length) { if (isOpen(region)) region.hidePopover(); return; }
            if (reshow && isOpen(region)) region.hidePopover();
            if (!isOpen(region)) region.showPopover();
        } catch (e) { /* disconnected mid-swap: the next sync re-places it */ }
    };
    /** @param {boolean} reshow */
    var placeAll = function (reshow) {
        for (var key in regions) if (regions[key]._toasts.length) place(regions[key], reshow);
    };

    /** @param {string} placement */
    var regionFor = function (placement) {
        var region = regions[placement];
        if (!region) {
            region = /** @type {FluteToastRegion} */ (/** @type {unknown} */ (document.createElement("div")));
            region.className = "toast-region toast-region--" + placement;
            region.setAttribute("data-toast-region", placement);
            region.setAttribute("aria-live", "polite");
            region.setAttribute("aria-atomic", "false");
            region.setAttribute("popover", "manual");
            region._toasts = [];
            bindRegion(region);
            regions[placement] = region;
        }
        return region;
    };

    /** @param {FluteToastRegion} region */
    var live = function (region) {
        return region._toasts.filter(function (r) { return !r.dismissed; });
    };
    /** @param {FluteToastRecord} rec */
    var measure = function (rec) {
        var el = rec.el, prev = el.style.height;
        el.style.height = "";
        rec.height = el.offsetHeight || 0;
        el.style.height = prev;
    };

    /** Lay the stack out with transforms only (interruptible transitions, no layout thrash). */
    /** @param {FluteToastRegion} region */
    var layout = function (region) {
        var cards = live(region);
        var n = cards.length;
        // A page swap can replace the region while a card is still on its timer: it then has no placement.
        var dir = (region.getAttribute("data-toast-region") || "").indexOf("top") === 0 ? 1 : -1;
        var expanded = !!region._expanded;
        var frontH = n ? cards[n - 1].height : 0;
        var offset = 0;
        for (var i = n - 1; i >= 0; i -= 1) {
            var rec = cards[i], el = rec.el, depth = n - 1 - i;
            var y = expanded ? offset : depth * PEEK;
            if (expanded) offset += rec.height + GAP;
            var scale = expanded ? 1 : 1 - depth * SCALE;
            var h = expanded || !depth ? rec.height : frontH;
            el.style.transform = "translateY(" + (dir * y + (rec.entering ? -dir * ENTER : 0)) + "px) scale(" + scale + ")";
            el.style.height = h ? h + "px" : "";
            el.style.zIndex = String(i + 1);
            el.style.opacity = rec.entering ? "0" : "";
            el.setAttribute("data-frontmost", depth ? "false" : "true");
        }
        var height = expanded ? Math.max(offset - GAP, 0) : frontH + (n > 1 ? (n - 1) * PEEK : 0);
        region.style.height = n ? height + "px" : "";
        if (expanded && n) region.setAttribute("data-expanded", "true");
        else region.removeAttribute("data-expanded");
    };

    var hidden = function () { return document.visibilityState === "hidden"; };
    /** @param {FluteToastRegion} region */
    var paused = function (region) { return !!(region._hover || region._focus) || hidden(); };
    /** @param {FluteToastRecord} rec */
    var arm = function (rec) {
        if (rec.dismissed || !rec.options.duration || rec.timer !== null || paused(rec.region)) return;
        rec.started = now();
        rec.timer = window.setTimeout(function () { dismiss(rec); }, Math.max(rec.remain, 300));
    };
    /** @param {FluteToastRecord} rec */
    var disarm = function (rec) {
        if (rec.timer === null) return;
        window.clearTimeout(rec.timer);
        rec.timer = null;
        rec.remain -= now() - rec.started;
    };
    /** @param {FluteToastRegion} region */
    var syncTimers = function (region) {
        region._toasts.forEach(function (rec) { if (paused(region)) disarm(rec); else arm(rec); });
    };
    /** @param {FluteToastRecord} rec */
    var restart = function (rec) {
        disarm(rec);
        rec.remain = rec.options.duration;
        arm(rec);
    };

    /** @param {FluteToastRegion} region */
    var setExpanded = function (region) {
        var next = !!(region._hover || region._focus);
        if (next !== !!region._expanded) {
            region._expanded = next;
            layout(region);
        }
        syncTimers(region);
    };

    /** @param {FluteToastRegion} region */
    var bindRegion = function (region) {
        region.addEventListener("pointerenter", function () { region._hover = true; setExpanded(region); });
        region.addEventListener("pointerleave", function () { region._hover = false; setExpanded(region); });
        region.addEventListener("focusin", function () { region._focus = true; setExpanded(region); });
        region.addEventListener("focusout", function (e) {
            if (e.relatedTarget && region.contains(/** @type {Node} */ (e.relatedTarget))) return;
            region._focus = false;
            setExpanded(region);
        });
    };

    /** @param {(rec: FluteToastRecord) => boolean} test */
    var find = function (test) {
        for (var key in regions) {
            var hit = live(regions[key]).filter(test)[0];
            if (hit) return hit;
        }
        return null;
    };
    /** @param {unknown} target @returns {FluteToastRecord|null} */
    var recordOf = function (target) {
        if (!target) return null;
        if (typeof target === "string") return find(function (r) { return r.options.id === target; });
        return find(function (r) { return r.el === target; });
    };

    /** @param {FluteToastRecord|null|undefined} rec */
    var dismiss = function (rec) {
        if (!rec || rec.dismissed) return;
        rec.dismissed = true;
        disarm(rec);
        var el = rec.el, region = rec.region;
        el.setAttribute("data-hidden", "true");
        el.style.pointerEvents = "none";
        layout(region);
        var events = rec.options.events;
        var onDismiss = handlerOf(events.dismiss);
        if (typeof onDismiss === "function") onDismiss(el);
        rec.listeners.forEach(function (fn) { fn(el); });
        window.setTimeout(function () {
            if (el.parentNode) el.parentNode.removeChild(el);
            region._toasts.splice(region._toasts.indexOf(rec), 1);
            if (!region._toasts.length) { region._hover = region._focus = region._expanded = false; }
            layout(region);
            place(region, false);
        }, EXIT_MS);
    };

    /** @param {FluteToastRecord} rec */
    var setCount = function (rec) {
        var badge = rec.el.querySelector ? rec.el.querySelector(".toast__count") : null;
        if (!badge) {
            badge = document.createElement("span");
            badge.className = "toast__count";
            var line = rec.el.querySelector(".toast__title") || rec.el.querySelector(".toast__description");
            if (line) line.appendChild(badge);
        }
        badge.textContent = "×" + rec.count;
        rec.el.removeAttribute("data-bump");
        void rec.el.offsetWidth; // restart the bump animation
        rec.el.setAttribute("data-bump", "true");
    };

    /** Swap the content of a live card (loading → success, progress text, ...). */
    /** @param {unknown} target @param {FluteToastInput|string} input @returns {FluteToastCard|null} */
    var update = function (target, input) {
        var rec = recordOf(target);
        if (!rec) return null;
        var base = rec.options;
        var next = normalize(Object.assign({ placement: base.placement, id: base.id }, typeof input === "string" ? { message: input } : input));
        next.__normalized = true;
        var fresh = create(next);
        var el = rec.el;
        el.className = fresh.className;
        el.setAttribute("role", fresh.getAttribute("role") || "");
        el.replaceChildren.apply(el, Array.prototype.slice.call(fresh.childNodes));
        el._toastAction = fresh._toastAction;
        el._toastClose = fresh._toastClose;
        el._toastOptions = next;
        rec.options = next;
        rec.key = keyOf(next);
        measure(rec);
        layout(rec.region);
        restart(rec);
        return el;
    };

    /** @param {FluteToastOptions} o */
    var keyOf = function (o) { return [o.variant, o.title, o.description, o.placement].join("\u0001"); };

    /** @param {FluteToastInput|string} input @returns {FluteToastCard|null} */
    var show = function (input) {
        var o = normalize(input);
        if (!present(o.title) && !present(o.description)) return null;
        if (o.id) {
            var same = recordOf(o.id);
            if (same) return update(same.el, input);
        }
        var key = keyOf(o);
        var region = regionFor(o.placement);
        var twin = o.variant === "loading" || o.id ? null
            : live(region).filter(function (r) { return r.key === key; })[0];
        if (twin) {
            twin.count += 1;
            setCount(twin);
            measure(twin);
            layout(region);
            restart(twin);
            return twin.el;
        }
        o.__normalized = true;
        var el = create(o);
        /** @type {FluteToastRecord} */
        var rec = { el: el, region: region, options: o, key: key, count: 1, timer: null, remain: o.duration,
            started: 0, height: 0, entering: true, dismissed: false, born: now(), listeners: [] };
        el._dismiss = function () { dismiss(rec); };
        el.on = function (name, fn) {
            if (typeof fn !== "function") return el;
            if (name === "dismiss") rec.listeners.push(fn);
            else el.addEventListener(name, function (e) { fn(e, el); });
            return el;
        };
        const onClick = handlerOf(o.events.click);
        if (typeof onClick === "function") el.addEventListener("click", function (e) { onClick(e, el); });

        region._toasts.push(rec);
        region.appendChild(el);
        place(region, false);
        measure(rec);
        layout(region); // enter state: offset + transparent
        var over = live(region);
        while (over.length > VISIBLE) dismiss(over.shift());
        void el.offsetWidth; // commit the enter state so the next layout transitions
        raf(function () {
            rec.entering = false;
            layout(region);
        });
        arm(rec);
        return el;
    };

    /** @template T @param {T} p @param {FluteToastPromiseMessages} [messages] @returns {T} */
    var promise = function (p, messages) {
        var m = messages || {};
        var id = "promise-" + now() + "-" + Math.random().toString(36).slice(2, 7);
        show({ id: id, type: "loading", message: m.loading || "…" });
        /** @param {string} type @param {FluteToastPromiseMessages["success"]} msg @param {unknown} value */
        var settle = function (type, msg, value) {
            var text = typeof msg === "function" ? msg(value) : msg;
            if (text) update(id, { type: type, message: text });
            else dismiss(recordOf(id));
        };
        Promise.resolve(p).then(
            function (v) { settle("success", m.success, v); },
            function (e) { settle("error", m.error, e); },
        );
        return p;
    };

    K.stack = { regions: regions, placeAll: placeAll, live: live, measure: measure, layout: layout, syncTimers: syncTimers,
        recordOf: recordOf, dismiss: dismiss, update: update, show: show, promise: promise, EXIT_MS: EXIT_MS };
})(window, document);
