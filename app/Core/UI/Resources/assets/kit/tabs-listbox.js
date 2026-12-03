// @ts-check
// The generic list box ([role="listbox"]): click and arrow-key selection.
(() => {
    /** @type {FluteKitTabsParts} */
    const K = (window.__fluteUiKitTabs = window.__fluteUiKitTabs || {});
    if (K.listbox || !K.panels) return;
    const { direction, nextEnabled } = K.panels;

    /** @type {WeakSet<HTMLElement>} */
    const boundListboxes = new WeakSet();

    /** @param {HTMLElement} option @param {boolean} [select] */
    const selectOption = (option, select = true) => {
        const root = option.closest('[role="listbox"]');
        if (!root || option.getAttribute("aria-disabled") === "true") return;
        /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[role="option"]')).forEach((item) => {
            const selected = select && item === option;
            if (select) {
                item.setAttribute("aria-selected", String(selected));
                item.setAttribute("data-selected", String(selected));
            }
            item.tabIndex = item === option ? 0 : -1;
        });
        option.focus();
        // A choice writes its field first and announces the change itself.
        if (select && !root.closest("[data-ui-choice]"))
            option.dispatchEvent(
                new CustomEvent("change", {
                    bubbles: true,
                    detail: { value: option.dataset.listboxValue },
                }),
            );
    };

    /** @param {HTMLElement} root */
    const bindListbox = (root) => {
        if (boundListboxes.has(root)) return;
        boundListboxes.add(root);
        root.dataset.listboxBound = "1";
        const options = [.../** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[role="option"]'))];
        const selected =
            options.find(
                (item) =>
                    item.getAttribute("aria-disabled") !== "true" &&
                    item.getAttribute("aria-selected") === "true",
            ) ||
            options.find(
                (item) => item.getAttribute("aria-disabled") !== "true",
            );
        options.forEach((item) => {
            item.tabIndex =
                item === selected &&
                item.getAttribute("aria-disabled") !== "true"
                    ? 0
                    : -1;
        });
        root.addEventListener("click", (event) => {
            const option = /** @type {HTMLElement|null} */ (/** @type {Element} */ (event.target).closest('[role="option"]'));
            if (option) selectOption(option);
        });
        root.addEventListener("keydown", (event) => {
            const option = /** @type {HTMLElement|null} */ (/** @type {Element} */ (event.target).closest('[role="option"]'));
            if (!option) return;
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                selectOption(option);
                return;
            }
            const step = direction(event.key);
            if (!step) return;
            const current = [.../** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('[role="option"]'))];
            const [index] = nextEnabled(
                current.map(
                    (item) => item.getAttribute("aria-disabled") === "true",
                ),
                current.indexOf(option),
                step,
            );
            event.preventDefault();
            selectOption(current[index], false);
        });
    };

    K.listbox = { bindListbox };
})();
