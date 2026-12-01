// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.disclosure) return;
    var closest = core.closest,
        one = core.one,
        DISABLED_TRIGGER = '.disclosure__trigger[aria-disabled="true"]';

    /** @typedef {{ item: string, trigger: string, panel: string, parts: string, group?: string, multiple?: string, stampHost?: boolean }} Kind */
    // disclosure/accordion are one engine: both are native <details> whose panel vendor CSS
    // details rendering. Only accordion carries a group that force-closes its other items.
    /** @type {Kind[]} */
    var kinds = [
        {
            item: "details.accordion__item",
            trigger: "summary.accordion__trigger",
            panel: ".accordion__panel",
            parts: ".accordion__panel, .accordion__indicator",
            group: ".accordion",
            multiple: "accordion--multiple",
        },
        {
            item: "details[data-ui-disclosure]",
            trigger: "summary.disclosure__trigger",
            panel: ".disclosure__content",
            parts: ".disclosure__indicator, .disclosure__body, .disclosure__content",
            stampHost: true,
        },
    ];
    var ITEMS = kinds
        .map(function (kind) {
            return kind.item;
        })
        .join(", ");
    /** @param {Element} item @returns {Kind|undefined} */
    var kindOf = function (item) {
        return kinds.filter(function (kind) {
            return item.matches(kind.item);
        })[0];
    };
    // Once the open transition ends the panel goes back to auto, so content that grows or
    // shrinks later is not clipped; collapse primes a fixed height again before closing.
    /** @param {HTMLDetailsElement} item @param {HTMLElement} panel */
    var settleOpen = function (item, panel) {
        /** @param {Event} [event] */
        var done = function (event) {
                if (
                    event &&
                    (event.target !== panel || /** @type {TransitionEvent} */ (event).propertyName !== "height")
                )
                    return;
                panel.removeEventListener("transitionend", done);
                window.clearTimeout(timer);
                if (item.open && !item.dataset.closing) panel.style.removeProperty("--disclosure-panel-height");
            },
            timer = window.setTimeout(done, 400);
        panel.addEventListener("transitionend", done);
    };
    // Server-rendered `open` fires no toggle event, so the panel would stay at the vendor's
    // resting opacity:0 — init stamps every disclosure/accordion once from its markup state.
    /** @param {HTMLDetailsElement} item @param {boolean} expanded */
    var stamp = function (item, expanded) {
        var kind = kindOf(item);
        if (!kind) return;
        var panel = one(item, kind.panel),
            trigger = item.querySelector(kind.trigger);
        if (trigger) trigger.setAttribute("aria-expanded", String(expanded));
        if (kind.stampHost) item.dataset.expanded = String(expanded);
        core.all(item, kind.parts).forEach(function (part) {
            part.dataset.expanded = String(expanded);
        });
        if (!panel) return;
        // Stamped while hidden or detached, an open panel measures 0: leave it unset (auto).
        if (expanded && !panel.scrollHeight) {
            panel.style.removeProperty("--disclosure-panel-height");
            return;
        }
        panel.style.setProperty("--disclosure-panel-height", expanded ? panel.scrollHeight + "px" : "0px");
        if (expanded) settleOpen(item, panel);
    };
    // With no inline height the panel resolves `height: var(--disclosure-panel-height)` to
    // auto, and auto never interpolates — seed the resting height and flush layout first.
    /** @param {HTMLElement|null} panel @param {string} height */
    var prime = function (panel, height) {
        if (!panel || panel.style.getPropertyValue("--disclosure-panel-height")) return;
        panel.style.setProperty("--disclosure-panel-height", height);
        void panel.offsetHeight;
    };
    // Native <details> drops the panel the instant `open` clears, and a programmatic close gives no click: route both here to ride the vendor's height transition.
    // Unhook on the real transitionend; the timer only backstops when it never fires (motion-reduce, hidden panel).
    /** @param {HTMLDetailsElement} item @param {Kind} kind */
    var collapse = function (item, kind) {
        if (item.dataset.closing) return;
        var panel = one(item, kind.panel);
        if (!panel) {
            item.removeAttribute("open");
            return;
        }
        var target = panel;
        item.dataset.closing = "true";
        prime(target, target.scrollHeight + "px");
        stamp(item, false);
        var done = function () {
                target.removeEventListener("transitionend", onEnd);
                window.clearTimeout(timer);
                delete item.dataset.closing;
                item.removeAttribute("open");
            },
            onEnd = function (/** @type {TransitionEvent} */ event) {
                if (event.target === target && event.propertyName === "height") done();
            },
            timer = window.setTimeout(done, 260);
        target.addEventListener("transitionend", onEnd);
    };
    document.addEventListener(
        "toggle",
        function (event) {
            // Capture also delivers the toggle of a native popover inside the panel:
            // only the disclosure's own toggle may restart its height transition.
            var item = /** @type {HTMLDetailsElement|null} */ (closest(event.target, ITEMS)),
                kind = item && kindOf(item);
            if (!item || !kind || item !== event.target) return;
            if (item.open) {
                var self = item,
                    own = kind;
                prime(one(item, kind.panel), "0px");
                var group = kind.group ? item.closest(kind.group) : null;
                if (group && !(kind.multiple && group.classList.contains(kind.multiple)))
                    group.querySelectorAll(kind.item + "[open]").forEach(function (other) {
                        if (other !== self) collapse(/** @type {HTMLDetailsElement} */ (other), own);
                    });
            }
            stamp(item, item.open);
        },
        true,
    );
    document.addEventListener("click", function (event) {
        var kind = kinds.filter(function (entry) {
                return closest(event.target, entry.trigger);
            })[0],
            item = kind && /** @type {HTMLDetailsElement|null} */ (closest(event.target, kind.item));
        if (!item || !item.open || item.dataset.closing || !item.querySelector(kind.panel)) return;
        event.preventDefault();
        collapse(item, kind);
    });

    K.disclosure = {
        init: function (root) {
            core.scopes(root, ITEMS).forEach(function (item) {
                var details = /** @type {HTMLDetailsElement} */ (item);
                stamp(details, details.open);
            });
        },
        blockedClick: function (event) {
            if (!closest(event.target, DISABLED_TRIGGER)) return false;
            event.preventDefault();
            return true;
        },
        blockedKey: function (event) {
            if (!closest(event.target, DISABLED_TRIGGER) || (event.key !== "Enter" && event.key !== " ")) return false;
            event.preventDefault();
            return true;
        },
    };
})(window, document);
