// @ts-check
/*
 * Rolling digit columns for `[data-odometer]`: from 0 when first in view, from the old value when a swap brings a new one
 * under the same `data-odometer="<key>"`. A visually hidden copy carries the text: aria-label on a generic element is ignored
 * by screen readers, which would then read nothing, and the columns are aria-hidden.
 */
(function () {
    "use strict";
    if (window.__fluteOdometer) return;
    window.__fluteOdometer = true;

    // 16:00 · 15.10.2026 · 15/10/26 · 2026-10-15
    var DATE_OR_TIME = /\b\d{1,2}:\d{2}\b|\b\d{1,2}[./]\d{1,2}[./]\d{2,4}\b|\b\d{4}-\d{2}-\d{2}\b/;

    /** @type {Map<string, string>} last text shown per key, so a swapped-in value rolls from it */
    var last = new Map();

    var duration = function () {
        var v = getComputedStyle(document.documentElement).getPropertyValue("--motion-duration-slower");
        return parseFloat(v) || 0;
    };

    /** @param {HTMLElement} el @param {string} text @param {string} from */
    var build = function (el, text, from) {
        var old = from.replace(/\D/g, "");
        var count = text.replace(/\D/g, "").length;
        var prev = old.length >= count ? old.slice(-count) : old.padStart(count, "0");
        var digitIndex = 0;
        el.textContent = "";
        el.classList.add("odometer");
        var spoken = document.createElement("span");
        spoken.className = "odometer__text";
        spoken.textContent = text;
        el.appendChild(spoken);
        /** @type {Array<{strip: HTMLElement, to: number}>} */
        var columns = [];
        Array.prototype.forEach.call(text, function (/** @type {string} */ ch) {
            if (!/\d/.test(ch)) {
                var plain = document.createElement("span");
                plain.setAttribute("aria-hidden", "true");
                // A host with white-space: nowrap collapses a lone space inside the flex row: "25 998" would roll as "25998".
                plain.textContent = ch === " " ? " " : ch;
                el.appendChild(plain);
                return;
            }
            var col = document.createElement("span");
            col.className = "odometer__digit";
            col.setAttribute("aria-hidden", "true");
            var strip = document.createElement("span");
            strip.className = "odometer__strip";
            strip.textContent = "0123456789";
            var start = Number(prev.charAt(digitIndex) || 0);
            strip.style.transform = "translateY(" + -start * 10 + "%)";
            col.appendChild(strip);
            el.appendChild(col);
            columns.push({ strip: strip, to: Number(ch) });
            digitIndex++;
        });
        return columns;
    };

    /** @param {HTMLElement} el */
    var run = function (el) {
        // Mid-roll the text holds the digit strips: the value is the one being rolled to.
        var text = ((el.classList.contains("odometer") ? el.dataset.odometerDone : el.textContent) || "").trim();
        if (!/\d/.test(text) || el.dataset.odometerDone === text) return;
        // A date or a clock is not a count, and a number with a word ("2 дня") would roll through a wrong plural.
        if (el.querySelector("time") || el.closest("time") || DATE_OR_TIME.test(text) || /\p{L}{2,}/u.test(text)) return;
        el.dataset.odometerDone = text;
        var key = el.dataset.odometer || "";
        var from = key && last.has(key) ? /** @type {string} */ (last.get(key)) : text.replace(/\d/g, "0");
        if (key) last.set(key, text);
        var ms = duration();
        if (!ms || from === text) return;
        var columns = build(el, text, from);
        // The first frame shows the old digits; the next one starts the roll, right to
        // left a stagger apart so the low digits lead like a counter.
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                columns.forEach(function (c, i) {
                    c.strip.style.transitionDelay = (columns.length - 1 - i) * 30 + "ms";
                    c.strip.style.transform = "translateY(" + -c.to * 10 + "%)";
                });
            });
        });
        window.setTimeout(function () {
            if (el.dataset.odometerDone === text) {
                el.textContent = text;
                el.classList.remove("odometer");
            }
        }, ms + columns.length * 30 + 100);
    };

    var watch = "IntersectionObserver" in window
        ? new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                watch && watch.unobserve(entry.target);
                run(/** @type {HTMLElement} */ (entry.target));
            });
        })
        : null;

    /** @param {ParentNode} scope */
    var scan = function (scope) {
        scope.querySelectorAll("[data-odometer]").forEach(function (node) {
            var el = /** @type {HTMLElement} */ (node);
            if (watch) watch.observe(el);
            else run(el);
        });
    };

    document.readyState === "loading"
        ? document.addEventListener("DOMContentLoaded", function () { scan(document); }, { once: true })
        : scan(document);
    document.addEventListener("htmx:afterSettle", function () { scan(document); });
})();
