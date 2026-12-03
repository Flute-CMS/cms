// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.states) return;
    var closest = core.closest,
        PRESSABLE = '[data-ui-toggle], [role="menuitem"], [data-tag-select]',
        FOCUSABLE = '[data-ui-toggle], [role="menuitem"], .disclosure__trigger';

    document.addEventListener("pointerdown", function (event) {
        var control = closest(event.target, PRESSABLE);
        if (control) control.dataset.pressed = "true";
    });
    document.addEventListener("pointerup", function (event) {
        var control = closest(event.target, PRESSABLE);
        if (control) delete control.dataset.pressed;
    });
    document.addEventListener("pointerover", function (event) {
        var control = closest(event.target, PRESSABLE);
        if (control) control.dataset.hovered = "true";
    });
    document.addEventListener("pointerout", function (event) {
        var control = closest(event.target, PRESSABLE);
        if (control) delete control.dataset.hovered;
    });
    document.addEventListener("focusin", function (event) {
        var control = closest(event.target, FOCUSABLE),
            tag = closest(event.target, "[data-ui-tag]"),
            visible = true;
        // Keyboard focus only: a click or a scripted focus after one draws no ring.
        try {
            visible = /** @type {Element} */ (event.target).matches(":focus-visible");
        } catch (e) {}
        if (!visible) return;
        if (control) control.dataset.focusVisible = "true";
        if (tag) tag.dataset.focusVisible = "true";
    });
    document.addEventListener("focusout", function (event) {
        var control = closest(event.target, FOCUSABLE),
            tag = closest(event.target, "[data-ui-tag]"),
            next = /** @type {Node|null} */ (event.relatedTarget);
        if (control) delete control.dataset.focusVisible;
        if (tag && !(next && tag.contains(next))) delete tag.dataset.focusVisible;
    });

    // Scroll-shadow fade masks: vendor CSS keys on [data-top-scroll] etc.; upstream
    // sets them from a React scroll observer — mirrored here from native scroll.
    /** @param {HTMLElement} host */
    var syncScrollShadow = function (host) {
        var edge = 1,
            horizontal = host.classList.contains("scroll-shadow--horizontal"),
            start = (horizontal ? host.scrollLeft : host.scrollTop) > edge,
            end = horizontal
                ? host.scrollLeft + host.clientWidth < host.scrollWidth - edge
                : host.scrollTop + host.clientHeight < host.scrollHeight - edge,
            names = horizontal
                ? ["data-left-scroll", "data-right-scroll", "data-left-right-scroll"]
                : ["data-top-scroll", "data-bottom-scroll", "data-top-bottom-scroll"],
            on = start && end ? names[2] : start ? names[0] : end ? names[1] : null;
        names.forEach(function (name) {
            if (name !== on) host.removeAttribute(name);
        });
        if (on) host.setAttribute(on, "true");
    };
    document.addEventListener(
        "scroll",
        function (event) {
            var host = /** @type {HTMLElement|null} */ (event.target);
            if (host && host.classList && host.classList.contains("scroll-shadow")) syncScrollShadow(host);
        },
        true,
    );

    // A horizontal rail scrolls by mouse alone: a wheel gesture that starts on it turns it sideways
    // until an end (then the page scrolls), a drag moves it (the click ending a drag is swallowed),
    // and a .scroll-shadow-rail wrapper with data-l-prev / data-l-next gets prev / next buttons
    // shown on hover while there is more that way. Hosts are wired on first hover, so rails built
    // by a script work too; init() also stamps their fade before any scroll.
    var RAIL = ".scroll-shadow--horizontal",
        wired = new WeakSet(),
        pageWheel = 0,
        /** @type {Event|null} */ taken = null,
        sizes =
            "ResizeObserver" in window
                ? new ResizeObserver(function (entries) {
                      entries.forEach(function (entry) {
                          syncScrollShadow(/** @type {HTMLElement} */ (entry.target));
                      });
                  })
                : null;
    document.addEventListener(
        "wheel",
        function (event) {
            if (event !== taken) pageWheel = Date.now();
        },
        { passive: true },
    );
    /** @param {HTMLElement} host */
    var wire = function (host) {
        if (wired.has(host)) return;
        wired.add(host);
        if (sizes) sizes.observe(host);
        host.addEventListener(
            "wheel",
            function (event) {
                if (event.ctrlKey || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
                if (Date.now() - pageWheel < 200) return;
                var room = event.deltaY > 0 ? host.scrollWidth - host.clientWidth - host.scrollLeft : host.scrollLeft;
                if (room < 1) return;
                taken = event;
                event.preventDefault();
                host.scrollLeft += event.deltaY * (event.deltaMode === 1 ? 32 : 1);
            },
            { passive: false },
        );
        var parent = host.parentElement;
        if (!parent || !parent.classList.contains("scroll-shadow-rail")) return;
        var rail = parent;
        var prev = rail.getAttribute("data-l-prev"),
            next = rail.getAttribute("data-l-next");
        if (!prev || !next || rail.querySelector(":scope > .scroll-shadow-rail__step")) return;
        [
            ["prev", prev],
            ["next", next],
        ].forEach(function (pair) {
            var b = document.createElement("button");
            b.type = "button";
            b.className = "scroll-shadow-rail__step scroll-shadow-rail__step--" + pair[0];
            b.setAttribute("aria-label", pair[1]);
            b.tabIndex = -1;
            b.addEventListener("click", function () {
                host.scrollBy({
                    left: (pair[0] === "prev" ? -0.8 : 0.8) * host.clientWidth,
                    behavior: window.FluteMotion && window.FluteMotion.reduced() ? "auto" : "smooth",
                });
            });
            rail.appendChild(b);
        });
    };
    document.addEventListener("pointerover", function (event) {
        var host = /** @type {HTMLElement|null} */ (closest(event.target, RAIL));
        if (host) {
            wire(host);
            syncScrollShadow(host);
        }
    });
    /** @param {EventTarget|null} target @returns {HTMLElement|null} */
    var railOf = function (target) {
        var host = /** @type {HTMLElement|null} */ (closest(target, RAIL));
        return host && host.scrollWidth > host.clientWidth + 1 ? host : null;
    };
    /** @type {{ host: HTMLElement, x: number, left: number, moved: boolean, id: number }|null} */
    var drag = null,
        swallow = false;
    document.addEventListener("pointerdown", function (event) {
        if (event.pointerType !== "mouse" || event.button !== 0) return;
        if (closest(event.target, 'input, textarea, select, [draggable="true"], [contenteditable="true"], .scroll-shadow-rail__step')) return;
        var host = railOf(event.target);
        if (host) drag = { host: host, x: event.clientX, left: host.scrollLeft, moved: false, id: event.pointerId };
    });
    document.addEventListener("pointermove", function (event) {
        if (!drag || event.pointerId !== drag.id) return;
        var dx = event.clientX - drag.x;
        if (!drag.moved && Math.abs(dx) < 6) return;
        if (!drag.moved) {
            drag.moved = true;
            drag.host.dataset.dragging = "true";
        }
        drag.host.scrollLeft = drag.left - dx;
    });
    var endDrag = function () {
        if (drag && drag.moved) {
            swallow = true;
            delete drag.host.dataset.dragging;
            window.setTimeout(function () {
                swallow = false;
            }, 0);
        }
        drag = null;
    };
    document.addEventListener("pointerup", endDrag);
    document.addEventListener("pointercancel", endDrag);
    document.addEventListener(
        "click",
        function (event) {
            if (!swallow) return;
            swallow = false;
            event.preventDefault();
            event.stopPropagation();
        },
        true,
    );
    document.addEventListener("dragstart", function (event) {
        if (railOf(event.target) && !closest(event.target, '[draggable="true"]')) event.preventDefault();
    });

    K.states = {
        init: function (root) {
            core.scopes(root, RAIL).forEach(wire);
            core.scopes(root, ".scroll-shadow").forEach(syncScrollShadow);
        },
    };
})(window, document);
