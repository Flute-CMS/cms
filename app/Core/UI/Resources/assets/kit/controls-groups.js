// @ts-check
(function (window) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.groups) return;
    var closest = core.closest,
        enabled = core.enabled,
        all = core.all,
        scopes = core.scopes,
        replaceInputs = core.replaceInputs;

    /** @param {Element} button @param {boolean} selected */
    var setPressed = function (button, selected) {
        button.setAttribute("aria-pressed", String(selected));
        /** @type {HTMLElement} */ (button).dataset.selected = String(selected);
    };
    // Value carriers sit *after* their host, never inside it: the vendor rounds a toggle group's
    // edges via .toggle-button:first-child/:last-child, which any extra child would displace.
    /** @param {Element|null} node @param {string} attribute */
    var carrier = function (node, attribute) {
        var next = node && node.nextElementSibling;
        return next && next.hasAttribute(attribute) ? next : null;
    };
    /** @param {HTMLElement} group */
    var syncToggleGroup = function (group) {
        var buttons = /** @type {HTMLButtonElement[]} */ (all(group, "[data-ui-toggle]")),
            disabled = group.dataset.disabled === "true",
            multiple = group.dataset.selectionMode === "multiple";
        if (disabled)
            buttons.forEach(function (button) {
                button.disabled = true;
            });
        replaceInputs(
            carrier(group, "data-toggle-group-values"),
            group.dataset.name,
            buttons
                .filter(function (button) {
                    return !button.disabled && button.getAttribute("aria-pressed") === "true";
                })
                .map(function (button) {
                    return button.dataset.value || "1";
                }),
            multiple,
        );
    };
    /** @param {HTMLElement} group */
    var syncTagGroup = function (group) {
        var tags = all(group, "[data-ui-tag]"),
            disabled = group.dataset.disabled === "true",
            multiple = group.dataset.selectionMode === "multiple";
        tags.forEach(function (tag) {
            var selected = tag.dataset.selected === "true";
            tag.querySelectorAll("button").forEach(function (button) {
                if (disabled) button.disabled = true;
            });
            var select = tag.querySelector("[data-tag-select]");
            if (select) select.setAttribute("aria-pressed", String(selected));
        });
        replaceInputs(
            group.querySelector("[data-tag-group-values]"),
            group.dataset.name,
            tags
                .filter(function (tag) {
                    return tag.dataset.selected === "true" && tag.dataset.disabled !== "true";
                })
                .map(function (tag) {
                    return tag.dataset.value || "";
                }),
            multiple,
        );
    };
    /** @param {HTMLButtonElement} button */
    var selectToggle = function (button) {
        if (button.disabled) return;
        var group = closest(button, "[data-ui-toggle-group]"),
            selected = button.getAttribute("aria-pressed") !== "true";
        if (group && group.dataset.disabled === "true") return;
        if (!group) {
            setPressed(button, selected);
            var input = /** @type {HTMLInputElement|null} */ (carrier(button, "data-toggle-value"));
            if (input) input.value = selected ? button.dataset.value || "1" : "";
            return;
        }
        var buttons = enabled(group, "[data-ui-toggle]"),
            multiple = group.dataset.selectionMode === "multiple";
        if (!multiple)
            buttons.forEach(function (item) {
                setPressed(item, item === button);
            });
        else if (
            selected ||
            group.dataset.required !== "true" ||
            buttons.some(function (item) {
                return item !== button && item.getAttribute("aria-pressed") === "true";
            })
        )
            setPressed(button, selected);
        syncToggleGroup(group);
    };
    /** @param {HTMLElement} tag */
    var selectTag = function (tag) {
        var group = closest(tag, "[data-ui-tag-group]");
        if (!group || group.dataset.disabled === "true" || tag.dataset.disabled === "true") return;
        var tags = enabled(group, "[data-ui-tag]"),
            multiple = group.dataset.selectionMode === "multiple",
            selected = tag.dataset.selected !== "true";
        if (!multiple)
            tags.forEach(function (item) {
                item.dataset.selected = String(item === tag);
                var button = item.querySelector("[data-tag-select]");
                if (button) button.setAttribute("aria-pressed", String(item === tag));
            });
        else if (
            selected ||
            group.dataset.required !== "true" ||
            tags.some(function (item) {
                return item !== tag && item.dataset.selected === "true";
            })
        ) {
            tag.dataset.selected = String(selected);
            var select = tag.querySelector("[data-tag-select]");
            if (select) select.setAttribute("aria-pressed", String(selected));
        }
        syncTagGroup(group);
    };

    K.groups = {
        init: function (root) {
            scopes(root, "[data-ui-toggle-group]").forEach(syncToggleGroup);
            scopes(root, "[data-ui-tag-group]").forEach(syncTagGroup);
        },
        removeClick: function (event) {
            var remove = /** @type {HTMLButtonElement|null} */ (closest(event.target, "[data-tag-remove]"));
            if (!remove || remove.disabled) return false;
            var removed = closest(remove, "[data-ui-tag]"),
                group = removed && closest(removed, "[data-ui-tag-group]");
            if (!removed || (group && group.dataset.disabled === "true")) return true;
            if (
                group &&
                group.dataset.required === "true" &&
                removed.dataset.selected === "true" &&
                !enabled(group, "[data-ui-tag]").some(function (tag) {
                    return tag !== removed && tag.dataset.disabled !== "true" && tag.dataset.selected === "true";
                })
            )
                return true;
            removed.remove();
            if (group) syncTagGroup(group);
            return true;
        },
        click: function (event) {
            var tagButton = closest(event.target, "[data-tag-select]");
            if (tagButton) {
                var tag = closest(tagButton, "[data-ui-tag]");
                if (tag) selectTag(tag);
                return true;
            }
            var toggle = closest(event.target, "[data-ui-toggle]");
            if (!toggle) return false;
            selectToggle(/** @type {HTMLButtonElement} */ (toggle));
            return true;
        },
        keydown: function (event) {
            var toggle = closest(event.target, "[data-ui-toggle]"),
                group = toggle && closest(toggle, "[data-ui-toggle-group]");
            if (!toggle || !group) return false;
            var toggles = enabled(group, "[data-ui-toggle]"),
                index = toggles.indexOf(toggle),
                vertical = group.classList.contains("toggle-button-group--vertical");
            if (event.key === "Home") index = 0;
            else if (event.key === "End") index = toggles.length - 1;
            else if (event.key === (vertical ? "ArrowDown" : "ArrowRight")) index = (index + 1) % toggles.length;
            else if (event.key === (vertical ? "ArrowUp" : "ArrowLeft"))
                index = (index - 1 + toggles.length) % toggles.length;
            else if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                selectToggle(/** @type {HTMLButtonElement} */ (toggle));
                return true;
            } else index = -1;
            if (index >= 0) {
                event.preventDefault();
                toggles.forEach(function (item, i) {
                    item.tabIndex = i === index ? 0 : -1;
                });
                toggles[index].focus();
            }
            return true;
        },
        selectToggle: selectToggle,
        selectTag: selectTag,
    };
})(window);
