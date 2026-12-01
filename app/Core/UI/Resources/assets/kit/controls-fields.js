// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.fields) return;
    var closest = core.closest,
        scopes = core.scopes;

    /** @param {HTMLElement} group */
    var syncCheckboxGroup = function (group) {
        var fieldset = /** @type {HTMLFieldSetElement} */ (group),
            boxes = /** @type {HTMLInputElement[]} */ (core.all(fieldset, 'input[type="checkbox"]')),
            enabledBoxes = boxes.filter(function (box) {
                return !box.disabled && box.name !== "";
            }),
            required = fieldset.dataset.required === "true" && !fieldset.disabled,
            valid =
                !required ||
                enabledBoxes.some(function (box) {
                    return box.checked;
                });
        boxes.forEach(function (box) {
            box.required = false;
            box.setCustomValidity("");
        });
        if (enabledBoxes.length) enabledBoxes[0].setCustomValidity(!valid ? fieldset.dataset.requiredMessage || "Select at least one option." : "");
    };
    document.addEventListener("change", function (event) {
        var group = closest(event.target, ".checkbox-group");
        if (group) syncCheckboxGroup(group);
    });

    // A heading box ticks every option of its section; it shows "some" while only part of them is ticked.
    /** @param {HTMLElement} section @param {HTMLInputElement} all */
    var syncSection = function (section, all) {
        var items = /** @type {HTMLInputElement[]} */ (core.all(section, 'input[type="checkbox"]:not([data-check-all])')).filter(function (box) {
                return !box.disabled;
            }),
            ticked = items.filter(function (box) {
                return box.checked;
            }).length,
            root = /** @type {HTMLElement|null} */ (all.closest("[data-slot='checkbox']"));
        all.checked = items.length > 0 && ticked === items.length;
        all.indeterminate = ticked > 0 && ticked < items.length;
        if (root) {
            root.dataset.selected = String(all.checked);
            root.dataset.indeterminate = String(all.indeterminate);
        }
    };
    document.addEventListener("change", function (event) {
        var box = /** @type {HTMLInputElement|null} */ (event.target instanceof HTMLInputElement ? event.target : null),
            section = box && /** @type {HTMLElement|null} */ (box.closest("[data-check-section]")),
            all = section && /** @type {HTMLInputElement|null} */ (section.querySelector("[data-check-all]"));
        if (!box || !section || !all) return;
        if (box === all) {
            var on = all.checked;
            core.all(section, 'input[type="checkbox"]:not([data-check-all])').forEach(function (item) {
                var input = /** @type {HTMLInputElement} */ (item);
                if (input.disabled || input.checked === on) return;
                input.checked = on;
                input.dispatchEvent(new Event("change", { bubbles: true }));
            });
        }
        syncSection(section, all);
    });

    // A long checklist: counts per section, a search, ticking what is shown, folded sections.
    /** @param {ParentNode} scope */
    var listItems = function (scope) {
        return /** @type {HTMLInputElement[]} */ (core.all(scope, 'input[type="checkbox"]:not([data-check-all])')).filter(function (box) {
            return !box.disabled;
        });
    };
    /** @param {HTMLElement} list */
    var syncChecklist = function (list) {
        var template = list.dataset.countTemplate || ":count / :total";
        /** @param {ParentNode} scope */
        var count = function (scope) {
            var boxes = listItems(scope),
                ticked = boxes.filter(function (box) {
                    return box.checked;
                }).length;
            return template.replace(":count", String(ticked)).replace(":total", String(boxes.length));
        };
        core.all(list, "[data-check-section]").forEach(function (section) {
            var out = section.querySelector("[data-check-count]");
            if (out) out.textContent = count(section);
        });
        var picked = list.querySelector("[data-check-picked]");
        if (picked) picked.textContent = count(list);
    };
    document.addEventListener("change", function (event) {
        var list = closest(event.target, "[data-checklist]");
        if (list) syncChecklist(list);
    });
    document.addEventListener("input", function (event) {
        var input = event.target instanceof HTMLInputElement && event.target.matches("[data-check-search]") ? event.target : null,
            list = input && /** @type {HTMLElement|null} */ (input.closest("[data-checklist]"));
        if (!input || !list) return;
        var query = input.value.trim().toLowerCase(),
            any = false;
        /** @param {Element|null} el */
        var text = function (el) {
            return ((el && el.textContent) || "").toLowerCase();
        };
        list.toggleAttribute("data-check-searching", query !== "");
        core.all(list, "[data-check-section]").forEach(function (section) {
            var all = section.querySelector("[data-check-all]"),
                headingHit = query !== "" && text(all && all.closest("label")).indexOf(query) !== -1,
                shown = false;
            listItems(section).forEach(function (box) {
                var item = box.closest("label"),
                    hit = !query || headingHit || text(item).indexOf(query) !== -1;
                if (item) item.toggleAttribute("data-check-miss", !hit);
                shown = shown || hit;
            });
            section.toggleAttribute("data-check-miss", !shown);
            any = any || shown;
        });
        listItems(list).forEach(function (box) {
            if (box.closest("[data-check-section]")) return;
            var item = box.closest("label"),
                hit = !query || text(item).indexOf(query) !== -1;
            if (item) item.toggleAttribute("data-check-miss", !hit);
            any = any || hit;
        });
        var empty = /** @type {HTMLElement|null} */ (list.querySelector("[data-check-empty]"));
        if (empty) empty.hidden = any;
    });
    // Enter in the search would submit the form the list belongs to.
    document.addEventListener("keydown", function (event) {
        if (event.key === "Enter" && event.target instanceof HTMLInputElement && event.target.matches("[data-check-search]")) event.preventDefault();
    });
    document.addEventListener("click", function (event) {
        var bulk = /** @type {HTMLElement|null} */ (closest(event.target, "[data-check-bulk]")),
            toggle = !bulk && /** @type {HTMLElement|null} */ (closest(event.target, "[data-check-toggle]"));
        if (bulk) {
            var list = closest(bulk, "[data-checklist]"),
                on = bulk.dataset.checkBulk === "all";
            if (!list) return;
            listItems(list).forEach(function (box) {
                if (box.checked === on || box.closest("[data-check-miss]")) return;
                box.checked = on;
                box.dispatchEvent(new Event("change", { bubbles: true }));
            });
        } else if (toggle) {
            var section = closest(toggle, "[data-check-section]");
            if (!section) return;
            var open = !section.hasAttribute("data-open");
            section.toggleAttribute("data-open", open);
            toggle.setAttribute("aria-expanded", String(open));
        }
    });

    // Search-field clear: delegated, so pages with a strict CSP (no inline handlers) keep it.
    document.addEventListener("click", function (event) {
        var button = /** @type {HTMLButtonElement|null} */ (
                closest(event.target, '[data-slot="search-field-clear-button"]')
            ),
            group = button && closest(button, "[data-field-group]"),
            input = group && group.querySelector("input");
        if (!input || !button || button.disabled) return;
        input.value = "";
        input.dispatchEvent(new Event("input", { bubbles: true }));
        // A typed value commits with `change` on blur; a cleared one has to say so itself.
        input.dispatchEvent(new Event("change", { bubbles: true }));
        input.focus();
    });
    document.addEventListener("input", function (event) {
        var root = closest(event.target, ".search-field"),
            field = /** @type {HTMLInputElement} */ (event.target);
        if (root) root.setAttribute("data-empty", field.value === "" ? "true" : "false");
    });

    // A field asked only while another holds a given value: [data-field-if='{"other": "value" | [values]}'].
    /** @param {HTMLFormElement} form */
    var syncConditionalFields = function (form) {
        core.all(form, "[data-field-if]").forEach(function (box) {
            /** @type {Record<string, string|string[]>} */
            var rules = {};
            try {
                rules = JSON.parse(box.getAttribute("data-field-if") || "{}");
            } catch (e) {
                return;
            }
            var data = new FormData(form);
            box.hidden = !Object.keys(rules).every(function (name) {
                return /** @type {string[]} */ ([]).concat(rules[name]).indexOf(String(data.get(name) || "")) !== -1;
            });
        });
    };
    ["change", "click"].forEach(function (type) {
        document.addEventListener(type, function (event) {
            var form = event.target instanceof Element ? event.target.closest("form") : null;
            // Deferred: kit toggles and selects write their value after the event.
            if (form && form.querySelector("[data-field-if]"))
                setTimeout(function () {
                    if (form) syncConditionalFields(form);
                }, 0);
        });
    });

    K.fields = {
        init: function (root) {
            scopes(root, ".checkbox-group").forEach(syncCheckboxGroup);
            scopes(root, "[data-check-section]").forEach(function (section) {
                var all = /** @type {HTMLInputElement|null} */ (section.querySelector("[data-check-all]"));
                if (all) syncSection(section, all);
            });
        },
    };
})(window, document);
