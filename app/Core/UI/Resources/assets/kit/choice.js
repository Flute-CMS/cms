// @ts-check
// Entrypoint: choice-core.js loads before this file.
(function (window, document) {
    "use strict";
    var K = /** @type {FluteKitChoiceParts|undefined} */ (window.__fluteUiKitChoice);
    if (!K || !K.core) throw new Error("kit/choice.js: load kit/choice-core.js first");
    if (K.bound) return;
    K.bound = true;
    var C = K.core;
    var at = C.at, closest = C.closest, roots = C.roots, disabled = C.disabled, options = C.options, keyInput = C.keyInput,
        expanded = C.expanded, active = C.active, filter = C.filter, open = C.open, close = C.close, select = C.select,
        move = C.move, typeahead = C.typeahead, init = C.init;

    document.addEventListener("focusin", function (event) {
        var root = closest(event, "[data-ui-choice]");
        if (root && at(event).matches("[data-choice-input]")) open(root);
    });
    document.addEventListener("input", function (event) {
        var root = closest(event, "[data-ui-choice]");
        if (
            root &&
            at(event).matches("[data-choice-input]") &&
            !disabled(root)
        ) {
            expanded(root, true);
            filter(root);
            /** @type {HTMLElement|null} */ var clear = root.querySelector("[data-choice-clear]");
            if (clear) clear.hidden = at(event).value === "";
        }
    });
    // The search field of a select is not a form value: its typing must not reach the
    // form's own listeners (a filter form would re-request on every keystroke).
    ["input", "change"].forEach(function (type) {
        document.addEventListener(
            type,
            function (event) {
                var target = at(event);
                if (!target.matches || !target.matches("[data-choice-search]")) return;
                event.stopPropagation();
                /** @type {FluteChoiceRoot|null} */ var root = target.closest("[data-ui-choice]");
                if (root && type === "input") filter(root);
            },
            true,
        );
    });
    document.addEventListener("click", function (event) {
        var clear = closest(event, "[data-choice-clear]");
        if (!clear) return;
        /** @type {FluteChoiceRoot|null} */ var root = clear.closest("[data-ui-choice]");
        if (!root || disabled(root)) return;
        event.preventDefault();
        /** @type {HTMLInputElement|null} */ var input = root.querySelector(
                '[data-choice-input]:not([type="hidden"])',
            ),
            key = keyInput(root);
        if (!input && !key) return;
        if (input) input.value = "";
        if (key) key.value = "";
        options(root).forEach(function (item) {
            item.setAttribute("aria-selected", "false");
            delete item.dataset.selected;
        });
        clear.hidden = true;
        filter(root);
        if (key) {
            key.dispatchEvent(new Event("input", { bubbles: true }));
            key.dispatchEvent(new Event("change", { bubbles: true }));
        }
        if (input) input.focus();
    });
    document.addEventListener("click", function (event) {
        var root = closest(event, "[data-ui-choice]");
        if (!root) {
            roots(document).forEach(function (item) {
                close(item, false);
            });
            return;
        }
        var trigger = closest(event, "[data-choice-trigger]"),
            option = closest(event, "[data-choice-option]");
        if (at(event).matches("[data-choice-input]")) open(root);
        else if (trigger) {
            event.preventDefault();
            root.dataset.open === "true" ? close(root, true) : open(root, true);
        } else if (option) select(root, option);
    });
    // The pointer owns the highlight while it moves, so hover and the arrow keys share one
    // row. Same-coordinate moves (Chrome fakes one after a scroll) are ignored.
    var lastX = -1,
        lastY = -1;
    document.addEventListener("pointermove", function (event) {
        if (event.clientX === lastX && event.clientY === lastY) return;
        lastX = event.clientX;
        lastY = event.clientY;
        /** @type {FluteChoiceOption|null} */ var option = closest(event, "[data-choice-option]");
        /** @type {FluteChoiceRoot|null} */ var root = option && option.closest("[data-ui-choice]");
        if (!option || !root || root.dataset.open !== "true" || option.dataset.focused === "true") return;
        if (option.hidden || option.disabled || option.dataset.disabled === "true") return;
        active(root, option, true);
    });
    document.addEventListener("keydown", function (event) {
        var root = closest(event, "[data-ui-choice]");
        if (
            !root ||
            !at(event).matches(
                "[data-choice-input], [data-choice-trigger], [data-choice-search]",
            ) ||
            disabled(root)
        )
            return;
        var typing = at(event).matches("[data-choice-search]");
        if (typing && (event.key === "Home" || event.key === "End")) return;
        if (["ArrowDown", "ArrowUp", "Home", "End"].indexOf(event.key) >= 0) {
            event.preventDefault();
            move(root, event.key);
        } else if (event.key === "Enter" && root.dataset.open === "true") {
            event.preventDefault();
            select(
                root,
                options(root).find(function (option) {
                    return option.dataset.focused === "true";
                }),
            );
        } else if (event.key === "Escape" && root.dataset.open === "true") {
            event.preventDefault();
            close(root, true);
        } else if (event.key === "Tab" && root.dataset.open === "true") {
            close(root, false);
        } else if (
            !typing &&
            root.dataset.uiChoice === "select" &&
            event.key.length === 1 &&
            event.key !== " " &&
            !event.ctrlKey &&
            !event.metaKey &&
            !event.altKey
        ) {
            event.preventDefault();
            typeahead(root, event.key);
        }
    });
    init(document);
    document.addEventListener("htmx:afterSettle", function (event) {
        var detail = /** @type {CustomEvent<{ target?: Element } | null>} */ (event).detail;
        init((detail && detail.target) || event.target);
    });
    // A morph or an out-of-band swap can bring a list outside the settled target: its plain
    // select would post an empty value over the chosen one.
    document.addEventListener("htmx:afterSwap", function () {
        Array.prototype.forEach.call(
            document.querySelectorAll("[data-ui-choice] > noscript"),
            function (/** @type {Element} */ plain) {
                plain.remove();
            },
        );
    });
    window.UIKitChoice = { init: init };
})(window, document);
