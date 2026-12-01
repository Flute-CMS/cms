// @ts-check
(function (window, document) {
    "use strict";
    var loaded = (window.__fluteOverlayKit = window.__fluteOverlayKit || {});
    if (loaded.motion) return;
    loaded.motion = true;
    var kit = (window.OverlayKit =
        window.OverlayKit || /** @type {FluteOverlayKit} */ ({}));

    /** @type {FluteOverlayKit["motion"]} */
    var motion = function (parts, attr, done) {
        if (window.FluteMotion) window.FluteMotion.run(parts, attr, done);
        else if (done) done();
    };
    /** @param {Element | null | undefined} dialog */
    var isDrawer = function (dialog) {
        return !!(
            dialog &&
            dialog.getAttribute &&
            dialog.getAttribute("data-overlay") === "drawer"
        );
    };
    // Drawer motion is a CSS transition, not keyframes: FluteMotion's keyframes settle synchronously and never paint the slide.
    // Enter: off-screen state pre-armed by arm() while display:none, then a double rAF drops it. Exit: stamp it and wait on the transition.
    var reducedMotion = function () {
        return !!(
            window.matchMedia &&
            window.matchMedia("(prefers-reduced-motion: reduce)").matches
        );
    };
    // Phones show every kit dialog as a bottom sheet (overlay.css .bottom-sheet), same width as the public tab bar.
    var SHEET_QUERY = "(max-width: 768px)";
    /** @type {FluteOverlayKit["isSheet"]} */
    var isSheet = function (dialog) {
        return !!(
            dialog &&
            dialog.classList &&
            dialog.classList.contains("bottom-sheet")
        );
    };
    /** @param {Element} dialog */
    var wantsSheet = function (dialog) {
        return !!(
            dialog.getAttribute("data-overlay") === "dialog" &&
            dialog.getAttribute("data-sheet") !== "false" &&
            window.matchMedia &&
            window.matchMedia(SHEET_QUERY).matches
        );
    };
    // OS setting, the flag flute-ui.js owns, or a theme whose motion is switched off.
    var sheetStill = function () {
        var html = document.documentElement;
        if (reducedMotion()) return true;
        if (!html || !html.getAttribute) return false;
        if (html.getAttribute("data-reduce-motion") === "true") return true;
        return !!(
            window.getComputedStyle &&
            window.getComputedStyle(html).getPropertyValue("--motion").trim() === "none"
        );
    };
    // Vendor keys enter/exit keyframes on the backdrop and container children, not the <dialog>: stamp those.
    /** @param {Element} dialog @returns {HTMLElement[]} */
    var motionParts = function (dialog) {
        /** @type {HTMLElement[]} */
        var parts = [];
        [
            "[data-overlay-backdrop]",
            '.alert-dialog__container, .modal__container, .drawer__content, [class*="__content--"]',
        ].forEach(function (selector) {
            var part = /** @type {HTMLElement | null} */ (dialog.querySelector(selector));
            if (part) parts.push(part);
        });
        return parts;
    };
    /**
     * @param {HTMLElement[]} parts
     * @param {string} attr
     * @param {(() => void) | undefined} done
     * @param {boolean} [cssOwnsReduce]
     */
    var motionCss = function (parts, attr, done, cssOwnsReduce) {
        if (!parts.length) {
            if (done) done();
            return;
        }
        if (attr === "data-entering") {
            parts.forEach(function (p) {
                p.removeAttribute("data-exiting");
                p.setAttribute("data-entering", "true");
            });
            var release = function () {
                parts.forEach(function (p) {
                    p.removeAttribute("data-entering");
                });
                if (done) done();
            };
            // The <dialog> leaves display:none suppressing the first transition: wait a double rAF so the off-screen frame paints.
            if ((!cssOwnsReduce && reducedMotion()) || !window.requestAnimationFrame) {
                release();
                return;
            }
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(release);
            });
            return;
        }
        parts.forEach(function (p) {
            p.removeAttribute("data-entering");
            p.setAttribute("data-exiting", "true");
        });
        if ((!cssOwnsReduce && reducedMotion()) || !parts[0].getAnimations) {
            if (done) done();
            return;
        }
        void parts[0].offsetWidth;
        /** @type {Promise<unknown>[]} */
        var pending = [];
        // only real transitions count (the panel also carries idle transition declarations).
        parts.forEach(function (p) {
            p.getAnimations({ subtree: true }).forEach(function (a) {
                if (
                    a.playState === "running" &&
                    /** @type {CSSTransition} */ (a).transitionProperty
                )
                    pending.push(a.finished.catch(function () {}));
            });
        });
        if (!pending.length) {
            if (done) done();
            return;
        }
        Promise.all(pending).then(function () {
            if (done) done();
        });
    };
    /** @type {FluteOverlayKit["runMotion"]} */
    var runMotion = function (dialog, attr, done) {
        if (isSheet(dialog)) motionCss(motionParts(dialog), attr, done, true);
        else if (isDrawer(dialog)) motionCss(motionParts(dialog), attr, done);
        else motion(motionParts(dialog), attr, done);
    };
    // A superseded run never clears its own attr (see state.js), so the opposite one is
    // dropped by hand before every run — otherwise both keyframe rules match at once.
    /** @type {FluteOverlayKit["clearMotion"]} */
    var clearMotion = function (dialog, attr) {
        motionParts(dialog).forEach(function (part) {
            part.removeAttribute(attr);
        });
    };
    // Stamp the off-screen state while the <dialog> is still display:none: stamping it after show would animate the panel out.
    /** @type {FluteOverlayKit["arm"]} */
    var arm = function (dialog) {
        var sheet = wantsSheet(dialog);
        dialog.classList.toggle("bottom-sheet", sheet);
        if (sheet && sheetStill()) dialog.setAttribute("data-sheet-motion", "reduced");
        if (sheet || isDrawer(dialog))
            motionParts(dialog).forEach(function (p) {
                p.removeAttribute("data-exiting");
                p.setAttribute("data-entering", "true");
            });
    };
    /** @type {FluteOverlayKit["isOpen"]} */
    var isOpen = function (dialog) {
        return !!(
            dialog &&
            (/** @type {HTMLDialogElement} */ (dialog).open === true ||
                (dialog.hasAttribute && dialog.hasAttribute("open")))
        );
    };
    /** @type {FluteOverlayKit["parseDelay"]} */
    var parseDelay = function (value) {
        var raw = String(value || "").trim(),
            amount = parseFloat(raw);
        if (!Number.isFinite(amount) || amount < 0) return 400;
        return raw.endsWith("s") && !raw.endsWith("ms")
            ? amount * 1000
            : amount;
    };
    /** @type {FluteOverlayKit["byId"]} */
    var byId = function (id) {
        return document.getElementById(String(id || "").replace(/^#/, ""));
    };
    // Event targets are duck-typed: a text node or the window has no closest().
    /** @type {FluteOverlayKit["closest"]} */
    var closest = function (event, selector) {
        var target = /** @type {Element | null} */ (event.target);
        return target && target.closest
            ? /** @type {HTMLElement | null} */ (target.closest(selector))
            : null;
    };

    kit.motion = motion;
    kit.runMotion = runMotion;
    kit.clearMotion = clearMotion;
    kit.arm = arm;
    kit.isSheet = isSheet;
    kit.isOpen = isOpen;
    kit.parseDelay = parseDelay;
    kit.byId = byId;
    kit.closest = closest;
})(window, document);
