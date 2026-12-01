// @ts-check
// Tabs: keyboard steps, panels found by id, the selection pill, lazy panel loading and idle prefetch.
(() => {
    /** @type {FluteKitTabsParts} */
    const K = (window.__fluteUiKitTabs = window.__fluteUiKitTabs || {});
    if (K.panels) return;

    /** @param {string} key @returns {number} */
    const direction = (key) =>
        /** @type {Record<string, number>} */ ({
            ArrowRight: 1,
            ArrowDown: 1,
            ArrowLeft: -1,
            ArrowUp: -1,
            Home: -Infinity,
            End: Infinity,
        })[key] || 0;
    /** @param {boolean[]} disabled @param {number} index @param {number} step @returns {[number, number]} */
    const nextEnabled = (disabled, index, step) => {
        const enabled = /** @type {number[]} */ (disabled
            .map((value, i) => !value && i)
            .filter((value) => value !== false));
        if (!enabled.length) return [index, index];
        if (step === -Infinity) return [enabled[0], enabled[0]];
        if (step === Infinity) return [enabled[enabled.length - 1], enabled[enabled.length - 1]];
        let cursor = index;
        do {
            cursor = (cursor + step + disabled.length) % disabled.length;
        } while (disabled[cursor]);
        return [cursor, cursor];
    };
    /** @param {boolean} reloadable @param {boolean} loaded @param {boolean} [inFlight] */
    const shouldLoad = (reloadable, loaded, inFlight = false) =>
        !inFlight && (reloadable || !loaded);
    /** @param {ParentNode|null|undefined} scope @param {string} selector @returns {HTMLElement[]} */
    const candidates = (scope, selector) => {
        const el = /** @type {HTMLElement|null|undefined} */ (scope);
        return [
            ...(el?.matches?.(selector) ? [el] : []),
            .../** @type {NodeListOf<HTMLElement>|never[]} */ (scope?.querySelectorAll?.(selector) || []),
        ];
    };
    /** @param {HTMLElement} root @param {string} id @returns {HTMLElement|null} */
    const resolvePanel = (root, id) => {
        if (!id) return null;
        const selector = `#${CSS.escape(id)}`;
        /** @type {HTMLElement|null} */
        const internal = root.querySelector(selector);
        if (internal) return internal;
        const contentSelector = `.tabs__content[data-name="${CSS.escape(root.dataset.tabsId || "")}"] ${selector}`;
        for (
            let scope = root.parentElement;
            scope;
            scope = scope.parentElement
        ) {
            /** @type {NodeListOf<HTMLElement>} */
            const matches = scope.querySelectorAll(contentSelector);
            if (matches.length === 1) return matches[0];
        }
        return null;
    };

    // Sliding selection pill: upstream React Aria positions its SelectionIndicator;
    // here the geometry is stamped inline (vendor CSS transitions translate/width/height).
    /** @param {Element} root @param {boolean} [instant] */
    const positionIndicator = (root, instant = false) => {
        const list = root.querySelector(".tabs__list");
        /** @type {HTMLElement|null} */
        const indicator = list && list.querySelector("[data-tabs-indicator]");
        if (!indicator) return;
        // A first stamp, or one after a swap/morph wiped the inline geometry, must not slide in from 0.
        if (instant) {
            indicator.style.transition = "none";
            window.requestAnimationFrame(() =>
                window.requestAnimationFrame(() => {
                    indicator.style.transition = "";
                }),
            );
        }
        /** @type {HTMLElement|null} */
        const tab = list && list.querySelector('[role="tab"][data-selected="true"]');
        if (!tab || !tab.offsetParent) {
            indicator.hidden = true;
            return;
        }
        indicator.hidden = false;
        // Thin underline/secondary: clear the short axis inline so the vendor rule (w-0.5/h-0.5) wins; drive only the long axis.
        if (root.classList.contains("tabs--secondary")) {
            const vertical =
                root.getAttribute("data-orientation") === "vertical";
            indicator.style.width = vertical ? "" : tab.offsetWidth + "px";
            indicator.style.height = vertical ? tab.offsetHeight + "px" : "";
            indicator.style.translate = vertical
                ? "0px " + tab.offsetTop + "px"
                : tab.offsetLeft + "px 0px";
            return;
        }
        indicator.style.width = tab.offsetWidth + "px";
        indicator.style.height = tab.offsetHeight + "px";
        indicator.style.translate =
            tab.offsetLeft + "px " + tab.offsetTop + "px";
    };

    // Chevrons page the scroller; controls.js re-stamps [data-*-scroll] from the native
    // scroll event, and that is what toggles chevron visibility in vendor CSS.
    /** @param {HTMLElement} button */
    const scrollTabs = (button) => {
        const container = button.closest(".tabs__list-container");
        /** @type {HTMLElement|null} */
        const scroller =
            container &&
            container.querySelector(".tabs__list-container__scroller");
        if (!scroller) return;
        const vertical = scroller.dataset.orientation === "vertical";
        const delta =
            (button.dataset.tabsScroll === "prev" ? -0.8 : 0.8) *
            (vertical ? scroller.clientHeight : scroller.clientWidth);
        scroller.scrollBy({
            [vertical ? "top" : "left"]: delta,
            behavior:
                window.FluteMotion && window.FluteMotion.reduced()
                    ? "auto"
                    : "smooth",
        });
    };

    // An empty panel gets a spinner while its request is in flight — a placeholder
    // that says "loading", not a fake copy of content that may never look like that.
    /** @param {HTMLElement} root @param {HTMLElement} panel */
    const showPanelLoading = (root, panel) => {
        if (panel.childElementCount || (panel.textContent || "").trim()) return;
        const box = document.createElement("div");
        box.className = "tabs__panel-loading";
        const spinner = document.createElement("span");
        spinner.className = "tabs__panel-loading__spinner";
        spinner.setAttribute("aria-hidden", "true");
        box.appendChild(spinner);
        const text = root.dataset.tabsLoadingLabel || "";
        if (text) {
            const label = document.createElement("span");
            label.className = "tabs__panel-loading__label";
            label.textContent = text;
            box.appendChild(label);
        }
        box.setAttribute("role", "status");
        panel.appendChild(box);
    };

    // Panels start empty; content is fetched on hover intent, or in the background once idle where the root opts in.
    /** @param {HTMLElement} root @param {HTMLElement} tab @param {boolean} [background] @returns {unknown} */
    const loadPanel = (root, tab, background = false) => {
        const id = tab.getAttribute("aria-controls") || "";
        const panel = resolvePanel(root, id);
        const url = tab.dataset.tabUrl;
        const reloadable = tab.dataset.reloadable === "true";
        if (
            !panel ||
            !url ||
            tab.dataset.tabNavigate ||
            !window.htmx ||
            (background && reloadable) ||
            !shouldLoad(
                reloadable,
                panel.dataset.tabLoaded === "true",
                panel.dataset.tabLoading === "true",
            )
        )
            return null;
        panel.dataset.tabLoading = "true";
        tab.dataset.tabLoading = "true";
        if (!background) showPanelLoading(root, panel);
        const settle = () => delete tab.dataset.tabLoading;
        const request = window.htmx.ajax("GET", url, {
            target: `#${id}`,
            swap: "innerHTML",
        });
        if (request && typeof request.then === "function")
            request.then(settle, settle);
        else window.setTimeout(settle, 5000);
        return request || true;
    };

    /** @param {() => void} fn */
    const idle = (fn) =>
        window.requestIdleCallback
            ? window.requestIdleCallback(fn, { timeout: 2000 })
            : window.setTimeout(fn, 200);

    /** @type {{ root: HTMLElement, tab: HTMLElement }[]} */
    const prefetchQueue = [];
    let prefetching = false;
    const pumpPrefetch = () => {
        if (prefetching) return;
        const next = prefetchQueue.shift();
        if (!next) return;
        if (!next.tab.isConnected || !next.root.isConnected) {
            pumpPrefetch();
            return;
        }
        const request = /** @type {Promise<void>|true|null} */ (loadPanel(next.root, next.tab, true));
        if (!request) {
            pumpPrefetch();
            return;
        }
        prefetching = true;
        const done = () => {
            prefetching = false;
            idle(pumpPrefetch);
        };
        if (request !== true && typeof request.then === "function") request.then(done, done);
        else window.setTimeout(done, 1200);
    };

    /** @param {HTMLElement} root */
    const queuePrefetch = (root) => {
        if (root.dataset.tabsPrefetch !== "idle") return;
        ownTabs(root).forEach((tab) => {
            if (
                tab.getAttribute("data-selected") === "true" ||
                tab.getAttribute("aria-disabled") === "true"
            )
                return;
            prefetchQueue.push({ root, tab });
        });
        idle(pumpPrefetch);
    };

    /** @param {HTMLElement} root @returns {HTMLElement[]} */
    const ownTabs = (root) =>
        [.../** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[role="tab"]'))].filter(
            (tab) => tab.closest("[data-ui-tabs]") === root,
        );

    /** @param {string} name */
    const motionToken = (name) =>
        getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    // A user switch morphs the panel box from the old height to the new one and lets the
    // new pane rise in, instead of the page jumping. Tokens are 0 under reduced motion.
    /** @param {HTMLElement} root @param {() => void} switchPanels */
    const morphPanels = (root, switchPanels) => {
        const shown = ownTabs(root)
            .map((item) => resolvePanel(root, item.getAttribute("aria-controls") || ""))
            .find((panel) => panel && !panel.hidden);
        const box = shown && shown.parentElement;
        const ms = parseFloat(motionToken("--motion-duration-slow")) || 0;
        if (!box || !ms || !box.animate) {
            switchPanels();
            return;
        }
        const from = box.offsetHeight;
        switchPanels();
        const to = box.offsetHeight;
        const next = ownTabs(root)
            .map((item) => resolvePanel(root, item.getAttribute("aria-controls") || ""))
            .find((panel) => panel && !panel.hidden);
        if (from !== to)
            box.animate([{ height: from + "px", overflow: "clip" }, { height: to + "px", overflow: "clip" }], {
                duration: ms,
                easing: motionToken("--motion-ease-out") || "ease-out",
            });
        if (next && next.animate)
            next.animate([{ opacity: 0, translate: "0 6px" }, { opacity: 1, translate: "0 0" }], {
                duration: ms,
                easing: motionToken("--motion-ease-pop") || "ease-out",
            });
    };

    K.panels = { direction, nextEnabled, shouldLoad, candidates, resolvePanel, positionIndicator, scrollTabs, loadPanel,
        queuePrefetch, ownTabs, morphPanels };
})();
