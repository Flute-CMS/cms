// @ts-check

(function () {
    'use strict';

    let desiredView = 'login';

    /**
     * @param {Element | null} root
     * @param {string} view
     */
    function showView(root, view) {
        if (!root) return;
        const panes = root.querySelectorAll('[data-auth-pane]');
        if (!root.querySelector(`[data-auth-pane="${view}"]`)) return;

        panes.forEach((pane) => {
            /** @type {HTMLElement} */ (pane).hidden = pane.getAttribute('data-auth-pane') !== view;
        });
    }

    function applyDesiredView() {
        showView(document.querySelector('#auth-modal .auth-combined'), desiredView);
    }

    document.addEventListener(
        'click',
        (event) => {
            const target = /** @type {Element} */ (event.target);
            const trigger = target.closest && target.closest('[data-modal-open="auth-modal"]');
            if (trigger) {
                desiredView = trigger.getAttribute('data-auth-tab') || 'login';
                applyDesiredView();
            }
        },
        true,
    );

    document.addEventListener('click', (event) => {
        const target = /** @type {Element} */ (event.target);
        const link = target.closest && target.closest('[data-auth-switch]');
        if (!link) return;

        const root = link.closest('.auth-combined');
        if (!root) return;

        event.preventDefault();
        const view = link.getAttribute('data-auth-switch') || 'login';
        showView(root, view);

        const field = root.querySelector(`[data-auth-pane="${view}"] input:not([type="hidden"])`);
        if (field) /** @type {HTMLInputElement} */ (field).focus({ preventScroll: true });
    });

    // Apply the requested view once the lazy content has loaded.
    document.body.addEventListener('htmx:afterSettle', (event) => {
        const detail = /** @type {CustomEvent} */ (event).detail;
        const t = detail && (detail.target || detail.elt);
        if (t && t.closest && (t.closest('#auth-modal') || t.id === 'auth-modal-content')) {
            applyDesiredView();
        }
    });

    document.body.addEventListener('modalOpened', (event) => {
        const detail = /** @type {CustomEvent} */ (event).detail;
        if (detail && detail.modalId === 'auth-modal') {
            applyDesiredView();
        }
    });
})();
