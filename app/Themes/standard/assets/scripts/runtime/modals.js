// @ts-check

(function () {
    'use strict';

    /**
     * Modal and right-sidebar event bridge.
     *
     * @global
     */
    class ModalManager {
        constructor() {
            this.initModalEvents();
        }

        /**
         * @param {string} selector
         * @param {(target: Element, event: MouseEvent) => void} handler
         */
        static delegate(selector, handler) {
            document.addEventListener("click", (event) => {
                if (!(event.target instanceof Element)) return;

                const target = event.target.closest(selector);
                if (target) {
                    handler(target, /** @type {MouseEvent} */(event));
                }
            });
        }

        initModalEvents() {
            ModalManager.delegate("[data-modal-close]", (target, e) => {
                if (target.closest('dialog[data-overlay]')) return;
                e.preventDefault();
                const modalAttr = target.getAttribute("data-modal-close");
                const modalId = modalAttr
                    ? modalAttr.replace("#", "")
                    : target.closest(".modal")?.id;

                if (modalId) {
                    closeModal(modalId);
                }
            });

            ModalManager.delegate(".tabbar__modal-submenu-trigger", (target, e) => {
                e.preventDefault();
                e.stopPropagation();
                const submenu = target.closest(".tabbar__modal-submenu");
                if (!submenu) return;

                const isExpanded = submenu.classList.contains("expanded");
                submenu.classList.toggle("expanded");
                target.setAttribute("aria-expanded", String(!isExpanded));
            });

            ModalManager.delegate(".tabbar__modal-item:not(.tabbar__modal-submenu-trigger)", (target) => {
                const modalId = target.closest(".modal")?.id;
                if (modalId) {
                    closeModal(modalId);
                }
            });

            ModalManager.delegate("[data-trigger-right-sidebar]", (target, e) => {
                e.preventDefault();
                document.getElementById("right_sidebar")?.classList.toggle("active");
            });

            ModalManager.delegate("#right-sidebar-content a", (target) => {
                const removeHandler = document
                    .querySelector("#right-sidebar-content")
                    ?.querySelector("[data-remove-handler]");

                if (!removeHandler && !target.hasAttribute("data-remove-handler")) {
                    closeModal("right-sidebar");
                }
            });

            window.addEventListener("open-right-sidebar", () => {
                openModal("right-sidebar");
            });

            window.addEventListener("open-modal", (event) => {
                const detail = /** @type {CustomEvent<{ value?: string, modalId?: string }>} */ (event).detail;
                const id = /** @type {string} */ (detail.value || detail.modalId);
                if (document.getElementById(id)?.nodeName === 'DIALOG') return;
                openModal(id);
            });

            window.addEventListener("close-modal", (event) => {
                const detail = /** @type {CustomEvent<{ value?: string, modalId?: string }>} */ (event).detail;
                const id = /** @type {string} */ (detail.value || detail.modalId);
                if (document.getElementById(id)?.nodeName === 'DIALOG') return;
                closeModal(id);
            });
        }
    }

    window.ModalManager = ModalManager;
})();
