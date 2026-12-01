// @ts-check
(function (window, document) {
    "use strict";

    /** @typedef {HTMLElement & { _noticeDismissing?: boolean, _noticeMounted?: boolean }} NoticeEl */
    /** @typedef {{ label?: string, href?: string, variant?: string, value?: string, dismiss?: boolean, callback?: (event: Event) => void }} NoticeAction */
    /**
     * @typedef {object} NoticeOptions
     * @property {string} [message]
     * @property {string} [description]
     * @property {string} [title]
     * @property {string} [label]
     * @property {string} [variant]
     * @property {string} [type]
     * @property {string} [placement]
     * @property {string} [className]
     * @property {string} [name]
     * @property {string} [persist]
     * @property {number|string} [expires]
     * @property {string|false} [icon]
     * @property {NoticeAction[]} [actions]
     * @property {boolean} [dismissible]
     * @property {string} [closeLabel]
     */

    var PLACEMENTS = [
        "bottom",
        "bottom-start",
        "bottom-end",
        "top",
        "top-start",
        "top-end",
    ];
    var VARIANTS = ["default", "accent", "success", "warning", "danger"];
    var STORAGE_PREFIX = "flute_notice_";

    /** @param {string} paths */
    var glyph = function (paths) {
        return (
            '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" ' +
            'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            paths +
            "</svg>"
        );
    };

    /** @type {Record<string, string>} */
    var ICONS = {
        accent: glyph('<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>'),
        success: glyph('<circle cx="12" cy="12" r="10"/><path d="m8.5 12 2.5 2.5 4.5-5"/>'),
        warning: glyph(
            '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        ),
        danger: glyph('<circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/>'),
        cookie: glyph(
            '<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5z"/><path d="M8.5 8.5h.01M16 10h.01M9 15h.01M14.5 14.5h.01"/>',
        ),
        bell: glyph(
            '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        ),
    };

    /** @param {unknown} value */
    var placementOf = function (value) {
        return PLACEMENTS.indexOf(String(value)) === -1
            ? "bottom-end"
            : String(value);
    };

    /** @param {unknown} value */
    var variantOf = function (value) {
        var variant = String(value || "default");
        if (variant === "error") variant = "danger";
        return VARIANTS.indexOf(variant) === -1 ? "default" : variant;
    };

    /** @param {string} name */
    var readCookie = function (name) {
        var parts = String(document.cookie || "").split(";");
        for (var i = 0; i < parts.length; i += 1) {
            var pair = parts[i].split("=");
            if (pair[0].trim() === name)
                return decodeURIComponent(pair.slice(1).join("=").trim());
        }
        return null;
    };

    /** @param {string} name @param {number} days */
    var writeCookie = function (name, days) {
        var expires = "";
        if (days > 0) {
            var date = new Date();
            date.setTime(date.getTime() + days * 86400000);
            expires = "; expires=" + date.toUTCString();
        }
        document.cookie = name + "=1" + expires + "; path=/; SameSite=Lax";
    };

    /** @param {string} key */
    var readLocal = function (key) {
        try {
            return window.localStorage.getItem(key);
        } catch (e) {
            return null;
        }
    };

    /** @param {string} key @param {number} days */
    var writeLocal = function (key, days) {
        try {
            window.localStorage.setItem(
                key,
                JSON.stringify({ at: Date.now(), days: days }),
            );
        } catch (e) {
            /* storage unavailable */
        }
    };

    /** @param {string|null} raw @param {number} days */
    var localExpired = function (raw, days) {
        if (!raw) return true;
        var at = 0;
        try {
            var parsed = JSON.parse(raw);
            at = Number(parsed && parsed.at) || 0;
            if (parsed && Number(parsed.days) > 0) days = Number(parsed.days);
        } catch (e) {
            at = Number(raw) || 0;
        }
        if (!at) return true;
        if (!(days > 0)) return false;
        return (Date.now() - at) / 86400000 >= days;
    };

    /** @param {string} name @param {string} persist @param {number} days */
    var isDismissed = function (name, persist, days) {
        if (!name || persist === "none") return false;
        if (persist === "local")
            return !localExpired(readLocal(STORAGE_PREFIX + name), days);
        return readCookie(name) !== null;
    };

    /** @param {string} name @param {string} persist @param {number} days */
    var remember = function (name, persist, days) {
        if (!name || persist === "none") return;
        if (persist === "local") writeLocal(STORAGE_PREFIX + name, days);
        else writeCookie(name, days);
    };

    /** @param {string} name @param {string} [persist] */
    var forget = function (name, persist) {
        if (!name) return;
        if (persist === "local") {
            try {
                window.localStorage.removeItem(STORAGE_PREFIX + name);
            } catch (e) {
                /* storage unavailable */
            }
            return;
        }
        writeCookie(name, -1);
        document.cookie =
            name + "=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/";
    };

    /** @param {Element} notice */
    var metaOf = function (notice) {
        return {
            name: notice.getAttribute("data-notice-name") || "",
            persist: notice.getAttribute("data-notice-persist") || "none",
            days: Number(notice.getAttribute("data-notice-expires")) || 0,
        };
    };

    /** @param {string} placement */
    var regionFor = function (placement) {
        var region = document.querySelector(
            '[data-notice-region="' + placement + '"]',
        );
        if (!region) {
            region = document.createElement("div");
            region.className = "notice-region notice-region--" + placement;
            region.setAttribute("data-notice-region", placement);
            region.setAttribute("aria-live", "polite");
            region.setAttribute("aria-atomic", "false");
        }
        if (region.parentNode !== document.body)
            document.body.appendChild(region);
        return region;
    };

    /** @param {string} type @param {Record<string, unknown>} detail */
    var emit = function (type, detail) {
        var target = document.body || document.documentElement;
        if (!target) return;
        target.dispatchEvent(
            new CustomEvent(type, { detail: detail, bubbles: true }),
        );
    };

    /** @param {NoticeEl|null} notice @param {{ persist?: boolean, action?: string|null }} [options] */
    var dismiss = function (notice, options) {
        if (!notice || notice._noticeDismissing) return;
        notice._noticeDismissing = true;
        options = options || {};
        var meta = metaOf(notice);
        if (options.persist !== false)
            remember(meta.name, meta.persist, meta.days);
        notice.setAttribute("data-hidden", "true");
        var remove = function () {
            if (notice.parentNode) notice.parentNode.removeChild(notice);
        };
        notice.addEventListener("animationend", remove, { once: true });
        window.setTimeout(remove, 400);
        emit("notice:dismiss", {
            name: meta.name,
            action: options.action || null,
            notice: notice,
        });
    };

    /** @param {NoticeEl|null} notice @returns {NoticeEl|null} */
    var mount = function (notice) {
        if (!notice || notice._noticeMounted) return notice;
        notice._noticeMounted = true;
        var meta = metaOf(notice);
        if (isDismissed(meta.name, meta.persist, meta.days)) {
            if (notice.parentNode) notice.parentNode.removeChild(notice);
            return null;
        }
        if (
            meta.name &&
            document.querySelector(
                '.notice-region [data-notice-name="' + CSS.escape(meta.name) + '"]',
            )
        ) {
            if (notice.parentNode) notice.parentNode.removeChild(notice);
            return null;
        }
        var placement = placementOf(notice.getAttribute("data-notice"));
        regionFor(placement).appendChild(notice);
        notice.setAttribute("data-enter", "true");
        window.setTimeout(function () {
            notice.removeAttribute("data-enter");
        }, 420);
        return notice;
    };

    /** @param {EventTarget|ParentNode|null} [root] */
    var mountAll = function (root) {
        var node = /** @type {Partial<ParentNode>|null|undefined} */ (root);
        var scope = node && node.querySelectorAll ? /** @type {ParentNode} */ (node) : document;
        /** @type {NodeListOf<NoticeEl>} */
        var pending = scope.querySelectorAll("[data-notice]");
        for (var i = 0; i < pending.length; i += 1) mount(pending[i]);
    };

    /** @param {HTMLElement} container @param {NoticeAction} action */
    var appendAction = function (container, action) {
        var safeHref = window.ToastKit && /** @type {(href: unknown) => string|null} */ (window.ToastKit.safeHref);
        var href = action.href && safeHref ? safeHref(action.href) : null;
        var element = document.createElement(href ? "a" : "button");
        element.className =
            "button button--" + (action.variant || "secondary") + " button--sm";
        element.setAttribute("data-slot", "button");
        if (href) element.setAttribute("href", href);
        else /** @type {HTMLButtonElement} */ (element).type = "button";
        if (action.value) element.setAttribute("data-notice-action", action.value);
        if (action.dismiss !== false) element.setAttribute("data-notice-dismiss", "");
        element.textContent = String(action.label || "");
        if (typeof action.callback === "function")
            element.addEventListener("click", action.callback);
        container.appendChild(element);
    };

    /** @param {NoticeOptions|string|null|undefined} input @returns {NoticeEl} */
    var create = function (input) {
        /** @type {NoticeOptions} */
        var options = typeof input === "string" ? { message: input } : input || {};
        var variant = variantOf(options.variant || options.type);
        var placement = placementOf(options.placement);
        var notice = document.createElement("div");
        notice.className =
            "notice notice--" +
            variant +
            " notice--" +
            placement +
            (options.className ? " " + options.className : "");
        notice.setAttribute("role", "region");
        notice.setAttribute("data-notice", placement);
        if (options.label || options.title)
            notice.setAttribute("aria-label", String(options.label || options.title));
        if (options.name) {
            notice.setAttribute("data-notice-name", String(options.name));
            notice.setAttribute(
                "data-notice-persist",
                options.persist === "local" || options.persist === "none"
                    ? options.persist
                    : "cookie",
            );
            notice.setAttribute(
                "data-notice-expires",
                String(Number(options.expires) || 365),
            );
        }
        var iconHtml =
            options.icon === false
                ? null
                : ICONS[options.icon || ""] || ICONS[variant] || null;
        if (options.title || iconHtml) {
            var head = document.createElement("div");
            head.className = "notice__head";
            if (iconHtml) {
                var icon = document.createElement("span");
                icon.className = "notice__icon";
                icon.innerHTML = iconHtml;
                head.appendChild(icon);
            }
            if (options.title) {
                var title = document.createElement("span");
                title.className = "notice__title";
                title.textContent = String(options.title);
                head.appendChild(title);
            }
            notice.appendChild(head);
        }
        var description = document.createElement("div");
        description.className = "notice__description";
        description.textContent = String(
            options.description !== undefined
                ? options.description
                : options.message || "",
        );
        notice.appendChild(description);
        if (options.actions && options.actions.length) {
            var actions = document.createElement("div");
            actions.className = "notice__actions";
            for (var i = 0; i < options.actions.length; i += 1)
                appendAction(actions, options.actions[i]);
            notice.appendChild(actions);
        }
        if (options.dismissible !== false) {
            var close = document.createElement("button");
            close.type = "button";
            close.className = "notice__close-button";
            close.setAttribute("data-notice-dismiss", "");
            close.setAttribute("aria-label", options.closeLabel || "Close");
            close.innerHTML =
                '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" ' +
                'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
                '<path d="M18 6 6 18"/><path d="M6 6l12 12"/></svg>';
            notice.appendChild(close);
        }
        return notice;
    };

    /** @param {NoticeOptions|string} input */
    var show = function (input) {
        return mount(create(input));
    };

    document.addEventListener("click", function (event) {
        var target = /** @type {Element} */ (event.target);
        var trigger =
            target.closest &&
            target.closest("[data-notice-action], [data-notice-dismiss]");
        if (!trigger) return;
        /** @type {NoticeEl|null} */
        var notice = trigger.closest(".notice");
        if (!notice) return;
        var action = trigger.getAttribute("data-notice-action");
        if (action)
            emit("notice:action", {
                name: metaOf(notice).name,
                action: action,
                notice: notice,
                trigger: trigger,
            });
        if (trigger.hasAttribute("data-notice-dismiss"))
            dismiss(notice, { action: action });
    });

    document.addEventListener("htmx:beforeSwap", function (event) {
        var detail = /** @type {CustomEvent<{ boosted?: boolean, requestConfig?: { boosted?: boolean } } | null>} */ (event).detail || {};
        if (
            !(
                detail.boosted ||
                (detail.requestConfig && detail.requestConfig.boosted)
            )
        )
            return;
        var regions = document.querySelectorAll(".notice-region");
        for (var i = 0; i < regions.length; i += 1)
            while (regions[i].firstChild)
                regions[i].removeChild(/** @type {ChildNode} */ (regions[i].firstChild));
    });

    document.addEventListener("htmx:afterSettle", function (event) {
        mountAll(event.target);
    });

    if (document.readyState === "loading")
        document.addEventListener("DOMContentLoaded", function () {
            mountAll(document);
        });
    else mountAll(document);

    window.NoticeKit = {
        create: create,
        show: show,
        mount: mount,
        mountAll: mountAll,
        dismiss: dismiss,
        isDismissed: isDismissed,
        remember: remember,
        forget: forget,
    };
})(window, document);
