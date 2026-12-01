// @ts-check
// Entrypoint: color-model.js, color-popover.js and color-input.js load before this file.
(function (window, document) {
    "use strict";
    var K = window.__fluteUiKitColor;
    if (K && K.ready) return;
    // const: the narrowing below has to hold inside init.
    const model = K && K.model;
    if (!K || !model || !K.popover || !K.input)
        throw new Error("kit/color.js: load every kit/color-*.js chunk first");
    K.ready = true;

    /** @param {ParentNode} [scope] */
    var init = function (scope) {
        var root = scope || document;
        model
            .all(root, "[data-ui-color-field], [data-ui-color-picker], [data-ui-color-input-group]")
            .forEach(function (r) {
                var native = /** @type {HTMLInputElement|null} */ (r.querySelector("[data-color-native]"));
                if (native) model.setColor(r, native.value, false);
            });
        model.all(root, "[data-ui-color-area]").forEach(function (r) {
            if (model.closest(r, "[data-ui-color-picker]")) return;
            model.setArea(r, r.dataset.saturation || 100, r.dataset.lightness || 50, false);
        });
        model.all(root, "[data-ui-color-slider], [data-ui-slider]").forEach(function (r) {
            if (r.hasAttribute("data-ui-color-slider") && model.closest(r, "[data-ui-color-picker]")) return;
            model.setSlider(r, r.dataset.value || 0, false);
        });
        model.all(root, "[data-ui-color-swatch-picker]").forEach(model.syncSwatches);
    };
    init(document);
    document.addEventListener("htmx:afterSettle", function (e) {
        init(/** @type {ParentNode} */ (e.target));
    });
    window.UIKitColor = { init: init, normalizeHex: model.hex };
})(window, document);
