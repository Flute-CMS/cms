// @ts-check
// The choice controls (select, combo box, autocomplete): roots, options, the popover, selection and init.
(function (window, document) {
    "use strict";
    var K = /** @type {FluteKitChoiceParts} */ (window.__fluteUiKitChoice = window.__fluteUiKitChoice || {});
    if (K.core) return;

    /** @typedef {FluteChoiceRoot} ChoiceRoot */
    /** @typedef {FluteChoiceOption} ChoiceOption */

    /** @param {Event} event */
    var at = function (event) { return /** @type {HTMLInputElement} */ (event.target); };
    /** @param {Event} event @param {string} selector @returns {HTMLElement|null} */
    var closest = function (event, selector) { var t = at(event); return t && t.closest ? t.closest(selector) : null; };
    /** @param {ParentNode|EventTarget|null} [scope] @returns {ChoiceRoot[]} */
    var roots = function (scope) {
        var host = /** @type {Partial<Element>} */ (scope || document),
            found = host.querySelectorAll
                ? Array.prototype.slice.call(
                      host.querySelectorAll("[data-ui-choice]"),
                  )
                : [];
        if (host.matches && host.matches("[data-ui-choice]"))
            found.unshift(/** @type {ChoiceRoot} */ (host));
        return found;
    };
    /** @param {ChoiceRoot} root */
    var disabled = function (root) {
        /** @type {HTMLInputElement|null} */ var input = root.querySelector("[data-choice-input]"),
            /** @type {HTMLButtonElement|null} */ trigger = root.querySelector("[data-choice-trigger]");
        return (
            root.dataset.disabled === "true" ||
            !!(input && input.disabled) ||
            !!(trigger && trigger.disabled)
        );
    };
    /** @param {ChoiceRoot} root @returns {ChoiceOption[]} */
    var options = function (root) {
        return Array.prototype.slice.call(
            root.querySelectorAll("[data-choice-option]"),
        );
    };
    /** @param {ChoiceRoot} root */
    var visible = function (root) {
        return options(root).filter(function (option) {
            return (
                !option.hidden &&
                !option.disabled &&
                option.dataset.disabled !== "true"
            );
        });
    };
    // combo-box/autocomplete submit via a hidden [data-choice-key]; select mode has none, so the
    // hidden [data-choice-input] is itself the submitter — fall back to it.
    /** @param {ChoiceRoot} root @returns {HTMLInputElement|null} */
    var keyInput = function (root) {
        return (
            root.querySelector("[data-choice-key]") ||
            root.querySelector("[data-choice-input]")
        );
    };
    /** @param {(Element|null)[]} parts @param {string} attr @param {() => void} [done] */
    var motion = function (parts, attr, done) {
        if (window.FluteMotion) window.FluteMotion.run(parts, attr, done);
        else if (done) done();
    };
    // Vendor keys the enter/exit keyframes on the `__popover` node alone
    // (.select__popover / .autocomplete__popover / .combo-box__popover), so it is the only part.
    // Stamp only on a real open/close flip: `input` re-asserts expanded on every keystroke and would restart the enter animation.
    // A flip during a running animation must re-run; clear the superseded attr by hand, since re-setting it mints no animation.
    // Open lists render in the top layer so no page stacking context paints over them; only when FlutePosition places them.
    /** @param {HTMLElement} popover @param {boolean} on */
    var layer = function (popover, on) {
        if (!window.FlutePosition || typeof popover.showPopover !== "function") return;
        try {
            if (on) {
                popover.setAttribute("popover", "manual");
                if (!popover.matches(":popover-open")) popover.showPopover();
            } else if (popover.matches(":popover-open")) popover.hidePopover();
        } catch (e) {}
    };
    /** @param {ChoiceRoot} root @param {boolean} open */
    var expanded = function (root, open) {
        var input = root.querySelector("[data-choice-input]"),
            /** @type {HTMLElement|null} */ trigger = root.querySelector("[data-choice-trigger]"),
            /** @type {HTMLElement|null} */ indicator = root.querySelector("[data-choice-indicator]"),
            /** @type {HTMLElement|null} */ popover = root.querySelector("[data-choice-popover]"),
            was = root.dataset.open === "true";
        root.dataset.open = String(open);
        if (input) input.setAttribute("aria-expanded", String(open));
        if (trigger) {
            trigger.setAttribute("aria-expanded", String(open));
            trigger.dataset.open = String(open);
        }
        if (indicator) indicator.dataset.open = String(open);
        if (!popover) return;
        if (open === was) {
            if (!open) {
                popover.hidden = true;
                layer(popover, false);
            }
            return;
        }
        popover.removeAttribute(open ? "data-exiting" : "data-entering");
        if (open) {
            popover.hidden = false;
            layer(popover, true);
            motion([popover], "data-entering");
        } else {
            const closing = popover;
            motion([popover], "data-exiting", function () {
                closing.hidden = true;
                layer(closing, false);
            });
        }
    };
    // noReveal: the pointer moved the highlight — never scroll the list under the mouse.
    /** @param {ChoiceRoot} root @param {ChoiceOption|null} option @param {boolean} [noReveal] */
    var active = function (root, option, noReveal) {
        var input = root.querySelector("[data-choice-input]");
        options(root).forEach(function (item) {
            delete item.dataset.focused;
        });
        if (!option) {
            if (input) input.setAttribute("aria-activedescendant", "");
            return;
        }
        option.dataset.focused = "true";
        if (input) input.setAttribute("aria-activedescendant", option.id || "");
        var position = /** @type {FluteKitPosition|undefined} */ (window.FlutePosition);
        if (!noReveal && position && position.reveal)
            position.reveal(scroller(option), option);
    };
    // The element that scrolls the list: autocomplete scrolls its list-box, select/combo-box the popover.
    /** @param {HTMLElement} option */
    var scroller = function (option) {
        var node = option.parentElement;
        while (node && !node.hasAttribute("data-choice-popover")) {
            var y = window.getComputedStyle(node).overflowY;
            if (y === "auto" || y === "scroll") return node;
            node = node.parentElement;
        }
        return node;
    };
    // `data-ui-choice="select"` roots keep a hidden value input — its value is the
    // selected key, never a filter query: a select filters by its own search field, if it has one.
    /** @param {ChoiceRoot} root @param {boolean} [all] */
    var filter = function (root, all) {
        /** @type {HTMLInputElement|null} */ var input =
                root.dataset.uiChoice === "select"
                    ? root.querySelector("[data-choice-search]")
                    : root.querySelector("[data-choice-input]"),
            query = all ? "" : String(input ? input.value : "")
                .trim()
                .toLowerCase();
        options(root).forEach(function (option) {
            option.hidden = !String(
                option.dataset.search || option.textContent || "",
            )
                .toLowerCase()
                .includes(query);
        });
        root.querySelectorAll("[data-choice-section]").forEach(function (section) {
            /** @type {HTMLElement} */ (section).hidden = !section.querySelector("[data-choice-option]:not([hidden])");
        });
        var choices = visible(root),
            /** @type {HTMLElement|null} */ empty = root.querySelector("[data-choice-empty]");
        if (empty) empty.hidden = choices.length > 0;
        active(root, choices[0] || null);
        return choices;
    };
    // Floating-UI anchors the popover to the trigger (fixed + flip/shift), so it escapes
    // scroll/overflow containers and dialogs instead of flowing inline. Falls back to the
    /** @param {ChoiceRoot} root @param {HTMLElement|null} trigger @param {HTMLElement|null} popover */
    var anchorPopover = function (root, trigger, popover) {
        if (!window.FlutePosition || !trigger || !popover) return;
        if (root._choicePos) {
            root._choicePos();
            root._choicePos = null;
        }
        root._choicePos = window.FlutePosition.anchor(trigger, popover, {
            placement: "bottom-start",
            matchWidth: true,
            offset: 6,
        });
    };
    /** @param {ChoiceRoot} root */
    var unanchor = function (root) {
        if (root._choicePos) {
            root._choicePos();
            root._choicePos = null;
        }
    };
    // The field still showing the chosen option's label is not a query: the list opens whole.
    /** @param {ChoiceRoot} root @param {ChoiceOption|undefined} selected */
    var untyped = function (root, selected) {
        /** @type {HTMLInputElement|null} */ var input = root.querySelector('[data-choice-input]:not([type="hidden"])');
        if (!input) return true;
        var labelSlot = selected && selected.querySelector('[data-slot="label"]'),
            label = selected ? ((labelSlot ? labelSlot.textContent : selected.textContent) || "").trim() : "";
        return input.value.trim() === label;
    };
    // all: opened from the chevron, which always shows every option.
    /** @param {ChoiceRoot} root @param {boolean} [all] */
    var open = function (root, all) {
        if (disabled(root)) return;
        /** @type {HTMLElement|null} */ var trigger =
                root.querySelector("[data-choice-trigger]") ||
                root.querySelector("[data-choice-input]"),
            /** @type {HTMLElement|null} */ field =
                root.querySelector(
                    ".combo-box__input-group, .autocomplete__trigger, .select__trigger-wrap, .select__trigger",
                ) || trigger,
            /** @type {HTMLElement|null} */ popover = root.querySelector("[data-choice-popover]");
        if (field && popover)
            popover.style.setProperty(
                "--trigger-width",
                field.offsetWidth + "px",
            );
        expanded(root, true);
        anchorPopover(root, field, popover);
        /** @type {HTMLInputElement|null} */ const search = root.querySelector("[data-choice-search]");
        if (search) {
            search.value = "";
            // A list shown in this very task refuses focus until the next frame.
            window.requestAnimationFrame(function () {
                if (root.dataset.open === "true") search.focus({ preventScroll: true });
            });
        }
        var selected = options(root).find(function (option) {
            return option.dataset.selected === "true" && !option.disabled;
        });
        var choices = filter(root, all || untyped(root, selected));
        active(
            root,
            selected && choices.indexOf(selected) >= 0
                ? selected
                : choices[0] || null,
        );
    };
    /** @param {ChoiceRoot} root @param {boolean} restore */
    var close = function (root, restore) {
        if (root.dataset.open !== "true") return;
        expanded(root, false);
        active(root, null);
        unanchor(root);
        if (restore) {
            /** @type {HTMLElement|null} */ var input =
                root.querySelector(
                    '[data-choice-input]:not([type="hidden"])',
                ) || root.querySelector("[data-choice-trigger]");
            if (input) input.focus();
        }
    };
    /** @param {ChoiceRoot} root @param {ChoiceOption|null|undefined} option */
    var select = function (root, option) {
        if (
            !option ||
            option.hidden ||
            option.disabled ||
            option.dataset.disabled === "true"
        )
            return;
        var key = keyInput(root);
        if (!key) return;
        key.value = option.dataset.value || "";
        /** @type {HTMLInputElement|null} */ var input = root.querySelector(
                '[data-choice-input]:not([type="hidden"])',
            ),
            labelSlot = option.querySelector('[data-slot="label"]'),
            text = (
                (labelSlot ? labelSlot.textContent : option.textContent) || ""
            ).trim();
        if (input) input.value = text;
        options(root).forEach(function (item) {
            var chosen = item === option;
            item.setAttribute("aria-selected", String(chosen));
            if (chosen) item.dataset.selected = "true";
            else delete item.dataset.selected;
        });
        /** @type {HTMLElement|null} */ var label = root.querySelector("[data-choice-value]");
        if (label) {
            label.textContent = text;
            if (key.value === "") label.dataset.placeholder = "true";
            else delete label.dataset.placeholder;
        }
        var iconSlot = root.querySelector("[data-choice-icon]"),
            icon = option.querySelector('[data-slot="icon"]');
        if (iconSlot) {
            if (icon) iconSlot.replaceChildren(icon.cloneNode(true));
            else iconSlot.replaceChildren();
        }
        key.dispatchEvent(new Event("input", { bubbles: true }));
        key.dispatchEvent(new Event("change", { bubbles: true }));
        if (input && input !== key) {
            input.dispatchEvent(new Event("input", { bubbles: true }));
            input.dispatchEvent(new Event("change", { bubbles: true }));
        }
        close(root, true);
    };
    /** @param {ChoiceRoot} root @param {string} key */
    var move = function (root, key) {
        // First arrow only opens (highlighting the selected option); open() re-filters and
        // resets the highlight, so calling it on every key pinned the cursor to one row.
        if (root.dataset.open !== "true") {
            open(root);
            if (key === "ArrowDown" || key === "ArrowUp") return;
        }
        var list = visible(root);
        if (!list.length) return;
        var current = list.findIndex(function (option) {
                return option.dataset.focused === "true";
            }),
            index = current < 0 ? 0 : current;
        if (key === "Home") index = 0;
        else if (key === "End") index = list.length - 1;
        else
            index =
                (index + (key === "ArrowDown" ? 1 : -1) + list.length) %
                list.length;
        active(root, list[index]);
    };
    // Select mode: a printable key jumps to the next option whose label starts with it.
    /** @param {ChoiceRoot} root @param {string} char */
    var typeahead = function (root, char) {
        var list = visible(root);
        if (!list.length) return;
        if (root.dataset.open !== "true") open(root);
        var current = list.findIndex(function (option) {
            return option.dataset.focused === "true";
        });
        char = char.toLocaleLowerCase();
        for (var step = 1; step <= list.length; step++) {
            var option = list[(current + step) % list.length],
                label = option.querySelector('[data-slot="label"]') || option;
            if ((label.textContent || "").trim().toLocaleLowerCase().indexOf(char) === 0) {
                active(root, option);
                return;
            }
        }
    };
    /** @param {ChoiceRoot} root */
    var shownPopover = function (root) {
        var popover = root.querySelector("[data-choice-popover]");
        try {
            return !!popover && popover.matches(":popover-open");
        } catch (err) {
            return false;
        }
    };
    /** @param {ParentNode|EventTarget|null} [scope] */
    var init = function (scope) {
        roots(scope).forEach(function (root) {
            // A list the visitor has open was kept as it is by the morph of the area around it; markup
            // that merely says `data-open` is closed as before.
            if (root.dataset.open === "true" && shownPopover(root)) return;
            // Plain select for a reader without scripts. Parsed with scripting off, a live field here would post its untouched value over the hidden one.
            Array.prototype.forEach.call(root.querySelectorAll(":scope > noscript"), function (/** @type {Element} */ plain) {
                plain.remove();
            });
            expanded(root, false);
            var selected = options(root).find(function (option) {
                return option.dataset.selected === "true";
            });
            if (!selected) return;
            selected.setAttribute("aria-selected", "true");
            /** @type {HTMLInputElement|null} */ var input =
                root.querySelector("[data-choice-key]") &&
                root.querySelector('[data-choice-input]:not([type="hidden"])');
            if (input) {
                var labelSlot = selected.querySelector('[data-slot="label"]');
                input.value = (
                    (labelSlot ? labelSlot.textContent : selected.textContent) || ""
                ).trim();
            }
        });
    };

    K.core = {
        at: at, closest: closest, roots: roots, disabled: disabled, options: options, keyInput: keyInput, expanded: expanded, active: active,
        filter: filter, open: open, close: close, select: select, move: move, typeahead: typeahead, init: init,
    };
})(window, document);
