// @ts-check
/*
 * Interaction-state engine for custom hosts marked data-ui: mirrors data-pressed and data-focus-visible; no data-hovered (:hover covers it). Document-delegated: no re-init after htmx swaps.
 */
(function () {
    if (window.__fluteUiKitState) return;
    window.__fluteUiKitState = true;

    var doc = document;
    /** @param {EventTarget|null} el @returns {Element|null} */
    var host = function (el) {
        var node = /** @type {Element|null} */ (el);
        return node && node.closest ? node.closest("[data-ui]") : null;
    };

    // Vendor keyframes leave animation-fill-mode at none, so an element snaps back the instant they end: flip state only at the animation's own end, and hold the last frame with fill-mode forwards during an exit. run() does both.
    /** @type {WeakMap<Element, object>} */
    var runs = new WeakMap();
    window.FluteMotion = {
        reduced: function () {
            return !!(
                window.matchMedia &&
                window.matchMedia("(prefers-reduced-motion: reduce)").matches
            );
        },
        run: function (list, attr, done, fallbackMs) {
            var parts = /** @type {HTMLElement[]} */ ((list || []).filter(Boolean));
            if (!parts.length) {
                if (done) done();
                return;
            }
            var token = {};
            parts.forEach(function (part) {
                runs.set(part, token);
            });
            var settle = function () {
                if (runs.get(parts[0]) !== token) return; // superseded by a newer run
                if (done) done();
                parts.forEach(function (part) {
                    part.removeAttribute(attr);
                    if (part.style)
                        part.style.removeProperty("--tw-animation-fill-mode");
                });
            };
            parts.forEach(function (part) {
                // A superseded run bails out of its own cleanup, so the opposite attribute is dropped here: left standing, the vendor's exit rule keeps the element invisible.
                part.removeAttribute(
                    attr === "data-exiting" ? "data-entering" : "data-exiting",
                );
                if (part.style)
                    part.style.setProperty(
                        "--tw-animation-fill-mode",
                        attr === "data-exiting" ? "forwards" : "none",
                    );
                part.setAttribute(attr, "true");
            });
            if (/** @type {NonNullable<Window["FluteMotion"]>} */ (window.FluteMotion).reduced()) {
                settle();
                return;
            }
            if (!parts[0].getAnimations) {
                window.setTimeout(settle, fallbackMs || 300);
                return;
            }
            /** @type {Promise<unknown>[]} */
            var pending = [];
            parts.forEach(function (part) {
                part.getAnimations().forEach(function (animation) {
                    // CSS animations only: these elements also carry transitions,
                    // and a stray transition must not stretch the wait.
                    if (
                        animation.playState === "running" &&
                        /** @type {CSSAnimation} */ (animation).animationName
                    ) {
                        pending.push(animation.finished.catch(function () {}));
                    }
                });
            });
            if (!pending.length) {
                settle();
                return;
            }
            Promise.all(pending).then(settle);
        },
    };
    // Anchored positioning for every floating surface via Floating-UI (window.FloatingUIDOM): real flip/shift keep it on-screen. Returns a cleanup fn, or null when the lib is absent.
    /** @type {FluteKitPosition} */
    var position = {
        anchor: function (reference, floating, options) {
            const F = window.FloatingUIDOM;
            if (!F || !reference || !floating) return null;
            var opts = /** @type {FluteKitAnchorOptions} */ (options || {});
            floating.style.position = "fixed";
            // Do not force left/top to 0 — that flashes the surface at the
            // viewport corner until computePosition resolves (tooltips/user-card).
            if (!opts.keepPosition) {
                if (floating.style.left === "" && floating.style.top === "") {
                    floating.style.visibility = "hidden";
                }
            }
            var mw = [
                F.offset(opts.offset == null ? 6 : opts.offset),
                // Too tall for either side: the side with more room (least overflow) wins.
                F.flip({ padding: 8, fallbackStrategy: "bestFit" }),
                F.shift({ padding: 8 }),
                F.size({
                    padding: 8,
                    apply: function (state) {
                        var room = Math.max(120, Math.floor(state.availableHeight));
                        // Lists cap their height to the room left on the chosen side.
                        floating.style.setProperty("--popover-available-height", room + "px");
                        if (opts.matchWidth) {
                            floating.style.minWidth = state.rects.reference.width + "px";
                            return;
                        }
                        // Anything else never runs off the screen: it fits the room and scrolls inside.
                        floating.style.maxHeight = room + "px";
                        floating.style.overflowY = "auto";
                    },
                }),
            ];
            var setPlacement = opts.setPlacement !== false;
            var important = !!opts.important;
            var update = function () {
                // A reference gone from the page measures as a zero box at the corner: the surface would jump there.
                if ("isConnected" in reference && reference.isConnected === false) {
                    if (opts.onDetach) opts.onDetach();
                    return;
                }
                F.computePosition(reference, floating, {
                    placement: opts.placement || "bottom-start",
                    strategy: "fixed",
                    middleware: mw,
                }).then(function (r) {
                    var x = Math.round(r.x) + "px",
                        y = Math.round(r.y) + "px";
                    if (important && floating.style.setProperty) {
                        floating.style.setProperty("left", x, "important");
                        floating.style.setProperty("top", y, "important");
                        floating.style.setProperty(
                            "position",
                            "fixed",
                            "important",
                        );
                    } else {
                        floating.style.left = x;
                        floating.style.top = y;
                    }
                    floating.style.visibility = "";
                    if (setPlacement)
                        floating.setAttribute("data-placement", r.placement);
                });
            };
            var stop = F.autoUpdate(reference, floating, update);
            // A swap that takes the reference away must stop the observers even if the caller never closes.
            var owner = reference.contextElement || /** @type {unknown} */ (reference);
            var life = owner instanceof Element && window.Flute && window.Flute.lifetime ? window.Flute.lifetime(owner) : null;
            if (life) life.addEventListener("abort", stop, { once: true });
            return function () {
                if (life) life.removeEventListener("abort", stop);
                stop();
            };
        },
        // Keep `el` visible inside its scrolling list by moving scrollTop only.
        // scrollIntoView()/focus() also scroll every ancestor on the inline axis.
        reveal: function (box, el) {
            if (!box || !el) return;
            var b = box.getBoundingClientRect(),
                r = el.getBoundingClientRect();
            // 8px keeps the list padding in view at both ends (Home lands on scrollTop 0).
            if (r.top < b.top) box.scrollTop -= b.top - r.top + 8;
            else if (r.bottom > b.bottom) box.scrollTop += r.bottom - b.bottom + 8;
        },
    };
    window.FlutePosition = position;

    // Vendor draws the keyboard focus ring from [data-focus-visible="true"]: mirror it for every button-like kit host.
    var FOCUS_HOSTS =
        "[data-ui], .button, .close-button, .toggle-button, .tabs__tab, .link, " +
        ".menu-item, .list-box-item, .tag, .chip, .pagination__link, .dropdown__trigger, " +
        ".popover__trigger, .modal__trigger, .menu__trigger, .select__trigger, .calendar__cell, " +
        ".range-calendar__cell, .disclosure__trigger, .date-picker__trigger, .date-range-picker__trigger, " +
        '[data-slot="accordion-trigger"]';
    /** @param {EventTarget|null} el @returns {Element|null} */
    var focusHost = function (el) {
        var node = /** @type {Element|null} */ (el);
        return node && node.closest ? node.closest(FOCUS_HOSTS) : null;
    };
    // Sliders paint their ring on the thumb only, so focus on the range input or role=slider root is handed to the thumb.
    /** @param {Element|null} h @returns {Element|null} */
    var ringHost = function (h) {
        return (
            (h &&
                (h.classList.contains("slider") ||
                    h.classList.contains("color-slider")) &&
                h.querySelector(".slider__thumb, .color-slider__thumb")) ||
            h
        );
    };

    doc.addEventListener(
        "pointerdown",
        function (e) {
            var h = host(e.target);
            if (h) h.setAttribute("data-pressed", "true");
        },
        true,
    );

    var clearPressed = function () {
        doc.querySelectorAll("[data-ui][data-pressed]").forEach(function (h) {
            h.removeAttribute("data-pressed");
        });
    };
    doc.addEventListener("pointerup", clearPressed, true);
    doc.addEventListener("pointercancel", clearPressed, true);

    // Checkbox, switch and radio paint their checked visual from [data-selected]/[aria-checked] on the host, not native :checked: sync on every change.
    /** @param {Element} el @returns {Element|null} */
    var selectHost = function (el) {
        return el && el.closest
            ? el.closest(".checkbox, .switch, .radio")
            : null;
    };
    // Vendor keys RADIO selection on attribute PRESENCE (`.radio[data-selected]`) —
    // a radio must never carry data-selected="false". Checkbox/switch are value-keyed.
    /** @param {Element} host @param {boolean} on */
    var setSelected = function (host, on) {
        if (host.classList.contains("radio"))
            host.toggleAttribute("data-selected", on);
        else host.setAttribute("data-selected", on ? "true" : "false");
        if (
            host.classList.contains("switch") ||
            host.hasAttribute("aria-checked")
        )
            host.setAttribute("aria-checked", on ? "true" : "false");
    };
    /** @param {HTMLInputElement} input */
    var syncSelect = function (input) {
        var h = selectHost(input);
        if (!h) return;
        setSelected(h, input.checked);
        if (input.type === "checkbox") {
            if (input.indeterminate)
                h.setAttribute("data-indeterminate", "true");
            else h.removeAttribute("data-indeterminate");
        }
        if (input.type === "radio" && input.checked && input.name) {
            var scope = input.form || doc;
            scope
                .querySelectorAll(
                    'input[type="radio"][name="' +
                        (window.CSS && CSS.escape
                            ? CSS.escape(input.name)
                            : input.name) +
                        '"]',
                )
                .forEach(function (other) {
                    if (other === input) return;
                    var oh = selectHost(other);
                    if (oh) setSelected(oh, false);
                });
        }
    };
    doc.addEventListener("change", function (e) {
        var t = /** @type {HTMLInputElement|null} */ (e.target);
        if (
            t &&
            t.matches &&
            t.matches(
                '.checkbox > input, .switch > input, .radio > input, [data-slot="checkbox"] > input',
            )
        )
            syncSelect(t);
    });

    var keyboard = false;
    doc.addEventListener(
        "keydown",
        function () {
            keyboard = true;
        },
        true,
    );
    doc.addEventListener(
        "pointerdown",
        function () {
            keyboard = false;
        },
        true,
    );
    doc.addEventListener("focusin", function (e) {
        var h = ringHost(focusHost(e.target));
        if (h && keyboard) h.setAttribute("data-focus-visible", "true");
    });
    doc.addEventListener("focusout", function (e) {
        var h = ringHost(focusHost(e.target));
        if (h) h.removeAttribute("data-focus-visible");
    });
})();
