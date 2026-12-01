// @ts-check
function closeDropdownsBeforeModal() {
    if (typeof window.closeAllDropdowns === 'function') {
        window.closeAllDropdowns();
    } else if (window.flute && window.flute.dropdowns) {
        window.flute.dropdowns.closeAllDropdowns();
    } else {
        /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-dropdown].active')).forEach((dropdown) => {
            dropdown.classList.remove('active');
            dropdown.style.display = 'none';
        });
        document.body.classList.remove('no-scroll');
    }
}

/** @type {(modalId: string, trigger?: Element) => void} */
function openModal(modalId) {
    const modalElement = /** @type {FluteAdminModal | null} */ (document.getElementById(modalId));

    if (modalElement && modalElement.dialogInstance) {
        closeDropdownsBeforeModal();

        if (isMobileDevice()) {
            modalElement.classList.add('bottom-sheet');
        }

        modalElement.dialogInstance.show();
    } else {
        console.warn(`Modal '${modalId}' wasn't found or not initialized.`);
    }
}

/** @param {string} modalId */
function closeModal(modalId) {
    const modalElement = /** @type {FluteAdminModal | null} */ (document.getElementById(modalId));

    if (modalElement && modalElement.dialogInstance) {
        modalElement.dialogInstance.hide();
    } else {
        console.warn(`Modal '${modalId}' wasn't found or not initialized.`);
    }
}

document.addEventListener('click', (event) => {
    const openElements = /** @type {HTMLElement | null} */ (/** @type {Element} */ (event.target).closest('[data-modal-open]'));
    if (!openElements) return;

    event.preventDefault();

    const modalId = openElements.getAttribute('data-modal-open');
    const modalElement = /** @type {FluteAdminModal | null} */ (document.getElementById(/** @type {string} */ (modalId)));

    if (!modalElement) {
        console.warn(`Modal '${modalId}' wasn't found.`);
        return;
    }

    // Mark the trigger so focus returns to it after the modal closes (a11y).
    openElements.dataset.returnFocus = 'true';

    if (isMobileDevice()) {
        modalElement.classList.add('bottom-sheet');
    }

    if (modalElement.dialogInstance) {
        closeDropdownsBeforeModal();
        modalElement.dialogInstance.show();
    }
});

/** @param {FluteAdminModal} element */
function trapFocus(element) {
    if (element._focusTrapBound) return;

    const focusableSelector =
        'a[href]:not([disabled]), button:not([disabled]), textarea:not([disabled]), input[type="text"]:not([disabled]), input[type="radio"]:not([disabled]), input[type="checkbox"]:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';

    /** @param {KeyboardEvent} e */
    const handler = function (e) {
        if (e.key === 'Escape') {
            const closeButton = /** @type {HTMLElement | null} */ (element.querySelector(
                '[data-a11y-dialog-hide], [data-modal-close]',
            ));
            if (closeButton) {
                closeButton.click();
            }
            return;
        }

        if (e.key !== 'Tab') return;

        // Re-query each Tab so dynamically loaded (lazy) content is included.
        const focusableElements = /** @type {NodeListOf<HTMLElement>} */ (element.querySelectorAll(focusableSelector));
        if (focusableElements.length === 0) return;

        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (e.shiftKey && document.activeElement === firstElement) {
            e.preventDefault();
            lastElement.focus();
        } else if (!e.shiftKey && document.activeElement === lastElement) {
            e.preventDefault();
            firstElement.focus();
        }
    };

    element.addEventListener('keydown', handler);
    element._focusTrapBound = true;
}

/** @param {FluteAdminModal} modalElement */
function onModalShow(modalElement) {
    lockBodyScroll();

    // Newest open modal sits above older ones, even when opened from inside them.
    const __z = /** @type {number} */ (window.__fluteModalZSeq || 0) + 1;
    window.__fluteModalZSeq = __z;
    modalElement.style.zIndex = String(60 + __z);

    const contentEl = /** @type {(HTMLElement & { _lazySnapshot?: HTMLTemplateElement }) | null} */ (modalElement.querySelector(
        '.modal__content, .right_sidebar__content',
    ));
    if (contentEl) {
        if (!contentEl._lazySnapshot) {
            // Clone the lazy skeleton so each re-open can re-fetch fresh content.
            const lazyTrigger = contentEl.querySelector('[hx-get][hx-trigger]');
            if (lazyTrigger) {
                const snapshot = document.createElement('template');
                Array.from(contentEl.childNodes).forEach((node) => {
                    snapshot.content.appendChild(node.cloneNode(true));
                });
                contentEl._lazySnapshot = snapshot;
            }
        } else {
            // Re-fetch on re-open, not on hide: htmx.process() on a closing modal fires its intersect trigger.
            contentEl.replaceChildren(
                ...Array.from(
                    contentEl._lazySnapshot.content.cloneNode(true).childNodes,
                ),
            );
            if (window.htmx) window.htmx.process(contentEl);
        }
    }

    const disableModalAutofocus = modalElement.hasAttribute('data-disable-modal-autofocus');

    if (!disableModalAutofocus) {
        const autofocusElement = /** @type {HTMLElement | null} */ (modalElement.querySelector('[autofocus]'));
        if (autofocusElement) {
            autofocusElement.focus({ preventScroll: true });
        } else {
            setTimeout(() => {
                const firstInput = /** @type {HTMLElement | null} */ (modalElement.querySelector(
                    'input:not(.icon-picker__search-input), textarea, select'
                ));
                if (firstInput) {
                    firstInput.focus({ preventScroll: true });
                }
            }, 100);
        }
    }

    trapFocus(modalElement);

    if (isMobileDevice()) {
        if (!modalElement.classList.contains('bottom-sheet')) {
            modalElement.classList.add('bottom-sheet');
        }

        const alreadyHasDrag = !!modalElement._dragHandlers;

        if (!modalElement._heightReady) {
            // Set the height in the same frame as is-open, so the modal slides up at its final height.
            const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
            if (container) {
                container.style.transition = 'transform 0.3s cubic-bezier(0.32, 0.72, 0, 1)';
                void container.offsetHeight;
                setModalHeightSync(modalElement);
                requestAnimationFrame(() => {
                    if (container) container.style.transition = '';
                });
            }
        }
        delete modalElement._heightReady;

        if (!alreadyHasDrag) addDragEvents(modalElement);
        setupMobileObservers(modalElement);
    } else {
        updateContentOverflow(modalElement);

        const resizeHandler = debounce(() => {
            updateContentOverflow(modalElement);
        }, 100);
        window.addEventListener('resize', resizeHandler);
        modalElement._resizeHandler = resizeHandler;

        const contentNode = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__content'));
        if (contentNode) {
            const observer = new MutationObserver(
                debounce(() => {
                    updateContentOverflow(modalElement);
                }, 100)
            );
            observer.observe(contentNode, {
                childList: true,
                subtree: true,
                characterData: true,
                attributes: true,
            });
            modalElement._observer = observer;
        }
    }

    // Init pickers/components after layout is stable.
    setTimeout(() => {
        if (typeof window.initColorPickers === 'function') window.initColorPickers(modalElement);
        if (typeof window.initIconPickers === 'function') window.initIconPickers(modalElement);
        if (typeof initButtonGroups === 'function') initButtonGroups(modalElement);
    }, 60);

    observeModalRemoval(modalElement);
}

/** @param {FluteAdminModal} modalElement */
function setupMobileObservers(modalElement) {
    if (modalElement._observer) {
        modalElement._observer.disconnect();
        delete modalElement._observer;
    }
    if (modalElement._resizeHandler) {
        window.removeEventListener('resize', modalElement._resizeHandler);
        delete modalElement._resizeHandler;
    }

    const contentNode = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__content'));
    if (contentNode) {
        const observer = new MutationObserver(
            debounce(() => {
                setModalHeightSync(modalElement);
                updateContentOverflow(modalElement);
            }, 150),
        );
        observer.observe(contentNode, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
        });
        modalElement._observer = observer;
    }

    const resizeHandler = debounce(() => {
        setModalHeightSync(modalElement);
        updateContentOverflow(modalElement);
    }, 100);
    window.addEventListener('resize', resizeHandler);
    modalElement._resizeHandler = resizeHandler;
}

/** @param {FluteAdminModal} modalElement */
function onModalHide(modalElement) {
    const otherOpen = document.querySelectorAll('.modal.is-open, .right_sidebar.is-open');
    const stillHasOpen = Array.from(otherOpen).some(m => m !== modalElement);
    if (!stillHasOpen) {
        unlockBodyScroll();
    }

    modalElement.style.zIndex = '';
    if (otherOpen.length <= 1) {
        window.__fluteModalZSeq = 0;
    }

    const triggerElements = /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[data-modal-open]'));
    for (let i = 0; i < triggerElements.length; i++) {
        const trigger = triggerElements[i];
        if (
            trigger.dataset.returnFocus === 'true' &&
            trigger.getAttribute('data-modal-open') === modalElement.id
        ) {
            trigger.focus();
            delete trigger.dataset.returnFocus;
            break;
        }
    }

    if (isMobileDevice()) {
        // Close animation already happened in the hide handler.
        modalElement.classList.remove('bottom-sheet', 'fullscreen', 'dragging');
        const container = /** @type {HTMLElement | null} */ (modalElement.querySelector('.modal__container'));
        if (container) container.style.height = '';
    }

    const observer = modalElement._observer;
    if (observer) {
        observer.disconnect();
        delete modalElement._observer;
    }

    const resizeHandler = modalElement._resizeHandler;
    if (resizeHandler) {
        window.removeEventListener('resize', resizeHandler);
        delete modalElement._resizeHandler;
    }

    if (modalElement.hasAttribute('data-remove-on-close')) {
        if (modalElement.dialogInstance) {
            modalElement.dialogInstance = null;
        }

        setTimeout(() => {
            modalElement.remove();
        }, 200);
    }
}

