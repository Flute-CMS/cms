// @ts-check

(function () {
    'use strict';

    var ERROR_STATUSES = [400, 403, 404, 422, 429, 500, 503];

    /** @param {string} raw */
    function renderDebugOverlay(raw) {
        try {
            var parsed = new DOMParser().parseFromString(raw, "text/html");
            var existing = document.getElementById("flute-exception-overlay");
            if (existing) existing.remove();

            var overlay = document.createElement("div");
            overlay.id = "flute-exception-overlay";
            overlay.setAttribute("role", "dialog");
            overlay.setAttribute("aria-modal", "true");

            try {
                var theme = localStorage.getItem("flute-exception-theme");
                if (theme !== "light" && theme !== "dark") {
                    theme = matchMedia("(prefers-color-scheme: light)").matches ? "light" : "dark";
                }
                overlay.setAttribute("data-theme", theme);
            } catch (e) {
                overlay.setAttribute("data-theme", "dark");
            }

            parsed.querySelectorAll("style").forEach(function (style) {
                overlay.appendChild(style.cloneNode(true));
            });
            while (parsed.body && parsed.body.firstChild) {
                overlay.appendChild(parsed.body.firstChild);
            }

            document.documentElement.classList.add("fx-overlay-open");
            document.body.appendChild(overlay);

            overlay.querySelectorAll("script").forEach(function (oldScript) {
                var script = document.createElement("script");
                script.nonce = oldScript.nonce || (window.Flute && window.Flute.nonce) || "";
                if (oldScript.src) script.src = oldScript.src;
                else script.text = oldScript.text || oldScript.textContent || "";
                oldScript.replaceWith(script);
            });
        } catch (e) {
            console.error(e);
        }
    }

    /** @param {string} html */
    function showDebugException(html) {
        if (window.FluteUI && typeof window.FluteUI.showDebugException === "function") {
            window.FluteUI.showDebugException(html);

            return;
        }

        if (typeof window.__fluteShowDebugException === "function") {
            window.__fluteShowDebugException(html);

            return;
        }

        renderDebugOverlay(html);
    }

    /** @param {FluteThemeHtmxEvent} evt */
    function handleErrorSwap(evt) {
        var status = evt.detail && evt.detail.xhr ? evt.detail.xhr.status : 0;
        if (!ERROR_STATUSES.includes(status)) return;

        // A worker restart still refused after admin-elevation.js gave up repeating it: an error with nothing to swap.
        if (evt.detail.xhr?.getResponseHeader("X-Flute-Restarting") === "1") {
            evt.detail.shouldSwap = false;
            /** @type {{ reportSendError?: () => void } | undefined} */ (window.app)?.reportSendError?.();

            return;
        }

        var isDebugException = evt.detail.xhr?.getResponseHeader("X-Flute-Debug-Exception") === "1";
        var hasRetarget = !!evt.detail.xhr?.getResponseHeader("HX-Retarget");

        // Fullscreen overlay — never swap exception HTML into a component.
        if (isDebugException) {
            evt.detail.shouldSwap = false;
            evt.detail.isError = false;
            var html = evt.detail.xhr?.responseText || "";
            if (html) showDebugException(html);

            return;
        }

        if (hasRetarget) {
            evt.detail.shouldSwap = true;
            evt.detail.isError = false;

            return;
        }

        var elt = evt.detail.elt;
        var swapAttr = elt && typeof elt.getAttribute === "function" ? elt.getAttribute("hx-swap") : null;
        var isSwapNone = (swapAttr || "").toLowerCase() === "none";
        var url =
            (evt.detail && evt.detail.pathInfo && evt.detail.pathInfo.requestPath) ||
            (evt.detail && evt.detail.xhr && evt.detail.xhr.responseURL) ||
            "";
        var isApi = typeof url === "string" && url.indexOf("/api/") !== -1;
        var responseReswap = evt.detail.xhr?.getResponseHeader("HX-Reswap")?.toLowerCase();

        // Partial targets must not take a full error document.
        var target = evt.detail.target;
        var isMainTarget = !!target && (target.id === "main" || (target.tagName && target.tagName.toLowerCase() === "main"));

        if (isApi || isSwapNone || responseReswap === "none" || !isMainTarget) {
            evt.detail.shouldSwap = false;
            evt.detail.isError = false;

            return;
        }

        // Boosted navigations swap a 404 page into #main; a lazy component fetch stays silent.
        var isBoosted = !!(evt.detail.requestConfig && evt.detail.requestConfig.boosted);
        if (status === 404 && !isBoosted) {
            evt.detail.shouldSwap = false;
            evt.detail.isError = false;

            return;
        }

        evt.detail.shouldSwap = true;
        evt.detail.isError = false;
    }

    // Error partials ship their own <title>; drop the extras so the shell keeps its own.
    /** @param {FluteThemeHtmxEvent} evt */
    function dropDuplicateTitles(evt) {
        try {
            var status = evt.detail && evt.detail.xhr ? evt.detail.xhr.status : 200;
            if (status < 400) return;

            var originalTitle = document.title;
            var titles = document.head.querySelectorAll('title');
            if (titles.length <= 1) return;

            for (var i = 1; i < titles.length; i++) {
                titles[i].remove();
            }
            document.title = originalTitle;
        } catch (e) { }
    }

    if (!htmx) return;
    htmx.on("htmx:beforeSwap", /** @type {EventListener} */ (handleErrorSwap));
    htmx.on("htmx:afterSwap", /** @type {EventListener} */ (dropDuplicateTitles));
})();
