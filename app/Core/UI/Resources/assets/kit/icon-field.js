// @ts-check
// <x-icon-field>: the button opens the shared icon picker and keeps its choice in the hidden input.
(function (window, document) {
    "use strict";
    if (/** @type {any} */ (window).__fluteIconField) return;
    /** @type {any} */ (window).__fluteIconField = true;

    document.addEventListener("click", function (event) {
        var button = event.target instanceof Element ? event.target.closest("[data-icon-field-open]") : null;
        var field = button && button.closest("[data-icon-field]");
        var input = field && field.querySelector("[data-icon-field-value]");
        var preview = field && field.querySelector("[data-icon-field-preview]");
        var picker = window.FluteIconPicker;
        if (!field || !(input instanceof HTMLInputElement) || !preview || !picker) return;
        var packs = [];
        try {
            packs = JSON.parse(field.getAttribute("data-icon-packs") || "[]");
        } catch (_) {
            packs = [];
        }
        var value = input, glyph = preview;
        picker.pick({ current: value.value, packs: packs, host: "site-chrome" }).then(function (icon) {
            if (!icon) return;
            value.value = icon.path;
            glyph.replaceChildren();
            var svg = icon.path ? new DOMParser().parseFromString(icon.svg || "", "image/svg+xml").documentElement : null;
            if (svg && svg.nodeName.toLowerCase() === "svg") glyph.appendChild(document.importNode(svg, true));
            value.dispatchEvent(new Event("change", { bubbles: true }));
        });
    });
})(window, document);
