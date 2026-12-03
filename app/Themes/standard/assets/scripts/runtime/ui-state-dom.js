// @ts-check
/* Display helpers shared by ui-state.js and its ui-state-*.js chunks, which load after this one. */
(function () {
    'use strict';

    /** @type {Record<string, string>} */
    const defaultDisplays = {};

    /** @param {HTMLElement} element */
    function defaultDisplayFor(element) {
        const name = element.nodeName;
        if (defaultDisplays[name]) return defaultDisplays[name];

        const probe = document.createElement(name);
        document.body.appendChild(probe);
        const display = window.getComputedStyle(probe).display;
        probe.remove();

        return (defaultDisplays[name] = display === "none" ? "block" : display);
    }

    // Some of the toggled elements (theme icons in the tabbar) are hidden by a
    // stylesheet rule, so clearing the inline display is not enough to reveal them.
    /** @param {HTMLElement} element */
    function showElement(element) {
        if (element.style.display === "none") element.style.display = "";
        if (
            element.style.display === "" &&
            window.getComputedStyle(element).display === "none"
        ) {
            element.style.display = defaultDisplayFor(element);
        }
    }

    /** @param {HTMLElement} element */
    function hideElement(element) {
        element.style.display = "none";
    }

    // Replaces the previously bound listener, so repeated dialog openings never
    // stack handlers on the shared confirmation buttons.
    /**
     * @param {HTMLElement & { _fluteClickHandler?: ((event: Event) => void) | null }} element
     * @param {((event: Event) => void) | null} handler
     */
    function bindClick(element, handler) {
        if (element._fluteClickHandler) {
            element.removeEventListener("click", element._fluteClickHandler);
        }

        element._fluteClickHandler = handler;

        if (handler) element.addEventListener("click", handler);
    }

    window.__fluteUiState = { showElement: showElement, hideElement: hideElement, bindClick: bindClick };
})();
