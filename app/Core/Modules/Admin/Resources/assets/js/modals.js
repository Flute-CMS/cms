// @ts-check
/** @param {FluteAdminModal} modalElement */
function observeModalRemoval(modalElement) {
    if (!modalElement.parentNode || modalElement._removalObserver) return;

    const removalObserver = new MutationObserver(() => {
        if (!document.body.contains(modalElement)) {
            cleanupModal(modalElement);
            removalObserver.disconnect();
        }
    });

    removalObserver.observe(document.body, {
        childList: true,
        subtree: true,
    });

    modalElement._removalObserver = removalObserver;
}

/** @param {FluteAdminModal} modalElement */
function cleanupModal(modalElement) {
    unlockBodyScroll();

    if (modalElement._removalObserver) {
        modalElement._removalObserver.disconnect();
        delete modalElement._removalObserver;
    }
    if (modalElement._observer) {
        modalElement._observer.disconnect();
        delete modalElement._observer;
    }
    if (modalElement._resizeHandler) {
        window.removeEventListener('resize', modalElement._resizeHandler);
        delete modalElement._resizeHandler;
    }
    if (modalElement._dragHandlers) {
        removeDragEvents(modalElement);
    }
    if (modalElement.dialogInstance) {
        const instance = modalElement.dialogInstance;
        try {
            document.removeEventListener('click', /** @type {EventListener} */ (instance.handleTriggerClicks), true);
            instance.shown = false;
        } catch (_) {}
        modalElement.dialogInstance = null;
    }
}

document.body.addEventListener('htmx:beforeSwap', function (evt) {
    const detail = /** @type {FluteAdminHtmxEvent} */ (evt).detail;
    const target = detail && detail.target;
    if (!target) return;

    /** @type {FluteAdminModal[]} */
    const modals = [];
    if (target.matches && target.matches('.modal, .right_sidebar')) modals.push(target);
    if (target.querySelectorAll) {
        modals.push(.../** @type {NodeListOf<FluteAdminModal>} */ (target.querySelectorAll('.modal, .right_sidebar')));
    }
    modals.forEach(function (modalElement) {
        if (!modalElement.dialogInstance) return;
        if (modalElement.classList.contains('is-open')) return;
        cleanupModal(modalElement);
    });
});

document.body.addEventListener('htmx:beforeCleanupElement', function (evt) {
    const el = /** @type {Element | null} */ (evt.target);
    if (!el) return;

    /** @type {FluteAdminModal[]} */
    const modals = [];
    if (el.matches && el.matches('.modal, .right_sidebar')) modals.push(/** @type {FluteAdminModal} */ (el));
    if (el.querySelectorAll) {
        modals.push(.../** @type {NodeListOf<FluteAdminModal>} */ (el.querySelectorAll('.modal, .right_sidebar')));
    }
    modals.forEach(cleanupModal);
});
