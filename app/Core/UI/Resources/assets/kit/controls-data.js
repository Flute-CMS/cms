// @ts-check
(function (window, document) {
    "use strict";
    const K = window.__fluteUiKitControls,
        core = K && K.core;
    if (!K || !core || K.data) return;
    var closest = core.closest,
        one = core.one,
        all = core.all;

    var locale = function () {
        return document.documentElement.lang || undefined;
    };

    /** @type {[number, Intl.RelativeTimeFormatUnit, number][]} */
    var STEPS = [
        [3600, "minute", 60],
        [86400, "hour", 3600],
        [2592000, "day", 86400],
        [31536000, "month", 2592000],
        [Infinity, "year", 31536000],
    ];

    /** @param {number} seconds signed distance from now */
    var relative = function (seconds) {
        var format = new Intl.RelativeTimeFormat(locale(), { numeric: "auto" }),
            distance = Math.abs(seconds);
        // Under 45 s the server's "just now" stays: Intl has only "now", and two fresh posts would read differently.
        if (distance < 45) return "";
        for (var i = 0; i < STEPS.length; i++) {
            if (distance >= STEPS[i][0]) continue;
            if (STEPS[i][1] !== "day") return format.format(Math.round(seconds / STEPS[i][2]), STEPS[i][1]);
            // Days count calendar midnights: 38 h ahead at 5 am is tomorrow, not "the day after tomorrow".
            var then = new Date(Date.now() + seconds * 1000),
                today = new Date();
            then.setHours(0, 0, 0, 0);
            today.setHours(0, 0, 0, 0);
            return format.format(Math.round((then.getTime() - today.getTime()) / 86400000), "day");
        }
        return "";
    };

    /** The two leading parts, as the server prints them: "2 d 4 h". @param {number} seconds */
    var short = function (seconds) {
        var minutes = Math.max(1, Math.floor(seconds / 60)),
            parts = [
                { unit: "day", count: Math.floor(minutes / 1440) },
                { unit: "hour", count: Math.floor((minutes % 1440) / 60) },
                { unit: "minute", count: minutes % 60 },
            ];
        while (parts.length > 1 && parts[0].count === 0) parts.shift();
        return parts
            .slice(0, 2)
            .filter(function (part) {
                return part.count > 0;
            })
            .map(function (part) {
                return new Intl.NumberFormat(locale(), {
                    style: "unit",
                    unit: part.unit,
                    unitDisplay: "narrow",
                }).format(part.count);
            })
            .join(" ");
    };

    /** @param {ParentNode|null} [root] */
    var refreshTimes = function (root) {
        core.scopes(root, "time[data-relative-time]").forEach(function (node) {
            var at = Date.parse(node.getAttribute("datetime") || "");
            if (Number.isNaN(at)) return;
            var seconds = (at - Date.now()) / 1000;
            // An engine without these Intl formats keeps the text the server printed.
            try {
                var mode = node.dataset.relativeTime;
                var text =
                    mode === "elapsed"
                        ? short(Math.max(60, -seconds))
                        : mode !== "remaining"
                        ? relative(seconds)
                        : seconds > 0
                          ? (node.dataset.left || ":time").replace(":time", short(seconds))
                          : node.dataset.expired || "";
                if (text && node.textContent !== text) node.textContent = text;
                if (!node.dataset.timeTitled && !node.hasAttribute("data-tooltip")) {
                    node.dataset.timeTitled = "true";
                    node.title = new Date(at).toLocaleString(locale(), { dateStyle: "long", timeStyle: "short" });
                }
            } catch (error) {
                node.removeAttribute("data-relative-time");
            }
        });
    };

    /** @param {HTMLElement} button */
    var copy = function (button) {
        var done = function () {
            var status = one(button, ".copy-value__status");
            button.dataset.copied = "true";
            if (status) status.textContent = button.dataset.copiedLabel || "";
            window.setTimeout(function () {
                delete button.dataset.copied;
                if (status) status.textContent = "";
            }, 1600);
        };
        // Outside a secure context, or when the clipboard API refuses, select the text and copy the selection.
        // A button that does not show its value copies it from a hidden field, kept beside it: outside an open modal
        // dialog the page is inert and the field could not be selected.
        var fallback = function () {
            var text = one(button, ".copy-value__text"),
                selection = window.getSelection();
            if (!selection) return;
            var field = null;
            if (text) {
                selection.removeAllRanges();
                var range = document.createRange();
                range.selectNodeContents(text);
                selection.addRange(range);
            } else {
                field = document.createElement("textarea");
                field.value = button.dataset.copyValue || "";
                field.setAttribute("readonly", "");
                field.style.cssText = "position:fixed;top:0;left:0;opacity:0";
                button.insertAdjacentElement("afterend", field);
                field.select();
            }
            var copied = document.execCommand("copy");
            if (field) {
                field.remove();
                button.focus();
            }
            if (copied) done();
        };
        if (navigator.clipboard && window.isSecureContext)
            navigator.clipboard.writeText(button.dataset.copyValue || "").then(done, fallback);
        else fallback();
    };

    /** @type {Record<string, number>} */
    var UNITS = { minutes: 60, hours: 3600, days: 86400, weeks: 604800, months: 2592000 };

    /** @param {HTMLElement} root */
    var syncDuration = function (root) {
        var amount = /** @type {HTMLInputElement|null} */ (one(root, "[data-duration-amount]")),
            unit = /** @type {HTMLSelectElement|null} */ (one(root, "[data-duration-unit]")),
            value = /** @type {HTMLInputElement|null} */ (one(root, "[data-duration-value]"));
        if (!amount || !unit || !value) return;
        var forever = unit.value === "forever",
            count = Math.floor(Number(amount.value)),
            seconds = forever || !(count > 0) ? 0 : count * (UNITS[unit.value] || 0),
            max = Number(root.dataset.maxSeconds) || 0,
            over = !forever && max > 0 && seconds > max,
            message = over ? root.dataset.maxMessage || "" : "",
            error = one(root, "[data-slot='field-error']");
        if (!unit.disabled) amount.disabled = forever;
        value.disabled = unit.disabled;
        value.value = forever ? "0" : seconds > 0 ? String(seconds) : "";
        // Only an error this script raised is cleared here; one printed by the server stays.
        if (over || root.dataset.durationOver) {
            amount.setCustomValidity(message);
            if (over) {
                root.dataset.invalid = root.dataset.durationOver = "true";
                amount.setAttribute("aria-invalid", "true");
            } else {
                delete root.dataset.invalid;
                delete root.dataset.durationOver;
                amount.removeAttribute("aria-invalid");
            }
            if (error) {
                error.textContent = message;
                if (over) {
                    error.dataset.visible = "true";
                    error.hidden = false;
                }
                else delete error.dataset.visible;
            }
        }
        var matched = false,
            typed = root.dataset.durationTyped === "true";
        all(root, "[data-duration-preset]").forEach(function (preset) {
            var selected = !typed && (forever ? preset.dataset.unit === "forever" : Number(preset.dataset.durationPreset) === seconds && seconds > 0);
            matched = matched || selected;
            preset.dataset.selected = String(selected);
            preset.setAttribute("aria-pressed", String(selected));
        });
        // The amount and unit are asked only for a term the presets do not have.
        var custom = one(root, "[data-duration-custom]"),
            group = /** @type {HTMLElement|null} */ (one(root, "[data-duration-group]"));
        if (custom && group) {
            var open = typed || !matched;
            custom.dataset.selected = String(open);
            custom.setAttribute("aria-pressed", String(open));
            group.hidden = !open;
        }
    };

    /** @param {Event} event */
    var durationInput = function (event) {
        var root = closest(event.target, "[data-duration-field]");
        if (root) syncDuration(root);
    };
    document.addEventListener("input", durationInput);
    document.addEventListener("change", durationInput);

    window.setInterval(function () {
        if (!document.hidden) refreshTimes(document);
    }, 30000);
    document.addEventListener("visibilitychange", function () {
        if (!document.hidden) refreshTimes(document);
    });

    K.data = {
        init: function (root) {
            refreshTimes(root);
            core.scopes(root, "[data-duration-field]").forEach(function (field) {
                var presets = one(field, "[data-duration-presets]");
                if (presets) presets.hidden = false;
                syncDuration(field);
            });
        },
        click: function (event) {
            var button = closest(event.target, "[data-copy-value]");
            if (button) {
                copy(button);
                return true;
            }
            var custom = closest(event.target, "[data-duration-custom]"),
                customRoot = /** @type {HTMLElement|null} */ (custom && custom.closest("[data-duration-field]"));
            if (customRoot) {
                customRoot.dataset.durationTyped = "true";
                syncDuration(customRoot);
                var typed = /** @type {HTMLInputElement|null} */ (one(customRoot, "[data-duration-amount]"));
                if (typed && !typed.disabled) typed.focus();
                return true;
            }
            var preset = closest(event.target, "[data-duration-preset]"),
                root = /** @type {HTMLElement|null} */ (preset && preset.closest("[data-duration-field]"));
            if (!preset || !root) return false;
            delete root.dataset.durationTyped;
            var amount = /** @type {HTMLInputElement|null} */ (one(/** @type {HTMLElement} */ (root), "[data-duration-amount]")),
                unit = /** @type {HTMLSelectElement|null} */ (one(/** @type {HTMLElement} */ (root), "[data-duration-unit]"));
            if (amount && unit) {
                unit.value = preset.dataset.unit || unit.value;
                if (unit.value !== "forever") amount.value = preset.dataset.amount || "";
                // A host that draws its own select over the native one follows the native "change".
                unit.dispatchEvent(new Event("change", { bubbles: true }));
            }
            return true;
        },
    };
})(window, document);
