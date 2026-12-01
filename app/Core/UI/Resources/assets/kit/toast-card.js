// @ts-check
// The toast card: options normalised into one shape and the card element built from them.
(function (window, document) {
    "use strict";
    /** @type {FluteKitToastParts} */
    var K = (window.__fluteUiKitToast = window.__fluteUiKitToast || {});
    if (K.card) return;

    var PLACEMENTS = ["bottom", "bottom-start", "bottom-end", "top", "top-start", "top-end"];
    /** @type {Record<string, string>} */
    var ALIASES = { error: "danger", info: "accent", primary: "accent" };
    var VARIANTS = ["default", "accent", "success", "warning", "danger", "loading"];
    var DEFAULT_PLACEMENT = "bottom-end";
    /** @param {string} paths @param {string} [cls] */
    var glyph = function (paths, cls) {
        return (
            '<svg class="' + (cls || "") + '" data-slot="toast-default-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" ' +
            'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            paths + "</svg>"
        );
    };
    /** @type {Record<string, string>} */
    var ICONS = {
        success: glyph('<circle cx="12" cy="12" r="10"/><path d="m8.5 12 2.5 2.5 4.5-5"/>'),
        danger: glyph('<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>'),
        warning: glyph('<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>'),
        accent: glyph('<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'),
        loading: glyph('<path d="M21 12a9 9 0 1 1-6.2-8.56"/>', "toast__spinner"),
    };
    var CLOSE_ICON = '<svg data-slot="close-button-icon" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" ' +
        'stroke-width="2.25" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg>';

    // Action URLs often come from server data: refuse anything that can run script.
    var UNSAFE_SCHEME = /^(?:javascript|data|vbscript|file)\s*:/i;
    /** @param {unknown} href @returns {string|null} */
    var safeHref = function (href) {
        var value = String(href).replace(/[\x00-\x1F\x7F]+/g, "").trim();
        return value && !UNSAFE_SCHEME.test(value) ? value : null;
    };
    // A handler named by the server is a page's own global function, never a browser built-in (eval, open, fetch…).
    /** @param {unknown} h @returns {((...args: any[]) => unknown)|null} */
    var handlerOf = function (h) {
        if (typeof h === "function") return /** @type {(...args: any[]) => unknown} */ (h);
        if (typeof h !== "string" || !/^[A-Za-z_$][\w$]*$/.test(h) || !Object.prototype.hasOwnProperty.call(window, h)) return null;
        var fn = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window))[h];
        return typeof fn === "function" && !/\[native code\]\s*\}\s*$/.test(Function.prototype.toString.call(fn)) ? /** @type {(...args: any[]) => unknown} */ (/** @type {unknown} */ (fn)) : null;
    };
    var now = function () { return Date.now(); };
    /** @type {(fn: FrameRequestCallback) => unknown} */
    var raf = window.requestAnimationFrame ? window.requestAnimationFrame.bind(window) : function (fn) { fn(0); };
    var closeLabel = function () {
        var lang = (document.documentElement && document.documentElement.lang) || "";
        return /^(ru|uk|be)/i.test(lang) ? "Закрыть" : "Close";
    };
    /** @param {unknown} v */
    var present = function (v) { return v !== undefined && v !== null && v !== ""; };

    /** @param {FluteToastInput|string|null|undefined} input @returns {FluteToastOptions} */
    var normalize = function (input) {
        /** @type {FluteToastInput} */
        var o = typeof input === "string" ? { message: input } : input || {};
        var variant = String(o.variant || o.type || "default");
        variant = ALIASES[variant] || variant;
        if (VARIANTS.indexOf(variant) === -1) variant = "default";
        var placement = o.placement || "";
        if (PLACEMENTS.indexOf(placement) === -1) {
            if (o.position && typeof o.position === "object") {
                var x = o.position.x;
                placement = (o.position.y === "top" ? "top" : "bottom") +
                    (x === "left" || x === "start" ? "-start" : x === "right" || x === "end" ? "-end" : "");
            } else placement = DEFAULT_PLACEMENT;
        }
        /** @type {FluteToastAction|null} */
        var action = o.action ? (typeof o.action === "object" ? o.action : { label: o.action }) : null;
        var actions = Array.isArray(o.actions) ? o.actions.filter(function (/** @type {unknown} */ a) { return a && typeof a === "object"; }) : [];
        if (action) actions.unshift(action);
        action = actions[0] || null;
        // An offer needs time to be read and reached; hover and focus hold the card anyway.
        var duration = o.duration !== undefined && o.duration !== null ? Number(o.duration)
            : variant === "loading" ? 0 : action || variant === "danger" ? 8000 : 4000;
        return {
            id: o.id !== undefined ? String(o.id) : null,
            variant: variant,
            placement: placement,
            title: o.title,
            description: o.description !== undefined ? o.description : o.message,
            action: action,
            actions: actions,
            actionCallback: o.actionCallback,
            icon: o.icon,
            className: o.className,
            events: o.events || {},
            duration: isFinite(duration) && duration > 0 ? duration : 0,
            dismissible: o.dismissible !== false,
        };
    };

    /** @param {HTMLElement} parent @param {string} cls @param {unknown} value */
    var text = function (parent, cls, value) {
        var el = document.createElement("div");
        el.className = cls;
        el.textContent = String(value);
        parent.appendChild(el);
        return el;
    };

    /** Build the card. No region side effects — `show` mounts it. */
    /** @param {FluteToastInput|FluteToastOptions|string|null|undefined} input @returns {FluteToastCard} */
    var create = function (input) {
        var o = input && typeof input === "object" && input.__normalized ? /** @type {FluteToastOptions} */ (input) : normalize(/** @type {FluteToastInput|string|null|undefined} */ (input));
        /** @type {FluteToastCard} */
        var toast = document.createElement("div");
        toast.className = "toast toast--" + o.variant + " toast--" + o.placement + (o.className ? " " + o.className : "");
        toast.setAttribute("role", o.variant === "danger" ? "alert" : "status");
        toast.setAttribute("aria-atomic", "true");
        toast.setAttribute("data-frontmost", "true");
        toast._toastOptions = o;
        if (o.icon !== false && ICONS[o.variant]) {
            var indicator = document.createElement("div");
            indicator.className = "toast__indicator";
            indicator.innerHTML = ICONS[o.variant]; // static markup, no user data
            toast.appendChild(indicator);
        }
        var content = document.createElement("div");
        content.className = "toast__content";
        if (present(o.title)) text(content, "toast__title", o.title);
        if (present(o.description)) text(content, "toast__description", o.description);
        toast.appendChild(content);
        (o.actions || (o.action ? [o.action] : [])).forEach(function (one, index) {
            var href = one.href ? safeHref(one.href) : null;
            /** @type {FluteToastActionEl} */
            var act = document.createElement(href ? "a" : "button");
            act.className = "toast__action";
            if (href) act.setAttribute("href", href);
            else /** @type {HTMLButtonElement} */ (act).type = "button";
            // A wire action is posted by the page's own delegated handler.
            var wire = !href && one.wire && typeof one.wire === "object" ? one.wire : null;
            if (wire && wire.surface && wire.action) {
                act.setAttribute("data-wire-surface", String(wire.surface));
                act.setAttribute("data-wire-action", String(wire.action));
                var params = wire.params || {};
                for (var name in params) {
                    if (/^[a-z][a-z0-9_]*$/.test(name)) act.setAttribute("data-wire-param-" + name, String(params[name]));
                }
            }
            act.textContent = String(one.label || one.text || "OK");
            toast.appendChild(act);
            act._toastActionIndex = index;
            if (!index) toast._toastAction = act;
        });
        if (o.dismissible) {
            var close = document.createElement("button");
            close.className = "toast__close-button";
            close.type = "button";
            close.setAttribute("aria-label", closeLabel());
            close.innerHTML = CLOSE_ICON;
            toast.appendChild(close);
            toast._toastClose = close;
        }
        return toast;
    };

    K.card = { normalize: normalize, create: create, safeHref: safeHref, handlerOf: handlerOf, present: present, now: now, raf: raf };
})(window, document);
