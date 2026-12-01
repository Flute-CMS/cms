// @ts-check
/* Entry point: ui-state-dom.js, ui-state-theme.js and ui-state-confirm.js load before it. */
(function () {
    'use strict';

    const { showElement, hideElement } = /** @type {NonNullable<Window['__fluteUiState']>} */ (window.__fluteUiState);

    /**
     * Form input management
     */
    class FormManager {
        constructor() {
        }

        initInputHandlers() {
            document.addEventListener("click", (e) => {
                const button =
                    e.target instanceof Element
                        ? /** @type {HTMLElement|null} */ (e.target.closest(".clear-input"))
                        : null;
                if (!button) return;

                const inputName = button.dataset.input;
                /** @type {NodeListOf<HTMLInputElement>} */ (document
                    .querySelectorAll(`input[name="${inputName}"]`))
                    .forEach((input) => {
                        input.value = "";
                    });
                hideElement(button);
            });

            document.addEventListener("input", (e) => {
                const input =
                    e.target instanceof Element ? e.target.closest("input") : null;
                if (!input) return;

                const wrapper = input.closest(".input-wrapper");
                const errorElements = wrapper
                    ? /** @type {HTMLElement[]} */ (Array.from(wrapper.querySelectorAll(".input__error")))
                    : [];

                if (input.value.length > 0) {
                    setTimeout(() => {
                        const container = input.closest(
                            ".input-wrapper > .input__field-container"
                        );
                        if (container) container.classList.remove("has-error");
                        errorElements.forEach(hideElement);
                    }, 400);
                } else {
                    errorElements.forEach(showElement);
                }
            });

            document.addEventListener("keypress", (e) => {
                const input =
                    e.target instanceof Element
                        ? /** @type {HTMLInputElement|null} */ (e.target.closest('input[data-numeric="true"]'))
                        : null;
                if (!input) return;

                const rawDots = input.dataset.withDots;
                const withDots = rawDots !== undefined && rawDots !== "false";
                const charCode = e.which || e.keyCode;

                if (
                    (charCode < 48 || charCode > 57) &&
                    !(withDots && charCode === 46) &&
                    charCode > 31
                ) {
                    e.preventDefault();
                }
            });

            // Min/max validation. blur does not bubble, so delegation needs capture.
            document.addEventListener(
                "blur",
                (e) => {
                    const input =
                        e.target instanceof Element
                            ? /** @type {HTMLInputElement|null} */ (e.target.closest("input[data-min], input[data-max]"))
                            : null;
                    if (!input) return;

                    const min = parseFloat(input.dataset.min ?? "");
                    const max = parseFloat(input.dataset.max ?? "");
                    const value = parseFloat(input.value);

                    if (!isNaN(min) && value < min) input.value = String(min);
                    if (!isNaN(max) && value > max) input.value = String(max);
                },
                true
            );

            /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll(".clear-input")).forEach(hideElement);
        }
    }

    window.FormManager = FormManager;
})();
