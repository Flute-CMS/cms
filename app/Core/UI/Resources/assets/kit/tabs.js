// @ts-check
// Entrypoint: tabs-panels.js and tabs-listbox.js load before this file.
(() => {
    if (window.__fluteKitTabs) return;
    const K = window.__fluteUiKitTabs;
    if (!K || !K.panels || !K.listbox) throw new Error("kit/tabs.js: load every kit/tabs-*.js chunk first");
    window.__fluteKitTabs = true;
    const { direction, nextEnabled, shouldLoad, candidates, resolvePanel, positionIndicator, scrollTabs, loadPanel, queuePrefetch, ownTabs, morphPanels } = K.panels;
    const { bindListbox } = K.listbox;
    /** @param {Event} event @param {string} selector */
    const closestTo = (event, selector) => /** @type {HTMLElement|null} */ (/** @type {Element} */ (event.target).closest(selector));

    // Not scrollIntoView(): it would also scroll the page. 40px keeps the tab clear of the edge arrows.
    /** @param {HTMLElement} tab */
    const revealTab = (tab) => {
        const strip = tab.closest(".tabs__list-container__scroller");
        if (!strip) return;
        const box = strip.getBoundingClientRect();
        const rect = tab.getBoundingClientRect();
        if (rect.left < box.left) strip.scrollLeft -= box.left - rect.left + 40;
        else if (rect.right > box.right) strip.scrollLeft += rect.right - box.right + 40;
    };

    /** @param {HTMLElement} tab @param {boolean} [initial] */
    const activateTab = (tab, initial = false) => {
        /** @type {HTMLElement|null} */
        const root = tab.closest("[data-ui-tabs]");
        if (!root || tab.getAttribute("aria-disabled") === "true") return;
        const switchPanels = () => ownTabs(root).forEach((item) => {
            const selected = item === tab;
            item.setAttribute("aria-selected", String(selected));
            item.setAttribute("data-selected", String(selected));
            item.tabIndex = selected ? 0 : -1;
            const panel = resolvePanel(
                root,
                item.getAttribute("aria-controls") || "",
            );
            if (panel) panel.hidden = !selected;
        });
        if (initial || tab.getAttribute("aria-selected") === "true") switchPanels();
        else morphPanels(root, switchPanels);
        loadPanel(root, tab);
        // Only a user switch to a different URL is a history step; the initial
        // activation must not push, or Back lands on the same page again.
        if (
            !initial &&
            tab.dataset.tabUrl &&
            root.getAttribute("hx-push-url") === "true"
        ) {
            const next = new URL(tab.dataset.tabUrl, location.href);
            if (next.href !== location.href) history.pushState({}, "", next.href);
        }
        positionIndicator(root, initial);
        revealTab(tab);
    };

    // Bound roots are remembered by node, not by an attribute: a morph swap drops
    // attributes the server did not render, and a second bind would double every listener.
    /** @type {WeakSet<HTMLElement>} */
    const boundTabs = new WeakSet();

    /** @param {HTMLElement} root */
    const bindTabs = (root) => {
        if (boundTabs.has(root)) {
            positionIndicator(root, true);
            return;
        }
        boundTabs.add(root);
        root.dataset.tabsBound = "1";
        root.addEventListener("click", (event) => {
            const scroll = closestTo(event, "[data-tabs-scroll]");
            if (scroll) {
                scrollTabs(scroll);
                return;
            }
            const tab = closestTo(event, '[role="tab"]');
            if (!tab || tab.closest("[data-ui-tabs]") !== root) return;
            event.preventDefault();
            if (tab.dataset.tabNavigate && tab.dataset.tabUrl)
                location.assign(tab.dataset.tabUrl);
            else activateTab(tab);
        });
        // The open link-tab is not a navigation: stop it before a boosted link fires a request that redraws the same page.
        root.addEventListener(
            "click",
            (event) => {
                const tab = closestTo(event, '[role="tab"]');
                if (
                    tab &&
                    tab.closest("[data-ui-tabs]") === root &&
                    tab.matches("a[href]") &&
                    tab.getAttribute("data-selected") === "true" &&
                    tab.dataset.reloadable !== "true"
                ) {
                    event.preventDefault();
                    event.stopPropagation();
                }
            },
            true,
        );
        root.addEventListener("keydown", (event) => {
            const tab = closestTo(event, '[role="tab"]');
            const step = direction(event.key);
            if (!tab || !step || tab.closest("[data-ui-tabs]") !== root) return;
            const tabs = ownTabs(root);
            const [index] = nextEnabled(
                tabs.map(
                    (item) => item.getAttribute("aria-disabled") === "true",
                ),
                tabs.indexOf(tab),
                step,
            );
            event.preventDefault();
            tabs[index].focus();
            activateTab(tabs[index]);
        });
        if (root.dataset.tabsPrefetch) {
            /** @param {Event} event */
            const intent = (event) => {
                /** @type {HTMLElement|null|undefined} */
                const tab = /** @type {Element} */ (event.target).closest?.('[role="tab"]');
                if (tab && tab.getAttribute("aria-disabled") !== "true")
                    loadPanel(root, tab, true);
            };
            // A pointer only passing over the strip reads nothing: it has to rest on a tab (as page links do).
            let resting = 0;
            root.addEventListener("mouseover", (event) => {
                window.clearTimeout(resting);
                resting = window.setTimeout(() => intent(event), 65);
            });
            root.addEventListener("mouseout", () => window.clearTimeout(resting));
            root.addEventListener("focusin", intent);
            root.addEventListener("touchstart", intent, { passive: true });
        }
        // Late layout (web fonts, images, a panel that settles after the swap) moves the tabs without
        // a window resize: follow the tabs themselves.
        if (window.ResizeObserver) {
            const list = root.querySelector(".tabs__list");
            const observer = new ResizeObserver(() => positionIndicator(root));
            if (list) observer.observe(list);
            ownTabs(root).forEach((tab) => observer.observe(tab));
            if (window.Flute && window.Flute.lifetime) {
                window.Flute.lifetime(root).addEventListener("abort", () => observer.disconnect(), { once: true });
            }
        }
        const own = ownTabs(root);
        const active =
            own.find((tab) => tab.getAttribute("aria-selected") === "true") ||
            own.find((tab) => tab.getAttribute("aria-disabled") !== "true");
        if (active) activateTab(active, true);
        queuePrefetch(root);
    };

    /** @typedef {CustomEvent<{ target?: HTMLElement, elt?: HTMLElement } | undefined>} TabsSwapEvent */

    /** @param {ParentNode} [scope] */
    const process = (scope = document) => {
        candidates(scope, "[data-ui-tabs]").forEach(bindTabs);
        candidates(scope, '[role="listbox"]').forEach(bindListbox);
    };
    document.readyState === "loading"
        ? document.addEventListener("DOMContentLoaded", () => process(), {
              once: true,
          })
        : process();
    let indicatorResizeTimer = 0;
    // Back/forward between tab URLs: re-select the tab the address points to
    // (no URL match, e.g. the bare page URL, means the first tab).
    window.addEventListener("popstate", () => {
        /** @type {NodeListOf<HTMLElement>} */ (document
            .querySelectorAll('[data-ui-tabs][hx-push-url="true"]'))
            .forEach((root) => {
                const own = ownTabs(root).filter((tab) => tab.dataset.tabUrl);
                if (!own.length) return;
                const here = location.href;
                const target =
                    own.find((tab) => new URL(tab.dataset.tabUrl || "", here).href === here) ||
                    own[0];
                if (target.getAttribute("aria-selected") !== "true")
                    activateTab(target, true);
            });
    });
    window.addEventListener("resize", () => {
        window.clearTimeout(indicatorResizeTimer);
        indicatorResizeTimer = window.setTimeout(
            () =>
                document
                    .querySelectorAll("[data-ui-tabs]")
                    .forEach((root) => positionIndicator(root)),
            120,
        );
    });
    /** @param {Event} event @returns {HTMLElement|null|undefined} */
    const requestPanel = (event) => {
        const target = /** @type {HTMLElement|null} */ (/** @type {TabsSwapEvent} */ (event).detail?.target || event.target);
        return target?.matches?.(".tabs__panel")
            ? target
            : target?.closest?.(".tabs__panel");
    };
    document.addEventListener("htmx:afterSwap", (event) => {
        const panel = requestPanel(event);
        if (panel) {
            panel.dataset.tabLoaded = "true";
            delete panel.dataset.tabLoading;
        }
        // Bind (and place the indicator) before the first paint of the new content: an outerHTML
        // swap reports the detached old node, so fall back to the document.
        const scope = /** @type {HTMLElement|Document} */ (/** @type {TabsSwapEvent} */ (event).detail?.target || event.target || document);
        process(scope.isConnected === false ? document : scope);
    });
    // outerHTML swaps report the detached old node as target: prefer detail.elt (the new content), fall back to document.
    document.addEventListener("htmx:afterSettle", (event) => {
        const detail = /** @type {TabsSwapEvent} */ (event).detail;
        const scope = /** @type {HTMLElement|Document} */ (
            detail?.elt ||
            detail?.target ||
            event.target ||
            document);
        process(scope.isConnected === false ? document : scope);
    });
    [
        "htmx:afterRequest",
        "htmx:responseError",
        "htmx:sendError",
        "htmx:timeout",
        "htmx:abort",
    ].forEach((name) => {
        document.addEventListener(name, (event) => {
            const panel = requestPanel(event);
            if (panel) delete panel.dataset.tabLoading;
        });
    });
    document.__fluteTabs = {
        nextEnabled,
        keyDirection: direction,
        shouldLoad,
        candidates,
    };
})();
