// @ts-check
/**
 * ToastKit — the one toast runtime for the public site and the admin.
 *
 *   ToastKit.show({ message, title?, type?, duration?, action?, actions?, id?, placement? }) -> element
 *   ToastKit.update(idOrElement, options) · ToastKit.dismiss(idOrElement?) · ToastKit.promise(p, msgs)
 *   window.notyf = ToastKit.api (open/success/error/warning/info/loading/promise/dismiss)
 *   window.__fluteToasts.push(options)   — safe before this module runs (server partials)
 *
 * Newest card in front, 3 visible; identical live messages collapse into one card with a ×N counter. The region is a popover inside the topmost modal: outside it, a top-layer popover would be inert.
 */
// Entrypoint: toast-card.js and toast-stack.js load before this file.
(function (window, document) {
    "use strict";
    var K = window.__fluteUiKitToast;
    if (!K || !K.card || !K.stack) throw new Error("kit/toast.js: load every kit/toast-*.js chunk first");
    var S = K.stack;
    var regions = S.regions, placeAll = S.placeAll, live = S.live, measure = S.measure, layout = S.layout, syncTimers = S.syncTimers,
        recordOf = S.recordOf, dismiss = S.dismiss, update = S.update, show = S.show, promise = S.promise, EXIT_MS = S.EXIT_MS;
    var now = K.card.now, create = K.card.create, safeHref = K.card.safeHref;
    var SWIPE = 56;
    var STASH = "flute:pending-toasts";

    document.addEventListener("click", function (event) {
        var t = /** @type {Element|null} */ (event.target);
        if (!t || !t.closest) return;
        var card = t.closest(".toast");
        if (!card) return;
        var rec = recordOf(card);
        if (t.closest(".toast__close-button")) {
            if (rec) dismiss(rec);
            else fadeStatic(card);
            return;
        }
        var action = /** @type {FluteToastActionEl|null} */ (t.closest(".toast__action"));
        if (action && rec) {
            var o = rec.options;
            var one = o.actions[action._toastActionIndex || 0] || o.action || {};
            var cb = one.callback || (one === o.action ? o.actionCallback : null);
            var result = typeof cb === "function" ? cb(event, card) : undefined;
            if (one.dismiss === true || one.wire || result === true || action.tagName === "A") dismiss(rec);
        }
    });
    // Blade-rendered <x-toast> (catalog, static pages) has no record: fade and remove.
    /** @param {Element} card */
    var fadeStatic = function (card) {
        card.setAttribute("data-hidden", "true");
        window.setTimeout(function () { if (card.parentNode) card.parentNode.removeChild(card); }, EXIT_MS);
    };
    document.addEventListener("keydown", function (event) {
        var t = /** @type {Element|null} */ (event.target);
        if (event.key !== "Escape" || !t || !t.closest) return;
        var rec = recordOf(t.closest(".toast"));
        if (rec) { event.stopPropagation(); dismiss(rec); }
    });

    // Swipe to dismiss (touch / pen); `translate` stays separate from the stack's transform.
    document.addEventListener("pointerdown", function (event) {
        var t = /** @type {Element|null} */ (event.target);
        if (event.pointerType === "mouse" || !t || !t.closest) return;
        if (t.closest(".toast__action, .toast__close-button")) return;
        var rec = recordOf(t.closest(".toast"));
        if (!rec) return;
        var el = rec.el, x0 = event.clientX, dx = 0;
        /** @param {PointerEvent} e */
        var move = function (e) {
            dx = e.clientX - x0;
            el.setAttribute("data-swiping", "true");
            el.style.translate = dx + "px 0";
            el.style.opacity = String(Math.max(1 - Math.abs(dx) / 200, 0.2));
        };
        var end = function () {
            document.removeEventListener("pointermove", move);
            document.removeEventListener("pointerup", end);
            document.removeEventListener("pointercancel", end);
            el.removeAttribute("data-swiping");
            if (Math.abs(dx) > SWIPE) {
                el.style.translate = (dx > 0 ? 110 : -110) + "% 0";
                dismiss(rec);
            } else {
                el.style.translate = "";
                el.style.opacity = "";
            }
        };
        document.addEventListener("pointermove", move);
        document.addEventListener("pointerup", end);
        document.addEventListener("pointercancel", end);
    });

    document.addEventListener("visibilitychange", function () {
        for (var key in regions) syncTimers(regions[key]);
    });
    // A modal opened or closed: follow it (inside the newest modal, or back to <body>).
    document.addEventListener("toggle", function (event) {
        var t = /** @type {Element|null} */ (event.target);
        if (t && t.tagName === "DIALOG" && /** @type {ToggleEvent} */ (event).newState === "open") placeAll(true);
    }, true);
    document.addEventListener("close", function (event) {
        var t = /** @type {Element|null} */ (event.target);
        if (t && t.tagName === "DIALOG") placeAll(true);
    }, true);
    // htmx body swaps and the dev live-reload replace <body> children: re-mount the
    // same region nodes (their toasts and timers survive the navigation).
    document.addEventListener("htmx:afterSettle", function () { placeAll(false); });
    // Server toasts on htmx responses (ToastResponseListener, CsrfMiddleware). One
    // reader for admin and site; the flag keeps a second reader from repeating them.
    document.addEventListener("htmx:afterRequest", function (event) {
        var detail = /** @type {CustomEvent<{ xhr?: XMLHttpRequest & { __fluteToastsRead?: boolean } }>} */ (event).detail;
        var xhr = detail && detail.xhr;
        if (!xhr || xhr.__fluteToastsRead) return;
        xhr.__fluteToastsRead = true;
        var list;
        try { list = JSON.parse(xhr.getResponseHeader("X-Toasts") || "null"); } catch (e) { return; }
        if (Array.isArray(list)) list.forEach(show);
    });
    window.addEventListener("resize", function () {
        for (var key in regions) { live(regions[key]).forEach(measure); layout(regions[key]); }
    });

    // A hard navigation right after a toast (redirect, reload) would swallow it:
    // carry the ones shown in the last moment over to the next page. A card the page
    // arrived with (server queue or an earlier carry) stays, or quick navigation would
    // replay it on every page.
    /** @type {WeakSet<Element>} */
    var arrived = new WeakSet();
    window.addEventListener("pagehide", function () {
        /** @type {FluteToastInput[]} */
        var carry = [];
        for (var key in regions) live(regions[key]).forEach(function (r) {
            if (now() - r.born < 2000 && r.options.variant !== "loading" && !arrived.has(r.el)) {
                var o = r.options;
                carry.push({ type: o.variant, title: o.title, message: o.description, actions: o.actions.filter(function (a) { return a.href || a.wire; }), placement: o.placement });
            }
        });
        try { if (carry.length) window.sessionStorage.setItem(STASH, JSON.stringify(carry)); } catch (e) { /* storage off */ }
    });

    /** @type {Record<string, boolean>} */
    var seen = {};
    /** @param {FluteToastInput|null|undefined} item */
    var enqueue = function (item) {
        if (!item) return;
        if (item._once) {
            if (seen[item._once]) return;
            seen[item._once] = true;
        }
        var el = show(item);
        if (el && item._once) arrived.add(el);
    };
    var flush = function () {
        var pending = window.__fluteToasts;
        window.__fluteToasts = { push: function () { for (var i = 0; i < arguments.length; i += 1) enqueue(arguments[i]); return 0; } };
        if (Array.isArray(pending)) pending.forEach(enqueue);
        try {
            var raw = window.sessionStorage && window.sessionStorage.getItem(STASH);
            if (raw) {
                window.sessionStorage.removeItem(STASH);
                var list = JSON.parse(raw);
                if (Array.isArray(list)) list.forEach(function (item) { var el = show(item); if (el) arrived.add(el); });
            }
        } catch (e) { /* storage off or corrupt payload */ }
    };

    /** @param {unknown} [target] */
    var dismissApi = function (target) {
        if (target === undefined) {
            for (var key in regions) live(regions[key]).forEach(dismiss);
            return;
        }
        dismiss(recordOf(target));
    };
    /** @param {string} type */
    var typed = function (type) {
        /** @param {FluteToastInput|string} message @param {FluteToastInput} [extra] */
        return function (message, extra) { return show(Object.assign({}, extra || {}, typeof message === "object" ? message : { message: message }, { type: type })); };
    };
    var api = {
        open: show,
        on: function () {},
        success: typed("success"),
        error: typed("danger"),
        warning: typed("warning"),
        info: typed("accent"),
        loading: typed("loading"),
        promise: promise,
        update: update,
        dismiss: dismissApi,
        dismissAll: function () { dismissApi(); },
    };

    window.ToastKit = { create: create, show: show, update: update, dismiss: dismissApi, promise: promise, flush: flush, api: api, safeHref: safeHref };
    window.notyf = api;
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", flush);
    else flush();
})(window, document);
