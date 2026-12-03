// @ts-check
/** @param {ParentNode} [parentElement] */
function initializeA11yDialog(parentElement = document) {
    if (typeof A11yDialog === 'undefined') {
        return;
    }

    const root = /** @type {ParentNode & { matches?: Element['matches'] }} */ (
        parentElement && typeof parentElement.querySelectorAll === 'function' ? parentElement : document
    );
    /** @type {FluteAdminModal[]} */
    const modals = [];

    if (root.matches && root.matches('.modal, .right_sidebar')) {
        modals.push(/** @type {FluteAdminModal} */ (root));
    }

    /** @type {NodeListOf<FluteAdminModal>} */ (root.querySelectorAll('.modal, .right_sidebar')).forEach((modal) => {
        modals.push(modal);
    });

    modals.forEach((modalElement) => {
        if (modalElement.dialogInstance) {
            return;
        }

        const arrivedOpen = modalElement.classList.contains('is-open');
        const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container, .right_sidebar__container'));

        // Modal arrived open via an HTMX swap, so no open transition ran; set up the drawer here.
        if (arrivedOpen && isMobileDevice() && container) {
            modalElement.classList.add('bottom-sheet');

            container.style.transition = 'none';
            container.style.transform = 'translateY(100%)';
            void container.offsetHeight; // flush layout

            setModalHeightSync(modalElement);
            void container.offsetHeight; // flush

            // Clearing the inline transition lets the CSS transition slide the modal up.
            container.style.transition = '';
            container.style.transform = '';

            addDragEvents(modalElement);
            setupMobileObservers(modalElement);
            lockBodyScroll();
        }

        const dialog = new A11yDialog(modalElement);
        modalElement.dialogInstance = dialog;

        dialog.on('show', () => {
            modalElement.removeAttribute('aria-hidden');
            modalElement.classList.add('is-open');
            modalElement.removeAttribute('tabindex');
            onModalShow(modalElement);
        });

        dialog.on('hide', () => {
            modalElement.setAttribute('aria-hidden', 'true');

            if (isMobileDevice()) {
                const ctr = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
                const ovl = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__overlay'));
                if (ctr) {
                    ctr.style.transform = 'translateY(100%)';
                    if (ovl) ovl.style.opacity = '0';

                    let cleaned = false;
                    const cleanup = () => {
                        if (cleaned) return;
                        cleaned = true;
                        ctr.removeEventListener('transitionend', onEnd);
                        modalElement.classList.remove('is-open');
                        ctr.style.transform = '';
                        if (ovl) ovl.style.opacity = '';
                        onModalHide(modalElement);
                    };

                    const onEnd = (/** @type {TransitionEvent} */ e) => {
                        if (e.target !== ctr || e.propertyName !== 'transform') return;
                        cleanup();
                    };
                    ctr.addEventListener('transitionend', onEnd);

                    setTimeout(cleanup, 400);
                } else {
                    modalElement.classList.remove('is-open');
                    onModalHide(modalElement);
                }
                return;
            }

            const expectedAnimations = [
                'mmfadeOut',
                'mmslideOut',
                'rightSidebarfadeOut',
                'rightSidebarslideOut',
            ];
            /** @param {{ animationName: string }} event */
            const handleAnimationEnd = (event) => {
                if (expectedAnimations.includes(event.animationName)) {
                    modalElement.classList.remove('is-open');
                    if (containerEl) {
                        containerEl.removeEventListener(
                            'animationend',
                            handleAnimationEnd,
                        );
                    }
                    if (overlayEl) {
                        overlayEl.removeEventListener(
                            'animationend',
                            handleAnimationEnd,
                        );
                    }
                }
            };

            const containerEl = /** @type {HTMLElement | null} */ (modalElement.querySelector(
                '.modal__container, .right_sidebar__container',
            ));
            const overlayEl = /** @type {HTMLElement | null} */ (modalElement.querySelector(
                '.modal__overlay, .right_sidebar__overlay',
            ));

            if (containerEl) {
                containerEl.addEventListener(
                    'animationend',
                    handleAnimationEnd,
                );
            }
            if (overlayEl) {
                overlayEl.addEventListener('animationend', handleAnimationEnd);
            }

            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                handleAnimationEnd({ animationName: expectedAnimations[0] });
            }

            onModalHide(modalElement);
        });

        if (arrivedOpen) {
            modalElement._heightReady = true;
            dialog.show();
        }
    });
}

function bootA11yDialogInit(attempt = 0) {
    if (typeof A11yDialog === 'undefined') {
        if (attempt < 60) {
            window.setTimeout(() => bootA11yDialogInit(attempt + 1), 50);
        }
        return;
    }

    initializeA11yDialog();
}

document.addEventListener('DOMContentLoaded', () => {
    bootA11yDialogInit();
});

/** @type {Set<ParentNode>} */
const _pendingModalInitRoots = new Set();
let _modalInitScheduled = false;

/** @param {ParentNode} [root] */
function scheduleA11yDialogInit(root = document) {
    _pendingModalInitRoots.add(root && typeof root.querySelectorAll === 'function' ? root : document);

    if (_modalInitScheduled) {
        return;
    }

    _modalInitScheduled = true;
    requestAnimationFrame(() => {
        const roots = Array.from(_pendingModalInitRoots);
        _pendingModalInitRoots.clear();
        _modalInitScheduled = false;

        roots.forEach((initRoot) => initializeA11yDialog(initRoot));
    });
}

const _modalObserver = new MutationObserver((mutations) => {
    for (const mutation of mutations) {
        for (const node of mutation.addedNodes) {
            if (node.nodeType !== 1) continue;
            const element = /** @type {Element} */ (node);
            if (element.matches && element.matches('.modal, .right_sidebar')) {
                scheduleA11yDialogInit(element);
                continue;
            }
            if (element.querySelector && element.querySelector('.modal, .right_sidebar')) {
                scheduleA11yDialogInit(element);
            }
        }
    }
});
_modalObserver.observe(document.body, { childList: true, subtree: true });

document.body.addEventListener('htmx:afterSettle', (event) => {
    scheduleA11yDialogInit(/** @type {FluteAdminHtmxEvent} */ (event).detail?.target || /** @type {Element | null} */ (event.target) || document);
});

document.body.addEventListener('htmx:oobAfterSwap', (event) => {
    scheduleA11yDialogInit(/** @type {FluteAdminHtmxEvent} */ (event).detail?.target || /** @type {Element | null} */ (event.target) || document);
});

function hasOpenModals() {
    return document.querySelectorAll('.modal.is-open, .right_sidebar.is-open').length > 0;
}

document.body.addEventListener('htmx:beforeSwap', () => {
    if (!hasOpenModals()) unlockBodyScroll();
});
document.body.addEventListener('htmx:afterSwap', () => {
    if (!hasOpenModals()) unlockBodyScroll();
});
document.body.addEventListener('htmx:historyRestore', () => {
    unlockBodyScroll();
});

document.addEventListener('click', (event) => {
    const hideElements = /** @type {Element} */ (event.target).closest('[data-a11y-dialog-hide]');
    if (!hideElements) return;

    event.preventDefault();

    if (event.target !== hideElements) return;

    const dialogElement = /** @type {FluteAdminModal | null} */ (hideElements.closest('[data-a11y-dialog]'));

    if (dialogElement && dialogElement.dialogInstance) {
        dialogElement.dialogInstance.hide();
    }
});

