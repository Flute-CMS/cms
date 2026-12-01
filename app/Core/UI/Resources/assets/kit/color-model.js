// @ts-check
(function (window) {
    "use strict";
    /** @type {FluteKitColorParts} */
    var K = (window.__fluteUiKitColor = window.__fluteUiKitColor || {});
    if (K.model) return;

    /** @param {EventTarget|null|undefined} target @param {string} selector @returns {FluteKitAnchored|null} */
    var closest = function (target, selector) {
        var node = /** @type {Element|null|undefined} */ (target);
        return node && node.closest ? /** @type {FluteKitAnchored|null} */ (node.closest(selector)) : null;
    };
    /** @param {ParentNode} root @param {string} selector @returns {HTMLElement[]} */
    var all = function (root, selector) {
        return Array.prototype.slice.call(root.querySelectorAll(selector));
    };
    /** @param {ParentNode} root @param {string} selector */
    var one = function (root, selector) {
        return /** @type {HTMLElement|null} */ (root.querySelector(selector));
    };
    /** @param {unknown} v @param {number} min @param {number} max */
    var clamp = function (v, min, max) {
        var n = Number(v);
        return Math.min(max, Math.max(min, Number.isFinite(n) ? n : min));
    };
    /** @param {unknown} v @returns {string|null} */
    var hex = function (v) {
        var m = String(v || "")
            .trim()
            .match(/^#?([\da-f]{3}|[\da-f]{6})$/i);
        if (!m) return null;
        var d = m[1].toLowerCase();
        return "#" + (d.length === 3 ? d.replace(/./g, "$&$&") : d);
    };
    /** @param {unknown} hue @param {unknown} saturation @param {unknown} lightness */
    var hslHex = function (hue, saturation, lightness) {
        var h = clamp(hue, 0, 360) % 360,
            s = clamp(saturation, 0, 100) / 100,
            l = clamp(lightness, 0, 100) / 100,
            a = s * Math.min(l, 1 - l),
            c = function (/** @type {number} */ n) {
                var k = (n + h / 30) % 12;
                return l - a * Math.max(-1, Math.min(k - 3, 9 - k, 1));
            };
        return (
            "#" +
            [c(0), c(8), c(4)]
                .map(function (v) {
                    return Math.round(v * 255)
                        .toString(16)
                        .padStart(2, "0");
                })
                .join("")
        );
    };
    /** @param {string} v @returns {[number, number, number]} */
    var hexHsl = function (v) {
        var n = parseInt(v.slice(1), 16),
            r = (n >> 16) / 255,
            g = ((n >> 8) & 255) / 255,
            b = (n & 255) / 255,
            max = Math.max(r, g, b),
            min = Math.min(r, g, b),
            d = max - min,
            l = (max + min) / 2,
            h = 0;
        if (d) {
            h = max === r ? ((g - b) / d) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
            h = (h * 60 + 360) % 360;
        }
        return [h, d ? (d / (1 - Math.abs(2 * l - 1))) * 100 : 0, l * 100];
    };
    /** @param {number|string} hue */
    var areaBackground = function (hue) {
        return (
            "linear-gradient(to top,#000,transparent),linear-gradient(to right,#fff,transparent),hsl(" +
            hue +
            " 100% 50%)"
        );
    };
    /** @param {Element} input */
    var emit = function (input) {
        input.dispatchEvent(new Event("input", { bubbles: true }));
    };
    /** @param {FluteKitAnchored} r @returns {FluteKitAnchored} */
    var owner = function (r) {
        return closest(r, "[data-ui-color-picker]") || closest(r, "[data-ui-color-field]") || r;
    };
    /** @param {ParentNode} scope @param {string} v */
    var paintInputs = function (scope, v) {
        all(scope, "[data-color-native], [data-color-text]").forEach(function (input) {
            /** @type {HTMLInputElement} */ (input).value = v;
        });
        all(scope, "[data-color-preview]").forEach(function (swatch) {
            swatch.style.setProperty("--color-swatch-current", v);
        });
    };
    /** @param {FluteKitAnchored} r @param {string} v @param {boolean} [notify] */
    var paintColor = function (r, v, notify) {
        paintInputs(r, v);
        all(r, "[data-color-hex]").forEach(function (label) {
            label.textContent = String(v).toUpperCase();
        });
        // Portaled popover still belongs to this root.
        var pop = r._popoverEl;
        if (pop) paintInputs(pop, v);
        var trigger = r.querySelector("[data-color-picker-trigger]");
        if (trigger) trigger.setAttribute("aria-label", (r.dataset.label || "Color") + ": " + v);
        if (notify) {
            var input =
                r.querySelector("[data-color-native][name]") ||
                r.querySelector("[data-color-native]") ||
                (pop && (pop.querySelector("[data-color-native][name]") || pop.querySelector("[data-color-native]")));
            if (input) emit(input);
        }
    };
    /** @param {FluteKitAnchored} r @param {unknown} value @param {boolean} [notify] */
    var setColor = function (r, value, notify) {
        var v = hex(value);
        if (!v) return false;
        var color = v,
            hsl = hexHsl(v);
        r.dataset.value = v;
        r.dataset.hue = String(hsl[0]);
        r.dataset.saturation = String(hsl[1]);
        r.dataset.lightness = String(hsl[2]);
        // Include portaled popover descendants (area/slider leave the root on open).
        /** @type {ParentNode[]} */
        var scopes = [r];
        if (r._popoverEl) scopes.push(r._popoverEl);
        scopes.forEach(function (scope) {
            all(scope, "[data-ui-color-area]").forEach(function (a) {
                a.dataset.hue = String(hsl[0]);
                a.dataset.saturation = String(Math.round(hsl[1]));
                a.dataset.lightness = String(Math.round(hsl[2]));
                a.style.setProperty("--color-area-background", areaBackground(hsl[0]));
                a.style.setProperty("--color-area-thumb-color", color);
                a.setAttribute("aria-valuenow", String(Math.round(hsl[1])));
                a.setAttribute(
                    "aria-valuetext",
                    "Saturation " + Math.round(hsl[1]) + "%, lightness " + Math.round(hsl[2]) + "%",
                );
                var t = one(a, ".color-area__thumb");
                if (t) {
                    t.style.left = hsl[1] + "%";
                    t.style.top = 100 - hsl[2] + "%";
                }
            });
            all(scope, "[data-ui-color-slider]").forEach(function (s) {
                s.dataset.value = String(Math.round(hsl[0]));
                s.dataset.hue = String(hsl[0]);
                s.setAttribute("aria-valuenow", String(Math.round(hsl[0])));
                var output = s.querySelector("output"),
                    t = one(s, "[data-slider-thumb]");
                if (output) output.value = String(Math.round(hsl[0]));
                if (t) {
                    t.style.left = hsl[0] / 3.6 + "%";
                    t.style.top = "50%";
                    t.style.translate = "-50% -50%";
                }
            });
        });
        paintColor(r, v, notify);
        return true;
    };
    /** @param {FluteKitAnchored} r @param {boolean} [notify] */
    var syncColor = function (r, notify) {
        var o = owner(r),
            value = hslHex(
                r.dataset.hue || o.dataset.hue || 0,
                r.dataset.saturation || o.dataset.saturation || 100,
                r.dataset.lightness || o.dataset.lightness || 50,
            );
        if (o === r) paintColor(r, value, notify);
        else setColor(o, value, notify);
    };
    /** @param {FluteKitAnchored} r @param {unknown} saturation @param {unknown} lightness @param {boolean} [notify] */
    var setArea = function (r, saturation, lightness, notify) {
        var s = clamp(Math.round(Number(saturation)), 0, 100),
            l = clamp(Math.round(Number(lightness)), 0, 100);
        r.dataset.hue = String(clamp(r.dataset.hue || 0, 0, 360));
        r.dataset.saturation = String(s);
        r.dataset.lightness = String(l);
        r.setAttribute("aria-valuenow", String(s));
        r.setAttribute("aria-valuetext", "Saturation " + s + "%, lightness " + l + "%");
        var t = one(r, ".color-area__thumb");
        if (t) {
            t.style.left = s + "%";
            t.style.top = 100 - l + "%";
        }
        syncColor(r, notify);
    };
    // Vendor slider geometry is centre-keyed with 12px track borders for the thumb overhang: translate inline, as upstream React Aria does.
    /** @param {FluteKitAnchored} r @param {unknown} value @param {boolean} [notify] */
    var setSlider = function (r, value, notify) {
        var min = Number(r.dataset.min || 0),
            max = Number(r.dataset.max || 360),
            step = Math.max(Number(r.dataset.step || 1), Number.EPSILON),
            v = clamp(Math.round((Number(value) - min) / step) * step + min, min, max),
            hue = r.hasAttribute("data-ui-color-slider") && (r.dataset.channel || "hue") === "hue";
        if (r.hasAttribute("data-ui-color-slider") && max === 360) v = Math.min(v, 359.999);
        r.dataset.value = String(v);
        if (hue) {
            r.dataset.hue = String(v);
            all(owner(r), "[data-ui-color-area]").forEach(function (a) {
                a.dataset.hue = String(v);
                a.style.setProperty("--color-area-background", areaBackground(v));
            });
        }
        r.setAttribute("aria-valuenow", String(v));
        var ratio = max === min ? 0 : (v - min) / (max - min),
            vertical = r.dataset.orientation === "vertical",
            thumb = one(r, "[data-slider-thumb]"),
            fill = one(r, "[data-slider-fill]"),
            track = one(r, "[data-slider-track]");
        if (thumb) {
            thumb.style.left = vertical ? "50%" : ratio * 100 + "%";
            thumb.style.top = vertical ? (1 - ratio) * 100 + "%" : "50%";
            thumb.style.translate = "-50% -50%";
        }
        if (fill) {
            fill.style.width = vertical ? "100%" : ratio * 100 + "%";
            fill.style.height = vertical ? ratio * 100 + "%" : "100%";
            if (vertical) fill.style.bottom = "0";
        }
        if (track && !r.hasAttribute("data-ui-color-slider")) {
            track.dataset.fillStart = String(ratio > 0);
            track.dataset.fillEnd = String(ratio >= 1);
        }
        var output = r.querySelector("output"),
            input = /** @type {HTMLInputElement|null} */ (r.querySelector("[data-slider-value]"));
        if (output) output.value = String(v);
        if (input) {
            input.value = String(v);
            if (notify) emit(input);
        }
        if (hue) syncColor(r, notify);
    };
    /** @param {ParentNode} r */
    var syncSwatches = function (r) {
        all(r, "[data-color-swatch-item]").forEach(function (item) {
            var radio = /** @type {HTMLInputElement|null} */ (item.querySelector('input[type="radio"]'));
            item.dataset.selected = String(!!(radio && radio.checked));
        });
    };

    K.model = {
        closest: closest,
        all: all,
        one: one,
        clamp: clamp,
        hex: hex,
        owner: owner,
        setColor: setColor,
        setArea: setArea,
        setSlider: setSlider,
        syncSwatches: syncSwatches,
    };
})(window);
