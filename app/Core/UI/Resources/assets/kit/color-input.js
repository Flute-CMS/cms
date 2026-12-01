// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitColor,
        model = K && K.model;
    if (!K || !model || K.input) return;
    K.input = true;
    var closest = model.closest,
        all = model.all,
        setColor = model.setColor,
        setArea = model.setArea,
        setSlider = model.setSlider,
        FIELD = "[data-ui-color-field], [data-ui-color-picker], [data-ui-color-input-group]",
        TRACKED = "[data-ui-color-area], [data-ui-color-slider], [data-ui-slider]";

    /** @param {HTMLElement} r */
    var locked = function (r) {
        return r.dataset.readonly === "true" || r.dataset.disabled === "true";
    };
    /** @param {Event} e */
    var syncRange = function (e) {
        var slider = closest(e.target, "[data-ui-slider]"),
            input = /** @type {HTMLInputElement} */ (e.target);
        if (!slider || !input.matches("[data-slider-value]")) return;
        slider.dataset.value = input.value;
        setSlider(slider, input.value, false);
    };
    document.addEventListener("change", function (e) {
        var input = /** @type {HTMLInputElement} */ (e.target),
            r = closest(input, FIELD);
        if (r && input.matches("[data-color-text], [data-color-native]")) {
            var o = model.owner(r);
            if (locked(o) || !setColor(o, input.value, false)) setColor(o, o.dataset.value, false);
        }
        syncRange(e);
        var s = closest(input, "[data-ui-color-swatch-picker]");
        if (s && input.matches('input[type="radio"]')) {
            model.syncSwatches(s);
            setColor(model.owner(s), input.value, true);
        }
    });
    document.addEventListener("input", syncRange);

    /** @param {HTMLElement} root */
    var resetControl = function (root) {
        var native = /** @type {HTMLInputElement|null} */ (root.querySelector("[data-color-native]")),
            range = /** @type {HTMLInputElement|null} */ (root.querySelector("[data-slider-value]"));
        if (native) {
            setColor(root, native.value, false);
            return;
        }
        if (range) {
            setSlider(root, range.value, false);
            return;
        }
        if (root.hasAttribute("data-ui-color-area"))
            setArea(
                root,
                root.dataset.initialSaturation || root.dataset.saturation || 100,
                root.dataset.initialLightness || root.dataset.lightness || 50,
                false,
            );
        if (root.hasAttribute("data-ui-color-slider"))
            setSlider(root, root.dataset.initialValue || root.dataset.value || 0, false);
    };
    document.addEventListener("reset", function (e) {
        window.setTimeout(function () {
            var scope = /** @type {Element} */ (e.target);
            if (!scope.querySelectorAll) return;
            all(scope, "[data-ui-slider], " + FIELD + ", [data-ui-color-area], [data-ui-color-slider]").forEach(
                resetControl,
            );
            all(scope, "[data-ui-color-swatch-picker]").forEach(model.syncSwatches);
        }, 0);
    });
    document.addEventListener("keydown", function (e) {
        var r = closest(e.target, TRACKED);
        if (!r || locked(r)) return;
        var area = r.hasAttribute("data-ui-color-area"),
            s = Number(r.dataset.saturation),
            l = Number(r.dataset.lightness),
            v = Number(area ? s : r.dataset.value),
            step = Number(r.dataset.step || 1);
        if (area && (e.key === "ArrowUp" || e.key === "ArrowDown")) {
            e.preventDefault();
            setArea(r, s, l + (e.key === "ArrowUp" ? step : -step), true);
            return;
        }
        if (e.key === "Home") v = Number(r.dataset.min || 0);
        else if (e.key === "End") v = Number(r.dataset.max || (area ? 100 : 360));
        else if (e.key === "ArrowRight" || e.key === "ArrowUp") v += step;
        else if (e.key === "ArrowLeft" || e.key === "ArrowDown") v -= step;
        else return;
        e.preventDefault();
        area ? setArea(r, v, l, true) : setSlider(r, v, true);
    });

    /** @type {{ root: HTMLElement, id: number, from: string }|null} */
    var drag = null;
    /** @param {HTMLElement} r */
    var valueInput = function (r) {
        return /** @type {HTMLInputElement|null} */ (model.one(r, "input[data-slider-value], input"));
    };
    /** @param {PointerEvent} e @param {HTMLElement} r */
    var apply = function (e, r) {
        if (r.hasAttribute("data-ui-color-area")) {
            var a = r.getBoundingClientRect();
            setArea(r, ((e.clientX - a.left) / a.width) * 100, (1 - (e.clientY - a.top) / a.height) * 100, true);
            return;
        }
        var rect = (r.querySelector("[data-slider-track]") || r).getBoundingClientRect(),
            min = Number(r.dataset.min || 0),
            ratio = model.clamp(
                r.dataset.orientation === "vertical"
                    ? 1 - (e.clientY - rect.top) / rect.height
                    : (e.clientX - rect.left) / rect.width,
                0,
                1,
            );
        setSlider(r, min + ratio * (Number(r.dataset.max || 360) - min), true);
    };
    document.addEventListener("pointerdown", function (e) {
        var r = closest(e.target, TRACKED);
        if (!r || locked(r) || drag) return;
        var start = valueInput(r);
        drag = { root: r, id: e.pointerId, from: start ? start.value : "" };
        var t = model.one(r, "[data-slider-thumb], .color-area__thumb");
        if (t) t.dataset.dragging = "true";
        r.setPointerCapture && r.setPointerCapture(e.pointerId);
        apply(e, r);
    });
    document.addEventListener("pointermove", function (e) {
        if (drag && drag.id === e.pointerId) apply(e, drag.root);
    });
    /** @param {PointerEvent} e */
    var end = function (e) {
        if (!drag || drag.id !== e.pointerId) return;
        var root = drag.root,
            from = drag.from,
            input = valueInput(root),
            t = model.one(root, "[data-slider-thumb], .color-area__thumb");
        if (t) delete t.dataset.dragging;
        root.releasePointerCapture &&
            root.hasPointerCapture &&
            root.hasPointerCapture(e.pointerId) &&
            root.releasePointerCapture(e.pointerId);
        drag = null;
        // A native range commits with "change" on release; the custom drag has to say it too.
        if (input && input.value !== from) input.dispatchEvent(new Event("change", { bubbles: true }));
    };
    document.addEventListener("pointerup", end);
    document.addEventListener("pointercancel", end);
})(window, document);
