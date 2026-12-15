// @ts-check
(function (window, document) {
    "use strict";
    /** @type {FluteKitControlsParts} */
    var K = (window.__fluteUiKitControls = window.__fluteUiKitControls || {});
    if (K.core) return;

    /** @param {ParentNode} root @param {string} selector @returns {HTMLElement[]} */
    var all = function (root, selector) {
        return Array.prototype.slice.call(root.querySelectorAll(selector));
    };

    K.core = {
        closest: function (target, selector) {
            var node = /** @type {Element|null|undefined} */ (target);
            return node && node.closest ? /** @type {HTMLElement|null} */ (node.closest(selector)) : null;
        },
        one: function (root, selector) {
            return /** @type {HTMLElement|null} */ (root.querySelector(selector));
        },
        all: all,
        enabled: function (root, selector) {
            return all(root, selector).filter(function (item) {
                return (
                    !(/** @type {HTMLButtonElement} */ (item).disabled) &&
                    item.getAttribute("aria-disabled") !== "true"
                );
            });
        },
        scopes: function (root, selector) {
            var host = /** @type {Element} */ (root || document),
                found = typeof host.querySelectorAll === "function" ? all(host, selector) : [];
            if (host.matches && host.matches(selector)) found.unshift(/** @type {HTMLElement} */ (host));
            return found;
        },
        replaceInputs: function (root, name, values, multiple) {
            if (!root || !name) return;
            while (root.firstChild) root.removeChild(root.firstChild);
            values.forEach(function (value) {
                var input = document.createElement("input");
                input.type = "hidden";
                input.name = multiple ? name + "[]" : name;
                input.value = value;
                root.appendChild(input);
            });
        },
        motion: function (parts, attr, done) {
            if (window.FluteMotion) window.FluteMotion.run(parts, attr, done);
            else if (done) done();
        },
    };

    // Here, not in a family: a shell with controls of its own (the admin) loads the core alone.
    // A `withLoading` button is busy only for the request it started: its own, or the
    // form's it submitted (Enter in a field counts for the form's submit button).
    /** @param {Event} event */
    var starter = function (event) {
        var detail = /** @type {CustomEvent} */ (event).detail || {},
            config = detail.requestConfig || {},
            from = /** @type {Element|null} */ ((config.triggeringEvent && config.triggeringEvent.submitter) || detail.elt),
            own = from && from.closest ? /** @type {HTMLElement|null} */ (from.closest("[data-loading-own]")) : null;
        if (!own && from instanceof HTMLFormElement) own = from.querySelector('[type="submit"][data-loading-own]');
        return own;
    };
    // A busy mark never flickers: the spinner waits out --delay-busy in CSS (a quick answer never
    // shows it) and, once shown, stays at least BUSY_MIN. Keep BUSY_DELAY equal to --delay-busy.
    var BUSY_DELAY = 200, BUSY_MIN = 400;
    /** @type {WeakMap<Element, number>} */
    var busySince = new WeakMap();
    /** @type {WeakMap<Element, ReturnType<typeof setTimeout>>} */
    var busyHold = new WeakMap();
    var busyKit = (window.FluteBusy = {
        on: function (el) {
            clearTimeout(busyHold.get(el));
            busyHold.delete(el);
            if (el.getAttribute("aria-busy") !== "true") busySince.set(el, Date.now());
            el.setAttribute("aria-busy", "true");
        },
        off: function (el) {
            var shown = Date.now() - (busySince.get(el) || 0) - BUSY_DELAY,
                rest = shown > 0 ? BUSY_MIN - shown : 0,
                clear = function () {
                    busyHold.delete(el);
                    busySince.delete(el);
                    el.removeAttribute("aria-busy");
                };
            if (rest > 0) busyHold.set(el, setTimeout(clear, rest));
            else clear();
        },
    });
    document.addEventListener("htmx:beforeRequest", function (event) {
        var button = starter(event);
        if (button) busyKit.on(button);
    });
    ["htmx:afterRequest", "htmx:sendError", "htmx:timeout", "htmx:sendAbort"].forEach(function (name) {
        document.addEventListener(name, function (event) {
            var button = starter(event);
            if (button) busyKit.off(button);
        });
    });

    // A newer GET supersedes an older one from the same element or into the same area; an older one whose trigger predates it is not sent at all.
    /** @type {Map<Element, Element | null>} */
    var inFlight = new Map();
    /** @type {{ target: Element, at: number }[]} */
    var issued = [];
    // A target swapped out by outerHTML is the same area under its new node.
    var live = function (/** @type {Element} */ el) {
        return el.isConnected ? el : (el.id && document.getElementById(el.id)) || null;
    };
    document.addEventListener("htmx:beforeSend", function (event) {
        var d = /** @type {CustomEvent} */ (event).detail;
        if (d && d.elt && d.requestConfig && String(d.requestConfig.verb).toLowerCase() === "get") {
            inFlight.set(d.elt, d.target || null);
        }
    });
    ["htmx:afterRequest", "htmx:sendError", "htmx:timeout", "htmx:sendAbort"].forEach(function (name) {
        document.addEventListener(name, function (event) {
            var d = /** @type {CustomEvent} */ (event).detail;
            if (d && d.elt) inFlight.delete(d.elt);
        });
    });
    document.addEventListener("htmx:confirm", function (event) {
        var d = /** @type {CustomEvent} */ (event).detail;
        var htmx = window.htmx;
        if (!htmx || !d || !d.elt || String(d.verb).toLowerCase() !== "get") return;
        /** @type {Element | null} */
        var target = d.target || null;
        var cause = d.triggeringEvent;
        // Only what the visitor did supersedes another element's request: a poll or a `load` trigger
        // must not abort the filter the visitor has just changed.
        var byUser = !!(cause && cause.isTrusted);
        var now = performance.now();
        issued = issued.filter(function (r) { return now - r.at < 5000; });
        // Only a trigger that waited (a debounce) can be outdated: a click is confirmed right away, and
        // its own timestamp may precede the `change` the same press fired by blurring a field.
        if (target && cause && typeof cause.timeStamp === "number" && cause.timeStamp > 0 && now - cause.timeStamp > 100) {
            var outdated = issued.some(function (r) {
                var area = live(r.target);
                return r.at > cause.timeStamp && !!area && area.contains(target);
            });
            if (outdated) return void event.preventDefault();
        }
        var lib = htmx;
        var abort = function (/** @type {Element} */ elt) { lib.trigger(elt, "htmx:abort"); };
        inFlight.forEach(function (oldTarget, elt) {
            if (!elt.isConnected) return void inFlight.delete(elt);
            var old = oldTarget && live(oldTarget);
            if (elt === d.elt ? !elt.closest("[hx-sync],[data-hx-sync]") : byUser && !!(target && old && target.contains(old))) {
                abort(elt);
            }
        });
        if (target && byUser) issued.push({ target: target, at: now });
    });

    // `data-near` + `hx-trigger="near once"`: a part loaded as the visitor scrolls close to it — 600px
    // ahead, so it is drawn (and resized) before it is seen and the page does not jump under the eye.
    var near = typeof IntersectionObserver === "function"
        ? new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                near && near.unobserve(entry.target);
                if (window.htmx) window.htmx.trigger(entry.target, "near");
            });
        }, { rootMargin: "600px 0px" })
        : null;
    /** @param {Element} root */
    var watchNear = function (root) {
        var parts = root.matches("[data-near]") ? [root] : Array.prototype.slice.call(root.querySelectorAll("[data-near]"));
        parts.forEach(function (/** @type {Element} */ el) {
            if (near) near.observe(el);
            else if (window.htmx) window.htmx.trigger(el, "near");
        });
    };
    document.addEventListener("htmx:load", function (event) {
        var root = /** @type {CustomEvent} */ (event).detail && /** @type {CustomEvent} */ (event).detail.elt;
        if (root instanceof Element) watchNear(root);
    });
    // The first page: after htmx has bound its triggers (its own DOMContentLoaded work runs first).
    var watchPage = function () { setTimeout(function () { watchNear(document.documentElement); }, 0); };
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", watchPage);
    else watchPage();

    // htmx reports a request it aborted itself (a newer keystroke of a live search, a tab opened before the
    // last one loaded) through console.error as one "<event>, <target>" line. Nothing failed: those lines are
    // dropped, every other error still shows. An abort runs synchronously inside the `htmx:abort` dispatch.
    var report = window.console && window.console.error;
    if (report) {
        var aborting = false;
        document.addEventListener("htmx:abort", function () {
            aborting = true;
            setTimeout(function () { aborting = false; }, 0);
        }, true);
        window.console.error = function (/** @type {unknown} */ first) {
            var text = typeof first === "string" ? first : "";
            var quiet = /^htmx:sendAbort\b/.test(text) || (aborting && /^htmx:afterRequest\b/.test(text));
            if (!quiet) report.apply(window.console, /** @type {any} */ (arguments));
        };
    }
})(window, document);
